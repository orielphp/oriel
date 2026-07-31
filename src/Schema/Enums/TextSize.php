<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * The type sizes a display value may carry (ADR-0049), the four cases of
 * Filament v5's `Filament\Support\Enums\TextSize` verified at v5.7.5. v5's own
 * `Size` enum has five cases including ExtraLarge, but it drives badges rather
 * than text and is not this vocabulary.
 *
 * `Medium` is v5's name for the BASE size, not a step above small: v5 maps the
 * string `base` onto this case explicitly. Oriel keeps the v5 case names and the
 * renderer maps each to a literal `text-*` class.
 */
enum TextSize: string
{
    case ExtraSmall = 'xs';
    case Small = 'sm';
    case Medium = 'md';
    case Large = 'lg';
}
