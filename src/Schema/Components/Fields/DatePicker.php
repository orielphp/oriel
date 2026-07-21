<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use DateTimeInterface;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Concerns\HasPlaceholder;

/**
 * A date field (ADR-0027 D4). The wire value is always an ISO Y-m-d string
 * regardless of how it renders. It mirrors Filament's native() flag: the
 * default is the browser's native date input, and native(false) elects a
 * vendored calendar. The flag is omitted at its true default and emitted only
 * when the calendar is chosen. It is date only, so no timezone is carried.
 */
final class DatePicker extends Field
{
    use HasPlaceholder;

    /** The caption layouts the vendored calendar understands (ADR-0027 date amendment). */
    private const array CAPTION_LAYOUTS = ['month-and-year', 'month-only', 'year-only'];

    /**
     * The initial date, an ISO Y-m-d string. An unset default (this method
     * never called) means no initial value, so the empty string is omitted per
     * ADR-0002 canonical form.
     */
    public function default(string|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, '');
    }

    /**
     * ADR-0029 fill: a date instance (an Eloquent date cast or accessor)
     * formats to the ISO wire shape; a string passes through as-is; anything
     * else is ignored.
     */
    protected function fillDefault(mixed $value): void
    {
        if ($value instanceof DateTimeInterface) {
            $this->default($value->format('Y-m-d'));

            return;
        }

        if (is_string($value)) {
            $this->default($value);
        }
    }

    /**
     * Whether the browser's native date input renders (the default) or, when
     * false, the vendored calendar. Omitted at its true default and emitted
     * only when the calendar is elected, so a native DatePicker carries no flag.
     */
    public function native(bool|Closure $native = true): static
    {
        return $this->propUnlessResolved('native', $native, true);
    }

    /**
     * The earliest selectable date, an ISO Y-m-d string, mapped from Filament's
     * minDate(). Rendered as the native input's min attribute or the calendar's
     * lower bound.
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
     * and cannot be format controlled, so this is inert on a native DatePicker
     * (ADR-0027 D4).
     */
    public function displayFormat(string|Closure $format): static
    {
        return $this->prop('displayFormat', $format);
    }

    /**
     * Opts the calendar caption into month and year dropdown selectors (ADR-0027
     * date amendment), so a far-off date such as a birthday is reachable in a
     * couple of clicks instead of many prev/next presses. One of
     * `month-and-year`, `month-only`, or `year-only`; the bare call chooses the
     * month-and-year pair. The browser owns the native input's own calendar, so
     * this is inert unless native(false) elects the vendored calendar. Omitted
     * from the wire when never called (the plain prev/next heading).
     */
    public function captionLayout(string|Closure $layout = 'month-and-year'): static
    {
        if (is_string($layout) && ! in_array($layout, self::CAPTION_LAYOUTS, true)) {
            throw new InvalidArgumentException(sprintf(
                'DatePicker caption layout must be one of %s, got "%s".',
                implode(', ', self::CAPTION_LAYOUTS),
                $layout,
            ));
        }

        return $this->prop('captionLayout', $layout);
    }

    protected function type(): string
    {
        return 'date-picker';
    }
}
