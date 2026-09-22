<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanBeCloned;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanLimitItemsLength;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanSaveToRelationship;
use Oriel\Oriel\Schema\Components\Fields\Concerns\ParsesCompoundFilterState;
use Oriel\Oriel\Schema\Components\Repeater\RepeaterItem;
use Oriel\Oriel\Schema\Components\Repeater\TableColumn;
use Oriel\Oriel\Schema\Concerns\CanBeCollapsed;
use Oriel\Oriel\Schema\Concerns\ExpandsItemSchemas;
use Oriel\Oriel\Schema\Concerns\HasItemChrome;
use Oriel\Oriel\Schema\Contracts\OwnsSubtreeState;
use Oriel\Oriel\Schema\Contracts\ParsesFilterState;

/**
 * A field holding an ordered list of rows, each row a schema of its own
 * (ADR-0043).
 *
 * THE NODE SHAPE (N1). The server EXPANDS the items it knows about, exactly as
 * every other node is resolved: an item's fields are ordinary field nodes named
 * `items.0.title`, so closures, defaults, `fill()`, async Selects and every
 * display concern keep working without the client learning anything new. What is
 * new is one thing only: a blank TEMPLATE subtree in a named `template` slot,
 * because the client can add an item with no round trip and therefore needs a
 * description of an item that does not exist yet. The protocol schema did not
 * change to allow it; `slots` already accepts any kebab-case region.
 *
 * THE INDEX IS THE NAME (N2). A template field is named with Laravel's own
 * wildcard, `items.*.title`, which is deliberately one string doing three jobs:
 * it is the rule key an author writes, the Precognition pattern a wizard step
 * must send, and the blueprint the client instantiates by substituting an index.
 *
 * Where this differs from Filament v5, and why. v5 keys items by `Str::uuid()`
 * and threads that uuid into every child's state path, so a validation error
 * comes back keyed by uuid and survives a reorder for free. It can do that
 * because Livewire holds the item identity server-side between requests. Oriel
 * has no such moment: the request that submits is the only one, so the identity
 * lives client-side and the client is what maps a returned index back to the item
 * that occupied it at submit time. The stored value is the same in both, a plain
 * ordered list, because v5 throws its uuid keys away on dehydrate too.
 */
final class Repeater extends Field implements OwnsSubtreeState, ParsesFilterState
{
    use CanBeCloned;
    use CanBeCollapsed;
    use CanLimitItemsLength;
    use CanSaveToRelationship;
    use ExpandsItemSchemas;
    use HasItemChrome;
    use ParsesCompoundFilterState;

    /**
     * The wildcard segment a template field's name carries in place of an index.
     * Laravel's own, so the template's names are already the rule keys.
     */
    public const string INDEX_WILDCARD = '*';

    /**
     * The declared per-item schema, held apart from Component's own $children
     * for the ADR-0036 RepeatableEntry reason: these are a TEMPLATE, cloned once
     * per item and renamed against that item's index, never serialized as
     * themselves. $children is what the expansion writes into.
     *
     * @var list<Component>
     */
    private array $itemSchema = [];

    /**
     * The record rows a fill() supplied, or null when none did. Null and an
     * empty list mean different things: null falls back to defaultItems, an
     * empty list is a record that genuinely has no rows.
     *
     * A row is a keyed array in schema mode and the bare value itself in
     * simple mode (ADR-0064 D1), because a simple repeater's stored shape IS
     * the flat list.
     *
     * @var list<mixed>|null
     */
    private ?array $itemState = null;

    /**
     * The one field a simple() repeater repeats, or null when schema mode is
     * in effect. Held apart from $itemSchema deliberately: v5 lets simple()
     * and schema() silently desync (schema() after simple() overwrites the
     * child schema while isSimple() keeps answering true, v5.7.6
     * Repeater.php:1294-1305), and keeping two properties is what lets each
     * setter refuse the other.
     */
    private ?Field $simpleField = null;

    /**
     * The column headings that turn the expanded items into table rows
     * (ADR-0064 D2), or null for the ordinary stacked items.
     *
     * @var list<TableColumn>|Closure|null
     */
    private array|Closure|null $tableColumns = null;

    private int $defaultItems = 1;

    /**
     * Held off the props bag deliberately. Component's resolveProps() evaluates
     * every stored prop with only the record in scope, and this closure needs
     * the ITEM's state, which nothing outside itemFor() knows.
     */
    private string|Closure|null $itemLabel = null;

    /**
     * The schema of ONE item, Filament's own name and position.
     *
     * Nesting is refused here rather than at serialization so the stack trace
     * names the offending call (I2). The index-stable routing generalises to a
     * nested case in principle, `items.0.rows.2.x` being just a longer path, but
     * a reorder inside a reorder and the two-level Precognition pattern are
     * untested, so v1 refuses rather than shipping a guess. The guard moved into
     * ExpandsItemSchemas with the Builder (B1) and now asks the capability rather
     * than the class, so a Builder inside a Repeater is refused by the same line.
     *
     * @param  array<Component>  $components
     */
    public function schema(array $components): static
    {
        if ($this->simpleField !== null) {
            throw new InvalidArgumentException('schema() cannot follow simple(): the one field simple() declared IS the item schema. Filament v5 accepts this call and silently desyncs (isSimple() keeps answering true over the replaced schema); this refuses instead. Drop one of the two.');
        }

        $this->guardNoNestedSubtreeState($components);

        $this->itemSchema = array_values($components);

        return $this;
    }

    /**
     * ONE field, repeated as a flat list of bare values (Filament's name,
     * ADR-0064 D1). The stored and submitted shape is `["a", "b"]` rather than
     * a list of keyed rows, so the rules an author writes are `items` and
     * `items.*` against the values themselves.
     *
     * THE NAME IS THE PATH, BARE. The expanded field nodes are named
     * `items.0`, `items.1`, and the template's is `items.*` — ADR-0043's
     * one-string-three-jobs doctrine kept: the node name is the rule key an
     * author writes and the Precognition pattern a container sends. The
     * field's own authored name never reaches the wire. v5 instead wraps each
     * value under the field's name inside its Livewire state
     * (`Repeater.php:188`, v5.7.6) and plucks it back out on dehydrate; that
     * wrap is bookkeeping for a server state Oriel does not hold (rule 10),
     * and the flat list is what v5 itself stores and submits.
     *
     * The field must carry a label. It renders visually hidden, as v5 forces
     * via `hiddenLabel()`, but it stays in the DOM as each row's accessible
     * name — v5 drops the per-row name entirely, which is the a11y defect the
     * parity-is-the-floor doctrine exists for.
     */
    public function simple(Field $field): static
    {
        if ($this->itemSchema !== []) {
            throw new InvalidArgumentException('simple() cannot follow schema(): the one field simple() declares IS the item schema. Filament v5 accepts the pair and silently desyncs; this refuses instead. Drop one of the two.');
        }

        if ($this->tableColumns !== null) {
            throw new InvalidArgumentException('simple() cannot combine with table(): one renders bare values, the other rows under column headings. Filament v5 accepts the pair and renders the table over simple()\'s reshaped state; this refuses instead.');
        }

        $this->guardNoNestedSubtreeState([$field]);

        $label = $field->propValue('label');

        if ($label === null || $label === '') {
            throw new InvalidArgumentException('The field simple() repeats needs a label: it is each row\'s accessible name, rendered visually hidden. Filament v5 drops the per-row name entirely; this requires one instead.');
        }

        $this->simpleField = $field;

        return $this;
    }

    /**
     * Render the items as table ROWS under column headings rather than as
     * stacked items, mirroring Filament v5's
     * `Repeater::table([TableColumn::make(...)])` (ADR-0064 D2).
     *
     * Columns pair with the item schema BY POSITION, as in v5 and as in the
     * ADR-0049 read-only twin: the nth non-Hidden child field of every item
     * lands under the nth heading. A Hidden field occupies no column and is
     * always emitted — v5 exempts a Hidden from the pairing only until the
     * declared columns run out and then silently drops it from the DOM
     * entirely (`Repeater.php:2059-2061`, v5.7.6), which loses the value it
     * exists to carry.
     *
     * IT IS A PRESENTATION PROP. The expanded children and the template are
     * byte-identical to the stacked rendering's, and the submitted payload
     * does not move (ADR-0060's posture: chrome never changes the value's
     * shape).
     *
     * @param  array<TableColumn>|Closure|null  $columns
     */
    public function table(array|Closure|null $columns): static
    {
        if ($this->simpleField !== null) {
            throw new InvalidArgumentException('table() cannot combine with simple(): one renders rows under column headings, the other bare values. Filament v5 accepts the pair and renders the table over simple()\'s reshaped state; this refuses instead.');
        }

        $this->tableColumns = is_array($columns) ? array_values($columns) : $columns;

        return $this;
    }

    /**
     * How many blank items an unfilled repeater starts with. v5's default is 1
     * and so is this one.
     *
     * It never reaches the wire: the server has already expanded that many
     * items, so a client that also read the number would be reading a fact it is
     * looking straight at.
     */
    public function defaultItems(int $count): static
    {
        if ($count < 0) {
            throw new InvalidArgumentException('defaultItems() cannot be negative; a repeater starts with zero items or more.');
        }

        $this->defaultItems = $count;

        return $this;
    }

    /** Opts into drag-and-keyboard item reordering (Filament's name). */
    public function reorderable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('reorderable', $condition, false);
    }

    /**
     * A heading for each item, resolved against THAT item's state, so the
     * closure receives the row rather than the whole field's value. It rides the
     * item node it belongs to rather than this field's props, because there is
     * one per item and only the item knows which.
     *
     * The closure receives `state` (the row) and `index` (zero based, or null
     * for the template, which occupies no position). v5 injects the same pair
     * (`Repeater::getItemLabel()`), and without `index` a positional label was
     * not expressible server side at all.
     *
     * Null is accepted, and so is a closure that returns null, matching v5's
     * `string | Htmlable | Closure | null`. An item with no resolved label
     * carries no label prop, and the renderer draws its positional fallback
     * rather than a blank heading.
     *
     * A closure resolves against the state the SERVER knew. Oriel makes no per
     * keystroke round trip (ADR-0027 D2), so unlike v5 with `live()` the
     * heading does not follow what the reader types; see docs/14-repeater.md.
     */
    public function itemLabel(string|Closure|null $label): static
    {
        $this->itemLabel = $label;

        return $this;
    }

    /**
     * Whether each item draws its header row (Filament's name). See
     * HasItemChrome for what goes with it and for the guard v5 does not ship.
     */
    public function itemHeaders(bool|Closure $condition = true): static
    {
        return $this->showItemHeaders($condition);
    }

    /** Whether an item's heading truncates to one line (Filament's name). */
    public function truncateItemLabel(bool|Closure $condition = true): static
    {
        return $this->truncateLabel($condition);
    }

    protected function itemHeadersSetterName(): string
    {
        return 'itemHeaders(false)';
    }

    /**
     * ADR-0029 fill. A repeater's record value is a list of rows, and anything
     * else is ignored under the fill tolerance contract rather than guessed at:
     * record state legitimately carries shapes the form does not show.
     *
     * Each row's values are NOT written onto the node here. They are kept and
     * routed through each cloned field's own fillDefault() at expansion time,
     * which is the whole reason items are cloned components rather than copied
     * nodes: only a FileUpload knows a stored path has to become a retained
     * token, and only a Checkbox knows a bool becomes an int.
     */
    protected function fillDefault(mixed $value): void
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return;
        }

        if ($this->simpleField !== null) {
            // A simple repeater's stored value IS the flat list (ADR-0064 D1),
            // whatever each value's own shape — a TagsInput's rows are lists
            // themselves — so the rows are kept verbatim rather than filtered
            // to keyed arrays.
            $this->itemState = $value;

            return;
        }

        $rows = array_values(array_filter($value, static fn (mixed $row): bool => is_array($row)));

        /** @var list<array<string, mixed>> $rows */
        $this->itemState = $rows;
    }

    /**
     * The read half (ADR-0067 D4): existing children become items that carry
     * their own record key.
     *
     * Filling from a relation goes through here rather than through
     * fillDefault(), because a Collection of models is not the list of arrays a
     * stored JSON column hands over, and because the key has to survive the
     * conversion. Each record contributes its whole attribute set, as v5's
     * `getStateFromRelatedRecords()` does (`attributesToArray()`,
     * Repeater.php:1141-1148 at v5.7.6); only declared fields are ever bound
     * from it, so an undeclared attribute is inert rather than leaked — the
     * client builds each submitted row from the NODES, never from this array.
     *
     * ORDER IS THE RELATION'S, not this method's. v5 sorts inside
     * getCachedExistingRecords() (`:1228` in PHP, `:1254-1256` in SQL); Oriel
     * has no query of its own here, so the app orders the relation it passes and
     * the docs say so. Ordering silently here would mean re-sorting a collection
     * the app may already have ordered deliberately.
     *
     * @param  iterable<int|string, Model>  $records
     */
    public function fillFromRelationship(iterable $records): static
    {
        $rows = [];

        foreach ($records as $record) {
            $rows[] = [
                ...$record->attributesToArray(),
                self::RECORD_KEY => $record->getKey(),
            ];
        }

        $this->itemState = $rows;

        return $this;
    }

    /**
     * ADR-0048: the item template is where a repeated field's own conditions live,
     * and it sits outside children/slots, so the reactive walk is told about it.
     *
     * @return list<Component>
     */
    protected function itemTemplateComponents(): array
    {
        return $this->simpleField instanceof Field ? [$this->simpleField] : $this->itemSchema;
    }

    /**
     * The rows this repeater is holding, at the paths a condition inside one of
     * them reads (ADR-0065 D4). `items` itself carries the whole ordered array, and
     * each row's fields sit at `items.0.kind`, which is exactly the shape a posted
     * state arrives in, so the first render and every round trip after it resolve
     * the same closure the same way.
     *
     * A simple() row IS its value (ADR-0064 D1), so it seeds at the bare `tags.0`
     * with nothing beneath it, matching the node names that mode serialises.
     *
     * @return array<string, mixed>
     */
    public function subtreeSeed(): array
    {
        $name = $this->fieldName();

        if ($name === null || $name === '') {
            return [];
        }

        $seed = [$name => $this->itemState];

        foreach ($this->itemState ?? [] as $index => $row) {
            if ($this->simpleField !== null) {
                $seed[$name.'.'.$index] = $row;

                continue;
            }

            if (is_array($row)) {
                self::seedRowFields($seed, $name.'.'.$index.'.', $row);
            }
        }

        return $seed;
    }

    /**
     * ADR-0048 D4: a $set on an item path lands in this field's own row state.
     * Rows short of the index are created so a hook may populate a row the reader
     * has just added, which is the ordinary case for a repeater.
     */
    protected function writeItemState(int $index, string $path, mixed $value): void
    {
        if ($index < 0) {
            return;
        }

        if ($this->simpleField !== null) {
            // A simple row IS the value (ADR-0064 D1), so only the bare path
            // writes: there is nothing inside a row for a deeper path to land in.
            if ($path !== '') {
                return;
            }

            $rows = $this->itemState ?? [];

            for ($i = count($rows); $i <= $index; $i++) {
                $rows[$i] = null;
            }

            $rows[$index] = $value;
            $this->itemState = array_values($rows);

            return;
        }

        if ($path === '') {
            return;
        }

        $rows = $this->itemState ?? [];

        for ($i = count($rows); $i <= $index; $i++) {
            $rows[$i] = [];
        }

        $row = is_array($rows[$index]) ? $rows[$index] : [];
        Arr::set($row, $path, $value);
        $rows[$index] = $row;

        /** @var list<array<string, mixed>> $rows */
        $this->itemState = $rows;
    }

    /**
     * A filter slice: the field's own wire shape, a list of row objects
     * (ADR-0094). Anything else is refused rather than reshaped — a list of
     * scalars is what the generic whitelist would have accepted here, and
     * accepting it would mean inventing rows out of values.
     *
     * @return list<array<string, mixed>>|null
     */
    public function parseFilterState(mixed $raw): ?array
    {
        if (! is_array($raw) || ! array_is_list($raw)) {
            return null;
        }

        $rows = [];

        foreach ($raw as $row) {
            if (! is_array($row)) {
                return null;
            }

            $parsed = self::parseFilterRow($row);

            if ($parsed === null) {
                return null;
            }

            $rows[] = $parsed;
        }

        return $rows === [] ? null : $rows;
    }

    protected function type(): string
    {
        return 'repeater';
    }

    /**
     * The expansion happens here, for the reason ADR-0036's RepeatableEntry
     * records: a nested node is serialized through Component's private
     * toNodeGuarded(), which calls resolveProps() polymorphically BEFORE it
     * reads slots and children, and reads them only after. So swapping in the
     * resolved items and the template here is what makes the expansion take
     * effect at any depth. It is rebuilt from the declared schema every call,
     * never from the last call's items, which is what keeps a second
     * serialization byte-identical to the first.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        if ($this->itemSchema === [] && $this->simpleField === null) {
            throw new InvalidArgumentException('Repeater::make(\''.($this->fieldName() ?? '').'\') requires schema() or simple(): a repeater with no item schema is a control with nothing to repeat.');
        }

        if ($this->simpleField instanceof Field) {
            $source = $this->simpleField;
            $rows = $this->itemState ?? array_fill(0, $this->defaultItems, null);
            $filled = $this->itemState !== null;

            // Reached past this class's own schema() override, so the children
            // toNodeGuarded reads next are these items rather than the template.
            parent::schema(array_map(
                fn (int $index): Component => $this->simpleItemFor($source, (string) $index, $rows[$index], $filled),
                array_keys($rows),
            ));

            $this->slot('template', [$this->simpleItemFor($source, self::INDEX_WILDCARD, null, false)]);
        } else {
            $rows = $this->itemState ?? array_fill(0, $this->defaultItems, []);

            parent::schema(array_map(
                fn (int $index): Component => $this->itemFor((string) $index, is_array($rows[$index]) ? $rows[$index] : []),
                array_keys($rows),
            ));

            $this->slot('template', [$this->itemFor(self::INDEX_WILDCARD, [])]);
        }

        $props = parent::resolveProps();

        $tableColumns = $this->resolveTableColumns();

        $this->guardModeLegality($props, $tableColumns !== []);
        $this->guardRelationshipLegality($props);
        $this->guardBounds($props);
        $this->guardDefaultItems($props);
        $this->guardItemHeaders($props);

        if ($this->simpleField !== null) {
            $props['simple'] = true;
        }

        if ($tableColumns !== []) {
            $props['tableColumns'] = $tableColumns;
        }

        $props['addActionLabel'] ??= $this->chrome('forms.repeater_add');
        $props['translations'] = $this->itemChrome('repeater', $props);

        if ($tableColumns !== []) {
            // Reachable only in table mode, so the keys ride only there
            // (the setterless-chrome doctrine, ADR-0014 D3): the actions
            // column always exists because removal is always drawn, and the
            // reorder column exists exactly when a handle does.
            $props['translations']['actions_column'] = $this->chrome('forms.repeater_actions_column');

            if (($props['reorderable'] ?? false) === true) {
                $props['translations']['reorder_column'] = $this->chrome('forms.repeater_reorder_column');
            }
        }

        return $props;
    }

    /**
     * One item of a simple() repeater: the one declared field cloned, renamed
     * to the BARE path `items.0` (the template's to `items.*`), and handed the
     * row's own value when a fill() supplied one.
     *
     * A blank row is deliberately NOT filled, so the field's own default (or
     * its type's empty value, resolved client-side through the per-type
     * registry machinery — the ADR-0063 seam) applies. v5 is inconsistent
     * here: its Add button applies the inner field's default while its
     * defaultItems() seeds null over it (`Repeater.php:734` against
     * `HasState.php:566`, v5.7.6); Oriel resolves both the same way.
     */
    private function simpleItemFor(Field $source, string $index, mixed $value, bool $filled): RepeaterItem
    {
        $field = clone $source;

        $field->name(($this->fieldName() ?? '').'.'.$index);

        if ($filled) {
            $field->fillDefault($value);
        }

        return RepeaterItem::make()->schema([$field]);
    }

    /**
     * Refuses a lever neither mode can draw (ADR-0064 D3). Every one of these
     * renders nothing in v5's simple and table branches — zero reads in either
     * embed body (v5.7.6 `Repeater.php:1764-1898`, `:1900-2130`) — and a
     * control that cannot render is author misuse under the
     * guardItemHeaders() posture, so each is refused naming the fix rather
     * than silently dropped.
     *
     * Checked against RESOLVED props, since every lever may be a closure.
     * reorderable() and cloneable() stay legal: both modes draw them.
     *
     * @param  array<string, mixed>  $props
     */
    private function guardModeLegality(array $props, bool $isTable): void
    {
        $mode = match (true) {
            $this->simpleField !== null => 'simple()',
            $isTable => 'table()',
            default => null,
        };

        if ($mode === null) {
            return;
        }

        $dead = match (true) {
            ($props['collapsed'] ?? false) === true => ['collapsed()', 'a header to collapse into'],
            ($props['collapsible'] ?? false) === true => ['collapsible()', 'a header to draw its toggle in'],
            $this->itemLabel !== null => ['itemLabel()', 'a heading to render'],
            ($props['itemHeaders'] ?? true) === false => ['itemHeaders(false)', 'a header row to remove'],
            ($props['truncateLabel'] ?? true) === false => ['truncateItemLabel(false)', 'a heading to stop truncating'],
            default => null,
        };

        if ($dead === null) {
            return;
        }

        throw new InvalidArgumentException(sprintf(
            '%s draws no item header, so %s has no %s. Filament renders the pair and silently ignores %s; this refuses instead. Drop one of the two.',
            $mode,
            $dead[0],
            $dead[1],
            $dead[0],
        ));
    }

    /**
     * The two relationship guards v5 lacks entirely (ADR-0067 D4b).
     *
     * v5's whole Repeater carries exactly two throws, and neither is about
     * these: a missing relation name (`Repeater.php:1183`) and a table
     * repeater's non-schema child (`:2055`). `simple()` beside `relationship()`
     * and `reorderable()` without an order column are both silently accepted
     * there.
     *
     * SIMPLE MODE IS REFUSED BECAUSE THE WIRE CANNOT CARRY THE IDENTITY. A
     * simple row IS its value (ADR-0064 D1), a bare scalar on a bare path, so
     * there is nowhere in it for a record key to ride. The alternative was to
     * make simple rows objects when relationship-backed, which would have made
     * one field submit two different shapes depending on a call the client
     * cannot see.
     *
     * REORDERING WITHOUT AN ORDER COLUMN IS REFUSED because the reader would be
     * dragging rows whose order nothing persists. v5 reaches the same subject
     * and lands on an accident: `relationship()` sets `reorderable(false)` and
     * `orderColumn()` sets it back, both writing one property, so which wins
     * depends on which the author called last.
     *
     * @param  array<string, mixed>  $props
     */
    private function guardRelationshipLegality(array $props): void
    {
        if (! $this->hasRelationship()) {
            return;
        }

        if ($this->simpleField !== null) {
            throw new InvalidArgumentException(sprintf(
                'Repeater::make(\'%s\') cannot be both simple() and relationship(): a simple row is a bare value, so it has nowhere to carry the record key that matches it to a row of the relation.',
                $this->fieldName() ?? '',
            ));
        }

        if (($props['reorderable'] ?? false) === true && $this->getOrderColumn() === null) {
            throw new InvalidArgumentException(sprintf(
                'Repeater::make(\'%s\') is relationship-backed and reorderable() but declares no orderColumn(), so a reordered list has nowhere to persist its order. Add orderColumn(), or drop reorderable().',
                $this->fieldName() ?? '',
            ));
        }
    }

    /**
     * The headings, resolved and guarded, exactly as the ADR-0049 read-only
     * twin resolves its own (`RepeatableEntry::resolveTableColumns()`).
     *
     * THE ONE REFUSAL is the ADR-0062 verdict executed: v5 pairs cells to
     * columns positionally and then SILENTLY DISCARDS every schema component
     * past `count($tableColumns)` — Hidden included, losing the value it
     * exists to carry (`Repeater.php:2059-2061`, v5.7.6). A mismatch throws
     * here and names both counts. Hidden fields are excluded from the count:
     * they occupy no column and are always emitted.
     *
     * @return list<array<string, mixed>>
     */
    private function resolveTableColumns(): array
    {
        $columns = $this->evaluate($this->tableColumns);

        if ($columns === null) {
            return [];
        }

        if (! is_array($columns) || $columns === []) {
            throw new InvalidArgumentException(sprintf(
                'The repeater [%s] calls table() with no columns. Pass one TableColumn per non-hidden schema field, or drop the call to keep the stacked items.',
                $this->fieldName() ?? '',
            ));
        }

        $resolved = [];

        foreach (array_values($columns) as $column) {
            if (! $column instanceof TableColumn) {
                throw new InvalidArgumentException(sprintf(
                    'The repeater [%s] passed a [%s] to table(), which takes TableColumn instances.',
                    $this->fieldName() ?? '',
                    get_debug_type($column),
                ));
            }

            $resolved[] = $column;
        }

        $pairable = count(array_filter(
            $this->itemSchema,
            static fn (Component $component): bool => ! $component instanceof Hidden,
        ));

        if (count($resolved) !== $pairable) {
            throw new InvalidArgumentException(sprintf(
                'The repeater [%s] declares %d table column(s) for %d non-hidden schema field%s. They pair by position, so a mismatch would silently drop the extras, which is what Filament v5 does and what this refuses.',
                $this->fieldName() ?? '',
                count($resolved),
                $pairable,
                $pairable === 1 ? '' : 's',
            ));
        }

        return array_map(static fn (TableColumn $column): array => $column->toArray(), $resolved);
    }

    /**
     * One item: the declared schema cloned, every field inside it renamed to
     * this item's path, and each field handed its own slice of the row.
     *
     * @param  array<string, mixed>  $row
     */
    private function itemFor(string $index, array $row): RepeaterItem
    {
        $prefix = ($this->fieldName() ?? '').'.'.$index.'.';

        // Identity is lifted OUT of the row before the fields are bound, so it
        // can never be mistaken for one: bindItemFields() renames declared
        // fields against this row, and a reserved key it did not declare has no
        // business reaching that walk. It rides the item NODE instead, which is
        // the boundary the client already has per item (ADR-0043 N1).
        $recordKey = $row[self::RECORD_KEY] ?? null;
        unset($row[self::RECORD_KEY]);

        $components = $this->cloneItemSchema($this->itemSchema);

        $this->bindItemFields($components, $prefix, $row);

        $item = RepeaterItem::make()->schema($components);

        if (is_scalar($recordKey)) {
            $item = $item->recordKey($recordKey);
        }

        $label = $this->evaluate($this->itemLabel, [
            'state' => $row,
            'index' => $index === self::INDEX_WILDCARD ? null : (int) $index,
        ]);

        return is_string($label) && $label !== '' ? $item->label($label) : $item;
    }

    /**
     * One item bound to a submitted row, for the validation walk (ADR-0073). A
     * simple repeater's row is the scalar itself.
     */
    public function itemSchemaFor(string $index, mixed $row): Component
    {
        if ($this->simpleField instanceof Field) {
            return $this->simpleItemFor($this->simpleField, $index, $row, filled: $index !== self::INDEX_WILDCARD);
        }

        return $this->itemFor($index, is_array($row) ? $row : []);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function itemRules(): array
    {
        return [];
    }

    /**
     * The two bounds checks that are about `defaultItems()` specifically, and so
     * stayed here when the min-versus-max one moved into ExpandsItemSchemas: a
     * Builder has no defaultItems() to contradict, because there is no answer to
     * which type a default block would be.
     *
     * @param  array<string, mixed>  $props
     */
    private function guardDefaultItems(array $props): void
    {
        $min = is_int($props['minItems'] ?? null) ? $props['minItems'] : null;
        $max = is_int($props['maxItems'] ?? null) ? $props['maxItems'] : null;

        if ($max !== null && $this->itemState === null && $this->defaultItems > $max) {
            throw new InvalidArgumentException('defaultItems('.$this->defaultItems.') is above maxItems('.$max.'), so the field would render over its own limit.');
        }

        if ($min !== null && $this->itemState === null && $this->defaultItems < $min) {
            throw new InvalidArgumentException('defaultItems('.$this->defaultItems.') is below minItems('.$min.'), so the field would render under its own limit.');
        }
    }
}
