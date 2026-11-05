<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Entries;

use Oriel\Oriel\Schema\Concerns\Display\HasImageDisplay;

/**
 * An entry that renders an image, the infolist sibling of ImageColumn. Alt text is required; see
 * HasImageDisplay for the shared rules. The cell is always `{ value, alt }`.
 */
final class ImageEntry extends Entry
{
    use HasImageDisplay;

    #[\Override]
    protected function type(): string
    {
        return 'image-entry';
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    protected function entryDisplayProps(): array
    {
        return $this->imageDisplayProps();
    }
}
