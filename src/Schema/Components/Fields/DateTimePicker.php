<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use DateTimeInterface;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanBeNative;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasDateTuners;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasTimeTuners;
use Oriel\Oriel\Schema\Concerns\HasAffixes;
use Oriel\Oriel\Schema\Concerns\HasPlaceholder;

/**
 * A date-and-time field (ADR-0049, riding ADR-0027's leaf-field shape). The
 * wire value is always an ISO local datetime string (`Y-m-d\TH:i:s`, no
 * timezone), matching the native `datetime-local` input's own value format
 * regardless of how the field renders.
 *
 * v5 reaches DateTimePicker by having DatePicker and TimePicker both extend a
 * DateTimePicker base that gates every method behind hasDate()/hasTime(), so
 * DatePicker inherits dead time methods it can never trigger and TimePicker
 * inherits dead date methods it can never trigger. Oriel does not reproduce
 * that inheritance: this class needs both halves and carries both, through
 * the two shared concern traits DatePicker and TimePicker also use, so each
 * leaf keeps exactly the surface it renders.
 */
final class DateTimePicker extends Field
{
    use CanBeNative;
    use HasAffixes;
    use HasDateTuners;
    use HasPlaceholder;
    use HasTimeTuners;

    /**
     * The initial date and time, an ISO local string (`Y-m-d\TH:i:s`). An
     * unset default (this method never called) means no initial value, so
     * the empty string is omitted per ADR-0002 canonical form.
     */
    public function default(string|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, '');
    }

    /**
     * ADR-0029 fill: a date-time instance (an Eloquent datetime cast or
     * accessor) formats to the ISO local wire shape; a string passes through
     * as-is; anything else is ignored.
     */
    protected function fillDefault(mixed $value): void
    {
        if ($value instanceof DateTimeInterface) {
            $this->default($value->format('Y-m-d\TH:i:s'));

            return;
        }

        if (is_string($value)) {
            $this->default($value);
        }
    }

    protected function type(): string
    {
        return 'date-time-picker';
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        return parent::resolveProps() + $this->affixProps();
    }
}
