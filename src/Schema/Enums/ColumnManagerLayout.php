<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * Where the column manager's toggles are drawn, v5's `ColumnManagerLayout` case names. The body is
 * the same list either way; a modal has room a narrow popover lacks, which is what
 * `columnManagerColumns()` needs and why that member is refused outside this case.
 */
enum ColumnManagerLayout: string
{
    case Dropdown = 'dropdown';
    case Modal = 'modal';
}
