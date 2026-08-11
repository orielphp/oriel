<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use DateTimeInterface;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanBeNative;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasTimeTuners;
use Oriel\Oriel\Schema\Concerns\HasAffixes;
use Oriel\Oriel\Schema\Concerns\HasPlaceholder;

/**
 * A time-only field (ADR-0049). The wire value is always an ISO `H:i:s`
 * string regardless of how it renders, carrying no date and no timezone.
 *
 * It shares its seconds and step tuners with DateTimePicker through
 * HasTimeTuners, and its native switch with both siblings through CanBeNative:
 * v5 sits that flag on the DateTimePicker base and lets getType() pick `time`
 * from it, so a native `<input type="time">` is this field's DEFAULT rendering
 * there and here.
 *
 * What it carries none of is DatePicker's genuinely date-shaped tuners: no
 * min/max date, no display format, no caption layout. None of them mean
 * anything without a date component, so this class does not use HasDateTuners
 * at all, unlike v5's own TimePicker, which inherits all of them dead from its
 * DateTimePicker base.
 */
final class TimePicker extends Field
{
    use CanBeNative;
    use HasAffixes;
    use HasPlaceholder;
    use HasTimeTuners;

    /**
     * The initial time, an ISO `H:i:s` string. An unset default (this method
     * never called) means no initial value, so the empty string is omitted
     * per ADR-0002 canonical form.
     */
    public function default(string|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, '');
    }

    /**
     * ADR-0029 fill: a date-time instance (an Eloquent time cast or
     * accessor) formats to the ISO time-only wire shape; a string passes
     * through as-is; anything else is ignored.
     */
    protected function fillDefault(mixed $value): void
    {
        if ($value instanceof DateTimeInterface) {
            $this->default($value->format('H:i:s'));

            return;
        }

        if (is_string($value)) {
            $this->default($value);
        }
    }

    protected function type(): string
    {
        return 'time-picker';
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        return parent::resolveProps() + $this->affixProps();
    }
}
