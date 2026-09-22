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
 * An inline select in a table cell (ADR-0033 C2), Filament v5's SelectColumn.
 * A selection commits immediately, as it does in v5.
 *
 * THE OPTION SOURCE, AND WHY ITS SHAPE DECIDES EVERYTHING (ADR-0061 V1).
 *
 * An array source is table-wide: it serializes once at column level and every
 * row offers it, which is the shipped ADR-0033 behaviour, unchanged.
 *
 * A Closure source is PER ROW. It resolves once per cell with that row's record
 * injected and rides the cell, and the column carries `optionsPerRecord` so the
 * renderer knows where to look. That split is the one ADR-0033 L1 already drew
 * for a Closure `url()` and `urlPerRecord`, and it is v5's own rule too: v5's
 * `hasDynamicOptions()` is literally `$this->options instanceof Closure`
 * (SelectColumn.php:507-514 at v5.7.6), and its write path binds the record
 * before it validates (`HasColumns.php:55-68`).
 *
 * THE BOUNDARY THIS BUYS, which is the point of the record (ADR-0061 D2). The
 * ADR-0033 D2 whitelist is re-derived from this same declaration at submit time,
 * with the row's record, so an out-of-row value is refused even though the
 * client only ever saw its own row's set. `Table::validateEdit()` runs it; a
 * per-row column reached with no record throws rather than quietly falling back
 * to a table-wide list, because a silently wider whitelist is the failure this
 * design exists to remove.
 *
 * WHAT THE OPTIONS CLOSURE RECEIVES, and one deliberate divergence. `record` and
 * the column, never `state`. v5 evaluates its options against the SUBMITTED
 * value at validation time (`CanBeValidated::validate()` swaps the state
 * accessor to the raw input), so a closure keyed off `$state` there approves
 * whatever it was given. Oriel injects the record only: a closure that wants the
 * row's current value reads it off the record, which cannot be forged. A closure
 * declaring `$state` fails loudly at evaluation rather than resolving to
 * something surprising.
 *
 * THE LAZY MODE. `optionsUrl()` points a per-row column at a route that serves
 * the SAME declared source (`Table::editOptions()`), so nothing is embedded per
 * cell and the accepted set still re-derives from the declaration. Three shapes
 * are refused rather than shipped broken: a URL with no source behind it (the
 * ADR-0054 rule, extended — the answer to a URL the server cannot re-resolve is
 * to refuse the URL, not to drop the check), a URL over a table-wide array
 * source (which already ships once for the whole table, so laziness buys
 * nothing), and a URL with no `{key}` (which would serve every row the same
 * options).
 *
 * The cell is always structured: `{ value }` (ADR-0024 D2), carrying the raw
 * stored value rather than its label, because the renderer needs the value to
 * seed the control and resolves the label from the option list it holds.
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
     * The ADR-0006 option encoding, normalized through the shared OptionList:
     * an associative value-to-label map, an explicit list of value and label
     * pairs, or a plain scalar list.
     *
     * An array is table-wide. A Closure is PER ROW: it resolves once per cell
     * with that row's record, and the same declaration is what the submitted
     * value is checked against (ADR-0061 D2). See the class docblock for the
     * injection set and the divergence it records.
     *
     * @param  array<array-key, mixed>|Closure  $options
     */
    public function options(array|Closure $options): static
    {
        $this->options = $options;

        return $this;
    }

    /**
     * The route that serves this column's per-row options, following the shipped
     * `optionsUrl()` name (ADR-0031 D1) at cell scale. It carries `{key}` where
     * the row key goes, asserted here through the same PlaceholderScope::Row
     * guard `updateStateUsing()` uses, so any other placeholder is refused the
     * moment it is written.
     *
     * The route answers `GET {url}?search=` with the ADR-0006 pairs encoding.
     * `Table::editOptions()` is the one line it needs: the app resolves its own
     * record, and the accessor re-runs this column's declared source against it,
     * so the route's answer and the whitelist are one declaration.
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
     * The label for the value a row currently holds, Filament's name for the same
     * resolver (`getOptionLabelUsing()`, SelectColumn.php:180 at v5.7.6).
     *
     * It exists for the lazy mode, where the cell has no option list to look a
     * label up in. Without it the label falls back to resolving the row's whole
     * declared source and finding the value there, which is v5's own fallback
     * (`:392-418`) and costs exactly what the lazy mode was avoiding, so a lazy
     * column over an expensive source wants this.
     */
    public function getOptionLabelUsing(Closure $callback): static
    {
        $this->getOptionLabelUsing = $callback;

        return $this;
    }

    /**
     * The empty-selection label, Filament's placeholder. Rendered as a
     * selectable empty option unless selectablePlaceholder(false) removes it,
     * which is how a column declares that clearing the value is not allowed.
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
     * Swaps the cell's presentation from the listbox to a combobox with a filter
     * input, Filament v5's `searchableOptions()`. The name is v5's own and it
     * carries the `Options` suffix for the reason v5 gives it one: a Column
     * already has `searchable()`, which puts the COLUMN into the table's search,
     * and the two would collide on one class.
     *
     * WHERE THE SEARCH RUNS is decided by the option source and needs no second
     * setter. A lazy column sends the term to the route `optionsUrl()` names, and
     * `Table::editOptions()` answers it from the same declaration the whitelist
     * re-derives from. A table-wide or per-row list is already in the client, so
     * the combobox filters it there, which is the rule the form Select follows
     * (`orielOptionsCombobox.ts` skips its own filter whenever the server has
     * already narrowed the list).
     *
     * V5'S ARRAY OVERLOAD IS REFUSED WITH ITS SEAM NAMED. On a form Select the
     * array names the SQL columns a relationship search ORs across (ADR-0061 V2).
     * A SelectColumn has no relationship source in either project: v5's own array
     * form only reaches `optionsRelationship()`, which is a separate unbuilt
     * member of this row, and Oriel's search runs over declared label pairs,
     * where there is no column to name. Accepting the array would take an
     * argument this column can do nothing with.
     */
    public function searchableOptions(bool|Closure $condition = true): static
    {
        $this->searchableOptions = $condition;

        return $this;
    }

    /**
     * How long the combobox waits before sending a search term, v5's own name
     * and its own default of 1000ms (`SelectColumn.php:68` at v5.8.4).
     *
     * It is omitted from the wire at the default, so a searchable cell that never
     * touches it stays as small as one that cannot search at all.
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
     * A form for creating a new option from inside a cell (ADR-0061 D5), the
     * ADR-0046 create-option surface at cell scale.
     *
     * PAST v5, DELIBERATELY. v5's SelectColumn has no create-option surface at
     * all: the whole family lives on the form Select. This ships on the
     * maintainer's election, with the names ADR-0046 already established, so an
     * author moving between a form select and a table cell writes the same thing.
     *
     * The fields ride the serialized `createOption` object rather than a named
     * slot, because a Column is not a Component and has no slots; the renderer
     * assembles the same action-shaped modal node from them either way.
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
     * The route the create form submits to, which validates, creates, flashes the
     * pair with CreatedOption::make() and redirects back. It may carry `{key}`,
     * because a cell's create happens in the context of one row and an author may
     * want the parent in the url (a row-scoped collection); the same
     * PlaceholderScope::Row rule every other column url obeys.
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
     * The create modal's heading, following Filament's name for the form-select
     * equivalent. As there, it is the only chrome setter that ports: v5 reaches a
     * submit label and a width only through the Action-mutating closure ADR-0046
     * and ADR-0053 both refused.
     */
    public function createOptionModalHeading(string|Closure $heading): static
    {
        $this->createOptionModalHeading = $heading;

        return $this;
    }

    /**
     * Whether the declared source resolves per row rather than table-wide, which
     * is exactly whether it is a Closure (v5's own predicate).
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
     * Whether the option list is fetched per row instead of embedded. The
     * resolved URL is the wire's own marker, so this reads the declaration.
     */
    public function hasLazyOptions(): bool
    {
        return $this->optionsUrl !== null;
    }

    /**
     * The declared option values for a row: the ADR-0033 D2 whitelist, re-derived
     * per record (ADR-0061 D2). The application's edit handler compares an
     * incoming value against this and rejects anything absent, so a client cannot
     * write a value the column never offered THAT ROW. Read from the builder
     * rather than the wire, because the wire is never the authority on what may
     * be written.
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
     * Whether clearing the value is permitted (ADR-0033 D2). The selectable
     * placeholder is what offers "no value" as a choice, so removing it is how
     * a column declares that its value may never be emptied; the server side
     * check reads the same flag rather than trusting the client to have hidden
     * the option.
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

        // The lazy url's guards run FIRST when one is declared, so an author who
        // wrote optionsUrl() reads why THAT is refused rather than the generic
        // no-options message, which names the wrong half of what they wrote.
        $optionsUrl = $this->resolveOptionsUrl();

        if (! $this->hasOptionSource()) {
            throw new InvalidArgumentException(sprintf(
                'The select column "%s" declares no options.',
                $this->key,
            ));
        }

        if ($this->hasOptionsPerRecord()) {
            // A per-row source ships nothing at column level: each cell carries
            // its own list, or fetches it. The marker is positive and absent
            // otherwise, because Vue coerces an absent boolean prop to false.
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

        // True is the default (an empty option is offered), so only the opt-out
        // reaches the wire, per canonical minimisation.
        if (! (bool) $this->evaluate($this->selectablePlaceholder)) {
            $column['selectablePlaceholder'] = false;
        }

        $searchable = $this->hasSearchableOptions();
        $debounce = $this->evaluate($this->optionsSearchDebounce);

        // A debounce with no search box to type into is one of the inert controls
        // the doctrine says to omit rather than reproduce, and it is cheaper to
        // refuse it here than to leave an author wondering why their number does
        // nothing. The guard sits at serialization, not at the setter, because
        // the order the two are chained in is the author's business.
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
     * The select cell: `{ value }` carrying the raw stored value, never the
     * formatted label, so the control seeds from the same value the whitelist is
     * expressed in.
     *
     * A per-row source adds its own list here, or, under the lazy mode, only the
     * pair for the value this row holds — the ADR-0031 D5 edit-value guarantee at
     * cell scale, since a cell with no list has nothing else to render a label
     * from. The pair is honestly omitted when the value is empty or resolves to
     * nothing, and the renderer then shows the raw value.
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
     * The pair for the value a row currently holds, or null when there is
     * nothing to name: the resolver first, then the row's own declared source
     * (v5's fallback order).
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
     * The create-option chrome, or null when the column declares none. The two
     * guards are ADR-0046's, restated at cell scale: a form with no url has
     * nowhere to submit, and a url or heading with no form describes a modal that
     * can never open, which is the silently-inert setter ADR-0018 D8 existed to
     * delete.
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
     * The lazy URL, with the three refusals that keep it honest. All three fire
     * at serialization rather than in the setter, because each is about a
     * COMPANION declaration: a fluent chain has no earlier point at which the
     * absence of `options()` is decidable, which is where ADR-0061 D1 put the
     * identical refusal for a lazy select with no resolvable endpoint.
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
