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
}
