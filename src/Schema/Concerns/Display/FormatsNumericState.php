<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;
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
    /**
     * Every argument may be a Closure, resolved per cell with `state`, `record` and the component.
     */
    public function numeric(int|Closure|null $decimalPlaces = null, string|Closure|null $locale = null): static
    {
        return $this->formatStateUsing(function (mixed $state, mixed $record = null) use ($decimalPlaces, $locale): mixed {
            if ($state === null) {
                return null;
            }

            if (! is_numeric($state)) {
                return $state;
            }

            $places = $this->numericSetting($decimalPlaces, $state, $record);
            $resolvedLocale = $this->numericSetting($locale, $state, $record);

            return Number::format((float) $state, is_int($places) ? $places : null, locale: is_string($resolvedLocale) ? $resolvedLocale : null);
        });
    }

    /**
     * Formats the value as currency through Number::currency, v5's money() in name and argument
     * order (currency, divideBy, locale, decimalPlaces). divideBy converts a minor-unit column
     * (cents) first, as in v5. A Closure currency is asked per row, after the null and non
     * numeric states have passed through, so a row with no amount never asks for its currency.
     */
    public function money(string|Closure $currency = 'USD', int|Closure $divideBy = 0, string|Closure|null $locale = null, int|Closure|null $decimalPlaces = null): static
    {
        return $this->formatStateUsing(function (mixed $state, mixed $record = null) use ($currency, $divideBy, $locale, $decimalPlaces): mixed {
            if ($state === null) {
                return null;
            }

            if (! is_numeric($state)) {
                return $state;
            }

            $amount = (float) $state;
            $divisor = $this->numericSetting($divideBy, $state, $record);

            if (is_int($divisor) && $divisor !== 0) {
                $amount /= $divisor;
            }

            $resolvedCurrency = $this->numericSetting($currency, $state, $record);
            $resolvedLocale = $this->numericSetting($locale, $state, $record);
            $places = $this->numericSetting($decimalPlaces, $state, $record);

            return Number::currency(
                $amount,
                is_string($resolvedCurrency) && $resolvedCurrency !== '' ? $resolvedCurrency : 'USD',
                is_string($resolvedLocale) ? $resolvedLocale : null,
                is_int($places) ? $places : null,
            );
        });
    }

    private function numericSetting(mixed $setting, mixed $state, mixed $record): mixed
    {
        return $this->evaluate($setting, $this->displayInjections($state, $record));
    }
}
