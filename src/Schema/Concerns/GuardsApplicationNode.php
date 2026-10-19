<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use BackedEnum;
use Closure;
use InvalidArgumentException;
use JsonSerializable;
use stdClass;

/**
 * The two refusals an application-owned node carries, on whichever branch of the hierarchy it
 * sits. An application's field must sit in the Field branch, since every walk in this package
 * gates on `instanceof Field`, and PHP gives a class one parent, so the guards live in a trait
 * both CustomComponent and the field base consume.
 */
trait GuardsApplicationNode
{
    /**
     * A namespaced wire type: the protocol's typeName pattern with the vendor prefix mandatory.
     *
     * The mandatory colon is the collision guard, a structural rule rather than a list: a
     * component returning `text` would otherwise replace the core component. A list of core type
     * names would rot as core grows; requiring the namespace refuses every current and future core
     * name, since no core type carries a colon and docs/advanced/extending.mdx reserves it for this.
     *
     * The renderer still lets a host register a core key to override that component, as
     * documented. The asymmetry is deliberate: restyling something Oriel already writes is the
     * host's call, while authoring a new node type under a name core owns is a collision.
     */
    private const string NAMESPACED_TYPE_PATTERN = '/^[a-z][a-z0-9]*(-[a-z0-9]+)*:[a-z][a-z0-9]*(-[a-z0-9]+)*$/';

    /** Refuses a type that is missing, malformed or unnamespaced, naming the fix in the message. */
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
     * Runs once at the end of every make(), after a subclass's construction sugar and a holder's
     * type are in place, so the refusal lands where the type is declared rather than at
     * serialization.
     */
    protected function configure(): void
    {
        $this->type();

        parent::configure();
    }

    /**
     * Every prop an application sets passes through here: a subclass's typed setters call it, and
     * Custom widens it to public so a one-off can set a prop without subclassing. It also covers
     * `propUnless()` and `propUnlessResolved()`, which route through `prop()`.
     *
     * A prop that cannot survive json_encode fails badly either way. A resource throws "Type is
     * not supported" from Envelope::jsonSerialize(), pointing at the envelope rather than the call
     * that set it. An ordinary object fails silently: json_encode serialises its public
     * properties, so a DateTimeImmutable ships
     * `{"date":"...","timezone_type":1,"timezone":"+00:00"}` to a component expecting a formatted
     * string.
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
     * A value reaches the wire intact when json_encode has a defined, unsurprising answer for it.
     * Closures resolve before encoding and are always acceptable; a backed enum encodes to its
     * value; JsonSerializable states its own shape; stdClass is the only way to express an empty
     * JSON object, since an empty array encodes to `[]`. Every other object, and every resource,
     * is refused. Recursive through arrays.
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
