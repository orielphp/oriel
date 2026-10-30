<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * The sizes an icon-shaped surface may carry, six cases.
 *
 * Three size vocabularies exist: `TextSize` (four cases, display), `Size` (five, actions) and
 * this (six, adding `2xl`). `IconColumn` and `IconEntry` are typed on this enum.
 *
 * An unrecognised string is refused, because the renderer compiles sizes to Tailwind class
 * literals and an arbitrary string would match no class. The refusal names the value and the six
 * accepted.
 */
enum IconSize: string
{
    case ExtraSmall = 'xs';
    case Small = 'sm';
    case Medium = 'md';
    case Large = 'lg';
    case ExtraLarge = 'xl';
    case TwoExtraLarge = '2xl';
}
