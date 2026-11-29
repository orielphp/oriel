<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Support\PlaceholderScope;

/**
 * Plain Actions (always visible), BulkActions (revealed by a selection) and groups of either. A
 * placeholder in any url or action is refused, through groups: a toolbar action has no single
 * row, and selected keys travel in the body.
 */
trait HasToolbarActions
{
    /** @var list<Action|ActionGroup> */
    private array $toolbarActions = [];

    /**
     * @param  array<Action|ActionGroup>  $actions
     */
    public function toolbarActions(array $actions): static
    {
        foreach ($actions as $action) {
            $this->assertNoPlaceholder($action);
            $action->placeholderScope(PlaceholderScope::Toolbar);
        }

        $this->toolbarActions = array_values($actions);

        return $this;
    }

    /** Makes the table selectable. Detected on the builders, so no modal schema serializes. */
    /**
     * @param  class-string<Model>  $model
     * @param  list<Component>|null  $actions
     */
    private function headDeleteBulkActions(string $model, ?array $actions = null): void
    {
        foreach ($actions ?? $this->toolbarActions as $action) {
            if ($action instanceof DeleteBulkAction) {
                $action->headForModel($model);
            } elseif ($action instanceof ActionGroup) {
                $this->headDeleteBulkActions($model, $action->componentChildren());
            }
        }
    }

    private function hasBulkAction(): bool
    {
        foreach ($this->toolbarActions as $action) {
            if ($action instanceof BulkAction) {
                return true;
            }

            if ($action instanceof ActionGroup && $action->containsBulkAction()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Any `{token}` is a construction error. Read from the builders; a closure is checked on its
     * resolved string at serialization.
     */
    private function assertNoPlaceholder(Action|ActionGroup $action): void
    {
        foreach ($action->placeholderCandidates() as $value) {
            PlaceholderScope::Toolbar->assert($value);
        }
    }
}
