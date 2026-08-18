<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;

/**
 * The per item duplicate control, under Filament v5's own name for it
 * (`Forms\Components\Concerns\CanBeCloned`, verified against the 5.x branch).
 */
trait CanBeCloned
{
    /** Opts into a per-item duplicate control (per block, on a Builder). Filament's name. */
    public function cloneable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('cloneable', $condition, false);
    }
}
