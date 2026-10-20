<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Columns\Concerns\HasOptionsRelationship;
use Oriel\Oriel\Schema\Columns\Concerns\IsEditable;
use Oriel\Oriel\Schema\Columns\Contracts\Editable;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasExtraInputAttributes;
use Oriel\Oriel\Schema\Concerns\CanDisableOptions;
use Oriel\Oriel\Schema\Support\OptionList;
use Oriel\Oriel\Schema\Support\PlaceholderScope;

/**
 * An inline select in a table cell, v5's SelectColumn. A selection commits immediately, as in v5.
 *
 * The option source's shape decides everything. An array source is table-wide: it serializes once
 * at column level and every row offers it. A Closure source is per row: it resolves once per cell
 * with that row's record and rides the cell, and the column carries `optionsPerRecord` so the
 * renderer knows where to look, as `urlPerRecord` does for a Closure `url()`. That is v5's rule
 * too: `hasDynamicOptions()` is `$this->options instanceof Closure`, and its write path binds the
 * record before it validates.
 *
 * The whitelist is re-derived from the same declaration at submit time, with the row's record, so
 * an out-of-row value is refused even though the client only saw its own row's set.
 * `Table::validateEdit()` runs it; a per-row column reached with no record throws rather than
 * falling back to a table-wide list, because a silently wider whitelist is the failure this design
 * removes.
 *
 * The options closure receives `record` and the column, never `state`, a deliberate divergence: v5
 * evaluates its options against the submitted value at validation time, so a closure keyed off
 * `$state` approves whatever it was given. A closure wanting the row's current value reads it off
 * the record, which cannot be forged; one declaring `$state` fails loudly.
 *
 * In the lazy mode, `optionsUrl()` points a per-row column at a route that serves the same
 * declared source (`Table::editOptions()`), so nothing is embedded per cell and the accepted set
 * still re-derives from the declaration. Refused: a URL with no source behind it, a URL over a
 * table-wide array source (which already ships once), and a per-row URL with no `{key}` (which
 * would serve every row the same options; a relationship's url may omit it, its set being
 * table-wide).
 *
 * The cell is always `{ value }`, the raw stored value rather than its label: the renderer seeds
 * the control from the value and resolves the label from the option list it holds.
 *
 * `disableOptionWhen()` greys options out and subtracts them from the whitelist in the same
 * place, so a disabled option can be held and shown but never written. A Closure condition makes
 * the list per row, v5's `hasDynamicOptions()`, since it may read the row's record.
 *
 * `optionsRelationship()` is the third source: a BelongsTo's related records, table-wide, with a
 * write accepted when its key exists in the same scoped query (see HasOptionsRelationship).
 */
final class SelectColumn extends Column implements Editable
{
    use CanDisableOptions;
    use HasExtraInputAttributes;
    use HasOptionsRelationship;
    use IsEditable;

    private const array POSITIONS = ['top', 'bottom'];

    private const int DEFAULT_OPTIONS_LIMIT = 50;

    /** @var array<array-key, mixed>|Closure */
    private array|Closure $options = [];

    private string|Closure|null $optionsUrl = null;

    private ?Closure $getOptionLabelUsing = null;

    private string|Closure|null $placeholder = null;

    private bool|Closure $selectablePlaceholder = true;

    private bool|Closure $searchableOptions = false;

    /** @var list<string>|null */
    private ?array $optionsSearchColumns = null;

    private int|Closure|null $optionsSearchDebounce = null;

    /** @var list<Component> */
    private array $createOptionComponents = [];

    private string|Closure|null $createOptionUrl = null;

    private string|Closure|null $createOptionModalHeading = null;

    private bool|Closure $rememberOptions = false;

    /** @var array<array-key, mixed>|null */
    private ?array $rememberedOptions = null;

    private bool|Closure $native = false;

    private string|Closure|null $position = null;

    private bool|Closure $wrapOptionLabels = true;

    private int|Closure|null $optionsLimit = null;

    private string|Closure|null $optionsLoadingMessage = null;

    private string|Closure|null $noOptionsMessage = null;

    private string|Closure|null $noOptionsSearchResultsMessage = null;

    private string|Closure|null $optionsSearchingMessage = null;

    public string $type {
        get => 'select';
    }

    public static function make(string $key): self
    {
        $column = new self($key);
        $column->configure();

        return $column;
    }

    /**
     * The option encoding, normalized through the shared OptionList: a value-to-label map, a list
     * of value and label pairs, or a plain scalar list. An array is table-wide; a Closure is per
     * row, resolved once per cell with that row's record, and the same declaration checks the
     * submitted value. See the class docblock for the injection set.
     *
     * @param  array<array-key, mixed>|Closure  $options
     */
    public function options(array|Closure $options): static
    {
        $this->options = $options;

        return $this;
    }

    /**
     * The route that serves this column's per-row options, the form select's `optionsUrl()` name
     * at cell scale. It carries `{key}` where the row key goes, asserted through the
     * PlaceholderScope::Row guard `updateStateUsing()` uses, so any other placeholder is refused
     * as it is written.
     *
     * The route answers `GET {url}?search=` with pairs. `Table::editOptions()` is the one line it
     * needs: the app resolves its own record, and the accessor re-runs this column's declared
     * source against it, so the route's answer and the whitelist are one declaration.
     */
    public function optionsUrl(string|Closure $url): static
    {
        if (is_string($url)) {
            PlaceholderScope::Row->assert($url);
        }

        $this->optionsUrl = $url;

        return $this;
    }

    /**
     * The label for the value a row holds, v5's `getOptionLabelUsing()`. It exists for the lazy
     * mode, where the cell has no option list to look a label up in. Without it the label falls
     * back to resolving the row's whole declared source, v5's own fallback, which costs what the
     * lazy mode was avoiding.
     */
    public function getOptionLabelUsing(Closure $callback): static
    {
        $this->getOptionLabelUsing = $callback;

        return $this;
    }

    /**
     * The empty-selection label, v5's placeholder. Rendered as a selectable empty option unless
     * selectablePlaceholder(false) removes it, which is how a column declares that clearing the
     * value is not allowed.
     */
    public function placeholder(string|Closure|null $placeholder): static
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    public function selectablePlaceholder(bool|Closure $condition = true): static
    {
        $this->selectablePlaceholder = $condition;

        return $this;
    }

    /**
     * Swaps the cell's listbox for a combobox with a filter input, v5's `searchableOptions()`. The
     * `Options` suffix is v5's: a Column already has `searchable()`, which puts the column into
     * the table's search.
     *
     * Where the search runs follows from the option source. A lazy column sends the term to the
     * `optionsUrl()` route, and `Table::editOptions()` answers from the declaration the whitelist
     * re-derives from. A table-wide or per-row list is already in the client, so the combobox
     * filters it there, as the form Select does.
     *
     * v5's array overload names the SQL columns a relationship search ORs across, overriding the
     * title attribute; a dot traverses a relation, through the shared OptionSearch. It is refused
     * on a column with no relationship search, which has no SQL to name them in.
     *
     * @param  bool|list<string>|Closure  $condition
     */
    public function searchableOptions(bool|array|Closure $condition = true): static
    {
        if (is_array($condition)) {
            if ($condition === []) {
                throw new InvalidArgumentException(sprintf('The select column "%s" declares searchableOptions([]) with no columns to search; pass the columns, or call searchableOptions() to search the title attribute.', $this->key));
            }

            $this->optionsSearchColumns = $condition;
            $this->searchableOptions = true;

            return $this;
        }

        $this->optionsSearchColumns = null;
        $this->searchableOptions = $condition;

        return $this;
    }

    /**
     * How long the combobox waits before sending a search term, v5's name and its default of
     * 1000ms. Omitted at the default.
     */
    public function optionsSearchDebounce(int|Closure $debounce): static
    {
        $this->optionsSearchDebounce = $debounce;

        return $this;
    }

    public function hasSearchableOptions(): bool
    {
        return (bool) $this->evaluate($this->searchableOptions);
    }

    /**
     * A form for creating a new option from inside a cell, the form select's create-option surface
     * at cell scale. Past v5 deliberately: v5's SelectColumn has none. It uses the form select's
     * names, so an author moving between a form select and a table cell writes the same thing.
     *
     * The fields ride the serialized `createOption` object rather than a named slot, because a
     * Column is not a Component and has no slots.
     *
     * @param  list<Component>  $components
     */
    public function createOptionForm(array $components): static
    {
        if ($components === []) {
            throw new InvalidArgumentException(sprintf(
                'The select column "%s" declares createOptionForm() with no fields; a create modal needs at least one field to fill.',
                $this->key,
            ));
        }

        $this->createOptionComponents = $components;

        return $this;
    }

    /**
     * The route the create form submits to, which validates, creates, flashes the pair with
     * CreatedOption::make() and redirects back. It may carry `{key}`, since a cell's create
     * happens for one row and an author may want the parent in the url; the PlaceholderScope::Row
     * rule every column url obeys.
     */
    public function createOptionUrl(string|Closure $url): static
    {
        if (is_string($url)) {
            PlaceholderScope::Row->assert($url);
        }

        $this->createOptionUrl = $url;

        return $this;
    }

    /**
     * The create modal's heading, the form select's name. As there, it is the only chrome setter
     * that ports: v5 reaches a submit label and a width only through an Action-mutating closure,
     * which is refused.
     */
    public function createOptionModalHeading(string|Closure $heading): static
    {
        $this->createOptionModalHeading = $heading;

        return $this;
    }

    /**
     * Resolves the option source once and reuses it for every later row's display, v5's
     * `rememberOptions()`, which caches `getOptions()` on the column instance.
     *
     * The cost is staleness, and it is v5's: a per-row Closure then shows every row the FIRST
     * record's list. It suits a Closure that reads no record (a lookup table built per request),
     * not one that does. Past v5, `validateEdit()` never reads the memo for a Closure source: it
     * resolves the row being written, so one row cannot write another's options. Disable
     * conditions are still evaluated per row.
     */
    public function rememberOptions(bool|Closure $condition = true): static
    {
        $this->rememberOptions = $condition;

        return $this;
    }

    /**
     * A native `<select>` in the cell, v5's `native()`. v5 defaults it on; Oriel keeps its listbox
     * as the default and opts in. `searchableOptions()` wins, as v5's `isNative = ! searchable &&
     * native` has it, since a native select has no filter input.
     */
    public function native(bool|Closure $condition = true): static
    {
        $this->native = $condition;

        return $this;
    }

    /**
     * The side the dropdown opens on, v5's `position()`: `top` or `bottom`, and v5 stops flipping
     * it once set. Null restores the default, which opens where there is room.
     */
    public function position(string|Closure|null $position): static
    {
        if (is_string($position)) {
            $this->assertPosition($position);
        }

        $this->position = $position;

        return $this;
    }

    /** v5's `wrapOptionLabels()`, on by default; `false` truncates a long label to one line. */
    public function wrapOptionLabels(bool|Closure $condition = true): static
    {
        $this->wrapOptionLabels = $condition;

        return $this;
    }

    /**
     * How many options are shown at once, v5's `optionsLimit()` (default 50). It caps the
     * relationship search and a searchable relationship's preload, the options route's answer,
     * and, once declared, the list the cell draws. It never caps what a write may choose.
     */
    public function optionsLimit(int|Closure $limit): static
    {
        if (is_int($limit)) {
            $this->assertOptionsLimit($limit);
        }

        $this->optionsLimit = $limit;

        return $this;
    }

    /**
     * v5's four message strings, each overriding the table's own word for one state of the cell's
     * list: fetching it, empty, no match for the term, and fetching a match for the term. Strings
     * only; v5 also takes Htmlable, which would be an unbelted markup sink.
     */
    public function optionsLoadingMessage(string|Closure|null $message): static
    {
        $this->optionsLoadingMessage = $message;

        return $this;
    }

    public function noOptionsMessage(string|Closure|null $message): static
    {
        $this->noOptionsMessage = $message;

        return $this;
    }

    public function noOptionsSearchResultsMessage(string|Closure|null $message): static
    {
        $this->noOptionsSearchResultsMessage = $message;

        return $this;
    }

    public function optionsSearchingMessage(string|Closure|null $message): static
    {
        $this->optionsSearchingMessage = $message;

        return $this;
    }

    /**
     * Whether the declared source resolves per row: a Closure source, or a Closure disable
     * condition, either of which may read the row (v5's `hasDynamicOptions()`).
     */
    public function hasOptionsPerRecord(): bool
    {
        return $this->options instanceof Closure || $this->hasDynamicDisabledOptions();
    }

    /** Whether the column declares any option source at all. */
    public function hasOptionSource(): bool
    {
        return $this->options instanceof Closure || $this->options !== [] || $this->hasOptionsRelationship();
    }

    /**
     * Whether the option list is fetched per row instead of embedded. The resolved URL is the
     * wire's marker, so this reads the declaration.
     */
    public function hasLazyOptions(): bool
    {
        return $this->optionsUrl !== null;
    }

    /** The control the cell draws is native: asked for, and not overruled by a search box. */
    public function isNative(): bool
    {
        return ! $this->hasSearchableOptions() && (bool) $this->evaluate($this->native);
    }

    public function areOptionsRemembered(): bool
    {
        return (bool) $this->evaluate($this->rememberOptions);
    }

    /**
     * The values a row may write: its declared options less the disabled ones, re-derived per
     * record. Read from the builder, because the wire is never the authority on what may be
     * written. A relationship column's accepted set is not a list (see acceptedValue()); this
     * returns the values of the list it embeds.
     *
     * @return list<mixed>
     */
    public function optionValues(mixed $record = null): array
    {
        return array_values(array_map(
            static fn (array $pair): mixed => $pair['value'],
            array_filter($this->optionPairs($record), static fn (array $pair): bool => ! isset($pair['disabled'])),
        ));
    }

    /**
     * The normalized option pairs for a row, the shape both the cell and the options route answer
     * in, a disabled option flagged on its pair.
     *
     * @return list<array{value: mixed, label: mixed, disabled?: true}>
     */
    public function optionPairs(mixed $record = null): array
    {
        return $this->pairsFor($record, useMemo: true);
    }

    /**
     * @return list<array{value: mixed, label: mixed, disabled?: true}>
     */
    private function pairsFor(mixed $record, bool $useMemo): array
    {
        if ($record === null && $this->hasOptionsPerRecord()) {
            throw new InvalidArgumentException(sprintf(
                'The select column "%s" resolves its options per row, so it needs the row\'s record. Pass the record you are serializing or validating against.',
                $this->key,
            ));
        }

        $pairs = OptionList::normalize($this->resolveOptions($record, $useMemo));

        foreach ($pairs as $pair) {
            if (! is_scalar($pair['label'])) {
                throw new InvalidArgumentException(sprintf(
                    'The select column "%s" declares the option "%s" with a %s label. Labels are text; v5\'s grouped encoding (a group name keyed to its options) is not supported, so flatten the groups into one value-to-label map.',
                    $this->key,
                    is_scalar($pair['value']) ? (string) $pair['value'] : get_debug_type($pair['value']),
                    get_debug_type($pair['label']),
                ));
            }
        }

        return $this->markDisabledOptions($pairs, ['record' => $record, $this->selfInjectionName() => $this]);
    }

    /**
     * The value a submitted one writes to this row, as `['value' => ...]`, or null when it may
     * not: an offered, enabled option, or for a relationship a key the scoped related query holds
     * and no condition disables. The value returned is the DECLARED one (the option's own value,
     * the related record's own key), never the spelling that was posted, so a disable condition,
     * the rules, the hooks and the write all see the stored type. Only a string or an int names an
     * option; a JSON string "3" matches an int key 3, while `true`, `1.0` or `" 3"` match nothing.
     * Empty is a choice only while the placeholder is selectable.
     *
     * A remembered Closure source is resolved afresh for the row here: the memo is a display
     * cost, and checking a write against another row's list would let one row write another's
     * options.
     *
     * @return array{value: mixed}|null
     */
    public function acceptedValue(mixed $value, mixed $record): ?array
    {
        if ($value === null || $value === '') {
            return $this->allowsEmptySelection() ? ['value' => $value] : null;
        }

        if (! is_int($value) && ! is_string($value)) {
            return null;
        }

        $injections = ['record' => $record, $this->selfInjectionName() => $this];

        if ($this->hasOptionsRelationship()) {
            $related = $this->scopedRelatedRecord($value);

            if ($related === null) {
                return null;
            }

            $key = $related->getAttribute($this->optionsRelation()->getOwnerKeyName());

            return $this->isOptionDisabled($key, $this->relatedOptionLabel($related), $injections) ? null : ['value' => $key];
        }

        foreach ($this->pairsFor($record, useMemo: ! $this->options instanceof Closure) as $pair) {
            if ((is_int($pair['value']) || is_string($pair['value'])) && (string) $pair['value'] === (string) $value) {
                return isset($pair['disabled']) ? null : ['value' => $pair['value']];
            }
        }

        return null;
    }

    /**
     * The options route's answer: the row's options narrowed by the term on the label,
     * case-insensitively, or for a relationship the related query searched in SQL, then capped.
     *
     * @return list<array{value: mixed, label: mixed, disabled?: true}>
     */
    public function searchOptionPairs(mixed $record, string $search): array
    {
        if ($this->hasOptionsRelationship()) {
            if ($record === null && $this->hasOptionsPerRecord()) {
                throw new InvalidArgumentException(sprintf(
                    'The select column "%s" resolves its options per row, so it needs the row\'s record. Pass the record you are serializing or validating against.',
                    $this->key,
                ));
            }

            return $this->markDisabledOptions(
                $this->relationshipPairs($search, $this->resolvedOptionsLimit()),
                ['record' => $record, $this->selfInjectionName() => $this],
            );
        }

        $pairs = $this->optionPairs($record);

        if ($search !== '') {
            $pairs = array_values(array_filter(
                $pairs,
                static fn (array $pair): bool => is_scalar($pair['label'])
                    && str_contains(mb_strtolower((string) $pair['label']), mb_strtolower($search)),
            ));
        }

        $limit = $this->declaredOptionsLimit();

        return $limit === null ? $pairs : array_slice($pairs, 0, $limit);
    }

    /**
     * Whether clearing the value is permitted. The selectable placeholder offers "no value" as a
     * choice, so removing it declares that the value may never be emptied; the server check reads
     * the same flag rather than trusting the client to have hidden the option.
     */
    public function allowsEmptySelection(): bool
    {
        return (bool) $this->evaluate($this->selectablePlaceholder);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $column = [...parent::toArray(), ...$this->editableWire()];

        if ($this->hasOptionsRelationship() && ($this->options instanceof Closure || $this->options !== [])) {
            throw new InvalidArgumentException(sprintf(
                'The select column "%s" declares both options() and optionsRelationship(); they are mutually exclusive.',
                $this->key,
            ));
        }

        $this->guardRelationshipModes();

        // The lazy url's guards run first when one is declared, so an author who wrote
        // optionsUrl() reads why that is refused rather than the generic no-options message.
        $optionsUrl = $this->resolveOptionsUrl();

        if (! $this->hasOptionSource()) {
            throw new InvalidArgumentException(sprintf(
                'The select column "%s" declares no options.',
                $this->key,
            ));
        }

        if ($this->hasOptionsPerRecord()) {
            // A per-row source ships nothing at column level: each cell carries its own list or
            // fetches it. The marker is positive and absent otherwise, because Vue coerces an
            // absent boolean prop to false.
            $column['optionsPerRecord'] = true;
        } elseif ($this->hasOptionsRelationship()) {
            // Walked even when lazy, so a misdeclared relation is loud here and not a 500 on the
            // first open. An empty related table is data, not a misdeclaration, so it is not
            // refused; a lazy one embeds nothing.
            $this->optionsRelation();
            $this->relationshipTitleAttribute();

            if ($optionsUrl === null) {
                $column['options'] = $this->optionPairs();
            }
        } else {
            $options = $this->optionPairs();

            if ($options === []) {
                throw new InvalidArgumentException(sprintf(
                    'The select column "%s" declares no options.',
                    $this->key,
                ));
            }

            $column['options'] = $options;
        }

        if ($optionsUrl !== null) {
            $column['optionsUrl'] = $optionsUrl;
        }

        $placeholder = $this->placeholder instanceof Closure
            ? $this->evaluate($this->placeholder)
            : $this->placeholder;

        if (is_string($placeholder) && $placeholder !== '') {
            $column['placeholder'] = $placeholder;
        }

        // True is the default (an empty option is offered), so only the opt-out reaches the wire.
        if (! (bool) $this->evaluate($this->selectablePlaceholder)) {
            $column['selectablePlaceholder'] = false;
        }

        $searchable = $this->hasSearchableOptions();
        $debounce = $this->evaluate($this->optionsSearchDebounce);

        // A debounce with no search box to type into would be an inert control, so it is refused.
        // At serialization, not the setter, because the author chooses the chaining order.
        if (! $searchable && $debounce !== null) {
            throw new InvalidArgumentException(sprintf(
                'The select column "%s" declares optionsSearchDebounce() without searchableOptions(); there is no search term to debounce.',
                $this->key,
            ));
        }

        if ($searchable) {
            $column['searchableOptions'] = true;
        }

        // v5's own default is 1000ms, so only a departure from it travels.
        if ($debounce !== null && $debounce !== 1000) {
            $column['optionsSearchDebounce'] = $debounce;
        }

        $column = [...$column, ...$this->presentationWire($optionsUrl !== null), ...$this->messagesWire($searchable, $optionsUrl !== null)];

        $createOption = $this->resolveCreateOption();

        if ($createOption !== null) {
            $column['createOption'] = $createOption;
        }

        return $column;
    }

    /**
     * The select cell: `{ value }`, the raw stored value, never the formatted label, so the
     * control seeds from the value the whitelist is expressed in.
     *
     * Under the lazy mode the cell carries only the pair for the value this row holds, since a
     * cell with no list has nothing else to render a label from; a per-row source otherwise adds
     * its own list; a relationship list adds the held pair when the (capped) list leaves it out.
     * The pair is omitted when the value is empty or resolves to nothing, and the renderer then
     * shows the raw value.
     */
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        $cell = ['value' => $value] + $this->cellDecoration($value, $record) + $this->disabledCell($record);

        if ($this->hasLazyOptions()) {
            $pair = $this->selectedPair($value, $record);

            return $pair === null ? $cell : $cell + ['selectedOptions' => [$pair]];
        }

        $listed = $this->hasOptionsPerRecord() ? $this->optionPairs($record) : null;

        if ($listed !== null) {
            $cell += ['options' => $listed];
        }

        if (! $this->hasOptionsRelationship() || ! is_scalar($value) || $value === '') {
            return $cell;
        }

        foreach ($listed ?? $this->optionPairs() as $pair) {
            if (is_scalar($pair['value']) && (string) $pair['value'] === (string) $value) {
                return $cell;
            }
        }

        $pair = $this->selectedPair($value, $record);

        return $pair === null ? $cell : $cell + ['selectedOptions' => [$pair]];
    }

    /**
     * The pair for the value a row holds, or null when there is nothing to name: the resolver
     * first, then the row's declared source, v5's fallback order.
     *
     * @return array{value: mixed, label: mixed}|null
     */
    private function selectedPair(mixed $value, mixed $record): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($this->getOptionLabelUsing !== null) {
            $label = $this->evaluate($this->getOptionLabelUsing, [
                'state' => $value,
                'record' => $record,
                $this->selfInjectionName() => $this,
            ]);

            return $label === null ? null : ['value' => $value, 'label' => $label];
        }

        if ($this->hasOptionsRelationship()) {
            $label = $this->heldRelatedLabel($value, $record);

            return $label === null ? null : ['value' => $value, 'label' => $label];
        }

        foreach ($this->optionPairs($record) as $pair) {
            if (is_scalar($pair['value']) && is_scalar($value) && (string) $pair['value'] === (string) $value) {
                return $pair;
            }
        }

        return null;
    }

    /**
     * The create-option chrome, or null when the column declares none. A form with no url has
     * nowhere to submit, and a url or heading with no form describes a modal that can never open,
     * so both are refused.
     *
     * @return array{url: string, label: string, heading: string, fields: list<array<string, mixed>>}|null
     */
    private function resolveCreateOption(): ?array
    {
        if ($this->createOptionComponents === []) {
            if ($this->createOptionUrl !== null || $this->createOptionModalHeading !== null) {
                throw new InvalidArgumentException(sprintf(
                    'The select column "%s" declares create-option chrome without createOptionForm(), so the modal it describes can never open.',
                    $this->key,
                ));
            }

            return null;
        }

        if ($this->createOptionUrl === null) {
            throw new InvalidArgumentException(sprintf(
                'The select column "%s" declares createOptionForm() without createOptionUrl(), so the form has nowhere to submit. Point it at a route that creates the record and flashes CreatedOption::make().',
                $this->key,
            ));
        }

        $url = $this->evaluate($this->createOptionUrl);

        if (! is_string($url) || $url === '') {
            throw new InvalidArgumentException(sprintf(
                'The select column "%s" resolved createOptionUrl() to something other than a non-empty string.',
                $this->key,
            ));
        }

        PlaceholderScope::Row->assert($url);

        $heading = $this->createOptionModalHeading === null
            ? $this->chrome('forms.create_option_heading')
            : $this->evaluate($this->createOptionModalHeading);

        return [
            'url' => $url,
            'label' => $this->chrome('forms.create_option_label'),
            'heading' => is_string($heading) && $heading !== '' ? $heading : $this->chrome('forms.create_option_heading'),
            'fields' => array_map(static fn (Component $component): array => $component->toNode(), $this->createOptionComponents),
        ];
    }

    /**
     * The lazy URL, with the three refusals that keep it honest. All three fire at serialization
     * rather than in the setter, because each concerns a companion declaration whose absence a
     * fluent chain cannot decide earlier.
     */
    private function resolveOptionsUrl(): ?string
    {
        if ($this->optionsUrl === null) {
            return null;
        }

        if (! $this->hasOptionSource()) {
            throw new InvalidArgumentException(sprintf(
                'The select column "%s" declares optionsUrl() with no options() source, so the server cannot re-derive what a submitted value must belong to. Declare the source the route serves (Table::editOptions() runs it), or drop the url.',
                $this->key,
            ));
        }

        if (! $this->hasOptionsPerRecord() && ! $this->hasOptionsRelationship()) {
            throw new InvalidArgumentException(sprintf(
                'The select column "%s" declares optionsUrl() over a table-wide options() array, which already ships once for the whole table, so fetching it per row costs a request and saves nothing. Give options() a Closure to make the source per row, or drop the url.',
                $this->key,
            ));
        }

        $url = $this->evaluate($this->optionsUrl);

        if (! is_string($url) || $url === '') {
            throw new InvalidArgumentException(sprintf(
                'The select column "%s" resolved optionsUrl() to something other than a non-empty string.',
                $this->key,
            ));
        }

        // A relationship's related set is table-wide, so its url may serve every row alike.
        if ($this->hasOptionsPerRecord() && ! str_contains($url, PlaceholderScope::KEY_PLACEHOLDER)) {
            throw new InvalidArgumentException(sprintf(
                'The select column "%s" resolved optionsUrl() to "%s", which carries no %s placeholder, so every row would ask for the same options.',
                $this->key,
                $url,
                PlaceholderScope::KEY_PLACEHOLDER,
            ));
        }

        return $url;
    }

    /**
     * The raw source for a row, from the memo when remembered.
     *
     * @return array<array-key, mixed>
     */
    private function resolveOptions(mixed $record = null, bool $useMemo = true): array
    {
        if ($useMemo && $this->rememberedOptions !== null && $this->areOptionsRemembered()) {
            return $this->rememberedOptions;
        }

        $options = match (true) {
            $this->hasOptionsRelationship() => $this->relationshipPairs(null, $this->hasSearchableOptions() ? $this->resolvedOptionsLimit() : null),
            $this->options instanceof Closure => $this->evaluate($this->options, [
                'record' => $record,
                $this->selfInjectionName() => $this,
            ]),
            default => $this->options,
        };

        $options = is_array($options) ? $options : [];

        if ($useMemo && $this->areOptionsRemembered()) {
            $this->rememberedOptions = $options;
        }

        return $options;
    }

    /**
     * The relationship modes v5 accepts and cannot serve, refused naming the fix.
     */
    private function guardRelationshipModes(): void
    {
        if (! $this->hasOptionsRelationship()) {
            foreach (['preloadOptions()' => $this->preloadOptions, 'forceOptionsSearchCaseInsensitive()' => $this->optionsSearchForcedCaseInsensitive, 'searchableOptions([...])' => $this->optionsSearchColumns] as $setter => $value) {
                if ($value !== null) {
                    throw new InvalidArgumentException(sprintf('The select column "%s" declares %s without optionsRelationship(), and only a relationship source reads it.', $this->key, $setter));
                }
            }

            return;
        }

        $searchable = $this->hasSearchableOptions();
        $preloaded = $this->preloadsRelationshipOptions();
        $lazy = $this->hasLazyOptions();

        if ($preloaded && $lazy) {
            throw new InvalidArgumentException(sprintf('The select column "%s" declares preloadOptions() and optionsUrl(): a preloaded list rides the column, so the url would never be asked. Drop one.', $this->key));
        }

        if ($searchable && ! $preloaded && ! $lazy) {
            throw new InvalidArgumentException(sprintf('The select column "%s" is a searchable relationship column that does not preload, so its options come from the options route, and it has none. Give it optionsUrl() (a route answering Table::editOptions()), or call preloadOptions() to embed them.', $this->key));
        }

        if ($this->preloadOptions !== null && ! $searchable && ! $preloaded) {
            throw new InvalidArgumentException(sprintf('The select column "%s" declares preloadOptions(false) without searchableOptions(), which would do nothing: a column that is not searchable embeds its whole list. Add searchableOptions(), or drop preloadOptions(false).', $this->key));
        }

        if ($this->optionsSearchColumns !== null && ! $lazy) {
            throw new InvalidArgumentException(sprintf('The select column "%s" names search columns, which only the relationship search through optionsUrl() reads; a preloaded list is filtered in the client on its labels.', $this->key));
        }

        if ($this->optionsSearchForcedCaseInsensitive !== null && ! ($searchable && $lazy)) {
            throw new InvalidArgumentException(sprintf('The select column "%s" declares forceOptionsSearchCaseInsensitive(), which only the relationship search reads, and this column runs none: it needs searchableOptions() and optionsUrl().', $this->key));
        }
    }

    /**
     * native, position, wrapOptionLabels and optionsLimit, each only when it departs from the
     * default. A native select draws the browser's own list, so a side or a wrap on it would be
     * inert, and it has no open to fetch a lazy list on; all three are refused.
     *
     * @return array<string, mixed>
     */
    private function presentationWire(bool $lazy): array
    {
        $wire = [];
        $position = $this->evaluate($this->position);
        $wraps = (bool) $this->evaluate($this->wrapOptionLabels);

        if ($position !== null) {
            $this->assertPosition($position);
        }

        if ($this->isNative()) {
            foreach (['optionsUrl()' => $lazy, 'position()' => $position !== null, 'wrapOptionLabels(false)' => ! $wraps, 'optionsLimit()' => $this->optionsLimit !== null] as $setter => $declared) {
                if ($declared) {
                    throw new InvalidArgumentException(sprintf('The select column "%s" declares native() with %s, which a native select cannot honour: the browser draws its list, where it likes, and it has no open to fetch on.', $this->key, $setter));
                }
            }

            $wire['native'] = true;
        }

        if (is_string($position)) {
            $wire['position'] = $position;
        }

        if (! $wraps) {
            $wire['wrapOptionLabels'] = false;
        }

        $limit = $this->declaredOptionsLimit();

        if ($limit !== null) {
            $wire['optionsLimit'] = $limit;
        }

        return $wire;
    }

    /**
     * The four message strings, each refused where its state can never be reached, the debounce's
     * rule: loading and searching need the options route, no-results a search box, and empty a
     * list that can be empty (per row, related, or fetched).
     *
     * @return array<string, string>
     */
    private function messagesWire(bool $searchable, bool $lazy): array
    {
        $reachable = [
            'optionsLoadingMessage' => [$this->optionsLoadingMessage, $lazy],
            'noOptionsMessage' => [$this->noOptionsMessage, $lazy || $this->hasOptionsPerRecord() || $this->hasOptionsRelationship()],
            'noOptionsSearchResultsMessage' => [$this->noOptionsSearchResultsMessage, $searchable],
            'optionsSearchingMessage' => [$this->optionsSearchingMessage, $searchable && $lazy],
        ];

        $wire = [];

        foreach ($reachable as $name => [$declared, $canShow]) {
            if ($declared === null) {
                continue;
            }

            if (! $canShow) {
                throw new InvalidArgumentException(sprintf('The select column "%s" declares %s() for a state its cell never reaches, so the string could never show.', $this->key, $name));
            }

            $message = $this->evaluate($declared);

            if ($message === null) {
                continue;
            }

            if (! is_string($message)) {
                throw new InvalidArgumentException(sprintf('The select column "%s" resolved %s() to %s; it takes a plain string, never markup.', $this->key, $name, get_debug_type($message)));
            }

            if ($message !== '') {
                $wire[$name] = $message;
            }
        }

        return $wire;
    }

    private function assertPosition(mixed $position): void
    {
        if (! in_array($position, self::POSITIONS, true)) {
            throw new InvalidArgumentException(sprintf('The select column "%s" was given the position "%s"; a dropdown opens on the "top" or the "bottom", as in v5.', $this->key, is_scalar($position) ? (string) $position : get_debug_type($position)));
        }
    }

    private function assertOptionsLimit(mixed $limit): void
    {
        if (! is_int($limit) || $limit < 1) {
            throw new InvalidArgumentException(sprintf('The select column "%s" was given optionsLimit() of %s; it takes a whole number of options, at least one.', $this->key, is_scalar($limit) ? (string) $limit : get_debug_type($limit)));
        }
    }

    private function declaredOptionsLimit(): ?int
    {
        if ($this->optionsLimit === null) {
            return null;
        }

        $limit = $this->evaluate($this->optionsLimit);
        $this->assertOptionsLimit($limit);

        /** @var int $limit */
        return $limit;
    }

    private function resolvedOptionsLimit(): int
    {
        return $this->declaredOptionsLimit() ?? self::DEFAULT_OPTIONS_LIMIT;
    }
}
