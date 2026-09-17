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
 * `overlayParentActions()` IS NOT PORTED, and it DISSOLVED rather than being
 * refused (ADR-0082). v5 needs it because its default REPLACES the parent
 * modal: opening a nested one takes the one beneath it off the screen, and the
 * flag opts into keeping it. Oriel's stack renders every entry, each in its own
 * dialog with its own overlay, so a nested modal already sits over a parent the
 * reader can still see. The flag's on-state is the shipped behaviour and its
 * off-state is a rendering mode Oriel does not have, so porting it would ship a
 * prop that either changes nothing or promises a mode nothing implements. The
 * behaviour it names is pinned by a browser assertion instead.
 *
 * v5's string form, which pops up to a NAMED ancestor, is not ported. Oriel's
 * stack entries are keyed by a generated id rather than by an action name, so
 * the string form would need a modal identity concept that does not exist and
 * that nothing has asked for. Recorded rather than half built.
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
     * Close the ancestors when this modal is DISMISSED as well as when it
     * succeeds (ADR-0082), v5's `cancelParentActionsOnClose()`.
     *
     * The shipped `cancelParentActions()` fires on success alone, which is the
     * common case: a wizard's last step closes the chain it opened. This is the
     * other one, and it is a real difference rather than a synonym: a reader
     * who escapes out of a nested confirmation usually wants the chain that
     * produced it gone too, not the parent modal left behind them.
     */
    public function cancelParentActionsOnClose(bool $condition = true): static
    {
        $this->cancelParentActionsOnClose = $condition;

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

        if ($this->cancelParentActionsOnClose && ! $this->opensModal()) {
            throw new InvalidArgumentException('cancelParentActionsOnClose() applies to an action that opens a modal, since it closes that modal and its ancestors together when it is dismissed.');
        }

    }

    /**
     * The two ADR-0082 parent flags, each omitted at its default.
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
