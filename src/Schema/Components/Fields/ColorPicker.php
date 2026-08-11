<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Concerns\HasAffixes;

/**
 * A colour field (ADR-0049). It renders a text input plus a swatch trigger
 * that opens a picker panel; the wire value is a colour string in whichever
 * format() is selected.
 *
 * v5's `ColorPicker` exposes exactly `format(string)`, `hex()`, `hsl()`,
 * `rgb()`, and `rgba()` (re-verified against v5.7.5 source): there is no
 * `hsla()`, so none is added here.
 */
final class ColorPicker extends Field
{
    use HasAffixes;

    /** The colour formats the field understands. */
    private const array FORMATS = ['hex', 'hsl', 'rgb', 'rgba'];

    /**
     * The colour string format the field reads and writes. Omitted at its
     * "hex" default per ADR-0002 canonical form.
     */
    /**
     * The initial colour, a string in whichever format() the field declares.
     * Present for the same reason every other leaf has one (ADR-0027): a form
     * built by hand rather than filled from a record still needs to seed it.
     */
    public function default(string|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, '');
    }

    /**
     * ADR-0029 fill: a colour is already a string in its own format, so it
     * passes through untouched.
     */
    protected function fillDefault(mixed $value): void
    {
        if (is_string($value)) {
            $this->default($value);
        }
    }

    public function format(string $format): static
    {
        if (! in_array($format, self::FORMATS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Color format must be one of %s, got "%s".',
                implode(', ', self::FORMATS),
                $format,
            ));
        }

        return $this->propUnless('format', $format, 'hex');
    }

    /** Sugar for format('hex'). */
    public function hex(): static
    {
        return $this->format('hex');
    }

    /** Sugar for format('hsl'). */
    public function hsl(): static
    {
        return $this->format('hsl');
    }

    /** Sugar for format('rgb'). */
    public function rgb(): static
    {
        return $this->format('rgb');
    }

    /** Sugar for format('rgba'). */
    public function rgba(): static
    {
        return $this->format('rgba');
    }

    protected function type(): string
    {
        return 'color-picker';
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        return parent::resolveProps() + $this->affixProps();
    }
}
