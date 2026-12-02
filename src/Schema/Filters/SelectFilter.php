<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Filters;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Support\OptionList;
use Oriel\Oriel\Schema\Support\OptionSearch;
use Oriel\Oriel\Support\RequestMemo;
use UnitEnum;

/**
 * A select filter. Like a column, not a node: it serializes into the table node's `filters` array.
 * A single select is strict equality on a real column; multiple() widens it to whereIn over a
 * bracketed `values` array; relationship() resolves its options from a related model and applies
 * as whereHas on the related key. A value must be among the declared options or it is ignored.
 */
final class SelectFilter extends BaseFilter
{
    /** @var array<array-key, string> */
    private array $options = [];

    /** @var class-string<UnitEnum>|null */
    private ?string $enum = null;

    private string|Closure|null $attribute = null;

    private bool|Closure $multiple = false;

    private bool|Closure $searchable = false;

    private ?Closure $queryCallback = null;

    private string|Closure|null $optionsUrl = null;

    private ?string $relationshipName = null;

    private ?string $relationshipTitleAttribute = null;

    private ?Closure $modifyRelationshipQueryUsing = null;

    private bool $relationshipOptionsResolved = false;

    private ?Closure $getSearchResultsUsing = null;

    private ?Closure $getOptionLabelUsing = null;

    /**
     * Tri-state, as the field's is: null means the author never said and takes v5's default; an
     * explicit `preload(false)` is a request the guards can refuse.
     */
    private bool|Closure|null $preloaded = null;

    private int|Closure $optionsLimit = 50;

    /**
     * The related model, kept from option resolution so a lazy filter can resolve its applied
     * value's label without being handed the table's model again.
     */
    private ?Model $relatedModel = null;

    private ?RequestMemo $selectedOptionsMemo = null;

    /**
     * The options as a map of stored value to label, as in v5: keys are matched against the column,
     * values are the labels; or an enum class, listed as v5 lists it (ADR-0156).
     *
     * @param  array<array-key, string>|class-string<UnitEnum>  $options
     */
    public function options(array|string $options): self
    {
        if (is_string($options)) {
            $this->enum = $options;
        } else {
            $this->options = $options;
        }

        return $this;
    }

    /** The real column the equality applies to, defaulting to the filter name, as in v5. */
    public function attribute(string|Closure|null $attribute): self
    {
        $this->attribute = $attribute;

        return $this;
    }

    /**
     * Widens the application from where to whereIn. The URL carries a real bracketed array under
     * the `values` field, so an option value may contain a comma.
     */
    public function multiple(bool|Closure $condition = true): self
    {
        $this->multiple = $condition;

        return $this;
    }

    /**
     * The author's own application, in place of the equality, the whereIn and the relationship's
     * whereHas. The closure receives `query` (the Builder), and `data` and `state` (the same array,
     * v5's shape: `['value' => 'x']`, or `['values' => ['x', 'y']]` under multiple()). It runs only
     * while the filter has a value, and that value has passed the same whitelist as ever, so it is
     * one of the offered options unless the options come from an endpoint. The options themselves,
     * a relationship's included, are unaffected.
     */
    public function query(Closure $callback): self
    {
        $this->queryCallback = $callback;

        return $this;
    }

    public function hasQueryCallback(): bool
    {
        return $this->queryCallback !== null;
    }

    /**
     * Resolves the options from an Eloquent relationship on the table's model: the related
     * titleAttribute plucked keyed by the related primary key. Applies as whereHas on the related
     * key. modifyQueryUsing is a request-time closure injected with `query`, applied to the
     * options query and the application query alike.
     */
    public function relationship(string $name, string $titleAttribute, ?Closure $modifyQueryUsing = null): self
    {
        if ($name === '' || $titleAttribute === '') {
            throw new InvalidArgumentException('A relationship filter requires a non-empty relationship name and title attribute.');
        }

        $this->relationshipName = $name;
        $this->relationshipTitleAttribute = $titleAttribute;
        $this->modifyRelationshipQueryUsing = $modifyQueryUsing;

        return $this;
    }

    /**
     * The typed term answered by the closure, given `search`, through the options route, so no list
     * rides the node. It returns a map of value to label, cut to optionsLimit(), and needs
     * searchable().
     */
    public function getSearchResultsUsing(?Closure $callback): self
    {
        $this->getSearchResultsUsing = $callback;

        return $this;
    }

    /**
     * Names an applied value, given `value`, for the field and the chip when no option list carries
     * its label.
     */
    public function getOptionLabelUsing(?Closure $callback): self
    {
        $this->getOptionLabelUsing = $callback;

        return $this;
    }

    /**
     * Renders the control as a combobox with a filter input; declared or preloaded options filter
     * client side.
     */
    public function searchable(bool|Closure $condition = true): self
    {
        $this->searchable = $condition;

        return $this;
    }

    /**
     * The async options endpoint, the same read-only GET returning pairs the form select uses. A
     * filter with an endpoint has no complete declared whitelist, so its values apply as bound
     * query parameters without the membership check: SQL-safe by binding, and semantically safe
     * for a relationship filter, where an unknown key matches nothing through whereHas.
     */
    public function optionsUrl(string|Closure $url): self
    {
        $this->optionsUrl = $url;

        return $this;
    }

    /**
     * Whether a relationship filter's options ride the table node. The default is false, as in v5:
     * a searchable relationship filter is lazy and opts in. The two shapes where preload() would do
     * nothing are refused, as on the field.
     */
    public function preload(bool|Closure $condition = true): self
    {
        $this->preloaded = $condition;

        return $this;
    }

    /**
     * Read as the field's is: a filter that is not searchable renders its whole list and has no
     * lazy mode, and a searchable one embeds only on an explicit preload(). Consulted only for a
     * relationship filter, since declared options are a declaration with nothing to defer.
     */
    public function preloadsOptions(): bool
    {
        if (! $this->isDeclaredSearchable()) {
            return true;
        }

        return $this->preloaded !== null && (bool) $this->evaluate($this->preloaded);
    }

    /**
     * Whether this filter's options resolve lazily, so the endpoint owns the list and nothing
     * rides the node.
     */
    public function hasLazyOptions(): bool
    {
        if ($this->getSearchResultsUsing !== null) {
            return $this->isDeclaredSearchable();
        }

        return $this->hasRelationship() && ! $this->preloadsOptions();
    }

    /**
     * The cap on one page of search results, v5's name and place. Server-side only, never
     * serialized, and deliberately not a cap on the preload (see resolveRelationshipOptions()).
     */
    public function optionsLimit(int|Closure $limit): self
    {
        $this->optionsLimit = $limit;

        return $this;
    }

    /**
     * Whether the resource options route can serve this filter's search. A relationship filter
     * knows its own query, so the route answers from the declaration the options come from, as for
     * the field.
     */
    public function hasAsyncSearch(): bool
    {
        return ($this->hasRelationship() || $this->getSearchResultsUsing !== null) && $this->isDeclaredSearchable();
    }

    /**
     * This filter's server-side search, in the pairs encoding the options route returns: the
     * relationship query the preload runs, narrowed through the shared OptionSearch compiler.
     *
     * @return list<array{value: mixed, label: mixed}>
     */
    public function searchResults(Model $model, string $search): array
    {
        if ($this->getSearchResultsUsing !== null) {
            $results = $this->evaluate($this->getSearchResultsUsing, ['search' => $search]);

            return array_slice(is_array($results) ? OptionList::normalize($results) : [], 0, $this->resolvedOptionsLimit());
        }

        $related = $this->relation($model)->getRelated();
        $title = (string) $this->relationshipTitleAttribute;

        $query = $related->newQuery();

        if ($this->modifyRelationshipQueryUsing !== null) {
            $query = $this->evaluateBuilder(
                $this->modifyRelationshipQueryUsing,
                ['query' => $query],
                $query,
                sprintf('modifyRelationshipQueryUsing() on filter "%s"', $this->name),
            );
        }

        $query = OptionSearch::apply(
            $query,
            [$title],
            $search,
            sprintf('search column on the filter "%s"', $this->name),
        );

        $pairs = [];

        foreach ($query->limit($this->resolvedOptionsLimit())->pluck($title, $related->getKeyName()) as $key => $label) {
            $pairs[] = ['value' => (string) $key, 'label' => is_scalar($label) ? (string) $label : ''];
        }

        return $pairs;
    }

    /**
     * The applied value's label pair, as the field has. With no option list on the wire it is the
     * only thing that can name the value, so the active-filter chip reads "Team: Platform" rather
     * than "Team: 4". Resolved through a targeted whereIn rather than by fetching the list. Empty
     * for an eager filter, whose options carry every label.
     *
     * @return list<array{value: string, label: string}>
     */
    public function selectedOptions(mixed $applied): array
    {
        if (! $this->hasLazyOptions()) {
            return [];
        }

        // The wire's pair and the chip ask the same value: one read per request, reader and value.
        return ($this->selectedOptionsMemo ??= new RequestMemo)->remember(fn (): array => $this->readSelectedOptions($applied), [$applied, $this->relatedModel, $this->relationshipTitleAttribute, $this->getSearchResultsUsing]);
    }

    /** @return list<array{value: string, label: string}> */
    private function readSelectedOptions(mixed $applied): array
    {
        $keys = [];

        foreach (is_array($applied) ? $applied : [$applied] as $member) {
            if (is_scalar($member) && (string) $member !== '') {
                $keys[] = (string) $member;
            }
        }

        if ($keys === []) {
            return [];
        }

        if ($this->getSearchResultsUsing !== null) {
            return $this->labelledByClosure($keys);
        }

        if ($this->relatedModel === null) {
            return [];
        }

        $title = (string) $this->relationshipTitleAttribute;
        $pairs = [];

        foreach ($this->relatedModel->newQuery()->whereKey($keys)->pluck($title, $this->relatedModel->getKeyName()) as $key => $label) {
            $pairs[] = ['value' => (string) $key, 'label' => is_scalar($label) ? (string) $label : ''];
        }

        return $pairs;
    }

    /**
     * v5's chip: "{indicator}: {label}", a multiple filter's labels joined into one chip with ", "
     * and a final " & " in the options' order, and no chip when no label names the applied value
     * (an async value this server cannot name).
     */
    #[\Override]
    protected function defaultIndicators(mixed $applied, array $state): array
    {
        $values = array_map(static fn (mixed $member): string => is_scalar($member) ? (string) $member : '', is_array($applied) ? $applied : [$applied]);
        $known = $this->declaredOptions();

        foreach ($this->selectedOptions($applied) as $pair) {
            $known[$pair['value']] ??= $pair['label'];
        }

        $labels = [];

        foreach ($known as $value => $label) {
            if (in_array((string) $value, $values, true) && $label !== '') {
                $labels[] = $label;
            }
        }

        if ($labels === []) {
            return [];
        }

        return [$this->prefixedIndicator($state, $this->isMultiple() ? new Collection($labels)->join(', ', ' & ') : $labels[0])];
    }

    /**
     * @param  list<string>  $keys
     * @return list<array{value: string, label: string}>
     */
    private function labelledByClosure(array $keys): array
    {
        if ($this->getOptionLabelUsing === null) {
            return [];
        }

        $pairs = [];

        foreach ($keys as $key) {
            $label = $this->evaluate($this->getOptionLabelUsing, ['value' => $key]);

            if (is_scalar($label) && (string) $label !== '') {
                $pairs[] = ['value' => $key, 'label' => (string) $label];
            }
        }

        return $pairs;
    }

    private function resolvedOptionsLimit(): int
    {
        $limit = $this->evaluate($this->optionsLimit);

        return is_int($limit) && $limit > 0 ? $limit : 50;
    }

    public function hasAsyncOptions(): bool
    {
        return $this->optionsUrl !== null;
    }

    /**
     * Fills in the options endpoint a lazy filter needs when the author left it unset and the
     * surface can supply one, as the field does; otherwise every `relationship()->searchable()`
     * filter would be refused with no author-side fix.
     */
    public function injectOptionsUrl(string $url): void
    {
        if ($this->optionsUrl !== null) {
            return;
        }

        $this->optionsUrl = $url;
    }

    public function isSearchable(): bool
    {
        return $this->isDeclaredSearchable() || $this->optionsUrl !== null;
    }

    private function isDeclaredSearchable(): bool
    {
        return (bool) $this->evaluate($this->searchable);
    }

    public function column(): string
    {
        $attribute = $this->evaluate($this->attribute);

        return is_string($attribute) && $attribute !== '' ? $attribute : $this->name;
    }

    public function isMultiple(): bool
    {
        return (bool) $this->evaluate($this->multiple);
    }

    public function hasRelationship(): bool
    {
        return $this->relationshipName !== null;
    }

    public function hasDeclaredOptions(): bool
    {
        return $this->enum !== null || $this->options !== [];
    }

    /**
     * Whether the value is one of the declared options: the option whitelist. A value that was not
     * offered is ignored rather than applied.
     */
    public function hasOption(string $value): bool
    {
        return array_key_exists($value, $this->declaredOptions());
    }

    /** @return list<string> */
    public function optionValues(): array
    {
        return array_map(static fn (int|string $value): string => (string) $value, array_keys($this->declaredOptions()));
    }

    /**
     * The declared options, an enum listed when the filter serializes or applies.
     *
     * @return array<array-key, string>
     */
    private function declaredOptions(): array
    {
        return $this->enum === null ? $this->options : OptionList::enumLabels($this->enum);
    }

    /**
     * Resolves relationship options from the table's model, once, before the filter serializes or
     * resolves a request value. Idempotent; a misdeclared relation fails loudly, since it is an
     * authoring bug.
     */
    public function resolveRelationshipOptions(Model $model): void
    {
        if ($this->relationshipName === null || $this->relationshipOptionsResolved) {
            return;
        }

        // The lazy mode: the endpoint owns the list, so nothing resolves here and nothing rides
        // the node. The relation is still walked once, so a misdeclared relationship stays a loud
        // authoring bug rather than a 500 on the first search.
        if (! $this->preloadsOptions()) {
            $this->relatedModel = $this->relation($model)->getRelated();
            $this->relationshipOptionsResolved = true;

            return;
        }

        $related = $this->relation($model)->getRelated();
        $this->relatedModel = $related;

        $query = $related->newQuery();

        if ($this->modifyRelationshipQueryUsing !== null) {
            $query = $this->evaluateBuilder(
                $this->modifyRelationshipQueryUsing,
                ['query' => $query],
                $query,
                sprintf('modifyRelationshipQueryUsing() on filter "%s"', $this->name),
            );
        }

        $options = [];

        // Deliberately unlimited: this list doubles as the membership whitelist, so truncating it
        // would refuse values the filter really offers. optionsLimit() caps one search page, where
        // there is no whitelist to damage.
        foreach ($query->pluck($this->relationshipTitleAttribute ?? '', $related->getKeyName()) as $key => $title) {
            $options[(string) $key] = is_scalar($title) ? (string) $title : '';
        }

        $this->options = $options;
        $this->relationshipOptionsResolved = true;
    }

    /**
     * The two shapes where preload() would do nothing, refused as the field refuses them, each
     * naming the author's actual state.
     */
    private function guardPreload(): void
    {
        if ($this->preloaded === null) {
            return;
        }

        if ($this->relationshipName === null) {
            throw new InvalidArgumentException(sprintf('The filter "%s" declares preload() without relationship(), and there is nothing to preload: declared options already ride the table node. Drop preload().', $this->name));
        }

        if (! $this->isDeclaredSearchable() && ! (bool) $this->evaluate($this->preloaded)) {
            throw new InvalidArgumentException(sprintf('The filter "%s" declares preload(false) without searchable(), which would do nothing: a filter that renders its whole list has no lazy mode to elect. Add searchable(), or drop preload(false).', $this->name));
        }
    }

    /**
     * @return Relation<covariant Model, covariant Model, mixed>
     */
    private function relation(Model $model): Relation
    {
        $name = (string) $this->relationshipName;

        if (! method_exists($model, $name)) {
            throw new InvalidArgumentException(sprintf('The filter "%s" names an unknown relationship "%s" on %s.', $this->name, $name, $model::class));
        }

        $relation = $model->{$name}();

        if (! $relation instanceof Relation) {
            throw new InvalidArgumentException(sprintf('The filter "%s" expects "%s" on %s to be an Eloquent relationship.', $this->name, $name, $model::class));
        }

        return $relation;
    }

    /**
     * Whether the options that rode the node are the whole offered set, and so usable as the
     * membership whitelist. It asks whether anything was withheld rather than whether an
     * optionsUrl exists, since every searchable relationship filter gets an injected route while a
     * preloaded one still has its complete list.
     */
    private function hasCompleteOptions(): bool
    {
        // Lazy: nothing rode the node, so there is no list to check.
        if ($this->hasLazyOptions()) {
            return false;
        }

        // A preloaded relationship filter resolved its whole scoped set, uncapped for this reason.
        if ($this->hasRelationship()) {
            return true;
        }

        // Declared options are complete unless an author-supplied endpoint widens them.
        return $this->optionsUrl === null;
    }

    #[\Override]
    protected function parseTypedState(array $raw): mixed
    {
        // An async filter opts out of the membership whitelist: its declared options are
        // incomplete by design, so values apply as bound parameters.
        $accepts = $this->hasCompleteOptions()
            ? fn (string $value): bool => $this->hasOption($value)
            : fn (string $value): bool => true;

        if (! $this->isMultiple()) {
            $value = $raw['value'] ?? null;

            return is_string($value) && $value !== '' && $accepts($value) ? $value : null;
        }

        // A multiple() select travels as a bracketed array under `values`, as in v5. Unknown
        // members drop, the valid remainder applies, and an empty remainder reads as absent.
        $values = $raw['values'] ?? null;

        if (! is_array($values)) {
            return null;
        }

        $members = [];

        foreach ($values as $member) {
            if (! is_string($member) || $member === '' || ! $accepts($member) || in_array($member, $members, true)) {
                continue;
            }

            $members[] = $member;
        }

        return $members === [] ? null : $members;
    }

    #[\Override]
    protected function typedWireValue(mixed $applied): array
    {
        if (is_array($applied)) {
            /** @var list<string> $members */
            $members = array_values(array_filter($applied, static fn (mixed $member): bool => is_string($member) && $member !== ''));

            return $members === [] ? [] : ['values' => $members];
        }

        return is_string($applied) && $applied !== '' ? ['value' => $applied] : [];
    }

    #[\Override]
    public function defaultValue(): mixed
    {
        // The async whitelist opt-out applies to a declared default as to a request value, asking
        // the same completeness question.
        $accepts = $this->hasCompleteOptions()
            ? fn (string $value): bool => $this->hasOption($value)
            : static fn (string $value): bool => true;

        if ($this->isMultiple()) {
            $members = [];

            foreach (is_array($this->default) ? $this->default : [] as $member) {
                if (is_scalar($member) && $accepts((string) $member)) {
                    $members[] = (string) $member;
                }
            }

            return $members === [] ? null : $members;
        }

        return is_scalar($this->default) && $accepts((string) $this->default)
            ? (string) $this->default
            : null;
    }

    #[\Override]
    public function apply(Builder $query, mixed $value): Builder
    {
        $values = is_array($value) ? $value : [$value];
        $multiple = $this->isMultiple();

        if ($this->queryCallback !== null) {
            $data = $multiple ? ['values' => $values] : ['value' => $values[0] ?? null];

            return $this->evaluateBuilder($this->queryCallback, [
                'query' => $query,
                'data' => $data,
                'state' => $data,
            ], $query, sprintf('query() filter "%s"', $this->name));
        }

        if ($this->relationshipName !== null) {
            return $this->applyRelationship($query, $values);
        }

        return $multiple
            ? $query->whereIn($this->column(), $values)
            : $query->where($this->column(), $values[0] ?? null);
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @param  array<int, mixed>  $values
     * @return Builder<covariant Model>
     */
    private function applyRelationship(Builder $query, array $values): Builder
    {
        $name = (string) $this->relationshipName;

        return $query->whereHas($name, function (Builder $related) use ($values): void {
            if ($this->modifyRelationshipQueryUsing !== null) {
                $related = $this->evaluateBuilder(
                    $this->modifyRelationshipQueryUsing,
                    ['query' => $related],
                    $related,
                    sprintf('modifyRelationshipQueryUsing() on filter "%s"', $this->name),
                );
            }

            $related->whereIn($related->qualifyColumn($related->getModel()->getKeyName()), $values);
        });
    }

    #[\Override]
    public function supportsInMemory(): bool
    {
        return $this->relationshipName === null && $this->optionsUrl === null && $this->queryCallback === null;
    }

    #[\Override]
    public function matchesRecord(array $record, mixed $value): bool
    {
        $cell = $record[$this->column()] ?? null;

        if (! is_scalar($cell)) {
            return false;
        }

        if (is_array($value)) {
            return in_array((string) $cell, array_map(static fn (mixed $member): string => is_scalar($member) ? (string) $member : '', $value), true);
        }

        return (string) $cell === $value;
    }

    #[\Override]
    public function toArray(): array
    {
        // Here rather than in resolveRelationshipOptions(), which only a filter with a
        // relationship reaches, so the guard refusing preload() without one could never fire
        // there. Serialization is the one point every filter passes, where the field's twin guard
        // lives too (Select::resolveProps()).
        $this->guardPreload();

        if ($this->getSearchResultsUsing !== null && ! $this->isDeclaredSearchable()) {
            throw new InvalidArgumentException(sprintf('The filter "%s" declares getSearchResultsUsing(), which answers a typed term, but is not searchable(), so the reader has no input to type one into. Add searchable().', $this->name));
        }

        $options = [];

        foreach ($this->declaredOptions() as $value => $label) {
            $options[] = ['value' => (string) $value, 'label' => $label];
        }

        $wire = [
            'name' => $this->name,
            'label' => $this->resolvedLabel(),
            'options' => $options,
        ];

        if ($this->isMultiple()) {
            $wire['multiple'] = true;
        }

        if ($this->isSearchable()) {
            $wire['searchable'] = true;
        }

        if ($this->optionsUrl !== null) {
            $resolved = $this->evaluate($this->optionsUrl);
            $wire['optionsUrl'] = is_string($resolved) ? $resolved : '';
        }

        if ($this->hasLazyOptions()) {
            if (! array_key_exists('optionsUrl', $wire)) {
                throw new InvalidArgumentException(sprintf('The filter "%s" is a searchable relationship filter that does not preload, so its options come from the async endpoint, and it has none. Give it optionsUrl(), put the table on a resource or a page registered through Page::route() (either injects its options route), or call preload() to embed the options as before.', $this->name));
            }

            // A positive flag, as on the field: Vue coerces an absent boolean prop to false, so
            // "lazy" travels and "preloaded" is its absence.
            $wire['lazyOptions'] = true;
        }

        return $this->withSharedWire($wire);
    }
}
