<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use InvalidArgumentException;

/**
 * The bounded Flex alignment vocabulary, bounded like GridVocabulary: the renderer maps each value
 * through a literal Tailwind class table. v5 shares one Alignment enum across text and flex, so
 * Oriel accepts the four cases that map onto a main-axis distribution, folds v5's two
 * writing-direction aliases onto them, and rejects the one case that is purely a text treatment.
 */
final class FlexVocabulary
{
    /** The canonical main-axis values, each mapping to one justify-* class. */
    public const array ALIGNMENTS = ['start', 'center', 'end', 'between'];

    /** The cross-axis values, each mapping to one items-* class. */
    public const array VERTICAL_ALIGNMENTS = ['start', 'center', 'end'];

    /**
     * The vertical rhythm tiers a table layout Stack accepts, v5's fi-gap-sm, md and lg. Bounded
     * because the renderer resolves each tier through a literal class table; v5 passes a fourth
     * value through as a class nothing defines.
     */
    public const array SPACES = [1, 2, 3];

    /**
     * v5's Alignment::Left and Alignment::Right, folded onto the logical cases so both authorings
     * serialize identically. Tailwind's justify-start and justify-end are logical properties, so
     * left-to-right renders the same and right-to-left gets the correct side.
     */
    private const array ALIASES = ['left' => 'start', 'right' => 'end'];

    public static function normalizeAlignment(string $alignment): string
    {
        $canonical = self::ALIASES[$alignment] ?? $alignment;

        if ($alignment === 'justify') {
            throw new InvalidArgumentException(sprintf(
                'A flex alignment cannot be "justify", which is a text treatment rather than a main-axis distribution; expected one of %s.',
                implode(', ', self::ALIGNMENTS),
            ));
        }

        if (! in_array($canonical, self::ALIGNMENTS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown flex alignment "%s"; expected one of %s.',
                $alignment,
                implode(', ', self::ALIGNMENTS),
            ));
        }

        return $canonical;
    }

    public static function normalizeVerticalAlignment(string $alignment): string
    {
        // The same aliases fold on the cross axis: v5's one Alignment enum reaches both axes, so
        // alignLeft() on a stack is legitimate.
        $canonical = self::ALIASES[$alignment] ?? $alignment;

        if (! in_array($canonical, self::VERTICAL_ALIGNMENTS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown flex vertical alignment "%s"; expected one of %s.',
                $alignment,
                implode(', ', self::VERTICAL_ALIGNMENTS),
            ));
        }

        return $canonical;
    }

    /**
     * @phpstan-assert 1|2|3 $space
     */
    public static function normalizeSpace(int $space): int
    {
        if (! in_array($space, self::SPACES, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown stack space "%d"; expected one of %s.',
                $space,
                implode(', ', array_map(static fn (int $tier): string => (string) $tier, self::SPACES)),
            ));
        }

        return $space;
    }
}
