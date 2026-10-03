<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;
use InvalidArgumentException;

/**
 * v5's `extraTriggerAttributes()` for the pickers that draw a calendar popover: the bag for the
 * button that opens it. The RAW bag of ADR-0085, so names and values reach the button verbatim.
 *
 * A native picker draws no such button, so the bag would reach nothing and is refused. A TimePicker
 * has no popover and does not use this concern.
 */
trait HasTriggerAttributes
{
    /**
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraTriggerAttributes(array|Closure $attributes, bool $merge = false): static
    {
        return $this->pushExtraAttributes('trigger', $attributes, $merge);
    }

    /**
     * @param  array<string, mixed>  $props  the field's resolved props, which carry `native` only when false
     * @return array<string, mixed>
     */
    protected function triggerAttributeProps(array $props): array
    {
        if (! $this->hasExtraAttributeSlot('trigger')) {
            return [];
        }

        if (($props['native'] ?? true) !== false) {
            throw new InvalidArgumentException('extraTriggerAttributes() reaches the button that opens the calendar, and a native picker draws none. Call native(false), or drop the attributes.');
        }

        $attributes = $this->resolvedExtraAttributes('trigger');

        return $attributes === [] ? [] : ['extraTriggerAttributes' => (object) $attributes];
    }
}
