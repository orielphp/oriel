<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;

/**
 * Whether a boolean field's label sits beside its control (the default in v5 and here) or above
 * it. Only `inline(false)` crosses the wire. An inline label cancelling an inline control is
 * the renderer's rule, as in v5: both `inline` and `inlineLabel` ride the node, and a label
 * beside its field puts the control beside it too, so the control leaves the label's row.
 */
trait CanBeInline
{
    public function inline(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('inline', $condition, true);
    }
}
