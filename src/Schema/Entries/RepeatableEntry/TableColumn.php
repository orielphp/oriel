<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Entries\RepeatableEntry;

use Oriel\Oriel\Schema\Concerns\HasTableColumnHeading;

/**
 * One column heading of a `RepeatableEntry::table()` rendering (ADR-0036
 * amendment 2026-07-29), mirroring Filament v5's
 * `Infolists\Components\RepeatableEntry\TableColumn`.
 *
 * IT IS NOT A TABLE COLUMN. It shares the name with v5 and nothing else with
 * Oriel's own `Column`: it carries no key, resolves no state, and reads no
 * record. A repeatable's cells are its item schema expanded server side
 * (ADR-0036 E5), so the ENTRIES produce the values and this produces only the
 * heading above them, plus the geometry that heading imposes on its column.
 * The label is therefore mandatory and has no fallback, exactly as in v5, where
 * the constructor takes it positionally.
 */
final class TableColumn
{
    use HasTableColumnHeading;

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->headingArray('RepeatableEntry table column');
    }
}
