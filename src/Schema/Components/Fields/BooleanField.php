<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanBeAccepted;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanBeInline;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanFixIndistinctState;

/** Checkbox and toggle are wire-identical: only an on default (true) is emitted. */
abstract class BooleanField extends Field
{
    use CanBeAccepted;
    use CanBeInline;
    use CanFixIndistinctState;

    public function default(bool|Closure $default = true): static
    {
        return $this->propUnlessResolved('default', $default, false);
    }

    #[\Override]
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
