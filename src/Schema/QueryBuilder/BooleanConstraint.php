<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Illuminate\Database\Eloquent\Builder;

/**
 * A boolean column. One operator with no settings, whose inverse is the whole vocabulary, "is
 * true" and "is false", compiling to `where($column, ! $isInverse)`, as in v5.
 */
final class BooleanConstraint extends Constraint
{
    #[\Override]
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
