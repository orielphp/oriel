<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * A field whose value may belong to a relation of the form's record rather than to its attributes:
 * a relationship Select, CheckboxList or ModalTableSelect. The form fills it from the record and,
 * after the record saves, writes it back through the relation.
 */
interface CanSaveThroughRelationship
{
    public function getName(): string;

    public function getRelationshipName(): ?string;

    /** @param class-string<Model> $model */
    public function resolveUsingModel(string $model): void;

    /** False for a field without relationship(), and for a BelongsTo named for its foreign key. */
    public function savesThroughRelationship(): bool;

    public function stateFromRelationship(Model $record): mixed;

    public function saveRelationship(Model $record, mixed $state): void;
}
