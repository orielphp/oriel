<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;

/**
 * v5's container disabled(): every field inside reads as disabled and is not written, and a
 * field's own disabled(false) does not lift it. The condition never reaches the wire on the
 * container; each field below carries its own `disabled` prop.
 */
trait CanBeDisabled
{
    private bool|Closure $disabledCondition = false;

    public function disabled(bool|Closure $condition = true): static
    {
        $this->disabledCondition = $condition;

        return $this;
    }

    protected function declaredDisabled(): bool|Closure|null
    {
        return $this->disabledCondition;
    }
}
