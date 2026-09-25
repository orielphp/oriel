<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

/**
 * v5's ReplicateAction, minus the write: v5 copies inside its Livewire component, here the
 * application's route does. The preset carries the label, key and verb. `mutateRecordDataUsing()`,
 * `beforeReplicaSaved()` and `excludeAttributes()` belong in the copying handler and are refused.
 */
class ReplicateAction extends Action
{
    /** @see RestoreAction::KEY */
    public const string KEY = 'replicate';

    protected static function instantiate(): static
    {
        $action = parent::instantiate();

        // A copy is a POST, the default.
        return $action
            ->label(self::chrome('actions.replicate'))
            ->key(self::KEY);
    }
}
