<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * Where a table's filters render (ADR-0051), mirroring Filament v5's
 * `Filament\Tables\Enums\FiltersLayout`
 * (packages/tables/src/Enums/FiltersLayout.php:7-25, verified at v5.7.5)
 * minus one case.
 *
 * v5 declares a tenth case, `Hidden`, that this enum omits on purpose: a
 * repo-wide grep of the v5.7.5 tree finds no reader for it anywhere (no
 * blade branch, no `HasFilters` method reads for it), so a table that set it
 * would render identically to one that never called `filtersLayout()` at
 * all. Oriel's "parity is the floor, not the ceiling" doctrine omits v5's
 * inert controls rather than reproducing them, so only the nine live cases
 * ship here.
 *
 * `Dropdown` is v5's default (`HasFilters.php:329-332`) and Oriel's, so
 * setting it is indistinguishable from never calling `filtersLayout()` and
 * is omitted from the wire (see `HasFilterLayout::filtersLayout()`).
 *
 * Three cases (`AboveContent`, `AboveContentCollapsible`, `BelowContent`)
 * render filters inline in the page flow and never read a filters-form width
 * (verified: no branch in `index.blade.php` that produces their markup ever
 * touches `$filtersFormWidth`); `Table::filtersFormWidth()` refuses those
 * three at serialization rather than reproducing a silent no-op. The other
 * six — `Dropdown`, `Modal`, and the before/after-content family in both
 * their plain and collapsible form — all render filters inside a bounded box
 * and do read the width (`index.blade.php:240-260` and `:2578-2599` share one
 * width-bearing wrapper `div` across each content-family layout's
 * collapsible and non-collapsible variant, and the dropdown/modal branches
 * read it directly).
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
