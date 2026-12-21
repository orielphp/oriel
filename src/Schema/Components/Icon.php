<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanReceiveExtraAttributes;
use Oriel\Oriel\Schema\Enums\IconSize;

/**
 * A bare icon an author places, not a record-bound IconEntry. Unlike icons beside text, it has no
 * words next to it, so label() names it; an unlabelled one is treated as decoration and hidden.
 */
final class Icon extends Component
{
    use CanReceiveExtraAttributes;

    #[\Override]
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

    public function color(string|Closure $color): static
    {
        return $this->prop('color', $color);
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

    /** Without one the icon is hidden as decoration. */
    public function label(string|Closure $label): static
    {
        return $this->prop('label', $label);
    }

    public function tooltip(string|Closure $tooltip): static
    {
        return $this->prop('tooltip', $tooltip);
    }

    #[\Override]
    protected function type(): string
    {
        return 'icon';
    }
}
