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
     * The display format for the calendar rendering (PHP date tokens,
     * matching Filament's displayFormat()). The native input's display is
     * browser owned and cannot be format controlled, so this is inert on a
     * native field (ADR-0027 D4).
     */
    public function displayFormat(string|Closure $format): static
    {
        return $this->prop('displayFormat', $format);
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
}
