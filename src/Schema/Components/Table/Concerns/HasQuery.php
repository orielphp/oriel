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
use Oriel\Oriel\Schema\Filters\TernaryFilter;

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
     * v5's name. Null for a records() table.
     *
     * @return Builder<covariant Model>|null
     */
    public function getQuery(): ?Builder
    {
        return $this->query;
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
     * select-all-matching, summaries, grouping over an order the closure never saw, reordering,
     * and the query-shaped declarations that only run against an Eloquent builder.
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
            $this->isSelectionEnabled() && ! $this->selectsCurrentPageOnly() => 'offers "select all matching" through its bulk actions: the closure returns one page, and nothing can enumerate the rest of the matching set. Declare selectCurrentPageOnly(), and resolveSelectedRecordsUsing() to resolve a selection that spans pages',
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
                $filter instanceof Filter && $filter->hasQueryCallback() => 'passes query()',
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
