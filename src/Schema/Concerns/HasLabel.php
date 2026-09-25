<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;

/**
 * The visible label prop, shared by a form field, an action and an action group. Set through
 * prop(), which resolves a Closure at serialization.
 */
trait HasLabel
{
    public function label(string|Closure $label): static
    {
        return $this->prop('label', $label);
    }

    /**
     * Hides the label visually, keeping it on the wire as the accessible name, v5's name and
     * semantics. Omitted from the wire until set.
     *
     * A table column does not get this: a headerless table is columns-layout mode's answer to a
     * redundant heading, not a per-column label flag.
     */
    public function hiddenLabel(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('hiddenLabel', $condition, false);
    }
}
