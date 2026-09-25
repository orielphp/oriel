<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Contracts;

/**
 * A schema component that owns a structured slice of filter state. The filter-state whitelist
 * accepts scalars and lists of scalars; a rule tree is neither, and widening the whitelist to any
 * nested array would remove the check. So such a component declares that here and parses its own
 * slice, refusing what it does not accept.
 *
 * This lets two authoring surfaces share one boundary: `QueryBuilder::make()` composes a
 * RuleBuilder internally, and `Filter::make(...)->schema([RuleBuilder::make('rules')])` reaches
 * the same parser through this interface, so there is one path from a tree to a query.
 */
interface ParsesFilterState
{
    /**
     * The state key this component owns inside its filter's slice.
     */
    public function filterStateName(): string;

    /**
     * Validates and normalizes the raw slice. Returns null when the component holds nothing, and
     * throws rather than returning a partial value when the input is not something it accepts.
     */
    public function parseFilterState(mixed $raw): mixed;

    /**
     * The parsed value in the shape the client must resubmit it in.
     */
    public function filterStateWire(mixed $parsed): mixed;
}
