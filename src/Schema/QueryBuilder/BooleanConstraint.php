<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Illuminate\Database\Eloquent\Builder;

/**
 * A boolean column. One operator, carrying no settings, whose inverse is the
 * whole vocabulary: "is true" / "is false"
 * (`Constraints/BooleanConstraint.php:15-26` and
 * `BooleanConstraint/Operators/IsTrueOperator.php:41-44`, v5.7.6, which
 * compiles to `where($column, ! $isInverse)`).
 */
final class BooleanConstraint extends Constraint
{
    protected function defaultOperators(): array
    {
        return [
            Operator::make(
                'isTrue',
                'boolean.is_true.label',
                'boolean.is_true.inverse_label',
                [],
                static fn (Builder $query, string $column, array $settings, bool $inverse): Builder => $query->where($column, ! $inverse),
            ),
        ];
    }
}
