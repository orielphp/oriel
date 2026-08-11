<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;

/**
 * Text and icons attached to the leading and trailing edges of a value
 * (ADR-0060), Filament v5's `HasAffixes`.
 *
 * THE WIDEST SHARED PLACEMENT IN THIS BUNDLE, and the widest v5 has: the trait
 * is used by `TextInput`, `TagsInput`, `Select`, `DateTimePicker` (and so by
 * `DatePicker` and `TimePicker`, which subclass it), `ColorPicker`, and
 * `TextEntry` — six declarations spanning form fields AND an infolist entry. It
 * is filed in this document as a TextInput tuner, which is a third of the truth.
 * Landing it once here is the ADR-0049 rule doing exactly the job it was written
 * for; landing it on `TextInput` alone would have meant writing the same emitter
 * seven more times, which is what ADR-0049 found had already happened to text.
 *
 * It lives under `Schema/Concerns/` rather than `Schema/Components/Fields/
 * Concerns/` because `TextEntry` is not a field, and ADR-0016 files a
 * cross-builder capability here.
 *
 * NOT AN AFFIX, DELIBERATELY: v5's `prefixAction()`/`suffixAction()` put a real
 * `<button>` in the same slot, and they are a different capability wearing the
 * same prefix — an Action, with its own dispatch, authorization and modal
 * surface, which Oriel already models as an Action node rather than as chrome on
 * a field. They are refused here rather than half-built.
 *
 * REFUSED, with the reason recorded: `inlinePrefix()`/`inlineSuffix()`. They
 * choose between two of v5's own CSS compositions (an affix inside the input's
 * border versus in a bordered segment beside it). Oriel draws one composition,
 * so a setter that toggled between them would be a flag with one live state.
 */
trait HasAffixes
{
    protected string|Closure|null $prefix = null;

    protected string|Closure|null $suffix = null;

    protected string|Closure|null $prefixIcon = null;

    protected string|Closure|null $suffixIcon = null;

    protected string|Closure|null $prefixIconColor = null;

    protected string|Closure|null $suffixIconColor = null;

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
     * An icon on the leading edge, named from the curated registry (ADR-0024
     * D3). It is DECORATIVE and carries `aria-hidden`: the control is already
     * named by its label, so an announced affix icon would add a second name for
     * one field. v5's affix icons are decorative too — `generate_icon_html()`
     * bakes `aria-hidden` into the SVG it emits — so this matches rather than
     * diverges.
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
     * The leading icon's colour, from the shared ADR-0008 / ADR-0010
     * vocabulary. `gray` is what v5 resolves an unset affix icon colour to
     * (`Field.php:537`), so it is the omitted default here.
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
     * The canonical affix props, merged by whichever surface carries them.
     *
     * Every closure resolves HERE, at serialization (ADR-0017 D2), and none of
     * them is handed form state, so an affixed field never marks its form
     * reactive (ADR-0060 D3).
     *
     * An icon colour with no icon to colour is DROPPED rather than emitted,
     * following the `chartColor()` precedent in ADR-0059: a prop that decorates
     * something absent is not canonical form.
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
