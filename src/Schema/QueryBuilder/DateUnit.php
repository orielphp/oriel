<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Illuminate\Support\Carbon;

/**
 * v5's `DateConstraint\DateUnit`: the eight units the offset operators pick from, in v5's
 * declaration order. v5 filters `DateUnit::cases()` inline rather than through an options method,
 * so there is no `vocabulary()` here.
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
     * v5's `isTimeUnit()`: second, minute and hour, the units a date-only column cannot express
     * and a constraint without time() does not offer.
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
     * v5's `resolveCustomRelativeDate()` arm for this unit: `$tense` picks `add` or `sub`, and the
     * five non-time units end in `toDateString()` where the three time units end in
     * `toDateTimeString()`. `$tense` is a plain string because the boundary (`RuleTree::coerce()`,
     * SettingKind::Tense) has already checked it is "past" or "future".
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
