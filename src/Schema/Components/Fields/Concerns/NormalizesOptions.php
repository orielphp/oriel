<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;
use Oriel\Oriel\Schema\Support\OptionList;

/**
 * The option map normaliser shared by Select, Radio and CheckboxList. SelectFilter keeps its own
 * string cast deliberately. Call withNormalizedOptions() after parent::resolveProps().
 */
trait NormalizesOptions
{
    /**
     * A value-to-label map, a list of `['value' => ..., 'label' => ...]` when a value's type must
     * survive (an array key would coerce it), or a closure returning either.
     *
     * @param  array<array-key, mixed>|Closure  $options
     */
    public function options(array|Closure $options): static
    {
        return $this->prop('options', $options);
    }

    /**
     * Rewrites the resolved options in the key position parent::resolveProps() produced.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    protected function withNormalizedOptions(array $props): array
    {
        if (array_key_exists('options', $props) && is_array($props['options'])) {
            $props['options'] = OptionList::normalize($props['options']);
        }

        return $props;
    }

    private bool $derivesOptionWhitelist = true;

    /**
     * For v5's implicit `in` rule, so a permissive FormRequest cannot accept a value the reader
     * was never offered. Select derives nothing for an open option set.
     *
     * @return list<mixed>|null
     */
    protected function optionValuesForValidation(): ?array
    {
        if (! $this->derivesOptionWhitelist) {
            return null;
        }

        $options = $this->evaluate($this->propValue('options'), $this->evaluationBag());

        if (! is_array($options)) {
            return null;
        }

        return array_map(
            static fn (array $option): mixed => $option['value'],
            OptionList::normalize($options),
        );
    }

    /**
     * For fields whose declared values are not the only honest ones: Radio::boolean() declares 1
     * and 0, and a JSON `false` fails `in` while passing the recommended `boolean` rule.
     */
    protected function withoutOptionWhitelist(): static
    {
        $this->derivesOptionWhitelist = false;

        return $this;
    }
}
