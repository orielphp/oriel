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

    /** Omitted at its "hex" default. A closure is checked when it resolves. */
    public function format(string|Closure $format): static
    {
        return $this->propUnlessResolved('format', $format instanceof Closure ? $format : self::knownFormat($format), 'hex');
    }

    private static function knownFormat(mixed $format): string
    {
        if (! is_string($format) || ! in_array($format, self::FORMATS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Color format must be one of %s, got "%s".',
                implode(', ', self::FORMATS),
                is_string($format) ? $format : get_debug_type($format),
            ));
        }

        return $format;
    }

    private function resolvedFormat(): string
    {
        return self::knownFormat($this->evaluate($this->propValue('format'), $this->evaluationBag()) ?? 'hex');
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

    /**
     * The shape the swatch writes in each format (vue3 lib/colorFormat.ts formatColor()), with the
     * spacing a typed value may vary.
     *
     * @return list<mixed>
     */
    protected function derivedFormatRules(): array
    {
        $channel = '(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)';
        $percent = '(?:100|[1-9]?\d)%';
        $alpha = '(?:0|1|0?\.\d+|1\.0+)';

        return match ($this->resolvedFormat()) {
            'rgb' => ['regex:/^rgb\(\s*'.$channel.'\s*,\s*'.$channel.'\s*,\s*'.$channel.'\s*\)$/i'],
            'rgba' => ['regex:/^rgba\(\s*'.$channel.'\s*,\s*'.$channel.'\s*,\s*'.$channel.'\s*,\s*'.$alpha.'\s*\)$/i'],
            'hsl' => ['regex:/^hsl\(\s*(?:360|3[0-5]\d|[12]?\d?\d)\s*,\s*'.$percent.'\s*,\s*'.$percent.'\s*\)$/i'],
            default => ['hex_color'],
        };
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
        $this->resolvedFormat();

        return parent::resolveProps() + $this->affixProps();
    }
}
