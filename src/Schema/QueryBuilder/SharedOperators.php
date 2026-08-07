<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Illuminate\Database\Eloquent\Builder;

/**
 * The operators every constraint family shares (ADR-0054 D3). Filament v5 keeps
 * one of these, `IsFilledOperator`, in `Constraints/Operators/`, appended by
 * each family's `setUp()` behind `visible(fn () => $this->isNullable())`.
 */
final class SharedOperators
{
    public const string IS_FILLED = 'isFilled';

    /**
     * "Is filled" / "Is blank", offered only on a `nullable()` constraint.
     *
     * DIVERGENCE from v5, and it is a correctness one rather than taste. v5's
     * `IsFilledOperator::apply()` reads filled as NOT NULL **and** `!= ''` for
     * every family, then special-cases Postgres by casting the column to
     * `::text` so the empty-string comparison does not error
     * (`Operators/IsFilledOperator.php:36-58`, v5.7.6). The cast exists because
     * comparing an integer or date column to `''` is a type error there. Oriel
     * asks the FAMILY instead: an empty string is a meaningful blank for text
     * and for nothing else, so a number, date or boolean column tests NULL
     * alone and needs no cast, on any driver.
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
