<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

/**
 * v5's number casts: intval() for an integer, floatval() otherwise, numbers only. A number too large
 * to represent is left as written, for the rules to judge, rather than becoming infinity.
 */
final class NumberCast
{
    public static function cast(mixed $value, bool $integer): mixed
    {
        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))) {
            $float = (float) $value;

            if (! is_finite($float)) {
                return $value;
            }

            return $integer ? (int) $value : $float;
        }

        return is_array($value) ? array_map(static fn (mixed $item): mixed => self::cast($item, $integer), $value) : $value;
    }
}
