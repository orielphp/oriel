<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;

/**
 * The inline label setting, on a container, a field or an entry. Nothing is written to the
 * container's own node: Component resolves the setting down the tree at serialization, the nearest
 * declaration winning, and only a leaf that draws a label carries the result as
 * `inlineLabel: true`.
 */
trait HasInlineLabel
{
    private bool|Closure|null $inlineLabel = null;

    /** Null declares nothing, so the setting falls through to the container, as in v5. */
    public function inlineLabel(bool|Closure|null $condition = true): static
    {
        $this->inlineLabel = $condition;

        return $this;
    }

    protected function declaredInlineLabel(): bool|Closure|null
    {
        return $this->inlineLabel;
    }
}
