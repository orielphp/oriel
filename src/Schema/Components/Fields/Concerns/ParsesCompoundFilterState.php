<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

/**
 * The shared half of `ParsesFilterState` for the three compound fields
 * (ADR-0094), executing the fifth election's bundle-6 verdict.
 *
 * WHY THE WHITELIST COULD NOT SIMPLY WIDEN. `BaseFilter::parseSchemaState()`
 * accepts scalars and lists of scalars, which describes every field it was
 * written for. A Repeater's array of row objects, a Builder's array of typed
 * blocks and a KeyValue's keyed map are none of those, and widening the branch
 * to "any nested array" would remove the check rather than extend it — which is
 * the reasoning ADR-0054 D3 already wrote down when a rule tree hit the same
 * wall. So each compound field parses its OWN slice and refuses what it does
 * not accept, and the whitelist is untouched.
 *
 * WHAT WAS ACTUALLY BROKEN, measured rather than inferred, and wider on both
 * sides than the filing said. A Repeater's own wire shape resolved to `null`,
 * so the filter read as ABSENT; its dotted fallback (`terms.0.word`) survived
 * for index 0 alone, so every row the reader added disappeared without a word.
 * `KeyValue` was worse and was not in the filing at all: `{env: prod, tier:
 * gold}` flattened to `['prod', 'gold']`, losing every key while still looking
 * like an applied filter.
 *
 * THE LEAF RULE IS THE OUTER WHITELIST, ONE LEVEL DOWN. A row's values are
 * scalars or lists of scalars, exactly what the generic branch accepts, so a
 * compound field nested inside another compound field is refused rather than
 * walked. That bound is deliberate: it keeps the parse total and finite, and a
 * filter carrying a repeater of repeaters is not a shape any consumer has
 * asked for.
 */
trait ParsesCompoundFilterState
{
    public function filterStateName(): string
    {
        $name = $this->propValue('name');

        return is_string($name) ? $name : '';
    }

    /** The parsed value is already the shape the client resubmits. */
    public function filterStateWire(mixed $parsed): mixed
    {
        return $parsed;
    }

    /**
     * One row's values, or null when any of them is a shape this refuses.
     *
     * @param  array<array-key, mixed>  $row
     * @return array<string, scalar|list<scalar>>|null
     */
    private static function parseFilterRow(array $row): ?array
    {
        $parsed = [];

        foreach ($row as $key => $value) {
            if (! is_string($key)) {
                return null;
            }

            if (is_scalar($value)) {
                $parsed[$key] = $value;

                continue;
            }

            if (! is_array($value)) {
                return null;
            }

            $members = [];

            foreach ($value as $member) {
                if (! is_scalar($member)) {
                    return null;
                }

                $members[] = $member;
            }

            $parsed[$key] = $members;
        }

        return $parsed;
    }
}
