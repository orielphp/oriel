<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Entries;

use Oriel\Oriel\Schema\Concerns\Display\HasIconDisplay;

/**
 * An entry that renders an icon (ADR-0036 E3), the infolist sibling of
 * IconColumn. Boolean mode is the default intent, by-state mode following
 * icon(); see HasIconDisplay for the shared rules both types follow.
 *
 * The cell is always structured: `{ icon, color?, label }` (ADR-0024 D2).
 */
final class IconEntry extends Entry
{
    use HasIconDisplay;

    protected function type(): string
    {
        return 'icon-entry';
    }

    /**
     * @return array<string, mixed>
     */
    protected function entryDisplayProps(): array
    {
        return $this->iconDisplayProps();
    }
}
