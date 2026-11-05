<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Entries;

use Oriel\Oriel\Schema\Concerns\Display\HasIconDisplay;

/**
 * An entry that renders an icon, the infolist sibling of IconColumn: boolean mode by default,
 * by-state mode after icon(). See HasIconDisplay for the shared rules. The cell is always `{ icon,
 * color?, label }`.
 */
final class IconEntry extends Entry
{
    use HasIconDisplay;

    #[\Override]
    protected function type(): string
    {
        return 'icon-entry';
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    protected function entryDisplayProps(): array
    {
        return $this->iconDisplayProps();
    }
}
