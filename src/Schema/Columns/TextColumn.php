<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Oriel\Oriel\Schema\Concerns\Display\HasTextDisplay;

/**
 * A text column in a Table (ADR-0011, decorations added by ADR-0024 D4, the
 * display long tail by ADR-0049).
 *
 * Every formatter and decoration this column offers lives in HasTextDisplay, the
 * SHARED concern TextEntry uses too (ADR-0049 Part B corrected the fork that had
 * copied them into both). What is left here is the two things a text COLUMN has
 * that a text entry does not: the wire assembly point, and the parent chain the
 * per-record decoration merges onto.
 *
 * Value formatting is a single slot with last call wins (ADR-0017 D4). Decoration
 * never folds into it (ADR-0024 D1): a static decoration rides the column
 * definition and the cell stays a scalar; a closure decoration is per record and
 * the cell becomes a structured object (ADR-0024 D2).
 */
final class TextColumn extends Column
{
    use HasTextDisplay;

    /**
     * The make argument is the data key, following Filament where the make
     * argument names the column's attribute.
     */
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

    /**
     * @return array<string, mixed>
     */
    protected function cellDecoration(mixed $value, mixed $record): array
    {
        return parent::cellDecoration($value, $record) + $this->textCellDecoration($value, $record);
    }
}
