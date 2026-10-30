<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * The type sizes a display value may carry, four cases. `Size` drives actions and badges, not
 * text. `Medium` is the base size, not a step above small: the string `base` maps onto it. The
 * renderer maps each case to a literal `text-*` class.
 */
enum TextSize: string
{
    case ExtraSmall = 'xs';
    case Small = 'sm';
    case Medium = 'md';
    case Large = 'lg';
}
