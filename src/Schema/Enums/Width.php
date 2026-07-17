<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * Modal width, mirroring Filament v5's Width enum member names (ADR-0018 D4).
 * The case value is the size token that travels on the wire under modal.width
 * and maps to the renderer's max-width scale.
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
