<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\FileUpload;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Contracts\CanEntangleWithSingularRelationships;

/**
 * A container's `relationship()`: the container's fields are one record's, reached through a
 * HasOne, a MorphOne or a BelongsTo of the form's record.
 *
 * v5 renames the container's state path to the relation, so its fields nest under it. Every
 * field inside is renamed the same way (`team` and `name` become `team.name`), which is also
 * the path a relative `$get()` inside resolves against. Nothing else rides the wire: Inertia's
 * form data nests a dotted field name, so the fields post as one nested object, the shape
 * Laravel validates (its validator escapes a flat dotted key).
 *
 * Oriel owns no submit, so the application's controller calls the form's `saveRelationships()`
 * with the parent it resolved and the state it validated; a resource page calls it for you. No
 * key rides the wire: the related record is resolved from the parent on the server.
 */
trait EntanglesStateWithSingularRelationship
{
    private ?string $relationshipName = null;

    private bool|Closure $relationshipCondition = true;

    /** @var class-string<Model>|Closure|null */
    private string|Closure|null $relatedModel = null;

    private ?Closure $mutateRelationshipDataBeforeFillUsing = null;

    private ?Closure $mutateRelationshipDataBeforeCreateUsing = null;

    private ?Closure $mutateRelationshipDataBeforeSaveUsing = null;

    /**
     * @param  class-string<Model>|Closure|null  $relatedModel  the class a MorphTo creates, since the relation alone cannot say
     */
    public function relationship(string $name, bool|Closure $condition = true, string|Closure|null $relatedModel = null): static
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) !== 1) {
            throw new InvalidArgumentException(sprintf("%s::relationship('%s') needs a plain relation method name.", class_basename(static::class), $name));
        }

        // Filling and saving call the method before they see what it returns, so a name like
        // delete would run on the parent first.
        if (method_exists(Model::class, $name)) {
            throw new LogicException(sprintf("%s::relationship('%s') names a method every model has, not a relation.", class_basename(static::class), $name));
        }

        $this->relationshipName = $name;
        $this->relationshipCondition = $condition;
        $this->relatedModel = $relatedModel;

        $this->nameFieldsUnderRelationship();

        return $this;
    }

    /**
     * @param  array<Component>  $components
     */
    public function schema(array $components): static
    {
        parent::schema($components);

        $this->nameFieldsUnderRelationship();

        return $this;
    }

    /**
     * A Section's footer, aside and afterHeader are its child schemas too, as in v5, under the same
     * state path.
     *
     * @param  array<Component>  $components
     */
    public function slot(string $name, array $components): static
    {
        parent::slot($name, $components);

        $this->nameFieldsUnderRelationship();

        return $this;
    }

    public function getRelationshipName(): ?string
    {
        return $this->relationshipName;
    }

    /**
     * The record the parent reaches through the relation, or null. A relation declared
     * withDefault() answers an unsaved model rather than null; that is the create path. Read once
     * per parent into its loaded relations, as an eager load would be, since the fill, the reactive
     * context and the save each ask; a save keeps it current.
     */
    public function getRelatedRecord(Model $parent): ?Model
    {
        $name = (string) $this->relationshipName;

        if (! $parent->relationLoaded($name)) {
            $parent->setRelation($name, $this->singularRelation($parent)->getResults());
        }

        $record = $parent->getRelation($name);

        return $record instanceof Model && $record->exists ? $record : null;
    }

    /**
     * Fills from `$record->attributesToArray()`, as v5 does, so a field reads the attribute its
     * name names, casts and appends included.
     */
    public function fillFromRelationship(?Model $record): static
    {
        $state = $this->stateFromRelationship($record);

        foreach ($this->fieldsUnderRelationship($this->containedComponents()) as $field) {
            if (array_key_exists(self::fieldName($field), $state)) {
                // The related record, so an upload's retained token names it.
                if ($field instanceof FileUpload) {
                    $field->retainedFor($record);
                }

                $field->fillDefault($state[self::fieldName($field)]);
            }
        }

        return $this;
    }

    /**
     * What the fill reads, by each field's full name: the shape a prefill read answers with (a
     * relation manager's edit modal).
     *
     * @return array<string, mixed>
     */
    public function stateFromRelationship(?Model $record): array
    {
        if ($record === null) {
            return [];
        }

        $attributes = $this->mutateRelationshipData($this->mutateRelationshipDataBeforeFillUsing, $record->attributesToArray(), 'mutateRelationshipDataBeforeFillUsing');
        $prefix = strlen((string) $this->relationshipName) + 1;
        $state = [];

        foreach ($this->fieldsUnderRelationship($this->containedComponents()) as $field) {
            $attribute = substr(self::fieldName($field), $prefix);

            if (array_key_exists($attribute, $attributes) && $attributes[$attribute] !== null) {
                $state[self::fieldName($field)] = $attributes[$attribute];
            }
        }

        return $state;
    }

    /**
     * A condition that turns false deletes the record a HasOne or MorphOne holds, as in v5, since
     * that record is the parent's own, but only dissociates a BelongsTo's, whose record other
     * parents may point at.
     *
     * A null state is a container the submit did not carry (hidden, and a hidden field is never
     * posted): nothing is read or written, as in v5. The hooks of every container sharing the
     * relation run in turn, as v5's do; this container's alone when none is named.
     *
     * @param  array<string, mixed>|null  $state
     * @param  list<CanEntangleWithSingularRelationships>  $sharing
     */
    public function saveRelationship(Model $parent, ?array $state, array $sharing = []): ?Model
    {
        $sharing = $sharing === [] ? [$this] : $sharing;

        $relation = $this->singularRelation($parent);
        $record = $this->getRelatedRecord($parent);

        if ($state === null) {
            return $record;
        }

        // The container's record is the parent, as in v5, and its `$get` reads the form.
        if (! (bool) $this->evaluate($this->relationshipCondition, [...$this->evaluationBag(), 'record' => $parent, 'state' => $state])) {
            if ($record === null) {
                return null;
            }

            if ($relation instanceof BelongsTo) {
                $relation->dissociate();
                $parent->save();

                return null;
            }

            $record->delete();
            $parent->setRelation((string) $this->relationshipName, null);

            return null;
        }

        if ($record !== null) {
            foreach ($sharing as $container) {
                $state = $container->mutateRelationshipDataBeforeSave($state, $parent);
            }

            $record->fill($state)->save();

            return $record;
        }

        $class = $this->evaluate($this->relatedModel) ?? ($relation instanceof MorphTo ? null : $relation->getRelated()::class);

        // A MorphTo it was not told how to create can only be updated, as in v5.
        if (! is_string($class)) {
            return null;
        }

        foreach ($sharing as $container) {
            $state = $container->mutateRelationshipDataBeforeCreate($state, $parent);
        }

        /** @var Model $record */
        $record = new $class;
        $record->fill($state);

        // Inverted write for BelongsTo, as in v5: the related record is saved first, so the
        // parent's foreign key has something to point at, then the parent is saved again carrying
        // it. The caller already saved the parent, so the foreign key must be nullable.
        if ($relation instanceof BelongsTo) {
            $record->save();
            $relation->associate($record);
            $parent->save();

            return $record;
        }

        $relation->save($record);
        $parent->setRelation((string) $this->relationshipName, $record);

        return $record;
    }

    /**
     * The related record's attributes as `$data`, before they fill the fields.
     */
    public function mutateRelationshipDataBeforeFillUsing(?Closure $callback): static
    {
        $this->mutateRelationshipDataBeforeFillUsing = $callback;

        return $this;
    }

    /**
     * The state as `$data`, before a new related record is created from it; what it returns is
     * written, keys no field draws included.
     */
    public function mutateRelationshipDataBeforeCreateUsing(?Closure $callback): static
    {
        $this->mutateRelationshipDataBeforeCreateUsing = $callback;

        return $this;
    }

    /**
     * As mutateRelationshipDataBeforeCreateUsing(), before an existing related record is updated.
     */
    public function mutateRelationshipDataBeforeSaveUsing(?Closure $callback): static
    {
        $this->mutateRelationshipDataBeforeSaveUsing = $callback;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function mutateRelationshipDataBeforeCreate(array $data, Model $parent): array
    {
        return $this->mutateRelationshipData($this->mutateRelationshipDataBeforeCreateUsing, $data, 'mutateRelationshipDataBeforeCreateUsing', $parent);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function mutateRelationshipDataBeforeSave(array $data, Model $parent): array
    {
        return $this->mutateRelationshipData($this->mutateRelationshipDataBeforeSaveUsing, $data, 'mutateRelationshipDataBeforeSaveUsing', $parent);
    }

    /**
     * The closure's record is the parent, as the condition's is; a fill reads it from the form.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function mutateRelationshipData(?Closure $hook, array $data, string $setter, ?Model $parent = null): array
    {
        if ($hook === null) {
            return $data;
        }

        $result = $this->evaluate($hook, ['data' => $data, ...($parent !== null ? ['record' => $parent] : [])]);

        if (! is_array($result)) {
            throw new InvalidArgumentException(sprintf('The %s() closure on %s must return the data array; it returned %s.', $setter, class_basename(static::class), get_debug_type($result)));
        }

        /** @var array<string, mixed> $result */
        return $result;
    }

    /**
     * Each container writes its own child state, as in v5, which holds only the fields it draws, so
     * a validated key no field draws is never written to the record, however loose the
     * application's rules.
     *
     * @return list<string>
     */
    public function savedFieldNames(): array
    {
        $prefix = strlen((string) $this->relationshipName) + 1;

        return array_map(
            static fn (Field $field): string => substr(self::fieldName($field), $prefix),
            array_values(array_filter(
                $this->fieldsUnderRelationship($this->containedComponents(), visibleOnly: true),
                static fn (Field $field): bool => $field->isDehydrated(),
            )),
        );
    }

    /** @return list<string> */
    public function fieldNames(): array
    {
        return array_map(self::fieldName(...), $this->fieldsUnderRelationship($this->containedComponents()));
    }

    /**
     * The child schema takes the related record's model, as in v5, so a relationship select inside
     * names a relation of the related model. A MorphTo naming no class cannot say which model that
     * is, so its selects keep the form's.
     *
     * @param  class-string<Model>  $parent
     * @return class-string<Model>
     */
    public function relatedModelFor(string $parent): string
    {
        $related = $this->evaluate($this->relatedModel);

        if (is_string($related) && is_subclass_of($related, Model::class)) {
            return $related;
        }

        $relation = $this->singularRelation(new $parent);

        return $relation instanceof MorphTo ? $parent : $relation->getRelated()::class;
    }

    /** @return list<Component> */
    private function containedComponents(): array
    {
        return [...$this->componentChildren(), ...$this->slotComponents()];
    }

    /**
     * @return HasOne<Model, Model>|MorphOne<Model, Model>|BelongsTo<Model, Model>
     */
    private function singularRelation(Model $parent): HasOne|MorphOne|BelongsTo
    {
        $name = $this->relationshipName ?? throw new LogicException(sprintf('%s was asked to save to a relationship without declaring one. Call relationship() first.', class_basename(static::class)));

        if (! method_exists($parent, $name)) {
            throw new LogicException(sprintf("%s::relationship('%s') names a relation that does not exist on [%s].", class_basename(static::class), $name, $parent::class));
        }

        $relation = $parent->{$name}();

        // A closed union, refused by name rather than as a TypeError. A many
        // relation belongs to a Repeater.
        if (! $relation instanceof HasOne && ! $relation instanceof MorphOne && ! $relation instanceof BelongsTo) {
            throw new LogicException(sprintf(
                "%s::relationship('%s') needs a HasOne, MorphOne or BelongsTo relation; [%s::%s()] returned [%s]. A many relation is a Repeater's (Repeater::relationship()).",
                class_basename(static::class),
                $name,
                $parent::class,
                $name,
                is_object($relation) ? $relation::class : get_debug_type($relation),
            ));
        }

        return $relation;
    }

    /**
     * Renames every field inside to `{relation}.{name}`, from the author's names.
     */
    private function nameFieldsUnderRelationship(): void
    {
        if ($this->relationshipName === null) {
            return;
        }

        foreach ($this->fieldsUnderRelationship($this->containedComponents()) as $field) {
            $field->nameUnder($this->relationshipName);
        }
    }

    /** A field the walk returns always has a string name. */
    private static function fieldName(Field $field): string
    {
        $name = $field->propValue('name');

        return is_string($name) ? $name : '';
    }

    /**
     * Every field inside, however deep in layout. The walk refuses loudly what cannot be one
     * record's field: a container with a relationship of its own inside this one, and a Repeater
     * or Builder, whose items are their own state with their own relation. It descends into
     * neither a field nor an action, whose modal fields post to their own endpoint.
     *
     * @param  list<Component>  $components
     * @return list<Field>
     */
    private function fieldsUnderRelationship(array $components, bool $visibleOnly = false): array
    {
        $fields = [];

        foreach ($components as $component) {
            if ($component instanceof Action || $component instanceof ActionGroup || ($visibleOnly && ! $component->isVisible())) {
                continue;
            }

            if ($component instanceof CanEntangleWithSingularRelationships && $component->getRelationshipName() !== null) {
                throw new LogicException(sprintf(
                    "A container with relationship('%s') sits inside one with relationship('%s'). A relation of the related record is not something the form's record can reach, so move it out.",
                    $component->getRelationshipName(),
                    $this->relationshipName,
                ));
            }

            if ($component instanceof Repeater || $component instanceof Builder) {
                throw new LogicException(sprintf(
                    "A %s sits inside a container with relationship('%s'). Its items are their own state, saved through their own relation (Repeater::relationship()), so it cannot be one record's field.",
                    class_basename($component),
                    $this->relationshipName,
                ));
            }

            if ($component instanceof Field) {
                if (is_string($component->propValue('name'))) {
                    $fields[] = $component;
                }

                continue;
            }

            $component->resolveRelativeTo($this->relationshipName);

            foreach ($this->fieldsUnderRelationship([...$component->componentChildren(), ...$component->slotComponents()], $visibleOnly) as $field) {
                $fields[] = $field;
            }
        }

        return $fields;
    }
}
