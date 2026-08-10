<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;

/**
 * How a display closure is evaluated and how its result is narrowed, shared by
 * every concern that carries one.
 *
 * Extracted from `CanFormatState` by ADR-0059 D5, at the point a consumer
 * needed the decoration concerns without the formatter. `Stat` uses
 * `HasTextIcon` and `StylesDisplayText` for a vocabulary it genuinely shares,
 * and those two carry per-record halves that reach for these helpers; before
 * the extraction the only way to satisfy that was to pull `formatStateUsing()`
 * onto a component whose value is authored rather than read off a record, which
 * is inert surface of exactly the kind this project declines to ship.
 *
 * `CanFormatState` keeps the formatter and uses this, so nothing that composed
 * it before sees any change: the same methods resolve, from one trait further
 * down.
 */
trait ResolvesDisplayClosures
{
    /** Evaluates a per record closure with the standard injection set. */
    protected function evaluateForRecord(Closure $callback, mixed $value, mixed $record): mixed
    {
        return $this->evaluate($callback, $this->displayInjections($value, $record));
    }

    /**
     * `state` (the raw value), `record`, and the component under its own noun.
     * The noun differs per family so a closure can type-hint or name either,
     * while `state` and `record` stay identical, which is what makes a display
     * closure portable between a column and an entry.
     *
     * @return array<string, mixed>
     */
    protected function displayInjections(mixed $value, mixed $record): array
    {
        return [
            'state' => $value,
            'record' => $record,
            $this->selfInjectionName() => $this,
        ];
    }

    /**
     * Narrows a resolved decoration value to a string or null. A decoration
     * (color, tooltip, icon, alt) is expected to resolve to a string; a scalar
     * number is stringified, and anything else (array, object, bool) is
     * treated as absent rather than cast blindly.
     */
    protected function stringOrNull(mixed $value): ?string
    {
        return match (true) {
            is_string($value) => $value,
            is_int($value), is_float($value) => (string) $value,
            default => null,
        };
    }

    /** `column` for a Column, `entry` for an Entry, `stat` for a Stat. */
    abstract protected function selfInjectionName(): string;
}
