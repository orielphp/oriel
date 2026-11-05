<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Entries;

use Oriel\Oriel\Schema\Concerns\Display\HasColorSwatchDisplay;

/**
 * An entry that renders a colour value as a swatch, the infolist sibling of ColorColumn; see
 * HasColorSwatchDisplay for the shared rules. The cell is always `{ value, label }`. An entry has
 * no row anchor, so only the construction half of the copyable rule applies.
 */
final class ColorEntry extends Entry
{
    use HasColorSwatchDisplay;

    #[\Override]
    protected function type(): string
    {
        return 'color-entry';
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    protected function entryDisplayProps(): array
    {
        return $this->colorSwatchDisplayProps();
    }
}
