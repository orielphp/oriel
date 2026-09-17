<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use InvalidArgumentException;

/**
 * The bounded dropdown placement vocabulary (ADR-0082), the sibling of
 * FlexVocabulary and GridVocabulary and bounded for the same reason: the
 * renderer resolves each half through a literal prop the vendored panel
 * accepts, so a value with no counterpart has nothing to become.
 *
 * WHY IT SPLITS AT ALL. v5 carries ONE Floating-UI placement string
 * (`bottom-end`, `top`, `left-start`) because that is what its Alpine anchor
 * plugin takes. The vendored dropdown takes a `side` and an `align`
 * separately, so the token has to come apart somewhere; it comes apart on the
 * SERVER, so that an unknown value is a construction-time error with the
 * author's own spelling in the message rather than a silent no-op in a browser.
 *
 * The two vocabularies are the same set. v5's plugin admits the four sides,
 * each optionally suffixed `-start` or `-end`, and a bare side centres; reka
 * calls the bare case `center`. So every v5 placement maps, and nothing maps
 * that v5 would refuse.
 */
final class DropdownVocabulary
{
    /** The side of the trigger the menu opens on. */
    public const array SIDES = ['top', 'right', 'bottom', 'left'];

    /** How the menu lines up along that side. */
    public const array ALIGNMENTS = ['start', 'center', 'end'];

    /**
     * Splits a v5 placement token into the side and alignment the vendored
     * panel takes. A bare side centres, which is both v5's meaning and reka's
     * own default.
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
