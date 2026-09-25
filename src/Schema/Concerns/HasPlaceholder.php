<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;

/**
 * The placeholder prop, shared by the free-text fields and the select. Set through prop(), which
 * resolves a Closure at serialization.
 */
trait HasPlaceholder
{
    public function placeholder(string|Closure $placeholder): static
    {
        return $this->prop('placeholder', $placeholder);
    }
}
