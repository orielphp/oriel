<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

/**
 * A boolean toggle field (ADR-0006). Wire-identical to the checkbox: it holds
 * a boolean and emits an on default only. It differs from the checkbox only in
 * the rendered control (a switch) and the affordance it implies, not in data.
 */
final class Toggle extends Field
{
    /**
     * A toggle is off by default, the natural initial value, so only an on
     * default (true) is emitted per canonical form.
     */
    public function default(bool $default = true): static
    {
        return $default ? $this->prop('default', true) : $this;
    }

    protected function type(): string
    {
        return 'toggle';
    }
}
