<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;

/**
 * The item count floor and ceiling of a compound field, grouped under Filament
 * v5's own name for them (`Forms\Components\Concerns\CanLimitItemsLength`,
 * verified against the 5.x branch, where Repeater composes it rather than
 * declaring the pair).
 *
 * Both were written out twice, byte identical, on Repeater and Builder. The
 * vocabulary differs only in what a consumer calls one entry ("item" on a
 * repeater, "block" on a builder), which is a docblock difference rather than a
 * behavioural one, so this states both words once.
 */
trait CanLimitItemsLength
{
    /**
     * The fewest items the reader may leave (blocks, on a Builder). A client
     * affordance; the FormRequest enforces (ADR-0005).
     */
    public function minItems(int|Closure $count): static
    {
        return $this->prop('minItems', $count);
    }

    /**
     * The most items the reader may add (blocks across all types, on a Builder).
     * A client affordance; the FormRequest enforces (ADR-0005).
     */
    public function maxItems(int|Closure $count): static
    {
        return $this->prop('maxItems', $count);
    }

    /**
     * v5's item-count slot for the validation walk (ADR-0073): an item owner's
     * own key is an array, bounded by `minItems()`/`maxItems()` where declared.
     * Overrides the empty default a Field carries, as a trait member overrides an
     * inherited one.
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
