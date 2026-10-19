<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasExtraInputAttributes;
use Oriel\Oriel\Schema\Components\Fields\Concerns\NormalizesOptions;
use Oriel\Oriel\Schema\Enums\GridDirection;
use Oriel\Oriel\Schema\Enums\Size;

/**
 * A segmented single or multi-choice control. Per-option colours and icons are parallel maps keyed
 * by option value, as in v5, so the options vocabulary is unchanged. Renders on the vendored
 * radio-group and checkbox primitives, `role="radiogroup"` single or `role="group"` multiple as in
 * v5, rather than toggle-group's `aria-pressed` buttons.
 *
 * Refused: `disableOptionWhen()` (implemented on no Oriel field), `fixIndistinctState()` and
 * `disableOptionsWhenSelectedInSiblingRepeaterItems()` (both need `distinct()`), the custom shade
 * form of `colors()`, and v5's enum-interface fallbacks.
 */
final class ToggleButtons extends Field
{
    use HasExtraInputAttributes;
    use NormalizesOptions;

    /**
     * A scalar when single, a list under multiple(); an empty list is omitted.
     *
     * @param  array<array-key, mixed>|string|int|float|Closure  $default
     */
    public function default(array|string|int|float|Closure $default): static
    {
        return is_array($default)
            ? $this->propUnlessResolved('default', $default, [])
            : $this->prop('default', $default);
    }

    /**
     * Fill: both shapes are accepted, since multiple() may be a closure here; the renderer
     * reconciles.
     */
    protected function fillDefault(mixed $value): void
    {
        if (is_array($value) ? array_is_list($value) : (is_string($value) || is_int($value) || is_float($value))) {
            $this->default($value);
        }
    }

    /** The state becomes a list and the role `group`, as in v5. */
    public function multiple(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('multiple', $condition, false);
    }

    /** One wrapping row instead of the grid; as in v5, columns() and this are alternatives. */
    public function inline(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('inline', $condition, false);
    }

    /** Presentation only, as in v5. */
    public function grouped(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('grouped', $condition, false);
    }

    /** The word still names each button for assistive technology, as in v5. */
    public function hiddenButtonLabels(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('hiddenButtonLabels', $condition, false);
    }

    /** The same key and default as CheckboxList. */
    public function columns(int|Closure $columns): static
    {
        return $this->propUnlessResolved('columns', $columns, 1);
    }

    /** v5's default is Column, down each column then across; neither inline() nor grouped() reads it. */
    public function gridDirection(GridDirection|string|Closure|null $direction): static
    {
        if (is_string($direction)) {
            $direction = GridDirection::tryFrom($direction)
                ?? throw new InvalidArgumentException(sprintf('A grid direction is "row" or "column", not "%s".', $direction));
        }

        return $this->prop('gridDirection', $direction);
    }

    /** Each button fills its column, the inline row or the joined bar. */
    public function fullWidth(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('fullWidth', $condition, false);
    }

    /** v5's five button sizes; `md` is the default and is omitted. A closure is checked when it resolves. */
    public function size(Size|string|Closure $size): static
    {
        return $this->propUnlessResolved('size', $size instanceof Closure ? $size : self::sizeValue($size), Size::Medium->value);
    }

    private static function sizeValue(mixed $size): string
    {
        if ($size instanceof Size) {
            return $size->value;
        }

        return (is_string($size) ? Size::tryFrom($size)?->value : null)
            ?? throw new InvalidArgumentException(sprintf('A toggle button size is one of %s, not "%s".', implode(', ', array_column(Size::cases(), 'value')), is_string($size) ? $size : get_debug_type($size)));
    }

    /**
     * Keyed by option value. Oriel's bounded colour set rather than v5's open one: an unknown name
     * warns in the dev build.
     *
     * @param  array<array-key, mixed>|Closure  $colors
     */
    public function colors(array|Closure $colors): static
    {
        return $this->prop('colors', $colors);
    }

    /**
     * Keyed by option value, resolved against the icon registry; an unknown name draws nothing and
     * warns.
     *
     * @param  array<array-key, mixed>|Closure  $icons
     */
    public function icons(array|Closure $icons): static
    {
        return $this->prop('icons', $icons);
    }

    /**
     * Keyed by option value. A disabled option with a tooltip stays enabled with `aria-disabled`,
     * as in v5, since a disabled element cannot show a tooltip.
     *
     * @param  array<array-key, mixed>|Closure  $tooltips
     */
    public function tooltips(array|Closure $tooltips): static
    {
        return $this->prop('tooltips', $tooltips);
    }

    /**
     * v5's boolean(): options 1 and 0 with success/danger colours and check/cross icons, each
     * overridable afterwards. Composition derives `boolean` in place of the whitelist, as on
     * Radio.
     */
    public function boolean(string|Closure|null $trueLabel = null, string|Closure|null $falseLabel = null): static
    {
        return $this->withBooleanOptions()
            ->options([
                ['value' => 1, 'label' => $trueLabel === null ? $this->chrome('forms.boolean_true') : $this->evaluate($trueLabel)],
                ['value' => 0, 'label' => $falseLabel === null ? $this->chrome('forms.boolean_false') : $this->evaluate($falseLabel)],
            ])
            ->colors([1 => 'success', 0 => 'danger'])
            ->icons([1 => 'check', 0 => 'circle-x']);
    }

    protected function type(): string
    {
        return 'toggle-buttons';
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = $this->withNormalizedOptions(parent::resolveProps());

        // A closure size answered after the default comparison, so it is checked and folded here.
        if (array_key_exists('size', $props)) {
            $props['size'] = self::sizeValue($props['size']);

            if ($props['size'] === Size::Medium->value) {
                unset($props['size']);
            }
        }

        // Column is the default, so only Row travels, as on CheckboxList.
        $direction = $props['gridDirection'] ?? null;
        $direction = is_string($direction) ? GridDirection::tryFrom($direction) : $direction;
        unset($props['gridDirection']);

        if ($direction === GridDirection::Row) {
            $props['gridDirection'] = GridDirection::Row->value;
        }

        // multiple() over boolean() would offer "both yes and no"; v5 draws it regardless.
        if (($props['multiple'] ?? false) === true && $this->hasBooleanOptions($props)) {
            throw new InvalidArgumentException(sprintf(
                'ToggleButtons "%s" declares boolean() with multiple(); the two values are mutually exclusive, so a multi-select over them cannot mean anything.',
                is_string($name = $this->propValue('name')) ? $name : '',
            ));
        }

        return $props;
    }

    /**
     * @param  array<string, mixed>  $props
     */
    private function hasBooleanOptions(array $props): bool
    {
        return ($props['colors'] ?? null) === [1 => 'success', 0 => 'danger']
            && array_column(is_array($props['options'] ?? null) ? $props['options'] : [], 'value') === [1, 0];
    }

    /** Applied per chosen value once the state is a list. */
    protected function validatesOptionsPerItem(): bool
    {
        return $this->propValue('multiple') === true;
    }
}
