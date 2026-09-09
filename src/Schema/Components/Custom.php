<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Oriel\Oriel\Schema\CustomComponent;

/**
 * A node of an application's own type, without a class of its own (ADR-0077 D3).
 *
 * The one-off half of the component hatch. Where CustomComponent is what an
 * application extends when a node type earns typed setters, this is what it
 * reaches for when the type appears once: the type is an argument and the
 * props are set by name, so Component's own surface stays internal and there
 * is nothing to subclass.
 *
 * `Custom::make('acme:stat-card')->prop('label', 'Revenue')` serialises as
 * `{"type": "acme:stat-card", "props": {"label": "Revenue"}}`, and the Vue
 * component registered under that key renders it.
 */
final class Custom extends CustomComponent
{
    private string $wireType = '';

    /**
     * The type argument is OPTIONAL in the signature and REQUIRED in fact, and
     * the gap is PHP's rather than a choice. Component::make() takes no
     * arguments, and PHP refuses a child that adds a required one outright
     * ("Declaration of ... must be compatible with ..."), verified rather than
     * assumed. So the argument is declared nullable and guardType() refuses a
     * missing one, which is the same idiom Text::make() and Heading::make()
     * use for their own optional sugar.
     */
    public static function make(?string $type = null): static
    {
        $custom = self::instantiate();
        $custom->wireType = self::guardType($type);
        $custom->configure();

        return $custom;
    }

    /**
     * Public, which is a deliberate departure from the convention that prop()
     * is the protected helper a typed setter calls. A holder has no typed
     * setters by definition, so the setter IS the API. The guard the base
     * applies is what makes widening it safe: the only public mixed-valued
     * setter in the codebase is also the only one that validates its value.
     */
    public function prop(string $name, mixed $value): static
    {
        return parent::prop($name, $value);
    }

    protected function nodeType(): string
    {
        return $this->wireType;
    }
}
