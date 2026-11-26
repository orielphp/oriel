<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Enums\IconSize;
use Oriel\Oriel\Schema\Support\OptionList;
use Oriel\Oriel\Support\Contracts\HasLabel;

/**
 * Renders a value as an icon, shared by IconColumn and IconEntry. Boolean mode is the default: a
 * truthy state renders the true icon in the true colour and a falsy one the false icon in the
 * false colour, v5's defaults, and a null state draws nothing. icon() switches to by-state mode,
 * and a color() that resolves wins over the boolean colours, as in v5. Every cell carries a
 * `label`, the accessible text for what the icon means. formatStateUsing() runs first, so the icon,
 * colour and boolean all resolve from the formatted state.
 */
trait HasIconDisplay
{
    protected string|Closure|null $icon = null;

    protected string|Closure|null $color = null;

    protected bool|Closure $isBoolean = true;

    protected IconSize|string|Closure|null $size = null;

    protected string|Closure $trueIcon = 'circle-check';

    protected string|Closure $falseIcon = 'circle-x';

    protected string|Closure $trueColor = 'success';

    protected string|Closure $falseColor = 'danger';

    /**
     * Boolean mode is the default. A literal true also re-enables it after icon() was set, and
     * `false` leaves a column with no icon() drawing nothing, as in v5. A Closure is asked per cell
     * with `state`, `record` and the column, and never clears an icon() that was set.
     */
    public function boolean(bool|Closure $condition = true): static
    {
        $this->isBoolean = $condition;

        if ($condition === true) {
            $this->icon = null;
        }

        return $this;
    }

    /**
     * The icon name, for every row when a string and from the state when a Closure (by-state
     * mode). Overrides boolean mode.
     */
    public function icon(string|Closure $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    /**
     * The icon colour. A colour that resolves wins over trueColor and falseColor in boolean mode
     * too, as in v5.
     */
    public function color(string|Closure|null $color): static
    {
        $this->color = $color;

        return $this;
    }

    /**
     * The icon's drawn size, on v5's six-case `IconSize` vocabulary. A string is accepted and held
     * to the same six cases; anything else is refused by name rather than silently drawing the
     * default, since the renderer cannot honour a raw CSS size.
     */
    public function size(IconSize|string|Closure|null $size): static
    {
        if (! $size instanceof Closure && $size !== null) {
            self::iconSizeValue($size);
        }

        $this->size = $size;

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

    public function trueIcon(string|Closure $icon): static
    {
        $this->trueIcon = $icon;

        return $this;
    }

    public function falseIcon(string|Closure $icon): static
    {
        $this->falseIcon = $icon;

        return $this;
    }

    public function trueColor(string|Closure $color): static
    {
        $this->trueColor = $color;

        return $this;
    }

    public function falseColor(string|Closure $color): static
    {
        $this->falseColor = $color;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    protected function iconDisplayProps(): array
    {
        $size = $this->evaluate($this->size);

        return $size instanceof IconSize || is_string($size) ? ['size' => self::iconSizeValue($size)] : [];
    }

    protected function serializeIconCell(mixed $value, mixed $record = null): mixed
    {
        $value = $this->formattedState($value, $record);
        $cell = $this->resolveIconCell($value, $record);

        return $cell === null ? null : $cell + $this->cellDecoration($value, $record);
    }

    /** @return array{icon: string, color?: string, label: string}|null */
    private function resolveIconCell(mixed $value, mixed $record): ?array
    {
        if ($this->icon !== null) {
            return $this->iconCell(
                $this->stringOrNull($this->evaluateForCell($this->icon, $value, $record)) ?? '',
                $this->resolveIconColor($value, $record),
                $this->iconStateLabel($value),
            );
        }

        if ($value === null || ! $this->isBooleanCell($value, $record)) {
            return null;
        }

        $truthy = (bool) $value;

        return $this->iconCell(
            $this->stringOrNull($this->evaluateForCell($truthy ? $this->trueIcon : $this->falseIcon, $value, $record)) ?? '',
            $this->resolveIconColor($value, $record) ?? $this->stringOrNull($this->evaluateForCell($truthy ? $this->trueColor : $this->falseColor, $value, $record)),
            $this->iconBooleanLabel($truthy),
        );
    }

    /** @return array{icon: string, color?: string, label: string} */
    private function iconCell(string $icon, ?string $color, string $label): array
    {
        $cell = ['icon' => $icon];

        if ($color !== null && $color !== '') {
            $cell['color'] = $color;
        }

        $cell['label'] = $label;

        return $cell;
    }

    private function isBooleanCell(mixed $value, mixed $record): bool
    {
        return (bool) $this->evaluateForCell($this->isBoolean, $value, $record);
    }

    private function evaluateForCell(mixed $setting, mixed $value, mixed $record): mixed
    {
        return $this->evaluate($setting, $this->displayInjections($value, $record));
    }

    private function resolveIconColor(mixed $value, mixed $record): ?string
    {
        $color = $this->stringOrNull($this->evaluateForCell($this->color, $value, $record));

        return $color === '' ? null : $color;
    }

    private function iconStateLabel(mixed $value): string
    {
        $value = $value instanceof HasLabel ? $value->getLabel() : OptionList::enumValue($value);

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
