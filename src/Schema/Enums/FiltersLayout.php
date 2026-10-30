<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * Where a table's filters render. There is no `Hidden` case: it would render as a table that
 * never called `filtersLayout()`, and inert controls are omitted, so nine live cases ship.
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
