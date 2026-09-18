<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * Where the column manager's list of toggles is drawn (ADR-0082), mirroring
 * Filament v5's `ColumnManagerLayout` case names.
 *
 * The body is the same list either way. What changes is the surface it sits on,
 * which is why a modal is presentation rather than a second manager: the modal
 * has room a narrow popover does not, which is what `columnManagerColumns()`
 * needs and why that member is refused outside this case.
 */
enum ColumnManagerLayout: string
{
    case Dropdown = 'dropdown';
    case Modal = 'modal';
}
