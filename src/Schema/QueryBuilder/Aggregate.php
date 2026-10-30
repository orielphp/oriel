<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

/**
 * How a relationship-qualified number rule reads the related rows: v5's four aggregates, plus a
 * name for the mode v5 leaves blank.
 *
 * v5's aggregate select has neither `required()` nor `default()`, so blank is reachable and is
 * the starting state. A blank aggregate is not "no filter": it keeps the rule wrapped in
 * `whereHas($relationship, ...)` around a plain `where`, asking whether at least one related
 * row satisfies it, while a chosen aggregate routes to a correlated subquery instead. Leaving
 * the choice blank therefore switches between those two questions with an unlabelled empty
 * option.
 *
 * A deliberate divergence: Oriel names that mode `Any` and requires the setting. A rule whose
 * meaning flips between "any task costs at least 500" and "the tasks cost at least 500 in
 * total" should say which. And the boundary accepts exactly the settings an operator declares,
 * so an optional setting would make "exactly" conditional on a value.
 */
enum Aggregate: string
{
    /** v5's blank: at least one related row satisfies the comparison. */
    case Any = 'any';

    case Sum = 'sum';

    case Average = 'avg';

    case Max = 'max';

    case Min = 'min';

    /**
     * The SQL aggregate function, for the four that are one. `Any` has none: it compiles to a
     * `whereHas` over the plain column.
     */
    public function sqlFunction(): ?string
    {
        return match ($this) {
            self::Any => null,
            self::Sum => 'sum',
            self::Average => 'avg',
            self::Max => 'max',
            self::Min => 'min',
        };
    }

    public function labelKey(): string
    {
        return "number.aggregates.{$this->value}";
    }

    /**
     * The picker's vocabulary in v5's order, `Any` first as the default reading.
     *
     * @return list<self>
     */
    public static function vocabulary(): array
    {
        return [self::Any, self::Sum, self::Average, self::Max, self::Min];
    }
}
