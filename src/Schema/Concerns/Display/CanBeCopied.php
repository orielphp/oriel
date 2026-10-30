<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;

/**
 * Click to copy the displayed value to the clipboard, shared by text and the colour swatch.
 *
 * The rule that a copyable element is interactive, and so may neither carry url() or action() nor
 * sit inside a row anchor, lives once in HasDisplayInteraction; a type opts in by answering
 * isCopyableDisplay().
 *
 * navigator.clipboard requires a secure context, so on plain http the copy cannot succeed, which
 * neither Pest layer can see; the renderer reports the failure rather than silently doing nothing.
 *
 * The copy target is keyboard reachable: role="button", tabindex="0" and Enter and Space handlers,
 * where a bare click handler on a span would be unreachable without a pointer.
 */
trait CanBeCopied
{
    protected bool|Closure $copyable = false;

    protected string|Closure|null $copyMessage = null;

    /** Omitted from the wire when false. */
    public function copyable(bool|Closure $condition = true): static
    {
        $this->copyable = $condition;

        $this->guardExclusiveCellBehaviour();

        return $this;
    }

    /**
     * The confirmation announced after a successful copy. A message implies copyable() unless one
     * is declared already, as on Text; null clears it and implies nothing.
     */
    public function copyMessage(string|Closure|null $message): static
    {
        $this->copyMessage = $message;

        if ($message !== null && $this->copyable === false) {
            $this->copyable();
        }

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    protected function copyDisplayProps(): array
    {
        $props = [];

        if (! (bool) $this->evaluate($this->copyable)) {
            return $props;
        }

        $props['copyable'] = true;

        $message = $this->copyMessage instanceof Closure
            ? $this->stringOrNull($this->evaluate($this->copyMessage))
            : $this->copyMessage;

        if ($message !== null) {
            $props['copyMessage'] = $message;
        }

        return $props;
    }

    /**
     * A copyable value is a click target. Answering true is all a type does to earn both halves of
     * the rule: the construction refusal in HasDisplayInteraction and the row-anchor exclusion in
     * Column::isRecordLinkEligible.
     */
    protected function isCopyableDisplay(): bool
    {
        return (bool) $this->evaluate($this->copyable);
    }
}
