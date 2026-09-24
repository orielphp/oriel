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
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Contracts\CanEntangleWithSingularRelationships;

/**
 * v5's container `relationship()` (ADR-0104, on ADR-0100 D5's verdict "Grant all
 * three, app-called"): the container's fields are one record's, reached through
 * a HasOne, a MorphOne or a BelongsTo of the form's record.
 *
 * v5 renames the container's state path to the relation (`statePath($name)`,
 * `schemas/src/Components/Concerns/EntanglesStateWithSingularRelationship.php:38`,
 * v5.8.4), so its fields nest under it. Oriel does the same to the field names
 * (`team` and `name` become `team.name`), which is also the path a relative
 * `$get()` inside the container resolves against (ADR-0048). Nothing else rides
 * the wire: Inertia's form data already nests a dotted field name, so those
 * fields are posted as one nested object, the shape Laravel validates (its
 * validator cannot reach a flat dotted key, since it escapes the dot).
 *
 * Oriel owns no submit, so the WRITE is re-shaped the way ADR-0067 re-shaped the
 * Repeater's: the application's controller calls the form's
 * `saveRelationships()` with the parent it resolved and the state it validated.
 * A resource page calls it for you. No key rides the wire: the related record is
 * resolved from the parent on the server, so there is no claim to validate.
 */
trait EntanglesStateWithSingularRelationship
{
    private ?string $relationshipName = null;

    private bool|Closure $relationshipCondition = true;

    /** @var class-string<Model>|Closure|null */
    private string|Closure|null $relatedModel = null;

    /**
     * The prefix the fields inside carry now, so a second relationship() renames
     * from the author's names rather than stacking prefixes. Derived from the
     * names on every walk rather than held as references to the fields, because
     * a container is deep-cloned (`Component::__clone()`) and references would
     * point at the original's fields.
     */
    private ?string $prefixedAs = null;

    /**
     * @param  class-string<Model>|Closure|null  $relatedModel  the class a MorphTo creates, since the relation alone cannot say
     */
    public function relationship(string $name, bool|Closure $condition = true, string|Closure|null $relatedModel = null): static
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) !== 1) {
            throw new InvalidArgumentException(sprintf("%s::relationship('%s') needs a plain relation method name.", class_basename(static::class), $name));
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

    public function getRelationshipName(): ?string
    {
        return $this->relationshipName;
    }

    /**
     * The record the parent reaches through the relation, or null. A relation
     * declared withDefault() answers an unsaved model rather than null; that is
     * the create path, not a record that exists.
     */
    public function getRelatedRecord(Model $parent): ?Model
    {
        $record = $this->singularRelation($parent)->getResults();

        return $record instanceof Model && $record->exists ? $record : null;
    }

    /**
     * v5 fills from `$record->attributesToArray()` (`:201-208`), so a field
     * reads the attribute its own name names, casts and appends included.
     */
    public function fillFromRelationship(?Model $record): static
    {
        if ($record === null) {
            return $this;
        }

        $attributes = $record->attributesToArray();

        foreach ($this->fieldsUnderRelationship($this->componentChildren()) as $field) {
            $name = substr(self::fieldName($field), strlen((string) $this->relationshipName) + 1);

            if (array_key_exists($name, $attributes) && $attributes[$name] !== null) {
                $field->fillDefault($attributes[$name]);
            }
        }

        return $this;
    }

    /**
     * v5's save (`:77-172`), with one departure the maintainer elected
     * ("Dissociate BelongsTo (Recommended)", 2026-09-24): a condition that turns
     * false DELETES the record a HasOne or a MorphOne holds, as v5 does, since that
     * record is the parent's own, but only DISSOCIATES a BelongsTo's, whose
     * record other parents may point at.
     *
     * A null state is a container the submit did not carry (it was hidden, and a
     * hidden field is never posted, ADR-0048): nothing is read and nothing is
     * written, which is v5's hidden skip (`:83-85`).
     *
     * @param  array<string, mixed>|null  $state
     */
    public function saveRelationship(Model $parent, ?array $state): ?Model
    {
        $relation = $this->singularRelation($parent);
        $record = $this->getRelatedRecord($parent);

        if ($state === null) {
            return $record;
        }

        if (! (bool) $this->evaluate($this->relationshipCondition, ['state' => $state])) {
            if ($record === null) {
                return null;
            }

            if ($relation instanceof BelongsTo) {
                $relation->dissociate();
                $parent->save();

                return null;
            }

            $record->delete();

            return null;
        }

        if ($record !== null) {
            $record->fill($state)->save();

            return $record;
        }

        $class = $this->evaluate($this->relatedModel) ?? ($relation instanceof MorphTo ? null : $relation->getRelated()::class);

        // v5 can only update a MorphTo it was not told how to create
        // (`forms/docs/01-overview.md`, "Specifying the related model for a
        // MorphTo relationship").
        if (! is_string($class)) {
            return null;
        }

        /** @var Model $record */
        $record = new $class;
        $record->fill($state);

        // v5's inverted write for BelongsTo (`:161-164`): the related record is
        // saved first, so the parent's foreign key has something to point at,
        // then the parent is saved again carrying it. The parent was already
        // saved by the caller, which is why v5's documentation asks for a
        // nullable foreign key; Oriel's order is the same.
        if ($relation instanceof BelongsTo) {
            $record->save();
            $relation->associate($record);
            $parent->save();

            return $record;
        }

        $relation->save($record);

        return $record;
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

        // v5's closed union (`:230`), refused by name rather than as the
        // TypeError v5 reaches. A many relation belongs to a Repeater (ADR-0067).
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

        foreach ($this->fieldsUnderRelationship($this->componentChildren()) as $field) {
            $name = self::fieldName($field);

            if ($this->prefixedAs !== null && str_starts_with($name, $this->prefixedAs.'.')) {
                $name = substr($name, strlen($this->prefixedAs) + 1);
            }

            $field->name($this->relationshipName.'.'.$name);
        }

        $this->prefixedAs = $this->relationshipName;
    }

    /** A field the walk returns always has a string name. */
    private static function fieldName(Field $field): string
    {
        $name = $field->propValue('name');

        return is_string($name) ? $name : '';
    }

    /**
     * Every field inside, however deep in layout. The walk refuses loudly what
     * cannot be one record's field: a container with a relationship of its own
     * inside this one, and a Repeater or a Builder, whose items are their own
     * state with their own relation (ADR-0067). It does not descend into a field.
     *
     * @param  list<Component>  $components
     * @return list<Field>
     */
    private function fieldsUnderRelationship(array $components): array
    {
        $fields = [];

        foreach ($components as $component) {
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

            foreach ($this->fieldsUnderRelationship([...$component->componentChildren(), ...$component->slotComponents()]) as $field) {
                $fields[] = $field;
            }
        }

        return $fields;
    }
}
