<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * The font weights a display value may carry, the nine cases of v5's
 * `Filament\Support\Enums\FontWeight`. The values are Tailwind weight suffixes, so the renderer
 * maps each to a literal `font-*` class; an interpolated class would not survive the consumer's
 * `@source` scan.
 */
enum FontWeight: string
{
    case Thin = 'thin';
    case ExtraLight = 'extralight';
    case Light = 'light';
    case Normal = 'normal';
    case Medium = 'medium';
    case SemiBold = 'semibold';
    case Bold = 'bold';
    case ExtraBold = 'extrabold';
    case Black = 'black';
}
