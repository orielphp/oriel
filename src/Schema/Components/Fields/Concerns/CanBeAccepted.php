<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;

/** v5's CanBeAccepted: Laravel's `accepted` and `declined` rules, composed like any other. */
trait CanBeAccepted
{
    public function accepted(bool|Closure $condition = true): static
    {
        return $this->rule('accepted', $condition);
    }

    public function declined(bool|Closure $condition = true): static
    {
        return $this->rule('declined', $condition);
    }
}
