<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Enums\Alignment;

/**
 * A bare image anywhere in a schema (ADR-0086): v5's `Image` prime.
 *
 * THE ENTRY-SIDE `HasImageDisplay` IS NOT THE SEAM FOR THIS, and the gap read
 * corrected itself on exactly that point: that concern serializes a RECORD
 * CELL as an image (a stacked avatar column, a circular thumbnail keyed on a
 * row), and this node has no record. What it shares with the entry side is the
 * size vocabulary and nothing else.
 *
 * BOTH THE URL AND THE ALT TEXT ARE REQUIRED, as in v5, whose constructor
 * takes both. An image with no alt is either decoration that should not be a
 * node or content a screen reader cannot reach; `alt('')` is the explicit way
 * to say the first, and it stays the author's statement rather than a default.
 */
final class Image extends Component
{
    public static function make(?string $url = null, ?string $alt = null): static
    {
        if ($url === null || $alt === null) {
            throw new InvalidArgumentException('An image node needs a url and alt text; pass alt: "" to declare it decorative.');
        }

        $node = self::instantiate();

        $node->url($url)->alt($alt);
        $node->configure();

        return $node;
    }

    public function url(string|Closure $url): static
    {
        return $this->prop('url', $url);
    }

    public function alt(string|Closure $alt): static
    {
        return $this->prop('alt', $alt);
    }

    /** A CSS length, as in v5, which passes the value straight to a style. */
    public function imageWidth(int|string|Closure $width): static
    {
        return $this->prop('imageWidth', is_int($width) ? "{$width}px" : $width);
    }

    public function imageHeight(int|string|Closure $height): static
    {
        return $this->prop('imageHeight', is_int($height) ? "{$height}px" : $height);
    }

    /** Both dimensions at once, v5's `imageSize()`. */
    public function imageSize(int|string|Closure $size): static
    {
        return $this->imageWidth($size)->imageHeight($size);
    }

    /** Where the image sits in its own row. `start` is the default and omitted. */
    public function alignment(Alignment|string $alignment): static
    {
        $value = $alignment instanceof Alignment
            ? $alignment
            : (Alignment::tryFrom($alignment) ?? throw new InvalidArgumentException(sprintf(
                'The alignment must be one of %s, got "%s".',
                implode(', ', array_map(static fn (Alignment $case): string => $case->value, Alignment::cases())),
                $alignment,
            )));

        return $this->propUnless('alignment', $value->value, Alignment::Start->value);
    }

    public function tooltip(string|Closure $tooltip): static
    {
        return $this->prop('tooltip', $tooltip);
    }

    protected function type(): string
    {
        return 'image';
    }
}
