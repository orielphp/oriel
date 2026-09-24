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
 * The mutually exclusive data sources (ADR-0011): query() for a dynamic,
 * request-driven page of records, or records() for a static single page or,
 * given a closure, v5's custom data source (ADR-0100 D3). The serializer picks
 * the branch; this concern owns the setters, their exclusivity guard, and the
 * build-time refusals of what a closure source cannot serve.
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
     * The dynamic data source. Mutually exclusive with records(). It accepts a
     * builder for any model, since the table reads only declared column
     * attributes and never depends on the concrete model.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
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
     * The static or custom data source, mutually exclusive with query().
     *
     * An ARRAY is one request-blind page (ADR-0011 D2): each row an associative
     * array of column data, optionally carrying a "_key" row key (its list
     * position is used otherwise).
     *
     * A CLOSURE is v5's `records(Closure)` (ADR-0100 D3). The table resolves
     * the reader's state and validates it against what it declares, exactly as
     * it does for a query, and the closure receives it under v5's eight names
     * (`columnSearches`, `filters`, `page`, `recordsPerPage`, `search`, `sort`,
     * `sortColumn`, `sortDirection`) and applies it. It returns rows (an array or
     * a Collection of arrays or models) or a page (a LengthAwarePaginator, a
     * simple Paginator, or a CursorPaginator under paginationMode(Cursor)), and
     * what it returns decides the pager.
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
     * How a records() closure's selection resolves across pages (v5's
     * `resolveSelectedRecordsUsing()`). It receives the claimed keys, the
     * except-list and whether the client is tracking deselections, under v5's
     * six names, and returns the selected rows; the table still gates them by
     * selectability and the selection cap. Without it a selection resolves
     * against the page the reader is on, which is v5's rule too.
     */
    public function resolveSelectedRecordsUsing(?Closure $callback): static
    {
        $this->resolveSelectedRecordsUsing = $callback;

        return $this;
    }

    /**
     * Refuses, at build time and before the closure runs, every capability a
     * records() closure cannot serve (ADR-0100 D3). v5 lets each go quiet:
     * select-all-matching is forced to the current page
     * (`Table/Concerns/HasBulkActions.php:133`), summaries resolve over a null
     * query to no values (`Concerns/CanSummarizeRecords.php:69-88`), a group
     * header is drawn per run over an order the closure was never told about,
     * and reorder dies on a null query (`Concerns/CanReorderRecords.php:52`).
     * A capability that drops in silence is one the author discovers in
     * production, so each is named here instead (the ADR-0084 guard precedent).
     *
     * The query-shaped declarations are refused on the same ground: each is
     * author code, or a relation, that only ever runs against an Eloquent
     * builder, and the closure never builds one.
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

    /**
     * `resolveSelectedRecordsUsing()` is read only by a records() closure's
     * selection, so on any other source it would do nothing, and v5 ignores it
     * there in silence too (found by the refuter).
     */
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
