<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use BackedEnum;
use Closure;
use InvalidArgumentException;
use JsonSerializable;
use stdClass;

/**
 * The two refusals an application-owned node carries, on whichever branch of
 * the hierarchy it sits (ADR-0079 D1).
 *
 * ADR-0077 wrote both of these on `CustomComponent`, which was the only place
 * they were needed while an app-owned node was a DISPLAY node. A field cannot
 * extend that class: every walk in this package gates on `instanceof Field`
 * (seventeen sites against two for `Component`), so an application's field has
 * to sit in the Field branch or be invisible to validation, seeding and the
 * savable set alike. PHP gives a class one parent, so the guards move to a
 * trait and both bases consume it rather than one of them re-declaring them.
 *
 * This is an extraction, not a redesign: the rules, the messages and the
 * reasoning below are `CustomComponent`'s own, and the nineteen tests in
 * `tests/ComponentHatchTest.php` are the regression net that says so.
 */
trait GuardsApplicationNode
{
    /**
     * A namespaced wire type: the protocol's own typeName pattern with the
     * vendor prefix made MANDATORY rather than optional.
     *
     * The mandatory colon IS the collision guard, and it is a structural rule
     * rather than a list. ADR-0077's failure mode 3 is that registering `text`
     * replaces the core component, and until this guard existed a component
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
     * Every prop an application sets passes through here, on every authoring
     * surface: a subclass writes typed setters that call it, and Custom widens
     * it to public so a one-off can set a prop without subclassing.
     *
     * It also covers `propUnless()` and `propUnlessResolved()`, because both
     * route through `prop()` (`Component::653-673`), so a field inheriting the
     * Closure-aware setters gets the same guarantee without declaring anything.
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
