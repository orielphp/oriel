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

    /** A number stringifies and a Stringable resolves, as a fill does. */
    public function default(string|int|float|Stringable|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default instanceof Closure ? $default : (string) $default, '');
    }

    /** Fill: as default(); booleans and compound values are ignored. */
    protected function fillDefault(mixed $value): void
    {
        if (is_string($value) || is_int($value) || is_float($value) || $value instanceof Stringable) {
            $this->default($value);
        }
    }
}
