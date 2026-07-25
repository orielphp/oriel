<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;
use Oriel\Oriel\Schema\Support\OptionList;

/**
 * The option map normaliser shared by the choice fields (ADR-0006, ADR-0027 D3).
 *
 * Extracted from Select at its third consumer per the ADR-0016 threshold: Radio
 * and CheckboxList are the second and third builders to encode value and label
 * options, so the normaliser moves here intact and Select, Radio, and
 * CheckboxList all use it. SelectFilter keeps its own wire-frozen string cast,
 * which diverges deliberately and stays separate.
 *
 * A choice field's resolveProps() calls parent::resolveProps() (which resolves a
 * Closure options value into its plain array, ADR-0017 D2) and then
 * withNormalizedOptions() to rewrite the options in place.
 */
trait NormalizesOptions
{
    /**
     * Accepts either a Filament-style associative map of value to label
     * (['sales' => 'Sales'], the common case), an explicit list of
     * ['value' => ..., 'label' => ...] arrays when a value must keep a specific
     * numeric or string type that an associative key would coerce, or a Closure
     * returning either shape, normalized after it resolves at serialization
     * (ADR-0017 D2).
     *
     * @param  array<array-key, mixed>|Closure  $options
     */
    public function options(array|Closure $options): static
    {
        return $this->prop('options', $options);
    }

    /**
     * Normalizes the resolved options value in place, in the same key position
     * parent::resolveProps() produced it in.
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
}
