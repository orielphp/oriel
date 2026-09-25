<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * Where a table's header actions sit relative to its heading, v5's
 * `Filament\Tables\Actions\HeaderActionsPosition` with its two cases. Its whole effect in v5 is a
 * CSS toggle: `Adaptive` puts the actions beside the heading from `sm` up and under it below;
 * `Bottom` keeps the header's `flex-col` at every width. Only `Bottom` is emitted, since
 * `Adaptive` is the default.
 */
enum HeaderActionsPosition: string
{
    case Adaptive = 'adaptive';
    case Bottom = 'bottom';
}
