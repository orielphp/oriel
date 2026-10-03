<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use DateTimeInterface;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanBeNative;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasDateTuners;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasExtraInputAttributes;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasTriggerAttributes;
use Oriel\Oriel\Schema\Concerns\HasAffixes;
use Oriel\Oriel\Schema\Concerns\HasPlaceholder;

/**
 * The value is always an ISO Y-m-d string. Native input by default; native(false) elects the
 * vendored calendar. No format(), where v5's DatePicker inherits one: a date-only field has one
 * legal storage shape, and presentation is displayFormat()'s job.
 */
final class DatePicker extends Field
{
    use CanBeNative;
    use HasAffixes;
    use HasDateTuners;
    use HasExtraInputAttributes;
    use HasPlaceholder;
    use HasTriggerAttributes;

    /** An ISO Y-m-d string. */
    public function default(string|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, '');
    }

    /** Fill: a date instance formats to ISO; a string passes through; anything else is ignored. */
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
        $props = parent::resolveProps();

        $this->refuseInputBagUnlessNative($props, 'extraInputAttributes() reaches the native input, and a calendar picker draws a trigger button instead. Use extraTriggerAttributes() for that button, or keep native().');

        return $props + $this->affixProps() + $this->triggerAttributeProps($props);
    }
}
