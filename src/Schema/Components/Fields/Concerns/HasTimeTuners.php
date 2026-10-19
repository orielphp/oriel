<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;

/**
 * Seconds and per-unit step sizes, shared by DateTimePicker and TimePicker; each omitted at v5's
 * default.
 */
trait HasTimeTuners
{
    /** Omitted at its true default. */
    public function seconds(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('seconds', $condition, true);
    }

    /** Omitted at its default of 1. */
    public function hoursStep(int|Closure $step = 1): static
    {
        return $this->propUnlessResolved('hoursStep', $step, 1);
    }

    /** Omitted at its default of 1. */
    public function minutesStep(int|Closure $step = 1): static
    {
        return $this->propUnlessResolved('minutesStep', $step, 1);
    }

    /** Omitted at its default of 1. */
    public function secondsStep(int|Closure $step = 1): static
    {
        return $this->propUnlessResolved('secondsStep', $step, 1);
    }
}
