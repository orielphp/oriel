<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;

/**
 * A toolbar action that operates on the set of selected rows (ADR-0019),
 * extending the ADR-0008 Action exactly as Filament v5's BulkAction extends its
 * Action. It carries the same chrome (label, color, an optional confirmation,
 * and the unified ADR-0018 modal chrome) and posts to its action() route, which
 * receives the selected row keys in the request body rather than in the url.
 *
 * Two behaviours an Action allows are meaningless for a selection and fail fast
 * at construction. url() navigation cannot carry a selection (Filament's own
 * url() is inert on a bulk action for the same reason), so it is rejected. A
 * modal form (schema()) is deferred, so a v1 bulk action is an action with an
 * optional confirmation. The {key} placeholder is likewise meaningless, but it
 * is rejected by the toolbar that owns the action (HasToolbarActions), since a
 * plain toolbar action has no single row either.
 */
class BulkAction extends Action
{
    /**
     * A bulk action operates on a selection, so it cannot navigate: it posts the
     * selected keys through action(). Rejected here rather than left to render a
     * link that silently ignores the selection.
     */
    public function url(string|Closure $url): static
    {
        throw new InvalidArgumentException('A bulk action operates on a selection and cannot navigate with url(); post the selected keys through action().');
    }

    /**
     * A bulk action form modal is deferred (ADR-0019): a v1 bulk action is an
     * action with an optional confirmation, not a form.
     *
     * @param  array<Component>  $components
     */
    public function schema(array $components): static
    {
        throw new InvalidArgumentException('A bulk action does not open a form modal in v1; it is an action with an optional confirmation.');
    }

    protected function type(): string
    {
        return 'bulk-action';
    }
}
