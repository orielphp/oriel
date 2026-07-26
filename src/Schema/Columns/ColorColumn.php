<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use InvalidArgumentException;
use Oriel\Oriel\Schema\Concerns\Display\HasColorSwatchDisplay;

/**
 * A column that renders a colour value as a swatch (ADR-0034 C1).
 *
 * The DISPLAY surface (alt, copyable, copyMessage, the structured cell) is
 * SHARED with ColorEntry through HasColorSwatchDisplay (ADR-0036 E1) rather
 * than duplicated; see that trait for the accessible-name and ring rationale.
 * What stays here is TABLE-ONLY: the row-anchor eligibility rule and the
 * exclusivity guard that widens it, neither of which means anything to an
 * infolist entry, which has no row to anchor.
 */
final class ColorColumn extends Column
{
    use HasColorSwatchDisplay;

    public string $type {
        get => 'color';
    }

    public static function make(string $key): self
    {
        $column = new self($key);
        $column->configure();

        return $column;
    }

    /**
     * A cell does one thing when clicked (ADR-0033 L2), and a copyable swatch is
     * that one thing. Rejected in either declaration order, because the base
     * setters call this hook too, so copyable()->url() and url()->copyable() both
     * fail rather than one of them silently winning.
     *
     * This guard is now load bearing for the L1 no-nested-anchor guarantee: the
     * predicate keeps a copyable swatch off the row anchor, the single wrapper
     * site in OrielTable keeps the cell's own wrappers exclusive, and this stops
     * a copy button being nested inside a cell link.
     */
    protected function guardExclusiveCellBehaviour(): void
    {
        parent::guardExclusiveCellBehaviour();

        if ((bool) $this->evaluate($this->copyable) && ($this->hasCellUrl() || $this->hasCellAction())) {
            throw new InvalidArgumentException(sprintf(
                'The column "%s" is copyable and also sets url() or action(); a copyable swatch is already the cell\'s click target.',
                $this->key,
            ));
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return parent::toArray() + $this->colorSwatchDisplayProps();
    }

    /**
     * A copyable swatch is INTERACTIVE, so it cannot carry the table's row anchor
     * (ADR-0033 L1). The rule there is one thing only: nothing interactive may
     * sit inside the row's <a>. A plain swatch is as inert as an image and stays
     * eligible; a copyable one is a click target, and nesting it inside a
     * navigating anchor makes both unusable, so copyable() removes eligibility
     * exactly as url() and action() do.
     */
    public function isRecordLinkEligible(): bool
    {
        return parent::isRecordLinkEligible() && ! (bool) $this->evaluate($this->copyable);
    }

    /**
     * The colour cell: `{ value, label }`, plus whatever per-record decoration
     * the base contributes (a Closure tooltip, a Closure url). Always structured,
     * because a bare colour string could not carry its own accessible name.
     */
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        return $this->serializeColorSwatchCell($value, $record);
    }
}
