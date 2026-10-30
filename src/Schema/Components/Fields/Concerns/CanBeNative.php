<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;

/** Not part of HasDateTuners, since TimePicker has a native control too. */
trait CanBeNative
{
    /** Omitted at its true default. */
    public function native(bool|Closure $native = true): static
    {
        return $this->propUnlessResolved('native', $native, true);
    }
}
