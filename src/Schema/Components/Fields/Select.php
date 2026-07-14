<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

/**
 * A single-choice select field (ADR-0006). Options serialize as an ordered
 * array of {value, label} objects so option order and value types survive
 * the wire, and the initial selection reuses the shared `default` prop.
 */
final class Select extends Field
{
    /**
     * Accepts either a Filament-style associative map of value to label
     * (['sales' => 'Sales'], the common case), or an explicit list of
     * ['value' => ..., 'label' => ...] arrays when a value must keep a
     * specific numeric or string type that an associative key would coerce.
     * Both normalize to the ordered value/label array.
     *
     * @param  array<array-key, mixed>  $options
     */
    public function options(array $options): static
    {
        return $this->prop('options', self::normalizeOptions($options));
    }

    public function placeholder(string $placeholder): static
    {
        return $this->prop('placeholder', $placeholder);
    }

    /**
     * The initial selection. It matches one option's value; an unset default
     * (this method never called) means no initial selection, so the
     * placeholder shows.
     */
    public function default(string|int|float $default): static
    {
        return $this->prop('default', $default);
    }

    protected function type(): string
    {
        return 'select';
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
     * a value and a label key. Anything else (an associative value-to-label
     * map, or a plain list of scalar labels) is treated as the associative
     * form, matching Filament.
     *
     * @param  array<array-key, mixed>  $options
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
}
