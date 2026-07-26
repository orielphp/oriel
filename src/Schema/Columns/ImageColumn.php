<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Oriel\Oriel\Schema\Concerns\Display\HasImageDisplay;

/**
 * A column that renders an image per row as a plain img (ADR-0024 D5). Oriel
 * uses a bare img rather than a vendored component because shadcn-vue has no
 * generic image primitive and a plain img gives first class control of the alt
 * attribute the axe gate depends on.
 *
 * Alternative text is required by design, a deliberate divergence from Filament
 * (which never emits alt): alt defaults to the column label so it is never empty
 * and the gate is safe out of the box, and alt() overrides it with per record
 * text. The cell is always structured: `{ value, alt }`, where value is the
 * image source (ADR-0024 D2).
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

    /**
     * The image cell: `{ value, alt }`. value is the (formatted) image source
     * and alt is always present and non-empty. Always structured (ADR-0024 D2).
     */
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        return $this->serializeImageCell($value, $record);
    }
}
