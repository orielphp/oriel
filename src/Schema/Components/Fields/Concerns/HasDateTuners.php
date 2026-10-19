<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;
use DateTimeInterface;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Support\DateDisplayFormat;

/**
 * The date half of the calendar tuning shared by DatePicker and DateTimePicker. A trait rather
 * than v5's DateTimePicker base, which gives each leaf dead methods gated on hasTime()/hasDate().
 */
trait HasDateTuners
{
    private const array CAPTION_LAYOUTS = ['month-and-year', 'month-only', 'year-only'];

    /**
     * An ISO Y-m-d string or a date instance: the native input's min, or the calendar's lower
     * bound. Also `after_or_equal:` under composition, as in v5.
     */
    public function minDate(string|DateTimeInterface|Closure $date): static
    {
        return $this->prop('minDate', self::isoDate($date));
    }

    /** As minDate(), inclusive of the whole day: `before_or_equal:` under composition. */
    public function maxDate(string|DateTimeInterface|Closure $date): static
    {
        return $this->prop('maxDate', self::isoDate($date));
    }

    /**
     * PHP date tokens for the calendar's display only; the stored value is HasStorageFormat's.
     * Inert on a native input, as in v5. A literal format is checked here; a closure is the
     * author's responsibility.
     */
    public function displayFormat(string|Closure $format): static
    {
        if (is_string($format)) {
            DateDisplayFormat::guard($format);
        }

        return $this->prop('displayFormat', $format);
    }

    /**
     * Month and year dropdowns in the calendar caption: `month-and-year` (the bare call),
     * `month-only` or `year-only`. Inert unless native(false).
     */
    public function captionLayout(string|Closure $layout = 'month-and-year'): static
    {
        if (is_string($layout) && ! in_array($layout, self::CAPTION_LAYOUTS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Caption layout must be one of %s, got "%s".',
                implode(', ', self::CAPTION_LAYOUTS),
                $layout,
            ));
        }

        return $this->prop('captionLayout', $layout);
    }

    /** v5's closeOnDateSelection(). Inert on a native input, whose panel the browser owns. */
    public function closeOnDateSelection(bool|Closure $condition = true): static
    {
        return $this->propUnless('closeOnDateSelection', $condition, false);
    }

    /** An ISO Y-m-d string or a date instance. */
    public function defaultFocusedDate(string|DateTimeInterface|Closure $date): static
    {
        return $this->prop('defaultFocusedDate', self::isoDate($date));
    }

    /**
     * A set of days, separate from the minDate()/maxDate() range as in v5. A list crosses the
     * wire; the renderer builds reka's isDateDisabled predicate from it.
     *
     * @param  list<string>|Closure  $dates
     */
    public function disabledDates(array|Closure $dates): static
    {
        return $this->prop('disabledDates', $dates);
    }

    /**
     * v5's vocabulary: 1 (Monday) to 7 (Sunday), 0 also Sunday; null restores the Monday default.
     * v5 silently nulls an out-of-range day; this refuses it.
     */
    public function firstDayOfWeek(int|Closure|null $day): static
    {
        return $this->prop('firstDayOfWeek', $day instanceof Closure ? $day : self::weekday($day));
    }

    private static function weekday(mixed $day): ?int
    {
        if ($day !== null && (! is_int($day) || $day < 0 || $day > 7)) {
            throw new InvalidArgumentException(sprintf(
                'The first day of the week is 1 (Monday) through 7 (Sunday), with 0 also accepted as Sunday; got %s.',
                is_int($day) ? $day : get_debug_type($day),
            ));
        }

        return $day;
    }

    public function weekStartsOnMonday(): static
    {
        return $this->firstDayOfWeek(1);
    }

    public function weekStartsOnSunday(): static
    {
        return $this->firstDayOfWeek(7);
    }

    /** Lets a conditional chain undo an earlier call, as v5's null does. */
    public function resetFirstDayOfWeek(): static
    {
        return $this->firstDayOfWeek(null);
    }

    /**
     * A BCP 47 tag for month and weekday names. Absent, the reader's browser locale decides (v5
     * uses the server's app locale).
     */
    public function locale(string|Closure $locale): static
    {
        return $this->prop('locale', $locale);
    }

    /**
     * The date props as the wire carries them, a closure's date instance included, and a closure
     * weekday checked.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    protected function withIsoDates(array $props): array
    {
        foreach (['minDate', 'maxDate', 'defaultFocusedDate'] as $key) {
            if (array_key_exists($key, $props)) {
                $props[$key] = self::isoDate($props[$key]);
            }
        }

        // A closure weekday is checked when it resolves.
        if (array_key_exists('firstDayOfWeek', $props)) {
            $props['firstDayOfWeek'] = self::weekday($props['firstDayOfWeek']);
        }

        return $props;
    }

    /**
     * The bounds as rules. The renderer lets the reader pick any time on the last day, so a
     * datetime's upper bound runs to its end.
     *
     * @return list<string>
     */
    protected function dateBoundRules(string $endOfDay = ''): array
    {
        $bag = $this->evaluationBag();
        $rules = [];

        foreach (['minDate' => 'after_or_equal:%s', 'maxDate' => 'before_or_equal:%s'.$endOfDay] as $prop => $rule) {
            $date = self::isoDate($this->evaluate($this->propValue($prop), $bag));

            if (is_string($date) && $date !== '') {
                $rules[] = sprintf($rule, $date);
            }
        }

        return $rules;
    }

    private static function isoDate(mixed $date): mixed
    {
        return $date instanceof DateTimeInterface ? $date->format('Y-m-d') : $date;
    }
}
