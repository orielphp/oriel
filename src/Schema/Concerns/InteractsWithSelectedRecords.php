<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use InvalidArgumentException;

/**
 * A plain action that carries the table's selection (ADR-0040 S1).
 *
 * Filament v5 puts `accessSelectedRecords()` on the base `Action`, not on
 * `BulkAction`: `BulkAction::setUp()` merely calls it for you (verified at
 * v5.6.7, `Concerns/InteractsWithSelectedRecords.php`). Oriel adopts the same
 * split. A `bulk-action` node stays a distinct type that hides until a
 * selection exists (ADR-0019 D5); an `action` that opts in here stays an
 * ordinary always-visible toolbar button and simply posts the selection
 * envelope with it when one exists.
 *
 * That difference is why this is a prop on `action` rather than the
 * `bulk: true` flag ADR-0019 D5 rejected. The rejected flag would have made one
 * node type mean two behaviours; this one keeps the behaviour of an action and
 * adds a payload.
 */
trait InteractsWithSelectedRecords
{
    private bool $accessesSelectedRecords = false;

    /**
     * The action's POST carries `{records, mode, deselected}`, exactly as a
     * bulk action's does, so the handler reads one envelope either way.
     * Omitted from the wire when false per canonical form.
     */
    public function accessSelectedRecords(bool $condition = true): static
    {
        if ($condition && $this->hasProp('url')) {
            throw new InvalidArgumentException('accessSelectedRecords() needs action(): navigation cannot carry a selection, so a url() action would silently drop it.');
        }

        $this->accessesSelectedRecords = $condition;

        return $this;
    }

    public function accessesSelectedRecords(): bool
    {
        return $this->accessesSelectedRecords;
    }

    /**
     * Guarded here rather than in the setter because url() may be declared
     * after it, the same both-orders problem the prefill and keepOpen guards
     * solve in resolveProps().
     */
    private function assertSelectionAccessIsDispatchable(): void
    {
        if ($this->accessesSelectedRecords && ! $this->hasProp('action')) {
            throw new InvalidArgumentException('accessSelectedRecords() needs action(): navigation cannot carry a selection, so a url() action would silently drop it.');
        }
    }
}
