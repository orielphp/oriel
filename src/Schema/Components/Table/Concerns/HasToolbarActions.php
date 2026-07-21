<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;

/**
 * The toolbar actions (ADR-0019 D1), following Filament v5's toolbarActions
 * name. The array accepts a plain ADR-0008 Action (always visible in the
 * ADR-0012 A1 right slot), a BulkAction (revealed once a row is selected), and
 * an ActionGroup collecting either. A construction guard rejects a placeholder
 * in any toolbar action's url or action, recursing through a group: a toolbar
 * action acts on the whole table or a selection, never a single row, so the
 * {key} placeholder a row action carries is meaningless here (the selected keys
 * travel in the request body, ADR-0019 D3 and D7).
 */
trait HasToolbarActions
{
    /** @var list<Action|ActionGroup> */
    private array $toolbarActions = [];

    private bool $toolbarActionsWereSet = false;

    /**
     * @param  array<Action|ActionGroup>  $actions
     */
    public function toolbarActions(array $actions): static
    {
        foreach ($actions as $action) {
            $this->assertNoPlaceholder($action->toNode());
        }

        $this->toolbarActions = array_values($actions);
        $this->toolbarActionsWereSet = true;

        return $this;
    }

    /**
     * Applies only when toolbarActions() was never called (ADR-0029 R5): the
     * resource List page appends its Create action through this, and an
     * author suppresses that default by declaring any toolbar actions,
     * including an explicit empty array.
     *
     * @param  array<Action|ActionGroup>  $actions
     */
    public function defaultToolbarActions(array $actions): static
    {
        return $this->toolbarActionsWereSet ? $this : $this->toolbarActions($actions);
    }

    /**
     * Whether the toolbar carries at least one bulk action, at the top level or
     * inside a group. This is what makes the table selectable and pulls the
     * selection chrome onto the wire (ADR-0019 D2), so it is detected on the
     * serialized node, where a grouped bulk action reads identically to a flat
     * one.
     */
    private function hasBulkAction(): bool
    {
        foreach ($this->toolbarActions as $action) {
            if ($this->nodeHasBulkAction($action->toNode())) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function nodeHasBulkAction(array $node): bool
    {
        if (($node['type'] ?? null) === 'bulk-action') {
            return true;
        }

        /** @var list<array<string, mixed>> $children */
        $children = $node['children'] ?? [];

        foreach ($children as $child) {
            if ($this->nodeHasBulkAction($child)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Rejects a placeholder in a toolbar action's url, action, or modal prefill
     * (ADR-0019 D1), recursing through a group's children (ADR-0015 D5). A
     * toolbar action has no single row, so any {token} is a construction time
     * error rather than a broken link at render.
     *
     * @param  array<string, mixed>  $node
     */
    private function assertNoPlaceholder(array $node): void
    {
        /** @var array<string, mixed> $props */
        $props = $node['props'] ?? [];

        $candidates = [];

        foreach (['url', 'action'] as $key) {
            if (is_string($props[$key] ?? null)) {
                $candidates[] = $props[$key];
            }
        }

        $modal = $props['modal'] ?? null;

        if (is_object($modal)) {
            $prefill = ((array) $modal)['prefill'] ?? null;

            if (is_string($prefill)) {
                $candidates[] = $prefill;
            }
        }

        foreach ($candidates as $value) {
            if (preg_match('/\{(\w+)\}/', $value, $matches) === 1) {
                throw new InvalidArgumentException(sprintf(
                    'A toolbar action acts on the whole table or a selection, not a single row, so it cannot use the {%s} placeholder in "%s".',
                    $matches[1],
                    $value,
                ));
            }
        }

        /** @var list<array<string, mixed>> $children */
        $children = $node['children'] ?? [];

        foreach ($children as $child) {
            $this->assertNoPlaceholder($child);
        }
    }
}
