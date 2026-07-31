<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Illuminate\Support\Number;

/**
 * Number and currency formatting for a display value (ADR-0024 D4 for numeric,
 * widened by ADR-0049 D2), shared by TextColumn and TextEntry.
 *
 * Both install the ONE formatStateUsing slot (ADR-0017 D4), so the last one
 * called wins. Formatting happens SERVER SIDE at serialization and the wire
 * carries only the formatted string, which is the same locus date() has used
 * since ADR-0024 and the same one v5 uses.
 *
 * Formatting is display-only and touches neither ordering nor summaries. A sort
 * orders the database column, and a summarizer aggregates in SQL and then formats
 * its own result through Summarizer::money(), which is why the two must agree on
 * an argument order (ADR-0049 D8) rather than merely on an output.
 */
trait FormatsNumericState
{
    /** Formats the value as a number with optional fixed decimals and locale. */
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
     * Formats the value as currency through Number::currency, matching Filament
     * v5's money() in both name and argument order (currency, divideBy, locale,
     * decimalPlaces), verified at v5.7.5.
     *
     * divideBy converts a minor-unit column (cents) before formatting, exactly as
     * v5 does, and is applied first.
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
