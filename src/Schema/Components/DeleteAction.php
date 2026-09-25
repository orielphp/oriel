<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Oriel\Oriel\Schema\Support\SoftDeleteState;

/**
 * v5's DeleteAction: hidden once the record is trashed, so exactly one of delete, restore and
 * force delete is offered per row. Defaults land in instantiate() so configureUsing() still wins;
 * the endpoint is the author's.
 */
class DeleteAction extends Action
{
    /** @see RestoreAction::KEY */
    public const string KEY = 'delete';

    protected static function instantiate(): static
    {
        $action = parent::instantiate();

        return $action
            ->label(self::chrome('actions.delete'))
            ->key(self::KEY)
            ->method('delete')
            ->color('danger')
            ->requiresConfirmation()
            ->hiddenForRecord(static fn (mixed $record): bool => SoftDeleteState::isTrashed($record));
    }
}
