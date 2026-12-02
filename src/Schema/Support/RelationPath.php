<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use InvalidArgumentException;

/**
 * A dot-path column key resolved against the query model as a relation chain.
 *
 * Inferred rather than declared, unlike `jsonPath()`: that one must be a contract because
 * `Model::getCastType()` returns a class string for every `Castable`, so no cast list
 * recognises `AsArrayObject`. `Model::isRelation()` has no such hole, so a declaration here
 * would cost a keystroke for a check that cannot be wrong; v5 infers too.
 *
 * Precedence mirrors v5's walk: a real attribute wins over a relation of the same name, so a
 * JSON column called `owner` stays a JSON column. The walk stops at the first segment that is
 * not a relation, and the rest is an attribute path on the model it reached, so a relation path
 * and a JSON path compose (`author.meta.title` orders by `meta->title` on the authors table).
 *
 * To-one for ordering, any relation for searching: an order needs one value per row, so a
 * to-many hop has no non-guessing answer (v5 refuses it too), while a search asks whether any
 * related row matches, which is exactly an EXISTS.
 */
final readonly class RelationPath
{
    /**
     * @param  list<Relation<covariant Model, covariant Model, *>>  $chain
     * @param  list<string>  $segments  the relation names, parallel to $chain
     */
    private function __construct(
        public array $chain,
        public array $segments,
        public string $attribute,
        public Model $related,
    ) {}

    /**
     * Whether this key's head names a relation on the model, the cheap question asked before
     * choosing which arm a dot path takes. The same `hasAttribute()`-then-`isRelation()` order as
     * the full walk, so the two never disagree.
     */
    public static function heads(Model $model, string $key): bool
    {
        $head = strtok($key, '.');

        return is_string($head)
            && $head !== $key
            && ! $model->hasAttribute($head)
            && $model->isRelation($head);
    }

    /**
     * Resolves the chain, refusing a hop that cannot carry the intent.
     *
     * @param  bool  $forOrder  true when the caller needs one value per row
     */
    public static function for(Model $model, string $key, bool $forOrder): self
    {
        $parts = explode('.', $key);
        $attribute = array_pop($parts);
        $current = $model;
        $chain = [];
        $segments = [];

        while ($parts !== []) {
            $segment = $parts[0];

            if ($current->hasAttribute($segment) || ! $current->isRelation($segment)) {
                break;
            }

            array_shift($parts);

            /** @var Relation<covariant Model, covariant Model, *> $relation */
            $relation = Relation::noConstraints(fn (): mixed => $current->{$segment}());

            if ($forOrder) {
                self::assertOrderable($relation, $key, $segment, $current);
            }

            $chain[] = $relation;
            $segments[] = $segment;
            $current = $relation->getRelated();
        }

        if ($chain === []) {
            throw new InvalidArgumentException(sprintf('The key [%s] does not begin with a relation on %s.', $key, $model::class));
        }

        return new self($chain, $segments, implode('.', [...$parts, $attribute]), $current);
    }

    /**
     * The dotted relation name Laravel's `whereRelation()` and `has()` understand: `has()` splits
     * on the dot and nests one EXISTS per hop, so the search half needs no join machinery.
     */
    public function relationName(): string
    {
        return implode('.', $this->segments);
    }

    /**
     * The attribute on the final model, table-qualified, remaining dots compiled to the arrow form
     * so a JSON path inside a relation path still reaches `json_extract`.
     */
    public function qualifiedAttribute(): string
    {
        return $this->related->qualifyColumn(str_replace('.', '->', $this->attribute));
    }

    /**
     * The final model and the attribute's head segment, for a caller asking what that model does
     * to the value, such as whether an accessor rewrites it.
     *
     * @return array{0: Model, 1: string}
     */
    public function finalAttribute(): array
    {
        return [$this->related, explode('.', $this->attribute)[0]];
    }

    /**
     * The attribute as `whereRelation()` wants it: relative to the related model, whose table the
     * EXISTS subquery is already scoped to.
     */
    public function relativeAttribute(): string
    {
        return str_replace('.', '->', $this->attribute);
    }

    /**
     * A correlated scalar subquery yielding this path's value per base row, handed straight to
     * `orderBy()`.
     *
     * One scalar subquery per hop, each nested in the one before and correlated to it, so the
     * outer row set cannot change shape. Each hop is the relation's own existence query merged
     * with its method's wheres, as `has()` builds one (and v5's aggregate sub-select), so every
     * hop keeps a morph type, its own constraints, a through table's join and a self relation's
     * alias. The chain is walked again from the query's model, because an existence query aliases
     * a self relation by renaming the related model's table, which the next hop then correlates to.
     *
     * Passed as a builder rather than a string, which is what makes it safe on a surface taking a
     * request parameter: `orderBy()` routes a builder through `createSub()`, lifting its bindings
     * into the query's `order` bucket, so a morph constraint's class string travels as a binding.
     *
     * @param  Builder<covariant Model>  $query  the table's own query, the first hop's parent
     */
    public function orderSubquery(Builder $query): QueryBuilder
    {
        /** @var list<Builder<Model>> $hops */
        $hops = [];
        /** @var Builder<Model> $parent */
        $parent = $query;
        $model = $query->getModel();

        foreach ($this->segments as $segment) {
            /** @var Relation<Model, Model, mixed> $relation */
            $relation = Relation::noConstraints(fn (): mixed => $model->{$segment}());
            $model = $relation->getRelated();
            $parent = $hops[] = $relation
                ->getRelationExistenceQuery($model->newQueryWithoutRelationships(), $parent, [])
                ->mergeConstraintsFrom($relation->getQuery());
        }

        $value = $parent->select($parent->qualifyColumn(str_replace('.', '->', $this->attribute)))->limit(1)->toBase();

        foreach (array_reverse(array_slice($hops, 0, -1)) as $hop) {
            $value = $hop->select(['oriel_path_value' => $value])->limit(1)->toBase();
        }

        return $value;
    }

    /**
     * Refuses a hop an order cannot read one value through.
     *
     * `MorphTo` is refused ahead of `BelongsTo`, which it extends: its target table is a per-row
     * value.
     *
     * `BelongsToThrough` comes from `staudenmeir/belongs-to-through`, which is no dependency of
     * this package, so it is not accepted.
     *
     * @param  Relation<covariant Model, covariant Model, *>  $relation
     */
    private static function assertOrderable(Relation $relation, string $key, string $segment, Model $owner): void
    {
        if ($relation instanceof MorphTo) {
            throw new InvalidArgumentException(sprintf('The column [%s] orders through [%s], a polymorphic MorphTo on %s whose related table differs per row, so there is no single table an order could read. Sort by a column on this table instead.', $key, $segment, $owner::class));
        }

        if ($relation instanceof BelongsTo || $relation instanceof HasOne || $relation instanceof HasOneThrough || $relation instanceof MorphOne) {
            return;
        }

        throw new InvalidArgumentException(sprintf('The column [%s] orders through [%s], which is a %s on %s. An order needs ONE value per row and a to-many relation offers many, so this path can be displayed and searched but not sorted. Sort by an aggregate column on this table instead.', $key, $segment, class_basename($relation), $owner::class));
    }
}
