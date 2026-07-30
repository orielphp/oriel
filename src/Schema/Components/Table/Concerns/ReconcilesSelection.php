<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Illuminate\Http\Request;

/**
 * Selection reconciliation after a bulk action (ADR-0026 D4, executing the
 * design its amendment of 2026-07-27 recorded).
 *
 * THE DEFECT. A bulk action's visit is `preserveState: true`, so the client's
 * selection survives it unless the action declares
 * `deselectRecordsAfterCompletion()`. After the action completes the client may
 * therefore hold keys for records that no longer exist (a bulk delete), records
 * that still exist but no longer match the current search and filters (an
 * action that changes the very attribute the table is filtered on, which is the
 * wrinkle D4 recorded), or records that are no longer selectable (an action
 * that flips the attribute `checkIfRecordIsSelectableUsing()` reads). The
 * banner's count is then wrong, and the NEXT bulk action posts keys the server
 * has to discard.
 *
 * PARITY IS THE FLOOR, and here there is no floor. Filament v5 does not
 * reconcile at all, verified against v5.7.3: `Action::call()`'s `finally` calls
 * `deselectAllTableRecords()` only when `shouldDeselectRecordsAfterCompletion()`
 * is true (default false), and that is a full RESET rather than a prune;
 * nothing in `InteractsWithSelectedRecords`, `HasBulkActions` or `table.js`
 * re-validates a held selection against records that still exist, and
 * `isRecordSelectable()` is invoked only forward (computing what select-all
 * should add, the count badge, and whether to draw a checkbox), never against
 * keys already held. v5's `all` mode is incidentally harmless because it is
 * query-driven (`whereKeyNot` over a live query, so dead keys are a no-op); its
 * explicit-ID branch has no such protection. This is an extension, recorded as
 * one.
 *
 * WHO COMPUTES. The server, because the client only ever sees one page and a
 * selection legitimately spans pages. Intersecting with the keys the refreshed
 * PAGE contains fails for the identical reason and reads like server authority
 * without being it: a reader who selected forty rows across four pages would
 * come back holding only the ten the current page happens to render.
 *
 * WHAT GATES SURVIVAL (S1a). Existence, the search, the filters, and the
 * ADR-0040 S2 selectability predicate, all of them, because all four fall out
 * of resolving the submitted keys through the same path the rows were rendered
 * through. The filter gate is the point rather than a side effect: D4's
 * original wrinkle is precisely a record the action moved OUT of the current
 * filter. ADR-0019's clear-on-filter-change does not cover it, because that
 * rule fires when the READER changes the filter, not when the action changes
 * the record.
 */
trait ReconcilesSelection
{
    /**
     * The survivors, when this very table object is the one that reconciled.
     *
     * The redirect path cannot use it: the handler's table and the next
     * render's table are different objects in different requests, which is what
     * the flash is for. It exists for the two cases where they are the SAME
     * object, and it is not a cache: a handler that renders its own response
     * instead of redirecting, and a fixture, both serialize the table they just
     * reconciled, and neither should need a session to do it.
     *
     * @var array{mode: 'explicit', records: list<string>}|array{mode: 'all', deselected: list<string>}|null
     */
    private ?array $reconciledSelection = null;

    /**
     * Reconciles the selection this request submitted and flashes the survivors
     * for the next render. Call it in the bulk-action handler, beside the work
     * the handler already does, and after that work: it resolves against the
     * state the action left behind.
     *
     * Returns the reconciled envelope in the same shape the client posted, so a
     * handler that wants to report on it does not have to re-derive it.
     *
     * DO NOT CALL IT from a handler whose action declares
     * `deselectRecordsAfterCompletion()`. There is nothing to reconcile: the
     * client clears its own selection on that action's success branch, so the
     * survivors would be computed, flashed and then discarded. Not calling it
     * IS the short-circuit, and it is what makes "no prop is emitted" a
     * property of that path rather than advice.
     *
     * @return array{mode: 'explicit', records: list<string>}|array{mode: 'all', deselected: list<string>}
     */
    public function reconcileSelection(Request $request): array
    {
        $mode = $request->string('mode')->toString() === 'all' ? 'all' : 'explicit';

        // Both modes reduce to the same question asked of a different list.
        // In explicit mode the submitted keys ARE the selection, so the
        // survivors are the selection. In all mode the selection is everything
        // matching minus an except-list, and `total` refreshes from the server
        // on the redirect, so the count self-heals on its own; what
        // reconciliation owes that mode is pruning the except-list, because a
        // key that no longer matches can never be re-included and would
        // otherwise make the list grow without bound (S1b).
        $submitted = $this->submittedKeys($request, $mode);
        $survivors = $this->survivingKeys($submitted, $request);

        $reconciled = $mode === 'all'
            ? ['mode' => 'all', 'deselected' => $survivors]
            : ['mode' => 'explicit', 'records' => $survivors];

        $this->reconciledSelection = $reconciled;

        // A stateless request has nothing to flash to and needs nothing: it
        // cannot be followed by the render that would read it.
        if ($request->hasSession()) {
            $request->session()->flash($this->reconciledSelectionKey(), $reconciled);
        }

        return $reconciled;
    }

    /**
     * The submitted keys, read off the ADR-0022 D5 envelope the bulk action
     * POST already carries. No new request is invented and no GET has to carry
     * a selection, which is the transport wall ADR-0026 D3 and ADR-0041 P2 both
     * hit.
     *
     * @return list<string>
     */
    private function submittedKeys(Request $request, string $mode): array
    {
        $raw = $request->input($mode === 'all' ? 'deselected' : 'records', []);

        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_map(
            static fn (mixed $key): string => is_scalar($key) ? (string) $key : '',
            $raw,
        ));
    }

    /**
     * Which of `$keys` still matches, in the order they were submitted.
     *
     * NOT a fork of matchingKeys(). It applies the identical three gates and
     * reaches the query through searchedAndFilteredQuery(), the same internal
     * path serializeQuery() renders through, so resolution and render cannot
     * disagree. What differs is the SCOPE: matchingKeys() answers "every key
     * that matches", which on a large table is the whole matching set, and this
     * question is bounded by the submitted keys, which are by definition few
     * enough to have fitted in a request body. The predicate branch loads
     * models for the same reason matchingKeys() does, since a PHP closure is
     * not SQL, but it now loads at most as many as were posted.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    private function survivingKeys(array $keys, Request $request): array
    {
        if ($keys === []) {
            return [];
        }

        $surviving = $this->records !== null
            ? array_intersect($keys, $this->matchingRecordKeys($request))
            : $this->survivingQueryKeys($keys, $request);

        $lookup = array_flip($surviving);

        // Submitted order, deduplicated: the client holds a set, and a stable
        // order is what lets a test read the prop rather than sort it first.
        $seen = [];

        return array_values(array_filter(
            $keys,
            static function (string $key) use ($lookup, &$seen): bool {
                if (! array_key_exists($key, $lookup) || array_key_exists($key, $seen)) {
                    return false;
                }

                $seen[$key] = true;

                return true;
            },
        ));
    }

    /**
     * @param  list<string>  $keys
     * @return list<string>
     */
    private function survivingQueryKeys(array $keys, Request $request): array
    {
        $query = $this->searchedAndFilteredQuery($request);

        if ($query === null) {
            return [];
        }

        // Row identity, not model identity (ADR-0047 D4): with duplicates
        // allowed the surviving keys are pivot keys, so the constraint has to
        // be the row key column too, or whereKey would compare a pivot key
        // against the related model's key and reconcile nothing.
        $query = $this->constrainToRowKeys($query, $keys);

        if (! $this->checksIfRecordIsSelectable()) {
            return $this->pluckRowKeys($query);
        }

        $surviving = [];

        foreach ($this->lazyByRowKey($query) as $model) {
            if (! $this->isRecordSelectable($model)) {
                continue;
            }

            $surviving[] = $this->resolveRowKey($model);
        }

        return $surviving;
    }

    /**
     * The session key the survivors cross the redirect on, namespaced by the
     * table's own id. A bulk action's response is a 302, so the survivors
     * cannot ride its body; they are flashed by the handler's request and read
     * by the render that follows it. The id is mandatory on every table and is
     * already its identity on the wire, and Envelope refuses to serialize two
     * tables that would collide, so it is the join between the two requests.
     */
    private function reconciledSelectionKey(): string
    {
        return 'oriel.selection.'.$this->id;
    }

    /**
     * The survivors, if this render follows a handler that reconciled.
     *
     * A DELIBERATE EXCEPTION TO CANONICAL MINIMISATION, and the only one on
     * this node: the prop is emitted even when the survivor list is EMPTY,
     * because its presence is the instruction. Absent means "the client keeps
     * what it has"; present-and-empty means "replace what you have with
     * nothing", which is exactly what a bulk delete of the whole selection must
     * say. Minimising the empty case away would make the most important
     * outcome indistinguishable from no outcome at all.
     *
     * @return array<string, mixed>
     */
    private function reconciledSelectionProps(): array
    {
        if ($this->reconciledSelection !== null) {
            return ['reconciledSelection' => $this->reconciledSelection];
        }

        if (! app()->bound('session') || ! request()->hasSession()) {
            return [];
        }

        $reconciled = request()->session()->get($this->reconciledSelectionKey());

        return is_array($reconciled) ? ['reconciledSelection' => $reconciled] : [];
    }
}
