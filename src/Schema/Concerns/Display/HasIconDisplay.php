<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;

/**
 * Rendering a value as an icon (ADR-0024 D5, extracted by ADR-0036 E1), shared
 * by IconColumn and IconEntry.
 *
 * Boolean mode is the default intent: a truthy state renders the true icon in
 * the true colour and a falsy state the false icon in the false colour,
 * matching Filament's defaults. Setting icon() switches to by-state mode.
 * Because the icon carries meaning, every cell also carries a `label`, the
 * accessible text the renderer exposes, so a screen reader announces the state
 * and the axe gate stays green.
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
     * Boolean mode is the default and needs no call; this exists for parity and
     * to re-enable it after icon() was set.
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

    /**
     * The icon colour in by-state mode, using the shared ADR-0008 vocabulary.
     * Boolean mode uses trueColor and falseColor instead.
     */
    public function color(string|Closure|null $color): static
    {
        $this->color = $color;

        return $this;
    }

    public function size(?string $size): static
    {
        $this->size = $size;

        return $this;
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

    /** The icon cell: `{ icon, color?, label }`. Always structured (ADR-0024 D2). */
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
     * The accessible boolean label, resolved through the package translation
     * namespace at serialization (ADR-0014). Emitted on the wire even at its
     * English default so a non-English locale carries its own copy.
     */
    private function iconBooleanLabel(bool $truthy): string
    {
        return (string) trans('oriel::tables.'.($truthy ? 'boolean_true' : 'boolean_false'));
    }

    /**
     * The icon cell: `{ icon, color?, label }`. Always structured (ADR-0024 D2).
     *
     * The wiring lands through the trait rather than once per surface: it was
     * byte identical on IconColumn and IconEntry, which is the fork this concern
     * exists to prevent (ADR-0036 E1, "extraction, never duplication").
     */
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        return $this->serializeIconCell($value, $record);
    }
}
