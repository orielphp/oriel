<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * Where a table's per-row actions sit relative to its cells.
 *
 * Four cases where v5 has five. v5's `AfterColumns` and `AfterCells` emit the same actions markup,
 * and only the checkbox cell can sit between them, when the separate `RecordCheckboxPosition` enum
 * is `AfterCells`. Oriel's selection cell is always leading, so `AfterCells` would silently equal
 * `AfterColumns`; the setter refuses it by name.
 *
 * The legal set depends on the render mode, as in v5, whose default is `AfterColumns` for a
 * classic table and `AfterContent` in a content grid or columns layout. In that mode the card's
 * action block is last in the content flow, and the enum only decides `BeforeColumns`, which flips
 * an ordering class. Oriel refuses a case its mode cannot honour, as it refuses `striped()`,
 * `toggleable()` and `fixed()` in columns-layout mode, where v5 silently accepts it.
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
     * v5's fifth case, kept as a name so the refusal names the case an author wrote rather than an
     * unrecognised string. Not a member: `from()` would then accept it.
     */
    public const string REFUSED_AFTER_CELLS = 'after-cells';

    public function needsTableCells(): bool
    {
        return $this === self::BeforeCells || $this === self::AfterColumns;
    }
}
