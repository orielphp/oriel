<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

/**
 * A date column and the five comparisons v5 offers (ADR-0054 D1), in v5's
 * registration order: is after, is before, is date, is month, is year
 * (`Constraints/DateConstraint.php:34-49`, v5.7.6).
 *
 * ABSOLUTE mode only in this slice, which is a deliberate cut and the largest
 * one inside a shipped family. v5's `IsAfterOperator` / `IsBeforeOperator`
 * carry a second mode: a `Select('mode')` of absolute or relative, 27 named
 * relative presets, and a fused tense / value / unit group for a custom one
 * (`DateConstraint/Operators/IsAfterOperator.php:75-134`, v5.7.6). That
 * machinery is most of the family's weight and none of its shape, so the five
 * operators ship whole in their absolute form and the relative mode is filed.
 * A rule naming a mode is refused by the boundary like any undeclared setting,
 * so the cut cannot be silently crossed from the client.
 *
 * v5's `time()` (which switches after/before from `whereDate` to a plain
 * `where` against a datetime, and the control to a datetime picker) is filed
 * alongside it: the boundary's Date kind accepts `Y-m-d` alone, so the same
 * refusal covers it.
 */
final class DateConstraint extends Constraint
{
    protected function defaultOperators(): array
    {
        return [
            self::onDate('isAfter', 'date.is_after.label', 'date.is_after.inverse_label', '>=', '<'),
            self::onDate('isBefore', 'date.is_before.label', 'date.is_before.inverse_label', '<=', '>'),
            self::onDate('isDate', 'date.is_date.label', 'date.is_date.inverse_label', '=', '!='),
            self::onMonth(),
            self::onYear(),
        ];
    }

    private static function onDate(string $name, string $labelKey, string $inverseLabelKey, string $direct, string $inverted): Operator
    {
        return Operator::make(
            $name,
            $labelKey,
            $inverseLabelKey,
            [Setting::make('date', SettingKind::Date, static fn (Constraint $constraint): DatePicker => DatePicker::make('date')->required())],
            static function (Builder $query, string $column, array $settings, bool $inverse) use ($direct, $inverted): Builder {
                $date = $settings['date'];
                assert(is_string($date));

                return $query->whereDate($column, $inverse ? $inverted : $direct, $date);
            },
        );
    }

    private static function onMonth(): Operator
    {
        return Operator::make(
            'isMonth',
            'date.is_month.label',
            'date.is_month.inverse_label',
            [Setting::make(
                'month',
                SettingKind::Month,
                static fn (Constraint $constraint): Select => Select::make('month')->options(self::monthOptions())->required(),
            )],
            static function (Builder $query, string $column, array $settings, bool $inverse): Builder {
                $month = $settings['month'];
                assert(is_int($month));

                return $query->whereMonth($column, $inverse ? '!=' : '=', $month);
            },
        );
    }

    private static function onYear(): Operator
    {
        return Operator::make(
            'isYear',
            'date.is_year.label',
            'date.is_year.inverse_label',
            [Setting::make('year', SettingKind::Year, static fn (Constraint $constraint): TextInput => TextInput::make('year')->required())],
            static function (Builder $query, string $column, array $settings, bool $inverse): Builder {
                $year = $settings['year'];
                assert(is_int($year));

                return $query->whereYear($column, $inverse ? '!=' : '=', $year);
            },
        );
    }

    /**
     * The month names in the active locale, which is what v5 does with
     * `now()->setMonth($month)->getTranslatedMonthName()`.
     *
     * @return array<int, string>
     */
    private static function monthOptions(): array
    {
        $options = [];

        foreach (range(1, 12) as $month) {
            $options[$month] = Carbon::create(2000, $month, 1)?->getTranslatedMonthName() ?? (string) $month;
        }

        return $options;
    }
}
