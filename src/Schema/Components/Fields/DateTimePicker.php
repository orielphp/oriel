<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Oriel\Oriel\Schema\Components\Fields\Concerns\CanBeNative;
use Oriel\Oriel\Schema\Components\Fields\Concerns\FormatsTemporalState;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasDateTuners;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasExtraInputAttributes;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasStorageFormat;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasTimeTuners;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasTriggerAttributes;
use Oriel\Oriel\Schema\Concerns\HasAffixes;
use Oriel\Oriel\Schema\Concerns\HasPlaceholder;

/**
 * A local datetime string with no timezone, in the HasStorageFormat contract: `Y-m-d H:i:s` by
 * default, as in v5, `Y-m-d H:i` under seconds(false), or the `T` form through format().
 * Carries both tuner traits rather than a shared base, which would leave dead methods on each
 * leaf.
 */
final class DateTimePicker extends Field
{
    use CanBeNative;
    use FormatsTemporalState;
    use HasAffixes;
    use HasDateTuners;
    use HasExtraInputAttributes;
    use HasPlaceholder;
    use HasStorageFormat;
    use HasTimeTuners;
    use HasTriggerAttributes;

    #[\Override]
    protected function type(): string
    {
        return 'date-time-picker';
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    protected function resolveProps(): array
    {
        $this->guardStorageFormat();

        $props = $this->withIsoDates(parent::resolveProps());

        if (array_key_exists('default', $props)) {
            $props['default'] = $this->formattedDefaultProp($props['default']);
        }

        $this->refuseInputBagUnlessNative($props, 'extraInputAttributes() reaches the native input, and a calendar picker draws a trigger button instead. Use extraTriggerAttributes() for that button, or keep native().');

        return $props + $this->affixProps() + $this->storageFormatProps() + $this->triggerAttributeProps($props);
    }

    /** @return list<mixed> */
    #[\Override]
    protected function derivedFormatRules(): array
    {
        return [$this->storageFormatRule(), ...$this->dateBoundRules(' 23:59:59')];
    }

    /**
     * The two space-separated storage formats plus the `T` pair the native control reads back.
     *
     * @return list<string>
     */
    #[\Override]
    protected function storageFormats(): array
    {
        return ['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i'];
    }

    #[\Override]
    protected function derivedStorageFormat(): string
    {
        return $this->secondsAreShown() ? 'Y-m-d H:i:s' : 'Y-m-d H:i';
    }
}
