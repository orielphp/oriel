<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Fields\Concerns\NormalizesOptions;

/**
 * A segmented single- or multi-choice control over the shared options
 * vocabulary (ADR-0091), following Filament's name.
 *
 * THE OPTIONS VOCABULARY IS NOT EXTENDED, and that is the finding the size
 * rests on. The gap read priced this member on "NormalizesOptions carries no
 * per-option icon or colour at all", which is true and is not the cost:
 * v5 does not put them in the options array either. `ToggleButtons` pulls
 * `HasColors` and `HasIcons` and reads them as PARALLEL MAPS keyed by option
 * value (`forms/src/Components/ToggleButtons.php:110-111` at v5.8.4,
 * `$this->getColor($value)` beside `$this->getIcon($value)`), which is exactly
 * the shape `Radio::descriptions()` already has here. So `OptionList` and
 * `NormalizesOptions` are untouched, and no fixture carrying an `options` array
 * moves.
 *
 * WHAT IT RENDERS ON, and why it is not a toggle group. v5's control is a
 * native `<input type="radio">` or `<input type="checkbox">` with a `<label>`
 * styled as a button (`:130-141`), and its container carries `role="radiogroup"`
 * when single and `role="group"` when multiple (`:94`). The renderer therefore
 * composes the already-vendored radio-group and checkbox primitives rather than
 * shadcn-vue's `toggle-group`, whose items are `aria-pressed` buttons under a
 * plain `role="group"`: naming a group of toggle buttons `radiogroup` would be
 * the invalid ARIA relationship this project refuses to reproduce, and leaving
 * it `group` would announce a mutually exclusive choice as a row of independent
 * toggles. The reasoning is ADR-0083 D3's, one field over.
 *
 * REFUSED, each with its ground on the parity row: `disableOptionWhen()` (v5
 * shares it across four fields and Oriel implements it on none, so building it
 * here alone is the per-surface fork the concern traits exist to prevent),
 * `gridDirection()` (no Oriel precedent, and v5 itself skips it under both
 * `inline()` and `grouped()`), `fixIndistinctState()` and
 * `disableOptionsWhenSelectedInSiblingRepeaterItems()` (both open by calling
 * `distinct()`, which Oriel does not have), the array-valued custom shade form
 * of `colors()`, and v5's enum-interface fallbacks for colour and icon.
 */
final class ToggleButtons extends Field
{
    use NormalizesOptions;

    /**
     * The initial selection. A scalar under the single default, a list under
     * multiple(), following Select's own two shapes. A scalar has no natural
     * empty to minimise against and is always emitted once set; an empty list
     * is, so it is omitted.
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
     * ADR-0029 fill. Which shape is legal depends on multiple(), which may
     * itself be a Closure at this point, so both are accepted and the renderer's
     * own default resolver reconciles them.
     */
    protected function fillDefault(mixed $value): void
    {
        if (is_array($value) ? array_is_list($value) : (is_string($value) || is_int($value) || is_float($value))) {
            $this->default($value);
        }
    }

    /**
     * Turns the control into a multi-select. The state becomes a list and the
     * container's role moves from `radiogroup` to `group`, which is v5's own
     * split at `ToggleButtons.php:94`.
     */
    public function multiple(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('multiple', $condition, false);
    }

    /**
     * Lays the buttons out in one wrapping row rather than a grid. v5 skips the
     * grid entirely when this is set (`:87-89`), so columns() and this are
     * alternatives rather than layers.
     */
    public function inline(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('inline', $condition, false);
    }

    /**
     * Joins the buttons into one segmented bar, v5's `grouped()`. It is a pure
     * presentation fork in v5 too: the ARIA is identical on both paths and only
     * the classes and the per-option wrapper change (`:165-240`).
     */
    public function grouped(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('grouped', $condition, false);
    }

    /**
     * Drops the visible word from each button, leaving the icon to carry it.
     * The word still names the button for assistive technology, which is v5's
     * own treatment (`:117`, an `aria-label` from the stripped label), so this
     * is a visual suppression rather than a removal.
     */
    public function hiddenButtonLabels(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('hiddenButtonLabels', $condition, false);
    }

    /**
     * The number of grid columns the buttons lay out in, the same key and the
     * same default CheckboxList uses.
     */
    public function columns(int|Closure $columns): static
    {
        return $this->propUnlessResolved('columns', $columns, 1);
    }

    /**
     * Per-option colours, an associative map keyed by option value
     * (['published' => 'success']), matching Filament's `colors()`. A parallel
     * map rather than a key inside the options array, which is v5's shape and
     * `Radio::descriptions()`'s.
     *
     * The vocabulary is Oriel's bounded colour set rather than v5's open one,
     * the divergence `HasToggleAppearance` already records: an unknown name
     * warns in the renderer's dev build instead of producing an unstyled
     * button. v5's array form, a custom shade map, is refused with it.
     *
     * @param  array<array-key, mixed>|Closure  $colors
     */
    public function colors(array|Closure $colors): static
    {
        return $this->prop('colors', $colors);
    }

    /**
     * Per-option icons, keyed the same way, matching Filament's `icons()`. The
     * name is resolved against the renderer's curated registry, so an unknown
     * one draws nothing and warns rather than breaking the row.
     *
     * @param  array<array-key, mixed>|Closure  $icons
     */
    public function icons(array|Closure $icons): static
    {
        return $this->prop('icons', $icons);
    }

    /**
     * Per-option tooltips, keyed the same way, matching Filament's `tooltips()`.
     *
     * ONE BEHAVIOUR RIDES WITH IT, and it is not cosmetic: v5 keeps a disabled
     * option's control ENABLED when it carries a tooltip (`:118`), because a
     * disabled element cannot show one, and leans on `aria-disabled` alone. The
     * renderer copies that, so a tooltip on a disabled option is readable rather
     * than silently dead.
     *
     * @param  array<array-key, mixed>|Closure  $tooltips
     */
    public function tooltips(array|Closure $tooltips): static
    {
        return $this->prop('tooltips', $tooltips);
    }

    /**
     * The two-option Yes/No sugar, following Filament's name AND its body: v5's
     * `boolean()` is itself sugar over `options()`, `colors()` and `icons()`
     * (`:242-260`), seeding the integer pair with success/danger and a
     * check/cross. Reproduced with the same three calls, so an author can
     * override any of them afterwards exactly as in v5.
     *
     * Pair with a boolean validation rule in the FormRequest, which accepts 1
     * and 0. The derived whitelist is dropped for the reason Radio drops it: a
     * JSON `false` is neither 1 nor 0 under Laravel's string comparison.
     */
    public function boolean(string|Closure|null $trueLabel = null, string|Closure|null $falseLabel = null): static
    {
        return $this->withoutOptionWhitelist()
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

        // A construction guard for the one combination that cannot mean
        // anything. boolean() declares exactly two mutually exclusive values,
        // so multiple() over it offers a reader "both yes and no". v5 draws it
        // regardless; the CheckboxList guard above this one is the precedent
        // for refusing an authoring mistake the renderer would paint happily.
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

    /** The whitelist applies per chosen value (`{name}.*`) once the state is a list. */
    protected function validatesOptionsPerItem(): bool
    {
        return $this->propValue('multiple') === true;
    }
}
