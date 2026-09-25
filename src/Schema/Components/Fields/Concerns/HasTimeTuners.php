<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

/**
 * Seconds and per-unit step sizes, shared by DateTimePicker and TimePicker; each omitted at v5's
 * default.
 */
trait HasTimeTuners
{
    /** Omitted at its true default. */
    public function seconds(bool $condition = true): static
    {
        return $this->propUnless('seconds', $condition, true);
    }

    /** Omitted at its default of 1. */
    public function hoursStep(int $step = 1): static
    {
        return $this->propUnless('hoursStep', $step, 1);
    }

    /** Omitted at its default of 1. */
    public function minutesStep(int $step = 1): static
    {
        return $this->propUnless('minutesStep', $step, 1);
    }

    /** Omitted at its default of 1. */
    public function secondsStep(int $step = 1): static
    {
        return $this->propUnless('secondsStep', $step, 1);
    }
}
