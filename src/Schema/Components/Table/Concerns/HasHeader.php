<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Enums\HeaderActionsPosition;
use Oriel\Oriel\Schema\Support\PlaceholderScope;

/**
 * The table header: a heading, a description and a row of actions above the toolbar, as v5 draws
 * them in `.fi-ta-header`. Table props rather than a named region: v5 keeps them in a table
 * concern, and a region reload carries them anyway. Header actions act on the whole table and are
 * always visible (Create); toolbar actions sit with search and filters, where bulk actions belong
 * because a selection reveals them. A BulkAction is refused here (v5 permits it but never places
 * one there); use a plain Action with accessSelectedRecords(), mounted always and disabled while
 * nothing is selected.
 */
trait HasHeader
{
    private string|Closure|null $heading = null;

    private string|Closure|null $description = null;

    /** @var list<Action|ActionGroup> */
    private array $headerActions = [];

    private HeaderActionsPosition|Closure|null $headerActionsPosition = null;

    public function heading(string|Closure|null $heading): static
    {
        $this->heading = $heading;

        return $this;
    }

    public function description(string|Closure|null $description): static
    {
        $this->description = $description;

        return $this;
    }

    /**
     * A BulkAction is refused (see the trait).
     *
     * @param  array<Action|ActionGroup>  $actions
     */
    public function headerActions(array $actions, HeaderActionsPosition|Closure|null $position = null): static
    {
        Action::refuseRecordConditionsAt($actions, 'in the table header');

        foreach ($actions as $action) {
            $this->assertNotBulk($action);
            $this->assertNoPlaceholder($action);
            $action->placeholderScope(PlaceholderScope::Toolbar);
        }

        $this->headerActions = array_values($actions);

        return $position === null ? $this : $this->headerActionsPosition($position);
    }

    public function headerActionsPosition(HeaderActionsPosition|Closure|null $position): static
    {
        $this->headerActionsPosition = $position;

        return $this;
    }

    /** Recurses through groups, where a bulk action can hide. */
    private function assertNotBulk(Action|ActionGroup $action): void
    {
        $isBulk = $action instanceof BulkAction
            || ($action instanceof ActionGroup && $action->containsBulkAction());

        if (! $isBulk) {
            return;
        }

        throw new InvalidArgumentException('A bulk action cannot go in the header region: it is REVEALED by a selection, and the header region is chrome that is always visible. Put it in toolbarActions(), or, if the header is where it has to read, use a plain Action with accessSelectedRecords().');
    }

    /**
     * Each omitted when empty. Closures resolve with an empty bag: the header names the table, not
     * a record. The position travels only as Bottom.
     *
     * @return array<string, mixed>
     */
    private function headerProps(): array
    {
        $props = [];

        $heading = $this->evaluate($this->heading);

        if ($heading !== null) {
            $props['heading'] = $heading;
        }

        $description = $this->evaluate($this->description);

        if ($description !== null) {
            $props['description'] = $description;
        }

        if ($this->headerActions !== []) {
            $visible = array_values(array_filter(
                $this->headerActions,
                static fn (Action|ActionGroup $action): bool => $action->isVisible(),
            ));

            if ($visible !== []) {
                $props['headerActions'] = array_map(
                    static fn (Action|ActionGroup $action): array => $action->toNode(),
                    $visible,
                );
            }
        }

        $position = $this->evaluate($this->headerActionsPosition);

        if ($position === HeaderActionsPosition::Bottom) {
            $props['headerActionsPosition'] = $position->value;
        }

        return $props;
    }
}
