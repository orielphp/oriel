<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;

/**
 * Client-only collapse, under v5's name.
 *
 * v5 composes `CanBeCollapsed` into exactly `Section`, `Repeater` and `Builder`, and Oriel mirrors
 * that set.
 *
 * `persistCollapsed()` stays on `Section`. v5's trait carries it and `Builder` and `Repeater`
 * persist each item's collapsed state, but per-item persistence needs an item identity stable
 * across visits that Oriel lacks: an item's id is a per-mount counter, and a new unsaved row has
 * no record key. On the compound fields today it would serialize a prop nothing reads.
 *
 * `Table\Group` is excluded on v5's own factoring: v5's `Tables\Grouping\Group` declares its own
 * plain-bool `$isCollapsible`, which Oriel's Group mirrors. `Columns\Layout\Component` is its own
 * hierarchy and cannot reach `propUnlessResolved()`.
 */
trait CanBeCollapsed
{
    /** Opts the component into collapsing, v5's name. */
    public function collapsible(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('collapsible', $condition, false);
    }

    /**
     * Starts collapsed. As in v5, this implies collapsible(): a collapsed region nobody can expand
     * is an inert control. A literal `false` clears an earlier collapsed() without implying
     * collapsible() on the way past.
     */
    public function collapsed(bool|Closure $condition = true): static
    {
        if ($condition === false) {
            return $this->propUnless('collapsed', false, false);
        }

        return $this->collapsible()->propUnlessResolved('collapsed', $condition, false);
    }
}
