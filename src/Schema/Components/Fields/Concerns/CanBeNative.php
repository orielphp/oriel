<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;

/**
 * v5's CanBeNative. Not part of HasDateTuners: v5 sits the flag on the DateTimePicker base and
 * picks `date`, `datetime-local` or `time` from it, so TimePicker has a native control too.
 */
trait CanBeNative
{
    /** Omitted at its true default. */
    public function native(bool|Closure $native = true): static
    {
        return $this->propUnlessResolved('native', $native, true);
    }
}
