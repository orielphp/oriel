<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Illuminate\Support\Number;

/**
 * Number and currency formatting for a display value, shared by TextColumn and TextEntry. Both
 * install the one formatStateUsing slot, so the last called wins. Formatting happens server side
 * at serialization and the wire carries the formatted string, as in v5.
 *
 * It is display-only and touches neither ordering nor summaries: a sort orders the database
 * column, and a summarizer formats its own result through Summarizer::money(), which is why the
 * two share an argument order.
 */
trait FormatsNumericState
{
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

    /**
     * Formats the value as currency through Number::currency, v5's money() in name and argument
     * order (currency, divideBy, locale, decimalPlaces). divideBy converts a minor-unit column
     * (cents) first, as in v5.
     */
    public function money(string $currency = 'USD', int $divideBy = 0, ?string $locale = null, ?int $decimalPlaces = null): static
    {
        return $this->formatStateUsing(static function (mixed $state) use ($currency, $divideBy, $locale, $decimalPlaces): mixed {
            if ($state === null) {
                return null;
            }

            if (! is_numeric($state)) {
                return $state;
            }

            $amount = (float) $state;

            if ($divideBy !== 0) {
                $amount /= $divideBy;
            }

            return Number::currency($amount, $currency, $locale, $decimalPlaces);
        });
    }
}
