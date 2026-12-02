<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Illuminate\Database\Eloquent\Model;

/**
 * No per-record visibility: a bulk action is drawn once per table. It runs its own work on the
 * page's call route (ADR-0170), and `BulkProcessingReport` turns per-record outcomes into the
 * notification.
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
            ->deselectRecordsAfterCompletion()
            ->modalSubmitActionLabel(self::chrome('actions.delete'))
            ->eachSelectedRecord(static fn (Model $record): ?bool => $record->forceDelete(), 'actions.deleted', 'actions.deleted_partial', 'actions.deleted_none', 'actions.delete_missing_authorization', 'actions.delete_missing_processing')
            ->modalIcon('trash-2');
    }
}
