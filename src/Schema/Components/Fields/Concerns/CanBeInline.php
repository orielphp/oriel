<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;

/**
 * Whether a boolean field's label sits beside its control (the default in v5 and here) or above
 * it. Only `inline(false)` crosses the wire. v5 lets an inline label cancel an inline control;
 * Oriel has no inlineLabel(), so nothing to reproduce.
 */
trait CanBeInline
{
    public function inline(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('inline', $condition, true);
    }
}
