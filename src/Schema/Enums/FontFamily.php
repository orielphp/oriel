<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * The type families a display value may carry, the three cases of v5's
 * `Filament\Support\Enums\FontFamily`. `Sans` is the inherited default and is omitted.
 */
enum FontFamily: string
{
    case Sans = 'sans';
    case Serif = 'serif';
    case Mono = 'mono';
}
