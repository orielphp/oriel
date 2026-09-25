<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

/**
 * A date column and v5's comparisons in v5's registration order (is after, is before, is date, is
 * month, is year), with v5's relative-date mode and `time()`.
 *
 * v5 spells the relative mode as one Select('mode') inside `IsAfterOperator` and
 * `IsBeforeOperator` whose value hides sibling settings: `date` while relative, `preset` unless
 * relative, and the fused tense, value and unit group unless the preset is `custom`. That cannot
 * fit here: the boundary accepts exactly an operator's declared settings, so a settings list that
 * changes with another setting's value would make "exactly" conditional.
 *
 * So the mode is split into operators, three per direction, each with a fixed settings list.
 * `isAfter` and `isBefore` are the absolute mode, one `date` setting. `isAfterRelative` and
 * `isBeforeRelative` are the relative mode with a named preset, one `preset` setting.
 * `isAfterOffset` and `isBeforeOffset` are the relative mode with `custom`, the tense, value and
 * unit group always visible; `value` reuses SettingKind::Count (see offset()).
 *
 * `isDate`, `isMonth` and `isYear` have no relative reading in v5 and ignore `time()`; `isDate`
 * compiles to `whereDate` either way.
 */
final class DateConstraint extends Constraint
{
    private bool $hasTime = false;

    /**
     * v5's `time()`: the absolute setting's control becomes a datetime picker, `isAfter` and
     * `isBefore` compile to `where` instead of `whereDate`, and the relative presets and units
     * gain their time-only members. A plain bool rather than v5's `bool|Closure`, as `nullable()`
     * and `NumberConstraint::integer()` are.
     */
    public function time(bool $condition = true): static
    {
        $this->hasTime = $condition;

        return $this;
    }

    public function hasTime(): bool
    {
        return $this->hasTime;
    }

    protected function defaultOperators(): array
    {
        return [
            $this->absolute('isAfter', 'date.is_after.label', 'date.is_after.inverse_label', '>=', '<'),
            $this->relative('isAfterRelative', 'date.is_after_relative.label', 'date.is_after_relative.inverse_label', '>=', '<'),
            $this->offset('isAfterOffset', 'date.is_after_offset.label', 'date.is_after_offset.inverse_label', '>=', '<'),
            $this->absolute('isBefore', 'date.is_before.label', 'date.is_before.inverse_label', '<=', '>'),
            $this->relative('isBeforeRelative', 'date.is_before_relative.label', 'date.is_before_relative.inverse_label', '<=', '>'),
            $this->offset('isBeforeOffset', 'date.is_before_offset.label', 'date.is_before_offset.inverse_label', '<=', '>'),
            self::onIsDate(),
            self::onMonth(),
            self::onYear(),
        ];
    }

    /**
     * v5's absolute mode: one `date` setting, a datetime picker once `time()` is on, compiling to
     * `where` instead of `whereDate`. An instance method because the setting's kind and the
     * comparison depend on hasTime(), which may be called after construction, as for
     * `NumberConstraint::compare()`.
     */
    private function absolute(string $name, string $labelKey, string $inverseLabelKey, string $direct, string $inverted): Operator
    {
        $hasTime = $this->hasTime;

        return Operator::make(
            $name,
            $labelKey,
            $inverseLabelKey,
            [Setting::make(
                'date',
                $hasTime ? SettingKind::DateTime : SettingKind::Date,
                static fn (Constraint $constraint): DatePicker|DateTimePicker => $hasTime
                    ? DateTimePicker::make('date')->required()
                    : DatePicker::make('date')->required(),
            )],
            static function (Builder $query, string $column, array $settings, bool $inverse) use ($direct, $inverted, $hasTime): Builder {
                $date = $settings['date'];
                assert(is_string($date));

                $comparison = $inverse ? $inverted : $direct;

                return $hasTime
                    ? $query->where($column, $comparison, $date)
                    : $query->whereDate($column, $comparison, $date);
            },
        );
    }

    /**
     * v5's relative mode with a named preset: one `preset` setting over
     * `DatePreset::vocabulary()`. The comparison is `where` only when hasTime() and the preset's
     * own isTimeBased() both hold, as in v5: `past_month` on a datetime column still compares by
     * calendar day, because the past month names a day, not a moment.
     */
    private function relative(string $name, string $labelKey, string $inverseLabelKey, string $direct, string $inverted): Operator
    {
        $hasTime = $this->hasTime;

        return Operator::make(
            $name,
            $labelKey,
            $inverseLabelKey,
            [Setting::make(
                'preset',
                SettingKind::DatePresetKind,
                static fn (Constraint $constraint): Select => Select::make('preset')->options(self::presetOptions($hasTime))->required(),
            )],
            static function (Builder $query, string $column, array $settings, bool $inverse) use ($direct, $inverted, $hasTime): Builder {
                $preset = $settings['preset'];
                assert($preset instanceof DatePreset);

                $comparison = $inverse ? $inverted : $direct;
                $resolved = $preset->resolve();

                return ($hasTime && $preset->isTimeBased())
                    ? $query->where($column, $comparison, $resolved)
                    : $query->whereDate($column, $comparison, $resolved);
            },
        );
    }

    /**
     * v5's relative mode with `custom`, the tense, value and unit group, as its own operator with
     * all three settings always visible (see the class docblock).
     *
     * `value` reuses SettingKind::Count rather than a fourth numeric kind: v5 declares the same
     * bound, `numeric()->minValue(1)`, and never enforces it at compile time, which Count exists
     * to close.
     *
     * The comparison is `where` only when hasTime() and the chosen unit's isTimeUnit() both hold,
     * the unit-based twin of relative()'s preset check.
     */
    private function offset(string $name, string $labelKey, string $inverseLabelKey, string $direct, string $inverted): Operator
    {
        $hasTime = $this->hasTime;

        return Operator::make(
            $name,
            $labelKey,
            $inverseLabelKey,
            [
                Setting::make('tense', SettingKind::Tense, static fn (Constraint $constraint): Select => Select::make('tense')->options(self::tenseOptions())->required()),
                Setting::make('value', SettingKind::Count, static fn (Constraint $constraint): TextInput => TextInput::make('value')->placeholder('1')->required()),
                Setting::make('unit', SettingKind::DateUnitKind, static fn (Constraint $constraint): Select => Select::make('unit')->options(self::unitOptions($hasTime))->required()),
            ],
            static function (Builder $query, string $column, array $settings, bool $inverse) use ($direct, $inverted, $hasTime): Builder {
                $tense = $settings['tense'];
                $value = $settings['value'];
                $unit = $settings['unit'];
                assert(is_string($tense));
                assert(is_int($value));
                assert($unit instanceof DateUnit);

                $comparison = $inverse ? $inverted : $direct;
                $resolved = $unit->resolve($tense, $value);

                return ($hasTime && $unit->isTimeUnit())
                    ? $query->where($column, $comparison, $resolved)
                    : $query->whereDate($column, $comparison, $resolved);
            },
        );
    }

    /**
     * v5's equality comparison, unaffected by `time()` unlike `isAfter` and `isBefore`. Static
     * because nothing here depends on hasTime().
     */
    private static function onIsDate(): Operator
    {
        return Operator::make(
            'isDate',
            'date.is_date.label',
            'date.is_date.inverse_label',
            [Setting::make('date', SettingKind::Date, static fn (Constraint $constraint): DatePicker => DatePicker::make('date')->required())],
            static function (Builder $query, string $column, array $settings, bool $inverse): Builder {
                $date = $settings['date'];
                assert(is_string($date));

                return $query->whereDate($column, $inverse ? '!=' : '=', $date);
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
     * The month names in the active locale, as v5 does with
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

    /**
     * @return array<string, string>
     */
    private static function presetOptions(bool $hasTime): array
    {
        return self::translatedOptions(DatePreset::vocabulary($hasTime));
    }

    /**
     * v5's inline filter: every unit unless it is a time unit and the constraint carries no time.
     *
     * @return array<string, string>
     */
    private static function unitOptions(bool $hasTime): array
    {
        return self::translatedOptions(array_filter(
            DateUnit::cases(),
            static fn (DateUnit $unit): bool => $hasTime || ! $unit->isTimeUnit(),
        ));
    }

    /**
     * @return array<string, string>
     */
    private static function tenseOptions(): array
    {
        return [
            'past' => self::chrome('query-builder.date.tenses.past'),
            'future' => self::chrome('query-builder.date.tenses.future'),
        ];
    }
}
