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
 * Record-to-record navigation inside the table's own filtered, ordered set
 * (ADR-0075). The table answers "what sits either side of this record, and
 * where in the set is it", so a reader on one record's page can move to the
 * previous or next record AS THE LIST THEY CAME FROM defines them.
 *
 * THIS IS THE ORDERED MEMBER OF THE RESOLUTION FAMILY, and it exists because
 * the other two deliberately are not. `filteredQuery()` and `matchingKeys()`
 * apply search and filters and omit the sort (ADR-0022 D2), which is right for
 * a select-all resolution and useless for a neighbour: a neighbour is only
 * defined by an ORDER. So the family gains a third shape rather than a fourth
 * meaning for an existing one.
 *
 * SELECTABILITY IS NOT APPLIED, and the asymmetry with `matchingKeys()` is
 * deliberate rather than an omission. That method filters by
 * `checkIfRecordIsSelectableUsing()` because it resolves a WRITE set and a
 * reader must never write to a row they had no checkbox for (ADR-0040 S2).
 * Navigation resolves a READ set: a record the reader can see but not tick is
 * still a record they can open, and skipping it would make Next jump over rows
 * that are plainly on screen.
 *
 * THE KEY IS THE ANCHOR, NOT AN OFFSET (D1). Neighbours are derived from where
 * the current record NOW sits, so a record inserted or removed between two
 * navigations shifts the position readout and never skips or repeats a
 * neighbour. A stored offset would be the one drifted value this project's
 * dialect has no way to refuse: every other family sanitizes a value that fails
 * its whitelist and falls back to a declared default (ADR-0011 D3, ADR-0051 D1,
 * ADR-0025), and an integer position fails no whitelist while silently
 * resolving to a DIFFERENT record. ADR-0051 D1 elected that cost in the terms
 * that decide this one: an old bookmark stops applying its filter rather than
 * applying a wrong one.
 *
 * A record that has left the set entirely is therefore DETECTABLE, which an
 * offset cannot be, and it is reported rather than guessed: `recordNeighbours()`
 * answers null and the node draws neither neighbour.
 */
trait HasRecordNavigation
{
    /** The five derived column names the neighbour window selects under. */
    private const string NEIGHBOUR_KEY = 'oriel_nav_key';

    private const string NEIGHBOUR_POSITION = 'oriel_nav_position';

    private const string NEIGHBOUR_TOTAL = 'oriel_nav_total';

    private const string NEIGHBOUR_PREVIOUS = 'oriel_nav_previous';

    private const string NEIGHBOUR_NEXT = 'oriel_nav_next';

    /**
     * Every matching row's reserved `_key`, in the table's own resolved order,
     * across every page. The ordered twin of `matchingKeys()`.
     *
     * Sort, grouping and the reorder mode are all applied, because all three
     * decide what "next" means: grouping's clause leads the order (ADR-0058 D3)
     * and the reorder mode overrides it (ADR-0055 D5), so a reader navigating
     * while either is active moves through the order they can actually see.
     * Pagination is not applied, which is the whole point: the set spans pages.
     *
     * REFUSES when the resolved order is not TOTAL, because two tying rows have
     * no defined neighbour and the database is free to return them in either
     * order on either request. The default satisfies this without an author
     * doing anything: `defaultKeySort` appends the key behind whatever order
     * resolves and is on by default (ADR-0053 D3). The refusal is reachable only
     * by turning that off, which is the one case where the answer would be a
     * coin flip dressed as a position. The live consumer this capability comes
     * from runs exactly that risk: its shared order filter offers a title order
     * with no tiebreaker at all, so two identically titled records have no
     * stable neighbour there.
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
     * What sits either side of one record, and where in the set it sits.
     *
     * Answers null when the key is not in the set at all, which is the drift
     * case an offset cannot see: the record was filtered out, or deleted, while
     * the reader was looking at it. Reporting that beats inventing a neighbour
     * from a stale position, and it is the same posture the drift contract takes
     * everywhere else (ADR-0069 D2) — say what stopped applying rather than
     * apply something wrong.
     *
     * `position` is 1-based, to match every other position this project shows a
     * reader (the pagination summary, the reorder announcements).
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
     * The neighbour question asked of the DATABASE, in one statement, with the
     * answer bounded to one row.
     *
     * THIS EXISTS BECAUSE THE RECORD IT REPLACES WAS UNTRUE. ADR-0075:67 priced
     * this feature as "O(N) in the reader's position ... (M) [in] transferred
     * scalars", and that was false from the day it shipped: `orderedKeys()`
     * reaches `pluckRowKeys()`, which takes no limit, so a record page
     * transferred EVERY matching key on every render and was bounded by the SET
     * rather than by the reader's position. The answer was always right, which
     * is why the whole suite stayed green on a claim the code did not keep. The
     * cost sentence is corrected in a dated amendment on that record rather than
     * left standing beside this fix.
     *
     * `ROW_NUMBER()` and `COUNT(*) OVER ()` were proven portable by the
     * 2026-09-15 probe recorded in `adr/README.md`. `LAG`/`LEAD` are this
     * member's own new constructs, so they were EXECUTED rather than compiled,
     * on the same five drivers, 2026-09-16 — which is that probe's own recorded
     * lesson, since `Grammar::whereRowValues()` has no per-driver override and
     * compile-time portability would have returned a false green. SQLite 3.45.2,
     * PostgreSQL 17.11, MySQL 8.4.11, MariaDB 11.8.9 and SQL Server
     * 16.0.4275.2, each returning position, total, previous and next from one
     * statement, with the filtered-out key returning no row.
     *
     * THE ORDER MOVES INTO THE WINDOW RATHER THAN BEING RECOMPILED. Every clause
     * `applyOrder()` produced is already a grammar-ready string or an
     * `Expression` on the base query (Laravel converts an order subquery into an
     * `Expression` plus bindings in the `order` group), so the window is composed
     * from the query's own orders through the grammar's public `wrap()` and
     * `getValue()`. No SQL is parsed, and nothing recompiles a clause the table
     * already decided.
     *
     * FOUR SHAPES FALL BACK to the transfer, and each is a correctness limit
     * rather than a preference: a declared row key (`recordKey()`, the ADR-0047
     * pivot-duplicates regime, where the key is plucked from an aliased select
     * this window does not reproduce), a UNION (whose orders live in
     * `unionOrders` and apply to the union rather than to either branch), a
     * DISTINCT (window functions run before `DISTINCT`, so the count would be of
     * the wrong set), and an order this method cannot render. The fallback is
     * the old path exactly, so it is slower and never wrong.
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

        // `fromSub()` is the same composition ADR-0034's summary footer uses
        // (`HasSummaries.php:142-146`), for the same reason: a window cannot be
        // filtered in the same select that computes it.
        return $base->newQuery()->fromSub($inner, 'oriel_neighbours');
    }

    /**
     * One row, or null when the key is not in the set at all — the drift case
     * the whole design is anchored on, answered here by the row simply not
     * being there.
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
     * The query's own order clauses, narrowed to the shape the window composer
     * reads. Laravel types `orders` loosely enough that level 9 will not hand it
     * over unchecked, and a clause that is not an array cannot be a clause.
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

    /** A window's integer answer. Drivers return these as int or as a numeric string. */
    private static function neighbourCount(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /** A neighbour key as the reserved `_key` string, or null at either edge. */
    private function neighbourKey(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * The in-memory answer, for a static source and for the four query shapes
     * the window falls back from.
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
     * The static source's ordered keys: the order the author handed them over,
     * with no search and no filter applied.
     *
     * This mirrors `serializeRecords()` rather than `matchingKeys()`, and the
     * two disagree on purpose. `serializeRecords()` never consults the request
     * (ADR-0011 D2), so the rows a reader SAW on a records() table are the whole
     * array in document order; navigation has to move through that same set or
     * Next would skip rows visibly on screen. `matchingKeys()` applies its
     * in-memory matchers because it resolves a selection, which is a different
     * question. Render equals resolution, per source.
     *
     * A static source has no drift to speak of: the array is authored, not
     * queried, so the set cannot change under the reader mid-visit.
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
     * The order must decide every pair of rows, or a neighbour is undefined.
     *
     * The check is on the ROW key rather than the model key, because those come
     * apart on a pivot table that allows duplicates (ADR-0047): two rows there
     * share a model key, so an order reaching only the model key leaves them
     * tying even though their pivot keys differ. `recordKey()` declares which
     * column identifies a row, and that is the column an order has to reach.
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
     * A records() closure returns one page (ADR-0100 D3), so no call can see the
     * whole ordered set a neighbour is drawn from; answering from the page alone
     * would hand the last row on it no next record while one exists.
     */
    private function refuseNavigatingDataSource(): void
    {
        if ($this->dataSource !== null) {
            throw new LogicException('This table is fed by a records() closure, which returns one page, so record-to-record navigation has no ordered set to draw a neighbour from. Navigate a query() table, or resolve neighbours from your own source.');
        }
    }
}
