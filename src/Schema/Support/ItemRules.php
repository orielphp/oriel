<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Closure;
use Illuminate\Contracts\Validation\CompilableRules;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationRuleParser;

/**
 * The per-row rule compiler an item owner registers under its wildcard key
 * (`lines.*`), ADR-0073 D3.
 *
 * It is Laravel's own seam: `ValidationRuleParser::explodeWildcardRules()`
 * expands the wildcard against the submitted rows and calls `compile()` once per
 * row with the row and its concrete path, exactly as it does for `Rule::forEach`.
 * The difference from `Rule::forEach` is what the compile step re-parses.
 * `NestedRules::compile()` hands the WHOLE flattened payload to a fresh parser
 * for every row (`Rule::compile()`, `Arr::undot` over all of it), which makes a
 * repeater's validation quadratic in its row count: measured at 4.0 s for 2000
 * forged rows on a repeater capped at three, against 65 ms for the same rules
 * written by hand. This compiler parses only the row's own slice, so a nested
 * wildcard inside the row (`meta.*` on a key-value field) still expands and the
 * whole pass stays linear.
 *
 * A keyed row (a repeater item, a builder block) also gets `array` on the row
 * itself, so a forged scalar where an object was expected is a 422 rather than
 * a row that silently compiles to nothing and vanishes from `validated()`. A
 * simple repeater's row IS the value, so its rules apply to the element as a list.
 */
final readonly class ItemRules implements CompilableRules
{
    /**
     * @param  Closure(mixed, string): (array<string, array<int, mixed>>|array<int, mixed>)  $rules
     */
    public function __construct(private Closure $rules) {}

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
