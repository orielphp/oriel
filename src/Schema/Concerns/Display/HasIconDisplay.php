<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Enums\IconSize;

/**
 * Renders a value as an icon, shared by IconColumn and IconEntry. Boolean mode is the default: a
 * truthy state renders the true icon in the true colour and a falsy one the false icon in the
 * false colour, v5's defaults. icon() switches to by-state mode. Every cell carries a `label`, the
 * accessible text for what the icon means.
 */
trait HasIconDisplay
{
    protected ?Closure $icon = null;

    protected string|Closure|null $color = null;

    protected ?string $size = null;

    protected string $trueIcon = 'circle-check';

    protected string $falseIcon = 'circle-x';

    protected string $trueColor = 'success';

    protected string $falseColor = 'danger';

    /**
     * Boolean mode is the default; this exists for parity and to re-enable it after icon() was
     * set.
     */
    public function boolean(bool $condition = true): static
    {
        if ($condition) {
            $this->icon = null;
        }

        return $this;
    }

    /** Resolves the icon name from the state (by-state mode). Overrides boolean mode. */
    public function icon(Closure $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    /** The icon colour in by-state mode. Boolean mode uses trueColor and falseColor instead. */
    public function color(string|Closure|null $color): static
    {
        $this->color = $color;

        return $this;
    }

    /**
     * The icon's drawn size, on v5's six-case `IconSize` vocabulary. A string is accepted and held
     * to the same six cases; anything else is refused by name rather than silently drawing the
     * default. v5 passes an unrecognised string through as a raw CSS size, which this renderer
     * cannot honour.
     */
    public function size(IconSize|string|null $size): static
    {
        $this->size = $size === null ? null : self::iconSizeValue($size);

        return $this;
    }

    /** @throws InvalidArgumentException when the string names no `IconSize` case. */
    private static function iconSizeValue(IconSize|string $size): string
    {
        if ($size instanceof IconSize) {
            return $size->value;
        }

        $case = IconSize::tryFrom($size);

        if ($case === null) {
            throw new InvalidArgumentException(sprintf(
                'The icon size [%s] is not one of Oriel\'s six: %s. Filament v5 would pass it through as a raw CSS size; Oriel refuses it, because the renderer compiles sizes to authoring-time class literals and an unknown one would draw nothing at all.',
                $size,
                implode(', ', array_column(IconSize::cases(), 'value')),
            ));
        }

        return $case->value;
    }

    public function trueIcon(string $icon): static
    {
        $this->trueIcon = $icon;

        return $this;
    }

    public function falseIcon(string $icon): static
    {
        $this->falseIcon = $icon;

        return $this;
    }

    public function trueColor(string $color): static
    {
        $this->trueColor = $color;

        return $this;
    }

    public function falseColor(string $color): static
    {
        $this->falseColor = $color;

        return $this;
    }

    /**
     * The static icon configuration on the wire.
     *
     * @return array<string, mixed>
     */
    protected function iconDisplayProps(): array
    {
        return $this->size === null ? [] : ['size' => $this->size];
    }

    protected function serializeIconCell(mixed $value, mixed $record = null): mixed
    {
        if ($this->icon !== null) {
            $icon = $this->stringOrNull($this->evaluateForRecord($this->icon, $value, $record)) ?? '';
            $color = $this->resolveByStateColor($value, $record);
            $label = $this->iconStateLabel($value);
        } else {
            $truthy = (bool) $value;
            $icon = $truthy ? $this->trueIcon : $this->falseIcon;
            $color = $truthy ? $this->trueColor : $this->falseColor;
            $label = $this->iconBooleanLabel($truthy);
        }

        $cell = ['icon' => $icon];

        if ($color !== null && $color !== '') {
            $cell['color'] = $color;
        }

        $cell['label'] = $label;

        return $cell;
    }

    private function resolveByStateColor(mixed $value, mixed $record): ?string
    {
        if ($this->color === null) {
            return null;
        }

        $color = $this->color instanceof Closure
            ? $this->evaluateForRecord($this->color, $value, $record)
            : $this->color;

        return $this->stringOrNull($color);
    }

    private function iconStateLabel(mixed $value): string
    {
        if (is_string($value) || is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (is_bool($value)) {
            return $this->iconBooleanLabel($value);
        }

        return '';
    }

    /**
     * The accessible boolean label, resolved through the package translations at serialization.
     * Emitted even at its English default, so a non-English locale carries its own copy.
     */
    private function iconBooleanLabel(bool $truthy): string
    {
        return $this->chrome('tables.'.($truthy ? 'boolean_true' : 'boolean_false'));
    }

    /**
     * The icon cell: `{ icon, color?, label }`, always structured. Wired through the trait so
     * IconColumn and IconEntry cannot drift.
     */
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        return $this->serializeIconCell($value, $record);
    }
}
