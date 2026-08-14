<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use DateTimeInterface;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanBeNative;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasStorageFormat;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasTimeTuners;
use Oriel\Oriel\Schema\Concerns\HasAffixes;
use Oriel\Oriel\Schema\Concerns\HasPlaceholder;

/**
 * A time-only field (ADR-0049). The wire value carries no date and no timezone,
 * and its shape is the storage-format contract ADR-0066 settled: `H:i:s` by
 * default, matching Filament v5's own `getFormat()`, shortened to `H:i` by
 * `seconds(false)` exactly as v5 shortens it. See HasStorageFormat for why the
 * default is derived rather than fixed and what the FormRequest therefore owes.
 *
 * BREAKING in ADR-0066: `seconds(false)` used to leave the stored string at
 * full `H:i:s` precision, writing `:00` for a unit the reader could not set.
 * It now shortens storage, as v5 does, so a `seconds(false)` field's
 * `date_format` rule is `H:i`.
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
    use HasStorageFormat;
    use HasTimeTuners;

    /**
     * The initial time, a string in whichever format() this field declares (by
     * default `H:i:s`). An unset default (this method never called) means no
     * initial value, so the empty string is omitted per ADR-0002 canonical form.
     */
    public function default(string|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, '');
    }

    /**
     * ADR-0029 fill: a date-time instance (an Eloquent time cast or accessor)
     * formats to this field's declared storage format; a string passes through
     * as-is, since the application's own column may already hold it; anything
     * else is ignored.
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
        return 'time-picker';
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
     * v5's own two storage formats for a time-only field. Each is also the
     * derivation of one `seconds()` value, so the call that format() genuinely
     * buys here is the legal mismatch: `seconds(false)->format('H:i:s')` edits
     * to the minute and still stores `:00`, which is what a MySQL `TIME` column
     * wants. Declaring it also pins the contract, since the guard then refuses
     * the lossy pairing rather than silently moving the format the FormRequest
     * was written against.
     *
     * @return list<string>
     */
    protected function storageFormats(): array
    {
        return ['H:i:s', 'H:i'];
    }

    protected function derivedStorageFormat(): string
    {
        return $this->secondsAreShown() ? 'H:i:s' : 'H:i';
    }
}
