<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/** How a checkbox list's options flow through its columns. */
enum GridDirection: string
{
    case Row = 'row';
    case Column = 'column';
}
