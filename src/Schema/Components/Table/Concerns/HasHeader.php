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
 * The table header region (ADR-0044 H1): a heading, a description, and a row of
 * actions, drawn above the toolbar and outside the row model entirely.
 *
 * This is the gap the ADR-0040 audit found UNDER the `headerActions()` parity
 * row rather than beside it. That row had been annotated as "just a second
 * named slot"; v5 renders header actions inside `.fi-ta-header`, in the same
 * box as the table's heading and description, and Oriel's Table owned no header
 * chrome at all. `emptyStateHeading()` and `emptyStateDescription()` are the
 * only strings it had, and those draw INSIDE the empty state, which is a
 * different region with a different lifetime. The slot was the easy half.
 *
 * TABLE PROPS, NOT A REGION (H1a, maintainer's verdict). The alternative was an
 * ADR-0039 named region, which would make the heading independently reloadable
 * at the price of a second name to keep in sync per R1b and a page-level
 * concept imposed on table-level state. Props win on both counts: v5 keeps the
 * same three in a table concern (`Tables\Table\Concerns\HasHeader`), and a
 * region reload already carries them for free, because they are inside the
 * table's own node.
 *
 * THE TWO ACTION SLOTS ARE NOT INTERCHANGEABLE, and an author has to know
 * which. Header actions are page-level: they act on the table as a whole, they
 * are always visible, and they read as the heading's own controls (v5's
 * canonical example is Create). Toolbar actions sit with the search field, the
 * filter trigger and the column manager, and that row is where a bulk action
 * belongs, because a bulk action is REVEALED by a selection (ADR-0019 D2) and
 * the header region is chrome that never appears or disappears.
 *
 * Which is why a BulkAction is REFUSED here. v5 permits one, and this is a
 * recorded divergence rather than an omission: v5's own blade puts its
 * `BulkActionGroup` detection in the toolbar, so the placement it allows is not
 * the placement it uses, and honouring it would mean duplicating the
 * reveal-on-selection machinery into a region that has no reveal. A header
 * action that needs the selection is spelled the way ADR-0040 S1 already spells
 * it: a plain Action carrying `accessSelectedRecords()`, which stays mounted at
 * all times and is merely disabled while the selection is empty. That is v5's
 * own split, since `accessSelectedRecords()` is declared on the base Action.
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
     * The actions drawn beside the heading. A plain Action or an ActionGroup,
     * including a plain Action carrying accessSelectedRecords() (ADR-0040 S1).
     * A BulkAction is refused for the reason in this trait's docblock.
     *
     * @param  array<Action|ActionGroup>  $actions
     */
    public function headerActions(array $actions, HeaderActionsPosition|Closure|null $position = null): static
    {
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

    /**
     * A bulk action in the header region, refused with the alternative named.
     * Recursing through a group matters as much as the top level: a group is
     * the one place a bulk action can hide, and ActionGroup already answers
     * this question for the toolbar's own selection inference.
     */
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
     * The header region props, each omitted when it carries nothing, so a table
     * that declares no header stays byte identical to the one it shipped as.
     *
     * The heading and description resolve their closures here (ADR-0017 D2)
     * with an empty named bag: the header names the table, not a record. The
     * position rides the wire only when it is Bottom, since Adaptive is both
     * v5's default and the behaviour every existing table already has.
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
