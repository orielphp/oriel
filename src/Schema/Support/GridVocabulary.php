<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use InvalidArgumentException;

/**
 * The ADR-0028 bounded layout vocabulary: column counts 1-12, spans 1-12 or
 * "full", breakpoints default/sm/md/lg/xl/2xl. The renderer maps these values
 * through literal Tailwind class tables shipped in its dist, so a value outside
 * this vocabulary has no class to map to; the construction guard here is what
 * makes the contract bounded.
 *
 * A bare (non-array) value carries Filament's semantics: it applies from the
 * lg breakpoint upward over an implicit base of 1 below. Normalisation
 * produces one canonical wire shape per semantics (ADR-0002): null entries
 * drop as unset, a "default" entry equal to the implicit base 1 drops, and an
 * object left with only an "lg" key collapses to the bare value.
 */
final class GridVocabulary
{
    public const array BREAKPOINTS = ['default', 'sm', 'md', 'lg', 'xl', '2xl'];

    private const int MIN = 1;

    private const int MAX = 12;

    /**
     * @param  int|array<mixed>  $columns
     * @return int|array<string, int>
     */
    public static function normalizeColumns(int|array $columns): int|array
    {
        if (is_int($columns)) {
            self::assertColumnCount($columns, 'columns');

            return $columns;
        }

        $normalized = [];

        foreach (self::breakpointEntries($columns, 'columns') as $breakpoint => $value) {
            self::assertColumnCount($value, 'columns');

            $normalized[$breakpoint] = $value;
        }

        if ($normalized === []) {
            throw new InvalidArgumentException('The columns breakpoint array must set at least one value.');
        }

        return self::minimize($normalized);
    }

    /**
     * @param  int|string|array<mixed>  $span
     * @return int|string|array<string, int|string>
     */
    public static function normalizeSpan(int|string|array $span): int|string|array
    {
        if (! is_array($span)) {
            self::assertSpanValue($span, 'columnSpan');

            return $span;
        }

        $normalized = [];

        foreach (self::breakpointEntries($span, 'columnSpan') as $breakpoint => $value) {
            self::assertSpanValue($value, 'columnSpan');

            $normalized[$breakpoint] = $value;
        }

        if ($normalized === []) {
            throw new InvalidArgumentException('The columnSpan breakpoint array must set at least one value.');
        }

        return self::minimize($normalized);
    }

    /**
     * Validates the breakpoint keys, drops null (unset) entries, and orders
     * the survivors mobile-first so equal semantics serialize identically
     * regardless of authored order. Values are validated by the caller.
     *
     * @param  array<mixed>  $values
     * @return array<string, mixed>
     */
    private static function breakpointEntries(array $values, string $prop): array
    {
        $entries = [];

        foreach ($values as $breakpoint => $value) {
            if (! is_string($breakpoint) || ! in_array($breakpoint, self::BREAKPOINTS, true)) {
                throw new InvalidArgumentException(sprintf(
                    'Unknown %s breakpoint "%s"; expected one of %s.',
                    $prop,
                    (string) $breakpoint,
                    implode(', ', self::BREAKPOINTS),
                ));
            }

            if ($value === null) {
                continue;
            }

            $entries[$breakpoint] = $value;
        }

        $order = array_flip(self::BREAKPOINTS);
        uksort($entries, static fn (string $a, string $b): int => $order[$a] <=> $order[$b]);

        return $entries;
    }

    /**
     * @template TValue of int|string
     *
     * @param  non-empty-array<string, TValue>  $values
     * @return TValue|array<string, TValue>
     */
    private static function minimize(array $values): int|string|array
    {
        if ($values === ['default' => 1]) {
            return $values['default'];
        }

        if (count($values) > 1 && ($values['default'] ?? null) === 1) {
            unset($values['default']);
        }

        if (array_keys($values) === ['lg']) {
            return $values['lg'];
        }

        return $values;
    }

    /**
     * @phpstan-assert int<1, 12> $value
     */
    private static function assertColumnCount(mixed $value, string $prop): void
    {
        if (! is_int($value) || $value < self::MIN || $value > self::MAX) {
            throw new InvalidArgumentException(sprintf(
                'A %s value must be an integer between %d and %d.',
                $prop,
                self::MIN,
                self::MAX,
            ));
        }
    }

    /**
     * @phpstan-assert int<1, 12>|'full' $value
     */
    private static function assertSpanValue(mixed $value, string $prop): void
    {
        if ($value === 'full') {
            return;
        }

        if (! is_int($value) || $value < self::MIN || $value > self::MAX) {
            throw new InvalidArgumentException(sprintf(
                'A %s value must be an integer between %d and %d, or "full".',
                $prop,
                self::MIN,
                self::MAX,
            ));
        }
    }
}
