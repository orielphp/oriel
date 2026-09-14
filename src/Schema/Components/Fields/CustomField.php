<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Oriel\Oriel\Schema\Concerns\GuardsApplicationNode;

/**
 * The base an application extends to declare its own FIELD type (ADR-0079 D1).
 *
 * ADR-0077 opened a node type to an application and stopped at display, filing
 * the field half as its own record because a field owes a second contract:
 * it carries a name, it composes validation rules, and it enters the set a
 * save is allowed to write. None of those is a prop. Each is a WALK, and every
 * one of them gates on `instanceof Field` — seventeen sites across the package
 * against two that gate on `Component`. So the only way an application's field
 * can be seen at all is to sit in this branch of the hierarchy.
 *
 * Which is why this class exists rather than a note in the docs saying "extend
 * Field". `Field` is abstract and not final, so an application COULD extend it
 * today, and doing so would pass through `Component::type()` — abstract and
 * protected — straight into `toNodeGuarded()`, which emits whatever it is
 * handed with no validation at all. A field returning 'text-input' would
 * silently replace the core one. The protocol permits that too: its typeName
 * pattern makes the vendor namespace OPTIONAL. This class closes that hole on
 * this branch the way `CustomComponent` closes it on the other, through the
 * same trait, so the two branches cannot drift.
 *
 * WHAT EXTENDING IT DECLARES. The type, once, in nodeType(), namespaced. The
 * name arrives through the inherited `make(string $name)`, which already
 * refuses an empty one. Everything else in the ADR-0027 leaf contract is
 * inherited and needs no declaration: label, helperText, default, disabled,
 * live, savesOnChange, afterStateUpdated, dehydrated, the ADR-0073 rule
 * setters, and `fillDefault()` for the ADR-0029 record fill.
 *
 * WHAT IT REFUSES AT CONSTRUCTION. A type that is missing, malformed, or
 * unnamespaced, and a prop value that could not survive the wire intact.
 *
 * WHAT THE APPLICATION'S RENDERER COMPONENT OWES. Registration under the same
 * namespaced type, and a call to `useOrielField()` inside the component, which
 * is the client half of this contract and shipped before this record
 * (`@oriel/vue3` exports it; `docs/09-extending.md` teaches it). A field type
 * that wants to seed an initial value registers a `fieldDefault` resolver
 * beside its component.
 *
 * THE SHAPES IT REACHES, and the one it does not. A scalar leaf, and an
 * OBJECT-VALUED leaf: one name whose value is a structured array, which is
 * KeyValue's shape and ADR-0027's settled compound-state contract, with errors
 * arriving under both the parent key and its dotted children. What it does not
 * reach is the ITEM-COLLECTION shape — a variable-length indexed list, which
 * is what `OwnsSubtreeState` means and what Repeater and Builder are. That is
 * filed rather than built, and the reason is a measurement rather than a
 * preference: of the live consumer's nine field-shaped components, zero are
 * item collections, and the one that looks most like a grid posts a single
 * JSON string under a single name.
 */
abstract class CustomField extends Field
{
    use GuardsApplicationNode;

    /**
     * The wire type this field serialises as, namespaced.
     */
    abstract protected function nodeType(): string;

    /**
     * Final for the same reason it is final on the display branch: a subclass
     * that could override it would be a subclass that could opt out of the
     * invariant, and the invariant is the only thing standing between an
     * application's field and a core field's name.
     */
    final protected function type(): string
    {
        return self::guardType($this->nodeType());
    }
}
