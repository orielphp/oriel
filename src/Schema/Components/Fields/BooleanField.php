<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanBeInline;

/**
 * Base for the boolean field builders (checkbox and toggle). They are
 * wire-identical: each holds a boolean whose off state is the natural initial
 * value, so only an on default (true) is emitted per ADR-0005 canonical form.
 * They differ only in the rendered control, not in the data.
 */
abstract class BooleanField extends Field
{
    use CanBeInline;

    public function default(bool|Closure $default = true): static
    {
        return $this->propUnlessResolved('default', $default, false);
    }

    /**
     * ADR-0029 fill: booleans pass through, and the integer 0/1 a raw
     * database column carries maps onto them; anything else is ignored.
     */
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
