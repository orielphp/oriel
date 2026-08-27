<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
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
