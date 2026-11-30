<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Schema\Support\SoftDeleteState;

/**
 * Offered on exactly the records RestoreAction is. See RestoreAction for the shape.
 */
class ForceDeleteAction extends Action
{
    /** @see RestoreAction::KEY */
    public const string KEY = 'forceDelete';

    #[\Override]
    protected static function instantiate(): static
    {
        $action = parent::instantiate();

        return $action
            ->label(self::chrome('actions.force_delete'))
            ->key(self::KEY)
            ->tableIcon('trash-2')
            ->groupedIcon('trash-2')
            ->method('delete')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(self::recordConfirmationHeading('actions.force_delete_title', 'actions.force_delete'))
            ->modalSubmitActionLabel(self::chrome('actions.delete'))
            ->recordWrite(static fn (Model $record): ?bool => $record->forceDelete(), 'actions.deleted')
            ->modalIcon('trash-2')
            ->visible(SoftDeleteState::isTrashed(...));
    }
}
