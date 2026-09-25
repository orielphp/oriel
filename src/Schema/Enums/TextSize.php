<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * The type sizes a display value may carry, the four cases of v5's
 * `Filament\Support\Enums\TextSize`. v5's `Size` enum drives actions and badges, not text.
 * `Medium` is v5's name for the base size, not a step above small: v5 maps the string `base` onto
 * it. The renderer maps each case to a literal `text-*` class.
 */
enum TextSize: string
{
    case ExtraSmall = 'xs';
    case Small = 'sm';
    case Medium = 'md';
    case Large = 'lg';
}
