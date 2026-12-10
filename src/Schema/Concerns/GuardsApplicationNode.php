<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use InvalidArgumentException;

/**
 * The two refusals an application-owned node carries, on whichever branch of the hierarchy it
 * sits. An application's field must sit in the Field branch, since every walk in this package
 * gates on `instanceof Field`, and PHP gives a class one parent, so the guards live in a trait
 * both CustomComponent and the field base consume.
 */
trait GuardsApplicationNode
{
    use GuardsApplicationValues;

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
     * A Closure prop resolves here, after prop() could see it, so its answer meets the same guard:
     * the error names the prop instead of failing at the envelope.
     *
     * @return array<string, mixed>
     */
    #[\Override]
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();
        $declared = $this->resolvableProps();

        foreach ($props as $name => $value) {
            if (($declared[$name] ?? null) instanceof Closure) {
                self::guardPropValue($name, $value, $name);
            }
        }

        return $props;
    }
}
