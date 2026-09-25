<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

/**
 * v5's DeleteBulkAction. No per-record visibility: a bulk action is drawn once per table. The
 * endpoint is the author's; `BulkProcessingReport` turns per-record outcomes into the
 * notification.
 */
class DeleteBulkAction extends BulkAction
{
    /** @see RestoreAction::KEY */
    public const string KEY = 'deleteBulk';

    protected static function instantiate(): static
    {
        $action = parent::instantiate();

        return $action
            ->label(self::chrome('actions.delete_selected'))
            ->key(self::KEY)
            ->method('delete')
            ->color('danger')
            ->requiresConfirmation();
    }
}
