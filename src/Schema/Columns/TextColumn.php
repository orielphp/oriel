<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Oriel\Oriel\Schema\Concerns\Display\HasTextDisplay;

/**
 * A text column in a Table. Every formatter and decoration lives in HasTextDisplay, which
 * TextEntry shares. What is left here is what a text column has and an entry does not: the wire
 * assembly point, and the parent chain the per-record decoration merges onto.
 *
 * Value formatting is a single slot, last call wins. Decoration never folds into it: a static
 * decoration rides the column definition and the cell stays a scalar; a closure decoration is per
 * record and the cell becomes a structured object.
 */
final class TextColumn extends Column
{
    use HasTextDisplay;

    /** The make argument is the data key, as in v5, where it names the column's attribute. */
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
        return parent::toArray() + $this->textDisplayProps();
    }
}
