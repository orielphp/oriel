<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Filters;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Support\OptionSearch;

/**
 * A select filter (ADR-0012 D3, broadened by ADR-0030 D4). Like a column it is
 * not a node: it serializes into the table node's `filters` array. A single
 * select expresses strict equality on a real column; multiple() widens the
 * application to whereIn over a bracketed `values` array; relationship()
 * resolves its options from a related model at serialization (preload by
 * construction) and applies as whereHas on the related key. The value must be
 * among the declared options or it is ignored.
 */
final class SelectFilter extends BaseFilter
{
    /** @var array<array-key, string> */
    private array $options = [];

    private ?string $attribute = null;

    private bool $multiple = false;

    private bool $searchable = false;

    private string|Closure|null $optionsUrl = null;

    private ?string $relationshipName = null;

    private ?string $relationshipTitleAttribute = null;

    private ?Closure $modifyRelationshipQueryUsing = null;

    private bool $relationshipOptionsResolved = false;

    /**
     * Tri-state, exactly as the field's is (ADR-0061 D1). Null is "the author
     * never said", which takes v5's default; an explicit `preload(false)` is a
     * request the guards can refuse where v5 would accept it and do nothing.
     */
    private bool|Closure|null $preloaded = null;

    private int|Closure $optionsLimit = 50;

    /**
     * The related model, kept from option resolution so a lazy filter can answer
     * the edit-value guarantee below without being handed the table's model twice.
     */
    private ?Model $relatedModel = null;

    /**
     * The selectable options as a map of the stored value to its human label,
     * following Filament where the array keys are the values matched against the
     * column and the array values are the labels.
     *
     * @param  array<array-key, string>  $options
     */
    public function options(array $options): self
    {
        $this->options = $options;

        return $this;
    }

    /**
     * The real column the equality applies to. It defaults to the filter name,
     * following Filament, so it is only needed when the column differs.
     */
    public function attribute(?string $attribute): self
    {
        $this->attribute = $attribute;

        return $this;
    }

    /**
     * Widens the application from where to whereIn (ADR-0030 D4). The URL
     * carries a real bracketed array under the `values` field since ADR-0051
     * D4a, so an option value containing a comma is no longer a problem and the
     * construction guard that rejected one is gone with the convention.
     */
    public function multiple(bool $condition = true): self
    {
        $this->multiple = $condition;

        return $this;
    }

    /**
     * Resolves the options from an Eloquent relationship on the table's model
     * (ADR-0030 D4): the related titleAttribute plucked keyed by the related
     * primary key, at serialization (preload by construction; searchable and
     * async loading are deferred to bundle 2). Application is whereHas on the
     * related key. modifyQueryUsing is a request-time closure injected with
     * `query`, applied to the options query and the application query alike.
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
     * Renders the popover control as a combobox with a filter input
     * (ADR-0031 D7, cashing the ADR-0030 deferral): the declared or
     * relationship-preloaded options filter client-side.
     */
    public function searchable(bool $condition = true): self
    {
        $this->searchable = $condition;

        return $this;
    }

    /**
     * The async options contract on the filter (ADR-0031 D7): the same
     * read-only GET returning pairs the form-side select uses. A filter with
     * an endpoint has no complete declared-options whitelist, so its values
     * apply as bound query parameters without the membership check — SQL-safe
     * by binding, and semantically safe for a relationship filter, where an
     * unknown key matches nothing through whereHas.
     */
    public function optionsUrl(string|Closure $url): self
    {
        $this->optionsUrl = $url;

        return $this;
    }

    /**
     * Whether a relationship filter's options ride the table node (ADR-0061 V5).
     * v5's own lever and v5's own default: `preload()` lives on
     * `Filters/Concerns/HasRelationship.php:39-44` at v5.7.6, defaults FALSE, and
     * `getFormField()` hands it to the underlying field (`SelectFilter.php:326`),
     * whose gate returns no options at all when searchable and not preloaded
     * (`Select.php:1063-1067`). So a searchable relationship filter is LAZY in v5
     * and opts in.
     *
     * BREAKING against ADR-0030 D4, which preloaded by construction. The two
     * shapes v5 accepts and ignores are refused instead, matching the field.
     */
    public function preload(bool|Closure $condition = true): self
    {
        $this->preloaded = $condition;

        return $this;
    }

    /**
     * Read the way the field's is: a filter that is not searchable renders its
     * whole list and has no lazy mode, and a searchable one embeds only on an
     * explicit preload(). Consulted only for a relationship filter, because
     * declared options are a declaration rather than a query and there is
     * nothing to defer.
     */
    public function preloadsOptions(): bool
    {
        if (! $this->searchable) {
            return true;
        }

        return $this->preloaded !== null && (bool) $this->evaluate($this->preloaded);
    }

    /**
     * Whether this filter's options are resolved lazily, so the endpoint owns
     * the list and nothing rides the node.
     */
    public function hasLazyOptions(): bool
    {
        return $this->hasRelationship() && ! $this->preloadsOptions();
    }

    /**
     * The cap on one page of SEARCH results, v5's name and v5's place on the
     * filter (`SelectFilter.php:328`). Server-side only, so it never serializes.
     * It deliberately does not cap the preload — see resolveRelationshipOptions().
     */
    public function optionsLimit(int|Closure $limit): self
    {
        $this->optionsLimit = $limit;

        return $this;
    }

    /**
     * Whether the resource options route can serve this filter's search
     * (ADR-0061 V5). A relationship filter knows its own query, so the route
     * answers it from the same declaration the options come from — the field's
     * arrangement, now reaching the filter that previously had no server-side
     * search at all.
     */
    public function hasAsyncSearch(): bool
    {
        return $this->hasRelationship() && $this->searchable;
    }

    /**
     * Executes this filter's server-side search, in the ADR-0006 pairs encoding
     * the options route returns. The same relationship query the preload runs,
     * narrowed through the shared OptionSearch compiler, so the list a reader is
     * offered comes from the one declaration.
     *
     * @return list<array{value: mixed, label: mixed}>
     */
    public function searchResults(Model $model, string $search): array
    {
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
     * The edit-value guarantee, on the filter (ADR-0061 V5). The field has had
     * this since ADR-0031 D5 and for the same reason: with no option list on the
     * wire, the APPLIED value's pair is the only thing that can name it, and
     * without it the active-filter chip reads "Team: 4" — the raw key — where it
     * used to read "Team: Platform". Resolved through a targeted whereIn rather
     * than by fetching the list.
     *
     * Empty for an eager filter, whose own options already carry every label.
     *
     * @return list<array{value: string, label: string}>
     */
    public function selectedOptions(mixed $applied): array
    {
        if (! $this->hasLazyOptions() || $this->relatedModel === null) {
            return [];
        }

        $keys = [];

        foreach (is_array($applied) ? $applied : [$applied] as $member) {
            if (is_scalar($member) && (string) $member !== '') {
                $keys[] = (string) $member;
            }
        }

        if ($keys === []) {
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
     * v5's chip (`SelectFilter.php:54-146` at v5.8.4): "{indicator}: {label}",
     * a multiple filter's labels joined into ONE chip with ", " and a final
     * " & ", in the options' own order, and NO chip when no label names the
     * applied value (an async value this server cannot name, for instance).
     */
    protected function defaultIndicators(mixed $applied, array $state): array
    {
        $values = array_map(static fn (mixed $member): string => is_scalar($member) ? (string) $member : '', is_array($applied) ? $applied : [$applied]);
        $known = $this->options;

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

        return [$this->prefixedIndicator($state, $this->multiple ? (new Collection($labels))->join(', ', ' & ') : $labels[0])];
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
     * Fills in the options endpoint a lazy filter needs, when the author left it
     * unset and the surface can supply one (ADR-0061 V5). The field has had this
     * affordance since ADR-0031 D2; without it the breaking default would refuse
     * every `relationship()->searchable()` filter with no author-side fix, since
     * a filter's optionsUrl was author-supplied only.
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
        return $this->searchable || $this->optionsUrl !== null;
    }

    public function column(): string
    {
        return $this->attribute ?? $this->name;
    }

    public function isMultiple(): bool
    {
        return $this->multiple;
    }

    public function hasRelationship(): bool
    {
        return $this->relationshipName !== null;
    }

    public function hasDeclaredOptions(): bool
    {
        return $this->options !== [];
    }

    /**
     * Whether the value is one of the declared options. This is the option value
     * whitelist: a value that was not offered is ignored rather than applied
     * (ADR-0012 D3).
     */
    public function hasOption(string $value): bool
    {
        return array_key_exists($value, $this->options);
    }

    /** @return list<string> */
    public function optionValues(): array
    {
        return array_map(static fn (int|string $value): string => (string) $value, array_keys($this->options));
    }

    /**
     * Resolves relationship options from the table's model, once, before the
     * filter serializes or resolves a request value (ADR-0030 D4). Idempotent;
     * a misdeclared relation fails loudly because it is an authoring bug.
     */
    public function resolveRelationshipOptions(Model $model): void
    {
        if ($this->relationshipName === null || $this->relationshipOptionsResolved) {
            return;
        }

        // The lazy mode (ADR-0061 V5): the endpoint owns the list, so nothing is
        // resolved here and nothing rides the node. The relation is still walked
        // once, so a misdeclared relationship stays a loud authoring bug rather
        // than becoming a runtime 500 on the first search.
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

        // DELIBERATELY UNLIMITED, where v5 caps a searchable eager list
        // (`Select.php:1145` applies optionsLimit once search columns exist). This
        // resolved list doubles as the membership whitelist (ADR-0012 D3), which
        // v5 has no equivalent of, so truncating it would start refusing values
        // the filter really offers. optionsLimit() caps one SEARCH page, where
        // there is no whitelist to damage.
        foreach ($query->pluck($this->relationshipTitleAttribute ?? '', $related->getKeyName()) as $key => $title) {
            $options[(string) $key] = is_scalar($title) ? (string) $title : '';
        }

        $this->options = $options;
        $this->relationshipOptionsResolved = true;
    }

    /**
     * The two shapes where v5 accepts preload() and nothing happens, refused here
     * exactly as the field refuses them (ADR-0061 D1), each naming the state the
     * author is actually in.
     */
    private function guardPreload(): void
    {
        if ($this->preloaded === null) {
            return;
        }

        if ($this->relationshipName === null) {
            throw new InvalidArgumentException(sprintf('The filter "%s" declares preload() without relationship(), and there is nothing to preload: declared options already ride the table node. Drop preload().', $this->name));
        }

        if (! $this->searchable && ! (bool) $this->evaluate($this->preloaded)) {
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
     * Whether the options that rode the node are the WHOLE offered set, and so
     * usable as the ADR-0012 D3 membership whitelist.
     *
     * The predicate this replaced was "has no optionsUrl", which stopped being
     * the same question the moment ADR-0061 V5 injected a route into every
     * searchable relationship filter: a PRELOADED filter would have lost its
     * whitelist purely because a url had appeared beside its complete list. What
     * decides it is whether anything was actually withheld.
     */
    private function hasCompleteOptions(): bool
    {
        // Lazy: nothing rode the node, so there is no list to check against.
        if ($this->hasLazyOptions()) {
            return false;
        }

        // A relationship filter that preloaded resolved its whole scoped set,
        // deliberately uncapped for exactly this reason.
        if ($this->hasRelationship()) {
            return true;
        }

        // Declared options are complete unless an author-supplied endpoint widens
        // them past what was declared, which is the original ADR-0031 D7 case.
        return $this->optionsUrl === null;
    }

    protected function parseTypedState(array $raw): mixed
    {
        // An async filter opted out of the membership whitelist (ADR-0031
        // D7): its declared options are incomplete by design, so values apply
        // as bound parameters.
        $accepts = $this->hasCompleteOptions()
            ? fn (string $value): bool => $this->hasOption($value)
            : fn (string $value): bool => true;

        if (! $this->multiple) {
            $value = $raw['value'] ?? null;

            return is_string($value) && $value !== '' && $accepts($value) ? $value : null;
        }

        // A multiple() select travels as a real bracketed array under `values`,
        // which is v5's field name and v5's shape (ADR-0051 D4a, retiring the
        // ADR-0030 D4 comma convention). Unknown members drop, the valid
        // remainder applies, an empty remainder reads as absent.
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

    protected function typedWireValue(mixed $applied): array
    {
        if (is_array($applied)) {
            /** @var list<string> $members */
            $members = array_values(array_filter($applied, static fn (mixed $member): bool => is_string($member) && $member !== ''));

            return $members === [] ? [] : ['values' => $members];
        }

        return is_string($applied) && $applied !== '' ? ['value' => $applied] : [];
    }

    public function defaultValue(): mixed
    {
        // The async whitelist opt-out (ADR-0031 D7) applies to a declared
        // default exactly as it does to a request value, and asks the same
        // completeness question since ADR-0061 V5.
        $accepts = $this->hasCompleteOptions()
            ? fn (string $value): bool => $this->hasOption($value)
            : static fn (string $value): bool => true;

        if ($this->multiple) {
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

    public function apply(Builder $query, mixed $value): Builder
    {
        $values = is_array($value) ? $value : [$value];

        if ($this->relationshipName !== null) {
            return $this->applyRelationship($query, $values);
        }

        return $this->multiple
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

    public function supportsInMemory(): bool
    {
        return $this->relationshipName === null && $this->optionsUrl === null;
    }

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

    public function toArray(): array
    {
        // Here rather than in resolveRelationshipOptions(), which is only reached
        // for a filter that HAS a relationship — so the guard that refuses
        // preload() without one could never have fired from inside it. Serialization
        // is the one point every filter passes through, and it is where the field's
        // twin guard lives too (Select::resolveProps()).
        $this->guardPreload();

        $options = [];

        foreach ($this->options as $value => $label) {
            $options[] = ['value' => (string) $value, 'label' => $label];
        }

        $wire = [
            'name' => $this->name,
            'label' => $this->resolvedLabel(),
            'options' => $options,
        ];

        if ($this->multiple) {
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
                throw new InvalidArgumentException(sprintf('The filter "%s" is a searchable relationship filter that does not preload, so its options come from the async endpoint, and it has none. Give it optionsUrl(), put the table on a resource (which injects the resource options route), or call preload() to embed the options as before.', $this->name));
            }

            // A POSITIVE flag, the same reason the field's is: Vue coerces an
            // absent boolean prop to false, so "lazy" travels and "preloaded"
            // is its absence (ADR-0061 D1).
            $wire['lazyOptions'] = true;
        }

        return $this->withDefaultMarker($wire);
    }
}
