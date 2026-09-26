<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

/** v5's number casts: intval() for an integer, floatval() otherwise, numbers only. */
final class NumberCast
{
    public static function cast(mixed $value, bool $integer): mixed
    {
        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))) {
            return $integer ? (int) $value : (float) $value;
        }

        return is_array($value) ? array_map(static fn (mixed $item): mixed => self::cast($item, $integer), $value) : $value;
    }
}
