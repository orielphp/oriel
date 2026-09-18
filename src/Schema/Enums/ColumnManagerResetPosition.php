<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * Where the column manager's reset control sits (ADR-0082), mirroring Filament
 * v5's `ColumnManagerResetActionPosition`.
 *
 * Named for the POSITION rather than for the action, which is v5's own name
 * minus a word that says nothing here: Oriel's reset is a control the manager
 * draws rather than an `Action` node, exactly as the trigger beside it is.
 *
 * Oriel's DEFAULT is `Footer` where v5's is `Header`, and the divergence is
 * deliberate: the shipped manager has drawn its reset beneath the toggles since
 * ADR-0025, so matching v5's default would move a control every reader already
 * knows the position of, to no end but a matching default.
 */
enum ColumnManagerResetPosition: string
{
    case Header = 'header';
    case Footer = 'footer';
}
