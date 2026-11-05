<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Closure;
use Illuminate\Contracts\Validation\CompilableRules;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationRuleParser;

/**
 * The per-row rule compiler an item owner registers under its wildcard key (`lines.*`).
 *
 * It uses Laravel's own seam: `ValidationRuleParser::explodeWildcardRules()` expands the wildcard
 * against the submitted rows and calls `compile()` per row with the row and its path, as for
 * `Rule::forEach`. Unlike `Rule::forEach`, whose `NestedRules::compile()` re-parses the whole
 * flattened payload for every row (quadratic in row count: 4.0 s for 2000 forged rows on a
 * repeater capped at three, against 65 ms for hand-written rules), this parses only the row's own
 * slice, so a nested wildcard inside a row still expands and the pass stays linear.
 *
 * A keyed row (a repeater item, a builder block) also gets `array` on the row itself, so a forged
 * scalar where an object was expected is a 422 rather than a row that compiles to nothing and
 * vanishes from `validated()`. A simple repeater's row is the value, so its rules apply to the
 * element.
 */
final readonly class ItemRules implements CompilableRules
{
    /**
     * @param  Closure(mixed, string): (array<string, array<int, mixed>>|array<int, mixed>)  $rules
     */
    public function __construct(private Closure $rules) {}

    #[\Override]
    public function compile($attribute, $value, $data = null, $context = null): object
    {
        $relative = ($this->rules)($value, $attribute);

        if ($relative === []) {
            return (object) ['rules' => [], 'implicitAttributes' => []];
        }

        $nested = array_is_list($relative)
            ? [$attribute => $relative]
            : [$attribute => ['array']];

        if (! array_is_list($relative)) {
            foreach ($relative as $key => $rules) {
                $nested[$attribute.'.'.$key] = $rules;
            }
        }

        $slice = [];
        Arr::set($slice, $attribute, $value);

        return new ValidationRuleParser($slice)->explode(ValidationRuleParser::filterConditionalRules($nested, $slice));
    }
}
