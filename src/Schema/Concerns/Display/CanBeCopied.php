<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;

/**
 * Click to copy the displayed value to the clipboard, Filament v5's
 * `CanBeCopied` (ADR-0034 C1b, generalised past the colour swatch by ADR-0049).
 *
 * It was ColorColumn's alone until ADR-0049 needed the same capability on text,
 * so it is EXTRACTED here rather than written a second time; HasColorSwatchDisplay
 * now composes it. That is the ADR-0036 E1 rule applied to a capability that had
 * only one caller when it shipped.
 *
 * The rule that a copyable element is INTERACTIVE, and so may neither carry
 * url()/action() nor sit inside a row anchor, is not owned here: it lives once
 * in HasDisplayInteraction, and a type opts in by answering isCopyableDisplay().
 *
 * The rule-6 hazard rides with it and is recorded rather than discovered:
 * navigator.clipboard requires a secure context, so on plain http the copy
 * cannot succeed, and neither Pest layer can see that. The renderer reports the
 * failure rather than silently doing nothing, which is the testable part.
 *
 * DIVERGENCE from v5, recorded in ADR-0049 D3. v5's TextColumn and TextEntry
 * hang a bare `x-on:click` off a span with no tabindex and no keydown handler,
 * so the copy is unreachable by keyboard, while v5's OWN
 * `Schemas\Components\Text` gives its copyable span role="button", tabindex="0"
 * and Enter/Space handlers (verified at v5.7.5). Oriel ships the accessible
 * shape everywhere: v5 already wrote it, it just did not use it here.
 */
trait CanBeCopied
{
    protected bool|Closure $copyable = false;

    protected string|Closure|null $copyMessage = null;

    /**
     * Copies the displayed value to the clipboard on click, matching Filament
     * v5's copyable(). Omitted from the wire when false.
     */
    public function copyable(bool|Closure $condition = true): static
    {
        $this->copyable = $condition;

        $this->guardExclusiveCellBehaviour();

        return $this;
    }

    /** The confirmation announced after a successful copy. */
    public function copyMessage(string|Closure|null $message): static
    {
        $this->copyMessage = $message;

        return $this;
    }

    /**
     * The static copy configuration on the wire.
     *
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
     * A copyable value IS a click target. Answering true here is the ONLY thing
     * a type does to earn both halves of the rule: the construction refusal in
     * HasDisplayInteraction, and the row-anchor exclusion in
     * Column::isRecordLinkEligible.
     */
    protected function isCopyableDisplay(): bool
    {
        return (bool) $this->evaluate($this->copyable);
    }
}
