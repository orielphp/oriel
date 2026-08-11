<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanBeLengthConstrained;
use Oriel\Oriel\Schema\Concerns\HasPlaceholder;
use Stringable;

/**
 * Base for the free-text field builders (text input and textarea): they
 * share a placeholder and a string default. An empty-string default is the
 * natural initial value of a text control, so it is omitted per ADR-0005
 * canonical form.
 */
abstract class TextField extends Field
{
    use CanBeLengthConstrained;
    use HasPlaceholder;

    public function default(string|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, '');
    }

    /**
     * ADR-0029 fill: numbers stringify (a numeric column feeding a text
     * input), Stringables resolve; a boolean or compound value does not fit a
     * text control and is ignored.
     */
    protected function fillDefault(mixed $value): void
    {
        if ($value instanceof Stringable) {
            $value = (string) $value;
        }

        if (is_string($value) || is_int($value) || is_float($value)) {
            $this->default((string) $value);
        }
    }
}
