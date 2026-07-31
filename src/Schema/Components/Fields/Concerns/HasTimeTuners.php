<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

/**
 * The time tuning surface shared by DateTimePicker and TimePicker (ADR-0049):
 * whether the control shows seconds, and the step size for each unit. Every
 * value defaults to what v5 defaults to (seconds shown, a 1-unit step), so a
 * bare call that only restates the default emits nothing, per ADR-0002
 * canonical form. DatePicker carries none of these, since it has no time
 * component at all.
 */
trait HasTimeTuners
{
    /**
     * Whether the seconds unit renders (the default), matching Filament's
     * `seconds()`. Omitted at its true default and emitted only when seconds
     * are hidden.
     */
    public function seconds(bool $condition = true): static
    {
        return $this->propUnless('seconds', $condition, true);
    }

    /** The hour input's step size, matching Filament's `hoursStep()`. Omitted at its default of 1. */
    public function hoursStep(int $step = 1): static
    {
        return $this->propUnless('hoursStep', $step, 1);
    }

    /** The minute input's step size, matching Filament's `minutesStep()`. Omitted at its default of 1. */
    public function minutesStep(int $step = 1): static
    {
        return $this->propUnless('minutesStep', $step, 1);
    }

    /** The second input's step size, matching Filament's `secondsStep()`. Omitted at its default of 1. */
    public function secondsStep(int $step = 1): static
    {
        return $this->propUnless('secondsStep', $step, 1);
    }
}
