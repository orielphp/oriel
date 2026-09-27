<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphOneOrMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Components\Fields\Rules\InQuery;

/**
 * The relationship lifecycle Select, CheckboxList and ModalTableSelect share: v5's fill and save
 * for each relation type, and one query that labels, validates and bounds every write. v5 repeats
 * it per component; here it is written once.
 *
 * modifyQueryUsing is applied as a global scope, which Eloquent groups apart from the key and
 * parent constraints, so an orWhere in it narrows nothing it should not and widens nothing.
 */
trait InteractsWithRelationship
{
    private ?string $relationshipName = null;

    private ?string $relationshipTitleAttribute = null;

    private ?Closure $modifyRelationshipQueryUsing = null;

    private ?Closure $getOptionLabelFromRecordUsing = null;

    /** @var class-string<Model>|null */
    private ?string $modelClass = null;

    /** Whether the value is a list of records rather than one. */
    abstract protected function holdsManyRecords(): bool;

    /** Labels the records the field offers and holds, where a title attribute cannot. */
    public function getOptionLabelFromRecordUsing(?Closure $callback): static
    {
        $this->getOptionLabelFromRecordUsing = $callback;

        return $this;
    }

    /**
     * Called by Form::model(), a relation container and an owning table; the first context wins.
     *
     * @param  class-string<Model>  $model
     */
    public function resolveUsingModel(string $model): void
    {
        $this->modelClass ??= $model;
    }

    public function getRelationshipName(): ?string
    {
        return $this->relationshipName;
    }

    /** The state path, as the form's lifecycle keys it. */
    public function getName(): string
    {
        return $this->relationshipFieldName();
    }

    /**
     * The relation on a model of the form's class, refused unless it is one this field can hold.
     *
     * @return Relation<covariant Model, covariant Model, *>|null
     */
    public function getRelationship(?Model $record = null): ?Relation
    {
        if ($this->relationshipName === null) {
            return null;
        }

        $model = $record ?? $this->newRelationshipModel();
        $name = $this->relationshipName;

        if (! method_exists($model, $name)) {
            throw new InvalidArgumentException(sprintf('%s names an unknown relationship "%s" on %s.', $this->describeField(), $name, $model::class));
        }

        if (! ($relation = $model->{$name}()) instanceof Relation) {
            throw new InvalidArgumentException(sprintf('%s names "%s", which is not an Eloquent relationship on %s.', $this->describeField(), $name, $model::class));
        }

        $this->assertHoldsRelationship($relation);

        return $relation;
    }

    /** The column a record is known by: a BelongsTo's owner key, a BelongsToMany's related key, else the related key. */
    public function keyColumn(): string
    {
        $relation = $this->getRelationship();

        return match (true) {
            $relation instanceof BelongsTo => $relation->getOwnerKeyName(),
            $relation instanceof BelongsToMany => $relation->getRelatedKeyName(),
            default => ($relation?->getRelated() ?? throw new LogicException(sprintf('%s has no relationship().', $this->describeField())))->getKeyName(),
        };
    }

    /** Whether the value is written through the relation rather than riding the record's attributes. */
    public function savesThroughRelationship(): bool
    {
        $relation = $this->getRelationship();

        if ($relation instanceof BelongsTo) {
            return $relation->getForeignKeyName() !== Str::afterLast($this->relationshipFieldName(), '.');
        }

        return $relation !== null;
    }

    /** The value a record holds for this field: a key, or a list of keys. */
    public function stateFromRelationship(Model $record): mixed
    {
        $relation = $this->getRelationship($record);

        if ($relation === null) {
            return null;
        }

        if ($relation instanceof BelongsTo) {
            return $record->getAttribute($relation->getForeignKeyName());
        }

        if ($relation instanceof HasOne || $relation instanceof MorphOne) {
            $related = $relation->getResults();

            return $related instanceof Model ? $related->getAttribute($this->keyColumn()) : null;
        }

        // v5 fills a list through modifyQueryUsing, so the field shows only what it may write.
        $keys = $this->scoped($relation->getQuery()->clone())
            ->pluck($relation->getRelated()->qualifyColumn($this->keyColumn()))
            ->unique()
            ->values()
            ->all();

        return $this->holdsManyRecords() ? $keys : ($keys[0] ?? null);
    }

    /**
     * Writes the value through the relation, after the record is saved. A BelongsTo named for its
     * foreign key rode the record's attributes already, and the through relations are read-only,
     * as in v5. Every key is bounded by the field's query again, whatever validation said.
     */
    public function saveRelationship(Model $record, mixed $state): void
    {
        $relation = $this->getRelationship($record);

        if ($relation instanceof BelongsTo) {
            $this->associate($record, $relation, $state);

            return;
        }

        if ($relation instanceof BelongsToMany) {
            $this->sync($record, $relation, $state);

            return;
        }

        if ($relation instanceof HasOneOrMany) {
            $this->reparent($record, $relation, $state);
        }
    }

    /** The label of one record, as the field and its options show it. */
    public function optionLabelFromRecord(Model $record): ?string
    {
        if ($this->getOptionLabelFromRecordUsing !== null) {
            $label = $this->evaluate($this->getOptionLabelFromRecordUsing, ['record' => $record]);
        } elseif ($this->relationshipTitleAttribute !== null) {
            $label = data_get($record, str_replace('->', '.', $this->relationshipTitleAttribute));
        } else {
            $label = $record->getAttribute($this->keyColumn());
        }

        return is_scalar($label) ? (string) $label : null;
    }

    /**
     * v5's relationship() arguments, shared: the name defaults to the field's, and the title
     * attribute may be omitted when getOptionLabelFromRecordUsing() labels the record.
     */
    protected function setRelationship(?string $name, ?string $titleAttribute, ?Closure $modifyQueryUsing): void
    {
        $name ??= $this->relationshipFieldName();

        if ($name === '' || $titleAttribute === '') {
            throw new InvalidArgumentException(sprintf('%s needs a non-empty relationship name, and a title attribute that is either omitted or non-empty.', $this->describeField()));
        }

        if (str_contains($name, '.')) {
            throw new InvalidArgumentException(sprintf('%s names the nested relationship "%s". A nested relationship has no record to fill from or save to; declare the field inside a Section or Group with relationship() on the first hop instead.', $this->describeField(), $name));
        }

        $this->relationshipName = $name;
        $this->relationshipTitleAttribute = $titleAttribute;
        $this->modifyRelationshipQueryUsing = $modifyQueryUsing;
    }

    /**
     * What the field offers and accepts: the related model's query, modifyQueryUsing applied.
     *
     * @return Builder<covariant Model>
     */
    protected function relatedQuery(): Builder
    {
        $this->getRelationship() ?? throw new LogicException(sprintf('%s has no relationship().', $this->describeField()));

        // The relation's own query without the parent's constraint, as v5 reads it, so what the
        // relation declares narrows the candidates as it narrows the fill.
        $model = $this->newRelationshipModel();
        $relation = Relation::noConstraints(fn (): mixed => $model->{(string) $this->relationshipName}());
        assert($relation instanceof Relation);
        $query = $relation->getQuery();

        if ($relation instanceof BelongsToMany) {
            $this->withoutPivotJoin($relation, $query);
        }

        // A through relation joins its middle table, whose columns would overwrite the record's.
        if (($query->getQuery()->joins ?? []) !== [] && $query->getQuery()->columns === null) {
            $query->select($query->getModel()->getTable().'.*');
        }

        return $this->scoped($query);
    }

    /**
     * Every write is bounded by this query again, whatever validation said. Select narrows it by
     * ignoreRecord.
     *
     * @return Builder<covariant Model>
     */
    protected function boundQuery(): Builder
    {
        return $this->relatedQuery();
    }

    /**
     * A candidate need not be attached, so the pivot join goes, and with it the wheres that read
     * the pivot table; their bindings are sliced out with them. A where whose bindings cannot be
     * counted beside a pivot where is refused rather than guessed.
     *
     * @param  BelongsToMany<Model, Model>  $relation
     * @param  Builder<covariant Model>  $query
     */
    private function withoutPivotJoin(BelongsToMany $relation, Builder $query): void
    {
        $base = $query->getQuery();
        $pivot = $relation->getTable();

        $base->joins = array_values(array_filter($base->joins ?? [], static fn (mixed $join): bool => ! ($join instanceof JoinClause && $join->table === $pivot))) ?: null;

        if (self::pivotWheres($relation) === []) {
            return;
        }

        $wheres = [];
        $bindings = [];
        $offset = 0;

        foreach ($base->wheres as $where) {
            $count = self::bindingCount($where) ?? throw new LogicException(sprintf('%s names "%s", which constrains its pivot beside a where whose bindings cannot be counted, so its candidates cannot be read apart from its attached rows. Constrain the pivot through withPivotValue() alone.', $this->describeField(), (string) $this->relationshipName));

            if (! self::readsPivot($where, $pivot)) {
                $wheres[] = $where;
                $bindings = [...$bindings, ...array_slice($base->bindings['where'], $offset, $count)];
            }

            $offset += $count;
        }

        $base->wheres = $wheres;
        $base->bindings['where'] = $bindings;
    }

    /**
     * The relation's own wheres on its pivot table, read without its parent constraint.
     *
     * @param  BelongsToMany<Model, Model>  $relation
     * @return list<array<string, mixed>>
     */
    private static function pivotWheres(BelongsToMany $relation): array
    {
        $unconstrained = Relation::noConstraints(fn (): BelongsToMany => $relation->getParent()->newInstance()->{$relation->getRelationName()}());

        return array_values(array_filter(
            $unconstrained->getQuery()->getQuery()->wheres,
            static fn (array $where): bool => self::readsPivot($where, $relation->getTable()),
        ));
    }

    /** @param array<string, mixed> $where */
    private static function readsPivot(array $where, string $pivot): bool
    {
        return is_string($where['column'] ?? null) && str_starts_with($where['column'], $pivot.'.');
    }

    /** @param array<string, mixed> $where */
    private static function bindingCount(array $where): ?int
    {
        $values = static fn (mixed $list): int => count(array_filter(is_array($list) ? $list : [], static fn (mixed $value): bool => ! $value instanceof Expression));

        return match ($where['type'] ?? null) {
            'Basic' => ($where['value'] ?? null) instanceof Expression ? 0 : 1,
            'In', 'NotIn', 'between', 'Between' => $values($where['values'] ?? []),
            'Null', 'NotNull', 'Column', 'InRaw', 'NotInRaw' => 0,
            'Nested', 'Exists', 'NotExists' => ($where['query'] ?? null) instanceof QueryBuilder ? count($where['query']->getBindings()) : null,
            default => null,
        };
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    protected function scoped(Builder $query): Builder
    {
        $modify = $this->modifyRelationshipQueryUsing;

        if ($modify === null) {
            return $query;
        }

        // Eloquent groups a scope's wheres only when they hold an OR, and gives the group the
        // first where's boolean, so a leading orWhere or a raw OR would widen the constraints
        // around it. The scope's wheres become one AND group whatever their shape; their bindings
        // stay in order.
        return $query->withGlobalScope(self::class, function (Builder $scoped) use ($modify): void {
            $base = $scoped->getQuery();
            $before = count($base->wheres);

            $this->evaluateBuilder($modify, ['query' => $scoped], $scoped, sprintf('modifyQueryUsing() on %s', lcfirst($this->describeField())));

            $added = array_slice($base->wheres, $before);

            if ($added === []) {
                return;
            }

            $group = $base->forNestedWhere();
            $group->wheres = $added;
            $base->wheres = [...array_slice($base->wheres, 0, $before), ['type' => 'Nested', 'query' => $group, 'boolean' => 'and']];
        });
    }

    /**
     * Every submitted key must be one the query returns.
     *
     * @param  Closure(): Builder<covariant Model>  $query
     */
    protected function relationshipRule(Closure $query): InQuery
    {
        return new InQuery($query, $query()->qualifyColumn($this->keyColumn()), $this->holdsManyRecords());
    }

    /**
     * {value, label} pairs, keyed as the field stores them.
     *
     * @param  Builder<covariant Model>  $query
     * @return list<array{value: mixed, label: string}>
     */
    protected function relatedOptionPairs(Builder $query): array
    {
        $key = $this->keyColumn();
        $title = $this->relationshipTitleAttribute;
        $pairs = [];

        if ($this->getOptionLabelFromRecordUsing !== null || $title === null || str_contains($title, '->') || str_contains($title, '.')) {
            foreach ($query->get() as $record) {
                $pairs[] = ['value' => $record->getAttribute($key), 'label' => $this->optionLabelFromRecord($record) ?? ''];
            }

            return $pairs;
        }

        foreach ($query->pluck($query->qualifyColumn($title), $key) as $value => $label) {
            $pairs[] = ['value' => $value, 'label' => is_scalar($label) ? (string) $label : ''];
        }

        return $pairs;
    }

    protected function relationshipTitleAttribute(): ?string
    {
        return $this->relationshipTitleAttribute;
    }

    /** Named in every refusal: `The select "tags"`. */
    protected function describeField(): string
    {
        return sprintf('The %s "%s"', Str::of(class_basename(static::class))->headline()->lower()->toString(), $this->relationshipFieldName());
    }

    protected function newRelationshipModel(): Model
    {
        if ($this->modelClass === null) {
            throw new InvalidArgumentException(sprintf('%s needs model context for relationship("%s"): call Form::model() after the schema is complete, or declare it on a resource form or a table action schema.', $this->describeField(), (string) $this->relationshipName));
        }

        return new $this->modelClass;
    }

    /** Non-null: every caller interpolates it into a message. */
    protected function relationshipFieldName(): string
    {
        $name = $this->propValue('name');

        return is_string($name) ? $name : '';
    }

    /**
     * One record, or many, as the field holds. v5 accepts a MorphTo and breaks on it.
     *
     * @param  Relation<covariant Model, covariant Model, *>  $relation
     */
    protected function assertHoldsRelationship(Relation $relation): void
    {
        $name = (string) $this->relationshipName;

        if ($relation instanceof MorphTo) {
            throw new InvalidArgumentException(sprintf('%s names the MorphTo "%s": its related model differs per record, so there is no one query to pick from.', $this->describeField(), $name));
        }

        $many = $relation instanceof HasMany || $relation instanceof MorphMany || $relation instanceof HasManyThrough;
        // staudenmeir/belongs-to-through's class, which v5 imports but does not require.
        $one = $relation instanceof BelongsTo || $relation instanceof HasOne || $relation instanceof MorphOne || $relation instanceof HasOneThrough || $relation::class === 'Znck\Eloquent\Relations\BelongsToThrough';

        if ($this->holdsManyRecords() && $one) {
            throw new InvalidArgumentException(sprintf('%s names "%s", a %s, which holds one record: drop multiple(), or name a relation that holds many.', $this->describeField(), $name, class_basename($relation)));
        }

        if (! $this->holdsManyRecords() && $many) {
            throw new InvalidArgumentException(sprintf('%s names "%s", a %s, which holds many records: declare multiple().', $this->describeField(), $name, class_basename($relation)));
        }

        if (! $many && ! $one && ! $relation instanceof BelongsToMany) {
            throw new InvalidArgumentException(sprintf('%s names "%s", a %s, which it cannot fill or save.', $this->describeField(), $name, class_basename($relation)));
        }
    }

    /**
     * @param  BelongsTo<Model, Model>  $relation
     */
    private function associate(Model $record, BelongsTo $relation, mixed $state): void
    {
        // v5's guard: a new record whose key something else already set keeps it.
        if ($record->wasRecentlyCreated && filled($record->getAttribute($relation->getForeignKeyName()))) {
            return;
        }

        $related = is_string($state) || is_int($state)
            ? $this->boundQuery()->where($this->boundQuery()->qualifyColumn($this->keyColumn()), $state)->first()
            : null;

        $related === null ? $relation->dissociate() : $relation->associate($related);
        $record->save();
    }

    /**
     * v5's order: detach the in-scope records the value dropped, then attach what it added, the
     * pivot data written on every row kept or added. A record outside the scope is neither
     * detached nor attached, and a trashed one is out of the query and so kept.
     *
     * @param  BelongsToMany<Model, Model>  $relation
     */
    private function sync(Model $record, BelongsToMany $relation, mixed $state): void
    {
        $keys = $this->offeredKeys($state);

        $current = $this->scoped($relation->getQuery()->clone())->pluck($relation->getQualifiedRelatedKeyName())->all();
        $detach = array_values(array_diff(array_map(self::keyString(...), $current), array_map(self::keyString(...), $keys)));

        if ($detach !== []) {
            $relation->detach($detach);
        }

        // A row the sync adds must satisfy the relation's own pivot wheres, or the next fill never
        // sees it and the next save adds it again.
        $pivot = [...$this->pivotEqualities($relation), ...$this->getPivotData()];

        $pivot === [] ? $relation->sync($keys, false) : $relation->syncWithPivotValues($keys, $pivot, false);

        $record->unsetRelation((string) $this->relationshipName);
    }

    /**
     * @param  BelongsToMany<Model, Model>  $relation
     * @return array<string, mixed>
     */
    private function pivotEqualities(BelongsToMany $relation): array
    {
        $values = [];

        foreach (self::pivotWheres($relation) as $where) {
            $column = $where['column'] ?? null;

            if (! is_string($column) || ($where['type'] ?? null) !== 'Basic' || ($where['operator'] ?? null) !== '=' || ! is_scalar($where['value'] ?? null)) {
                throw new LogicException(sprintf('%s names "%s", which constrains its pivot with a where a sync cannot write onto the rows it adds, so they would never be seen again. Constrain the pivot by equality, as wherePivot() or withPivotValue() do.', $this->describeField(), (string) $this->relationshipName));
            }

            $values[Str::after($column, $relation->getTable().'.')] = $where['value'];
        }

        return $values;
    }

    /**
     * v5's order: release every in-scope child, then claim the picked ones. A MorphOne or MorphMany
     * claim writes the morph type too, an Oriel extension: v5 saves neither.
     *
     * @param  HasOneOrMany<Model, Model, *>  $relation
     */
    private function reparent(Model $record, HasOneOrMany $relation, mixed $state): void
    {
        $attach = [$relation->getForeignKeyName() => $record->getAttribute($relation->getLocalKeyName())];

        if ($relation instanceof MorphOneOrMany) {
            $attach[$relation->getMorphType()] = $relation->getMorphClass();
        }

        $this->scoped($relation->getQuery()->clone())->update([$relation->getForeignKeyName() => null]);

        $keys = $this->holdsManyRecords() ? $this->submittedKeys($state) : array_slice($this->submittedKeys($state), 0, 1);

        foreach (array_chunk($keys, 500) as $chunk) {
            $this->boundQuery()->whereIn($this->boundQuery()->qualifyColumn($this->keyColumn()), $chunk)->update($attach);
        }

        $record->unsetRelation((string) $this->relationshipName);
    }

    /**
     * The submitted keys the query returns, in the database's own types.
     *
     * @return list<mixed>
     */
    private function offeredKeys(mixed $state): array
    {
        $keys = [];

        foreach (array_chunk($this->submittedKeys($state), 500) as $chunk) {
            $query = $this->boundQuery();

            foreach ($query->whereIn($query->qualifyColumn($this->keyColumn()), $chunk)->pluck($query->qualifyColumn($this->keyColumn())) as $key) {
                $keys[self::keyString($key)] = $key;
            }
        }

        return array_values($keys);
    }

    /**
     * @return list<string|int>
     */
    private function submittedKeys(mixed $state): array
    {
        $keys = [];

        foreach (is_array($state) ? $state : [$state] as $key) {
            if (is_string($key) || is_int($key)) {
                $keys[(string) $key] = $key;
            }
        }

        return array_values($keys);
    }

    private static function keyString(mixed $key): string
    {
        return is_scalar($key) ? (string) $key : '';
    }
}
