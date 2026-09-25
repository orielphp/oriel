<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use LogicException;
use Oriel\Oriel\Schema\Support\AggregateExpression;
use Oriel\Oriel\Schema\Support\SubqueryExpression;

/**
 * The correlated sub-select a relationship-qualified number rule compares against, v5's
 * `CanAggregateRelationships::applyAggregateComparison()` with two narrower departures.
 *
 * v5 builds the comparison by hand with `whereRaw("({$subQuery->toSql()}) {$operator} ?",
 * [...bindings, $value])`. Laravel's `Query\Builder::where()` routes a queryable column with a
 * non-null operator through `createSub()`, carrying the bindings itself, so no SQL string is
 * concatenated here.
 *
 * v5 also casts the aggregate per driver (`real`, `numeric`, `decimal(10,2)`). Dropped: the
 * comparison binds a number, and every supported driver compares an aggregate to a bound number
 * numerically.
 *
 * `sum` over zero related rows is NULL, which compares false to everything, so a record with no
 * related rows matches neither `sum >= 5` nor `sum < 5`. That is v5's and SQL's behaviour,
 * documented rather than hidden behind a COALESCE that would answer "the sum of nothing is zero".
 */
final readonly class RelationshipAggregation
{
    /**
     * @param  Relation<covariant Model, covariant Model, mixed>  $relation
     */
    private function __construct(
        private Relation $relation,
        private string $column,
    ) {}

    /**
     * @param  Relation<covariant Model, covariant Model, mixed>  $relation
     */
    public static function make(Relation $relation, string $column): self
    {
        return new self($relation, $column);
    }

    /**
     * Whether an aggregate can be compiled over this relation at all. v5 answers with a
     * `LogicException` from inside `apply()` on a reader's click; Oriel asks while binding the
     * model, so an unsupported relation is an authoring error reported before the page renders.
     *
     * @param  Relation<covariant Model, covariant Model, mixed>  $relation
     */
    public static function supports(Relation $relation): bool
    {
        return $relation instanceof HasOneOrMany || $relation instanceof BelongsToMany;
    }

    /**
     * The scalar sub-select, correlated to the outer row, as an Expression the outer `where` can
     * hold. The aggregate function is composed through AggregateExpression, so the identifier
     * guard protecting the summary selects protects this one too.
     */
    public function expression(Aggregate $aggregate): SubqueryExpression
    {
        $function = $aggregate->sqlFunction();

        if ($function === null) {
            throw new LogicException('Aggregate::Any compiles to a whereHas over the related column, never to a sub-select.');
        }

        $related = $this->relation->getRelated();
        $query = $related->newQuery();

        $select = AggregateExpression::scalar(
            $query->getQuery()->getGrammar(),
            "{$function}(%s)",
            $related->qualifyColumn($this->column),
        );

        $query->select($select);

        if ($this->relation instanceof BelongsToMany) {
            $query
                ->join(
                    $this->relation->getTable(),
                    $this->relation->getQualifiedRelatedKeyName(),
                    '=',
                    $this->relation->getQualifiedRelatedPivotKeyName(),
                )
                ->whereColumn(
                    $this->relation->getQualifiedForeignPivotKeyName(),
                    $this->relation->getQualifiedParentKeyName(),
                );

            return SubqueryExpression::make($query);
        }

        // supports() already passed at bind time; this restates it for the call below that only a
        // has-one or has-many can answer, so a type slipping past fails here by name rather than
        // as an undefined method deep in a query.
        if (! $this->relation instanceof HasOneOrMany) {
            throw new LogicException(sprintf('An aggregate sub-select cannot be correlated for a %s.', class_basename($this->relation)));
        }

        $query->whereColumn(
            $this->relation->getQualifiedForeignKeyName(),
            $this->relation->getQualifiedParentKeyName(),
        );

        return SubqueryExpression::make($query);
    }
}
