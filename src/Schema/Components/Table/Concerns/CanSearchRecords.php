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
 * Global search exists when a column is globally searchable(), when the table declares extra
 * targets, or when forced with searchable(true|false), as v5's tri-state. Per-column search is
 * separate, gated on searchable(isIndividual: true). Composition follows v5: each column search is
 * its own AND group, targets OR within a group, and splitSearchTerms() makes each word its own AND
 * group; the group keeps an OR from leaking past a scoped base query.
 *
 * Divergences: terms split on whitespace only (v5's CSV tokenizer allows quoted phrases). Each
 * target is resolved on its own terms, where v5 tests the column's name, so
 * `searchable(['author.name'])` on a `title` column compiles to a JSON arrow there.
 */
trait CanSearchRecords
{
    /**
     * Replaces the localized string in place: one string is both the placeholder and the
     * accessible name.
     */
    private string|Closure|null $searchPlaceholder = null;

    /**
     * Integer milliseconds on the wire, since the renderer owns the timer; the setter takes
     * either those or v5's duration string. The default stays 400ms, not v5's 500.
     */
    private int|string|Closure|null $searchDebounce = null;

    private bool|Closure $searchOnBlur = false;

    public function searchPlaceholder(string|Closure|null $placeholder): static
    {
        $this->searchPlaceholder = $placeholder;

        return $this;
    }

    /**
     * How long the table waits after a keystroke: milliseconds, or v5's duration string (`'500ms'`,
     * `'1s'`). A string is checked at the call, and what a Closure resolves to at serialization.
     */
    public function searchDebounce(int|string|Closure|null $debounce): static
    {
        if (is_string($debounce)) {
            self::debounceMilliseconds($debounce);
        }

        $this->searchDebounce = $debounce;

        return $this;
    }

    private static function debounceMilliseconds(string $duration): int
    {
        if (preg_match('/^(\d+)(ms|s)$/', $duration, $matches) !== 1) {
            throw new InvalidArgumentException(sprintf('A search debounce is a number of milliseconds or a duration such as "500ms" or "1s", but "%s" was given.', $duration));
        }

        return (int) $matches[1] * ($matches[2] === 's' ? 1000 : 1);
    }

    public function searchOnBlur(bool|Closure $condition = true): static
    {
        $this->searchOnBlur = $condition;

        return $this;
    }

    /** Null when the localized default applies. */
    private function resolvedSearchPlaceholder(): ?string
    {
        $placeholder = $this->evaluate($this->searchPlaceholder);

        return is_string($placeholder) && $placeholder !== '' ? $placeholder : null;
    }

    /**
     * Each omitted at its default.
     *
     * @return array<string, int|bool>
     */
    private function searchTimingProps(): array
    {
        $props = [];

        $debounce = $this->evaluate($this->searchDebounce);
        $debounce = is_string($debounce) ? self::debounceMilliseconds($debounce) : $debounce;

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

    /** v5's tri-state: true or false forces the gate; null keeps it derived. */
    private ?bool $isSearchableOverride = null;

    /**
     * v5's extraSearchableColumns: attributes, dot paths (a relation chain via whereRelation(),
     * else a JSON path) or closures. Never on the wire.
     *
     * @var list<string|Closure>
     */
    private array $extraSearchTargets = [];

    /**
     * v5's searchUsing(): replaces the whole global pass with a closure receiving `query` and
     * `search`, never split. Per-column search is unaffected.
     */
    private ?Closure $searchUsing = null;

    private bool|Closure $splitSearchTerms = true;

    /**
     * v5's Table::searchable(): true or false forces the global gate; an array forces it on and
     * adds targets. Additive to each column's searchable().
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

    /** Null clears it. */
    public function searchUsing(?Closure $callback): static
    {
        $this->searchUsing = $callback;

        return $this;
    }

    /** Applies to the global term and every column search; searchUsing() bypasses it, as in v5. */
    public function splitSearchTerms(bool|Closure $condition = true): static
    {
        $this->splitSearchTerms = $condition;

        return $this;
    }

    private function shouldSplitSearchTerms(): bool
    {
        return (bool) $this->evaluate($this->splitSearchTerms);
    }

    /** The override, else any globally searchable column or extra target. */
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
     * Trimmed, or null when blank. records() stays request-blind when rendering; both sources
     * reach it through matchingKeys().
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string.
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
     * The whitelist for `column_search[key]=term`: only a declared, individually searchable column
     * with a non-blank string survives; anything else is dropped, since this is client input.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string.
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
     * Column searches first, then the global term, each its own AND group, as in v5. Returns the
     * builder so rendering and resolution share one applier.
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
     * A column's own query() closure replaces the default clause; else every target ORs.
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
     * Every globally searchable column, then the extra targets, ORed in document order, as in v5.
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
     * A closure is its own clause; a relation chain becomes one whereRelation() (Laravel nests one
     * EXISTS per hop); otherwise a JSON path. A to-many hop is fine for search (does any related
     * row match) though refused for an order (no single value). A column's default target goes
     * through qualifyPathForQuery(), shared with sort, so jsonPath() applies; an explicit target
     * resolves on its own string. Returns the next group's $isFirst.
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

        // Every comparison goes through LikeTerm, so a reader's `%` is literal; the ESCAPE clause
        // is what makes that work on SQLite.
        if ($path !== null) {
            $relationClause = $isFirst ? 'whereRelation' : 'orWhereRelation';

            $attribute = $path->relativeAttribute();

            $query->{$relationClause}(
                $path->relationName(),
                static function (Builder $related) use ($attribute, $word): void {
                    LikeTerm::contains($related, $attribute, $word, caseInsensitive: self::foldsSearchCase($related));
                },
            );

            return false;
        }

        $column = $isDefaultTarget
            ? $this->qualifyPathForQuery($target)
            : $this->qualifySearchTarget($target, $context);

        LikeTerm::contains($query, $column, $word, $clause === 'where' ? 'and' : 'or', self::foldsSearchCase($query));

        return false;
    }

    /**
     * v5's default: folded on PostgreSQL, whose LIKE is case sensitive, and left to the collation
     * elsewhere.
     *
     * @param  Builder<covariant Model>  $query
     */
    private static function foldsSearchCase(Builder $query): bool
    {
        return LikeTerm::foldsCaseInsensitively(null, $query->getModel()->getConnection()->getDriverName());
    }

    /**
     * One resolution for a column's dotted key and an explicit target, over the whole chain. Only
     * a default target consults the column's jsonPath(); an explicit one has no column.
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
     * Unchanged for a flat attribute, the arrow form for a JSON-cast head (as
     * qualifyPathForQuery()); a path the model cannot back throws, naming the target.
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

        $words = array_values(array_filter(preg_split('/\s+/', $term) ?: [], static fn (string $word): bool => $word !== ''));

        abort_if(count($words) > self::MAX_SEARCH_WORDS, 413);

        return $words;
    }

    /**
     * The in-memory twin for a records() source. Every declared participant is checked for
     * in-memory support up front, so an unsupported construct fails as soon as resolution runs,
     * not only when someone searches.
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
     * searchUsing(), column query() closures, closure targets and explicit dot-path targets cannot
     * run in memory (no model to tell relation from JSON). A column's default target is exempt: it
     * resolves through data_get.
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
                // Unreachable after assertSearchSupportsInMemory(); keeps PHPStan's string.
                continue;
            }

            if (! $isDefaultTarget && str_contains($target, '.')) {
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
