<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use InvalidArgumentException;

/**
 * The bounded dropdown placement vocabulary, bounded like FlexVocabulary and GridVocabulary: the
 * renderer resolves each half through a literal prop the vendored panel accepts.
 *
 * v5 carries one Floating UI placement string (`bottom-end`, `top`, `left-start`) because its
 * Alpine anchor plugin takes one; the vendored dropdown takes a `side` and an `align`. The token
 * is split on the server, so an unknown value is a construction-time error quoting the author's
 * spelling rather than a silent no-op in the browser.
 *
 * The sets match: v5 admits the four sides, each optionally suffixed `-start` or `-end`, and a
 * bare side centres, which reka calls `center`.
 */
final class DropdownVocabulary
{
    /** The side of the trigger the menu opens on. */
    public const array SIDES = ['top', 'right', 'bottom', 'left'];

    /** How the menu lines up along that side. */
    public const array ALIGNMENTS = ['start', 'center', 'end'];

    /**
     * Splits a v5 placement token into the side and alignment the vendored panel takes. A bare
     * side centres, v5's meaning and reka's default.
     *
     * @return array{0: string, 1: string}
     */
    public static function normalizePlacement(string $placement): array
    {
        $parts = explode('-', $placement, 2);
        $side = $parts[0];
        $align = $parts[1] ?? 'center';

        if (! in_array($side, self::SIDES, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown dropdown placement "%s"; its side must be one of %s.',
                $placement,
                implode(', ', self::SIDES),
            ));
        }

        if (! in_array($align, self::ALIGNMENTS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown dropdown placement "%s"; its alignment must be one of %s, or omitted to centre it.',
                $placement,
                implode(', ', self::ALIGNMENTS),
            ));
        }

        return [$side, $align];
    }
}
