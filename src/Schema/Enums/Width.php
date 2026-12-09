<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Enums;

/**
 * A bounded width vocabulary under v5's Width member names. The case value is the size token on
 * the wire, mapped to the renderer's max-width scale. Shared by a modal's `modal.width` and a
 * table's `filtersFormWidth`, which refuses the two ends of the scale (see
 * `HasFilterLayout::filtersFormWidth()`). `Full` is no limit: a page's content width, or a simple
 * page's card, at the full width of its container.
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
    case Full = 'full';
    case Screen = 'screen';

    /**
     * The width a picker menu takes from its column count, as v5 derives it: the largest count of
     * a breakpoint map decides, and a count outside 2 to 6 derives nothing.
     *
     * @param  int|non-empty-array<string, int>|null  $columns
     */
    public static function forPickerColumns(int|array|null $columns): ?self
    {
        if ($columns === null) {
            return null;
        }

        return match (is_int($columns) ? $columns : max($columns)) {
            2 => self::Medium,
            3 => self::TwoExtraLarge,
            4 => self::FourExtraLarge,
            5 => self::SixExtraLarge,
            6 => self::SevenExtraLarge,
            default => null,
        };
    }
}
