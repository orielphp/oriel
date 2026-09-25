<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;

/**
 * A compound field's item count bounds, v5's CanLimitItemsLength ("items" on a Repeater, "blocks"
 * on a Builder).
 */
trait CanLimitItemsLength
{
    /** A client affordance; the FormRequest enforces it. */
    public function minItems(int|Closure $count): static
    {
        return $this->prop('minItems', $count);
    }

    /** Blocks across all types, on a Builder. A client affordance; the FormRequest enforces it. */
    public function maxItems(int|Closure $count): static
    {
        return $this->prop('maxItems', $count);
    }

    /**
     * An item owner's key is an array, bounded by minItems()/maxItems() where declared.
     *
     * @return list<string>
     */
    protected function derivedShapeRules(): array
    {
        $rules = ['array'];

        foreach (['minItems' => 'min', 'maxItems' => 'max'] as $prop => $rule) {
            $count = $this->propValue($prop);

            if (is_int($count)) {
                $rules[] = $rule.':'.$count;
            }
        }

        return $rules;
    }
}
