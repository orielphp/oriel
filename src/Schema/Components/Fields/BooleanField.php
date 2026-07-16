<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

/**
 * Base for the boolean field builders (checkbox and toggle). They are
 * wire-identical: each holds a boolean whose off state is the natural initial
 * value, so only an on default (true) is emitted per ADR-0005 canonical form.
 * They differ only in the rendered control, not in the data.
 */
abstract class BooleanField extends Field
{
    public function default(bool $default = true): static
    {
        return $default ? $this->prop('default', true) : $this;
    }
}
