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
 * A dot-path column key resolved against the query model as a RELATION chain
 * (ADR-0055 D1).
 *
 * ADR-0038 P1 refused this outright: "a relation path needs a join strategy;
 * `owner->name` would reach the driver as perfectly valid SQL over a column that
 * does not exist". This is that join strategy, and the refusal narrows to the
 * cases that genuinely have no answer rather than covering every relation.
 *
 * INFERENCE, NOT DECLARATION, and the asymmetry with `jsonPath()` is the whole
 * reason both designs are right. `jsonPath()` had to be a contract because the
 * question it answers cannot be sniffed: `Model::getCastType()` returns a class
 * string for every `Castable`, so no list of cast names will ever recognise
 * `AsArrayObject`. `Model::isRelation()` has no such hole — a relation either is
 * a method returning a `Relation` or it is not, and Eloquent answers exactly.
 * A declaration here would charge an author a keystroke for a check that cannot
 * be wrong, and v5 infers too.
 *
 * PRECEDENCE, mirroring v5's own walk (`HasCellState::getRelationshipName()`,
 * `:488-527`, v5.7.6). A segment that is a real attribute wins over a relation of
 * the same name, so a JSON column called `owner` is still a JSON column. The walk
 * stops at the first segment that is not a relation, and everything from there on
 * is an attribute path on whatever model the walk reached — which is what lets a
 * relation path and a JSON path COMPOSE (`author.meta.title` orders by
 * `meta->title` on the authors table) instead of competing.
 *
 * TO-ONE FOR ORDERING, ANY RELATION FOR SEARCHING, and that asymmetry is real
 * rather than an oversight. An order needs ONE value per row, so a to-many hop
 * has no answer that is not a guess about which related row the author meant;
 * v5 refuses it too. A search asks whether ANY related row matches, which is
 * exactly what an EXISTS says, so a to-many hop is not merely tolerable there,
 * it is the natural reading.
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
     * Whether this key's head names a relation on the model, which is the cheap
     * question the path layer asks before deciding which arm a dot path takes.
     * Deliberately the same `hasAttribute()`-then-`isRelation()` order the full
     * walk uses, so the two can never disagree about a head.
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
                self::assertOrderable($relation, $key, $segment, $current, $parts === []);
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
     * The dotted relation name Laravel's own `whereRelation()`/`has()` nesting
     * understands, which is why the search half needs no join machinery of its
     * own: `has()` splits on the dot and nests one EXISTS per hop.
     */
    public function relationName(): string
    {
        return implode('.', $this->segments);
    }

    /**
     * The attribute on the FINAL model, table-qualified, with any remaining dots
     * compiled to the arrow form so a JSON path inside a relation path still
     * reaches `json_extract`.
     */
    public function qualifiedAttribute(): string
    {
        return $this->related->qualifyColumn(str_replace('.', '->', $this->attribute));
    }

    /**
     * The FINAL model and the attribute it holds, head segment only (a JSON path
     * inside it is the column's own business), for a caller asking what that
     * model does to the value, such as whether an accessor rewrites it.
     *
     * @return array{0: Model, 1: string}
     */
    public function finalAttribute(): array
    {
        return [$this->related, explode('.', $this->attribute)[0]];
    }

    /**
     * The attribute as `whereRelation()` wants it: relative to the related model,
     * since the EXISTS subquery is already scoped to that table.
     */
    public function relativeAttribute(): string
    {
        return str_replace('.', '->', $this->attribute);
    }

    /**
     * A correlated scalar subquery yielding this path's value for each base row,
     * handed straight to `orderBy()`.
     *
     * The shape is v5's (`Support\Services\RelationshipOrderer`, v5.7.6): the
     * FINAL related table is the subquery's own FROM, every intermediate hop is
     * joined inside it, and only the first hop correlates out to the base table.
     * One extra ORDER BY term per sorted path, and no join on the outer query, so
     * the row set cannot change shape the way an outer join would.
     *
     * PASSED AS A BUILDER RATHER THAN COMPOSED INTO A STRING, which is the whole
     * reason this is safe on a surface that takes a request parameter.
     * `orderBy()` routes a builder through `createSub()`, which lifts the
     * subquery's BINDINGS into the query's own `order` bucket. A morph
     * constraint's class string therefore travels as a binding; v5's reorder
     * expression, by contrast, interpolates values into raw SQL through
     * `Connection::escape()`.
     *
     * @param  Builder<covariant Model>  $query  the table's own query, for its base table
     */
    public function orderSubquery(Builder $query): QueryBuilder
    {
        $last = $this->chain[count($this->chain) - 1];

        $subquery = $last->getQuery()->select($this->qualifiedAttribute());

        for ($i = count($this->chain) - 1; $i >= 1; $i--) {
            $this->join($subquery, $this->chain[$i], $this->chain[$i - 1]->getRelated()->getTable());
        }

        $this->correlate($subquery, $this->chain[0], $query->getModel());

        return $subquery->limit(1)->toBase();
    }

    /**
     * The first hop's constraint back to the base table, which is what makes the
     * subquery correlated rather than a standalone scalar.
     *
     * @param  Builder<covariant Model>  $subquery
     * @param  Relation<covariant Model, covariant Model, *>  $relation
     */
    private function correlate(Builder $subquery, Relation $relation, Model $base): void
    {
        match (true) {
            $relation instanceof BelongsTo => $subquery->whereColumn(
                $relation->getQualifiedOwnerKeyName(),
                $relation->getQualifiedForeignKeyName(),
            ),
            $relation instanceof MorphOne => $subquery->whereColumn(
                $relation->getQualifiedForeignKeyName(),
                $base->qualifyColumn($relation->getLocalKeyName()),
            )->where(
                $relation->getQualifiedMorphType(),
                $relation->getMorphClass(),
            ),
            $relation instanceof HasOne => $subquery->whereColumn(
                $relation->getQualifiedForeignKeyName(),
                $base->qualifyColumn($relation->getLocalKeyName()),
            ),
            $relation instanceof HasOneThrough => $subquery->whereColumn(
                $relation->getQualifiedFirstKeyName(),
                $relation->getQualifiedLocalKeyName(),
            ),
            default => throw new InvalidArgumentException(sprintf('The relation type [%s] cannot correlate an ordering subquery.', $relation::class)),
        };
    }

    /**
     * An intermediate hop, joined to the table the hop before it reached.
     *
     * @param  Builder<covariant Model>  $subquery
     * @param  Relation<covariant Model, covariant Model, *>  $relation
     */
    private function join(Builder $subquery, Relation $relation, string $previousTable): void
    {
        match (true) {
            $relation instanceof BelongsTo => $subquery->join(
                $previousTable,
                $relation->getQualifiedOwnerKeyName(),
                '=',
                $relation->getQualifiedForeignKeyName(),
            ),
            $relation instanceof MorphOne => $subquery->join(
                $previousTable,
                $relation->getQualifiedForeignKeyName(),
                '=',
                $relation->getQualifiedParentKeyName(),
            )->where(
                $relation->getQualifiedMorphType(),
                $relation->getMorphClass(),
            ),
            $relation instanceof HasOne => $subquery->join(
                $previousTable,
                $relation->getQualifiedForeignKeyName(),
                '=',
                $relation->getQualifiedParentKeyName(),
            ),
            default => throw new InvalidArgumentException(sprintf('The relation type [%s] cannot join an ordering subquery.', $relation::class)),
        };
    }

    /**
     * Refuses a hop an order cannot read one value through.
     *
     * `MorphTo` is refused ahead of `BelongsTo`, which it extends: its target
     * table is a per-row value, so there is no single table to select from.
     *
     * `HasOneThrough` is accepted only as the LAST hop. Joining one as an
     * intermediate needs its `throughParent`, which Laravel exposes through no
     * accessor at all; v5 reaches it with `invade()`, and reaching into a
     * framework's protected state to compose SQL is not a trade this package
     * makes for a shape nobody has asked for. `BelongsToThrough` is refused for a
     * different reason: it belongs to `staudenmeir/belongs-to-through`, which v5
     * imports in `RelationshipOrderer` while declaring it in neither its own
     * `require` nor its `require-dev` — so that branch is unreachable in a
     * vanilla Filament install, and reproducing it would mean adding a dependency
     * to inherit a dead code path.
     *
     * @param  Relation<covariant Model, covariant Model, *>  $relation
     */
    private static function assertOrderable(Relation $relation, string $key, string $segment, Model $owner, bool $isLast): void
    {
        if ($relation instanceof MorphTo) {
            throw new InvalidArgumentException(sprintf('The column [%s] orders through [%s], a polymorphic MorphTo on %s whose related table differs per row, so there is no single table an order could read. Sort by a column on this table instead.', $key, $segment, $owner::class));
        }

        if ($relation instanceof HasOneThrough) {
            if (! $isLast) {
                throw new InvalidArgumentException(sprintf('The column [%s] orders THROUGH [%s], a HasOneThrough, and only the last segment of a path may be one. Name a shorter path, or expose the value as a column on this table.', $key, $segment));
            }

            return;
        }

        if ($relation instanceof BelongsTo || $relation instanceof HasOne || $relation instanceof MorphOne) {
            return;
        }

        throw new InvalidArgumentException(sprintf('The column [%s] orders through [%s], which is a %s on %s. An order needs ONE value per row and a to-many relation offers many, so this path can be displayed and searched but not sorted. Sort by an aggregate column on this table instead.', $key, $segment, class_basename($relation), $owner::class));
    }
}
