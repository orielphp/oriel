<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

/**
 * The preset carries the label, key and verb; the write is the application's route, not this
 * action. `mutateRecordDataUsing()`, `beforeReplicaSaved()` and `excludeAttributes()` belong in
 * the copying handler and are refused.
 */
class ReplicateAction extends Action
{
    /** @see RestoreAction::KEY */
    public const string KEY = 'replicate';

    #[\Override]
    protected static function instantiate(): static
    {
        $action = parent::instantiate();

        // A copy is a POST, the default.
        return $action
            ->label(self::chrome('actions.replicate'))
            ->key(self::KEY)
            ->tableIcon('copy')
            ->groupedIcon('copy');
    }
}
