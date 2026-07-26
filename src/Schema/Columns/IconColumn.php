<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Oriel\Oriel\Schema\Concerns\Display\HasIconDisplay;

/**
 * A column that renders an icon per row (ADR-0024 D5). Boolean mode is the
 * default intent: a truthy state renders the true icon in the true color and a
 * falsy state the false icon in the false color, matching Filament's defaults
 * (true resolves to circle-check in success, false to circle-x in danger).
 * Setting icon() switches to by-state mode, resolving the icon (and color) from
 * the row state. Because the icon carries meaning, every cell also carries a
 * `label`, the accessible text the renderer exposes, so a screen reader
 * announces the state and the axe gate stays green.
 *
 * The cell is always structured: `{ icon, color?, label }` (ADR-0024 D2).
 */
final class IconColumn extends Column
{
    use HasIconDisplay;

    public string $type {
        get => 'icon';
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
        return parent::toArray() + $this->iconDisplayProps();
    }

    /** The icon cell: `{ icon, color?, label }`. Always structured (ADR-0024 D2). */
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        return $this->serializeIconCell($value, $record);
    }
}
