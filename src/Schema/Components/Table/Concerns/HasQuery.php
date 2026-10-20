<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Filters\Filter;
use Oriel\Oriel\Schema\Filters\QueryBuilder;
use Oriel\Oriel\Schema\Filters\SelectFilter;
use Oriel\Oriel\Schema\Filters\TernaryFilter;
use Oriel\Oriel\Schema\Support\GroupedScope;

/**
 * The mutually exclusive data sources: query() for a request-driven page, records() for a static
 * page or, given a closure, v5's custom data source. This concern owns the setters, the
 * exclusivity guard and the build-time refusals for a closure source.
 */
trait HasQuery
{
    /** @var Builder<covariant Model>|null */
    private ?Builder $query = null;

    /** @var list<array<string, mixed>>|null */
    private ?array $records = null;

    private ?Closure $dataSource = null;

    private ?Closure $resolveSelectedRecordsUsing = null;

    /** @var list<Closure> */
    private array $queryScopes = [];

    /**
     * Any model: the table reads only declared column attributes.
     *
     * @param  Builder<covariant Model>  $query
     */
    public function query(Builder $query): static
    {
        if ($this->records !== null || $this->dataSource !== null) {
            throw new InvalidArgumentException('A table takes either query() or records(), never both.');
        }

        $this->query = $query;

        return $this;
    }

    /**
     * v5's modifyQueryUsing(): a scope appended to the table's query and run wherever the table
     * reads it, with `query` and `isResolvingRecord` (true while one record is looked up by its
     * key). Scopes run in the order they were added, each mutating the builder it is given. What a
     * scope adds to the where clause is grouped apart from the rest, so an orWhere in it cannot
     * widen the query; an ordering it adds is the table's base ordering, which a sort replaces.
     * Refused where there is no query to narrow.
     *
     * @param  Closure(Builder<covariant Model>, bool): mixed  $callback
     */
    public function modifyQueryUsing(Closure $callback): static
    {
        $this->queryScopes[] = $callback;

        return $this;
    }

    /**
     * v5's name, and the scoped query it returns: a clone, so reading it stacks nothing. Null for a
     * records() table.
     *
     * @return Builder<covariant Model>|null
     */
    public function getQuery(bool $isResolvingRecord = false): ?Builder
    {
        return $this->scopedQuery($isResolvingRecord);
    }

    /**
     * Every read of the table's own query starts here, so a scope holds on every path: the rows and
     * their count, the search, the filters, the summaries, the selection, a reorder and an export.
     *
     * @return Builder<covariant Model>|null
     */
    private function scopedQuery(bool $isResolvingRecord = false): ?Builder
    {
        if ($this->query === null) {
            return null;
        }

        $query = clone $this->query;

        GroupedScope::groupExisting($query);

        foreach ($this->queryScopes as $scope) {
            GroupedScope::run($query, function (Builder $scoped) use ($scope, $isResolvingRecord, $query): void {
                $result = $this->evaluate($scope, ['query' => $scoped, 'isResolvingRecord' => $isResolvingRecord]);

                if ($result !== null && $result !== $query) {
                    throw new InvalidArgumentException(sprintf(
                        'A modifyQueryUsing() closure on the table "%s" must return the builder it was given or nothing; it returned %s. It narrows the query in place, so a different builder would slip out from under the scope.',
                        $this->id,
                        $result instanceof Builder ? 'another builder' : get_debug_type($result),
                    ));
                }
            });
        }

        return $query;
    }

    /**
     * For the paths that have already refused a table without a query.
     *
     * @return Builder<covariant Model>
     */
    private function requireScopedQuery(bool $isResolvingRecord = false): Builder
    {
        return $this->scopedQuery($isResolvingRecord) ?? throw new LogicException(sprintf('The table "%s" has no query() to read.', $this->id));
    }

    /** Only a query() can be narrowed; elsewhere the scope would do nothing, and v5 ignores it silently. */
    private function assertQueryScopesHaveAQuery(): void
    {
        if ($this->queryScopes !== [] && $this->query === null) {
            throw new LogicException(sprintf(
                'The table "%s" declares modifyQueryUsing() and is fed by %s. Only a query() can be narrowed: %s.',
                $this->id,
                $this->dataSource !== null ? 'a records() closure' : 'records()',
                $this->dataSource !== null ? 'apply the scope inside the closure, which builds its own query' : 'an array is already the rows',
            ));
        }
    }

    /**
     * An array is one request-blind page: associative rows, each optionally carrying a `_key`
     * (else its position). A closure is v5's records(Closure): the table resolves and validates
     * the reader's state and passes it under v5's eight names (`columnSearches`, `filters`,
     * `page`, `recordsPerPage`, `search`, `sort`, `sortColumn`, `sortDirection`). It returns rows
     * (arrays or models) or a page (LengthAwarePaginator, Paginator, or CursorPaginator under
     * paginationMode(Cursor)), which picks the pager.
     *
     * @param  array<array<string, mixed>>|Closure  $records
     */
    public function records(array|Closure $records): static
    {
        if ($this->query !== null) {
            throw new InvalidArgumentException('A table takes either query() or records(), never both.');
        }

        if ($records instanceof Closure) {
            $this->dataSource = $records;
            $this->records = null;

            return $this;
        }

        $this->records = array_values($records);
        $this->dataSource = null;

        return $this;
    }

    /**
     * v5's resolveSelectedRecordsUsing(): receives the claimed keys, the except-list and whether
     * deselections are tracked, under v5's six names, and returns the rows; selectability and the
     * cap still apply. Without it, a selection resolves against the current page, as in v5.
     */
    public function resolveSelectedRecordsUsing(?Closure $callback): static
    {
        $this->resolveSelectedRecordsUsing = $callback;

        return $this;
    }

    /**
     * Refuses at build time what a records() closure cannot serve, each of which v5 lets go quiet:
     * summaries, grouping over an order the closure never saw, reordering, and the query-shaped
     * declarations that only run against an Eloquent builder. Select-all-matching is not among
     * them: a closure table is page-only by construction, as v5's is, and says so on the wire.
     */
    private function assertClosureSourceIsServable(): void
    {
        if ($this->dataSource === null) {
            return;
        }

        $refusal = match (true) {
            $this->hasGroups() => 'declares groups(): the closure receives no grouping state, so a group the reader picks could never order the rows it returns',
            $this->hasSummarizedColumn() => 'a column calls summarize(): a summary aggregates the whole matching set, and the closure returns one page of it',
            $this->isReorderable() => 'calls reorderable(): a new order is written to a database column the closure does not own',
            default => $this->firstQueryShapedDeclaration(),
        };

        if ($refusal !== null) {
            throw new LogicException(sprintf('The table "%s" is fed by a records() closure and %s.', $this->id, $refusal));
        }
    }

    /** Only a records() closure reads it; elsewhere it would do nothing (v5 ignores it silently). */
    private function assertSelectionResolverHasASource(): void
    {
        if ($this->resolveSelectedRecordsUsing !== null && $this->dataSource === null) {
            throw new LogicException(sprintf(
                'The table "%s" declares resolveSelectedRecordsUsing() and is not fed by a records() closure. Only a closure\'s selection is resolved through it; a query() or a records() array resolves its own, so the callback would never run.',
                $this->id,
            ));
        }
    }

    private function firstQueryShapedDeclaration(): ?string
    {
        if ($this->searchUsing !== null) {
            return 'declares searchUsing(), which rewrites a query the closure never builds. Apply the search inside the closure, which receives $search';
        }

        foreach ($this->flatColumns as $column) {
            if ($column->hasSearchQuery() || ($column->hasExplicitSearchTargets() && array_filter($column->searchTargets(), static fn (mixed $target): bool => $target instanceof Closure) !== [])) {
                return sprintf('its column "%s" passes a searchable() closure, which shapes a query the closure never builds. Apply the search inside the closure, which receives $search and $columnSearches', $column->key);
            }

            if ($column->sortUsing !== null) {
                return sprintf('its column "%s" passes sortUsing, an order for a query the closure never builds. Order inside the closure, which receives $sortColumn and $sortDirection', $column->key);
            }

            if ($column->sortColumns !== null) {
                return sprintf('its column "%s" passes a sortable() list, an order for a query the closure never builds. Order inside the closure, which receives $sortColumn and $sortDirection', $column->key);
            }

            if ($column->hasRelationshipAggregates()) {
                return sprintf('its column "%s" aggregates a relationship (counts(), exists(), avg(), max(), min() or sum()), which is a subquery on a builder the closure never builds. Return the value in each row instead', $column->key);
            }

            if ($column->jsonPath) {
                return sprintf('its column "%s" calls jsonPath(), which compiles a path to SQL the closure never runs', $column->key);
            }
        }

        foreach ($this->extraSearchTargets as $target) {
            if ($target instanceof Closure) {
                return 'passes a searchable() extra target closure, which shapes a query the closure never builds. Apply the search inside the closure, which receives $search';
            }
        }

        foreach ($this->filters as $filter) {
            $query = match (true) {
                ($filter instanceof Filter || $filter instanceof SelectFilter) && $filter->hasQueryCallback() => 'passes query()',
                $filter instanceof TernaryFilter && ! $filter->supportsInMemory() => 'passes queries()',
                $filter instanceof QueryBuilder => 'is a QueryBuilder, which compiles its rules to SQL',
                default => null,
            };

            if ($query !== null) {
                return sprintf('its filter "%s" %s, which only ever runs against a builder the closure never builds. Read the filter\'s state inside the closure, which receives $filters', $filter->name(), $query);
            }
        }

        $primary = $this->defaultSortExpressions[0] ?? null;

        if (count($this->defaultSortExpressions) > 1 || ($primary !== null && ! $primary->isPlainColumnReference())) {
            return 'declares a defaultSort() beyond one plain column: the closure receives one sort column and one direction, so a tiebreaker or an expression would never reach it';
        }

        return null;
    }
}
