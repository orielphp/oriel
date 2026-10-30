<?php

declare(strict_types=1);

namespace Oriel\Oriel\RichContent;

/**
 * The one reading of "a colour a rich-content span may carry", shared by the palette's
 * construction guard, the display door's resolution and the attribute belt, so the three cannot
 * disagree about what survives.
 *
 * v5's `Str::sanitizeCssColor()` is the model: a hex, a bare keyword (CSS's longest is twenty
 * letters), or a functional notation. The functional form is tightened here. v5 allows anything
 * inside the parentheses but `( ) ; : " '`, which admits a brace, a backslash escape and a comment
 * opener, and the value is written into a `style` attribute where a stray one is parsed by a CSS
 * tokenizer rather than by this class. The arguments here are the characters a colour's numbers,
 * units and separators are made of, and nothing else.
 */
final class CssColor
{
    /** The functional notations v5 accepts, whose arguments are numbers. */
    private const string FUNCTIONAL = '/^(?:rgb|rgba|hsl|hsla|hwb|lab|lch|oklab|oklch|color)\([0-9a-z.%\/ ,+-]*\)$/iD';

    /** The colour, trimmed, or null when it is not one this belt will carry. */
    public static function sanitize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $color = trim($value);

        if ($color === '' || strlen($color) > 100) {
            return null;
        }

        $valid = preg_match('/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/iD', $color) === 1
            || preg_match('/^[a-z]{1,20}$/iD', $color) === 1
            || preg_match(self::FUNCTIONAL, $color) === 1;

        return $valid ? $color : null;
    }
}
