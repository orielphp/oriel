<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use InvalidArgumentException;

/**
 * Closes the modals an action was opened from, v5's `HasParentActions`.
 *
 * In v5 this pops the Livewire component's mounted-action stack. Oriel's stack is the client-side
 * modal stack, closed client side on success, so this is a wire flag: the modal that submitted
 * closes the whole stack instead of only itself. It is sugar over `Effect::closeAllModals()`,
 * which stays the tool for a handler that did not originate in a modal.
 *
 * `overlayParentActions()` has no counterpart: v5's default replaces the parent modal and the flag
 * keeps it, while Oriel's stack already renders every entry in its own dialog, so a nested modal
 * sits over a parent the reader can still see. A browser assertion pins that behaviour.
 *
 * v5's string form, which pops up to a named ancestor, is not ported: Oriel's stack entries are
 * keyed by generated id, not action name.
 */
trait HasParentActions
{
    private bool $cancelParentActions = false;

    private bool $cancelParentActionsOnClose = false;

    public function cancelParentActions(bool $condition = true): static
    {
        $this->cancelParentActions = $condition;

        return $this;
    }

    /**
     * Closes the ancestors when this modal is dismissed as well as when it succeeds, v5's
     * `cancelParentActionsOnClose()`. `cancelParentActions()` fires on success alone (a wizard's
     * last step closing its chain); this covers a reader who escapes out of a nested confirmation
     * and wants the chain gone too.
     */
    public function cancelParentActionsOnClose(bool $condition = true): static
    {
        $this->cancelParentActionsOnClose = $condition;

        return $this;
    }

    /**
     * Nothing to cancel unless this action opens a modal, so the flag on a plain button is author
     * misuse. Checked at serialization so declaration order stays free.
     */
    private function assertParentCancellationHasAModal(): void
    {
        if ($this->cancelParentActions && ! $this->opensModal()) {
            throw new InvalidArgumentException('cancelParentActions() applies to an action that opens a modal, since it closes that modal and its ancestors together.');
        }

        if ($this->cancelParentActionsOnClose && ! $this->opensModal()) {
            throw new InvalidArgumentException('cancelParentActionsOnClose() applies to an action that opens a modal, since it closes that modal and its ancestors together when it is dismissed.');
        }

    }

    /**
     * The two parent flags, each omitted at its default.
     *
     * @return array<string, bool>
     */
    private function parentActionFlags(): array
    {
        $flags = [];

        if ($this->cancelParentActionsOnClose) {
            $flags['cancelParentActionsOnClose'] = true;
        }

        return $flags;
    }
}
