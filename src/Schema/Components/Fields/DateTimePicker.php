<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use DateTimeInterface;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanBeNative;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasDateTuners;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasExtraInputAttributes;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasStorageFormat;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasTimeTuners;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasTriggerAttributes;
use Oriel\Oriel\Schema\Concerns\HasAffixes;
use Oriel\Oriel\Schema\Concerns\HasPlaceholder;

/**
 * A local datetime string with no timezone, in the HasStorageFormat contract: v5's `Y-m-d H:i:s`
 * by default, `Y-m-d H:i` under seconds(false), or the `T` form through format(). Carries both
 * tuner traits rather than v5's shared base, which leaves dead methods on each leaf.
 */
final class DateTimePicker extends Field
{
    use CanBeNative;
    use HasAffixes;
    use HasDateTuners;
    use HasExtraInputAttributes;
    use HasPlaceholder;
    use HasStorageFormat;
    use HasTimeTuners;
    use HasTriggerAttributes;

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
        return 'date-time-picker';
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $this->guardStorageFormat();

        $props = parent::resolveProps();

        $this->refuseInputBagUnlessNative($props, 'extraInputAttributes() reaches the native input, and a calendar picker draws a trigger button instead. Use extraTriggerAttributes() for that button, or keep native().');

        return $props + $this->affixProps() + $this->storageFormatProps() + $this->triggerAttributeProps($props);
    }

    /**
     * v5's two storage formats plus the `T` pair the native control reads back.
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
