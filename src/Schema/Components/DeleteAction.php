<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Schema\Support\SoftDeleteState;

/**
 * Hidden once the record is trashed. A live row offers delete, a trashed one restore and force
 * delete together. Defaults land in instantiate() so configureUsing() still wins; it runs its own
 * work on the page's call route (ADR-0170), and `action()` replaces it.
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
