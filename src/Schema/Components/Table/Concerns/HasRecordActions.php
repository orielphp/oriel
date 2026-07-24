<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;

/**
 * The per row actions (ADR-0012 D4), following Filament's v5 recordActions
 * name, and the construction-time guard that a row action's url or action
 * carries only the {key} placeholder, recursing through a group's children.
 */
trait HasRecordActions
{
    /** @var list<Action|ActionGroup> */
    private array $recordActions = [];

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
        foreach ($actions as $action) {
            $this->assertOnlyKeyPlaceholder($action);
        }

        $this->recordActions = array_values($actions);

        return $this;
    }

    /**
     * Rejects a row action whose url, action, or string prefill carries any
     * placeholder other than {key} (ADR-0012 D4), recursing through a group's
     * actions (ADR-0015 D5). The candidates are read from the builders rather
     * than a serialized node, so registering an action never forces its modal
     * schema to serialize (ADR-0031 D6: a relationship select has no model
     * context at registration).
     */
    private function assertOnlyKeyPlaceholder(Action|ActionGroup $action): void
    {
        foreach ($action->placeholderCandidates() as $value) {
            preg_match_all('/\{(\w+)\}/', $value, $matches);

            foreach ($matches[1] as $token) {
                if ($token !== 'key') {
                    throw new InvalidArgumentException(sprintf(
                        'A row action may only use the {key} placeholder, but "%s" uses {%s}.',
                        $value,
                        $token,
                    ));
                }
            }
        }
    }
}
