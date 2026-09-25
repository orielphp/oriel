<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Columns\Concerns\IsEditable;
use Oriel\Oriel\Schema\Columns\Contracts\Editable;
use Oriel\Oriel\Schema\Component;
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
 * table-wide array source (which already ships once), and a URL with no `{key}` (which would serve
 * every row the same options).
 *
 * The cell is always `{ value }`, the raw stored value rather than its label: the renderer seeds
 * the control from the value and resolves the label from the option list it holds.
 */
final class SelectColumn extends Column implements Editable
{
    use IsEditable;

    /** @var array<array-key, mixed>|Closure */
    private array|Closure $options = [];

    private string|Closure|null $optionsUrl = null;

    private ?Closure $getOptionLabelUsing = null;

    private string|Closure|null $placeholder = null;

    private bool|Closure $selectablePlaceholder = true;

    private bool|Closure $searchableOptions = false;

    private int|Closure|null $optionsSearchDebounce = null;

    /** @var list<Component> */
    private array $createOptionComponents = [];

    private string|Closure|null $createOptionUrl = null;

    private string|Closure|null $createOptionModalHeading = null;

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
     * v5's array overload is refused: on a form Select the array names the SQL columns a
     * relationship search ORs across, and a SelectColumn has no relationship source here, so there
     * is no column to name.
     */
    public function searchableOptions(bool|Closure $condition = true): static
    {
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
     * Whether the declared source resolves per row, which is whether it is a Closure (v5's own
     * predicate).
     */
    public function hasOptionsPerRecord(): bool
    {
        return $this->options instanceof Closure;
    }

    /** Whether the column declares any option source at all. */
    public function hasOptionSource(): bool
    {
        return $this->options instanceof Closure || $this->options !== [];
    }

    /**
     * Whether the option list is fetched per row instead of embedded. The resolved URL is the
     * wire's marker, so this reads the declaration.
     */
    public function hasLazyOptions(): bool
    {
        return $this->optionsUrl !== null;
    }

    /**
     * The declared option values for a row: the whitelist, re-derived per record. The
     * application's edit handler rejects any incoming value absent from it, so a client cannot
     * write a value the column never offered that row. Read from the builder, because the wire is
     * never the authority on what may be written.
     *
     * @return list<mixed>
     */
    public function optionValues(mixed $record = null): array
    {
        return OptionList::values($this->resolveOptions($record));
    }

    /**
     * The normalized option pairs for a row, the shape both the cell and the
     * options route answer in.
     *
     * @return list<array{value: mixed, label: mixed}>
     */
    public function optionPairs(mixed $record = null): array
    {
        return OptionList::normalize($this->resolveOptions($record));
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
        } else {
            $options = OptionList::normalize($this->resolveOptions());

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
     * A per-row source adds its own list here, or under the lazy mode only the pair for the value
     * this row holds, since a cell with no list has nothing else to render a label from. The pair
     * is omitted when the value is empty or resolves to nothing, and the renderer then shows the
     * raw value.
     */
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        $cell = ['value' => $value] + $this->cellDecoration($value, $record);

        if (! $this->hasOptionsPerRecord()) {
            return $cell;
        }

        if ($this->hasLazyOptions()) {
            $pair = $this->selectedPair($value, $record);

            return $pair === null ? $cell : $cell + ['selectedOptions' => [$pair]];
        }

        return $cell + ['options' => $this->optionPairs($record)];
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

        if (! $this->hasOptionsPerRecord()) {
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

        if (! str_contains($url, PlaceholderScope::KEY_PLACEHOLDER)) {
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
     * @return array<array-key, mixed>
     */
    private function resolveOptions(mixed $record = null): array
    {
        if (! $this->options instanceof Closure) {
            return $this->options;
        }

        if ($record === null) {
            throw new InvalidArgumentException(sprintf(
                'The select column "%s" resolves its options per row, so it needs the row\'s record. Pass the record you are serializing or validating against.',
                $this->key,
            ));
        }

        $options = $this->evaluate($this->options, [
            'record' => $record,
            $this->selfInjectionName() => $this,
        ]);

        return is_array($options) ? $options : [];
    }
}
