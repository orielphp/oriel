<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

/**
 * Base for the free-text field builders (text input and textarea): they
 * share a placeholder and a string default. An empty-string default is the
 * natural initial value of a text control, so it is omitted per ADR-0005
 * canonical form.
 */
abstract class TextField extends Field
{
    public function placeholder(string $placeholder): static
    {
        return $this->prop('placeholder', $placeholder);
    }

    public function default(string $default): static
    {
        return $default === '' ? $this : $this->prop('default', $default);
    }
}
