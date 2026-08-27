<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * Where a table's per-row actions sit relative to its cells (ADR-0071's
 * `RecordActionsPosition`, built by that record's amendment).
 *
 * FOUR CASES, WHERE v5 HAS FIVE, and the fifth is refused rather than missing.
 * v5's body row emits seven independently gated cells, and two of the seven are
 * the same actions markup: `AfterColumns` at `index.blade.php:2366-2385` and
 * `AfterCells` at `:2412-2431` are byte-identical, with only ONE thing able to
 * sit between them — the checkbox cell at `:2387-2410`, which renders only when
 * the separate `RecordCheckboxPosition` enum is set to `AfterCells`. Oriel's
 * selection cell is always leading and that enum is not elected, so shipping
 * `AfterCells` would ship a case that silently equals another. The setter refuses
 * it by name for exactly that reason (v5.7.6, re-read this session).
 *
 * THE LEGAL SET DEPENDS ON THE RENDER MODE, and so does v5's. Its own getter
 * derives the default from the mode rather than from a property:
 * `AfterColumns` for a classic table and `AfterContent` when a content grid or
 * columns layout is in use (`Table/Concerns/HasRecordActions.php:112-125`). No
 * blade branch anywhere tests `AfterContent` at all, because in that mode the
 * card's action block is simply last in the content flow; what the enum still
 * decides there is `BeforeColumns`, which flips an ordering class
 * (`index.blade.php:1349`). Oriel follows the same split and REFUSES a case its
 * mode cannot honour, the treatment `striped()`, `toggleable()` and `fixed()`
 * already get in columns-layout mode, rather than v5's silent acceptance.
 */
enum RecordActionsPosition: string
{
    /** First cell of the row, ahead of the selection checkbox. Classic table only. */
    case BeforeCells = 'before-cells';

    /** After the selection checkbox and before the data cells. Both modes. */
    case BeforeColumns = 'before-columns';

    /** After the data cells, which is v5's default for a classic table. */
    case AfterColumns = 'after-columns';

    /** After the row's content, which is v5's default in columns-layout mode. */
    case AfterContent = 'after-content';

    /**
     * v5's fifth case, kept here as a NAME so the refusal can be about the case
     * an author actually wrote rather than about an unrecognised string. It is
     * not a member of the enum: `from()` would have to accept it for that, and
     * accepting it is the thing being refused.
     */
    public const string REFUSED_AFTER_CELLS = 'after-cells';

    /** Whether this position needs a classic `<table>` body to land in. */
    public function needsTableCells(): bool
    {
        return $this === self::BeforeCells || $this === self::AfterColumns;
    }
}
