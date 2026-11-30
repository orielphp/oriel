<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Schema\Support\SoftDeleteState;

/**
 * Hidden once the record is trashed, so exactly one of delete, restore and force delete is
 * offered per row. Defaults land in instantiate() so configureUsing() still wins; the endpoint is
 * the author's.
 */
class DeleteAction extends Action
{
    /** @see RestoreAction::KEY */
    public const string KEY = 'delete';

    #[\Override]
    protected static function instantiate(): static
    {
        $action = parent::instantiate();

        return $action
            ->label(self::chrome('actions.delete'))
            ->key(self::KEY)
            ->tableIcon('trash-2')
            ->groupedIcon('trash-2')
            ->method('delete')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(self::recordConfirmationHeading('actions.delete_title', 'actions.delete'))
            ->modalSubmitActionLabel(self::chrome('actions.delete'))
            ->recordWrite(static fn (Model $record): ?bool => $record->delete(), 'actions.deleted')
            ->modalIcon('trash-2')
            ->hidden(SoftDeleteState::isTrashed(...));
    }
}
