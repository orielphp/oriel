<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Support\DateDisplayFormat;

/**
 * The date half of the calendar tuning shared by DatePicker and DateTimePicker. A trait rather
 * than v5's DateTimePicker base, which gives each leaf dead methods gated on hasTime()/hasDate().
 */
trait HasDateTuners
{
    private const array CAPTION_LAYOUTS = ['month-and-year', 'month-only', 'year-only'];

    /** An ISO Y-m-d string: the native input's min, or the calendar's lower bound. */
    public function minDate(string|Closure $date): static
    {
        return $this->prop('minDate', $date);
    }

    /** An ISO Y-m-d string. */
    public function maxDate(string|Closure $date): static
    {
        return $this->prop('maxDate', $date);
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

    /** An ISO Y-m-d string; a Carbon (accepted by v5) is the application's to format. */
    public function defaultFocusedDate(string|Closure $date): static
    {
        return $this->prop('defaultFocusedDate', $date);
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
    public function firstDayOfWeek(?int $day): static
    {
        if ($day !== null && ($day < 0 || $day > 7)) {
            throw new InvalidArgumentException(sprintf(
                'The first day of the week is 1 (Monday) through 7 (Sunday), with 0 also accepted as Sunday; got %d.',
                $day,
            ));
        }

        return $this->prop('firstDayOfWeek', $day);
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
}
