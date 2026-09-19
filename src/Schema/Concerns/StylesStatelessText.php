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
 * The type tuners on a STATELESS text node (ADR-0086), completing v5's `Text`
 * on Oriel's own.
 *
 * WHY THIS IS NOT `Display\StylesDisplayText` PLUS `Display\HasTextIcon`, which
 * is what the parity row's "already written, just not mixed in" implies. Those
 * two are RECORD-SHAPED: every setter accepts a per-record closure, they expose
 * `textStyleCellDecoration()`/`textIconCellDecoration()` so a table cell can
 * resolve a different weight or icon per row, and they are consumed by columns
 * and entries. A stateless Text has no record and no cell, so every one of
 * those seams would be inert on it. What transfers is the VOCABULARY — the same
 * enums, the same wire keys, the same renderer classes — which is what makes
 * this small.
 *
 * ONE MEMBER IS NOT PORTED, AND v5 IS WHY. `Display\HasTextIcon` carries
 * `iconColor()`, and v5's `Text` does NOT: it uses `HasIcon`,
 * `HasIconPosition` and `HasIconSize` and no `HasIconColor` (counted at
 * v5.8.2, `7f52d19`). The parity row's residue list named `iconColor()` as
 * missing from Oriel's standalone node, which overstated v5 rather than
 * understating Oriel. Adding it would put a member on Oriel's Text that
 * upstream has not got.
 */
trait StylesStatelessText
{
    /**
     * A Filament color name from the shared vocabulary (ADR-0008, ADR-0010).
     * In text context it maps to a foreground utility (gray to muted, danger
     * to destructive, and so on). "primary" is the default, which leaves the
     * colour inherited, so it is omitted, the same canonical rule Badge and
     * Action use. Filament precedent: TextEntry->color().
     */
    public function color(string $color): static
    {
        return $this->propUnless('color', $color, 'primary');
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
     * What the reader is told after a copy. Implies copyable() for the same
     * reason collapsed() implies collapsible(): a message about a copy nobody
     * can make is inert config.
     */
    public function copyMessage(string|Closure $message): static
    {
        return $this->copyable()->prop('copyMessage', $message);
    }

    /**
     * Resolves an enum case or its wire string to the string the wire carries.
     * Every vocabulary here is string-backed, so the casts are documentation
     * of that rather than coercion: `BackedEnum::$value` is `int|string` to
     * the type system and a string in every one of these.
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
