<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * A bounded width vocabulary, mirroring Filament v5's Width enum member names
 * (ADR-0018 D4). The case value is the size token that travels on the wire and
 * maps to the renderer's max-width scale.
 *
 * Two consumers share it, which is why it is not named for either: a modal's
 * `modal.width` (ADR-0018 D4, the original) and a table's `filtersFormWidth`
 * (ADR-0051 D2). The filters form has no use for the two ends of the scale and
 * refuses them at construction rather than being given a narrower enum of its
 * own; see `HasFilterLayout::filtersFormWidth()` for that reasoning.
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
