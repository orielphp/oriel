<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;

/**
 * Hint text and an optional icon at the trailing edge of the label row. The hint is props (Oriel
 * has no Icon node); afterLabel() still takes any node. `hintIconTooltip()` is refused because
 * the tooltip is hintIcon()'s second argument. `hintAction()` adds to the after-label slot, as v5's
 * setUpHint() does (ADR-0081 amendment of 2026-11-29).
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

    /** v5's: an action, or a closure returning one, evaluated with the field's injections. */
    public function hintAction(Action|Closure $action): static
    {
        return $this->hintActions([$action]);
    }

    /** @param  array<Action|ActionGroup|Closure>  $actions */
    public function hintActions(array $actions): static
    {
        return $this->appendSlotEntries('after-label', $actions);
    }
}
