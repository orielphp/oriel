<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;

/** The per-item duplicate control, v5's CanBeCloned. */
trait CanBeCloned
{
    /** Per block, on a Builder. */
    public function cloneable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('cloneable', $condition, false);
    }
}
