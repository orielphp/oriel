<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use InvalidArgumentException;

/**
 * No rendered control: the value rides, dehydrates and validates like any field, but no wrapper is
 * drawn. label() and helperText() are refused, where v5 accepts them and draws nothing.
 */
final class Hidden extends Field
{
    /** The value the field submits; an empty string is omitted. */
    public function default(string|int|float|bool|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, '');
    }

    /** Fill: any scalar. */
    protected function fillDefault(mixed $value): void
    {
        if (is_string($value) || is_int($value) || is_float($value) || is_bool($value)) {
            $this->default($value);
        }
    }

    protected function drawsInlineLabel(): bool
    {
        return false;
    }

    public function label(string|Closure $label): static
    {
        throw new InvalidArgumentException('Hidden renders no control at all, so label() would never be drawn. Remove the call, or use a visible field if the value needs a label.');
    }

    public function helperText(string|Closure $helperText): static
    {
        throw new InvalidArgumentException('Hidden renders no control at all, so helperText() would never be drawn. Remove the call, or use a visible field if the value needs guidance text.');
    }

    protected function type(): string
    {
        return 'hidden';
    }
}
