<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;

/**
 * A text column in a Table (ADR-0011). date(), dateTime(), and numeric() are
 * convenience methods that install a formatStateUsing() closure (ADR-0017
 * D4): the wire still carries only the formatted string, and whichever
 * formatter was called most recently wins, matching Filament's single-slot
 * precedence.
 */
final class TextColumn extends Column
{
    /**
     * The make argument is the data key, following Filament where the make
     * argument names the column's attribute.
     */
    public static function make(string $key): self
    {
        return new self($key);
    }

    /**
     * Formats the cell as a date. Applied server side at serialization, so the
     * wire carries the formatted string.
     */
    public function date(string $format = 'M j, Y'): static
    {
        return $this->formatStateUsing(static function (mixed $state) use ($format): mixed {
            if ($state === null) {
                return null;
            }

            if (! ($state instanceof DateTimeInterface || is_string($state) || is_int($state) || is_float($state))) {
                return $state;
            }

            return Carbon::parse($state)->format($format);
        });
    }

    /**
     * Formats the cell as a date and time. Applied server side at
     * serialization.
     */
    public function dateTime(string $format = 'M j, Y H:i'): static
    {
        return $this->date($format);
    }

    /**
     * Formats the cell as a number with optional fixed decimals and locale.
     * Applied server side at serialization.
     */
    public function numeric(?int $decimals = null, ?string $locale = null): static
    {
        return $this->formatStateUsing(static function (mixed $state) use ($decimals, $locale): mixed {
            if ($state === null) {
                return null;
            }

            if (! is_numeric($state)) {
                return $state;
            }

            return Number::format((float) $state, $decimals, locale: $locale);
        });
    }
}
