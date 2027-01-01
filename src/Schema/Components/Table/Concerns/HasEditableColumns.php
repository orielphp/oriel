<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Oriel\Oriel\Effects\Effect;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Columns\CheckboxColumn;
use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Columns\Contracts\Editable;
use Oriel\Oriel\Schema\Columns\SelectColumn;
use Oriel\Oriel\Schema\Columns\TextInputColumn;
use Oriel\Oriel\Schema\Columns\ToggleColumn;
use Oriel\Oriel\Schema\Support\WriteResponse;

/**
 * The server gate an application's inline-edit handler calls before writing. The wire is never the
 * authority: the posted column name is resolved against the table's own declared columns, an
 * undeclared or non-editable column is refused, and a SelectColumn value outside the options
 * declared for that record is refused, before the column's rules run. The app rebuilds the table
 * from its shared factory, so the whitelist is the declaration that rendered the page.
 * editOptions() serves the lazy fetch from the same declaration.
 *
 * Both the edit and the options fetch are the application's own routes, so its policies, gates
 * and FormRequests apply; this package guarantees the whitelist, not the authorization.
 */
trait HasEditableColumns
{
    /** Gates the editable-cell chrome. */
    private function hasEditableColumn(): bool
    {
        return array_any($this->flatColumns, static fn (Column $column): bool => $column instanceof Editable && $column->isEditable());
    }

    /**
     * Gates the two strings only a per-row list needs: empty for one row, briefly absent while
     * fetched.
     */
    private function hasPerRecordOptionsColumn(): bool
    {
        return array_any(
            $this->flatColumns,
            static fn (Column $column): bool => $column instanceof SelectColumn && $column->isEditable() && ($column->hasOptionsPerRecord() || $column->hasOptionsRelationship()),
        );
    }

    /** Gates the no-matches string, distinct from a row that offers nothing. */
    private function hasSearchableOptionsColumn(): bool
    {
        return array_any(
            $this->flatColumns,
            static fn (Column $column): bool => $column instanceof SelectColumn && $column->isEditable() && $column->hasSearchableOptions(),
        );
    }

    /** Resolving by the table's own list is what makes the name safe to use. */
    public function findColumn(string $name): ?Column
    {
        return array_find($this->flatColumns, static fn (Column $column): bool => $column->key === $name);
    }

    /**
     * A read-only column and an undeclared one are deliberately indistinguishable.
     *
     * @return (Column&Editable)|null
     */
    public function findEditableColumn(string $name): ?Editable
    {
        $this->bindRelationshipColumns();

        $column = $this->findColumn($name);

        if (! $column instanceof Editable || ! $column->isEditable() || $column->isDisabled()) {
            return null;
        }

        return $column;
    }

    /**
     * Validates an inline edit and returns the value to persist; a ValidationException gives the
     * standard 422. Four refusals precede the rules: an undeclared, non-editable or disabled
     * column (or this row's disabled cell), a select value outside the options, a checkbox or
     * toggle value that is blank or a list, and a text value that is a list. The
     * record is required, since a per-row whitelist or disabled() is re-derived against it; null
     * is allowed only when every editable column's options are table-wide, and a per-row column
     * reached with null throws (a wiring bug).
     *
     * @throws ValidationException
     */
    public function validateEdit(string $columnName, mixed $value, mixed $record): mixed
    {
        $column = $this->findEditableColumn($columnName);

        // A per-row disabled() refuses this row's cell exactly as a column-wide one refuses the
        // column.
        if ($column === null || $column->isDisabledFor($record)) {
            throw ValidationException::withMessages([
                'column' => [__('oriel::tables.edit_column_not_editable', ['column' => $columnName])],
            ]);
        }

        // Only a value offered to this row, checked against the declaration re-run with this
        // record, before the rules.
        if ($column instanceof SelectColumn) {
            $accepted = $column->acceptedValue($value, $record);

            if ($accepted === null) {
                throw ValidationException::withMessages([
                    $columnName => [__('oriel::tables.edit_value_not_allowed')],
                ]);
            }

            // The declared value from here on, so the rules, the hooks and the write never see
            // the spelling the client posted.
            $value = $accepted['value'];
        }

        // A control never sends these, so they are refused whatever the author's rules say: a blank
        // would be written as false, and a list would reach the model.
        $isMalformed = match (true) {
            $column instanceof CheckboxColumn, $column instanceof ToggleColumn => blank($value) || ! is_scalar($value),
            $column instanceof TextInputColumn => $value !== null && ! is_scalar($value),
            default => false,
        };

        if ($isMalformed) {
            throw self::malformedEdit($columnName, $column);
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
        // through the same throw site as a failed rule, so it becomes the same 422. Running last
        // means the hook receives a validated column and value.
        $column->callBeforeStateUpdated($value, $record);

        return $value;
    }

    private static function malformedEdit(string $field, ?Editable $column = null): ValidationException
    {
        return ValidationException::withMessages([
            $field => [__('oriel::tables.edit_value_malformed', ['attribute' => $column?->getValidationAttribute() ?? $field])],
        ]);
    }

    /**
     * Fires the after-hook once the application has written, and returns the `{cell}` body the
     * edit's response is. Call it after the save and before answering, with the column name, the
     * value validateEdit() returned, and the record as written (capture the old value in the
     * before-hook). The cell is serialized from the record after the hook ran, so a hook that
     * touched the record is reflected, and it carries anything a closure computed for it.
     * Nothing is caught: a throw reaches the handler after the write committed, as in v5; the cell
     * then rolls back optimistically though the row holds the new value, so wrap the call for
     * tolerance. An undeclared name throws: it already passed validation, so a mismatch is a
     * wiring bug.
     *
     * @return array{cell: mixed}
     */
    public function completeEdit(string $columnName, mixed $value, mixed $record): array
    {
        $column = $this->findEditableColumn($columnName);

        if ($column === null) {
            throw new InvalidArgumentException(sprintf(
                'The table declares no editable column named "%s", so there is no completed edit to report. Pass completeEdit() the same column name validateEdit() accepted.',
                $columnName,
            ));
        }

        $column->callAfterStateUpdated($value, $record);

        return ['cell' => $column->serializeCell($column->cellState($record, fn (): mixed => $this->resolveDisplayState($record, $columnName)), $record)];
    }

    /**
     * The whole server side of an inline edit, and the one answer to it: validateEdit(), the write,
     * completeEdit(), then the response. The request carries `column` and `value`. A success is
     * 200 with `{cell}` (the settled cell the client rolls back to) and the inline `oriel` bag for
     * `$with`. A ValidationException (a rule, the whitelist, a hook, your write) is 422 with
     * Laravel's `message` and `errors`, and a danger toast. An AuthorizationException is 403 with
     * `message` and a toast. Anything else propagates as a 500, whose body no client shows.
     *
     * The write defaults to forceFill()->save() on a model. A closure replaces it and may ask for
     * `$record`, `$state` and `$column`. Authorize before calling (Laravel answers a 403 the client
     * reads as a refusal) or inside the closure, where the 403 carries the toast. The after hook
     * runs outside the try, after the write, so a throw from it is a 500, as completeEdit()
     * documents.
     *
     * @param  list<Notification|Effect>  $with
     */
    public function respondToEdit(Request $request, mixed $record, ?Closure $write = null, array $with = []): JsonResponse
    {
        $posted = $request->input('column');
        $columnName = is_scalar($posted) ? (string) $posted : '';

        try {
            // A null is a cleared cell; a missing value is not an edit.
            if (! $request->has('value')) {
                throw self::malformedEdit('value');
            }

            $value = $this->validateEdit($columnName, $request->input('value'), $record);

            if ($write !== null) {
                $this->evaluate($write, ['record' => $record, 'state' => $value, 'column' => $this->findColumn($columnName)]);
            } elseif ($record instanceof Model) {
                $record->forceFill([$columnName => $value])->save();
            } else {
                throw new InvalidArgumentException('respondToEdit() writes a model by default. Pass a write closure for a record that is not one.');
            }
        } catch (ValidationException $exception) {
            return WriteResponse::invalid($exception, __('oriel::tables.write_edit_rejected_title'), __('oriel::tables.write_edit_rejected_body'));
        } catch (AuthorizationException $exception) {
            return WriteResponse::forbidden($exception, $record);
        }

        return WriteResponse::accepted($this->completeEdit($columnName, $value, $record), $with);
    }

    /**
     * One row's options, optionally narrowed by a search term: the whole server side of the lazy
     * mode (the route resolves its record, calls this, returns the result), so offered and
     * accepted sets are one declaration. Filters on the label, case-insensitively, as the renderer
     * and v5 do; a relationship column searches its title attribute in SQL instead. Capped at the
     * column's optionsLimit() (a relationship always, at v5's 50 when undeclared). A disabled
     * option rides its pair with `disabled: true`. A bad column name throws rather than returning
     * an empty list: it is authored into a route, so a mismatch is a wiring bug; whitelist a
     * request-supplied name with findEditableColumn() first. `$record` may be null for a
     * relationship column whose url carries no `{key}`.
     *
     * @return list<array{value: mixed, label: mixed, disabled?: true}>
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

        return $column->searchOptionPairs($record, $search);
    }

    /** A relationship select column resolves against the table's query model. */
    private function bindRelationshipColumns(): void
    {
        if ($this->query === null) {
            return;
        }

        foreach ($this->flatColumns as $column) {
            if ($column instanceof SelectColumn && $column->hasOptionsRelationship()) {
                $column->resolveUsingModel($this->query->getModel()::class);
            }
        }
    }
}
