<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;
use InvalidArgumentException;

/**
 * v5's `extraInputAttributes()`: the RAW bag of ADR-0085 for the control the field draws, where
 * `extraFieldWrapperAttributes()` reaches the frame around it. Only the field types v5 gives the
 * setter use this concern, and `Field` serializes the bag for any that carry one.
 *
 * What "the control" is differs per field, because each adapter owns its own element: a text input
 * is an `<input>`, a checkbox is reka's `<button role="checkbox">`. The author's key wins over the
 * adapter's own, so an `id` or an `aria-describedby` in the bag can sever the label or the error
 * from the control, which no checker can see.
 */
trait HasExtraInputAttributes
{
    /**
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraInputAttributes(array|Closure $attributes, bool $merge = false): static
    {
        return $this->pushExtraAttributes('input', $attributes, $merge);
    }

    /**
     * For a picker whose calendar or unit fields replace the native input: the bag would reach
     * nothing, so it is refused rather than dropped.
     *
     * @param  array<string, mixed>  $props  the resolved props, which carry `native` only when false
     */
    protected function refuseInputBagUnlessNative(array $props, string $because): void
    {
        if (($props['native'] ?? true) !== false || ! $this->hasExtraAttributeSlot('input')) {
            return;
        }

        throw new InvalidArgumentException($because);
    }
}
