<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * The sizes an action-shaped surface may carry, the five cases of v5's
 * `Filament\Support\Enums\Size`, which types an action's `size` and `badgeSize`. One of v5's three
 * size vocabularies, beside `TextSize` (display) and `IconSize` (icons).
 */
enum Size: string
{
    case ExtraSmall = 'xs';
    case Small = 'sm';
    case Medium = 'md';
    case Large = 'lg';
    case ExtraLarge = 'xl';
}
