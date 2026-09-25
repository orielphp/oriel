<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Columns\Contracts\Editable;
use Oriel\Oriel\Schema\Columns\SelectColumn;

/**
 * The server gate an application's inline-edit handler calls before writing. The wire is never the
 * authority: the posted column name is resolved against the table's own declared columns, an
 * undeclared or non-editable column is refused, and a SelectColumn value outside the options
 * declared for that record is refused, before the column's rules run. The app rebuilds the table
 * from its shared factory, so the whitelist is the declaration that rendered the page.
 * editOptions() serves the lazy fetch from the same declaration.
 *
 * Divergence: v5's inline edit bypasses model policies by its own documentation (only disabled()
 * is checked). Here both the edit and the options fetch are the application's own routes, so its
 * policies, gates and FormRequests apply; this package guarantees the whitelist, not the
 * authorization.
 */
trait HasEditableColumns
{
    /** Gates the editable-cell chrome. */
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
     * Gates the two strings only a per-row list needs: empty for one row, briefly absent while
     * fetched.
     */
    private function hasPerRecordOptionsColumn(): bool
    {
        foreach ($this->flatColumns as $column) {
            if ($column instanceof SelectColumn && $column->isEditable() && $column->hasOptionsPerRecord()) {
                return true;
            }
        }

        return false;
    }

    /** Gates the no-matches string, distinct from a row that offers nothing. */
    private function hasSearchableOptionsColumn(): bool
    {
        foreach ($this->flatColumns as $column) {
            if ($column instanceof SelectColumn && $column->isEditable() && $column->hasSearchableOptions()) {
                return true;
            }
        }

        return false;
    }

    /** Resolving by the table's own list is what makes the name safe to use. */
    public function findColumn(string $name): ?Column
    {
        foreach ($this->flatColumns as $column) {
            if ($column->key === $name) {
                return $column;
            }
        }

        return null;
    }

    /** A read-only column and an undeclared one are deliberately indistinguishable. */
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
     * Validates an inline edit and returns the value to persist; a ValidationException gives the
     * standard 422. Three security refusals precede the rules: an undeclared or non-editable
     * column, and a select value outside the options. The record is required, since a per-row
     * whitelist is re-derived against it; null is allowed only when every editable column's
     * options are table-wide, and a per-row column reached with null throws (a wiring bug).
     *
     * @throws ValidationException
     */
    public function validateEdit(string $columnName, mixed $value, mixed $record): mixed
    {
        $column = $this->findEditableColumn($columnName);

        if ($column === null) {
            throw ValidationException::withMessages([
                'column' => [__('oriel::tables.edit_column_not_editable', ['column' => $columnName])],
            ]);
        }

        // Only a value offered to this row, checked against the declaration re-run with this
        // record, before the rules.
        if ($column instanceof SelectColumn && ! self::isDeclaredOption($column, $value, $record)) {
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

        // The before-hook runs last, after every refusal: a ValidationException from it leaves
        // through the same throw site as a failed rule, so it becomes the same 422 (v5's hook
        // cannot veto; a throw escapes its error contract). Running last means the hook receives a
        // validated column and value.
        $column->callBeforeStateUpdated($value, $record);

        return $value;
    }

    /**
     * Fires the after-hook once the application has written. Call it after the save and before
     * building the response, with the column name, the value validateEdit() returned, and the
     * record as written (capture the old value in the before-hook). Nothing is caught: a throw
     * reaches the handler after the write committed, as in v5; the cell then rolls back
     * optimistically though the row holds the new value, so wrap the call for tolerance. An
     * undeclared name throws: it already passed validation, so a mismatch is a wiring bug.
     */
    public function completeEdit(string $columnName, mixed $value, mixed $record): void
    {
        $column = $this->findEditableColumn($columnName);

        if ($column === null) {
            throw new InvalidArgumentException(sprintf(
                'The table declares no editable column named "%s", so there is no completed edit to report. Pass completeEdit() the same column name validateEdit() accepted.',
                $columnName,
            ));
        }

        $column->callAfterStateUpdated($value, $record);
    }

    /**
     * One row's options, optionally narrowed by a search term: the whole server side of the lazy
     * mode (the route resolves its record, calls this, returns the result), so offered and
     * accepted sets are one declaration. Filters on the label, case-insensitively, as the renderer
     * and v5 do. A bad column name throws rather than returning an empty list: it is authored into
     * a route, so a mismatch is a wiring bug; whitelist a request-supplied name with
     * findEditableColumn() first.
     *
     * @return list<array{value: mixed, label: mixed}>
     */
    public function editOptions(string $columnName, mixed $record, string $search = ''): array
    {
        $column = $this->findEditableColumn($columnName);

        if (! $column instanceof SelectColumn) {
            throw new InvalidArgumentException(sprintf(
                'The table declares no editable select column named "%s", so it has no options to serve.',
                $columnName,
            ));
        }

        $pairs = $column->optionPairs($record);

        if ($search === '') {
            return $pairs;
        }

        return array_values(array_filter(
            $pairs,
            static fn (array $pair): bool => is_scalar($pair['label'])
                && str_contains(mb_strtolower((string) $pair['label']), mb_strtolower($search)),
        ));
    }

    /** A null clears the value, allowed only when the placeholder is selectable. */
    private static function isDeclaredOption(SelectColumn $column, mixed $value, mixed $record): bool
    {
        if ($value === null || $value === '') {
            return $column->allowsEmptySelection();
        }

        foreach ($column->optionValues($record) as $declared) {
            // Loose on scalars only: a JSON string "3" must match an int key 3.
            if (is_scalar($declared) && is_scalar($value) && (string) $declared === (string) $value) {
                return true;
            }
        }

        return false;
    }
}
