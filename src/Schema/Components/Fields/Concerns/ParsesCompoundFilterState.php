<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

/**
 * Shared filter-state parsing for the three compound fields. BaseFilter's whitelist accepts
 * scalars and scalar lists; widening it to any nested array would remove the check, so each
 * compound field parses its own slice. A row's values follow the outer whitelist, so a compound
 * field nested in another is refused.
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
     * Null when any value has a refused shape.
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
