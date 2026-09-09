<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema;

use BackedEnum;
use Closure;
use InvalidArgumentException;
use JsonSerializable;
use stdClass;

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
 */
abstract class CustomComponent extends Component
{
    /**
     * A namespaced wire type: the protocol's own typeName pattern with the
     * vendor prefix made MANDATORY rather than optional.
     *
     * The mandatory colon IS the collision guard, and it is a structural rule
     * rather than a list. ADR-0077's failure mode 3 is that registering `text`
     * replaces the core component, and until this class existed a component
     * returning 'text' serialised with no validation whatsoever
     * (Component::toNodeGuarded() does `['type' => $this->type()]`). Refusing
     * against an enumerated list of core type names would catch only the names
     * core has today and would rot as core grows. Requiring the namespace
     * refuses all 55 of them at once and every future one, because no core
     * type carries a colon and none ever will: docs/09-extending.md reserves
     * the colon for exactly this.
     *
     * The renderer keeps allowing a host to register a CORE key and override
     * that component, which docs/09-extending.md documents as intended. The
     * asymmetry is deliberate. Swapping the component behind a core type is
     * the host restyling something Oriel already writes; authoring a new node
     * TYPE that collides with one is an application claiming a name core owns.
     */
    private const string NAMESPACED_TYPE_PATTERN = '/^[a-z][a-z0-9]*(-[a-z0-9]+)*:[a-z][a-z0-9]*(-[a-z0-9]+)*$/';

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

    /**
     * Refuses a type that is missing, malformed, or unnamespaced, and names
     * the fix in the message rather than the rule.
     */
    final protected static function guardType(?string $type): string
    {
        if ($type === null || $type === '') {
            throw new InvalidArgumentException('A custom component needs the wire type its node serialises as, such as "acme:stat-card".');
        }

        if (preg_match(self::NAMESPACED_TYPE_PATTERN, $type) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'The custom type "%s" must be a kebab-case name behind a vendor namespace, such as "acme:stat-card". Core types carry no colon, so the namespace is what keeps your type from replacing one.',
                $type,
            ));
        }

        return $type;
    }

    /**
     * Every prop an application sets passes through here, on both authoring
     * surfaces: a subclass writes typed setters that call it, and Custom
     * widens it to public so a one-off can set a prop without subclassing.
     *
     * The value guard exists because a prop that cannot survive json_encode
     * fails in two ways and neither is useful. A resource throws
     * "Type is not supported" from Envelope::jsonSerialize(), which is loud
     * but points at the envelope rather than at the call that set it. An
     * ordinary object is worse: it is SILENT, and json_encode serialises its
     * public properties, so a DateTimeImmutable ships
     * `{"date":"...","timezone_type":1,"timezone":"+00:00"}` to a component
     * expecting a formatted string. Measured, not assumed: DateTimeImmutable
     * does not implement JsonSerializable.
     */
    protected function prop(string $name, mixed $value): static
    {
        if ($name === '') {
            throw new InvalidArgumentException('A custom component prop needs a non-empty name.');
        }

        self::guardPropValue($name, $value, $name);

        return parent::prop($name, $value);
    }

    /**
     * A value reaches the wire intact when json_encode has a defined,
     * non-surprising answer for it. Closures are resolved before encoding
     * (ADR-0017 D2) and so are always acceptable; a backed enum encodes to its
     * value; JsonSerializable states its own shape; stdClass is the only way
     * to express an empty JSON object, since an empty PHP array encodes to
     * `[]`. Every other object, and every resource, is refused.
     *
     * Recursive through arrays, because an unwireable value one level down
     * fails in exactly the same way.
     *
     * @param  string  $path  The dotted path to the offending value, for the message.
     */
    private static function guardPropValue(string $name, mixed $value, string $path): void
    {
        if ($value === null || is_scalar($value)) {
            return;
        }

        if (is_array($value)) {
            foreach ($value as $key => $item) {
                self::guardPropValue($name, $item, $path.'.'.$key);
            }

            return;
        }

        if ($value instanceof Closure || $value instanceof BackedEnum || $value instanceof JsonSerializable || $value instanceof stdClass) {
            return;
        }

        throw new InvalidArgumentException(sprintf(
            'The prop "%s" carries a value at "%s" that cannot cross the wire: %s. Props are data, so pass a scalar, an array, a backed enum, a JsonSerializable, a stdClass, or a Closure returning one of those.',
            $name,
            $path,
            is_object($value) ? 'an instance of '.$value::class : get_debug_type($value),
        ));
    }
}
