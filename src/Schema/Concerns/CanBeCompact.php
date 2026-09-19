<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;

/**
 * Tighter padding on a container (ADR-0086), under Filament v5's own name.
 *
 * v5 keeps this in `Schemas\Components\Concerns` and composes it into `Section`
 * and `EmptyState` (`Callout` has neither this nor `CanBeContained`, counted at
 * v5.8.2). Oriel mirrors that set, so the trait ships with its second consumer
 * rather than ahead of it.
 *
 * It is presentation only: the wire carries a flag and the renderer owns which
 * padding scale it means, the same shape `collapsible` already has.
 */
trait CanBeCompact
{
    public function compact(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('compact', $condition, false);
    }
}
