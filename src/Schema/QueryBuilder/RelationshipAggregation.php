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
 * The correlated sub-select a relationship-qualified number rule compares
 * against (ADR-0054 slice 2, the aggregates rider). Filament v5's
 * `CanAggregateRelationships::applyAggregateComparison()` at v5.7.6, with two
 * departures, both narrower rather than wider.
 *
 * v5 assembles the comparison by hand:
 * `$query->whereRaw("({$subQuery->toSql()}) {$operator} ?", [...bindings, $value])`.
 * Laravel has a first-class spelling for exactly that — `Query\Builder::where()`
 * routes a queryable column with a non-null operator through `createSub()`
 * (`Query/Builder.php:965-968`, Laravel 13.24) — which carries the bindings for
 * itself and needs no SQL string concatenated in this package. Same query,
 * nothing hand-built.
 *
 * v5 also casts the aggregate per driver (`real` / `numeric` /
 * `decimal(10,2)`). Dropped: the comparison binds a number and every supported
 * driver compares an aggregate to a bound number numerically, so the cast
 * changes no result. It is not reproduced rather than reproduced as cargo.
 *
 * WHAT NO AGGREGATE MEANS. `sum` over zero related rows is NULL, and NULL
 * compares false to everything — so a record with no related rows matches
 * neither `sum >= 5` nor its inverse `sum < 5`. That is v5's behaviour too,
 * because it is the SQL's, and it is documented rather than papered over with a
 * COALESCE that would make the two directions cover the record set while
 * quietly answering a question nobody asked ("the sum of nothing is zero").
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
     * Whether an aggregate can be compiled over this relation at all. v5
     * answers the same question with a `LogicException` thrown from deep inside
     * `apply()` — at query time, on a reader's click, in a compiler. Oriel asks
     * it while binding the model, so an unsupported relation is an authoring
     * error the page reports before it renders.
     *
     * @param  Relation<covariant Model, covariant Model, mixed>  $relation
     */
    public static function supports(Relation $relation): bool
    {
        return $relation instanceof HasOneOrMany || $relation instanceof BelongsToMany;
    }

    /**
     * The scalar sub-select, correlated to the outer row, as an Expression the
     * outer `where` can hold. The aggregate function is composed through
     * AggregateExpression, so the identifier guard that protects the ADR-0034
     * summary selects protects this one too.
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

        // supports() is the gate an author already passed at bind time; this
        // restates it for the one call below that only a has-one/has-many can
        // answer, so a relation type slipping past that gate fails here by name
        // rather than as an undefined method deep in a query.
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
