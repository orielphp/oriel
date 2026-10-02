<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;

/**
 * v5's `CanDisableOptions`: conditions that grey an option out of a choice, evaluated per option
 * with `value` and `label`. Written once for every builder offering a choice; SelectColumn is the
 * only consumer so far.
 *
 * A disabled option stays listed, flagged `disabled: true` on its pair (positive-only), and must
 * also leave the set a write may choose: a consumer that whitelists submitted values subtracts it
 * there in the same change, or the whitelist accepts what the control refused to offer.
 */
trait CanDisableOptions
{
    /** @var list<bool|Closure|null> */
    private array $isOptionDisabled = [];

    /**
     * Replaces the conditions, or adds to them with `$merge`, as in v5. Null clears them.
     */
    public function disableOptionWhen(bool|Closure|null $callback, bool $merge = false): static
    {
        if ($merge) {
            $this->isOptionDisabled[] = $callback;

            return $this;
        }

        $this->isOptionDisabled = $callback === null ? [] : [$callback];

        return $this;
    }

    public function hasDisabledOptions(): bool
    {
        foreach ($this->isOptionDisabled as $condition) {
            if ($condition !== false && $condition !== null) {
                return true;
            }
        }

        return false;
    }

    /** Whether a condition can differ per option source, v5's `hasDynamicDisabledOptions()`. */
    public function hasDynamicDisabledOptions(): bool
    {
        foreach ($this->isOptionDisabled as $condition) {
            if ($condition instanceof Closure) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $injections  what the consumer adds beside `value` and `label`
     */
    public function isOptionDisabled(mixed $value, mixed $label, array $injections = []): bool
    {
        foreach ($this->isOptionDisabled as $condition) {
            if ((bool) $this->evaluate($condition, ['value' => $value, 'label' => $label, ...$injections])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array{value: mixed, label: mixed}>  $pairs
     * @param  array<string, mixed>  $injections
     * @return list<array{value: mixed, label: mixed, disabled?: true}>
     */
    protected function markDisabledOptions(array $pairs, array $injections = []): array
    {
        if (! $this->hasDisabledOptions()) {
            return $pairs;
        }

        return array_map(
            fn (array $pair): array => $this->isOptionDisabled($pair['value'], $pair['label'], $injections)
                ? [...$pair, 'disabled' => true]
                : $pair,
            $pairs,
        );
    }
}
