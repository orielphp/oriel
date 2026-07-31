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
 *
 * The machinery it reads the envelope and gates survival with moved to
 * ResolvesSelection in ADR-0050 D1, because `selectedKeys()` needs the same
 * three gates over the same envelope and neither question owns them. Nothing
 * about the reconciliation behaviour changed with the move.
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
        $mode = $this->selectionMode($request);

        // Both modes reduce to the same question asked of a different list.
        // In explicit mode the submitted keys ARE the selection, so the
        // survivors are the selection. In all mode the selection is everything
        // matching minus an except-list, and `total` refreshes from the server
        // on the redirect, so the count self-heals on its own; what
        // reconciliation owes that mode is pruning the except-list, because a
        // key that no longer matches can never be re-included and would
        // otherwise make the list grow without bound (S1b).
        $submitted = $this->envelopeKeys($request, $mode === 'all' ? 'deselected' : 'records');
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
