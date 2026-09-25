<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use InvalidArgumentException;

/**
 * A plain action that carries the table's selection. v5 puts `accessSelectedRecords()` on the base
 * `Action`, and `BulkAction::setUp()` calls it; Oriel keeps that split. A `bulk-action` node is a
 * distinct type that hides until a selection exists; an `action` that opts in here stays an
 * ordinary always-visible button that posts the selection envelope when one exists. A prop on
 * `action`, so one node type never means two behaviours.
 */
trait InteractsWithSelectedRecords
{
    private bool $accessesSelectedRecords = false;

    /**
     * The action's POST carries `{records, mode, deselected}`, as a bulk action's does, so the
     * handler reads one envelope. Omitted from the wire when false.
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

    /** Guarded here rather than in the setter because url() may be declared after it. */
    private function assertSelectionAccessIsDispatchable(): void
    {
        if ($this->accessesSelectedRecords && ! $this->hasProp('action')) {
            throw new InvalidArgumentException('accessSelectedRecords() needs action(): navigation cannot carry a selection, so a url() action would silently drop it.');
        }
    }
}
