<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * No per-record visibility: a bulk action is drawn once per table. The endpoint is the author's;
 * `BulkProcessingReport` turns per-record outcomes into the notification.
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
            ->modalSubmitActionLabel(self::chrome('actions.delete'))
            ->eachSelectedRecord(static fn (Model $record): ?bool => $record->delete(), 'actions.deleted', 'actions.deleted_partial', 'actions.deleted_none')
            ->modalIcon('trash-2');
    }

    #[\Override]
    public function modalHeading(string|Closure $heading): static
    {
        $this->headingDeclared = true;

        return parent::modalHeading($heading);
    }

    /**
     * v5 heads it "Delete selected :label" with `getTitleCasePluralModelLabel()`; the table that
     * draws it names its model, unless the author headed it.
     *
     * @internal
     *
     * @param  class-string<Model>  $model
     */
    public function headForModel(string $model): void
    {
        if (! $this->headingDeclared) {
            parent::modalHeading(self::chrome('resources.delete_selected_title', ['label' => Str::of(class_basename($model))->headline()->plural()->toString()]));
        }
    }
}
