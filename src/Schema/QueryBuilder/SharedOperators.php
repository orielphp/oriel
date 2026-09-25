<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Illuminate\Database\Eloquent\Builder;

/**
 * The operators every constraint family shares. v5 keeps `IsFilledOperator` in
 * `Constraints/Operators/`, appended by each family's `setUp()` behind `visible(fn () =>
 * $this->isNullable())`.
 */
final class SharedOperators
{
    public const string IS_FILLED = 'isFilled';

    /**
     * "Is filled" and "Is blank", offered only on a `nullable()` constraint.
     *
     * A correctness divergence from v5, which reads filled as NOT NULL and `!= ''` for every
     * family, casting to `::text` on Postgres so comparing an integer or date column to `''` does
     * not error. Oriel asks the family: an empty string is a meaningful blank for text alone, so
     * number, date and boolean columns test NULL only and need no cast on any driver.
     */
    public static function isFilled(bool $emptyStringIsBlank = false): Operator
    {
        return Operator::make(
            self::IS_FILLED,
            'is_filled.label',
            'is_filled.inverse_label',
            [],
            static function (Builder $query, string $column, array $settings, bool $inverse) use ($emptyStringIsBlank): Builder {
                if (! $emptyStringIsBlank) {
                    return $inverse ? $query->whereNull($column) : $query->whereNotNull($column);
                }

                return $query->where(static fn (Builder $nested): Builder => $inverse
                    ? $nested->whereNull($column)->orWhere($column, '=', '')
                    : $nested->whereNotNull($column)->whereNot($column, '=', ''));
            },
        );
    }
}
