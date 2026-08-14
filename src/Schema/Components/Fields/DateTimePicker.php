<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use DateTimeInterface;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanBeNative;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasDateTuners;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasStorageFormat;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasTimeTuners;
use Oriel\Oriel\Schema\Concerns\HasAffixes;
use Oriel\Oriel\Schema\Concerns\HasPlaceholder;

/**
 * A date-and-time field (ADR-0049, riding ADR-0027's leaf-field shape). The
 * wire value is a local datetime string with no timezone, and WHICH one is the
 * storage-format contract ADR-0066 settled: `Y-m-d H:i:s` by default, matching
 * Filament v5's own `getFormat()`, shortened to `Y-m-d H:i` by `seconds(false)`
 * exactly as v5 shortens it, and switchable to the `T`-separated form the HTML5
 * control emits through `format()`. See HasStorageFormat for why the default is
 * derived rather than fixed and what the FormRequest therefore owes.
 *
 * BREAKING in ADR-0066: this field's state used to hold `Y-m-d\TH:i:s`
 * unconditionally. The separator moved to v5's, which is also Carbon's
 * `toDateTimeString()` and a MySQL `DATETIME` literal, and which is what
 * RuleTree's own datetime boundary had always demanded — the two halves had
 * disagreed on that one character since ADR-0054, breaking
 * `DateConstraint::time()` end to end.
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
    use HasStorageFormat;
    use HasTimeTuners;

    /**
     * The initial date and time, a string in whichever format() this field
     * declares (by default `Y-m-d H:i:s`). An unset default (this method never
     * called) means no initial value, so the empty string is omitted per
     * ADR-0002 canonical form.
     */
    public function default(string|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, '');
    }

    /**
     * ADR-0029 fill: a date-time instance (an Eloquent datetime cast or
     * accessor) formats to this field's declared storage format; a string
     * passes through as-is, since the application's own column may already
     * hold it; anything else is ignored.
     */
    protected function fillDefault(mixed $value): void
    {
        if ($value instanceof DateTimeInterface) {
            $this->default($value->format($this->storageFormat()));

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
        $this->guardStorageFormat();

        return parent::resolveProps() + $this->affixProps() + $this->storageFormatProps();
    }

    /**
     * v5's own two storage formats for a date-and-time field, plus the
     * `T`-separated pair the native `datetime-local` control reads back.
     *
     * @return list<string>
     */
    protected function storageFormats(): array
    {
        return ['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i'];
    }

    protected function derivedStorageFormat(): string
    {
        return $this->secondsAreShown() ? 'Y-m-d H:i:s' : 'Y-m-d H:i';
    }
}
