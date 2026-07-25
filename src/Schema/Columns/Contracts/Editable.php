<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Contracts;

/**
 * A column whose cell can be edited in place (ADR-0033), mirroring Filament
 * v5's own `Editable` marker on ToggleColumn, SelectColumn, TextInputColumn,
 * and CheckboxColumn.
 *
 * The contract exists so the server side of the edit (Table::validateEdit)
 * can ask a resolved column whether it is writable and what rules govern it,
 * without type-switching over the concrete column classes or reaching for
 * method_exists. The IsEditable trait supplies every method.
 */
interface Editable
{
    /**
     * Whether the author declared an endpoint for this column. A column of an
     * editable TYPE that was never given one is read-only: the type alone
     * never grants write access (ADR-0033 D2).
     */
    public function isEditable(): bool;

    /**
     * The validation rules for a committed edit (ADR-0033 D2b). Never
     * serialized: they are resolved and enforced server side.
     *
     * @return array<int|string, mixed>
     */
    public function getRules(): array;

    /**
     * @return array<string, string>
     */
    public function getValidationMessages(): array;

    public function getValidationAttribute(): string;
}
