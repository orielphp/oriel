<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;

/** v5's `CanBeAutofocused`, on every field as v5 has it; the renderer focuses the control as it mounts. */
trait CanBeAutofocused
{
    public function autofocus(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('autofocus', $condition, false);
    }

    public function isAutofocused(): bool
    {
        return $this->evaluate($this->propValue('autofocus'), $this->evaluationBag()) === true;
    }
}
