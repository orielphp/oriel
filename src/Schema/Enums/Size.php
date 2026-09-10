<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * The sizes an ACTION-SHAPED surface may carry, the five cases of Filament v5's
 * `Filament\Support\Enums\Size` verified at v5.8.1 (`2a8d99a`).
 *
 * This is a SECOND size vocabulary and that is v5's own factoring rather than
 * drift. v5 carries three: `TextSize` (four cases, driving six display surfaces
 * — TextColumn, ImageColumn, `Text`, `UnorderedList`, ImageEntry, TextEntry),
 * `Size` (five, typing `size` at `actions/src/Concerns/HasSize.php:10,21` and
 * `badgeSize` at `support/src/View/Concerns/CanGenerateButtonHtml.php:33,67`),
 * and `IconSize` (six, adding `2xl`, typing `iconSize` at
 * `support/src/Concerns/HasIconSize.php:10,12`). The thing this project refuses
 * is a vocabulary INVENTED for one surface; porting one v5 already has is not
 * that.
 *
 * ADR-0078 typed three action props on `TextSize`, which is the display
 * vocabulary, and the tenth election's verdict 1 corrects that: those three
 * move here. `TextSize` is not touched and stays at exact parity with the v5
 * enum it is named after, which its own docblock has recorded since ADR-0049.
 *
 * WHAT THIS DOES NOT CLOSE, stated rather than smoothed: `size` and `badgeSize`
 * reach exact v5 parity here, and `iconSize` does not. v5 types it on the
 * six-case `IconSize`, so it is one step short rather than the two it was
 * short of on `TextSize`. Porting `IconSize` is FILED, not absorbed: it is a
 * third vocabulary and it wants its own decision about which surfaces carry it.
 */
enum Size: string
{
    case ExtraSmall = 'xs';
    case Small = 'sm';
    case Medium = 'md';
    case Large = 'lg';
    case ExtraLarge = 'xl';
}
