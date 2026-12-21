<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanReceiveExtraAttributes;
use Oriel\Oriel\Schema\Enums\Alignment;

/**
 * No record, unlike HasImageDisplay. Url and alt are required, as in v5; `alt('')` marks decoration
 * explicitly.
 */
final class Image extends Component
{
    use CanReceiveExtraAttributes;

    #[\Override]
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

    /** A CSS length, as in v5. */
    public function imageWidth(int|string|Closure $width): static
    {
        return $this->prop('imageWidth', is_int($width) ? "{$width}px" : $width);
    }

    public function imageHeight(int|string|Closure $height): static
    {
        return $this->prop('imageHeight', is_int($height) ? "{$height}px" : $height);
    }

    public function imageSize(int|string|Closure $size): static
    {
        return $this->imageWidth($size)->imageHeight($size);
    }

    /** `start` is the default and omitted. */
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

    #[\Override]
    protected function type(): string
    {
        return 'image';
    }
}
