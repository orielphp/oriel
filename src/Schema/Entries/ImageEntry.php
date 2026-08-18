<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Entries;

use Oriel\Oriel\Schema\Concerns\Display\HasImageDisplay;

/**
 * An entry that renders an image (ADR-0036 E3), the infolist sibling of
 * ImageColumn. Alternative text is required by design; see HasImageDisplay for
 * the shared rules both types follow.
 *
 * The cell is always structured: `{ value, alt }` (ADR-0024 D2).
 */
final class ImageEntry extends Entry
{
    use HasImageDisplay;

    protected function type(): string
    {
        return 'image-entry';
    }

    /**
     * @return array<string, mixed>
     */
    protected function entryDisplayProps(): array
    {
        return $this->imageDisplayProps();
    }
}
