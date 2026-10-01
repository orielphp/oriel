<?php

declare(strict_types=1);

namespace Oriel\Oriel\RichContent;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * One entry of a rich editor's text colour palette: a label the picker shows, the colour applied
 * in light mode and the one applied in dark mode. v5's name, `make()` signature and
 * `getDefaults()`.
 *
 * Unlike v5's, a colour that is not one the belt would carry is refused here, at construction,
 * because the display door would drop it (`CssColor`) and a palette entry that paints nothing is a
 * defect found by a reader instead of by the author.
 */
final readonly class TextColor
{
    private string $color;

    private string $darkColor;

    public function __construct(
        private string $label,
        string $color,
        ?string $darkColor = null,
    ) {
        if (trim($label) === '') {
            throw new InvalidArgumentException('A text colour needs a label for the picker to show.');
        }

        $this->color = CssColor::sanitize($color)
            ?? throw new InvalidArgumentException(sprintf('Text colour "%s" is not a colour the rich content belt carries: a hex, a keyword, or rgb, hsl, hwb, lab, lch, oklab, oklch or color with numeric arguments.', $label));

        $this->darkColor = $darkColor === null
            ? $this->color
            : (CssColor::sanitize($darkColor)
                ?? throw new InvalidArgumentException(sprintf('The dark mode shade of text colour "%s" is not a colour the rich content belt carries.', $label)));
    }

    public static function make(string $label, string $color, ?string $darkColor = null): self
    {
        return new self($label, $color, $darkColor);
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getColor(): string
    {
        return $this->color;
    }

    public function getDarkColor(): string
    {
        return $this->darkColor;
    }

    /**
     * A palette as a author writes it, v5's two forms, as `name => TextColor`. A TextColor is keyed
     * by the name the editor stores in `data-color`; a string value is a label keyed by the colour
     * itself, which is then its own stored name. Every key must be a name or a colour the
     * attribute belt carries, so a palette entry the display door would drop cannot be declared.
     *
     * @param  array<array-key, mixed>  $colors
     * @return array<string, self>
     */
    public static function normalize(array $colors, string $owner): array
    {
        $palette = [];

        foreach ($colors as $key => $value) {
            $name = (string) $key;

            if (! self::isStorableName($name)) {
                throw new InvalidArgumentException(sprintf('%s: the text colour key "%s" is neither a lower case name of up to 32 letters, digits, dashes and underscores nor a colour, so the stored value would be dropped on display.', $owner, $name));
            }

            if ($value instanceof self) {
                $palette[$name] = $value;

                continue;
            }

            if (! is_string($value)) {
                throw new InvalidArgumentException(sprintf('%s: the text colour "%s" must be a TextColor or a label, not %s.', $owner, $name, get_debug_type($value)));
            }

            try {
                $palette[$name] = new self($value, $name);
            } catch (InvalidArgumentException $exception) {
                throw new InvalidArgumentException($owner.': '.$exception->getMessage(), previous: $exception);
            }
        }

        return $palette;
    }

    /** What `data-color` may hold: a palette name, or a colour. */
    public static function isStorableName(string $name): bool
    {
        return preg_match('/^[a-z][a-z0-9_-]{0,31}$/D', $name) === 1 || CssColor::sanitize($name) === $name;
    }

    /**
     * v5's default palette: Tailwind's, the 600 shade in light mode and the 400 in dark mode,
     * keyed by the name the editor stores. Values are v5.9.0's own.
     *
     * @return array<string, self>
     */
    public static function getDefaults(): array
    {
        $palette = [];

        foreach (self::SHADES as $name => [$light, $dark]) {
            $palette[$name] = new self(Str::ucfirst($name), $light, $dark);
        }

        return $palette;
    }

    /** @var array<string, array{string, string}> */
    private const array SHADES = [
        'slate' => ['oklch(0.446 0.043 257.281)', 'oklch(0.704 0.04 256.788)'],
        'gray' => ['oklch(0.446 0.03 256.802)', 'oklch(0.707 0.022 261.325)'],
        'zinc' => ['oklch(0.442 0.017 285.786)', 'oklch(0.705 0.015 286.067)'],
        'neutral' => ['oklch(0.439 0 0)', 'oklch(0.708 0 0)'],
        'stone' => ['oklch(0.444 0.011 73.639)', 'oklch(0.709 0.01 56.259)'],
        'mauve' => ['oklch(0.435 0.029 321.78)', 'oklch(0.711 0.019 323.02)'],
        'olive' => ['oklch(0.466 0.025 107.3)', 'oklch(0.737 0.021 106.9)'],
        'mist' => ['oklch(0.45 0.017 213.2)', 'oklch(0.723 0.014 214.4)'],
        'taupe' => ['oklch(0.438 0.017 39.3)', 'oklch(0.714 0.014 41.2)'],
        'red' => ['oklch(0.577 0.245 27.325)', 'oklch(0.704 0.191 22.216)'],
        'orange' => ['oklch(0.646 0.222 41.116)', 'oklch(0.75 0.183 55.934)'],
        'amber' => ['oklch(0.666 0.179 58.318)', 'oklch(0.828 0.189 84.429)'],
        'yellow' => ['oklch(0.681 0.162 75.834)', 'oklch(0.852 0.199 91.936)'],
        'lime' => ['oklch(0.648 0.2 131.684)', 'oklch(0.841 0.238 128.85)'],
        'green' => ['oklch(0.627 0.194 149.214)', 'oklch(0.792 0.209 151.711)'],
        'emerald' => ['oklch(0.596 0.145 163.225)', 'oklch(0.765 0.177 163.223)'],
        'teal' => ['oklch(0.6 0.118 184.704)', 'oklch(0.777 0.152 181.912)'],
        'cyan' => ['oklch(0.609 0.126 221.723)', 'oklch(0.789 0.154 211.53)'],
        'sky' => ['oklch(0.588 0.158 241.966)', 'oklch(0.746 0.16 232.661)'],
        'blue' => ['oklch(0.546 0.245 262.881)', 'oklch(0.707 0.165 254.624)'],
        'indigo' => ['oklch(0.511 0.262 276.966)', 'oklch(0.673 0.182 276.935)'],
        'violet' => ['oklch(0.541 0.281 293.009)', 'oklch(0.702 0.183 293.541)'],
        'purple' => ['oklch(0.558 0.288 302.321)', 'oklch(0.714 0.203 305.504)'],
        'fuchsia' => ['oklch(0.591 0.293 322.896)', 'oklch(0.74 0.238 322.16)'],
        'pink' => ['oklch(0.592 0.249 0.584)', 'oklch(0.718 0.202 349.761)'],
        'rose' => ['oklch(0.586 0.253 17.585)', 'oklch(0.712 0.194 13.428)'],
    ];
}
