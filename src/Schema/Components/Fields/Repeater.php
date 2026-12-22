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
use Oriel\Oriel\Schema\Components\Fields\Concerns\CustomizesItemControls;
use Oriel\Oriel\Schema\Components\Fields\Concerns\ParsesCompoundFilterState;
use Oriel\Oriel\Schema\Components\Repeater\RepeaterItem;
use Oriel\Oriel\Schema\Components\Repeater\TableColumn;
use Oriel\Oriel\Schema\Concerns\CanBeCollapsed;
use Oriel\Oriel\Schema\Concerns\ExpandsItemSchemas;
use Oriel\Oriel\Schema\Concerns\HasExtraItemActions;
use Oriel\Oriel\Schema\Concerns\HasItemChrome;
use Oriel\Oriel\Schema\Contracts\OwnsSubtreeState;
use Oriel\Oriel\Schema\Contracts\ParsesFilterState;
use Oriel\Oriel\Schema\Support\ReactiveContext;

/**
 * An ordered list of rows, each a schema of its own. The server expands the known items into
 * ordinary field nodes named `items.0.title`, so closures, defaults, fill() and async selects work
 * unchanged. A blank template rides a `template` slot so the client can add an item with no round
 * trip. Template fields are named `items.*.title`: the rule key, the Precognition pattern and the
 * blueprint in one string. The client maps a returned index back to the item that held it at
 * submit time. The stored value is a plain list.
 */
final class Repeater extends Field implements OwnsSubtreeState, ParsesFilterState
{
    use CanBeCloned;
    use CanBeCollapsed;
    use CanLimitItemsLength;
    use CanSaveToRelationship;
    use CustomizesItemControls;
    use ExpandsItemSchemas;
    use HasExtraItemActions;
    use HasItemChrome;
    use ParsesCompoundFilterState;

    /** Laravel's wildcard, so template field names are already the rule keys. */
    public const string INDEX_WILDCARD = '*';

    /**
     * A template, cloned per item and renamed to that item's index; $children receives the
     * expansion.
     *
     * @var list<Component>
     */
    private array $itemSchema = [];

    /**
     * Null falls back to defaultItems(); an empty list is a record with no rows. A row is keyed in
     * schema mode and the bare value in simple mode.
     *
     * @var list<mixed>|null
     */
    private ?array $itemState = null;

    /** @var array<string, Model>|null each related record by its key, for its item's closures; null until read */
    private ?array $itemRecords = null;

    /** Separate from $itemSchema so simple() and schema() can each refuse the other. */
    private ?Field $simpleField = null;

    /**
     * Null for the ordinary stacked items.
     *
     * @var list<TableColumn>|Closure|null
     */
    private array|Closure|null $tableColumns = null;

    private int|Closure $defaultItems = 1;

    /**
     * Kept off the props bag: resolveProps() evaluates props with only the record in scope, and
     * this closure needs the item's state.
     */
    private string|Closure|null $itemLabel = null;

    /**
     * Nesting is refused here, so the trace names the call; two-level reorder and Precognition
     * patterns are untested. The guard asks the capability, so a Builder inside a Repeater is
     * refused too.
     *
     * @param  array<Component>  $components
     */
    #[\Override]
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
     * One field repeated as a flat list of bare values (`["a", "b"]`), so the rules are `items` and
     * `items.*`. Nodes are named `items.0` and the template `items.*`; the field's own name never
     * reaches the wire. The field needs a label: it renders visually hidden, as in v5, but stays
     * each row's accessible name.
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

        $this->simpleField = $field;

        return $this;
    }

    /**
     * Items as rows under column headings. Columns pair with the item schema by position; a Hidden
     * field takes no column and is always emitted. Presentation only: children, template and
     * payload are unchanged.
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

    /** @internal */
    public function isSimple(): bool
    {
        return $this->simpleField !== null;
    }

    /**
     * Defaults to 1, as in v5. Never on the wire: the server has already expanded that many items.
     * A closure resolves at serialization.
     */
    public function defaultItems(int|Closure $count): static
    {
        if (is_int($count)) {
            self::guardDefaultItemCount($count);
        }

        $this->defaultItems = $count;

        return $this;
    }

    private static function guardDefaultItemCount(mixed $count): int
    {
        if (! is_int($count) || $count < 0) {
            throw new InvalidArgumentException(sprintf('defaultItems() takes a count of zero items or more; got %s.', json_encode($count)));
        }

        return $count;
    }

    private function resolvedDefaultItems(): int
    {
        return self::guardDefaultItemCount($this->evaluate($this->defaultItems));
    }

    /**
     * A heading per item, resolved against that item's row. The closure receives `state` and
     * `index` (null for the template), as in v5. A null result carries no label and the renderer
     * shows a positional fallback. It resolves against the state the server knew, so it does not
     * follow typing.
     */
    public function itemLabel(string|Closure|null $label): static
    {
        $this->itemLabel = $label;

        return $this;
    }

    /** See HasItemChrome for what goes with it. */
    public function itemHeaders(bool|Closure $condition = true): static
    {
        return $this->showItemHeaders($condition);
    }

    public function truncateItemLabel(bool|Closure $condition = true): static
    {
        return $this->truncateLabel($condition);
    }

    #[\Override]
    protected function itemHeadersSetterName(): string
    {
        return 'itemHeaders(false)';
    }

    /**
     * Fill: a list of rows; anything else is ignored. Values are routed through each cloned
     * field's own fillDefault() at expansion, since only the field knows its conversion (a
     * FileUpload path becomes a token, a bool becomes an int).
     */
    #[\Override]
    protected function fillDefault(mixed $value): void
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return;
        }

        if ($this->simpleField !== null) {
            // A simple repeater's stored value is the flat list, whatever each value's shape, so
            // rows are kept verbatim.
            $this->itemState = $value;

            return;
        }

        $rows = array_values(array_filter($value, is_array(...)));

        /** @var list<array<string, mixed>> $rows */
        $this->itemState = $rows;
    }

    /**
     * Fills from related records, each item carrying its record key. Each record contributes its
     * whole attribute set, as in v5, but only declared fields are bound, and submitted rows are
     * built from the nodes. The relation's order is used as given: the app orders it.
     *
     * @param  iterable<int|string, Model>  $records
     */
    public function fillFromRelationship(iterable $records): static
    {
        $rows = [];
        $this->itemRecords = [];

        foreach ($records as $record) {
            $key = $record->getKey();
            $rows[] = [
                ...$record->attributesToArray(),
                self::RECORD_KEY => $key,
            ];

            if (is_scalar($key)) {
                $this->itemRecords[(string) $key] = $record;
            }
        }

        // Set first: a row's clone is built from the held rows.
        $this->itemState = $rows;
        $filled = [];

        foreach ($records as $record) {
            $filled[] = [...$rows[count($filled)], ...$this->rowRelationState(count($filled), $record)];
        }

        $this->itemState = $filled;

        return $this;
    }

    /**
     * The item template sits outside children and slots, so the reactive walk is told about it.
     *
     * @return list<Component>
     */
    #[\Override]
    public function itemTemplateComponents(): array
    {
        return $this->simpleField instanceof Field ? [$this->simpleField] : $this->itemSchema;
    }

    /**
     * The held rows at the paths a condition reads (`items.0.kind`), the same shape a posted state
     * arrives in. A simple row seeds at the bare `tags.0`.
     *
     * @return array<string, mixed>
     */
    #[\Override]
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
     * A $set on an item path lands in this row state; missing rows are created so a hook can fill
     * a row just added.
     */
    #[\Override]
    protected function writeItemState(int $index, string $path, mixed $value): void
    {
        if ($index < 0) {
            return;
        }

        if ($this->simpleField !== null) {
            // A simple row is the value, so only the bare path writes.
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
     * A filter slice: a list of row objects; anything else is refused rather than reshaped into
     * rows.
     *
     * @return list<array<string, mixed>>|null
     */
    #[\Override]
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

    #[\Override]
    protected function type(): string
    {
        return 'repeater';
    }

    /**
     * Expanded here because toNodeGuarded() calls resolveProps() before it reads slots and
     * children. Rebuilt from the declared schema every call, so a second serialization is
     * byte-identical.
     *
     * @return array<string, mixed>
     */
    #[\Override]
    protected function resolveProps(): array
    {
        if ($this->itemSchema === [] && $this->simpleField === null) {
            throw new InvalidArgumentException('Repeater::make(\''.($this->fieldName() ?? '').'\') requires schema() or simple(): a repeater with no item schema is a control with nothing to repeat.');
        }

        if ($this->simpleField instanceof Field) {
            $source = $this->simpleField;
            $rows = $this->itemState ?? array_fill(0, $this->resolvedDefaultItems(), null);
            $filled = $this->itemState !== null;

            // Reached past this class's own schema() override, so the children
            // toNodeGuarded reads next are these items rather than the template.
            parent::schema(array_map(
                fn (int $index): Component => $this->simpleItemFor($source, (string) $index, $rows[$index], $filled),
                array_keys($rows),
            ));

            $this->slot('template', [$this->simpleItemFor($source, self::INDEX_WILDCARD, null, false)]);
        } else {
            $rows = $this->itemState ?? array_fill(0, $this->resolvedDefaultItems(), []);

            parent::schema(array_map(
                fn (int $index): Component => $this->itemFor((string) $index, is_array($rows[$index]) ? $rows[$index] : []),
                array_keys($rows),
            ));

            $this->slot('template', [$this->itemFor(self::INDEX_WILDCARD, [])]);
        }

        $props = parent::resolveProps();

        $tableColumns = $this->resolveTableColumns();

        $props = $this->guardModeLegality($props, $tableColumns !== []);
        $this->guardRelationshipLegality();
        $this->guardBounds($props);
        $this->guardDefaultItems($props);
        $this->guardItemHeaders(['extraItemActions()' => $this->hasExtraItemActions() && $this->simpleField === null && $tableColumns === []]);
        $this->slot('item-actions', $this->itemActionsDrawn());

        // As v5 does, relationship() turns reorder off and orderColumn() back on; a header-less
        // item has nowhere to draw it.
        $props = $this->resolveItemControls(
            $props,
            reorderPossible: ! ($this->hasRelationship() && $this->getOrderColumn() === null)
                && ($props['itemHeaders'] ?? true) !== false,
            // simple() and table() draw no header, so a headers closure decides nothing there.
            reorderPlain: ($this->simpleField !== null || $tableColumns !== [] || ! $this->propValue('itemHeaders') instanceof Closure)
                && ! ($this->hasRelationship() && $this->orderColumn instanceof Closure),
            addLevers: [
                'addActionLabel()' => $this->hasProp('addActionLabel'),
                'addActionAlignment()' => $this->hasProp('addActionAlignment'),
                'cloneable()' => $this->propValue('cloneable') === true,
            ],
        );

        if ($this->simpleField !== null) {
            $props['simple'] = true;
        }

        if ($tableColumns !== []) {
            $props['tableColumns'] = $tableColumns;
        }

        if (($props['addable'] ?? true) !== false) {
            $props['addActionLabel'] ??= $this->chrome('forms.repeater_add');
        }

        $props['translations'] = $this->itemChrome('repeater', $props);

        if ($tableColumns !== []) {
            // Table mode only: each column exists while a row has a control for it.
            if (($props['deletable'] ?? true) !== false || ($props['cloneable'] ?? false) === true) {
                $props['translations']['actions_column'] = $this->chrome('forms.repeater_actions_column');
            }

            if (($props['reorderable'] ?? true) !== false) {
                $props['translations']['reorder_column'] = $this->chrome('forms.repeater_reorder_column');
            }
        }

        return $this->withItemControlActions($props);
    }

    /**
     * One simple() item: the declared field cloned under the bare path `items.0` (the template's
     * `items.*`), given the row's value when filled. A blank row is not filled, so the field's
     * default applies.
     */
    private function simpleItemFor(Field $source, string $index, mixed $value, bool $filled): RepeaterItem
    {
        $field = clone $source;
        // The bare path's last segment is the index, so the label is taken from the declared name.
        $label = $field->getLabel();

        $field->name(($this->fieldName() ?? '').'.'.$index);

        if ($label !== null) {
            $field->label($label)->translateLabel(false);
        }

        if ($filled) {
            $field->fillDefault($value);
        }

        return RepeaterItem::make()->schema([$field]);
    }

    /**
     * Refuses levers neither simple nor table mode can draw when plainly declared, and folds them
     * off the wire when a closure turned them on. The reorder, duplicate, add and delete flags stay
     * legal.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private function guardModeLegality(array $props, bool $isTable): array
    {
        $mode = match (true) {
            $this->simpleField !== null => 'simple()',
            $isTable => 'table()',
            default => null,
        };

        if ($mode === null) {
            return $props;
        }

        // A plain declaration is refused; a lever a closure turns on is folded off the wire.
        $dead = match (true) {
            $this->propValue('collapsed') === true => ['collapsed()', 'a header to collapse into'],
            $this->propValue('collapsible') === true => ['collapsible()', 'a header to draw its toggle in'],
            $this->itemLabel !== null => ['itemLabel()', 'a heading to render'],
            $this->propValue('itemHeaders') === false => ['itemHeaders(false)', 'a header row to remove'],
            $this->propValue('truncateLabel') === false => ['truncateItemLabel(false)', 'a heading to stop truncating'],
            default => null,
        };

        if ($dead === null) {
            unset($props['collapsed'], $props['collapsible'], $props['itemHeaders'], $props['truncateLabel']);

            return $props;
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
     * Two guards. simple() with relationship(): a bare value has nowhere for a record key to ride.
     * A declared reorder without an order column: nothing would persist the order.
     */
    private function guardRelationshipLegality(): void
    {
        if (! $this->hasRelationship()) {
            return;
        }

        // The relation's own columns are known once the form names its record or model.
        $context = $this->reactiveContext();
        $parent = $context?->record instanceof Model ? $context->record : ($context?->model !== null ? new ($context->model) : null);

        if ($parent !== null) {
            $this->resolveRelation($parent);
        }

        if ($this->simpleField !== null) {
            throw new InvalidArgumentException(sprintf(
                'Repeater::make(\'%s\') cannot be both simple() and relationship(): a simple row is a bare value, so it has nowhere to carry the record key that matches it to a row of the relation.',
                $this->fieldName() ?? '',
            ));
        }

        $requested = $this->requestedReorder();

        if ($requested !== [] && $this->orderColumn === null) {
            throw new InvalidArgumentException(sprintf(
                'Repeater::make(\'%s\') is relationship-backed and declares %s but no orderColumn(), so a reordered list has nowhere to persist its order. Add orderColumn(), or drop %s.',
                $this->fieldName() ?? '',
                implode(' and ', $requested),
                implode(' and ', $requested),
            ));
        }
    }

    /**
     * Throws when the column count and the non-Hidden schema count differ.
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
     * The declared schema cloned, its fields renamed to this item's path and given their slice of
     * the row.
     *
     * @param  array<string, mixed>  $row
     */
    private function itemFor(string $index, array $row): RepeaterItem
    {
        $prefix = ($this->fieldName() ?? '').'.'.$index.'.';

        // The record key is lifted out of the row before binding and rides the item node, so it is
        // never taken for a field.
        $recordKey = $row[self::RECORD_KEY] ?? null;
        unset($row[self::RECORD_KEY]);

        $components = $this->cloneItemSchema($this->itemSchema);

        $record = $this->hasRelationship() && is_scalar($recordKey) ? ($this->itemRecords()[(string) $recordKey] ?? null) : null;

        $this->bindItemFields($components, $prefix, $row, $record);

        // An item of a relationship is its own record, and a new row the related model, as v5 gives
        // each item schema (forms Repeater.php:873), on every request and not only after a fill.
        if ($this->hasRelationship()) {
            $context = $this->reactiveContext()?->withRecord($record, $this->relatedModel()) ?? ($record === null ? null : ReactiveContext::recordOnly($record));

            if ($context !== null) {
                foreach ($components as $component) {
                    $component->applyReactiveContext($context);
                }
            }
        }

        $item = RepeaterItem::make()->schema($components);

        if (($overrides = $this->itemActionOverrides($index)) !== []) {
            $item = $item->itemActions($overrides);
        }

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
     * The related records by key: those a fill gave, else the parent's, read once per request.
     *
     * @return array<string, Model>
     */
    private function itemRecords(): array
    {
        if ($this->itemRecords === null) {
            $parent = $this->reactiveContext()?->record;
            $this->itemRecords = [];

            foreach ($parent instanceof Model && $parent->exists ? $this->relatedRecords($parent) : [] as $record) {
                $key = $record->getKey();

                if (is_scalar($key)) {
                    $this->itemRecords[(string) $key] = $record;
                }
            }
        }

        return $this->itemRecords;
    }

    /**
     * @internal
     *
     * @param  class-string<Model>  $model
     * @return class-string<Model>
     */
    public function itemModelFor(string $model): string
    {
        return $this->hasRelationship() ? $this->resolveRelation(new $model)->getRelated()::class : $model;
    }

    /** @return class-string<Model>|null */
    private function relatedModel(): ?string
    {
        $context = $this->reactiveContext();
        $parent = $context?->record instanceof Model ? $context->record::class : $context?->model;

        return $parent === null ? null : $this->resolveRelation(new $parent)->getRelated()::class;
    }

    /** For validation; a simple row is the scalar itself. */
    #[\Override]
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
    #[\Override]
    public function itemRules(): array
    {
        if (! $this->hasRelationship()) {
            return [];
        }

        // Ruled, so validated() keeps the key and a save from it matches rows to records.
        return [self::RECORD_KEY => ['nullable', static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_scalar($value)) {
                $fail(__('oriel::forms.relationship_item_key'));
            }
        }]];
    }

    /**
     * The defaultItems() bounds checks; a Builder has no defaultItems().
     *
     * @param  array<string, mixed>  $props
     */
    private function guardDefaultItems(array $props): void
    {
        $min = is_int($props['minItems'] ?? null) ? $props['minItems'] : null;
        $max = is_int($props['maxItems'] ?? null) ? $props['maxItems'] : null;
        $count = $this->resolvedDefaultItems();

        if ($max !== null && $this->itemState === null && $count > $max && ! $this->countIsDecidedLater('maxItems')) {
            throw new InvalidArgumentException('defaultItems('.$count.') is above maxItems('.$max.'), so the field would render over its own limit.');
        }

        if ($min !== null && $this->itemState === null && $count < $min && ! $this->countIsDecidedLater('minItems')) {
            throw new InvalidArgumentException('defaultItems('.$count.') is below minItems('.$min.'), so the field would render under its own limit.');
        }
    }

    #[\Override]
    protected function drawsInlineLabel(): bool
    {
        return false;
    }
}
