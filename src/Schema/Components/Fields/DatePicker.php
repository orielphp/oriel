<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use DateTimeInterface;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanBeNative;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasDateTuners;
use Oriel\Oriel\Schema\Concerns\HasAffixes;
use Oriel\Oriel\Schema\Concerns\HasPlaceholder;

/**
 * A date field (ADR-0027 D4). The wire value is always an ISO Y-m-d string
 * regardless of how it renders. It mirrors Filament's native() flag: the
 * default is the browser's native date input, and native(false) elects a
 * vendored calendar. The flag is omitted at its true default and emitted only
 * when the calendar is chosen. It is date only, so no timezone is carried.
 *
 * DIVERGENCE (ADR-0066): this field carries NO format(), where v5's DatePicker
 * inherits one from the DateTimePicker it extends. Under ADR-0066's bounded
 * storage vocabulary a date-only field has exactly one legal storage shape,
 * `Y-m-d` — v5's own derived default and the only value a one-member vocabulary
 * could offer — so a setter here would be a no-op with a guard attached. A
 * legacy column holding `d/m/Y` is the case this refuses, and it is refused
 * deliberately: rearranging a stored date is a presentation concern that
 * displayFormat() covers for the reader, and a conversion the application's own
 * accessor covers for the column. Same reasoning as ADR-0049 declining to give
 * TimePicker the date tuners it cannot render: each leaf keeps exactly the
 * surface it has.
 *
 * native(), minDate(), maxDate(), displayFormat(), and captionLayout() live on
 * the shared HasDateTuners concern (ADR-0049), reused as-is by DateTimePicker.
 */
final class DatePicker extends Field
{
    use CanBeNative;
    use HasAffixes;
    use HasDateTuners;
    use HasPlaceholder;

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

    protected function type(): string
    {
        return 'date-picker';
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        return parent::resolveProps() + $this->affixProps();
    }
}
