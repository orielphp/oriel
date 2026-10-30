<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * A bounded width vocabulary under v5's Width member names. The case value is the size token on
 * the wire, mapped to the renderer's max-width scale. Shared by a modal's `modal.width` and a
 * table's `filtersFormWidth`, which refuses the two ends of the scale (see
 * `HasFilterLayout::filtersFormWidth()`).
 */
enum Width: string
{
    case ExtraSmall = 'xs';
    case Small = 'sm';
    case Medium = 'md';
    case Large = 'lg';
    case ExtraLarge = 'xl';
    case TwoExtraLarge = '2xl';
    case ThreeExtraLarge = '3xl';
    case FourExtraLarge = '4xl';
    case FiveExtraLarge = '5xl';
    case SixExtraLarge = '6xl';
    case SevenExtraLarge = '7xl';
    case Screen = 'screen';
}
