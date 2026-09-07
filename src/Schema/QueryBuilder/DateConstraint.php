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
 * A date column and the comparisons v5 offers (ADR-0054 D1), in v5's
 * registration order: is after, is before, is date, is month, is year
 * (`Constraints/DateConstraint.php:34-49`, v5.7.6), with v5's relative-date
 * mode and `time()` now shipped alongside the absolute form this family
 * started with.
 *
 * v5 spells the relative mode as ONE Select('mode') inside `IsAfterOperator` /
 * `IsBeforeOperator` — absolute or relative — whose value HIDES its sibling
 * settings: `date` while relative, `preset` unless relative, and the fused
 * tense/value/unit group unless the preset is `custom`
 * (`DateConstraint/Operators/IsAfterOperator.php:75-134`, v5.7.6). That does
 * not fit here. ADR-0054 D2's boundary accepts EXACTLY an operator's declared
 * settings, no more and no fewer (`RuleTree::parseSettings()`'s docblock), so
 * a settings list that changes with another setting's value would make
 * "exactly" conditional on a value — the one thing the whole-tree refusal
 * depends on not being (the same reason Aggregate's blank mode was refused
 * rather than ported, see Aggregate's own docblock).
 *
 * So the mode is split into OPERATORS instead, three per direction, each with
 * a FIXED settings list:
 *
 *  - `isAfter` / `isBefore` — v5's absolute mode, one `date` setting.
 *  - `isAfterRelative` / `isBeforeRelative` — v5's relative mode with a NAMED
 *    preset, one `preset` setting over `DatePreset`'s vocabulary.
 *  - `isAfterOffset` / `isBeforeOffset` — v5's relative mode with `custom`
 *    selected, i.e. the fused tense/value/unit group, ALWAYS all three
 *    visible rather than fused-and-hidden. `value` reuses SettingKind::Count
 *    rather than growing a fourth numeric kind (see offset()'s docblock).
 *
 * `isDate`, `isMonth` and `isYear` are UNCHANGED. Verified by reading
 * `IsDateOperator.php`, `IsMonthOperator.php` and `IsYearOperator.php`
 * (v5.7.6) whole: none references `mode`, `preset`, or `hasTime()` anywhere,
 * so v5 gives this trio no relative reading and `time()` has no effect on
 * them either. `isDate`'s equality compiles to `whereDate` unconditionally in
 * both v5 and here, whether or not the constraint carries time.
 */
final class DateConstraint extends Constraint
{
    private bool $hasTime = false;

    /**
     * v5's `time()` (`Constraints/DateConstraint.php:22-27`, v5.7.6): the
     * absolute setting's control becomes a datetime picker, `isAfter` /
     * `isBefore` compile to `where` instead of `whereDate`, and the relative
     * family's preset/unit vocabularies gain their time-only members. Plain
     * bool rather than v5's `bool|Closure`, matching how `nullable()` and
     * `NumberConstraint::integer()` already declare this package's flags.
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
     * v5's absolute mode (`IsAfterOperator.php:90-94`, v5.7.6): one `date`
     * setting, a datetime picker instead of a date picker once `time()` is
     * on, compiling to `where` instead of `whereDate` (`apply()` lines
     * 213-217). An instance method, not a static one, because both the
     * setting's KIND and the compiled comparison depend on hasTime(), which
     * an author may call after construction — the same reason
     * `NumberConstraint::compare()` is an instance method.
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
     * v5's relative mode with a NAMED preset selected (`getFormSchema()` lines
     * 95-102, v5.7.6): one `preset` setting over `DatePreset::vocabulary()`.
     * Whether the compiled comparison is `where` or `whereDate` reproduces
     * `apply()`'s own condition (lines 196-204) exactly: hasTime() AND the
     * preset's OWN isTimeBased(), not hasTime() alone — `past_month` on a
     * datetime column still compares by calendar day, because "the past
     * month" names a day, not a moment.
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
     * v5's relative mode with `custom` selected, the fused tense/value/unit
     * group (`getFormSchema()` lines 103-132, v5.7.6), shipped as its own
     * operator with all three settings ALWAYS visible rather than fused and
     * conditionally hidden — see the class docblock for why.
     *
     * `value` reuses SettingKind::Count instead of a fourth numeric kind: v5
     * declares the identical bound on it, `numeric()->minValue(1)`
     * (`IsAfterOperator.php:114-118`, v5.7.6), and never enforces it at
     * compile time either, which is the exact shape Count already exists to
     * close (see SettingKind::Count's own docblock).
     *
     * Whether the comparison is `where` or `whereDate` reproduces `apply()`'s
     * condition for the `custom` branch: hasTime() AND the chosen UNIT's own
     * isTimeUnit(), the unit-based twin of relative()'s preset-based check.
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
     * v5's equality comparison (`IsDateOperator.php`, v5.7.6): unaffected by
     * `time()`, unlike its `isAfter` / `isBefore` siblings — see the class
     * docblock. Static, unlike absolute()/relative()/offset(), because
     * nothing here depends on hasTime().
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

    /**
     * @return array<string, string>
     */
    private static function presetOptions(bool $hasTime): array
    {
        return self::translatedOptions(DatePreset::vocabulary($hasTime));
    }

    /**
     * v5's own inline filter (`IsAfterOperator.php:121-126`, v5.7.6): every
     * unit unless it is a time unit and the constraint carries no time.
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
        // NOT routed through chrome(). The seam is an instance method and this
        // option builder is static, like its three siblings above and like
        // Constraint::translatedOptions() they delegate to. A static context is
        // the third root cause of a direct call, beside the missing seam and
        // the missing replacement parameter this session fixed.
        return [
            'past' => (string) trans('oriel::query-builder.date.tenses.past'),
            'future' => (string) trans('oriel::query-builder.date.tenses.future'),
        ];
    }
}
