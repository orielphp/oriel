<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use LogicException;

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
        $keys = $this->orderedKeys($request);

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
}
