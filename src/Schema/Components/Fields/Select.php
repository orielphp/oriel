<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Oriel\Oriel\Schema\Concerns\HasPlaceholder;

/**
 * A single-choice select field (ADR-0006). Options serialize as an ordered
 * array of {value, label} objects so option order and value types survive
 * the wire, and the initial selection reuses the shared `default` prop.
 */
final class Select extends Field
{
    use HasPlaceholder;

    /**
     * Accepts either a Filament-style associative map of value to label
     * (['sales' => 'Sales'], the common case), an explicit list of
     * ['value' => ..., 'label' => ...] arrays when a value must keep a
     * specific numeric or string type that an associative key would coerce,
     * or a Closure returning either shape, normalized after it resolves at
     * serialization (ADR-0017 D2).
     *
     * @param  array<array-key, mixed>|Closure  $options
     */
    public function options(array|Closure $options): static
    {
        return $this->prop('options', $options);
    }

    /**
     * The initial selection. It matches one option's value; an unset default
     * (this method never called) means no initial selection, so the
     * placeholder shows.
     */
    public function default(string|int|float|Closure $default): static
    {
        return $this->prop('default', $default);
    }

    protected function type(): string
    {
        return 'select';
    }

    /**
     * Normalizes the resolved options value in place, in the same key
     * position parent::resolveProps() (which has already evaluated a Closure
     * into its plain array) produced it in.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        if (array_key_exists('options', $props) && is_array($props['options'])) {
            $props['options'] = self::normalizeOptions($props['options']);
        }

        return $props;
    }

    /**
     * @param  array<array-key, mixed>  $options
     * @return list<array{value: mixed, label: mixed}>
     */
    private static function normalizeOptions(array $options): array
    {
        if (self::isExplicitPairs($options)) {
            return array_map(
                static fn (array $option): array => ['value' => $option['value'], 'label' => $option['label']],
                $options,
            );
        }

        if (self::isScalarList($options)) {
            return array_map(
                static fn (mixed $option): array => ['value' => $option, 'label' => $option],
                array_values($options),
            );
        }

        $normalized = [];

        foreach ($options as $value => $label) {
            $normalized[] = ['value' => $value, 'label' => $label];
        }

        return $normalized;
    }

    /**
     * Explicit pairs are a list whose every element is an array carrying both
     * a value and a label key. An associative value-to-label map is the
     * remaining form, handled by the final branch of normalizeOptions().
     *
     * @param  array<array-key, mixed>  $options
     *
     * @phpstan-assert-if-true list<array{value: mixed, label: mixed}>  $options
     */
    private static function isExplicitPairs(array $options): bool
    {
        if ($options === [] || ! array_is_list($options)) {
            return false;
        }

        foreach ($options as $option) {
            if (! is_array($option) || ! array_key_exists('value', $option) || ! array_key_exists('label', $option)) {
                return false;
            }
        }

        return true;
    }

    /**
     * A scalar list (a plain list of strings or numbers, no value/label keys)
     * uses each entry as both its value and its label, so ['sales', 'support']
     * stores 'sales'. This is a deliberate divergence from Filament, which
     * would use the array index and store 0.
     *
     * @param  array<array-key, mixed>  $options
     */
    private static function isScalarList(array $options): bool
    {
        if ($options === [] || ! array_is_list($options)) {
            return false;
        }

        foreach ($options as $option) {
            if (! is_scalar($option)) {
                return false;
            }
        }

        return true;
    }
}
