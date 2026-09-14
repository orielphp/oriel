<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Enums\Alignment;
use Oriel\Oriel\Schema\Enums\RecordActionsPosition;
use Oriel\Oriel\Schema\Support\PlaceholderScope;

/**
 * The per row actions (ADR-0012 D4), following Filament's v5 recordActions
 * name, and the construction-time guard that a row action's url or action
 * carries only the {key} placeholder, recursing through a group's children.
 */
trait HasRecordActions
{
    /** @var list<Action|ActionGroup> */
    private array $recordActions = [];

    /** @var (Closure(Action): mixed)|null */
    private ?Closure $modifyUngroupedRecordActionsUsing = null;

    private RecordActionsPosition|Closure|null $recordActionsPosition = null;

    private Alignment|Closure|null $recordActionsAlignment = null;

    /**
     * Where the row's actions sit (v5's `recordActionsPosition()`, ADR-0071's
     * elected four cases built by that record's amendment). A string is accepted
     * because v5's own `recordActions(..., $position)` accepts one, so ported
     * code keeps working.
     *
     * `after-cells` is REFUSED BY NAME rather than left out of the enum, because
     * an author who wrote it asked for something specific and "unrecognised
     * value" would not tell them why they cannot have it. The enum's docblock
     * carries the measurement: it is byte-identical to `after-columns` unless the
     * unelected `RecordCheckboxPosition` moves the checkbox, and Oriel's
     * selection cell is always leading.
     */
    public function recordActionsPosition(RecordActionsPosition|string|Closure|null $position): static
    {
        if (is_string($position)) {
            if ($position === RecordActionsPosition::REFUSED_AFTER_CELLS) {
                throw new InvalidArgumentException(sprintf(
                    'The record actions position "%s" is not offered: it differs from "%s" only when the checkbox moves to the trailing edge, which needs Filament\'s separate RecordCheckboxPosition, and Oriel\'s selection cell is always leading. Setting it would select a case that silently equals another one.',
                    RecordActionsPosition::REFUSED_AFTER_CELLS,
                    RecordActionsPosition::AfterColumns->value,
                ));
            }

            $resolved = RecordActionsPosition::tryFrom($position);

            if ($resolved === null) {
                throw new InvalidArgumentException(sprintf(
                    'The record actions position "%s" is not one of %s.',
                    $position,
                    implode(', ', array_map(static fn (RecordActionsPosition $case): string => $case->value, RecordActionsPosition::cases())),
                ));
            }

            $position = $resolved;
        }

        $this->recordActionsPosition = $position;

        return $this;
    }

    /**
     * The resolved position, defaulting the way v5's getter does: by RENDER MODE
     * rather than to a constant (`Table/Concerns/HasRecordActions.php:112-125`,
     * v5.7.6). A classic table trails its actions; a columns-layout row puts them
     * after the content, which is what Oriel's layout row already did before this
     * setter existed.
     */
    public function getRecordActionsPosition(): RecordActionsPosition
    {
        $position = $this->evaluate($this->recordActionsPosition);

        if ($position instanceof RecordActionsPosition) {
            return $position;
        }

        return $this->defaultRecordActionsPosition();
    }

    /** The position this table would resolve to with nothing declared. */
    private function defaultRecordActionsPosition(): RecordActionsPosition
    {
        return $this->hasColumnsLayout()
            ? RecordActionsPosition::AfterContent
            : RecordActionsPosition::AfterColumns;
    }

    /**
     * How the row's actions are justified WITHIN their cell (v5's
     * `recordActionsAlignment()`, `Table/Concerns/HasRecordActions.php:83` at
     * v5.8.0). It is a separate setter from the position, and that separation
     * is v5's own: v5 does not derive one from the other, it exposes both, so
     * an author who wants a leading cell aligned some other way has a control.
     *
     * It takes the same `Alignment` vocabulary a column's `alignment()` takes,
     * rather than a second one, and inherits that enum's recorded contract: the
     * reference renderer maps `start`, `center` and `end`, and the remaining
     * members ride the wire and degrade under the ADR-0002 tolerant runtime
     * until a renderer maps them. v5's own blade collapses `left` into `start`
     * and `right` into `end` in exactly the same way.
     *
     * WHY THIS SHIPS BEFORE THE TRAILING-CELL SHRINK it is paired with. The
     * shrink would repaint every consumer's table that has row actions, and
     * ADR-0071 declined to take that decision on their behalf. Electing the
     * setter first is what makes the shrink safe to generalise later, because a
     * consumer the change repaints then has a named way to say otherwise.
     */
    public function recordActionsAlignment(Alignment|string|Closure|null $alignment): static
    {
        if (is_string($alignment)) {
            $alignment = Alignment::tryFrom($alignment) ?? throw new InvalidArgumentException(sprintf(
                'The record actions alignment must be one of %s, got "%s".',
                implode(', ', array_map(static fn (Alignment $case): string => $case->value, Alignment::cases())),
                $alignment,
            ));
        }

        $this->recordActionsAlignment = $alignment;

        return $this;
    }

    /**
     * The resolved alignment, defaulting BY POSITION the way the rendered table
     * already behaved before this setter existed.
     *
     * This is the one place Oriel and v5 differ here, and the divergence is
     * ADR-0071's rather than new: v5 right-aligns every position by default and
     * leaves a leading cell to take its share of the leftover track, which
     * measured as a 355px cell with a 220px hole in it. Oriel hugs a leading
     * cell to the start edge. So the DEFAULT is derived and the SETTER is
     * absolute, which is exactly the shape `recordActionsPosition()` already
     * has.
     */
    public function getRecordActionsAlignment(): Alignment
    {
        $alignment = $this->evaluate($this->recordActionsAlignment);

        return $alignment instanceof Alignment ? $alignment : $this->defaultRecordActionsAlignment();
    }

    /** The alignment this table would resolve to with nothing declared. */
    private function defaultRecordActionsAlignment(): Alignment
    {
        return in_array($this->getRecordActionsPosition(), [
            RecordActionsPosition::BeforeCells,
            RecordActionsPosition::BeforeColumns,
        ], true) ? Alignment::Start : Alignment::End;
    }

    /**
     * Refused rather than silently coerced, which is the treatment this mode
     * already gives `striped()`, `toggleable()` and `fixed()`. v5 accepts any
     * case in any mode and renders the nearest thing, so a call that cannot be
     * honoured there says nothing at all.
     *
     * Run at serialization as well as being reachable from the setter, because
     * `columns()` may be called after `recordActionsPosition()` and the mode is
     * not known until both have been.
     */
    private function guardRecordActionsPosition(): void
    {
        $declared = $this->evaluate($this->recordActionsPosition);

        if (! $declared instanceof RecordActionsPosition) {
            return;
        }

        if ($this->hasColumnsLayout() && $declared->needsTableCells()) {
            throw new InvalidArgumentException(sprintf(
                'This table declares layout columns and asks for record actions at "%s": columns-layout mode renders no table cells, so there is no cell edge to put them on. Use "%s" or "%s", which both mean something in this mode.',
                $declared->value,
                RecordActionsPosition::BeforeColumns->value,
                RecordActionsPosition::AfterContent->value,
            ));
        }

        if (! $this->hasColumnsLayout() && $declared === RecordActionsPosition::AfterContent) {
            throw new InvalidArgumentException(sprintf(
                'This table asks for record actions at "%s", which is the columns-layout position: a classic table row has cells rather than a content flow to sit after. Use "%s" for the trailing cell.',
                RecordActionsPosition::AfterContent->value,
                RecordActionsPosition::AfterColumns->value,
            ));
        }
    }

    /**
     * The per row actions (ADR-0012 D4), following Filament's v5 recordActions
     * name. Each entry is an ordinary ADR-0008 Action or an ADR-0015 ActionGroup
     * defined once for the table; a url() or action() may carry the {key}
     * placeholder, which the renderer substitutes for each row's key. Only {key}
     * is allowed, so any other placeholder is rejected here at construction
     * rather than left to produce a broken link at render, and the check recurses
     * through a group's children so a grouped action is validated identically.
     *
     * @param  array<Action|ActionGroup>  $actions
     */
    public function recordActions(array $actions): static
    {
        $this->recordActions = [];

        return $this->pushRecordActions($actions);
    }

    /**
     * Append to the declared row actions rather than replacing them (v5's
     * `pushRecordActions()`, ADR-0071).
     *
     * The decomposition is v5's own: there, `recordActions()` resets and
     * delegates, so the append path is the only insertion path and the
     * modifier below has exactly one place to run.
     *
     * @param  array<Action|ActionGroup>  $actions
     */
    public function pushRecordActions(array $actions): static
    {
        foreach (array_values($actions) as $action) {
            $this->assertOnlyKeyPlaceholder($action);
            $this->assertRecordVisibilityIsAddressable($action);
            $action->placeholderScope(PlaceholderScope::Row);

            if ($this->modifyUngroupedRecordActionsUsing !== null && ! $action instanceof ActionGroup) {
                ($this->modifyUngroupedRecordActionsUsing)($action);

                // The modifier may have set a url, an action, or a prefill, and
                // a row action's placeholders are checked at construction
                // rather than at render (ADR-0012 D4). Re-checking here is what
                // keeps that guarantee true for a value this seam introduced.
                $this->assertOnlyKeyPlaceholder($action);
            }

            $this->recordActions[] = $action;
        }

        return $this;
    }

    /**
     * A row action that varies BY RECORD has to be nameable, because the way it
     * varies is a key on the row rather than a change to the node (ADR-0080
     * D1/D1a). An unkeyed one would be unaddressable, so this refuses at
     * declaration rather than emitting a hidden list nothing can match.
     *
     * The uniqueness half is the same guarantee from the other side: two row
     * actions sharing a key would make the list ambiguous, and the renderer
     * would hide both when the author meant one. Checked against the actions
     * already pushed, so it holds across recordActions() and every later
     * pushRecordActions() alike.
     *
     * Only actions that ask a per-record question are constrained. A key stays
     * optional everywhere else, exactly as it was.
     */
    private function assertRecordVisibilityIsAddressable(Action|ActionGroup $action): void
    {
        if (! $action->hasRecordVisibility()) {
            return;
        }

        $key = $action->keyValue();

        if ($key === null) {
            throw new InvalidArgumentException(sprintf(
                'A row action that varies by record must carry key(), because a row names the actions it hides rather than changing the action itself. Give the %s a key().',
                $action instanceof ActionGroup ? 'group' : 'action',
            ));
        }

        foreach ($this->recordActions as $existing) {
            if ($existing->keyValue() === $key) {
                throw new InvalidArgumentException(sprintf(
                    'Two row actions share the key "%s", so a row could not say which of them it hides. Row action keys must be unique within a table.',
                    $key,
                ));
            }
        }
    }

    /**
     * Run a closure over every UNGROUPED row action as it is declared (v5's
     * `modifyUngroupedRecordActionsUsing()`, ADR-0071).
     *
     * Rule 10 says to ask where v5 does the work and whether Oriel owns that
     * seam. v5 does it at BUILD time on a live `Action` object it holds
     * (`Table/Concerns/HasRecordActions.php:61-63`: it evaluates the closure
     * with the action injected, discards the return value, and relies on the
     * closure having mutated the object in place). Oriel holds live `Action`
     * builders at exactly the same moment, so the seam is one Oriel owns; the
     * closure receives the action and mutates it through the same fluent
     * setters an author would have called by hand.
     *
     * v5 skips `ActionGroup`s, which is what "ungrouped" names, and so does
     * this. It also does NOT recurse into a group's children, and neither does
     * this: a grouped action is configured where it is declared.
     *
     * The value is what makes this more than sugar: `Table::configureUsing()`
     * (ADR-0013) runs before any per-instance setter, so an application can
     * give every table's row actions a house style in one place and still have
     * a single table override it.
     *
     * The return value is DISCARDED, which is v5's own contract and is why the
     * type is `mixed` rather than `void`: every fluent setter returns `static`,
     * so the natural one-line arrow function returns the action it configured.
     *
     * @param  (Closure(Action): mixed)|null  $callback
     */
    public function modifyUngroupedRecordActionsUsing(?Closure $callback): static
    {
        $this->modifyUngroupedRecordActionsUsing = $callback;

        return $this;
    }

    /**
     * Rejects a row action whose url, action, or string prefill carries any
     * placeholder other than {key} (ADR-0012 D4), recursing through a group's
     * actions (ADR-0015 D5). The candidates are read from the builders rather
     * than a serialized node, so registering an action never forces its modal
     * schema to serialize (ADR-0031 D6: a relationship select has no model
     * context at registration). A Closure valued url, action, or prefill has no
     * candidate to read here; the same rules re-run on its resolved string at
     * serialization, under the scope stamped alongside this call.
     */
    private function assertOnlyKeyPlaceholder(Action|ActionGroup $action): void
    {
        foreach ($action->placeholderCandidates() as $value) {
            PlaceholderScope::Row->assert($value);
        }
    }
}
