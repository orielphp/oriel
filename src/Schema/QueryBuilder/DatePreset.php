<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Illuminate\Support\Carbon;

/**
 * v5's relative-date vocabulary (ADR-0054 amendment: DateConstraint's relative
 * mode and `time()`), one case per NAMED entry
 * `IsAfterOperator::getPresetOptions()` registers except `custom`
 * (`DateConstraint/Operators/IsAfterOperator.php:139-187`, v5.7.6). `custom` is
 * not a preset here: it is the fused tense/value/unit group v5 hides behind
 * that one entry, and this package ships it as the separate `isAfterOffset` /
 * `isBeforeOffset` operators instead (see DateConstraint's class docblock).
 *
 * TWENTY-NINE cases, counted by reading `getPresetOptions()` rather than
 * assumed: twenty-three offered unconditionally and six offered only
 * `if ($hasTime)` — `past_hour`, `past_minute`, `this_hour`, `this_minute`,
 * `next_minute`, `next_hour` (`IsAfterOperator.php:153-156,166-171`, v5.7.6).
 * Every other preset stays offered whether or not the constraint carries
 * time; v5 never gates one the other way.
 */
enum DatePreset: string
{
    case PastDecade = 'past_decade';
    case Past5Years = 'past_5_years';
    case Past2Years = 'past_2_years';
    case PastYear = 'past_year';
    case Past6Months = 'past_6_months';
    case PastQuarter = 'past_quarter';
    case PastMonth = 'past_month';
    case Past2Weeks = 'past_2_weeks';
    case PastWeek = 'past_week';
    case PastHour = 'past_hour';
    case PastMinute = 'past_minute';
    case ThisDecade = 'this_decade';
    case ThisYear = 'this_year';
    case ThisQuarter = 'this_quarter';
    case ThisMonth = 'this_month';
    case Today = 'today';
    case ThisHour = 'this_hour';
    case ThisMinute = 'this_minute';
    case NextMinute = 'next_minute';
    case NextHour = 'next_hour';
    case NextWeek = 'next_week';
    case Next2Weeks = 'next_2_weeks';
    case NextMonth = 'next_month';
    case NextQuarter = 'next_quarter';
    case Next6Months = 'next_6_months';
    case NextYear = 'next_year';
    case Next2Years = 'next_2_years';
    case Next5Years = 'next_5_years';
    case NextDecade = 'next_decade';

    /**
     * The six presets v5 offers only `if ($hasTime)`
     * (`IsAfterOperator.php:153-156,166-171`, v5.7.6): a constraint without
     * time() never offers these, whatever the enum's whole case list contains.
     */
    public function isTimeOnly(): bool
    {
        return match ($this) {
            self::PastHour, self::PastMinute, self::ThisHour, self::ThisMinute, self::NextMinute, self::NextHour => true,
            default => false,
        };
    }

    /**
     * v5's `isTimeBasedFilter()` (`IsAfterOperator.php:223-238`, v5.7.6): the
     * presets that switch the compiled comparison from `whereDate` to a plain
     * `where` against a timestamp. Read verbatim rather than assumed, this
     * list turns out to BE the six time-only presets above — every preset v5
     * gates behind hasTime() is also one it treats as a moment rather than a
     * calendar day — which is why this delegates to isTimeOnly() instead of
     * repeating the match.
     */
    public function isTimeBased(): bool
    {
        return $this->isTimeOnly();
    }

    /**
     * v5's `resolveRelativeDate()` match arm for this key, verbatim
     * (`IsAfterOperator.php:243-280`, v5.7.6), including which entries end in
     * `toDateTimeString()` rather than `toDateString()` — exactly the six
     * isTimeBased() presets.
     */
    public function resolve(): string
    {
        return match ($this) {
            self::PastDecade => Carbon::now()->subYears(10)->toDateString(),
            self::Past5Years => Carbon::now()->subYears(5)->toDateString(),
            self::Past2Years => Carbon::now()->subYears(2)->toDateString(),
            self::PastYear => Carbon::now()->subYear()->toDateString(),
            self::Past6Months => Carbon::now()->subMonths(6)->toDateString(),
            self::PastQuarter => Carbon::now()->subQuarter()->toDateString(),
            self::PastMonth => Carbon::now()->subMonth()->toDateString(),
            self::Past2Weeks => Carbon::now()->subWeeks(2)->toDateString(),
            self::PastWeek => Carbon::now()->subWeek()->toDateString(),
            self::PastHour => Carbon::now()->subHour()->toDateTimeString(),
            self::PastMinute => Carbon::now()->subMinute()->toDateTimeString(),
            self::ThisDecade => Carbon::now()->startOfDecade()->toDateString(),
            self::ThisYear => Carbon::now()->startOfYear()->toDateString(),
            self::ThisQuarter => Carbon::now()->startOfQuarter()->toDateString(),
            self::ThisMonth => Carbon::now()->startOfMonth()->toDateString(),
            self::Today => Carbon::today()->toDateString(),
            self::ThisHour => Carbon::now()->startOfHour()->toDateTimeString(),
            self::ThisMinute => Carbon::now()->startOfMinute()->toDateTimeString(),
            self::NextMinute => Carbon::now()->addMinute()->toDateTimeString(),
            self::NextHour => Carbon::now()->addHour()->toDateTimeString(),
            self::NextWeek => Carbon::now()->addWeek()->toDateString(),
            self::Next2Weeks => Carbon::now()->addWeeks(2)->toDateString(),
            self::NextMonth => Carbon::now()->addMonth()->toDateString(),
            self::NextQuarter => Carbon::now()->addQuarter()->toDateString(),
            self::Next6Months => Carbon::now()->addMonths(6)->toDateString(),
            self::NextYear => Carbon::now()->addYear()->toDateString(),
            self::Next2Years => Carbon::now()->addYears(2)->toDateString(),
            self::Next5Years => Carbon::now()->addYears(5)->toDateString(),
            self::NextDecade => Carbon::now()->addYears(10)->toDateString(),
        };
    }

    public function labelKey(): string
    {
        return "date.presets.{$this->value}";
    }

    /**
     * The picker's vocabulary, in v5's own registration order — including
     * where the time-only presets are INTERLEAVED rather than appended
     * (`IsAfterOperator.php:139-187`, v5.7.6): two land between `past_week`
     * and `this_decade`, four between `today` and `next_week`. Filtered to
     * the twenty-three date-only presets when the constraint carries no time.
     *
     * @return list<self>
     */
    public static function vocabulary(bool $hasTime): array
    {
        $ordered = [
            self::PastDecade, self::Past5Years, self::Past2Years, self::PastYear, self::Past6Months,
            self::PastQuarter, self::PastMonth, self::Past2Weeks, self::PastWeek,
            self::PastHour, self::PastMinute,
            self::ThisDecade, self::ThisYear, self::ThisQuarter, self::ThisMonth, self::Today,
            self::ThisHour, self::ThisMinute, self::NextMinute, self::NextHour,
            self::NextWeek, self::Next2Weeks, self::NextMonth, self::NextQuarter, self::Next6Months,
            self::NextYear, self::Next2Years, self::Next5Years, self::NextDecade,
        ];

        if ($hasTime) {
            return $ordered;
        }

        return array_values(array_filter($ordered, static fn (self $preset): bool => ! $preset->isTimeOnly()));
    }
}
