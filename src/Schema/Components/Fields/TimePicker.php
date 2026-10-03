<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use DateTimeInterface;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanBeNative;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasExtraInputAttributes;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasStorageFormat;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasTimeTuners;
use Oriel\Oriel\Schema\Concerns\HasAffixes;
use Oriel\Oriel\Schema\Concerns\HasPlaceholder;

/**
 * A time-only value with no date or timezone, in the HasStorageFormat contract: `H:i:s` by
 * default, `H:i` under seconds(false), as in v5. The native `<input type="time">` is the default
 * rendering, as in v5. None of DatePicker's date tuners: they mean nothing without a date (v5's
 * TimePicker inherits them dead).
 */
final class TimePicker extends Field
{
    use CanBeNative;
    use HasAffixes;
    use HasExtraInputAttributes;
    use HasPlaceholder;
    use HasStorageFormat;
    use HasTimeTuners;

    /** A string in the declared format(). */
    public function default(string|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, '');
    }

    /**
     * Fill: a date instance formats to the storage format; a string passes through; anything else
     * is ignored.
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

        $props = parent::resolveProps();

        $this->refuseInputBagUnlessNative($props, 'extraInputAttributes() reaches the native input, and a non-native time picker draws separate unit fields with no single input to land on. Keep native(), or drop the attributes.');

        return $props + $this->affixProps() + $this->storageFormatProps();
    }

    /**
     * v5's two storage formats. `seconds(false)->format('H:i:s')` edits to the minute and stores
     * `:00` (what a TIME column wants), and pins the contract against a later seconds() change.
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
