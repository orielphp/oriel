<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Oriel\Oriel\Schema\Components\Fields\Concerns\CanBeNative;
use Oriel\Oriel\Schema\Components\Fields\Concerns\FormatsTemporalState;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasExtraInputAttributes;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasStorageFormat;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasTimeTuners;
use Oriel\Oriel\Schema\Concerns\HasAffixes;
use Oriel\Oriel\Schema\Concerns\HasPlaceholder;

/**
 * A time-only value with no date or timezone, in the HasStorageFormat contract: `H:i:s` by
 * default, `H:i` under seconds(false), as in v5. The native `<input type="time">` is the default
 * rendering, as in v5. None of DatePicker's date tuners: they mean nothing without a date.
 */
final class TimePicker extends Field
{
    use CanBeNative;
    use FormatsTemporalState;
    use HasAffixes;
    use HasExtraInputAttributes;
    use HasPlaceholder;
    use HasStorageFormat;
    use HasTimeTuners;

    #[\Override]
    protected function type(): string
    {
        return 'time-picker';
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    protected function resolveProps(): array
    {
        $this->guardStorageFormat();

        $props = parent::resolveProps();

        if (array_key_exists('default', $props)) {
            $props['default'] = $this->formattedDefaultProp($props['default']);
        }

        $this->refuseInputBagUnlessNative($props, 'extraInputAttributes() reaches the native input, and a non-native time picker draws separate unit fields with no single input to land on. Keep native(), or drop the attributes.');

        return $props + $this->affixProps() + $this->storageFormatProps();
    }

    /** @return list<mixed> */
    #[\Override]
    protected function derivedFormatRules(): array
    {
        return [$this->storageFormatRule()];
    }

    /**
     * v5's two storage formats. `seconds(false)->format('H:i:s')` edits to the minute and stores
     * `:00` (what a TIME column wants), and pins the contract against a later seconds() change.
     *
     * @return list<string>
     */
    #[\Override]
    protected function storageFormats(): array
    {
        return ['H:i:s', 'H:i'];
    }

    #[\Override]
    protected function derivedStorageFormat(): string
    {
        return $this->secondsAreShown() ? 'H:i:s' : 'H:i';
    }
}
