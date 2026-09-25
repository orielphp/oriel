<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use InvalidArgumentException;

/**
 * A monetary amount input; v5 can format money but has no capture field. The value is a decimal
 * string in major units (`"1234.50"`): a string so a double never alters it, major units because
 * that is what the reader typed. Nothing is converted on the way in; the FormRequest owes
 * `numeric` and, for fixed-precision currencies, `decimal:0,2`. The ISO 4217 code is author
 * configuration, never submitted. Only the code crosses the wire; symbol, separators and precision
 * come from Intl.NumberFormat in the browser.
 */
final class Currency extends Field
{
    /** v5's money() default. */
    private const string DEFAULT_CURRENCY = 'USD';

    /** Omitted at USD. */
    public function currency(string|Closure $currency): static
    {
        if (is_string($currency) && preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'Currency must be an ISO 4217 alphabetic code, three uppercase letters, got "%s".',
                $currency,
            ));
        }

        return $this->propUnlessResolved('currency', $currency, self::DEFAULT_CURRENCY);
    }

    /** Absent, the page's own locale. */
    public function locale(string|Closure $locale): static
    {
        return $this->prop('locale', $locale);
    }

    /**
     * Overrides the currency's own precision, which the client otherwise reads from
     * Intl.NumberFormat.
     */
    public function decimalPlaces(int|Closure $places): static
    {
        if (is_int($places) && ($places < 0 || $places > 4)) {
            throw new InvalidArgumentException(sprintf(
                'Decimal places must be between 0 and 4, got %d. ISO 4217 defines no currency with more than four.',
                $places,
            ));
        }

        return $this->prop('decimalPlaces', $places);
    }

    /** Opt-in, for refunds and adjustments. */
    public function allowNegative(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('allowNegative', $condition, false);
    }

    /**
     * A float is normalized rather than refused: a `decimal:2` cast gives a string and a plain
     * column a float.
     */
    public function default(string|int|float|Closure $default): static
    {
        return $this->propUnlessResolved('default', is_string($default) || $default instanceof Closure ? $default : self::normalizeAmount($default), '');
    }

    /** Fill: normalized to the decimal string. */
    protected function fillDefault(mixed $value): void
    {
        if (is_string($value) || is_int($value) || is_float($value)) {
            $this->default($value);
        }
    }

    private static function normalizeAmount(int|float $amount): string
    {
        return is_int($amount) ? (string) $amount : rtrim(rtrim(sprintf('%.4F', $amount), '0'), '.');
    }

    protected function type(): string
    {
        return 'currency';
    }
}
