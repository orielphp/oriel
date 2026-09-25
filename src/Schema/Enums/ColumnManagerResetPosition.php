<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * Where the column manager's reset control sits, v5's `ColumnManagerResetActionPosition`, named
 * for the position because Oriel's reset is a control the manager draws rather than an `Action`
 * node. The default is `Header`, as in v5, so both resets a table can carry sit in one place.
 */
enum ColumnManagerResetPosition: string
{
    case Header = 'header';
    case Footer = 'footer';
}
