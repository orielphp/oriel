<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanBeLengthConstrained;
use Oriel\Oriel\Schema\Concerns\HasPlaceholder;
use Stringable;

/** Text input and textarea share a placeholder and a string default; an empty default is omitted. */
abstract class TextField extends Field
{
    use CanBeLengthConstrained;
    use HasPlaceholder;

    public function default(string|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, '');
    }

    /** Fill: numbers stringify and Stringables resolve; booleans and compound values are ignored. */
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
