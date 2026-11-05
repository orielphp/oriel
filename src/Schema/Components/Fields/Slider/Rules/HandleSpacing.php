<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Slider\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * minDifference() and maxDifference() on a range slider: noUiSlider's margin and limit keep each
 * pair of neighbouring handles that far apart, and constrained handles never pass each other, so a
 * pair out of order or out of range is a value the slider cannot produce.
 */
final readonly class HandleSpacing implements ValidationRule
{
    public function __construct(
        private int|float|null $min,
        private int|float|null $max,
    ) {}

    /**
     * @param  Closure(string, string|null=): PotentiallyTranslatedString  $fail
     */
    #[\Override]
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // The shape rules (`array`, `size:`) and the per-handle `numeric` cover everything else.
        if (! is_array($value) || array_filter($value, is_numeric(...)) !== $value) {
            return;
        }

        $values = array_values($value);

        for ($handle = 1, $count = count($values); $handle < $count; $handle++) {
            $gap = $values[$handle] - $values[$handle - 1];

            if ($gap < ($this->min ?? 0) - 1e-9) {
                $fail('oriel::validation.slider_min_difference')->translate(['min' => (string) ($this->min ?? 0)]);

                return;
            }

            if ($this->max !== null && $gap > $this->max + 1e-9) {
                $fail('oriel::validation.slider_max_difference')->translate(['max' => (string) $this->max]);

                return;
            }
        }
    }
}
