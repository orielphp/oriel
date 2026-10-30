<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;

/**
 * Flex item growth, carried by the Component base so any component inside a Flex may opt out of
 * filling the free space. Growing is the default, as in v5, so only grow(false) reaches the wire.
 * Outside a flex context the renderer emits no growth class.
 */
trait CanGrow
{
    public function grow(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('grow', $condition, true);
    }
}
