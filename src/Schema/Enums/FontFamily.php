<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * The type families a display value may carry (ADR-0086), the three cases of
 * Filament v5's `Filament\Support\Enums\FontFamily` verified at v5.8.2.
 *
 * This is the ONE member of the standalone Text residue with no existing
 * implementation anywhere in Oriel: `weight()`, `size()`, the icon family and
 * the copy pair were all already written for the record-bound display surfaces
 * and only needed mixing into the stateless node. `fontFamily` had no enum, no
 * wire key and no renderer mapping.
 *
 * `Sans` is the inherited default, so it is omitted from the wire.
 */
enum FontFamily: string
{
    case Sans = 'sans';
    case Serif = 'serif';
    case Mono = 'mono';
}
