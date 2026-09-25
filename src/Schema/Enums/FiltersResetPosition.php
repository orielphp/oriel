<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * Where the filter form's reset control sits, v5's `FiltersResetActionPosition`, named for the
 * position as `ColumnManagerResetPosition` is. `Header` is the default on both, as in v5, putting
 * a table's two reset controls in the same place.
 */
enum FiltersResetPosition: string
{
    case Header = 'header';
    case Footer = 'footer';
}
