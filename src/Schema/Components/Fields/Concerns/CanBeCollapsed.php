<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;

/**
 * Item level collapsing on a compound field, under Filament v5's own name for
 * it (`CanBeCollapsed`, which v5 keeps in `Schemas\Components\Concerns` and
 * composes into Repeater; verified against the 5.x branch).
 *
 * SCOPED TO THE COMPOUND FIELDS, where v5's is scoped to every schema
 * component. Oriel's Section carries the same two setters plus
 * `persistCollapsed()` (ADR-0032 P1), which a repeater item has no equivalent
 * of, and handing Repeater and Builder a `persistCollapsed()` that reaches
 * nothing is exactly the inert-flag shape the project refuses. Unifying the
 * three is a separate decision, filed rather than taken here.
 */
trait CanBeCollapsed
{
    /** Opts items into collapsing (blocks, on a Builder). Filament's name. */
    public function collapsible(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('collapsible', $condition, false);
    }

    /**
     * Starts every item collapsed. As in v5, asking for this implies
     * collapsible(): a collapsed item nobody can expand is an inert control.
     */
    public function collapsed(bool|Closure $condition = true): static
    {
        $this->propUnlessResolved('collapsed', $condition, false);

        return $condition === false ? $this : $this->collapsible();
    }
}
