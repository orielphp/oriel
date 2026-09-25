<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Slider\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * A value a stepped slider can land on (ADR-0105 D5): the minimum plus a whole
 * number of steps, or the maximum itself where noUiSlider reaches it exactly.
 * Derived only where v5's `multiple_of`, which counts steps from zero, would
 * refuse a value the slider produces; elsewhere the field keeps v5's rule.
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
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // `numeric` and `required` answer for everything else, as `multiple_of`
        // leaves them to.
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
