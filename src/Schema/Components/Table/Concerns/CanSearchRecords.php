<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Support\LikeTerm;
use Oriel\Oriel\Schema\Support\RelationPath;

/**
 * Search (ADR-0012 D2, widened by ADR-0051, the search half): the global term,
 * the per-column ADR-0011 D3 whitelist, and their query and in-memory
 * appliers. Global search is still derived: it exists when a column is
 * globally searchable() OR the table declares an extra searchable() target OR
 * the author forces it with searchable(true|false) (v5's isSearchable()
 * tri-state, verified live at v5.7.5). Per-column search is a second,
 * independent affordance (v5's isSearchableByColumn()), gated on any column
 * declaring searchable(isIndividual: true).
 *
 * Composition, verified against v5.7.5's own
 * `Concerns/CanSearchRecords::applySearchToTableQuery()`: each individual
 * column search is its own top-level `where()` group (AND with every other
 * individual search and with the global term); within a group every target
 * ORs; splitSearchTerms() (default true) makes each whitespace-separated word
 * its own AND group, with the OR across targets repeated inside it. The group
 * is what keeps an OR from leaking past a scoped base query's own constraint
 * (ADR-0038 Q4).
 *
 * DIVERGENCE FROM v5, recorded, and NARROWED by ADR-0055 D1 to the half that
 * still holds. v5 splits a term with a CSV-aware tokenizer so a quoted phrase
 * can carry a space; this splits on whitespace only, which is simpler and covers
 * the ADR's own test vocabulary, at the cost of quoted phrases. That stands.
 *
 * The second divergence is GONE: ADR-0051 resolved only a target's LEADING
 * segment as a relation, so `author.company.name` searched for a column called
 * `company.name` on the authors table. `RelationPath` now walks the whole chain
 * for both kinds of target, matching v5.
 *
 * One divergence runs the OTHER way and is worth keeping named, because it is a
 * v5 DEFECT this package does not reproduce. v5 decides whether a target is
 * relational by testing the COLUMN'S OWN NAME rather than the target string
 * (`HasCellState::hasRelationship()` reads `getName()`, v5.7.6), so
 * `TextColumn::make('title')->searchable(['author.name'])` falls into the
 * non-relation branch and compiles to `author->name`, a JSON arrow over a column
 * the base table does not have. Every target here is resolved on its own terms.
 */
trait CanSearchRecords
{
    /**
     * The search box's own words, ADR-0082. A node-owned translatable default
     * (ADR-0014) rather than a prop of its own: the reader sees one string as
     * the placeholder AND as the input's accessible name, so an author's value
     * replaces the localized one in place exactly as a reorder trigger's label
     * does, and the two can never disagree.
     *
     * v5 sets only the placeholder (`CanSearchRecords::searchPlaceholder()` at
     * v5.8.2) and names the input from the same string elsewhere, so this is the
     * same reach with one fewer way to get it wrong.
     */
    private string|Closure|null $searchPlaceholder = null;

    /**
     * How long the client waits after a keystroke before it navigates. v5 takes
     * a Livewire debounce STRING with a '500ms' default; Oriel takes
     * milliseconds, because the renderer owns the timer rather than a directive
     * and a unit-suffixed string would have to be parsed back out of one.
     *
     * The shipped default stays 400ms, which is what every table drew before
     * this, so an author who sets nothing sees no change. That is a deliberate
     * divergence from v5's 500 and it is recorded rather than quietly matched.
     */
    private int|Closure|null $searchDebounce = null;

    /** Commit the term when the input loses focus rather than as it is typed. */
    private bool|Closure $searchOnBlur = false;

    public function searchPlaceholder(string|Closure|null $placeholder): static
    {
        $this->searchPlaceholder = $placeholder;

        return $this;
    }

    public function searchDebounce(int|Closure|null $milliseconds): static
    {
        $this->searchDebounce = $milliseconds;

        return $this;
    }

    public function searchOnBlur(bool|Closure $condition = true): static
    {
        $this->searchOnBlur = $condition;

        return $this;
    }

    /**
     * The resolved placeholder, or null when the author set none and the
     * localized default applies.
     */
    private function resolvedSearchPlaceholder(): ?string
    {
        $placeholder = $this->evaluate($this->searchPlaceholder);

        return is_string($placeholder) && $placeholder !== '' ? $placeholder : null;
    }

    /**
     * The debounce and blur keys for the `search` wire object, each omitted at
     * its default so a table that asks for neither is byte identical.
     *
     * @return array<string, int|bool>
     */
    private function searchTimingProps(): array
    {
        $props = [];

        $debounce = $this->evaluate($this->searchDebounce);

        if (is_int($debounce)) {
            if ($debounce < 0) {
                throw new InvalidArgumentException(sprintf('A search debounce is a wait in milliseconds and cannot be negative, got %d.', $debounce));
            }

            $props['debounce'] = $debounce;
        }

        if ((bool) $this->evaluate($this->searchOnBlur)) {
            $props['onBlur'] = true;
        }

        return $props;
    }

    /**
     * The table-level override (v5's tri-state $isSearchable): true or false
     * forces the global gate regardless of columns or extra targets; null (no
     * call) keeps it fully derived, which is every table shipped before
     * ADR-0051.
     */
    private ?bool $isSearchableOverride = null;

    /**
     * Extra global search targets beyond the declared columns (ADR-0051 D3,
     * v5's extraSearchableColumns): attribute names, dot paths (a relation chain
     * of any depth through whereRelation()/orWhereRelation() when the head names
     * a real relation, else a JSON path), or closures. Never reaches the wire.
     *
     * @var list<string|Closure>
     */
    private array $extraSearchTargets = [];

    /**
     * Replaces the ENTIRE global search pass (ADR-0051 D4, v5's searchUsing()):
     * a request-time closure receiving `query` and `search`, evaluated instead
     * of every column and extra target, and never split by
     * splitSearchTerms() (matching v5, which hands it the raw term). Individual
     * per-column search is unaffected; it is a separate pass.
     */
    private ?Closure $searchUsing = null;

    /**
     * Whether a term (global or individual) is split on whitespace into its
     * own AND group per word (ADR-0051 D5, v5's splitSearchTerms(), default
     * true).
     */
    private bool $splitSearchTerms = true;

    /**
     * Sets or overrides the table's GLOBAL search gate and its extra targets
     * (ADR-0051 D3, v5's Table::searchable()). `true` (the default) or `false`
     * forces the gate regardless of what the columns say; an array of extra
     * targets both forces it on and adds to the vocabulary every globally
     * searchable column already contributes. This is additive to, not a
     * replacement for, each column's own searchable() (ADR-0012 D2): dropping
     * this call keeps the gate fully derived, exactly as before ADR-0051.
     *
     * @param  bool|array<string|Closure>  $condition
     */
    public function searchable(bool|array $condition = true): static
    {
        if ($condition === true) {
            $this->isSearchableOverride = true;

            return $this;
        }

        if ($condition === false) {
            $this->isSearchableOverride = false;
            $this->extraSearchTargets = [];

            return $this;
        }

        foreach ($condition as $target) {
            if ($target === '') {
                throw new InvalidArgumentException('A table\'s searchable() extra target cannot be an empty string.');
            }
        }

        $this->isSearchableOverride = true;
        $this->extraSearchTargets = array_values($condition);

        return $this;
    }

    /**
     * Replaces the whole global search pass with a request-time closure
     * (ADR-0051 D4, v5's searchUsing()). Pass null to clear a previously set
     * one.
     */
    public function searchUsing(?Closure $callback): static
    {
        $this->searchUsing = $callback;

        return $this;
    }

    /**
     * Splits a term on whitespace into its own AND group per word (ADR-0051
     * D5, v5's splitSearchTerms(), default true). Applies to the global term
     * and to every individual column search alike; searchUsing() bypasses it
     * entirely, matching v5.
     */
    public function splitSearchTerms(bool $condition = true): static
    {
        $this->splitSearchTerms = $condition;

        return $this;
    }

    private function shouldSplitSearchTerms(): bool
    {
        return $this->splitSearchTerms;
    }

    /**
     * Whether the table offers a GLOBAL search input: the override when the
     * author set one, else derived from any globally searchable() column or
     * any extra target (ADR-0012 D2, widened by ADR-0051 D1/D3). A column that
     * is searchable(isGlobal: false) (individual only) never reaches this.
     */
    private function hasSearchableColumn(): bool
    {
        if ($this->isSearchableOverride !== null) {
            return $this->isSearchableOverride;
        }

        if ($this->extraSearchTargets !== []) {
            return true;
        }

        foreach ($this->flatColumns as $column) {
            if ($column->isGloballySearchable()) {
                return true;
            }
        }

        return false;
    }

    /**
     * The trimmed global search term from the request, or null when it is
     * absent or blank. Only query() reaches this for RENDERING; records()
     * stays request blind there (ADR-0011 D2). Both reach it through the
     * ADR-0022 D2 resolution path (matchingKeys()), which is what a bulk
     * action's select-all re-resolves against.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string (ADR-0037 T1).
     */
    private function resolveSearchTerm(array $state): ?string
    {
        $param = $state['search'] ?? null;

        if (! is_string($param)) {
            return null;
        }

        $trimmed = trim($param);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * The applied per-column search terms, keyed by column key (ADR-0051 D6):
     * the ADR-0011 D3 whitelist for `column_search[key]=term`, exactly as
     * HasFilters::resolveFilters() whitelists `filter[key]`. Only a DECLARED,
     * individually searchable column key carrying a non-blank string term
     * survives; anything else (an undeclared key, a column that is not
     * individually searchable, a non-string value) is dropped rather than
     * thrown, because this reads client-supplied input.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string (ADR-0037 T1).
     * @return array<string, string>
     */
    private function resolveColumnSearches(array $state): array
    {
        $raw = $state['column_search'] ?? null;

        if (! is_array($raw)) {
            return [];
        }

        $applied = [];

        foreach ($raw as $key => $value) {
            if (! is_string($key) || ! is_string($value)) {
                continue;
            }

            $term = trim($value);

            if ($term === '') {
                continue;
            }

            if ($this->findIndividuallySearchableColumn($key) === null) {
                continue;
            }

            $applied[$key] = $term;
        }

        return $applied;
    }

    private function findIndividuallySearchableColumn(string $key): ?Column
    {
        foreach ($this->flatColumns as $column) {
            if ($column->key === $key && $column->isIndividuallySearchable()) {
                return $column;
            }
        }

        return null;
    }

    /**
     * Applies every individual column search first, then the global term,
     * each its own AND-ed group (ADR-0051, verified composition order against
     * v5.7.5's applySearchToTableQuery()). The group keeps every OR inside it
     * from leaking past whatever scope the base query already carries
     * (ADR-0038 Q4). The (mutated) builder is returned so rendering and the
     * ADR-0022 resolution API share one applier without a by-reference
     * parameter.
     *
     * @param  Builder<covariant Model>  $query
     * @param  array<string, string>  $columnSearches  Already whitelisted by resolveColumnSearches().
     * @return Builder<covariant Model>
     */
    private function applySearch(Builder $query, ?string $term, array $columnSearches): Builder
    {
        foreach ($columnSearches as $key => $columnTerm) {
            $column = $this->findIndividuallySearchableColumn($key);

            if ($column === null) {
                continue;
            }

            foreach ($this->splitSearchWords($columnTerm) as $word) {
                $query = $query->where(function (Builder $builder) use ($column, $word): void {
                    $this->applyColumnSearchGroup($builder, $column, $word);
                });
            }
        }

        if ($term === null) {
            return $query;
        }

        if ($this->searchUsing !== null) {
            return $this->evaluateBuilder($this->searchUsing, [
                'query' => $query,
                'search' => $term,
            ], $query, 'searchUsing()');
        }

        foreach ($this->splitSearchWords($term) as $word) {
            $query = $query->where(function (Builder $builder) use ($word): void {
                $this->applyGlobalSearchGroup($builder, $word);
            });
        }

        return $query;
    }

    /**
     * One column's contribution to its own individual search group: its own
     * query() closure alone when declared (fully replacing the default
     * clause, matching the global pass), else every declared target OR'd.
     *
     * @param  Builder<covariant Model>  $query
     */
    private function applyColumnSearchGroup(Builder $query, Column $column, string $word): void
    {
        if ($column->hasSearchQuery()) {
            $query->where(fn (Builder $builder): Builder => $this->evaluateBuilder(
                $column->searchQueryClosure(),
                ['query' => $builder, 'search' => $word],
                $builder,
                sprintf('searchable() query() on column "%s"', $column->key),
            ));

            return;
        }

        $isFirst = true;
        $isDefaultTarget = ! $column->hasExplicitSearchTargets();

        foreach ($column->searchTargets() as $target) {
            $isFirst = $this->applySearchTarget($query, $target, $word, $isFirst, sprintf('search target on column "%s"', $column->key), $isDefaultTarget);
        }
    }

    /**
     * One word's global search group: every globally searchable column (its
     * own query() closure, or its targets), then the table's own extra
     * targets, all OR'd in document order (matching v5's column-loop-then-
     * extras order).
     *
     * @param  Builder<covariant Model>  $query
     */
    private function applyGlobalSearchGroup(Builder $query, string $word): void
    {
        $isFirst = true;

        foreach ($this->flatColumns as $column) {
            if (! $column->isGloballySearchable()) {
                continue;
            }

            if ($column->hasSearchQuery()) {
                $clause = $isFirst ? 'where' : 'orWhere';

                $query->{$clause}(fn (Builder $builder): Builder => $this->evaluateBuilder(
                    $column->searchQueryClosure(),
                    ['query' => $builder, 'search' => $word],
                    $builder,
                    sprintf('searchable() query() on column "%s"', $column->key),
                ));

                $isFirst = false;

                continue;
            }

            $isDefaultTarget = ! $column->hasExplicitSearchTargets();

            foreach ($column->searchTargets() as $target) {
                $isFirst = $this->applySearchTarget($query, $target, $word, $isFirst, sprintf('search target on column "%s"', $column->key), $isDefaultTarget);
            }
        }

        foreach ($this->extraSearchTargets as $target) {
            $isFirst = $this->applySearchTarget($query, $target, $word, $isFirst, "table's searchable() extra target");
        }
    }

    /**
     * One target's contribution to whatever group it is called from: a closure
     * evaluated as its own clause; then, since ADR-0055 D1, a RELATION chain of
     * any depth as one whereRelation()/orWhereRelation(), which Laravel's own
     * has() nesting splits on the dot and turns into one EXISTS per hop; then a
     * JSON path.
     *
     * A to-many hop is welcome here and refused for an ORDER, which is not an
     * inconsistency: an EXISTS asks whether ANY related row matches, which is
     * what a reader searching a table means, while an order needs one value per
     * row and a to-many has no non-arbitrary answer.
     *
     * A column's own DEFAULT target (its key, declared through nothing but
     * searchable()) still falls through to qualifyPathForQuery(), the single
     * source of truth a sort shares, so jsonPath() applies identically here. An
     * EXPLICITLY declared target (a column's own array, or a table's extra
     * target) has no column to consult and resolves on its own string. Returns
     * the next group's $isFirst.
     *
     * @param  Builder<covariant Model>  $query
     */
    private function applySearchTarget(Builder $query, string|Closure $target, string $word, bool $isFirst, string $context, bool $isDefaultTarget = false): bool
    {
        $clause = $isFirst ? 'where' : 'orWhere';

        if ($target instanceof Closure) {
            $query->{$clause}(fn (Builder $builder): Builder => $this->evaluateBuilder(
                $target,
                ['query' => $builder, 'search' => $word],
                $builder,
                $context,
            ));

            return false;
        }

        $path = $this->relationSearchPath($target, $isDefaultTarget);

        // ADR-0063. Every comparison below goes through LikeTerm, so a reader's
        // `%` matches a literal percent sign rather than every row. It was
        // unescaped here until then, which is the Part 0b carry ADR-0062 filed
        // and could not close: escaping alone made the same search match NOTHING
        // on SQLite, because the escape needs a clause that reads it.
        if ($path !== null) {
            $relationClause = $isFirst ? 'whereRelation' : 'orWhereRelation';

            $attribute = $path->relativeAttribute();

            $query->{$relationClause}(
                $path->relationName(),
                static function (Builder $related) use ($attribute, $word): void {
                    LikeTerm::contains($related, $attribute, $word);
                },
            );

            return false;
        }

        $column = $isDefaultTarget
            ? $this->qualifyPathForQuery($target)
            : $this->qualifySearchTarget($target, $context);

        LikeTerm::contains($query, $column, $word, $clause === 'where' ? 'and' : 'or');

        return false;
    }

    /**
     * The relation chain behind a search target, or null when it names none
     * (ADR-0055 D1).
     *
     * ONE RESOLUTION FOR BOTH KINDS OF TARGET, which is the correction this
     * makes to ADR-0051 D3. A column's own dotted KEY reached the relation arm
     * through nothing at all before this: it went to `qualifyPathForQuery()`,
     * which refused every relation path, so `TextColumn::make('owner.name')
     * ->searchable()` failed at construction while `searchable(['owner.name'])`
     * on the same table worked. An EXPLICIT target did reach it, but only ever
     * resolved its LEADING segment, so `author.company.name` searched a column
     * called `company.name` on the authors table. Both are gone: the same walk
     * answers for both, over the whole chain.
     *
     * A default target consults the owning column's `jsonPath()` declaration and
     * an explicit one cannot, because an explicit target is a string with no
     * column behind it to have declared anything.
     */
    private function relationSearchPath(string|Closure $target, bool $isDefaultTarget): ?RelationPath
    {
        if ($target instanceof Closure) {
            return null;
        }

        if ($isDefaultTarget) {
            return $this->relationPathFor($target, forOrder: false);
        }

        $model = $this->query?->getModel();

        return ($model !== null && RelationPath::heads($model, $target))
            ? RelationPath::for($model, $target, forOrder: false)
            : null;
    }

    /**
     * Compiles a search target string to SQL: unchanged for a flat attribute,
     * and the arrow form for a dot path whose head is a JSON-cast attribute on
     * the query model (mirroring qualifyPathForQuery(), ADR-0035 amendment
     * DB2). The caller already ruled out a relation head, so only the
     * JSON-or-refuse branch is left. Throws rather than compiling a path the
     * model cannot back, naming the offending target, matching the doctrine
     * that already governs a column's own path (ResolvesRecordPaths).
     */
    private function qualifySearchTarget(string $target, string $context): string
    {
        if (! str_contains($target, '.')) {
            return $target;
        }

        $model = $this->query?->getModel();
        $head = strtok($target, '.');

        if ($model !== null && ! $model->hasCast($head, ['array', 'json', 'object', 'collection'])) {
            throw new InvalidArgumentException(sprintf(
                'The %s "%s" is a dot path whose head "%s" is neither a relation nor a JSON-cast attribute on %s, so it cannot compile to SQL. Its leading segment must name a real relation, or a JSON-cast column, on %s.',
                $context,
                $target,
                $head,
                $model::class,
                $model::class,
            ));
        }

        return str_replace('.', '->', $target);
    }

    /** @return list<string> */
    private function splitSearchWords(string $term): array
    {
        if (! $this->shouldSplitSearchTerms()) {
            return [$term];
        }

        $words = preg_split('/\s+/', $term) ?: [];

        return array_values(array_filter($words, static fn (string $word): bool => $word !== ''));
    }

    /**
     * The in-memory twin of applySearch() for a records() array source
     * (ADR-0022 D2). Every declared search participant is checked for
     * in-memory support first, UNCONDITIONALLY, exactly as
     * HasFilters::recordMatchesFilters() checks every declared filter
     * regardless of whether it is applied this request: a records() table
     * that declares an unsupported construct fails loudly the moment
     * resolution runs against a record, not only when a reader happens to
     * search.
     *
     * @param  array<string, mixed>  $record
     * @param  array<string, string>  $columnSearches
     */
    private function recordMatchesSearch(array $record, ?string $term, array $columnSearches): bool
    {
        $this->assertSearchSupportsInMemory();

        foreach ($columnSearches as $key => $columnTerm) {
            $column = $this->findIndividuallySearchableColumn($key);

            if ($column === null) {
                continue;
            }

            foreach ($this->splitSearchWords($columnTerm) as $word) {
                if (! $this->recordMatchesAnyTarget($record, $column->searchTargets(), $word, ! $column->hasExplicitSearchTargets())) {
                    return false;
                }
            }
        }

        if ($term === null) {
            return true;
        }

        foreach ($this->splitSearchWords($term) as $word) {
            if (! $this->recordMatchesGlobalSearchWord($record, $word)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Every declared search construct this table cannot express in memory,
     * checked whether or not it is exercised by the current term (the same
     * unconditional shape as HasFilters::recordMatchesFilters()): a
     * searchUsing() override, any column's query() closure, any closure
     * target, and any EXPLICITLY declared dot-path target (column or extra),
     * since there is no model here to tell a relationship from a JSON column
     * the way the query half can.
     *
     * A column's own DEFAULT target (its key, dotted or not) is exempt: it has
     * always resolved through resolveArrayState()'s data_get walk, which is a
     * display operation with no relation-versus-JSON question to answer.
     */
    private function assertSearchSupportsInMemory(): void
    {
        if ($this->searchUsing !== null) {
            throw new InvalidArgumentException('This table declares searchUsing(), which cannot resolve in memory: it replaces the whole query-time search pass and requires a query() data source.');
        }

        foreach ($this->flatColumns as $column) {
            if (! $column->searchable) {
                continue;
            }

            if ($column->hasSearchQuery()) {
                throw new InvalidArgumentException(sprintf('The column "%s" declares a searchable() query() closure, which cannot resolve in memory: it requires a query() data source.', $column->key));
            }

            if (! $column->hasExplicitSearchTargets()) {
                continue;
            }

            foreach ($column->searchTargets() as $target) {
                $this->assertTargetSupportsInMemory($target, sprintf('The column "%s"', $column->key));
            }
        }

        foreach ($this->extraSearchTargets as $target) {
            $this->assertTargetSupportsInMemory($target, 'A table searchable() extra target');
        }
    }

    private function assertTargetSupportsInMemory(string|Closure $target, string $context): void
    {
        if ($target instanceof Closure) {
            throw new InvalidArgumentException(sprintf('%s is a closure, which cannot resolve in memory: it requires a query() data source.', $context));
        }

        if (str_contains($target, '.')) {
            throw new InvalidArgumentException(sprintf('%s ("%s") is a dot path, which cannot resolve in memory: there is no model here to tell a relationship from a JSON column, and a query() data source is required to answer that.', $context, $target));
        }
    }

    /**
     * @param  array<string, mixed>  $record
     * @param  list<string|Closure>  $targets  Already asserted supportsInMemory when not the exempt default target.
     */
    private function recordMatchesAnyTarget(array $record, array $targets, string $word, bool $isDefaultTarget): bool
    {
        $needle = mb_strtolower($word);

        foreach ($targets as $target) {
            if (! is_string($target)) {
                // Guarded by assertSearchSupportsInMemory() before this runs;
                // unreachable in practice, kept only so PHPStan sees a string.
                continue;
            }

            if (! $isDefaultTarget && str_contains($target, '.')) {
                // Guarded above too; defensive rather than load bearing.
                continue;
            }

            $value = $this->resolveArrayState($record, $target);

            if (is_scalar($value) && str_contains(mb_strtolower((string) $value), $needle)) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<string, mixed>  $record */
    private function recordMatchesGlobalSearchWord(array $record, string $word): bool
    {
        foreach ($this->flatColumns as $column) {
            if (! $column->isGloballySearchable()) {
                continue;
            }

            if ($this->recordMatchesAnyTarget($record, $column->searchTargets(), $word, ! $column->hasExplicitSearchTargets())) {
                return true;
            }
        }

        foreach ($this->extraSearchTargets as $target) {
            if ($this->recordMatchesAnyTarget($record, [$target], $word, false)) {
                return true;
            }
        }

        return false;
    }
}
