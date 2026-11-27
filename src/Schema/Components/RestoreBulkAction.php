<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

/**
 * No per-record visibility: a bulk action is drawn once per table. The endpoint is the author's;
 * BulkProcessingReport turns per-record outcomes into the notification.
 */
class RestoreBulkAction extends BulkAction
{
    /** @see RestoreAction::KEY */
    public const string KEY = 'restoreBulk';

    #[\Override]
    protected static function instantiate(): static
    {
        $action = parent::instantiate();

        return $action
            ->label(self::chrome('actions.restore_selected'))
            ->key(self::KEY)
            ->icon('undo-2')
            ->method('put')
            ->color('gray')
            ->requiresConfirmation()
            ->modalSubmitActionLabel(self::chrome('actions.restore'))
            ->modalIcon('undo-2');
    }
}
