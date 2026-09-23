<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * Where the filter form's reset control sits (ADR-0097), mirroring Filament
 * v5's `FiltersResetActionPosition`.
 *
 * Named for the POSITION, as `ColumnManagerResetPosition` is and for the same
 * reason: Oriel's reset is a control the filter form draws, not an `Action`
 * node. `Header` is the default on both, which is v5's and which puts the two
 * reset controls one table can carry in the same place.
 */
enum FiltersResetPosition: string
{
    case Header = 'header';
    case Footer = 'footer';
}
