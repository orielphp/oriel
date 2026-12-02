<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Oriel\Oriel\Resources\Resource;

/**
 * No per-record visibility: a bulk action is drawn once per table. It runs its own work on the
 * page's call route (ADR-0170), and `BulkProcessingReport` turns per-record outcomes into the
 * notification.
 */
class DeleteBulkAction extends BulkAction
{
    private bool $headingDeclared = false;

    /** @see RestoreAction::KEY */
    public const string KEY = 'deleteBulk';

    #[\Override]
    protected static function instantiate(): static
    {
        $action = parent::instantiate();

        return $action
            ->label(self::chrome('actions.delete_selected'))
            ->key(self::KEY)
            ->icon('trash-2')
            ->method('delete')
            ->color('danger')
            ->requiresConfirmation()
            ->deselectRecordsAfterCompletion()
            ->modalSubmitActionLabel(self::chrome('actions.delete'))
            ->eachSelectedRecord(static fn (Model $record): ?bool => $record->delete(), 'actions.deleted', 'actions.deleted_partial', 'actions.deleted_none', 'actions.delete_missing_authorization', 'actions.delete_missing_processing')
            ->modalIcon('trash-2');
    }

    #[\Override]
    public function modalHeading(string|Closure $heading): static
    {
        $this->headingDeclared = true;

        return parent::modalHeading($heading);
    }

    /**
     * v5 heads it "Delete selected :label" with `getTitleCasePluralModelLabel()`, the table's model
     * label pluralized; the table that draws it names that label, unless the author headed it.
     *
     * @internal
     */
    public function headForModelLabel(string $label): void
    {
        if (! $this->headingDeclared) {
            parent::modalHeading(self::chrome('resources.delete_selected_title', ['label' => Resource::titleCase(Str::plural($label))]));
        }
    }
}
