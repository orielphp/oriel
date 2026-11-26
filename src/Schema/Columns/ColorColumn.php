<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Oriel\Oriel\Schema\Concerns\Display\HasColorSwatchDisplay;

/**
 * A column that renders a colour value as a swatch. The display surface is shared with ColorEntry
 * through HasColorSwatchDisplay (see it for the accessible-name and ring rationale). What stays
 * here is table-only: the row-anchor eligibility rule and the exclusivity guard that widens it.
 */
final class ColorColumn extends Column
{
    use HasColorSwatchDisplay;

    #[\Override]
    public string $type {
        #[\Override]
        get => 'color';
    }

    public static function make(string $key): self
    {
        $column = new self($key);
        $column->configure();

        return $column;
    }

    /** A column's swatch belongs to its cell. */
    #[\Override]
    protected function copyTargetNoun(): string
    {
        return 'cell';
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    public function toArray(): array
    {
        return parent::toArray() + $this->colorSwatchDisplayProps();
    }
}
