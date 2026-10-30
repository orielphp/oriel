<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;

/**
 * Tighter padding on a container, under v5's name. v5 composes it into `Section` and
 * `EmptyState`, and Oriel mirrors that set. Presentation only: the wire carries a flag and the
 * renderer owns the padding scale.
 */
trait CanBeCompact
{
    public function compact(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('compact', $condition, false);
    }
}
