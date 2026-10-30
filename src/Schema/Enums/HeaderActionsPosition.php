<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * Where a table's header actions sit relative to its heading, v5's enum with its two cases.
 * `Adaptive` puts the actions beside the heading from `sm` up and under it below; `Bottom`
 * keeps the header's `flex-col` at every width. Only `Bottom` is emitted, since `Adaptive` is
 * the default.
 */
enum HeaderActionsPosition: string
{
    case Adaptive = 'adaptive';
    case Bottom = 'bottom';
}
