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
 *
 * PER ROW, FROM HERE ON (ADR-0061 V1). A SelectColumn may declare its options as
 * a Closure, and then the whitelist is that declaration re-run with the record
 * being written to. The list the client saw is never consulted; a value that is
 * valid for a different row is refused. `editOptions()` below serves the lazy
 * mode's fetch from the identical declaration, so the offered set and the
 * accepted set cannot drift apart.
 *
 * WHERE THIS DIVERGES FROM v5, and it is a boundary rather than a detail. v5's
 * inline edit bypasses Model Policies and documents that three times over: the
 * read-side dispatcher says so (`HasColumns::callTableColumnMethod()`,
 * `:83-86`), the write-side trait says so (`Columns/Concerns/CanUpdateState.php`,
 * `:12-16` — "Only the `disabled()` state is checked"), and `SelectColumn`
 * itself says so (`:42-44`, offering `disabled()` as the mitigation). Nothing on
 * that path calls `authorize()`, `Gate::`, or `->can()`. Oriel INHERITS the
 * app's authorization instead of mirroring the gap: both the edit and the
 * options fetch are ordinary routes in the application's own middleware, so a
 * Policy, a Gate, or a FormRequest is reachable where v5's Livewire RPC has
 * none. That is the app's to apply, exactly as ADR-0033 D2's last clause says;
 * what this package guarantees is the whitelist, not the authorization.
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
     * Whether any editable select resolves its options per row (ADR-0061 V1).
     * Gates the two chrome strings only that surface needs: a per-row list can be
     * empty for one row and full for the next, and a lazy one is briefly absent
     * while it is fetched. A table with none of these emits neither string and
     * stays byte-identical.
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

    /**
     * Whether any editable select offers a filter input over its options. Gates
     * the one string that surface reaches and the listbox cannot: a term that
     * matches nothing, which is a different state from a row that offers nothing
     * and needs a different word for it.
     */
    private function hasSearchableOptionsColumn(): bool
    {
        foreach ($this->flatColumns as $column) {
            if ($column instanceof SelectColumn && $column->isEditable() && $column->hasSearchableOptions()) {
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
     * THE RECORD IS REQUIRED, and that is BREAKING (ADR-0061 V1). A SelectColumn
     * may declare its options per row, and the whitelist is then re-derived from
     * that same declaration against THIS record, so a value belonging to another
     * row is refused. An optional record would have been additive and would have
     * left exactly the hole this closes: a caller who omitted it would silently
     * get a table-wide whitelist back. `mixed` still admits an explicit null for
     * a table whose editable columns all declare table-wide options; a per-row
     * column reached with null throws, because that is a wiring bug rather than
     * traffic (the posture OptionResult::make() takes toward a missing token).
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

        // A select may only ever store a value it offered THIS ROW. Checked
        // against the builder's own declaration re-run with this record, never
        // against anything the client sent, and before the rules so a forged
        // value cannot slip through a permissive rule set.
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

        // THE BEFORE-HOOK SITS AT THE TAIL, after every refusal this method owns
        // and before the application writes (ADR-0071 completion, D1). The
        // position is what gives it the veto v5's cannot have: a
        // ValidationException from the hook leaves through the same throw site as
        // a failed rule, so the handler's existing catch turns it into the same
        // 422 the cell already renders. v5 calls its hook from inside the write
        // and discards the return, and a throw there escapes its own error
        // contract, which is the defect this placement avoids rather than ports.
        //
        // It runs LAST rather than first so a hook can trust what it is given:
        // the column is declared and editable, and a select value is one this row
        // was offered. A hook that ran first would have to re-check all of it.
        $column->callBeforeStateUpdated($value, $record);

        return $value;
    }

    /**
     * Fires the column's after-hook once the application has written the edit
     * (ADR-0071 completion, D2). The COMPLETION-side member of the
     * `validateEdit()` / `validateReorder()` / `validateSave()` family, and the
     * first one, so its verb is a precedent the family keeps:
     *
     *  - `validate*` refuses, or hands back exactly what may be written.
     *  - `apply*` means THE PACKAGE performs the write, which `applyReorder()`
     *    literally does.
     *  - `complete*` means the APPLICATION has already written and the package
     *    runs what the author declared for that moment. Naming this `applyEdit()`
     *    would have claimed the write, which belongs to the handler here.
     *
     * Call it AFTER the save and BEFORE building the response, with the same
     * column name and record `validateEdit()` was given and the value it
     * returned. `$record` reaches the hook as written, so the previous value is
     * gone by design; an author who needs it captures it in the before-hook,
     * which runs while the row still holds it.
     *
     * NOTHING IS CAUGHT (D2b). A throwing after-hook reaches the application's
     * own handler with the write already committed, because there is no
     * transaction to undo and inventing one here would wrap a write this package
     * did not perform. v5 does the same and for the same reason. The cost is
     * real and is documented with the feature: the cell rolls back optimistically
     * on any non-2xx, so a reader would see the old value while the row holds the
     * new one. An application that prefers tolerance wraps this one call; an
     * application could not choose strictness if this method swallowed.
     *
     * An undeclared or non-editable column name THROWS rather than passing
     * quietly, unlike `validateEdit()`, which refuses the same name as traffic.
     * The difference is who is speaking: by the time this runs the name has
     * already survived the whitelist, so a mismatch here is the handler passing a
     * different name than it validated, which is a wiring bug. That is
     * `editOptions()`'s posture on the identical question.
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
     * The options this column offers for one row, resolved from the ADR-0006
     * pairs encoding, optionally narrowed by a search term (ADR-0061 V1).
     *
     * This is the whole server side of the lazy mode: the route an author points
     * `optionsUrl()` at resolves its own record, calls this, and returns what it
     * gets. The accepted set and the offered set are therefore the same
     * declaration re-run twice rather than two lists that could drift.
     *
     * The search filters on the LABEL, case-insensitively, which is what the
     * renderer's own local filter does (`orielOptionsCombobox.ts` passes the
     * label and never the value) and what v5 defaults to (`shouldSearchLabels`
     * true, `shouldSearchValues` false).
     *
     * An undeclared name, a non-editable column, or a column that is not a
     * select throws rather than returning an empty list: the column name here is
     * authored into a route, not client input, so a mismatch is a wiring bug and
     * an empty dropdown would hide it. An app routing the name from a request
     * whitelists it through findEditableColumn() first.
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

    /**
     * Whether the value is one the select column declared FOR THIS ROW. A null
     * clears the value and is allowed only when the placeholder is selectable,
     * which is how selectablePlaceholder(false) expresses "this may not be
     * emptied".
     */
    private static function isDeclaredOption(SelectColumn $column, mixed $value, mixed $record): bool
    {
        if ($value === null || $value === '') {
            return $column->allowsEmptySelection();
        }

        foreach ($column->optionValues($record) as $declared) {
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
