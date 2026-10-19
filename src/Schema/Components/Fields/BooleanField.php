<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanBeAccepted;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanBeInline;

/** Checkbox and toggle are wire-identical: only an on default (true) is emitted. */
abstract class BooleanField extends Field
{
    use CanBeAccepted;
    use CanBeInline;

    public function default(bool|Closure $default = true): static
    {
        return $this->propUnlessResolved('default', $default, false);
    }

    /** Fill: booleans pass through and a column's 0/1 maps onto them; anything else is ignored. */
    protected function fillDefault(mixed $value): void
    {
        if (is_bool($value)) {
            $this->default($value);

            return;
        }

        if ($value === 0 || $value === 1) {
            $this->default($value === 1);
        }
    }
}
