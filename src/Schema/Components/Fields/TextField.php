<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Oriel\Oriel\Schema\Concerns\HasPlaceholder;

/**
 * Base for the free-text field builders (text input and textarea): they
 * share a placeholder and a string default. An empty-string default is the
 * natural initial value of a text control, so it is omitted per ADR-0005
 * canonical form.
 */
abstract class TextField extends Field
{
    use HasPlaceholder;

    public function default(string|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, '');
    }
}
