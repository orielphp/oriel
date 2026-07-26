<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use InvalidArgumentException;

/**
 * The bounded Flex alignment vocabulary (ADR-0032 F1), the sibling of
 * GridVocabulary and bounded for the same reason: the renderer maps each value
 * through a literal Tailwind class table, so a value with no table row has no
 * class to become.
 *
 * Filament shares one Alignment enum across text and flex contexts, so its
 * case list is wider than a flex container can use. Oriel accepts the four
 * cases that map onto a main-axis distribution, normalises Filament's two
 * writing-direction aliases onto them, and rejects the one case that is purely
 * a text treatment.
 */
final class FlexVocabulary
{
    /** The canonical main-axis values, each mapping to one justify-* class. */
    public const array ALIGNMENTS = ['start', 'center', 'end', 'between'];

    /** The cross-axis values, each mapping to one items-* class. */
    public const array VERTICAL_ALIGNMENTS = ['start', 'center', 'end'];

    /**
     * The vertical rhythm tiers a table layout Stack accepts (ADR-0034 L1),
     * matching Filament v5's fi-gap-sm / fi-gap-md / fi-gap-lg. Bounded for the
     * same reason as everything else in this class: the renderer resolves each
     * tier through a literal class table, and v5's own passthrough of a fourth
     * value emits a class name nothing defines.
     */
    public const array SPACES = [1, 2, 3];

    /**
     * Filament's Alignment::Left and Alignment::Right, folded onto the logical
     * cases so both authorings serialize identically (ADR-0002). Tailwind's
     * justify-start and justify-end are already logical properties, so in a
     * left-to-right document these are the same rendering, and in a
     * right-to-left one the logical name is the correct one.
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
        // The same two writing-direction aliases the main axis folds, for the
        // same reason: Filament's one Alignment enum reaches both axes, so an
        // author may legitimately write alignLeft() on a stack, and both
        // authorings must serialize identically (ADR-0002).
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
