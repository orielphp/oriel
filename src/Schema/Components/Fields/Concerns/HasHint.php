<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;

/**
 * The hint family: text and an optional icon drawn at the trailing edge of a
 * field's label row, ported from Filament v5's
 * `forms/src/Components/Concerns/HasHint.php` at v5.8.1.
 *
 * THIS IS THE ONE MEASURED CONSUMER DEMAND behind the shared field frame. the consumer
 * renders a help icon as a sibling immediately after `<field-label>` in all 21
 * of its labelled field templates (26 files in
 * `resources/views/html/field/form/`, of which 5 are dispatchers, a counter
 * partial, or label-less pseudo-types), through one shared `Html::helpIcon()`
 * macro, always as a hover tooltip and always as PLAIN TEXT — its macro carries
 * an HTML mode that no call site exercises.
 *
 * TWO DELIBERATE DIVERGENCES FROM v5, both recorded per the doctrine.
 *
 * FIRST, the hint is PROPS here and CHILD COMPONENTS in v5. v5's `setUpHint()`
 * pushes a `Text` and an `Icon` component into its own `afterLabel()` slot, so
 * the hint is a preset over the extra-content mechanism. Oriel has the same
 * mechanism (`HasExtraContent`) but no `Icon` NODE — the icon registry and the
 * icon cell renderer ship, an icon-as-a-node does not — and manufacturing one
 * so that a preset could compose it would be building a node type for a
 * preset's benefit. The slot stays the general door: an author who wants an
 * arbitrary node beside the label writes `afterLabel([...])` and gets it.
 *
 * SECOND, `hintIconTooltip()` is REFUSED as redundant rather than ported. v5
 * needs it because `hintIcon()` may be called without a tooltip and the tooltip
 * set later; here the tooltip is `hintIcon()`'s own second argument, which is
 * also v5's signature, so a separate setter would express nothing new and would
 * add an ordering hazard (a tooltip set before its icon has nothing to attach
 * to). `hintActions()` is refused on the same ground: the `after-label` slot
 * already takes an Action node.
 */
trait HasHint
{
    /**
     * Text at the trailing edge of the label row. v5 draws it opposite the
     * label; so does the renderer here.
     */
    public function hint(string|Closure $hint): static
    {
        return $this->prop('hint', $hint);
    }

    /**
     * An icon beside the hint, with the text it announces. The tooltip is the
     * icon's ACCESSIBLE NAME as well as its hover text, which is the half v5
     * gets right and is worth keeping: v5's own `Icon::toEmbeddedHtml()` notes
     * that the icon SVG carries a baked-in `aria-hidden="true"`, so it appends a
     * visually hidden span carrying the tooltip text rather than leaving the
     * icon nameless.
     *
     * The tooltip is optional here as it is in v5, and an icon without one is
     * decorative: the renderer then marks it `aria-hidden` rather than shipping
     * an unnamed interactive-looking element.
     */
    public function hintIcon(string|Closure $icon, string|Closure|null $tooltip = null): static
    {
        $this->prop('hintIcon', $icon);

        return $tooltip === null ? $this : $this->prop('hintIconTooltip', $tooltip);
    }

    /**
     * The hint's colour, from the same vocabulary the display concerns use.
     */
    public function hintColor(string|Closure|null $color): static
    {
        return $this->prop('hintColor', $color);
    }
}
