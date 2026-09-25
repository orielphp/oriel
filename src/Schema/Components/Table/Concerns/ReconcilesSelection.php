<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Illuminate\Http\Request;

/**
 * Selection reconciliation after a bulk action. A bulk visit preserves state, so unless the action
 * deselects afterwards the client may hold keys for deleted rows, rows that no longer match the
 * filters (an action that changed the filtered attribute), or rows no longer selectable; the
 * banner count is then wrong and the next action posts dead keys. v5 does not reconcile (it can
 * only reset). The server computes survivors, since a selection spans pages the client never sees.
 * Survival is gated by existence, search, filters and selectability, by resolving the keys through
 * the rows' own path; the filter gate is the point, since the reader did not change the filter.
 * The shared machinery lives in ResolvesSelection.
 */
trait ReconcilesSelection
{
    /**
     * For when the reconciling table is the rendering one (a handler rendering its own response, a
     * fixture), so no session is needed; the redirect path uses the flash.
     *
     * @var array{mode: 'explicit', records: list<string>}|array{mode: 'all', deselected: list<string>}|null
     */
    private ?array $reconciledSelection = null;

    /**
     * Reconciles the submitted selection and flashes the survivors for the next render. Call it in
     * the bulk handler, after the work, since it resolves against the state the action left.
     * Returns the envelope in the posted shape. Do not call it for an action with
     * deselectRecordsAfterCompletion(): the client already clears its selection.
     *
     * @return array{mode: 'explicit', records: list<string>}|array{mode: 'all', deselected: list<string>}
     */
    public function reconcileSelection(Request $request): array
    {
        $mode = $this->selectionMode($request);

        // Explicit mode: the survivors are the selection. All mode: `total` refreshes on the
        // redirect, so only the except-list is pruned, or it would grow without bound.
        $submitted = $this->envelopeKeys($request, $mode === 'all' ? 'deselected' : 'records');
        $survivors = $this->survivingKeys($submitted, $request);

        $reconciled = $mode === 'all'
            ? ['mode' => 'all', 'deselected' => $survivors]
            : ['mode' => 'explicit', 'records' => $survivors];

        $this->reconciledSelection = $reconciled;

        // No session, no following render to read a flash.
        if ($request->hasSession()) {
            $request->session()->flash($this->reconciledSelectionKey(), $reconciled);
        }

        return $reconciled;
    }

    /**
     * A bulk response is a 302, so survivors cross on a flash keyed by the table id, which is
     * mandatory and unique per envelope.
     */
    private function reconciledSelectionKey(): string
    {
        return 'oriel.selection.'.$this->id;
    }

    /**
     * Emitted even when empty, the one exception to minimisation: absent means "keep what you
     * have", present-and-empty means "clear", which a bulk delete of the whole selection must say.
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
