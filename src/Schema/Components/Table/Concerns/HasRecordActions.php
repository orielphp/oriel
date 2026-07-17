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
     * Rejects a row action whose url or action carries any placeholder other
     * than {key} (ADR-0012 D4). The placeholder vocabulary is fixed to the
     * reserved row key, so an unknown placeholder is a construction time error.
     */
    private function assertOnlyKeyPlaceholder(Action|ActionGroup $action): void
    {
        $this->assertNodeUsesOnlyKeyPlaceholder($action->toNode());
    }

    /**
     * Walks a serialized action or group node, rejecting any placeholder other
     * than {key} in a url, action, or modal prefill. A group carries its actions
     * in children, so the walk descends into children to reach a grouped or
     * sectioned action, validating it identically to a flat one (ADR-0015 D5).
     *
     * @param  array<string, mixed>  $node
     */
    private function assertNodeUsesOnlyKeyPlaceholder(array $node): void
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

        /** @var list<array<string, mixed>> $children */
        $children = $node['children'] ?? [];

        foreach ($children as $child) {
            $this->assertNodeUsesOnlyKeyPlaceholder($child);
        }
    }
}
