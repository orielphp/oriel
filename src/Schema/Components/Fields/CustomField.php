<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Oriel\Oriel\Schema\Concerns\GuardsApplicationNode;

/**
 * The base an application extends for its own field type. Every walk that treats a component as a
 * field (names, rules, the writable set) gates on `instanceof Field`, so an application field must
 * sit here. Extending Field directly would let a subclass emit a core type such as `text-input`
 * unvalidated; this class requires a namespaced type through the same trait CustomComponent uses.
 * The name comes from make(); the rest of the leaf contract is inherited. The renderer component
 * registers under the same type and calls useOrielField(). Reaches scalar and object-valued
 * leaves; item collections (OwnsSubtreeState) are not supported.
 */
abstract class CustomField extends Field
{
    use GuardsApplicationNode;

    abstract protected function nodeType(): string;

    /** Fill: a structured value is kept whole, as a scalar is. */
    #[\Override]
    protected function fillDefault(mixed $value): void
    {
        if ($value === []) {
            $this->forgetProp('default');

            return;
        }

        if (is_array($value)) {
            $this->prop('default', $value);

            return;
        }

        parent::fillDefault($value);
    }

    /** Final so a subclass cannot opt out of the namespace invariant. */
    #[\Override]
    final protected function type(): string
    {
        return self::guardType($this->nodeType());
    }
}
