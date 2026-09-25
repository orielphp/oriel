<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;

/**
 * Whether a container draws its own surface, under v5's name. `contained()` defaults to true in
 * v5, so the informative call is `contained(false)`: it strips the border, background and shadow
 * and leaves the heading and content stacked on the page. The wire carries `contained` only when
 * false. v5 composes it into `Section` and `EmptyState`, as Oriel does.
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
