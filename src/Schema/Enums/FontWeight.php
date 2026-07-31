<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * The font weights a display value may carry (ADR-0049), the nine cases of
 * Filament v5's `Filament\Support\Enums\FontWeight` verified at v5.7.5.
 *
 * The case values are the Tailwind weight suffixes rather than numeric weights,
 * so the renderer maps each to a LITERAL `font-*` class. An interpolated class
 * would not survive the consumer's `@source` scan (ADR-0010), which is the same
 * constraint that keeps the Stack gap inline.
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
