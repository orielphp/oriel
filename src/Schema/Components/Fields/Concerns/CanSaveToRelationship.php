<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\MorphOneOrMany;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Contracts\CanSaveThroughRelationship;
use Oriel\Oriel\Schema\Support\GroupedScope;

/**
 * A Repeater whose items are rows of a relation. The wire carries item identity, this trait
 * validates and diffs, and the form's fillRelationships()/saveRelationships() call it, which a
 * resource page does for you. `dehydrated(false)` is not reproduced: the stateless wire must
 * submit the rows. A forged key refuses the whole submission rather than falling through to an
 * insert.
 */
trait CanSaveToRelationship
{
    /**
     * Rides inside each row: a parallel array cannot tell "no key" (the create marker) from "key
     * not sent". A reserved name so an author field called `id` is never taken for identity. The
     * list stays a list (order is semantic) and the index remains the error-routing key.
     */
    public const string RECORD_KEY = '__key';

    private string|Closure|null $relationshipName = null;

    private string|Closure|null $orderColumn = null;

    private ?Closure $modifyRelationshipQueryUsing = null;

    /**
     * Only the name is checked here: that the relation exists and is HasOneOrMany is checked on the
     * first call with a parent, since the builder never owns a record. The name defaults to the
     * field's, as in v5. modifyQueryUsing scopes the fill, the claim check and the delete alike, so
     * the save never deletes a record the form was not shown.
     */
    public function relationship(string|Closure|null $name = null, ?Closure $modifyQueryUsing = null): static
    {
        $name ??= $this->fieldName() ?? '';

        if (is_string($name) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) !== 1) {
            throw new InvalidArgumentException("Repeater::relationship('{$name}') needs a plain relation method name.");
        }

        $this->relationshipName = $name;
        $this->modifyRelationshipQueryUsing = $modifyQueryUsing;

        return $this;
    }

    /**
     * orderColumn() does not toggle reorderable(), so the result never depends on call order; a
     * relationship-backed reorderable() without an order column is refused.
     */
    public function orderColumn(string|Closure $column = 'sort'): static
    {
        if (is_string($column) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column) !== 1) {
            throw new InvalidArgumentException("Repeater::orderColumn('{$column}') needs a plain column name.");
        }

        $this->orderColumn = $column;

        return $this;
    }

    public function hasRelationship(): bool
    {
        return $this->relationshipName !== null;
    }

    public function getRelationshipName(): ?string
    {
        $name = $this->evaluate($this->relationshipName);

        return is_string($name) ? $name : null;
    }

    public function getOrderColumn(): ?string
    {
        $column = $this->evaluate($this->orderColumn);

        return is_string($column) ? $column : null;
    }

    /**
     * What Form::fillRelationships() fills from: the relation's records, by orderColumn() when
     * there is one, as in v5.
     *
     * @internal
     *
     * @return Collection<int, Model>
     */
    public function relatedRecords(Model $parent): Collection
    {
        $query = $this->scopedQuery($this->resolveRelation($parent), $parent);
        $orderColumn = $this->getOrderColumn();

        return ($orderColumn === null ? $query : $query->orderBy($query->qualifyColumn($orderColumn)))->get();
    }

    /**
     * The rows a prefill read answers with: each record's item fields and its key.
     *
     * @internal
     *
     * @return list<array<string, mixed>>
     */
    public function stateFromRelationship(Model $parent): array
    {
        $names = [];

        foreach ($this->itemTemplateComponents() as $component) {
            foreach ($component->subtreeComponents() as $descendant) {
                $name = $descendant instanceof Field ? $descendant->propValue('name') : null;

                if (is_string($name)) {
                    $names[$name] = true;
                }
            }
        }

        return array_values($this->relatedRecords($parent)->values()
            ->map(fn (Model $record, int $index): array => [
                ...array_intersect_key($record->attributesToArray(), $names),
                ...$this->rowRelationState($index, $record),
                self::RECORD_KEY => $record->getKey(),
            ])
            ->all());
    }

    /**
     * The values of a row's fields that save through their own relation, read from its record.
     *
     * @internal
     *
     * @return array<string, mixed>
     */
    public function rowRelationState(int $index, Model $record): array
    {
        $state = [];

        foreach ($this->rowRelationFields((string) $index, $record->attributesToArray(), $record::class) as $name => $field) {
            $state[$name] = $field->stateFromRelationship($record);
        }

        return $state;
    }

    /**
     * A row's fields that save through their own relation, by name, bound to that row so their
     * closures read it.
     *
     * @param  array<string, mixed>  $row
     * @param  class-string<Model>  $model
     * @return array<string, CanSaveThroughRelationship&Field>
     */
    private function rowRelationFields(string $index, array $row, string $model): array
    {
        $fields = [];

        foreach ($this->itemSchemaFor($index, $row)->subtreeComponents() as $component) {
            if (! $component instanceof CanSaveThroughRelationship || ! $component instanceof Field || ! is_string($name = $component->propValue('name'))) {
                continue;
            }

            $component->resolveUsingModel($model);

            if ($component->savesThroughRelationship() && ! $component->isDisabled() && $component->isDehydrated()) {
                $fields[Str::afterLast($name, '.')] = $component;
            }
        }

        return $fields;
    }

    /**
     * Refused whole if any row claims a record the relation does not hold. Writes nothing, so an
     * app can answer 422 before any row is touched. Membership is one query on the relation's own
     * scoped builder, so a cross-parent key and a deleted one refuse alike.
     *
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    public function validateRelationship(Request $request, Model $parent): array
    {
        return $this->claimedRows($request->input($this->fieldName() ?? ''), $parent);
    }

    /**
     * validateRelationship() over rows in hand, the validated ones Form::saveRelationships() is
     * given. A form drawn for a create passes $drawnWithoutRecord, so the flags see no record.
     *
     * @internal
     *
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    public function claimedRows(mixed $submitted, Model $parent, bool $drawnWithoutRecord = false): array
    {
        if (! $this->isDehydrated()) {
            return [];
        }

        $field = $this->fieldName() ?? '';
        $relation = $this->resolveRelation($parent);

        if (! is_array($submitted) || ! array_is_list($submitted)) {
            throw ValidationException::withMessages([
                $field => [__('oriel::forms.relationship_items_missing')],
            ]);
        }

        $rows = [];
        $claimed = [];
        $declared = $this->declaredItemFields($this->operationFor($parent));

        foreach ($submitted as $index => $row) {
            if (! is_array($row)) {
                throw ValidationException::withMessages([
                    $field.'.'.$index => [__('oriel::forms.relationship_item_shape')],
                ]);
            }

            $key = $row[self::RECORD_KEY] ?? null;

            // Absence or null means create; anything else must be a scalar, since it is compared
            // against a primary key.
            if ($key !== null) {
                if (! is_scalar($key)) {
                    throw ValidationException::withMessages([
                        $field.'.'.$index => [__('oriel::forms.relationship_item_key')],
                    ]);
                }

                $claimed[] = (string) $key;
            }

            // Only the declared fields and the key travel on, so a row cannot write a column the
            // form does not draw, the relation's own foreign key among them.
            $rows[] = array_intersect_key($row, $declared);
        }

        if (count(array_unique($claimed)) !== count($claimed)) {
            throw ValidationException::withMessages([
                $field => [__('oriel::forms.relationship_duplicate_claim')],
            ]);
        }

        if ($claimed !== [] && ! $this->everyClaimIsAMember($relation, $parent, $claimed)) {
            throw ValidationException::withMessages([
                $field => [__('oriel::forms.relationship_out_of_scope')],
            ]);
        }

        // The flags hide controls, and they also hold at the server, where the state alone would
        // create and delete. Evaluated against the parent, as the page was.
        if (count($claimed) !== count($rows) && ! $this->isAddable($this->flagContext($parent, $drawnWithoutRecord))) {
            throw ValidationException::withMessages([
                $field => [__('oriel::forms.relationship_not_addable')],
            ]);
        }

        if (! $this->isDeletable($this->flagContext($parent, $drawnWithoutRecord)) && $this->someMemberIsUnclaimed($relation, $parent, $claimed)) {
            throw ValidationException::withMessages([
                $field => [__('oriel::forms.relationship_not_deletable')],
            ]);
        }

        return $rows;
    }

    /**
     * Updates the keyed rows, creates the keyless and deletes the absent. Never
     * delete-and-recreate: it would change primary keys, timestamps and every foreign key on each
     * save. Deletes per model, as in v5, so model events fire and soft deletes apply. The flags are
     * judged as claimedRows() judged them.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function saveRelationship(Model $parent, array $rows, bool $drawnWithoutRecord = false): void
    {
        if (! $this->isDehydrated()) {
            return;
        }

        $relation = $this->resolveRelation($parent);
        $keyName = $relation->getRelated()->getKeyName();
        $orderColumn = $this->getOrderColumn();
        $deletable = $this->isDeletable($this->flagContext($parent, $drawnWithoutRecord));
        $addable = $this->isAddable($this->flagContext($parent, $drawnWithoutRecord));
        $field = $this->fieldName() ?? '';
        $scoped = $this->scopedQuery($relation, $parent);

        $related = $relation->getRelated()::class;

        DB::connection($relation->getRelated()->getConnectionName())->transaction(function () use ($relation, $scoped, $rows, $keyName, $orderColumn, $deletable, $addable, $field, $related): void {
            $existing = self::existingByKey($scoped->get(), $keyName);
            $claimed = self::claimedKeys($rows);

            // Anything the save cannot match to a record it holds would be created, so under
            // addable(false) it is refused before any write, a record deleted since validation
            // included.
            if (! $addable) {
                self::refuseUnmatchedRows($rows, $existing, $field);
            }

            // Under deletable(false) a record created since validation is kept, not deleted.
            foreach ($existing as $key => $record) {
                if (isset($claimed[$key]) || ! $deletable) {
                    continue;
                }

                $record->delete();
            }

            $sequence = $orderColumn === null
                ? []
                : $this->permutedSequence($relation, $existing, $rows, $orderColumn);

            foreach ($rows as $position => $row) {
                $key = $row[self::RECORD_KEY] ?? null;
                unset($row[self::RECORD_KEY]);

                // Held out of the attributes, then written through the row record's own relation.
                $relations = $this->rowRelationFields((string) $position, $row, $related);
                $through = array_intersect_key($row, $relations);
                $row = array_diff_key($row, $relations);

                if ($orderColumn !== null) {
                    $row[$orderColumn] = $sequence[$position];
                }

                if ($key !== null && is_scalar($key) && isset($existing[(string) $key])) {
                    $record = $existing[(string) $key];

                    // Only changed rows are written: fill() then save() on a clean model issues no
                    // query.
                    $record->fill($row)->save();
                } else {
                    $record = $relation->create($row);
                }

                foreach ($through as $name => $value) {
                    $relations[$name]->saveRelationship($record, $value);
                }
            }
        });
    }

    /**
     * @param  iterable<Model>  $records
     * @return array<string, Model>
     */
    private static function existingByKey(iterable $records, string $keyName): array
    {
        $existing = [];

        foreach ($records as $record) {
            $recordKey = $record->getAttribute($keyName);

            if (! is_scalar($recordKey)) {
                continue;
            }

            $existing[(string) $recordKey] = $record;
        }

        return $existing;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, true>
     */
    private static function claimedKeys(array $rows): array
    {
        $claimed = [];

        foreach ($rows as $row) {
            $key = $row[self::RECORD_KEY] ?? null;

            if ($key !== null && is_scalar($key)) {
                $claimed[(string) $key] = true;
            }
        }

        return $claimed;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, Model>  $existing
     */
    private static function refuseUnmatchedRows(array $rows, array $existing, string $field): void
    {
        foreach ($rows as $row) {
            $key = $row[self::RECORD_KEY] ?? null;

            if (! (is_scalar($key) && isset($existing[(string) $key]))) {
                throw new InvalidArgumentException(sprintf(
                    'saveRelationship() was handed a row matching no record for Repeater::make(\'%s\'), which is addable(false), so saving it would create one. Pass the rows validateRelationship() returned.',
                    $field,
                ));
            }
        }
    }

    /**
     * Permutes the order values the surviving rows already hold, rather than renumbering 1..N,
     * because the table reorder writes the same column by permutation. A row without a value takes
     * one above the relation's current maximum.
     *
     * @param  HasOneOrMany<Model, Model, Model>  $relation
     * @param  array<string, Model>  $existing
     * @param  list<array<string, mixed>>  $rows
     * @return list<int>
     */
    private function permutedSequence(HasOneOrMany $relation, array $existing, array $rows, string $orderColumn): array
    {
        $values = [];
        $unheld = [];

        foreach ($rows as $position => $row) {
            $key = $row[self::RECORD_KEY] ?? null;
            $record = ($key !== null && is_scalar($key)) ? ($existing[(string) $key] ?? null) : null;
            $held = $record?->getAttribute($orderColumn);

            // A non-numeric value is normalised with the nulls rather than cast.
            if ($held === null || ! is_numeric($held)) {
                $unheld[] = $position;

                continue;
            }

            $values[] = (int) $held;
        }

        if ($unheld !== []) {
            // The maximum across the whole relation, so a normalised value cannot collide with a
            // row deleted in this transaction.
            $max = (clone $relation->getQuery())->max($orderColumn);
            $next = is_numeric($max) ? (int) $max : 0;

            foreach ($unheld as $_) {
                $values[] = ++$next;
            }
        }

        // Sorted values handed out by position, so this permutes held values rather than
        // renumbering.
        sort($values);

        return $values;
    }

    /**
     * A copy of the relation's query with modifyQueryUsing applied: getQuery() returns the
     * relation's own builder, so constraining it would narrow every later read. Its own columns
     * only, so a join in the scope cannot hydrate another table's key.
     *
     * @param  HasOneOrMany<Model, Model, Model>  $relation
     * @return Builder<Model>
     */
    private function scopedQuery(HasOneOrMany $relation, Model $parent): Builder
    {
        $query = (clone $relation->getQuery())->select($relation->getRelated()->qualifyColumn('*'));
        $modify = $this->modifyRelationshipQueryUsing;

        if ($modify !== null) {
            GroupedScope::run($query, fn (Builder $inner): Builder => $this->evaluateBuilder(
                $modify,
                ['query' => $inner, ...$this->flagContext($parent)],
                $inner,
                sprintf("modifyQueryUsing() on Repeater::make('%s')", $this->fieldName() ?? ''),
            ));
        }

        return $query;
    }

    /**
     * One COUNT against the scoped query; the claim is bounded by the submitted rows, so the
     * count is enough.
     *
     * @param  HasOneOrMany<Model, Model, Model>  $relation
     * @param  list<string>  $claimed
     */
    private function everyClaimIsAMember(HasOneOrMany $relation, Model $parent, array $claimed): bool
    {
        $unique = array_values(array_unique($claimed));

        // Compared as the save compares them, by the key's exact string: whereKey() casts an
        // integer key, so `+5` or `05` would pass as a member here and then miss it in the save,
        // deleting the record and creating a new one.
        $members = array_map(
            static fn (mixed $key): string => is_scalar($key) ? (string) $key : '',
            $this->scopedQuery($relation, $parent)->whereKey($unique)->pluck($relation->getRelated()->getQualifiedKeyName())->all(),
        );

        return array_diff($unique, $members) === [];
    }

    /**
     * What a flag closure receives at the boundary: the parent as `$record` (none for a form drawn
     * for a create, as the create page drew it), and the operation the page drew it for, told
     * apart as the resource pages tell them apart.
     *
     * @return array<string, mixed>
     */
    private function flagContext(Model $parent, bool $drawnWithoutRecord = false): array
    {
        $operation = $this->operationFor($parent);

        return ['record' => $drawnWithoutRecord ? null : $parent, 'operation' => $operation, 'context' => $operation];
    }

    /**
     * A create saves its parent before its children, so a parent saved in this request is still
     * being created.
     */
    private function operationFor(Model $parent): string
    {
        return ! $parent->exists || $parent->wasRecentlyCreated ? 'create' : 'edit';
    }

    /**
     * The item fields a submitted row may carry on this operation, plus the record key. A field
     * kept out of the save, or under a hidden container, is left out. No declared field is named
     * after a column the relation writes itself: resolveRelation() refused that already.
     *
     * @return array<string, true>
     */
    private function declaredItemFields(string $operation): array
    {
        return [
            self::RECORD_KEY => true,
            ...array_fill_keys($this->savedFieldNames($this->itemTemplateComponents(), $operation), true),
        ];
    }

    /**
     * @param  array<Component>  $components
     * @return list<string>
     */
    private function savedFieldNames(array $components, string $operation): array
    {
        $names = [];

        Component::walkComponents($components, static function (Component $component) use (&$names, $operation): ?bool {
            if ($component->isHiddenAt($operation)) {
                return false;
            }

            $name = $component instanceof Field && ! $component->isUnsavedAt($operation) ? $component->propValue('name') : null;

            if (is_string($name) && $name !== '') {
                $names[] = $name;
            }

            return null;
        });

        return $names;
    }

    /**
     * @param  HasOneOrMany<Model, Model, Model>  $relation
     * @param  list<string>  $claimed
     */
    private function someMemberIsUnclaimed(HasOneOrMany $relation, Model $parent, array $claimed): bool
    {
        return $this->scopedQuery($relation, $parent)->whereKeyNot(array_values(array_unique($claimed)))->exists();
    }

    /**
     * @return HasOneOrMany<Model, Model, Model>
     */
    private function resolveRelation(Model $parent): HasOneOrMany
    {
        $name = $this->getRelationshipName();

        if ($name === null) {
            throw new LogicException('Repeater::make(\''.($this->fieldName() ?? '').'\') was asked to save to a relationship without declaring one. Call relationship() first.');
        }

        if (! method_exists($parent, $name)) {
            throw new LogicException('Repeater::relationship(\''.$name.'\') names a relation that does not exist on ['.$parent::class.'].');
        }

        $relation = $parent->{$name}();

        // A BelongsToMany here would delete the related model instead of detaching
        // it. Refused.
        if (! $relation instanceof HasOneOrMany) {
            throw new LogicException('Repeater::relationship(\''.$name.'\') needs a HasMany or HasOne relation; ['.$parent::class.'::'.$name.'()] returned ['.$relation::class.'].');
        }

        $this->refuseKeyNamedFields($relation);

        return $relation;
    }

    /**
     * A field named after a column the relation writes itself could never be saved: it would be
     * dropped from the row in silence, the reader's value with it. Refused, as a dotted item name
     * is.
     *
     * @param  HasOneOrMany<Model, Model, Model>  $relation
     */
    private function refuseKeyNamedFields(HasOneOrMany $relation): void
    {
        $reserved = [
            $relation->getForeignKeyName() => 'the foreign key its relation writes itself',
            $relation->getRelated()->getKeyName() => 'the key of each related record, which the item key carries',
        ];

        if ($relation instanceof MorphOneOrMany) {
            $reserved[$relation->getMorphType()] = 'the morph type its relation writes itself';
        }

        foreach ($this->itemTemplateComponents() as $component) {
            foreach ($component->subtreeComponents() as $descendant) {
                $name = $descendant instanceof Field ? $descendant->propValue('name') : null;

                if (is_string($name) && isset($reserved[$name])) {
                    throw new InvalidArgumentException(sprintf(
                        'Repeater::make(\'%s\') declares a field named [%s], %s, so a row could never save it. Rename the field or drop it.',
                        $this->fieldName() ?? '',
                        $name,
                        $reserved[$name],
                    ));
                }
            }
        }
    }
}
