<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use LogicException;
use Oriel\Oriel\Schema\Support\NeighbourWindowExpression;

/**
 * Previous and next record inside the table's own filtered, ordered set, as the list the reader
 * came from defines them. The ordered member of the resolution family: filteredQuery() and
 * matchingKeys() omit the sort, which defines a neighbour. Selectability is not applied: a row the
 * reader cannot tick is still one they can open. The key is the anchor, not an offset, so an
 * insert or delete shifts the readout without skipping or repeating a neighbour, and a record that
 * left the set is detected (recordNeighbours() answers null).
 */
trait HasRecordNavigation
{
    private const string NEIGHBOUR_KEY = 'oriel_nav_key';

    private const string NEIGHBOUR_POSITION = 'oriel_nav_position';

    private const string NEIGHBOUR_TOTAL = 'oriel_nav_total';

    private const string NEIGHBOUR_PREVIOUS = 'oriel_nav_previous';

    private const string NEIGHBOUR_NEXT = 'oriel_nav_next';

    /**
     * Every matching row's `_key` in the resolved order across all pages, the ordered twin of
     * matchingKeys(). Sort, grouping and the reorder mode all apply, so "next" is the order on
     * screen. Refuses a non-total order, where two tying rows have no defined neighbour;
     * defaultKeySort (on by default) makes it total.
     *
     * @return list<string>
     */
    public function orderedKeys(Request $request): array
    {
        if ($this->records !== null) {
            return $this->orderedRecordKeys();
        }

        $this->refuseNavigatingDataSource();

        $query = $this->orderedFilteredQuery($request);

        if ($query === null) {
            return [];
        }

        $this->assertOrderIsTotal($query);

        return $this->pluckRowKeys($query);
    }

    /**
     * Null when the key is not in the set (filtered out or deleted while viewed): reported rather
     * than guessed. `position` is 1-based, like every position the reader sees.
     *
     * @return array{previous: string|null, next: string|null, position: int, total: int}|null
     */
    public function recordNeighbours(Request $request, string $key): ?array
    {
        $this->refuseNavigatingDataSource();

        $window = $this->records === null ? $this->neighbourWindow($request) : null;

        if ($window !== null) {
            return $this->readNeighbourWindow($window, $key);
        }

        return $this->neighboursAmong($this->orderedKeys($request), $key);
    }

    /**
     * The neighbour question in one statement bounded to one row, rather than transferring every
     * matching key. ROW_NUMBER(), COUNT(*) OVER () and LAG/LEAD were executed on SQLite,
     * PostgreSQL, MySQL, MariaDB and SQL Server. The window reuses the query's own order clauses
     * through the grammar's wrap() and getValue(), so no SQL is parsed or recompiled. Four shapes
     * fall back to the key transfer (slower, never wrong): a declared row key (its aliased select
     * is not reproduced), a UNION (its orders apply to the union), a DISTINCT (windows run before
     * it), and an order this cannot render.
     */
    private function neighbourWindow(Request $request): ?QueryBuilder
    {
        if ($this->getRecordKeyColumn() !== null) {
            return null;
        }

        $query = $this->orderedFilteredQuery($request);

        if ($query === null) {
            return null;
        }

        $this->assertOrderIsTotal($query);

        $base = $query->toBase();

        if ($base->distinct !== false || ($base->unions ?? []) !== []) {
            return null;
        }

        $window = NeighbourWindowExpression::over(
            $base->getGrammar(),
            $query->getModel()->getQualifiedKeyName(),
            self::orderClauses($base),
            $base->bindings['order'],
            [
                'key' => self::NEIGHBOUR_KEY,
                'position' => self::NEIGHBOUR_POSITION,
                'total' => self::NEIGHBOUR_TOTAL,
                'previous' => self::NEIGHBOUR_PREVIOUS,
                'next' => self::NEIGHBOUR_NEXT,
            ],
        );

        if ($window === null) {
            return null;
        }

        $inner = clone $base;
        $inner->orders = null;
        $inner->bindings['order'] = [];
        $inner->columns = $window['columns'];
        $inner->bindings['select'] = $window['bindings'];

        // A window cannot be filtered in the select that computes it, as the summary footer also
        // finds.
        return $base->newQuery()->fromSub($inner, 'oriel_neighbours');
    }

    /**
     * Null when the key is not in the set.
     *
     * @return array{previous: string|null, next: string|null, position: int, total: int}|null
     */
    private function readNeighbourWindow(QueryBuilder $window, string $key): ?array
    {
        $row = $window->where(self::NEIGHBOUR_KEY, $key)->first();

        if ($row === null) {
            return null;
        }

        /** @var array<string, mixed> $values */
        $values = (array) $row;

        return [
            'previous' => $this->neighbourKey($values[self::NEIGHBOUR_PREVIOUS] ?? null),
            'next' => $this->neighbourKey($values[self::NEIGHBOUR_NEXT] ?? null),
            'position' => self::neighbourCount($values[self::NEIGHBOUR_POSITION] ?? null),
            'total' => self::neighbourCount($values[self::NEIGHBOUR_TOTAL] ?? null),
        ];
    }

    /**
     * Narrowed for level 9: Laravel types `orders` loosely.
     *
     * @return list<array<string, mixed>>
     */
    private static function orderClauses(QueryBuilder $base): array
    {
        $clauses = [];

        foreach ($base->orders ?? [] as $order) {
            if (! is_array($order)) {
                continue;
            }

            $clause = [];

            foreach ($order as $name => $value) {
                $clause[(string) $name] = $value;
            }

            $clauses[] = $clause;
        }

        return $clauses;
    }

    /** Drivers return an int or a numeric string. */
    private static function neighbourCount(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /** Null at either edge. */
    private function neighbourKey(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * For a static source and the window's four fallback shapes.
     *
     * @param  list<string>  $keys
     * @return array{previous: string|null, next: string|null, position: int, total: int}|null
     */
    private function neighboursAmong(array $keys, string $key): ?array
    {
        $index = array_search($key, $keys, true);

        if (! is_int($index)) {
            return null;
        }

        return [
            'previous' => $index > 0 ? $keys[$index - 1] : null,
            'next' => $keys[$index + 1] ?? null,
            'position' => $index + 1,
            'total' => count($keys),
        ];
    }

    /**
     * The static source's keys in authored order, with no search or filter, as serializeRecords()
     * shows them (matchingKeys() filters, because it resolves a selection). An authored array
     * cannot drift mid-visit.
     *
     * @return list<string>
     */
    private function orderedRecordKeys(): array
    {
        $keys = [];

        foreach ($this->records ?? [] as $index => $record) {
            $rawKey = $record['_key'] ?? $index;
            $keys[] = is_scalar($rawKey) ? (string) $rawKey : (string) $index;
        }

        return $keys;
    }

    /**
     * Checked on the row key: on a pivot table with duplicates two rows share a model key.
     *
     * @param  Builder<covariant Model>  $query
     */
    private function assertOrderIsTotal(Builder $query): void
    {
        $rowKey = $this->getRecordKeyColumn() ?? $query->getModel()->getQualifiedKeyName();

        if ($this->hasDefaultKeySort() && $this->getRecordKeyColumn() === null) {
            return;
        }

        if ($this->ordersKeyAlready($query, $rowKey)) {
            return;
        }

        throw new LogicException(sprintf(
            'Record-to-record navigation needs a TOTAL order and this table\'s order does not reach "%s", so two tying rows would have no defined neighbour. Leave defaultKeySort() on, or name the row key in defaultSort().',
            $rowKey,
        ));
    }

    /**
     * A records() closure returns one page, so the last row on it would get no next record while
     * one exists.
     */
    private function refuseNavigatingDataSource(): void
    {
        if ($this->dataSource !== null) {
            throw new LogicException('This table is fed by a records() closure, which returns one page, so record-to-record navigation has no ordered set to draw a neighbour from. Navigate a query() table, or resolve neighbours from your own source.');
        }
    }
}
