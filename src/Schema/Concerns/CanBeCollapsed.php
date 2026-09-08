<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;

/**
 * Client-only collapse, under Filament v5's own name for it.
 *
 * ONE CONCERN ACROSS THE THREE COMPONENTS v5 SHARES IT ACROSS (ninth election
 * verdict 8, 2026-09-08). v5 keeps `CanBeCollapsed` in
 * `Schemas\Components\Concerns` and composes it into exactly three classes:
 * `Section`, `Repeater` and `Builder` (verified at v5.8.0, with the grep that
 * finds those three as its own control). Oriel now mirrors that set.
 *
 * WHAT THIS REPLACES, and why the replacement needed an election rather than a
 * refactor. `Section` carried its own pair and the two compound fields shared a
 * second copy under `Fields\Concerns`, whose docblock recorded the reason it
 * stopped there: "v5 scopes its equivalent to every schema component, Oriel's
 * Section carries persistCollapsed() on top of the pair, and handing Repeater
 * and Builder a persistCollapsed() they have no use for would be worse than the
 * duplication." The first half of that reason is FALSIFIED by the upstream it
 * was deferring to, since v5's single trait carries `persistCollapsed()` and
 * `Builder`/`Repeater` both branch on it to wrap each item's collapsed state in
 * Alpine's `$persist()`. The second half is NOT falsified, and it is why
 * `persistCollapsed()` is not here.
 *
 * `persistCollapsed()` STAYS ON `Section` until its renderer half exists.
 * Oriel's renderer carries `persistCollapsed` on `OrielSection.vue` alone, and
 * per-item persistence needs an item identity stable ACROSS VISITS that Oriel
 * has not got: an item's id is a per-mount counter, and the record key covers
 * only rows already backed by a record, so a new unsaved row has none. Putting
 * the method on the two compound fields today would serialise a prop nothing
 * reads, which is the inert control the project refuses. It joins this trait
 * when the filed per-item work ships its renderer half.
 *
 * `Table\Group` IS DELIBERATELY EXCLUDED, and on v5's own factoring rather than
 * on the cost of reconciling it. v5's `Tables\Grouping\Group` does not use the
 * shared trait either: it declares its own `protected bool $isCollapsible` with
 * a plain-bool setter and a getter that never evaluates. Oriel's Group mirrors
 * that one for one already, so widening it to accept a Closure would move past
 * v5 for no consumer.
 *
 * `Columns\Layout\Component` is excluded for a different and harder reason: by
 * ADR-0034 L2 it is its own hierarchy, extending nothing, so it cannot reach
 * `propUnlessResolved()` at all.
 */
trait CanBeCollapsed
{
    /** Opts the component into collapsing. Filament's name. */
    public function collapsible(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('collapsible', $condition, false);
    }

    /**
     * Starts collapsed. As in v5, asking for this implies collapsible(): a
     * collapsed region nobody can expand is an inert control.
     *
     * A literal `false` returns untouched rather than writing the default,
     * which is what keeps it from implying collapsible() on the way past.
     */
    public function collapsed(bool|Closure $condition = true): static
    {
        if ($condition === false) {
            return $this;
        }

        return $this->collapsible()->propUnlessResolved('collapsed', $condition, false);
    }
}
