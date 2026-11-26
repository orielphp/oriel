<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Oriel\Oriel\Schema\Concerns\Display\HasIconDisplay;

/**
 * A column that renders an icon per row. Boolean mode is the default: a truthy state renders the
 * true icon in the true colour and a falsy one the false icon in the false colour, v5's defaults
 * (circle-check in success, circle-x in danger). icon() switches to by-state mode, resolving the
 * icon and colour from the row state. Every cell carries a `label`, the accessible text for what
 * the icon means. The cell is always `{ icon, color?, label }`.
 */
final class IconColumn extends Column
{
    use HasIconDisplay;

    #[\Override]
    public string $type {
        #[\Override]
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
    #[\Override]
    public function toArray(): array
    {
        return parent::toArray() + $this->iconDisplayProps();
    }
}
