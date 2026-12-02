<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;

/**
 * Text and icons on the leading and trailing edges of a value. v5 uses it on `TextInput`,
 * `TagsInput`, `Select`, `DateTimePicker` (so `DatePicker` and `TimePicker`), `ColorPicker` and
 * `TextEntry`, form fields and an infolist entry alike, so it lives under `Schema/Concerns/`
 * rather than with the fields.
 *
 * `prefixAction()` and `suffixAction()` put Action nodes in the field's `prefix-actions` and
 * `suffix-actions` slots, drawn beside the affixes; a closure asking for `$set` or `$get` runs on
 * the form's reactive pass with the field as `$component` and its `$state` (ADR-0060 amendment of
 * 2026-11-29).
 *
 * Refused: `inlinePrefix()` and `inlineSuffix()`, which choose between two CSS compositions.
 * Oriel draws one, so the setter would be a flag with one live state.
 */
trait HasAffixes
{
    protected string|Closure|null $prefix = null;

    protected string|Closure|null $suffix = null;

    protected string|Closure|null $prefixIcon = null;

    protected string|Closure|null $suffixIcon = null;

    protected string|Closure|null $prefixIconColor = null;

    protected string|Closure|null $suffixIconColor = null;

    /** v5's: an action, or a closure returning one, evaluated with the field's injections. */
    public function prefixAction(Action|Closure $action): static
    {
        return $this->prefixActions([$action]);
    }

    /** @param  array<Action|ActionGroup|Closure>  $actions */
    public function prefixActions(array $actions): static
    {
        return $this->appendSlotEntries('prefix-actions', $actions);
    }

    public function suffixAction(Action|Closure $action): static
    {
        return $this->suffixActions([$action]);
    }

    /** @param  array<Action|ActionGroup|Closure>  $actions */
    public function suffixActions(array $actions): static
    {
        return $this->appendSlotEntries('suffix-actions', $actions);
    }

    /** Static text on the leading edge, such as a currency symbol. */
    public function prefix(string|Closure|null $label): static
    {
        $this->prefix = $label;

        return $this;
    }

    /** Static text on the trailing edge, such as a unit. */
    public function suffix(string|Closure|null $label): static
    {
        $this->suffix = $label;

        return $this;
    }

    /**
     * An icon on the leading edge, named from the curated registry. It is decorative and carries
     * `aria-hidden`: the control is already named by its label, and an announced affix icon would
     * add a second name, as in v5.
     */
    public function prefixIcon(string|Closure|null $icon): static
    {
        $this->prefixIcon = $icon;

        return $this;
    }

    /** An icon on the trailing edge, on the same terms as prefixIcon(). */
    public function suffixIcon(string|Closure|null $icon): static
    {
        $this->suffixIcon = $icon;

        return $this;
    }

    /**
     * The leading icon's colour. `gray` is what an unset affix icon colour resolves to in v5, so it
     * is the omitted default.
     */
    public function prefixIconColor(string|Closure|null $color): static
    {
        $this->prefixIconColor = $color;

        return $this;
    }

    /** The trailing icon's colour, on the same terms as prefixIconColor(). */
    public function suffixIconColor(string|Closure|null $color): static
    {
        $this->suffixIconColor = $color;

        return $this;
    }

    /**
     * The canonical affix props, merged by whichever surface carries them. Every closure resolves
     * here, at serialization, with no form state, so an affixed field never marks its form
     * reactive. An icon colour with no icon to colour is dropped: a prop decorating something
     * absent is not canonical form.
     *
     * @return array<string, string>
     */
    protected function affixProps(): array
    {
        $props = [];

        foreach (['prefix' => $this->prefix, 'suffix' => $this->suffix] as $key => $label) {
            $resolved = $this->evaluate($label);

            if (is_string($resolved) && $resolved !== '') {
                $props[$key] = $resolved;
            }
        }

        foreach ([['prefix', $this->prefixIcon, $this->prefixIconColor], ['suffix', $this->suffixIcon, $this->suffixIconColor]] as [$edge, $icon, $color]) {
            $resolvedIcon = $this->evaluate($icon);

            if (! is_string($resolvedIcon) || $resolvedIcon === '') {
                continue;
            }

            $props[$edge.'Icon'] = $resolvedIcon;

            $resolvedColor = $this->evaluate($color);

            if (is_string($resolvedColor) && $resolvedColor !== '' && $resolvedColor !== 'gray') {
                $props[$edge.'IconColor'] = $resolvedColor;
            }
        }

        return $props;
    }
}
