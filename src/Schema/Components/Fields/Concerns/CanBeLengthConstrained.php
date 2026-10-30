<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;
use InvalidArgumentException;

/**
 * On every TextField. Only the `maxlength`/`minlength` attributes cross the wire; the FormRequest
 * stays the validation authority, as with DatePicker's minDate()/maxDate(). `length()` is
 * refused: it registers a rule and writes no attribute.
 */
trait CanBeLengthConstrained
{
    public function maxLength(int|Closure $length): static
    {
        return $this->prop('maxLength', $this->assertPositive($length, 'maxLength'));
    }

    public function minLength(int|Closure $length): static
    {
        return $this->prop('minLength', $this->assertPositive($length, 'minLength'));
    }

    /**
     * Zero renders an input nobody can type into and a negative bound is ignored by browsers. A
     * closure is checked when it resolves.
     */
    private function assertPositive(int|Closure $length, string $method): int|Closure
    {
        if ($length instanceof Closure) {
            return $length;
        }

        if ($length < 1) {
            throw new InvalidArgumentException(sprintf('%s() takes a positive character count, not %d.', $method, $length));
        }

        return $length;
    }
}
