<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Grammar;
use LogicException;

/**
 * A correlated scalar sub-select in the WHERE position, for relationship aggregates, a named type
 * for the reasons AggregateExpression gives.
 *
 * The string is Laravel's own `toSql()` for a builder this package assembled: a grammar-wrapped
 * aggregate over an author-declared column, a `from` the related model names, and a `whereColumn`
 * between two keys the relation reports. No request value reaches any of those positions.
 *
 * Construction enforces that: a sub-select carrying bindings is refused, since a bound value
 * cannot cross into the outer query here, so a future caller adding a `where` with a value fails
 * loudly rather than comparing against the wrong rows. v5 joins by hand with
 * `whereRaw("({$subQuery->toSql()}) {$operator} ?", [...$subQuery->getBindings(), $value])`, which
 * carries the bindings and needs no guard.
 */
final readonly class SubqueryExpression implements Expression
{
    private function __construct(private string $sql) {}

    /**
     * @param  Builder<covariant Model>  $query
     */
    public static function make(Builder $query): self
    {
        $bindings = $query->getQuery()->getBindings();

        if ($bindings !== []) {
            throw new LogicException('A sub-select compared in a where position may carry no bindings, because they cannot cross into the outer query here.');
        }

        return new self('('.$query->toSql().')');
    }

    public function getValue(Grammar $grammar): string
    {
        return $this->sql;
    }
}
