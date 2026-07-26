<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;

/**
 * The single value-formatting slot and the record-aware injection set every
 * display closure resolves through (ADR-0017 D4, extracted by ADR-0036 E1).
 *
 * One slot with last call wins, matching the verified Filament v5 semantics:
 * date(), dateTime(), and numeric() are sugar over this, not competitors to
 * it. Decoration never folds in here (ADR-0024 D1).
 */
trait CanFormatState
{
    protected ?Closure $formatStateUsing = null;

    /**
     * Installs the closure that turns a raw value into its display value,
     * evaluated with `state`, `record`, and the component itself. Calling this,
     * or any formatter built on it, overwrites whichever was installed before:
     * there is one slot, and the most recently called formatter wins.
     */
    public function formatStateUsing(Closure $callback): static
    {
        $this->formatStateUsing = $callback;

        return $this;
    }

    /**
     * Turns a raw value into its display value. With no formatter installed
     * the value passes through unchanged.
     */
    public function format(mixed $value, mixed $record = null): mixed
    {
        if ($this->formatStateUsing === null) {
            return $value;
        }

        return $this->evaluate($this->formatStateUsing, $this->displayInjections($value, $record));
    }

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

    /** `column` for a Column, `entry` for an Entry. */
    abstract protected function selfInjectionName(): string;
}
