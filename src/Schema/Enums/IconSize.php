<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * The sizes an ICON-SHAPED surface may carry: the six cases of Filament v5's
 * `Filament\Support\Enums\IconSize`, verified at v5.8.2 (`7f52d19`).
 *
 * THIS IS THE THIRD SIZE VOCABULARY AND IT IS v5'S OWN FACTORING, not drift.
 * v5 carries exactly three and Oriel now mirrors all three: `TextSize` (four
 * cases, the display vocabulary), `Size` (five, the action vocabulary), and this
 * one (six, adding `2xl`). Each was measured rather than assumed, and all three
 * held unchanged across the v5.8.1 to v5.8.2 bump. The thing this project
 * refuses is a vocabulary INVENTED for one surface; porting one v5 already has
 * is the opposite of that, and `Size`'s own docblock has said so since the tenth
 * election filed this enum.
 *
 * WHY IT ARRIVED WHEN IT DID. The tenth election filed it because it "wants its
 * own decision about which surfaces carry it". The gap read then held that
 * decision open as a DECIDE row, on the reading that the only surface waiting
 * was a global search result action's `iconSize`. That reading was incomplete:
 * `IconColumn` and `IconEntry` were typed on a bare `?string` with no vocabulary
 * at all, and v5 types BOTH of them on this enum
 * (`tables/src/Columns/IconColumn.php:144`,
 * `infolists/src/Components/IconEntry.php:123`). So the decision could not be
 * deferred past a member that had to type those two, and it was taken at the
 * 2026-09-16 checkpoint on that measurement.
 *
 * ONE DELIBERATE DIVERGENCE, under the parity-is-the-floor doctrine. v5's
 * setters read `IconSize | string | Closure | null` and pass an unrecognised
 * string straight through as a raw CSS size (`IconColumn::getSize()` does
 * `IconSize::tryFrom($size) ?? $size`). Oriel REFUSES it, because the renderer
 * compiles sizes to authoring-time Tailwind class literals and an arbitrary
 * string would reach a lookup that returns no class at all — which is exactly
 * the silent acceptance this enum was introduced to end. A refusal names the
 * value and the six it accepts.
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
