<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * The sizes an icon-shaped surface may carry, the six cases of v5's
 * `Filament\Support\Enums\IconSize`.
 *
 * v5 has three size vocabularies and Oriel mirrors all three: `TextSize` (four cases, display),
 * `Size` (five, actions) and this (six, adding `2xl`). v5 types `IconColumn` and `IconEntry` on
 * this enum.
 *
 * One divergence: v5 passes an unrecognised string straight through as a raw CSS size
 * (`IconSize::tryFrom($size) ?? $size`). Oriel refuses it, because the renderer compiles sizes to
 * Tailwind class literals and an arbitrary string would match no class. The refusal names the
 * value and the six accepted.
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
