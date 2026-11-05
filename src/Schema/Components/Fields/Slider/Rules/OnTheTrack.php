<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Slider\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * A value a stepped slider lands on: the minimum plus whole steps, or the maximum where noUiSlider
 * reaches it. Used only where `multiple_of`, counting from zero, would refuse a value the
 * slider produces.
 */
final readonly class OnTheTrack implements ValidationRule
{
    public function __construct(
        private int|float $min,
        private int|float $step,
        private int|float|null $endpoint,
    ) {}

    /**
     * @param  Closure(string, string|null=): PotentiallyTranslatedString  $fail
     */
    #[\Override]
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // `numeric` and `required` cover everything else.
        if (! is_numeric($value)) {
            return;
        }

        $steps = ($value - $this->min) / $this->step;

        if (abs($steps - round($steps)) < 1e-9 || ($this->endpoint !== null && abs($value - $this->endpoint) < 1e-9)) {
            return;
        }

        $fail('oriel::validation.slider_step')->translate([
            'attribute' => $attribute,
            'min' => (string) $this->min,
            'step' => (string) $this->step,
        ]);
    }
}
