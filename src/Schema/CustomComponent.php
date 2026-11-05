<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema;

use Oriel\Oriel\Schema\Concerns\GuardsApplicationNode;

/**
 * The base an application extends to declare its own node type. Markup never crosses the wire, so
 * an application ships data under a type name it owns and registers its own Vue component for it.
 *
 * A subclass supplies its type through nodeType() and its props through typed fluent setters, so
 * the invalid states become unconstructable: a type that could replace a core component cannot be
 * returned, and a prop that cannot survive the wire cannot be set. Custom is the one-off form,
 * holding its type in a field.
 *
 * This is the display branch. A node that takes part in form state extends
 * `Components\Fields\CustomField`, which carries the same guards while sitting in the Field
 * hierarchy that validation, seeding and the savable set gate on.
 */
abstract class CustomComponent extends Component
{
    use GuardsApplicationNode;

    /**
     * The wire type this node serialises as, namespaced.
     */
    abstract protected function nodeType(): string;

    /**
     * Final so the guard cannot be bypassed, which is why the subclass contract is nodeType()
     * rather than type(): a subclass that could override it could opt out of the invariant.
     */
    #[\Override]
    final protected function type(): string
    {
        return self::guardType($this->nodeType());
    }
}
