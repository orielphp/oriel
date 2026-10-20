<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Closure;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Grammar;
use LogicException;
use Oriel\Oriel\Schema\Support\AggregateExpression;

/**
 * The correlated sub-select a relationship-qualified number rule compares against, v5's
 * `CanAggregateRelationships::applyAggregateComparison()` with two narrower departures.
 *
 * The comparison is v5's `whereRaw("({$subQuery->toSql()}) {$operator} ?", [...bindings,
 * $value])`, so a relationship() scope's bindings travel with the sub-select; the operator is
 * checked against the fixed list the number operators use.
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
     * @param  Closure(Builder<covariant Model>): Builder<covariant Model>|null  $scope  the constraint's relationship() closure
     */
    private function __construct(
        private Relation $relation,
        private string $column,
        private ?Closure $scope,
    ) {}

    /**
     * @param  Relation<covariant Model, covariant Model, mixed>  $relation
     * @param  Closure(Builder<covariant Model>): Builder<covariant Model>|null  $scope
     */
    public static function make(Relation $relation, string $column, ?Closure $scope = null): self
    {
        return new self($relation, $column, $scope);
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

    /** The comparisons NumberConstraint's operators compile to. */
    private const array COMPARISONS = ['>=', '<', '<=', '>', '=', '!='];

    /**
     * Compares the aggregate to a bound number, v5's shape: the composed sub-select in parentheses,
     * its bindings (a relationship() scope's) ahead of the number. Only this package's own SQL and
     * a comparison from the fixed list reach the string; every value is bound.
     *
     * @template TQuery of Builder<covariant Model>
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public function compare(Builder $query, Aggregate $aggregate, string $comparison, int|float $number): Builder
    {
        if (! in_array($comparison, self::COMPARISONS, true)) {
            throw new LogicException(sprintf('An aggregate compares with one of %s, not "%s".', implode(' ', self::COMPARISONS), $comparison));
        }

        $subquery = $this->subquery($aggregate);

        // Named as an Expression rather than a bare raw string; it may hold the scope's
        // placeholders, because their bindings travel beside it.
        $sql = new readonly class('('.$subquery->toSql().') '.$comparison.' ?') implements Expression
        {
            public function __construct(private string $sql) {}

            public function getValue(Grammar $grammar): string
            {
                return $this->sql;
            }
        };

        return $query->whereRaw($sql, [...$subquery->getBindings(), $number]);
    }

    /**
     * The scalar sub-select, correlated to the outer row. The aggregate function is composed
     * through AggregateExpression, so the identifier guard protecting the summary selects protects
     * this one too.
     *
     * @return Builder<covariant Model>
     */
    private function subquery(Aggregate $aggregate): Builder
    {
        $function = $aggregate->sqlFunction();

        if ($function === null) {
            throw new LogicException('Aggregate::Any compiles to a whereHas over the related column, never to a sub-select.');
        }

        $related = $this->relation->getRelated();
        $query = $related->newQuery();

        if ($this->scope !== null) {
            $query = ($this->scope)($query);
        }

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

            return $query;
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

        return $query;
    }
}
