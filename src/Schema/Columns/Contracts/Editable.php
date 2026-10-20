<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Contracts;

/**
 * A column whose cell can be edited in place, v5's `Editable` marker on ToggleColumn,
 * SelectColumn, TextInputColumn and CheckboxColumn. It lets Table::validateEdit ask a resolved
 * column whether it is writable and what rules govern it, without type-switching over column
 * classes. IsEditable supplies every method.
 */
interface Editable
{
    /**
     * Whether the author declared an endpoint for this column: an editable type alone never grants
     * write access.
     */
    public function isEditable(): bool;

    /** Whether the author disabled writes to the whole column; the server refuses them as v5 does. */
    public function isDisabled(): bool;

    /** Whether writes to this row's cell are refused, per row when the condition reads the record. */
    public function isDisabledFor(mixed $record): bool;

    /**
     * The validation rules for a committed edit, never serialized.
     *
     * @return array<int|string, mixed>
     */
    public function getRules(): array;

    /**
     * @return array<string, string>
     */
    public function getValidationMessages(): array;

    public function getValidationAttribute(): string;

    /**
     * Fires the author's before-hook at the tail of Table::validateEdit(), before the application
     * writes. A ValidationException from the hook refuses the write.
     */
    public function callBeforeStateUpdated(mixed $state, mixed $record): void;

    /**
     * Fires the author's after-hook from Table::completeEdit(), after the application has written.
     * Nothing catches a throw here: the write has happened, and this package cannot roll it back.
     */
    public function callAfterStateUpdated(mixed $state, mixed $record): void;
}
