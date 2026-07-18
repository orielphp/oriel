<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Closure;

/**
 * A column that renders an icon per row (ADR-0024 D5). Boolean mode is the
 * default intent: a truthy state renders the true icon in the true color and a
 * falsy state the false icon in the false color, matching Filament's defaults
 * (true resolves to circle-check in success, false to circle-x in danger).
 * Setting icon() switches to by-state mode, resolving the icon (and color) from
 * the row state. Because the icon carries meaning, every cell also carries a
 * `label`, the accessible text the renderer exposes, so a screen reader
 * announces the state and the axe gate stays green.
 *
 * The cell is always structured: `{ icon, color?, label }` (ADR-0024 D2).
 */
final class IconColumn extends Column
{
    protected ?Closure $icon = null;

    protected string|Closure|null $color = null;

    protected ?string $size = null;

    protected string $trueIcon = 'circle-check';

    protected string $falseIcon = 'circle-x';

    protected string $trueColor = 'success';

    protected string $falseColor = 'danger';

    public string $type {
        get => 'icon';
    }

    public static function make(string $key): self
    {
        $column = new self($key);
        $column->configure();

        return $column;
    }

    /**
     * Boolean mode is the default and needs no call; this exists for parity and
     * to re-enable it after icon() was set. When on, a truthy state renders the
     * true icon/color and a falsy state the false icon/color.
     */
    public function boolean(bool $condition = true): static
    {
        // Turning boolean mode on clears any by-state icon so the boolean
        // resolution wins; turning it off is a no-op unless icon() is set.
        if ($condition) {
            $this->icon = null;
        }

        return $this;
    }

    /**
     * Resolves the icon name from the row state (by-state mode), evaluated with
     * `state`, `record`, and `column`. Overrides boolean mode.
     */
    public function icon(Closure $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    /**
     * The icon color in by-state mode, a static name or a per record closure
     * using the shared ADR-0008 vocabulary. Boolean mode uses trueColor and
     * falseColor instead.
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
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $column = parent::toArray();

        if ($this->size !== null) {
            $column['size'] = $this->size;
        }

        return $column;
    }

    /**
     * The icon cell: `{ icon, color?, label }`. Always structured (ADR-0024 D2).
     */
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        if ($this->icon !== null) {
            $icon = $this->stringOrNull($this->evaluateForRecord($this->icon, $value, $record)) ?? '';
            $color = $this->resolveByStateColor($value, $record);
            $label = $this->stateLabel($value);
        } else {
            $truthy = (bool) $value;
            $icon = $truthy ? $this->trueIcon : $this->falseIcon;
            $color = $truthy ? $this->trueColor : $this->falseColor;
            $label = $this->booleanLabel($truthy);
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

    private function stateLabel(mixed $value): string
    {
        if (is_string($value) || is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (is_bool($value)) {
            return $this->booleanLabel($value);
        }

        return '';
    }

    /**
     * The accessible boolean label, resolved through the package translation
     * namespace at serialization (ADR-0014). Emitted on the wire even at its
     * English default so a non-English locale carries its own copy; the English
     * keys resolve to the same `Yes`/`No` the cell carried before, so the
     * fixtures stay byte identical.
     */
    private function booleanLabel(bool $truthy): string
    {
        return (string) trans('oriel::tables.'.($truthy ? 'boolean_true' : 'boolean_false'));
    }
}
