<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;

/**
 * Hint text and an optional icon at the trailing edge of the label row, v5's HasHint. Divergences:
 * the hint is props here where v5 pushes Text and Icon components into afterLabel() (Oriel has no
 * Icon node; afterLabel() still takes any node). `hintIconTooltip()` is refused because the
 * tooltip is hintIcon()'s second argument, and `hintActions()` because the after-label slot
 * already takes an Action.
 */
trait HasHint
{
    public function hint(string|Closure $hint): static
    {
        return $this->prop('hint', $hint);
    }

    /**
     * The tooltip is the icon's accessible name as well as its hover text. Without one the icon is
     * decorative and rendered `aria-hidden`.
     */
    public function hintIcon(string|Closure $icon, string|Closure|null $tooltip = null): static
    {
        $this->prop('hintIcon', $icon);

        return $tooltip === null ? $this : $this->prop('hintIconTooltip', $tooltip);
    }

    public function hintColor(string|Closure|null $color): static
    {
        return $this->prop('hintColor', $color);
    }
}
