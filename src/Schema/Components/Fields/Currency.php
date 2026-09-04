<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use InvalidArgumentException;

/**
 * A monetary amount input (ADR-0076).
 *
 * THE ASYMMETRY THIS CLOSES. Filament v5 can RENDER money and cannot CAPTURE
 * it: `TextColumn::money()`, `TextEntry::money()` and the summarizer share one
 * `Concerns/CanFormatState.php` implementation over `Number::currency()`, and
 * `packages/forms/src` contains the string "currency" in zero files, by a
 * word-boundary sweep on method AND property names against a positive control
 * that finds `mask()`/`numeric()` in the same scope (v5.7.8, `c75e0a9`). Its
 * documented workaround is a hand-rolled `->mask(RawJs::make('$money($input)'))
 * ->stripCharacters(',')->numeric()`, whose own docs admit the field then
 * submits its DISPLAY string. Oriel already ships the render half through the
 * same `Number::currency()` call (`Concerns/Display/FormatsNumericState.php`);
 * this is the capture half, and it is built so the submitted value is never the
 * displayed one.
 *
 * THE VALUE IS A DECIMAL STRING IN MAJOR UNITS — `"1234.50"`, not `1234.5` and
 * not `123450`. A string rather than a JSON number because a monetary amount
 * that round-trips through an IEEE-754 double is a value that can change on the
 * way, which is the whole reason the verbatim-storage lineage exists; major
 * units rather than minor because that is what the reader typed and what
 * `money()` already formats, and an application storing cents converts in its
 * own write exactly as ADR-0066 hands `date_format` to the FormRequest. Oriel
 * converts NOTHING on the way in. The FormRequest owes `numeric` and, where the
 * currency has fixed precision, `decimal:0,2`.
 *
 * THE CURRENCY CODE IS AUTHOR CONFIGURATION, NEVER A SECOND SUBMITTED VALUE.
 * That is the consumer's own contract, arrived at independently: the consumer stores
 * the ISO 4217 code in a `fields.currency` column beside the field definition
 * and its input is a `v-model` over the amount alone. A field that submitted
 * both would be compound, and this one is a leaf on the ADR-0027 contract.
 *
 * THE WIRE CARRIES THE CODE, NOT THE FORMAT. The symbol, its position, the
 * group and decimal separators and the per-currency fraction digits are all
 * derivable from `Intl.NumberFormat` in the browser, so sending them would be
 * sending four things the client can compute from one. `decimalPlaces()` is
 * therefore an OVERRIDE rather than the channel: absent, the client reads the
 * currency's own precision, which is 0 for JPY, 2 for USD and 3 for BHD with no
 * table on either side.
 */
final class Currency extends Field
{
    /** v5's own `money()` default, so the two halves agree at their defaults. */
    private const string DEFAULT_CURRENCY = 'USD';

    /**
     * The ISO 4217 code the amount is denominated in. Omitted at USD per
     * ADR-0002 canonical form, which is also `money()`'s default.
     */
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

    /**
     * The locale whose grouping and symbol placement the input formats with.
     * Absent, the client formats in the page's own locale, which is what a
     * reader expects and what keeps this out of the wire for most fields.
     */
    public function locale(string|Closure $locale): static
    {
        return $this->prop('locale', $locale);
    }

    /**
     * Fraction digits, OVERRIDING the currency's own precision. Absent, the
     * client reads it off `Intl.NumberFormat`, so this exists for the minority
     * of fields that want a precision the currency does not imply.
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

    /**
     * Whether a negative amount can be entered. Amounts are positive far more
     * often than not, so this is opt-in and omitted at its false default; a
     * refund or an adjustment field turns it on.
     */
    public function allowNegative(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('allowNegative', $condition, false);
    }

    /**
     * The initial amount, a decimal string in major units. A float is accepted
     * and normalized rather than refused, because a model attribute cast to
     * `decimal:2` hands PHP a string while a plain column hands it a float, and
     * an author filling a form from a record should not have to know which.
     */
    public function default(string|int|float|Closure $default): static
    {
        return $this->propUnlessResolved('default', is_string($default) || $default instanceof Closure ? $default : self::normalizeAmount($default), '');
    }

    /** ADR-0029 fill: whatever the record holds, normalized to the wire's decimal string. */
    protected function fillDefault(mixed $value): void
    {
        if (is_string($value) || is_int($value) || is_float($value)) {
            $this->default($value);
        }
    }

    /** A numeric amount as its decimal string, without locale grouping. */
    private static function normalizeAmount(int|float $amount): string
    {
        return is_int($amount) ? (string) $amount : rtrim(rtrim(sprintf('%.4F', $amount), '0'), '.');
    }

    protected function type(): string
    {
        return 'currency';
    }
}
