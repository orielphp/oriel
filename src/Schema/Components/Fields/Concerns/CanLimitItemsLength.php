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

    public function getMinItems(): ?int
    {
        return $this->itemCount('minItems');
    }

    /** The bound when it was declared as a number: a closure needs form state a bare request lacks. */
    public function getDeclaredMaxItems(): ?int
    {
        $count = $this->propValue('maxItems');

        return is_int($count) ? $count : null;
    }

    public function getMaxItems(): ?int
    {
        return $this->itemCount('maxItems');
    }

    /**
     * An item owner's key is an array, bounded by minItems()/maxItems() where declared. A closure's
     * count is compiled here too: validation is where it holds (ADR-0112 D5).
     *
     * @return list<string>
     */
    protected function derivedShapeRules(): array
    {
        $rules = ['array'];

        foreach (['min' => $this->getMinItems(), 'max' => $this->getMaxItems()] as $rule => $count) {
            if ($count !== null) {
                $rules[] = $rule.':'.$count;
            }
        }

        return $rules;
    }

    /** Whether a closure decides either bound, so a build-time contradiction is not yet one. */
    protected function countIsDecidedLater(string ...$props): bool
    {
        foreach ($props as $prop) {
            if ($this->propValue($prop) instanceof Closure) {
                return true;
            }
        }

        return false;
    }

    private function itemCount(string $prop): ?int
    {
        $count = $this->evaluate($this->propValue($prop), $this->evaluationBag());

        return is_int($count) ? $count : null;
    }
}
