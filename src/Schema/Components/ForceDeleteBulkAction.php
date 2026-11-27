<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

/**
 * No per-record visibility: a bulk action is drawn once per table. The endpoint is the author's;
 * BulkProcessingReport turns per-record outcomes into the notification.
 */
class ForceDeleteBulkAction extends BulkAction
{
    /** @see RestoreAction::KEY */
    public const string KEY = 'forceDeleteBulk';

    #[\Override]
    protected static function instantiate(): static
    {
        $action = parent::instantiate();

        return $action
            ->label(self::chrome('actions.force_delete_selected'))
            ->key(self::KEY)
            ->icon('trash-2')
            ->method('delete')
            ->color('danger')
            ->requiresConfirmation()
            ->modalSubmitActionLabel(self::chrome('actions.delete'))
            ->modalIcon('trash-2');
    }
}
