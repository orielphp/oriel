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
     * Writes this container's validated state to the related record the parent
     * reaches through the relation, and returns that record (null when there is
     * none afterwards).
     *
     * @param  array<string, mixed>|null  $state
     */
    public function saveRelationship(Model $parent, ?array $state): ?Model;
}
