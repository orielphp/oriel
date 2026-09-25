<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;

/**
 * How a display closure is evaluated and its result narrowed, shared by every concern that carries
 * one. Separate from `CanFormatState` so `Stat` can use `HasTextIcon` and `StylesDisplayText`,
 * whose per-record halves need these helpers, without taking a formatter it has no use for.
 */
trait ResolvesDisplayClosures
{
    /** Evaluates a per record closure with the standard injection set. */
    protected function evaluateForRecord(Closure $callback, mixed $value, mixed $record): mixed
    {
        return $this->evaluate($callback, $this->displayInjections($value, $record));
    }

    /**
     * `state` (the raw value), `record`, and the component under its own noun. The noun differs
     * per family so a closure can type-hint or name either, while `state` and `record` stay
     * identical, which makes a display closure portable between a column and an entry.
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
     * Narrows a resolved decoration value (color, tooltip, icon, alt) to a string or null: a
     * scalar number is stringified, and anything else is treated as absent rather than cast
     * blindly.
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
