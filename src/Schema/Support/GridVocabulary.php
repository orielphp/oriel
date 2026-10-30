<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Closure;
use InvalidArgumentException;

/**
 * The bounded layout vocabulary: column counts 1 to 12, spans 1 to 12 or "full", and orders and
 * starts 1 to 12, -1 to -12, or a named keyword. Breakpoint keys are exactly default, sm, md,
 * lg, xl and 2xl. The renderer maps values through literal Tailwind class tables, so a value
 * outside this vocabulary has no class; the construction guard is what bounds the contract.
 *
 * A bare value carries v5's semantics, applying from lg upward. Normalisation produces one wire
 * shape per meaning: null entries drop, a "default" entry equal to the prop's implicit base
 * drops, and an object left with only "lg" collapses to the bare value.
 *
 * Only `columns` and `columnSpan` have an implicit base (1, so a bare span leaves a span of 1
 * below lg). `columnOrder` and `columnStart` have none, since CSS already defaults them; the
 * asymmetry is v5's, whose columnSpan() stores ['default' => 1, 'lg' => $span] while
 * columnOrder() and columnStart() store only ['lg' => $value].
 */
final class GridVocabulary
{
    public const array BREAKPOINTS = ['default', 'sm', 'md', 'lg', 'xl', '2xl'];

    /**
     * The named order keywords. Tailwind v4 has no order-none, and an unset order already means 0.
     */
    public const array ORDER_KEYWORDS = ['first', 'last'];

    public const array START_KEYWORDS = ['auto'];

    private const int MIN = 1;

    private const int MAX = 12;

    /**
     * Never an empty array: normalizeValue() throws when every entry drops, and minimisation only
     * removes a "default" entry from an array still holding another key, or collapses it to the
     * bare value.
     *
     * @param  int|array<mixed>  $columns
     * @return int|non-empty-array<string, int>
     */
    public static function normalizeColumns(int|array $columns): int|array
    {
        /** @var int|non-empty-array<string, int> */
        return self::normalizeValue($columns, 'columns', self::assertColumnCount(...), implicitBase: 1);
    }

    /**
     * @param  int|string|array<mixed>  $span
     * @return int|string|array<string, int|string>
     */
    public static function normalizeSpan(int|string|array $span): int|string|array
    {
        return self::normalizeValue($span, 'columnSpan', self::assertSpanValue(...), implicitBase: 1);
    }

    /**
     * @param  int|string|array<mixed>  $order
     * @return int|string|array<string, int|string>
     */
    public static function normalizeOrder(int|string|array $order): int|string|array
    {
        return self::normalizeValue($order, 'columnOrder', self::assertOrderValue(...), implicitBase: null);
    }

    /**
     * @param  int|string|array<mixed>  $start
     * @return int|string|array<string, int|string>
     */
    public static function normalizeStart(int|string|array $start): int|string|array
    {
        return self::normalizeValue($start, 'columnStart', self::assertStartValue(...), implicitBase: null);
    }

    /**
     * The breakpoint a Flex switches from stacked to horizontal at. "default" means horizontal
     * everywhere, as an unset `from` does, so it normalises to null and the prop is omitted.
     */
    public static function normalizeFromBreakpoint(string $breakpoint): ?string
    {
        if (! in_array($breakpoint, self::BREAKPOINTS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown from breakpoint "%s"; expected one of %s.',
                $breakpoint,
                implode(', ', self::BREAKPOINTS),
            ));
        }

        return $breakpoint === 'default' ? null : $breakpoint;
    }

    /**
     * The one normalisation path every bounded grid prop shares: a bare value validates and passes
     * through; an array validates per breakpoint, drops nulls, orders mobile-first and minimises.
     *
     * @param  int|string|array<mixed>  $value
     * @param  Closure(mixed, string): void  $assert
     * @return int|string|array<string, int|string>
     */
    private static function normalizeValue(int|string|array $value, string $prop, Closure $assert, ?int $implicitBase): int|string|array
    {
        if (! is_array($value)) {
            $assert($value, $prop);

            return $value;
        }

        $normalized = [];

        foreach (self::breakpointEntries($value, $prop) as $breakpoint => $entry) {
            $assert($entry, $prop);

            /** @var int|string $entry */
            $normalized[$breakpoint] = $entry;
        }

        if ($normalized === []) {
            throw new InvalidArgumentException(sprintf('The %s breakpoint array must set at least one value.', $prop));
        }

        return self::minimize($normalized, $implicitBase);
    }

    /**
     * Validates the breakpoint keys, drops null entries, and orders the rest mobile-first so equal
     * meanings serialize identically whatever the authored order. The caller validates the values.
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
    private static function minimize(array $values, ?int $implicitBase): int|string|array
    {
        if ($implicitBase !== null) {
            if ($values === ['default' => $implicitBase]) {
                return $values['default'];
            }

            if (count($values) > 1 && ($values['default'] ?? null) === $implicitBase) {
                unset($values['default']);
            }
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

    /**
     * @phpstan-assert int|'first'|'last' $value
     */
    private static function assertOrderValue(mixed $value, string $prop): void
    {
        self::assertSignedOrKeyword($value, $prop, self::ORDER_KEYWORDS);
    }

    /**
     * @phpstan-assert int|'auto' $value
     */
    private static function assertStartValue(mixed $value, string $prop): void
    {
        self::assertSignedOrKeyword($value, $prop, self::START_KEYWORDS);
    }

    /**
     * The order and start range: 1 to 12 or -1 to -12, plus the prop's keywords. Zero is rejected
     * for both: an omitted columnOrder already means 0, and grid lines are 1-based, so col-start-0
     * names no line.
     *
     * @param  list<string>  $keywords
     */
    private static function assertSignedOrKeyword(mixed $value, string $prop, array $keywords): void
    {
        if (is_string($value) && in_array($value, $keywords, true)) {
            return;
        }

        $magnitude = is_int($value) ? abs($value) : 0;

        if (! is_int($value) || $magnitude < self::MIN || $magnitude > self::MAX) {
            throw new InvalidArgumentException(sprintf(
                'A %s value must be an integer between %d and %d or between -%d and -%d, or one of %s.',
                $prop,
                self::MIN,
                self::MAX,
                self::MAX,
                self::MIN,
                implode(', ', array_map(static fn (string $keyword): string => '"'.$keyword.'"', $keywords)),
            ));
        }
    }
}
