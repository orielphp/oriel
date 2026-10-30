<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * Where a table's per-row actions sit relative to its cells.
 *
 * Four cases. There is no `AfterCells`: it would silently equal `AfterColumns`, since Oriel's
 * selection cell is always leading; the setter refuses it by name.
 *
 * The legal set depends on the render mode: the default is `AfterColumns`, as in v5, for a classic
 * table and `AfterContent` in a content grid or columns layout. In that mode the card's action
 * block is last in the content flow, and the enum only decides `BeforeColumns`, which flips an
 * ordering class. Oriel refuses a case its mode cannot honour, as it refuses `striped()`,
 * `toggleable()` and `fixed()` in columns-layout mode.
 */
enum RecordActionsPosition: string
{
    case BeforeCells = 'before-cells';

    case BeforeColumns = 'before-columns';

    /** After the data cells, v5's default for a classic table. */
    case AfterColumns = 'after-columns';

    /** After the row's content, v5's default in columns-layout mode. */
    case AfterContent = 'after-content';

    /**
     * The refused case, kept as a name so the refusal names the case an author wrote rather than an
     * unrecognised string. Not a member: `from()` would then accept it.
     */
    public const string REFUSED_AFTER_CELLS = 'after-cells';

    public function needsTableCells(): bool
    {
        return $this === self::BeforeCells || $this === self::AfterColumns;
    }
}
