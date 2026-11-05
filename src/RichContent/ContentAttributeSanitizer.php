<?php

declare(strict_types=1);

namespace Oriel\Oriel\RichContent;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * The third belt of the rich-content trust statement: every attribute the tail tools write is a
 * value the stylesheet or the browser can act on, so each is allowed on one element and filtered
 * to the shape the editor emits. An attribute reaches the page only through this class or
 * through Symfony's own list.
 *
 * - `style` on a `span`: exactly `--color: <colour>; --dark-color: <colour>`, with at most the one
 *   trailing semicolon Tiptap writes, which is v5's colour span minus every other declaration. A
 *   custom property paints nothing until the stylesheet's `.oriel-color` rule reads it, so what
 *   this admits is a colour and no layout, no `url()`, no `position`. Anywhere else `style` stays
 *   refused.
 * - `data-color` on a `span`: a name or a colour, the two things a stored colour is.
 * - `data-cols`, `data-col-span` and `data-from-breakpoint` on a `div`: the grid's column count,
 *   a column's span and the breakpoint it collapses to, each from a closed set the stylesheet
 *   defines a rule for.
 * - `data-type` on a `div`: exactly `detailsContent`. A merge tag's `data-type` on a `span` never
 *   passes, because resolution replaced the span before this ran.
 * - `width` and `height` on an `img`: a plain positive number up to 10,000. Symfony's list already
 *   allowed these on every element with no check of the value; narrowed on the one element a
 *   resize writes them to, so `width="100000"` cannot paint a page-covering image.
 * - `alt` on an `img`: cut to v5's 1,000 characters. It is reader text and stays text: the
 *   serializer escapes it.
 */
final readonly class ContentAttributeSanitizer implements AttributeSanitizerInterface
{
    /** Where the grid's `data-from-breakpoint` may point, v5's six. */
    public const array BREAKPOINTS = ['default', 'sm', 'md', 'lg', 'xl', '2xl'];

    /** v5's cap on an image's alt. */
    public const int MAX_ALT_LENGTH = 1000;

    public const int MAX_DIMENSION = 10_000;

    public const int MAX_GRID_TRACKS = 12;

    /** @return list<string> */
    #[\Override]
    public function getSupportedElements(): array
    {
        return ['span', 'div', 'img'];
    }

    /** @return list<string> */
    #[\Override]
    public function getSupportedAttributes(): array
    {
        return ['style', 'data-color', 'data-cols', 'data-from-breakpoint', 'data-col-span', 'data-type', 'width', 'height', 'alt'];
    }

    /**
     * The value to keep, or null to drop the attribute. An attribute on an element this class does
     * not name for it is dropped, so allowing one in the config can never widen where it lands.
     */
    #[\Override]
    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        return match ([$element, $attribute]) {
            ['span', 'style'] => self::colorStyle($value),
            ['span', 'data-color'] => self::colorName($value),
            ['div', 'data-cols'], ['div', 'data-col-span'] => self::track($value),
            ['div', 'data-from-breakpoint'] => in_array($value, self::BREAKPOINTS, true) ? $value : null,
            ['div', 'data-type'] => $value === 'detailsContent' ? $value : null,
            ['img', 'width'], ['img', 'height'] => self::dimension($value),
            ['img', 'alt'] => mb_substr($value, 0, self::MAX_ALT_LENGTH),
            default => $this->unscoped($element, $attribute, $value),
        };
    }

    /**
     * Attributes of this class's list that Symfony allows elsewhere by its own rules (`width`,
     * `height`, `alt`) pass through untouched on the elements this class does not narrow; every
     * other one has no business on any other element.
     */
    private function unscoped(string $element, string $attribute, string $value): ?string
    {
        return in_array($attribute, ['width', 'height', 'alt'], true) ? $value : null;
    }

    /** The exact pair of custom properties, in order, or nothing. */
    private static function colorStyle(string $value): ?string
    {
        // One optional trailing semicolon: Tiptap's own merge writes it after the second property,
        // so the editor's stored style is this shape and nothing wider.
        if (preg_match('/^--color: ([^;]+); --dark-color: ([^;]+);?$/D', $value, $parts) !== 1) {
            return null;
        }

        $light = CssColor::sanitize($parts[1]);
        $dark = CssColor::sanitize($parts[2]);

        // Compared against the trimmed colour, so `--color:  #fff` with an extra space is refused
        // as a shape and not quietly normalised into one.
        return $light === $parts[1] && $dark === $parts[2] ? $value : null;
    }

    /** A palette name the editor writes, or a colour. */
    private static function colorName(string $value): ?string
    {
        return TextColor::isStorableName($value) ? $value : null;
    }

    /** One to twelve, as plain digits. */
    private static function track(string $value): ?string
    {
        if (preg_match('/^[1-9][0-9]?$/D', $value) !== 1) {
            return null;
        }

        return (int) $value <= self::MAX_GRID_TRACKS ? $value : null;
    }

    /** A positive number, with an optional decimal part, no larger than the cap. */
    private static function dimension(string $value): ?string
    {
        if (preg_match('/^(?:0|[1-9][0-9]{0,4})(?:\.[0-9]{1,3})?$/D', $value) !== 1) {
            return null;
        }

        $number = (float) $value;

        return $number > 0 && $number <= self::MAX_DIMENSION ? $value : null;
    }
}
