<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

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

    /** A column's swatch belongs to its cell; the shipped wording, pinned by its suite. */
    protected function copyTargetNoun(): string
    {
        return 'cell';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return parent::toArray() + $this->colorSwatchDisplayProps();
    }
}
