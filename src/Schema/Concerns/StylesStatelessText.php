<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use BackedEnum;
use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Enums\FontFamily;
use Oriel\Oriel\Schema\Enums\FontWeight;
use Oriel\Oriel\Schema\Enums\IconPosition;
use Oriel\Oriel\Schema\Enums\IconSize;
use Oriel\Oriel\Schema\Enums\TextSize;

/**
 * The type tuners on a stateless text node, completing v5's `Text`.
 *
 * Not `Display\StylesDisplayText` plus `Display\HasTextIcon`: those are record-shaped, with
 * per-record closures and table cell decorations, and a stateless Text has no record or cell. What
 * transfers is the vocabulary: the same enums, wire keys and renderer classes.
 *
 * `iconColor()` is not here because v5's `Text` has none: it uses `HasIcon`, `HasIconPosition` and
 * `HasIconSize`, not `HasIconColor`.
 */
trait StylesStatelessText
{
    /**
     * A color name from the shared vocabulary, mapped in text context to a foreground utility
     * (gray to muted, danger to destructive, and so on). "primary" is the default and leaves the
     * colour inherited, so it is omitted, as on Badge and Action. v5 precedent:
     * TextEntry->color().
     */
    public function color(string|Closure $color): static
    {
        return $this->propUnlessResolved('color', $color, 'primary');
    }

    /** The font weight, v5's `weight()`. Accepts the enum or its wire string. */
    public function weight(FontWeight|string $weight): static
    {
        return $this->prop('weight', self::enumValue(FontWeight::class, $weight, 'font weight'));
    }

    /** The type size, v5's `size()`. `md` is the base size and is omitted. */
    public function size(TextSize|string $size): static
    {
        return $this->propUnless('size', self::enumValue(TextSize::class, $size, 'text size'), TextSize::Medium->value);
    }

    /** The type family, v5's `fontFamily()`. `sans` is inherited and omitted. */
    public function fontFamily(FontFamily|string $family): static
    {
        return $this->propUnless('fontFamily', self::enumValue(FontFamily::class, $family, 'font family'), FontFamily::Sans->value);
    }

    /** A decorative icon beside the text, named from the curated registry. */
    public function icon(string|Closure $icon): static
    {
        return $this->prop('icon', $icon);
    }

    /** Which side the icon sits on. `before` is the default and is omitted. */
    public function iconPosition(IconPosition|string $position): static
    {
        return $this->propUnless('iconPosition', self::enumValue(IconPosition::class, $position, 'icon position'), IconPosition::Before->value);
    }

    /** The icon's own size, independent of the text's. */
    public function iconSize(IconSize|string $size): static
    {
        return $this->prop('iconSize', self::enumValue(IconSize::class, $size, 'icon size'));
    }

    /** A tooltip on hover and on focus. */
    public function tooltip(string|Closure $tooltip): static
    {
        return $this->prop('tooltip', $tooltip);
    }

    /** Offers the text for copying to the clipboard. */
    public function copyable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('copyable', $condition, false);
    }

    /**
     * What the reader is told after a copy. Implies copyable(), as collapsed() implies
     * collapsible(): a message about a copy nobody can make is inert. A copyable() already
     * declared, a closure included, stays.
     */
    public function copyMessage(string|Closure $message): static
    {
        return ($this->hasProp('copyable') ? $this : $this->copyable())->prop('copyMessage', $message);
    }

    /**
     * Resolves an enum case or its wire string to the string the wire carries. Every vocabulary
     * here is string-backed, so the casts only narrow `BackedEnum::$value`'s `int|string` for the
     * type system.
     *
     * @param  class-string<BackedEnum>  $enum
     */
    private static function enumValue(string $enum, BackedEnum|string $value, string $label): string
    {
        if ($value instanceof $enum) {
            return (string) $value->value;
        }

        if ($value instanceof BackedEnum) {
            throw new InvalidArgumentException(sprintf('The %s must be a %s case or its string value.', $label, $enum));
        }

        $case = $enum::tryFrom($value);

        if ($case === null) {
            throw new InvalidArgumentException(sprintf(
                'The %s must be one of %s, got "%s".',
                $label,
                implode(', ', array_map(static fn (BackedEnum $c): string => (string) $c->value, $enum::cases())),
                $value,
            ));
        }

        return (string) $case->value;
    }
}
