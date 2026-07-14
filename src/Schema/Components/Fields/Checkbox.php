<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

final class Checkbox extends Field
{
    /**
     * A checkbox defaults to unchecked, which is the natural initial value,
     * so only a pre-checked default (true) is emitted per ADR-0005.
     */
    public function default(bool $default = true): static
    {
        return $default ? $this->prop('default', true) : $this;
    }

    protected function type(): string
    {
        return 'checkbox';
    }
}
