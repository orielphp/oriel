<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * Which side of a display value its icon sits on (ADR-0049), matching Filament
 * v5's `Filament\Support\Enums\IconPosition` verified at v5.7.5.
 *
 * `Before` is the default in v5 and here, so it is omitted from the wire.
 */
enum IconPosition: string
{
    case Before = 'before';
    case After = 'after';
}
