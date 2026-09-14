<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema;

use Oriel\Oriel\Schema\Concerns\GuardsApplicationNode;

/**
 * The base an application extends to declare its own node type (ADR-0077 D3).
 *
 * The component hatch is the sanctioned answer to "render my own thing", and
 * it is the only one: markup never crosses the wire, so an application ships
 * data under a type name it owns and registers its own Vue component for that
 * name. ADR-0077's probe 5 proved the server half already worked, in the sense
 * that a bare `extends Component` serialises through Envelope::make() with no
 * Oriel change at all. What it did not have was guard rails, and this class is
 * them.
 *
 * A subclass supplies its type through nodeType() and shapes its props through
 * typed fluent setters, so the invalid states of the raw seam become
 * unconstructable: a type that could replace a core component cannot be
 * returned, and a prop that cannot survive the wire cannot be set. Custom is
 * the one-off form of the same contract, holding its type in a field instead
 * of a method.
 *
 * This is the DISPLAY branch. A node that participates in form state extends
 * `Components\Fields\CustomField` instead (ADR-0079), which carries the same
 * two guards through the shared trait below while sitting in the Field
 * hierarchy that validation, seeding and the savable set all gate on.
 */
abstract class CustomComponent extends Component
{
    use GuardsApplicationNode;

    /**
     * The wire type this node serialises as, namespaced.
     */
    abstract protected function nodeType(): string;

    /**
     * Final so the guard cannot be bypassed, which is the whole reason the
     * subclass contract is nodeType() rather than type() itself. This is the
     * first final method in the Component hierarchy, and it is final for the
     * same reason a validated setter is: a subclass that could override it
     * would be a subclass that could opt out of the invariant.
     */
    final protected function type(): string
    {
        return self::guardType($this->nodeType());
    }
}
