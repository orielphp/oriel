<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use InvalidArgumentException;

/**
 * Clear the selection once the action has run (ADR-0040 T2), the opt-in inverse
 * of the ADR-0019 D2 persist-after-completion default. Filament v5 spells it
 * the same way and defaults it to false too
 * (`Concerns/CanDeselectRecordsAfterCompletion.php`, verified at v5.6.7).
 *
 * Divergence from v5, recorded: v5 deselects inside `Action::call()`'s
 * `finally`, so it fires on a failed action as well as a successful one. Oriel
 * clears in Inertia's `onSuccess` only. A validation failure or a 500 leaves
 * the selection intact so the reader can retry without re-ticking, which is
 * what "after completion" reads as, and which matters more in a stateless model
 * where a resubmit would otherwise post an empty set.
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
     * Meaningful only for an action that can see a selection: a bulk action, or
     * a plain action that opted in through accessSelectedRecords(). Anywhere
     * else there is nothing to deselect, so it is author misuse rather than a
     * harmless no-op. Checked at serialization so declaration order is free.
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
