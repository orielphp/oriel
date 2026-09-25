<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use InvalidArgumentException;

/**
 * Clears the selection once the action has run, the opt-in inverse of persisting it. v5 spells it
 * the same way and defaults it to false too.
 *
 * A divergence: v5 deselects in `Action::call()`'s `finally`, so a failed action deselects too.
 * Oriel clears in Inertia's `onSuccess` only, so a validation failure or a 500 leaves the
 * selection for a retry, which matters more in a stateless model where a resubmit would otherwise
 * post an empty set.
 */
trait CanDeselectRecordsAfterCompletion
{
    private bool $deselectRecordsAfterCompletion = false;

    public function deselectRecordsAfterCompletion(bool $condition = true): static
    {
        $this->deselectRecordsAfterCompletion = $condition;

        return $this;
    }

    /**
     * Meaningful only for an action that can see a selection (a bulk action, or one that opted in
     * through accessSelectedRecords()); elsewhere it is author misuse. Checked at serialization so
     * declaration order is free.
     */
    private function assertDeselectionHasASelection(): void
    {
        if (! $this->deselectRecordsAfterCompletion) {
            return;
        }

        if ($this->type() === 'bulk-action' || $this->accessesSelectedRecords()) {
            return;
        }

        throw new InvalidArgumentException('deselectRecordsAfterCompletion() applies to an action that carries a selection: declare it on a BulkAction, or add accessSelectedRecords() to a plain action.');
    }
}
