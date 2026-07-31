<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use InvalidArgumentException;

/**
 * A field with no rendered control (ADR-0049). Its value still rides the
 * form, dehydrates, and validates exactly like any other field's, but the
 * field wrapper is never drawn, so it carries no label, helper text, or hint.
 * It carries its value and nothing else, which is precisely why default() is
 * the one tuner it DOES have: carrying a value invisibly is the whole job, and
 * a Hidden that could not be given one would have no use at all.
 *
 * DIVERGENCE (project doctrine, "parity is the floor, not the ceiling"): v5's
 * `Hidden` still lets you call `label()` and `helperText()` on it (also
 * `hint()`, which has no Oriel equivalent to refuse) and simply never draws
 * any of them. A setter whose only effect is nothing is exactly the inert
 * control the doctrine says to omit rather than mirror, so both setters are
 * REFUSED here at construction with an actionable message, rather than
 * silently accepted and silently dropped.
 */
final class Hidden extends Field
{
    /**
     * The value the field carries. A hidden field exists to submit something the
     * reader never sees, so this is its entire point rather than a convenience;
     * the empty string is omitted per ADR-0002 canonical form.
     */
    public function default(string|int|float|bool|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, '');
    }

    /**
     * ADR-0029 fill: a Hidden takes whatever scalar the record holds, since it
     * neither formats nor renders it.
     */
    protected function fillDefault(mixed $value): void
    {
        if (is_string($value) || is_int($value) || is_float($value) || is_bool($value)) {
            $this->default($value);
        }
    }

    public function label(string|Closure $label): static
    {
        throw new InvalidArgumentException('Hidden renders no control at all, so label() would never be drawn. Remove the call, or use a visible field if the value needs a label.');
    }

    public function helperText(string|Closure $helperText): static
    {
        throw new InvalidArgumentException('Hidden renders no control at all, so helperText() would never be drawn. Remove the call, or use a visible field if the value needs guidance text.');
    }

    protected function type(): string
    {
        return 'hidden';
    }
}
