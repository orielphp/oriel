<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Illuminate\Support\Carbon;

/**
 * v5's `DateConstraint\DateUnit` (`DateConstraint/DateUnit.php:7-16`, v5.7.6),
 * the eight units the OFFSET operators (`isAfterOffset` / `isBeforeOffset`)
 * pick from, in v5's declaration order. Unlike DatePreset, v5 never pulls
 * these into a dedicated options method: `IsAfterOperator::getFormSchema()`
 * filters `DateUnit::cases()` inline with `collect(...)->reject(...)`
 * (`IsAfterOperator.php:121-126`, v5.7.6), so there is no `getUnitOptions()`
 * to mirror and no `vocabulary()` added here for one that does not exist.
 */
enum DateUnit: string
{
    case Second = 'second';
    case Minute = 'minute';
    case Hour = 'hour';
    case Day = 'day';
    case Week = 'week';
    case Month = 'month';
    case Quarter = 'quarter';
    case Year = 'year';

    /**
     * v5's `isTimeUnit()` (`DateUnit.php:32-35`, v5.7.6): Second, Minute and
     * Hour are the three units a date-only column cannot express, so these
     * are the ones a constraint without time() does not offer.
     */
    public function isTimeUnit(): bool
    {
        return match ($this) {
            self::Second, self::Minute, self::Hour => true,
            default => false,
        };
    }

    public function labelKey(): string
    {
        return "date.units.{$this->value}";
    }

    /**
     * v5's `resolveCustomRelativeDate()` match arm for this unit, verbatim
     * (`IsAfterOperator.php:293-303`, v5.7.6): `$tense` picks `add`/`sub` and
     * the five non-time units end in `toDateString()` where the three time
     * units end in `toDateTimeString()`, exactly mirroring isTimeUnit().
     *
     * `$tense` arrives as a plain string rather than a typed value because the
     * boundary (`RuleTree::coerce()`, SettingKind::Tense) is the one place
     * that checks it is "past" or "future" before this ever runs; anything
     * else is refused before a rule reaches an operator's apply closure.
     */
    public function resolve(string $tense, int $value): string
    {
        $method = $tense === 'future' ? 'add' : 'sub';

        return match ($this) {
            self::Second => Carbon::now()->{$method.'Seconds'}($value)->toDateTimeString(),
            self::Minute => Carbon::now()->{$method.'Minutes'}($value)->toDateTimeString(),
            self::Hour => Carbon::now()->{$method.'Hours'}($value)->toDateTimeString(),
            self::Day => Carbon::now()->{$method.'Days'}($value)->toDateString(),
            self::Week => Carbon::now()->{$method.'Weeks'}($value)->toDateString(),
            self::Month => Carbon::now()->{$method.'Months'}($value)->toDateString(),
            self::Quarter => Carbon::now()->{$method.'Quarters'}($value)->toDateString(),
            self::Year => Carbon::now()->{$method.'Years'}($value)->toDateString(),
        };
    }
}
