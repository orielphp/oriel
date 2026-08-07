<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Contracts;

/**
 * A schema component that owns a STRUCTURED slice of filter state (ADR-0054 D3).
 *
 * ADR-0051's filter-state whitelist accepts scalars and lists of scalars, which
 * is every field it was written for: a text input, a date, a select. A rule
 * tree is neither, and widening that whitelist to "any nested array" would
 * remove the check rather than extend it. So a component that owns a shape the
 * generic whitelist cannot describe declares that here and parses its own
 * slice, taking the whole responsibility for refusing what it does not accept.
 *
 * This is the seam that lets ADR-0054 D3 ship TWO authoring surfaces over ONE
 * boundary. `QueryBuilder::make()` composes a RuleBuilder internally; an author
 * hand-composing `Filter::make(...)->schema([RuleBuilder::make('rules')])`
 * reaches the same parser through this interface. There is no third path from a
 * tree to a query, which is what keeps the security-critical code in one place
 * rather than in one place per door.
 */
interface ParsesFilterState
{
    /**
     * The state key this component owns inside its filter's slice.
     */
    public function filterStateName(): string;

    /**
     * Validates and normalizes the raw slice. Returns null when the component
     * holds nothing, and THROWS rather than returning a partial value when the
     * input is not something it accepts.
     */
    public function parseFilterState(mixed $raw): mixed;

    /**
     * The parsed value in the shape the client must resubmit it in.
     */
    public function filterStateWire(mixed $parsed): mixed;
}
