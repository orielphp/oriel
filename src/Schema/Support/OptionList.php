<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use BackedEnum;
use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Support\Contracts\HasColor;
use Oriel\Oriel\Support\Contracts\HasDescription;
use Oriel\Oriel\Support\Contracts\HasIcon;
use Oriel\Oriel\Support\Contracts\HasLabel;
use UnitEnum;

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
     * list where each entry is both value and label, or an enum class (ADR-0156).
     *
     * @param  array<array-key, mixed>|string  $options
     * @return list<array{value: mixed, label: mixed}>
     */
    public static function normalize(array|string $options): array
    {
        // As pairs, since an int-backed enum starting at 0 would key a list and read as plain values.
        if (is_string($options)) {
            $options = array_map(static fn (int|string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys($labels = self::enumLabels($options)), $labels);
        }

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
     * @param  array<array-key, mixed>|string  $options
     * @return list<mixed>
     */
    public static function values(array|string $options): array
    {
        return array_map(
            static fn (array $option): mixed => $option['value'],
            self::normalize($options),
        );
    }

    /**
     * An enum's cases as v5 lists them: keyed by the backing value, or the name of a pure enum, and
     * labelled by HasLabel, else the name.
     *
     * @return array<array-key, string>
     */
    public static function enumLabels(string $enum): array
    {
        return self::enumMap($enum, static fn (UnitEnum $case): string => ($case instanceof HasLabel ? $case->getLabel() : null) ?? $case->name);
    }

    /**
     * The colour, icon or description map keyed like enumLabels(), for an enum implementing that
     * contract, else null; a case answering null is left out.
     *
     * @param  class-string<HasColor|HasIcon|HasDescription>  $contract
     * @return array<array-key, string>|null
     */
    public static function enumContractMap(?string $enum, string $contract): ?array
    {
        if ($enum === null || ! is_a($enum, $contract, true)) {
            return null;
        }

        return array_filter(self::enumMap($enum, static fn (UnitEnum $case): ?string => match (true) {
            $case instanceof HasColor && $contract === HasColor::class => $case->getColor(),
            $case instanceof HasIcon && $contract === HasIcon::class => $case->getIcon(),
            $case instanceof HasDescription && $contract === HasDescription::class => $case->getDescription(),
            default => null,
        }), static fn (?string $entry): bool => $entry !== null);
    }

    /** What a case stores and travels as: the backing value, or a pure enum's name, as v5 keys it. */
    public static function enumValue(mixed $state): mixed
    {
        return match (true) {
            $state instanceof BackedEnum => $state->value,
            $state instanceof UnitEnum => $state->name,
            default => $state,
        };
    }

    /**
     * @template T
     *
     * @param  Closure(UnitEnum): T  $read
     * @return array<array-key, T>
     */
    private static function enumMap(string $enum, Closure $read): array
    {
        if (! enum_exists($enum)) {
            throw new InvalidArgumentException(sprintf('Options take an array, a closure or an enum class, and "%s" is not an enum.', $enum));
        }

        $map = [];

        foreach ($enum::cases() as $case) {
            $map[$case instanceof BackedEnum ? $case->value : $case->name] = $read($case);
        }

        return $map;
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

        return array_all(
            $options,
            static fn (mixed $option): bool => is_array($option) && array_key_exists('value', $option) && array_key_exists('label', $option),
        );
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

        return array_all($options, static fn (mixed $option): bool => is_scalar($option));
    }
}
