<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * A layout container whose fields belong to ONE record reached through a
 * relation of the form's record (ADR-0104), v5's contract of the same name. The
 * form finds its containers through this, to fill them from a record and to save
 * their state back through the relation the application names.
 */
interface CanEntangleWithSingularRelationships
{
    public function getRelationshipName(): ?string;

    /** The record the parent reaches through the relation, or null. */
    public function getRelatedRecord(Model $parent): ?Model;

    /**
     * Fills this container's fields from the related record, or leaves them at
     * their defaults when there is none.
     */
    public function fillFromRelationship(?Model $record): static;

    /**
     * The related record's values for this container's fields, by each field's
     * full name.
     *
     * @return array<string, mixed>
     */
    public function stateFromRelationship(?Model $record): array;

    /**
     * Writes this container's validated state to the related record the parent
     * reaches through the relation, and returns that record (null when there is
     * none afterwards).
     *
     * @param  array<string, mixed>|null  $state
     */
    public function saveRelationship(Model $parent, ?array $state): ?Model;

    /**
     * The names, relative to the relation, of the fields this container draws
     * under the form's current state: what a save writes.
     *
     * @return list<string>
     */
    public function savedFieldNames(): array;

    /**
     * Every field this container can draw, under any state, by full name.
     *
     * @return list<string>
     */
    public function fieldNames(): array;

    /**
     * The model this container's own selects resolve against, given the form's.
     *
     * @param  class-string<Model>  $parent
     * @return class-string<Model>
     */
    public function relatedModelFor(string $parent): string;
}
