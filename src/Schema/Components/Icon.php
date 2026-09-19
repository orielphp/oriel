<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Enums\IconSize;

/**
 * A bare icon anywhere in a schema (ADR-0086): v5's `Icon` prime.
 *
 * THIS IS NOT `IconEntry`, and the difference is the row this closes. An
 * IconEntry is record-bound: it serializes a record's cell as an icon and
 * lives in an infolist. This one is stateless chrome an author places, and it
 * carries no state path at all.
 *
 * THE ICON IS NOT DECORATIVE HERE, which inverts the rule every other icon in
 * Oriel follows. Elsewhere an icon sits beside words that already say what it
 * means, so it is `aria-hidden`. A bare Icon prime has no words beside it, so
 * an unlabelled one would be invisible to a screen reader — the same asymmetry
 * `Display\HasIconDisplay` already records against `HasTextIcon`. `label()` is
 * therefore how a meaningful icon is named, and an unlabelled one stays hidden
 * on the reading that an author who names nothing meant decoration.
 */
final class Icon extends Component
{
    public static function make(?string $icon = null): static
    {
        if ($icon === null) {
            throw new InvalidArgumentException('An icon node needs an icon name from the curated registry.');
        }

        $node = self::instantiate();

        $node->icon($icon);
        $node->configure();

        return $node;
    }

    public function icon(string|Closure $icon): static
    {
        return $this->prop('icon', $icon);
    }

    /** Colours the icon from the shared vocabulary (ADR-0008, ADR-0010). */
    public function color(string|Closure $color): static
    {
        return $this->propUnlessResolved('color', $color, 'primary');
    }

    public function size(IconSize|string $size): static
    {
        $value = $size instanceof IconSize
            ? $size
            : (IconSize::tryFrom($size) ?? throw new InvalidArgumentException(sprintf(
                'The icon size must be one of %s, got "%s".',
                implode(', ', array_map(static fn (IconSize $case): string => $case->value, IconSize::cases())),
                $size,
            )));

        return $this->prop('size', $value->value);
    }

    /**
     * Names the icon for a screen reader. An icon WITHOUT one is hidden, so
     * this is the difference between an icon that means something and one that
     * decorates something.
     */
    public function label(string|Closure $label): static
    {
        return $this->prop('label', $label);
    }

    public function tooltip(string|Closure $tooltip): static
    {
        return $this->prop('tooltip', $tooltip);
    }

    protected function type(): string
    {
        return 'icon';
    }
}
