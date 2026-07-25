<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;

/**
 * The flex item growth concern (ADR-0032 F1), carried by the Component base
 * exactly where Filament carries its own CanGrow, so any component placed
 * inside a Flex may opt out of filling the free space.
 *
 * Growing is the default, matching Filament's canGrow(bool $default = true),
 * so only grow(false) reaches the wire per canonical form. Outside a flex
 * context the renderer emits no growth classes at all, so the flag is ignored
 * there rather than producing an inert class.
 */
trait CanGrow
{
    public function grow(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('grow', $condition, true);
    }
}
