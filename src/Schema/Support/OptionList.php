<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

/**
 * The pure ADR-0006 option normaliser: the value-and-label encoding shared by
 * every builder that offers a choice, with no builder plumbing attached.
 *
 * Extracted from the Fields\Concerns\NormalizesOptions trait at its third kind
 * of consumer, per the ADR-0016 threshold. The trait owns the field-side
 * ergonomics (the options() setter over prop(), and rewriting the resolved
 * value in place inside resolveProps()) and now delegates the encoding here;
 * ADR-0033's SelectColumn needs the encoding without any of that plumbing,
 * because a Column is not a Component and has no prop() helper. Behaviour is
 * unchanged in every existing caller, which is why no fixture moves.
 *
 * SelectFilter still keeps its own wire-frozen string cast, a deliberate
 * divergence recorded on the trait and unaffected by this move.
 */
final class OptionList
{
    /**
     * Accepts a Filament-style associative map of value to label, an explicit
     * list of ['value' => ..., 'label' => ...] pairs when a value must keep a
     * specific numeric or string type an associative key would coerce, or a
     * plain scalar list where each entry is both value and label.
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
     * The declared values of a normalized option list, the whitelist an
     * editable SelectColumn's server-side check compares an incoming value
     * against (ADR-0033 D2).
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
     * A scalar list (a plain list of strings or numbers, no value/label keys)
     * uses each entry as both its value and its label, so ['sales', 'support']
     * stores 'sales'. This is a deliberate divergence from Filament, which would
     * use the array index and store 0.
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
