<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

/**
 * The pure option normaliser: the value-and-label encoding every builder offering a choice shares,
 * with no builder plumbing. The Fields\Concerns\NormalizesOptions trait keeps the field-side
 * ergonomics (the options() setter over prop(), rewriting the resolved value in resolveProps())
 * and delegates the encoding here; SelectColumn needs the encoding without that plumbing, since a
 * Column has no prop() helper. SelectFilter keeps its own string cast, a divergence recorded on
 * the trait.
 */
final class OptionList
{
    /**
     * Accepts a v5-style map of value to label, an explicit list of ['value' => ..., 'label' =>
     * ...] pairs when a value must keep a type an associative key would coerce, or a plain scalar
     * list where each entry is both value and label.
     *
     * @param  array<array-key, mixed>  $options
     * @return list<array{value: mixed, label: mixed}>
     */
    public static function normalize(array $options): array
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
     * The declared values of a normalized option list, the whitelist an editable SelectColumn's
     * server-side check compares against.
     *
     * @param  array<array-key, mixed>  $options
     * @return list<mixed>
     */
    public static function values(array $options): array
    {
        return array_map(
            static fn (array $option): mixed => $option['value'],
            self::normalize($options),
        );
    }

    /**
     * Explicit pairs are a list whose every element is an array carrying both a
     * value and a label key. An associative value-to-label map is the remaining
     * form, handled by the final branch of normalize().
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
     * A scalar list (strings or numbers, no value or label keys) uses each entry as value and
     * label, so ['sales', 'support'] stores 'sales'. A deliberate divergence from v5, which would
     * use the index and store 0.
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
