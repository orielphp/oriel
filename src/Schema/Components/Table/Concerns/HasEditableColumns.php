<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Columns\Contracts\Editable;
use Oriel\Oriel\Schema\Columns\SelectColumn;

/**
 * The server side of the ADR-0033 inline edit: the security gate an
 * application's edit handler calls before it writes anything.
 *
 * The doctrine this implements (ADR-0033 D2). The wire is never the authority
 * on what may be written. A client posts a column name and a value; the server
 * resolves that name against the table's OWN declared columns, refuses a name
 * it did not declare, refuses a column the author never made editable, and for
 * a SelectColumn refuses a value outside the declared options. Only then does
 * it run the column's rules. Every one of those checks reads the builder, not
 * the request.
 *
 * This is the same shape as the ADR-0019 D7 / ADR-0022 boundary: the app
 * rebuilds the table from its own shared factory, so the whitelist is
 * literally the same declaration that rendered the page.
 */
trait HasEditableColumns
{
    /**
     * Whether any column was declared editable (ADR-0033 D2). Gates the
     * editable-cell chrome strings, so a table with no editable column emits
     * none of them.
     */
    private function hasEditableColumn(): bool
    {
        foreach ($this->flatColumns as $column) {
            if ($column instanceof Editable && $column->isEditable()) {
                return true;
            }
        }

        return false;
    }

    /**
     * The declared column with this name, or null when the table declares no
     * such column. Resolving by the table's own list is what makes the column
     * name safe to use afterwards (ADR-0033 D2).
     */
    public function findColumn(string $name): ?Column
    {
        foreach ($this->flatColumns as $column) {
            if ($column->key === $name) {
                return $column;
            }
        }

        return null;
    }

    /**
     * The declared column with this name IF the author made it editable, or
     * null. A read-only column and an undeclared one are deliberately
     * indistinguishable to a caller: both mean "you may not write this".
     */
    /**
     * @return (Column&Editable)|null
     */
    public function findEditableColumn(string $name): ?Editable
    {
        $column = $this->findColumn($name);

        if (! $column instanceof Editable || ! $column->isEditable()) {
            return null;
        }

        return $column;
    }

    /**
     * Validates an inline edit and returns the value to persist (ADR-0033 D2,
     * D2b). Throws ValidationException on any failure, so a Laravel handler
     * gets the standard 422 error bag with no mapping layer, exactly as a
     * FormRequest would produce (ADR-0005's error-bag idiom is preserved even
     * though D2b lets a table declare its rules on the column).
     *
     * Three refusals precede the rules, and each is a security check rather
     * than a validation nicety: an undeclared or non-editable column name, and
     * a SelectColumn value outside the declared options.
     *
     * @throws ValidationException
     */
    public function validateEdit(string $columnName, mixed $value): mixed
    {
        $column = $this->findEditableColumn($columnName);

        if ($column === null) {
            throw ValidationException::withMessages([
                'column' => [__('oriel::tables.edit_column_not_editable', ['column' => $columnName])],
            ]);
        }

        // A select may only ever store a value it offered. Checked against the
        // builder's option list, never against anything the client sent, and
        // before the rules so a forged value cannot slip through a permissive
        // rule set.
        if ($column instanceof SelectColumn && ! self::isDeclaredOption($column, $value)) {
            throw ValidationException::withMessages([
                $columnName => [__('oriel::tables.edit_value_not_allowed')],
            ]);
        }

        /** @var array<int|string, mixed> $rules */
        $rules = $column->getRules();
        /** @var array<string, string> $messages */
        $messages = $column->getValidationMessages();

        $validator = Validator::make(
            [$columnName => $value],
            [$columnName => $rules],
            $messages,
            [$columnName => $column->getValidationAttribute()],
        );

        $validator->validate();

        return $value;
    }

    /**
     * Whether the value is one the select column declared. A null clears the
     * value and is allowed only when the placeholder is selectable, which is
     * how selectablePlaceholder(false) expresses "this may not be emptied".
     */
    private static function isDeclaredOption(SelectColumn $column, mixed $value): bool
    {
        if ($value === null || $value === '') {
            return $column->allowsEmptySelection();
        }

        foreach ($column->optionValues() as $declared) {
            // Loose comparison on scalars only: a wire value arrives as a JSON
            // string where the declared option may be an int key, and rejecting
            // "3" against 3 would be a false negative rather than a security
            // win. Non-scalars never match.
            if (is_scalar($declared) && is_scalar($value) && (string) $declared === (string) $value) {
                return true;
            }
        }

        return false;
    }
}
