<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Entries\RepeatableEntry;

use Oriel\Oriel\Schema\Concerns\HasTableColumnHeading;

/**
 * One column heading of a `RepeatableEntry::table()` rendering, v5's
 * `Infolists\Components\RepeatableEntry\TableColumn`. Not a table column: it carries no key,
 * resolves no state and reads no record. The entries produce the values; this produces only the
 * heading and the geometry it imposes on its column. The label is mandatory with no fallback, as
 * in v5, where the constructor takes it positionally.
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
