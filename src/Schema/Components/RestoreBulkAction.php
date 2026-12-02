<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Illuminate\Database\Eloquent\Model;

/**
 * No per-record visibility: a bulk action is drawn once per table. It runs its own work on the
 * page's call route (ADR-0170), and `BulkProcessingReport` turns per-record outcomes into the
 * notification.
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
            ->deselectRecordsAfterCompletion()
            ->modalSubmitActionLabel(self::chrome('actions.restore'))
            ->eachSelectedRecord(static fn (Model $record): bool => method_exists($record, 'restore') && (bool) $record->restore(), 'actions.restored', 'actions.restored_partial', 'actions.restored_none', 'actions.restore_missing_authorization', 'actions.restore_missing_processing')
            ->modalIcon('undo-2');
    }
}
