<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * Which side of a display value its icon sits on, v5's `Filament\Support\Enums\IconPosition`.
 * `Before` is the default and is omitted.
 */
enum IconPosition: string
{
    case Before = 'before';
    case After = 'after';
}
