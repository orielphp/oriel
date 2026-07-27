<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use InvalidArgumentException;

/**
 * Closing the modals an action was opened from (ADR-0040 M1), v5's
 * `HasParentActions` concern.
 *
 * In v5 this pops the Livewire component's mounted-action stack inside
 * `unmountAction()`. Oriel's equivalent stack is the client-side modal stack
 * ADR-0018 D4 introduced, and the close is already client driven on success
 * (ADR-0018 amendment A1), so this is a wire flag rather than a server effect:
 * the modal that submitted closes the whole stack instead of only itself. That
 * makes it sugar over `Effect::closeAllModals()`, which stays the tool for
 * closing a stack from a handler that did not originate in a modal.
 *
 * v5's string form, which pops up to a NAMED ancestor, is not ported. Oriel's
 * stack entries are keyed by a generated id rather than by an action name, so
 * the string form would need a modal identity concept that does not exist and
 * that nothing has asked for. Recorded rather than half built.
 */
trait HasParentActions
{
    private bool $cancelParentActions = false;

    public function cancelParentActions(bool $condition = true): static
    {
        $this->cancelParentActions = $condition;

        return $this;
    }

    /**
     * There is nothing to cancel unless this action opens a modal of its own,
     * so the flag on a plain button is author misuse. Checked at serialization
     * so declaration order stays free.
     */
    private function assertParentCancellationHasAModal(): void
    {
        if ($this->cancelParentActions && ! $this->opensModal()) {
            throw new InvalidArgumentException('cancelParentActions() applies to an action that opens a modal, since it closes that modal and its ancestors together.');
        }
    }
}
