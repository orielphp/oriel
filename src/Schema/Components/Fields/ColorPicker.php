<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasExtraInputAttributes;
use Oriel\Oriel\Schema\Concerns\HasAffixes;

/**
 * A text input plus a swatch trigger opening a picker; the value is a colour string in the
 * declared format(). v5 has no `hsla()`, so none is added.
 */
final class ColorPicker extends Field
{
    use HasAffixes;
    use HasExtraInputAttributes;

    private const array FORMATS = ['hex', 'hsl', 'rgb', 'rgba'];

    /** Omitted at its "hex" default. */
    /** A string in the declared format(). */
    public function default(string|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, '');
    }

    /** Fill: a colour string passes through. */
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

    public function hex(): static
    {
        return $this->format('hex');
    }

    public function hsl(): static
    {
        return $this->format('hsl');
    }

    public function rgb(): static
    {
        return $this->format('rgb');
    }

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
