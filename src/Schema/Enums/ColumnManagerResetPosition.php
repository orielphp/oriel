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
 * The default is `Header`, which is v5's. ADR-0082 kept `Footer` as a recorded
 * divergence so a control readers knew would not move; the ADR-0082 amendment of
 * 2026-09-23 reversed that when the filter form's reset gained a position too,
 * so both resets on one table sit in one place (ADR-0097).
 */
enum ColumnManagerResetPosition: string
{
    case Header = 'header';
    case Footer = 'footer';
}
