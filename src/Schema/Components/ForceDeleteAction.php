<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Oriel\Oriel\Schema\Support\SoftDeleteState;

/**
 * v5's ForceDeleteAction: offered on exactly the records RestoreAction is. See RestoreAction for
 * the shape.
 */
class ForceDeleteAction extends Action
{
    /** @see RestoreAction::KEY */
    public const string KEY = 'forceDelete';

    protected static function instantiate(): static
    {
        $action = parent::instantiate();

        return $action
            ->label(self::chrome('actions.force_delete'))
            ->key(self::KEY)
            ->method('delete')
            ->color('danger')
            ->requiresConfirmation()
            ->visibleForRecord(static fn (mixed $record): bool => SoftDeleteState::isTrashed($record));
    }
}
