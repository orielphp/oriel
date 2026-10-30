<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;

/**
 * Whether a container draws its own surface. `contained()` defaults to true, so the informative
 * call is `contained(false)`: it strips the border, background and shadow and leaves the heading
 * and content stacked on the page. The wire carries `contained` only when false.
 */
trait CanBeContained
{
    public function contained(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('contained', $condition, true);
    }
}
