<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;
use InvalidArgumentException;

/**
 * The date half of the calendar tuning surface, shared by DatePicker and
 * DateTimePicker (ADR-0027 D4, extended by ADR-0049): the native-vs-vendored
 * render mode, the selectable range, the calendar's display format, and its
 * caption layout. TimePicker has no date component at all, so it does not use
 * this trait.
 *
 * Extracted from DatePicker rather than reached through v5's own inheritance
 * (DatePicker/TimePicker both extending a DateTimePicker base) because that
 * shape carries dead methods gated on hasTime()/hasDate() that never fire on
 * the leaf class. A shared trait lets DatePicker keep exactly the surface it
 * renders and nothing else.
 */
trait HasDateTuners
{
    /** The caption layouts the vendored calendar understands (ADR-0027 date amendment). */
    private const array CAPTION_LAYOUTS = ['month-and-year', 'month-only', 'year-only'];

    /**
     * The PHP date() tokens displayFormat() understands (ADR-0066 D2), mirroring
     * the renderer's own bounded set in `lib/temporalDisplay.ts`. Day and month
     * numbers and names, the two year widths, both hour clocks with a meridiem,
     * minutes and seconds. Anything else is refused rather than rendered as a
     * literal letter inside a date, which is what an unbounded engine would do
     * with a token the client cannot compute.
     */
    private const string DISPLAY_TOKENS = 'djmnMFYyDlHGishgAa';

    /**
     * The earliest selectable date, an ISO Y-m-d string, mapped from
     * Filament's minDate(). Rendered as the native input's min attribute or
     * the calendar's lower bound.
     */
    public function minDate(string|Closure $date): static
    {
        return $this->prop('minDate', $date);
    }

    /**
     * The latest selectable date, an ISO Y-m-d string, mapped from Filament's
     * maxDate().
     */
    public function maxDate(string|Closure $date): static
    {
        return $this->prop('maxDate', $date);
    }

    /**
     * The display format for the calendar rendering (PHP date tokens, matching
     * Filament's displayFormat()). The native input's display is browser owned
     * and cannot be format controlled, so this is inert on a native field
     * (ADR-0027 D4) — which is parity rather than a divergence, since v5's only
     * read of `getDisplayFormat()` sits inside its own non-native branch.
     *
     * DISPLAY ONLY. It never touches what the field stores; that is the storage
     * format's job (HasStorageFormat, ADR-0066), and this is the setter to reach
     * for when a reader wants `d/m/Y` while the column keeps its ISO date.
     *
     * ADR-0066 D2 made this prop REAL. It shipped in ADR-0027 and was read by
     * nothing at all for three records, while the parity row and the docs both
     * described it working, so a format an author declared was silently dropped
     * and the trigger kept rendering a locale medium date.
     *
     * A literal format is checked here, as captionLayout() checks its literal;
     * a Closure cannot be compared before it runs, so it passes and its tokens
     * are the author's own responsibility.
     */
    public function displayFormat(string|Closure $format): static
    {
        if (is_string($format)) {
            self::guardDisplayTokens($format);
        }

        return $this->prop('displayFormat', $format);
    }

    /**
     * Refuses a token the renderer cannot compute, honouring the backslash escape
     * PHP's own date() uses, so `\a\t H:i` renders a literal "at".
     */
    private static function guardDisplayTokens(string $format): void
    {
        for ($index = 0; $index < strlen($format); $index++) {
            $character = $format[$index];

            if ($character === '\\') {
                $index++;

                continue;
            }

            if (ctype_alpha($character) && ! str_contains(self::DISPLAY_TOKENS, $character)) {
                throw new InvalidArgumentException(sprintf(
                    'Display format token "%s" is not supported; displayFormat() accepts %s, plus a backslash escape for a literal. Filament converts the whole PHP token set for its own client; this bounds it to what the renderer can compute and refuses the rest rather than rendering the letter into the date.',
                    $character,
                    implode(' ', str_split(self::DISPLAY_TOKENS)),
                ));
            }
        }
    }

    /**
     * Opts the calendar caption into month and year dropdown selectors
     * (ADR-0027 date amendment), so a far-off date such as a birthday is
     * reachable in a couple of clicks instead of many prev/next presses. One
     * of `month-and-year`, `month-only`, or `year-only`; the bare call
     * chooses the month-and-year pair. The browser owns the native input's
     * own calendar, so this is inert unless native(false) elects the
     * vendored calendar. Omitted from the wire when never called (the plain
     * prev/next heading).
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

    /**
     * Dismiss the calendar as soon as a day is chosen, mirroring v5's
     * `closeOnDateSelection()`. Omitted from the wire at its false default.
     *
     * Inert on a native input for the same reason every tuner below is: the
     * browser owns that picker's panel and its dismissal, which is why v5's own
     * copy is gated behind the calendar it renders (`DateTimePicker.php:245`).
     */
    public function closeOnDateSelection(bool|Closure $condition = true): static
    {
        return $this->propUnless('closeOnDateSelection', $condition, false);
    }

    /**
     * The month the calendar opens on when the field has no value yet, as an
     * ISO Y-m-d string. v5 accepts a Carbon too; the wire carries ISO strings
     * and nothing else (ADR-0066), so a Carbon is the application's to format.
     */
    public function defaultFocusedDate(string|Closure $date): static
    {
        return $this->prop('defaultFocusedDate', $date);
    }

    /**
     * Individual days the reader cannot choose, as ISO Y-m-d strings. This is a
     * SET of dates rather than a range: `minDate()`/`maxDate()` already carry
     * the range, and v5 keeps the two separate for the same reason.
     *
     * The renderer turns the list into the predicate the vendored calendar
     * wants, because reka types `isDateDisabled` as a matcher function rather
     * than an array. A list is what crosses the wire, since a predicate cannot.
     *
     * @param  list<string>|Closure  $dates
     */
    public function disabledDates(array|Closure $dates): static
    {
        return $this->prop('disabledDates', $dates);
    }

    /**
     * Which weekday the calendar's grid starts on, in v5's own vocabulary:
     * 1 is Monday through 7 for Sunday, with 0 accepted as Sunday too because
     * v5's client treats it that way (`date-time-picker.js:364`). Null restores
     * the default, which is Monday in v5 (`DateTimePicker.php:663-666`).
     *
     * DIVERGENCE, and it is the refusal rather than the silence: v5 SILENTLY
     * coerces an out-of-range day to null (`:378-387`), so `firstDayOfWeek(9)`
     * there is a no-op the author never hears about. This refuses it by name,
     * which is the line `captionLayout()` above already draws.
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

    /** `firstDayOfWeek(1)`, spelled the way v5 spells it. */
    public function weekStartsOnMonday(): static
    {
        return $this->firstDayOfWeek(1);
    }

    /** `firstDayOfWeek(7)`, spelled the way v5 spells it. */
    public function weekStartsOnSunday(): static
    {
        return $this->firstDayOfWeek(7);
    }

    /**
     * Back to the default first day, which is what v5's own sugar does by
     * passing null (`DateTimePicker.php:447-452`). Worth having because a
     * conditional chain otherwise has no way to undo an earlier call.
     */
    public function resetFirstDayOfWeek(): static
    {
        return $this->firstDayOfWeek(null);
    }

    /**
     * The BCP 47 tag the calendar formats its month and weekday names with.
     * Absent, the reader's own browser locale decides, which is the more useful
     * default for a client-rendered calendar than v5's server-side app locale.
     */
    public function locale(string|Closure $locale): static
    {
        return $this->prop('locale', $locale);
    }
}
