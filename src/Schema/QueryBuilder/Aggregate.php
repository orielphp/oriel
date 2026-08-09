<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

/**
 * How a relationship-qualified number rule reads the related rows (ADR-0054
 * slice 2). Filament v5's four aggregates, plus a NAME for the mode v5 leaves
 * blank.
 *
 * v5 puts these four in a `Select('aggregate')` carrying neither `required()`
 * nor `default()` (`NumberConstraint/Operators/Concerns/
 * CanAggregateRelationships.php:111-122`, v5.7.6), so blank is both reachable
 * and the state the control starts in. Blank does not mean "no filter". The
 * same concern overrides `queriesRelationshipsUsingSubSelect()` to
 * `parent::… && blank($this->getSettings()['aggregate'])` (:41-44), which is
 * the switch: blank leaves the base class wrapping the rule in
 * `whereHas($relationship, …)` around a plain `where($qualifiedColumn, …)`,
 * while a chosen aggregate unwraps that and routes to the correlated subquery
 * instead. So blank asks "does at least one related row satisfy this", a
 * different question from "does the sum satisfy this", and the control that
 * switches between them is an unlabelled empty option.
 *
 * DIVERGENCE, deliberate. Oriel names that mode `Any` and requires the setting,
 * for two reasons that point the same way. The reader's: a rule whose meaning
 * flips between "any task costs at least 500" and "the tasks cost at least 500
 * in total" should say which, and a blank select does not. The boundary's:
 * ADR-0054 D2 accepts exactly the settings an operator declares, no more and no
 * fewer, so an OPTIONAL setting would make "exactly" conditional on a value —
 * the one thing the whole-tree refusal depends on not being.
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
     * The SQL aggregate function, for the four that are one. `Any` has none: it
     * compiles to a `whereHas` over the plain column instead.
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
     * The picker's vocabulary, in the order v5 registers its four with `Any`
     * first, since it is the reading v5 makes the default.
     *
     * @return list<self>
     */
    public static function vocabulary(): array
    {
        return [self::Any, self::Sum, self::Average, self::Max, self::Min];
    }
}
