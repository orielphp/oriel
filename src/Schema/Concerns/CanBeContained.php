<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;

/**
 * Whether a container draws its own surface (ADR-0086), under Filament v5's own
 * name.
 *
 * `contained()` DEFAULTS TO TRUE in v5 (`Support\Concerns\CanBeContained`
 * declares `protected bool | Closure $isContained = true`), so the informative
 * call is `contained(false)`: it strips the border, background and shadow and
 * leaves the heading and content stacked on the page. The wire follows the
 * canonical omission rule from the other side of the usual case, carrying
 * `contained` only when it is FALSE.
 *
 * v5 composes it into `Section` and `EmptyState`. Oriel mirrors that set.
 */
trait CanBeContained
{
    public function contained(bool|Closure $condition = true): static
    {
        if ($condition === true) {
            return $this;
        }

        return $this->propUnlessResolved('contained', $condition, true);
    }
}
