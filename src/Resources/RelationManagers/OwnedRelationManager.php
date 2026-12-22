<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\RelationManagers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\ExportAction;
use Oriel\Oriel\Schema\Components\Fields\ModalTableSelect;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\ImportAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\ViewAction;

/**
 * A relation manager bound to one owner and resource, from `RelationManager::for($owner)`. Each
 * method is the manager's static of the same name with the `($resource, $parent)` pair filled in.
 * A separate class because PHP refuses an instance method named like a static on the manager.
 */
final readonly class OwnedRelationManager
{
    /**
     * @param  class-string<RelationManager>  $manager
     * @param  class-string<resource>  $resource
     */
    public function __construct(
        public string $manager,
        public Model $owner,
        public string $resource,
    ) {}

    public function getOwnerRecord(): Model
    {
        return $this->owner;
    }

    public function getTable(bool $readOnly = false): Table
    {
        return $this->manager::getTable($this->owner, $readOnly);
    }

    public function getUrl(string $action, string $exportAction = ExportAction::KEY, string $importAction = ImportAction::KEY): string
    {
        return $this->manager::getUrl($this->resource, $action, $this->owner, $exportAction, $importAction);
    }

    public function getRedirectUrl(): string
    {
        return $this->manager::getRedirectUrl($this->resource, $this->owner);
    }

    public function redirectAfterMutation(): RedirectResponse
    {
        return $this->manager::redirectAfterMutation($this->resource, $this->owner);
    }

    public function recordSelect(bool $multiple = false): Select|ModalTableSelect
    {
        return $this->manager::recordSelect($this->resource, $this->owner, $multiple);
    }

    /**
     * @param  list<Component>  $pivotFields
     */
    public function attachAction(array $pivotFields = [], bool $multiple = false, bool $another = true): Action
    {
        return $this->manager::attachAction($this->resource, $this->owner, $pivotFields, $multiple, $another);
    }

    public function detachAction(): Action
    {
        return $this->manager::detachAction($this->resource, $this->owner);
    }

    public function detachBulkAction(): BulkAction
    {
        return $this->manager::detachBulkAction($this->resource, $this->owner);
    }

    public function associateAction(bool $multiple = false, bool $another = true): Action
    {
        return $this->manager::associateAction($this->resource, $this->owner, $multiple, $another);
    }

    public function dissociateAction(): Action
    {
        return $this->manager::dissociateAction($this->resource, $this->owner);
    }

    public function dissociateBulkAction(): BulkAction
    {
        return $this->manager::dissociateBulkAction($this->resource, $this->owner);
    }

    public function createAction(bool $another = true): Action
    {
        return $this->manager::createAction($this->resource, $this->owner, $another);
    }

    public function editAction(): Action
    {
        return $this->manager::editAction($this->resource, $this->owner);
    }

    public function viewAction(): ViewAction
    {
        return $this->manager::viewAction($this->resource, $this->owner);
    }

    public function deleteBulkAction(): BulkAction
    {
        return $this->manager::deleteBulkAction($this->resource, $this->owner);
    }

    public function deleteAction(): Action
    {
        return $this->manager::deleteAction($this->resource, $this->owner);
    }

    public function restoreAction(): Action
    {
        return $this->manager::restoreAction($this->resource, $this->owner);
    }

    public function forceDeleteAction(): Action
    {
        return $this->manager::forceDeleteAction($this->resource, $this->owner);
    }

    public function restoreBulkAction(): BulkAction
    {
        return $this->manager::restoreBulkAction($this->resource, $this->owner);
    }

    public function forceDeleteBulkAction(): BulkAction
    {
        return $this->manager::forceDeleteBulkAction($this->resource, $this->owner);
    }
}
