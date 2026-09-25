<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * Where a table's filters render, v5's `Filament\Tables\Enums\FiltersLayout` minus one case. v5's
 * `Hidden` has no reader anywhere in v5, so a table setting it renders as one that never called
 * `filtersLayout()`; Oriel omits inert controls, so nine live cases ship.
 *
 * `Dropdown` is the default, as in v5, and is omitted from the wire.
 *
 * `AboveContent`, `AboveContentCollapsible` and `BelowContent` render inline in the page flow and
 * never read a filters-form width, so `Table::filtersFormWidth()` refuses them. The other six
 * (`Dropdown`, `Modal` and the before and after-content family, plain and collapsible) render
 * inside a bounded box that reads the width.
 */
enum FiltersLayout: string
{
    case AboveContent = 'above-content';
    case AboveContentCollapsible = 'above-content-collapsible';
    case BelowContent = 'below-content';
    case BeforeContent = 'before-content';
    case BeforeContentCollapsible = 'before-content-collapsible';
    case AfterContent = 'after-content';
    case AfterContentCollapsible = 'after-content-collapsible';
    case Dropdown = 'dropdown';
    case Modal = 'modal';
}
