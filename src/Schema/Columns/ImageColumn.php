<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Oriel\Oriel\Schema\Concerns\Display\HasImageDisplay;

/**
 * A column that renders an image per row as a plain img: shadcn-vue has no image primitive, and a
 * plain img gives full control of alt.
 *
 * Alt text is required, a deliberate divergence from v5, which never emits alt: it defaults to the
 * column label so it is never empty, and alt() overrides it per record. The cell is always `{
 * value, alt }`, value being the image source.
 */
final class ImageColumn extends Column
{
    use HasImageDisplay;

    public string $type {
        get => 'image';
    }

    public static function make(string $key): self
    {
        $column = new self($key);
        $column->configure();

        return $column;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return parent::toArray() + $this->imageDisplayProps();
    }
}
