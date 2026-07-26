<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The declared order plus the request resolution and the sortable whitelist
 * (ADR-0011 D3): a request sort naming a sortable() column wins, any other is
 * ignored and the declared order applies.
 *
 * ORDERING COMPOSITION (ADR-0038 Q1, BREAKING). The table OWNS the ordering
 * whenever it has one to state: an active sort, whether clicked or declared,
 * REPLACES whatever ORDER BY the base query carried, so the clicked column is
 * the sort rather than a tiebreaker behind a relation's own `->latest()`. A
 * table that states no order at all leaves the base query's ordering untouched,
 * which is what keeps a pre-ordered relation a usable data source. This is a
 * deliberate divergence from Filament v5, re-verified 2026-07-26: v5's
 * `applySortingToTableQuery()` appends its `orderBy` and never reorders, so a
 * pre-ordered v5 table has the same dead header Oriel used to have.
 */
trait CanSortRecords
{
    /**
     * The declared order, as one or more column/direction pairs in priority
     * order. The first pair is the primary (the one that reaches the wire and
     * the header affordance); the rest are tiebreakers.
     *
     * @var list<array{column: string, direction: string}>
     */
    private array $defaultSortPairs = [];

    /**
     * The initial order used when the request carries no sort, and the
     * tiebreakers that hold under one (ADR-0038 Q2). Either a single column with
     * a direction, Filament's own shape, or a map of column to direction for a
     * composite order: `defaultSort(['read_at' => 'asc', 'created_at' =>
     * 'desc'])` is "unread first, newest within". A map rather than a list of
     * pairs because a column cannot be ordered twice, which the key enforces for
     * free. Every direction is validated at build time.
     *
     * @param  string|array<array-key, string>  $column  A column name, or a map of column to direction. Typed by array-key rather than string because PHP casts a numeric-string key to an int, which is the list form the guard below refuses.
     */
    public function defaultSort(string|array $column, ?string $direction = null): static
    {
        if (is_string($column)) {
            $this->defaultSortPairs = [['column' => $column, 'direction' => $this->normalizeSortDirection($direction ?? 'asc')]];

            return $this;
        }

        if ($direction !== null) {
            throw new InvalidArgumentException('A composite defaultSort() carries its own direction per column, so the second argument cannot be passed beside it.');
        }

        if ($column === []) {
            throw new InvalidArgumentException('A composite defaultSort() needs at least one column.');
        }

        $pairs = [];

        foreach ($column as $key => $pairDirection) {
            if (! is_string($key)) {
                throw new InvalidArgumentException(sprintf('A composite defaultSort() is a map of column to direction, so "%s" needs to be a key: defaultSort([\'%s\' => \'asc\']).', (string) $pairDirection, (string) $pairDirection));
            }

            $pairs[] = ['column' => $key, 'direction' => $this->normalizeSortDirection($pairDirection)];
        }

        $this->defaultSortPairs = $pairs;

        return $this;
    }

    private function normalizeSortDirection(string $direction): string
    {
        $normalized = strtolower($direction);

        if (! in_array($normalized, ['asc', 'desc'], true)) {
            throw new InvalidArgumentException(sprintf('The sort direction "%s" must be "asc" or "desc".', $direction));
        }

        return $normalized;
    }

    /**
     * Resolves the effective sort. A request sort naming a whitelisted
     * (sortable) column wins; a request sort naming any other column is ignored
     * and the default order applies, per ADR-0011 D3.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string (ADR-0037 T1).
     * @return array{column: string, direction: string}|null
     */
    private function resolveSort(array $state): ?array
    {
        $param = $state['sort'] ?? null;

        if (is_string($param) && $param !== '') {
            $first = explode(',', $param)[0];
            $descending = str_starts_with($first, '-');
            $column = ltrim($first, '-');

            if ($this->isSortableColumn($column)) {
                return ['column' => $column, 'direction' => $descending ? 'desc' : 'asc'];
            }
        }

        return $this->defaultSortState();
    }

    /**
     * @return array{column: string, direction: string}|null
     */
    private function defaultSortState(): ?array
    {
        return $this->defaultSortPairs[0] ?? null;
    }

    /**
     * Every column the declared order names, primary and tiebreakers alike, for
     * the construction guard that each is a declared column.
     *
     * @return list<string>
     */
    private function declaredSortColumns(): array
    {
        return array_column($this->defaultSortPairs, 'column');
    }

    /**
     * The effective order, primary first: the resolved sort, then every declared
     * pair the sort did not already name (ADR-0038 Q2). A clicked column takes
     * the primary slot and the declared pairs stay as tiebreakers behind it,
     * which is why "unread first, newest within" survives a reader clicking a
     * header. An empty list means the table states no order and the base query
     * keeps its own.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string (ADR-0037 T1).
     * @return list<array{column: string, direction: string}>
     */
    private function resolveOrder(array $state): array
    {
        $primary = $this->resolveSort($state);

        if ($primary === null) {
            return [];
        }

        $order = [$primary];

        foreach ($this->defaultSortPairs as $pair) {
            if ($pair['column'] !== $primary['column']) {
                $order[] = $pair;
            }
        }

        return $order;
    }

    /**
     * Applies the resolved order (ADR-0038 Q1). `reorder()` drops whatever the
     * base query carried, including a relation's `->latest()` and a scope's own
     * `orderBy`, before the table states its own; a table with nothing to state
     * touches the builder at all, so an author who wants the base ordering keeps
     * it by declaring no sort. The (mutated) builder is returned so this stays
     * one applier beside search and filters, per ADR-0022 D2.
     *
     * @param  Builder<covariant Model>  $query
     * @param  list<array{column: string, direction: string}>  $order
     * @return Builder<covariant Model>
     */
    private function applyOrder(Builder $query, array $order): Builder
    {
        if ($order === []) {
            return $query;
        }

        $query->reorder();

        foreach ($order as $pair) {
            $query->orderBy($this->qualifyPathForQuery($pair['column']), $pair['direction'] === 'desc' ? 'desc' : 'asc');
        }

        return $query;
    }

    private function isSortableColumn(string $key): bool
    {
        foreach ($this->flatColumns as $column) {
            if ($column->key === $key && $column->sortable) {
                return true;
            }
        }

        return false;
    }
}
