<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Configurations\ReorderTrigger;
use Oriel\Oriel\Schema\Support\SortExpression;

/**
 * Record reordering (ADR-0055 D4, D5), Oriel's SECOND non-navigating mutation
 * after the ADR-0033 cell edit, and the security boundary an application's
 * reorder handler calls before it writes anything.
 *
 * TWO CALLS, NOT ONE, and that is the whole authorization design. `reorderable()`
 * says WHICH column carries the sequence and which way it runs, exactly as v5's
 * does. `reorderUsing()` says where to post. A reorderable TYPE is never a grant
 * of write access: the package routes nothing, the app owns the route, and the
 * app's route is the gate. v5's `reorderable(condition:)` and `authorizeReorder()`
 * are deliberately NOT reproduced, because v5 re-evaluates them on its OWN write
 * and Oriel does not own the write, so the same call here could only hide the UI
 * while the app's route stayed open. That is theatre.
 *
 * (Corrected 2026-08-09 against v5.7.6. ADR-0055 D4 said that absent an explicit
 * `authorizeReorder()` v5 has "no gate at all". True of the bare trait, whose
 * `$isReorderAuthorized` defaults true, and FALSE in a panel Resource:
 * `Filament\Panels\Resources\Resource::getTable()` wires
 * `->authorizeReorder(static::canReorder(...))` automatically, as does
 * `InteractsWithRelationshipTable`. The conclusion is unchanged, since Oriel still
 * does not own the write, but the record was wrong about the fact.)
 *
 * POSTURE SEVEN: THE WRITE PERMUTES HELD VALUES. v5 assigns `1..N` across the
 * keys the client sent, scoped by the PERSISTENT query, while filters and search
 * stay fully active. A reader who filters 100 rows down to 3 and drags renumbers
 * those 3 to 1, 2, 3 — positions the 97 unfiltered rows already occupy. This
 * instead reads the sequence values the claimed rows ALREADY HOLD, sorts them,
 * and reassigns them in the claimed order. The multiset of values in the table is
 * unchanged; only their assignment permutes. That is correct under an active
 * filter, under an active search, and across a page boundary, all three of which
 * v5 corrupts, and it is why this record does not have to forbid any of them.
 */
trait CanReorderRecords
{
    private ?string $reorderColumn = null;

    /** @var 'asc'|'desc' */
    private string $reorderDirection = 'asc';

    private ?string $reorderUrl = null;

    /** @var (Closure(): QueryBuilder)|null */
    private ?Closure $reorderPivotQuery = null;

    private ?string $reorderPivotAccessor = null;

    private ?string $reorderPivotKeyColumn = null;

    /** @var list<string> */
    private array $reorderPivotColumns = [];

    private string $reorderMethod = 'post';

    private ?Closure $modifyReorderTriggerUsing = null;

    /**
     * The toggle's default icons, one per state, and they are v5's own pair read
     * from source: `Heroicon::ArrowsUpDown` idle and `Heroicon::Check` while
     * reordering (`Table/Concerns/CanReorderRecords.php:76`, v5.7.6), spelled
     * here in the curated lucide registry's names. Oriel drew `arrow-up-down` in
     * BOTH states until this shipped, so the swap is a gap closed rather than a
     * new capability.
     */
    private const string REORDER_ICON = 'arrow-up-down';

    private const string REORDER_DONE_ICON = 'check';

    /**
     * The sequence column and the direction it runs, v5's own name with v5's own
     * positional meaning, so no v5 parameter changes meaning underneath someone
     * porting code.
     *
     * The column is validated as a plain identifier at construction. It is
     * author-supplied rather than reader-supplied, so it is not reachable from a
     * query string the way `?sort=` is, but it reaches SQL as an identifier and
     * the ADR-0045 rule is that nothing reaches SQL unchecked.
     */
    public function reorderable(string $column, ?string $direction = null): static
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'The reorder column "%s" is not a plain identifier. A sequence column reaches the database by name, so it may hold letters, digits and underscores only.',
                $column,
            ));
        }

        $normalized = strtolower($direction ?? 'asc');

        if (! in_array($normalized, ['asc', 'desc'], true)) {
            throw new InvalidArgumentException(sprintf('The reorder direction "%s" is not one of asc, desc.', $direction ?? ''));
        }

        $this->reorderColumn = $column;
        $this->reorderDirection = $normalized;

        return $this;
    }

    /**
     * Where a completed reorder posts, the exact shape `updateStateUsing()`
     * established for the cell edit (ADR-0033 D1).
     */
    /**
     * Declares that this table's rows are PIVOT rows, so a sequence column the
     * pivot owns is written there rather than on the related model (ADR-0094).
     *
     * Four facts rather than a relation handle, for the reason `recordKey()`
     * takes three: `HasQuery` states that the table "accepts a builder for any
     * model, since the table reads only declared column attributes and never
     * depends on the concrete model", and growing a `BelongsToMany` here would
     * reverse that for one feature. The relation manager already holds every one
     * of these and is the only shipped caller, exactly as with `recordKey()`.
     *
     * The COLUMN LIST is pushed rather than the verdict, because the reorder
     * column is named by the subclass's `table()` after this is wired, so
     * whether the sequence is a pivot column cannot be known here. v5 tests the
     * same list at the same moment (`in_array($orderColumn,
     * $relationship->getPivotColumns())`, `tables/src/Concerns/CanReorderRecords.php:31`).
     *
     * @param  Closure(): QueryBuilder  $pivotQuery
     * @param  list<string>  $pivotColumns
     */
    public function reorderPivot(Closure $pivotQuery, string $accessor, string $keyColumn, array $pivotColumns): static
    {
        $this->reorderPivotQuery = $pivotQuery;
        $this->reorderPivotAccessor = $accessor;
        $this->reorderPivotKeyColumn = $keyColumn;
        $this->reorderPivotColumns = $pivotColumns;

        return $this;
    }

    public function reorderUsing(string $url, string $method = 'post'): static
    {
        $this->reorderUrl = $url;
        $this->reorderMethod = strtolower($method);

        return $this;
    }

    /**
     * The mode toggle's own chrome, v5's name and v5's closure arguments
     * (ADR-0071 D2, built by that record's amendment). The closure is called
     * ONCE PER STATE and receives the resolved default for that state, so it can
     * answer differently for "start reordering" and "finish reordering" exactly
     * as v5's `$isReordering` parameter lets it.
     *
     * The carrier is a `ReorderTrigger` rather than v5's `Action`, and that class
     * records why in full: the toggle is renderer chrome rather than an action
     * node (ADR-0071 D1), and Oriel's `Action` has no icon surface to carry half
     * of the elected shape. Anything a reorder trigger cannot honour is refused
     * structurally, because those two properties are the only ones that exist.
     */
    public function reorderRecordsTriggerAction(?Closure $callback): static
    {
        $this->modifyReorderTriggerUsing = $callback;

        return $this;
    }

    /**
     * The resolved chrome for one state: the localized label and the default icon
     * name, with the author's closure applied on top.
     *
     * @return array{label: string, icon: string, iconChanged: bool}
     */
    private function reorderTrigger(bool $isReordering): array
    {
        $default = ReorderTrigger::make(
            $this->chrome($isReordering ? 'tables.reorder_records_done' : 'tables.reorder_records'),
            $isReordering ? self::REORDER_DONE_ICON : self::REORDER_ICON,
        );

        // Read BEFORE evaluating. The trigger is a mutable builder the closure
        // modifies IN PLACE and returns, so `$resolved` is the same object as
        // `$default` and asking it afterwards what its default icon was would
        // get the author's answer back — the aliasing shape ADR-0062 paid for in
        // the Builder clone.
        $defaultIcon = $default->resolvedIcon();

        if ($this->modifyReorderTriggerUsing === null) {
            return ['label' => $default->resolvedLabel(), 'icon' => $defaultIcon, 'iconChanged' => false];
        }

        $resolved = $this->evaluate($this->modifyReorderTriggerUsing, [
            'action' => $default,
            'trigger' => $default,
            'isReordering' => $isReordering,
        ]) ?? $default;

        if (! $resolved instanceof ReorderTrigger) {
            throw new InvalidArgumentException(sprintf(
                'A reorderRecordsTriggerAction() closure returns the trigger it was given, modified; it returned %s. A reorder toggle can honour a label() and an icon() and nothing else, so there is nothing else to return.',
                get_debug_type($resolved),
            ));
        }

        $icon = $resolved->resolvedIcon();

        return [
            'label' => $resolved->resolvedLabel(),
            'icon' => $icon,
            'iconChanged' => $icon !== $defaultIcon,
        ];
    }

    /** One state's toggle label, which is what the `translations` block carries. */
    private function reorderTriggerLabel(bool $isReordering): string
    {
        return $this->reorderTrigger($isReordering)['label'];
    }

    /** Whether this table both declares a sequence column and an endpoint to post to. */
    public function isReorderable(): bool
    {
        return $this->reorderColumn !== null && $this->reorderUrl !== null;
    }

    /** The declared sequence column, or null when the table is not reorderable. */
    public function getReorderColumn(): ?string
    {
        return $this->reorderColumn;
    }

    /**
     * Validates a reorder claim and returns the ordered row keys to write, the
     * twin of `validateEdit()` (ADR-0033 D2). Throws ValidationException on any
     * failure, so a Laravel handler gets the standard 422 error bag with no
     * mapping layer.
     *
     * IT REFUSES WHOLE. An empty list, a duplicate key, or a key outside the
     * table's currently scoped query rejects the entire claim: there is no
     * partial write and no quiet category. A partial write is the worse failure
     * here, because the reader would be looking at an order the database only
     * half agreed to.
     *
     * SCOPE IS THE FILTERED QUERY, not the base one, and that is the sharpest
     * divergence from v5, whose `whereIn` runs against the persistent query and
     * so accepts any key the client cares to name. The reader was looking at a
     * filtered view; a claim naming a row that view excludes is a forged claim.
     * The request carries the table's own query string, exactly as the ADR-0022
     * select-all resolution does, so the filtered set resolved here is the set
     * that rendered.
     *
     * @return list<string>
     *
     * @throws ValidationException
     */
    public function validateReorder(Request $request): array
    {
        if (! $this->isReorderable()) {
            throw ValidationException::withMessages([
                'keys' => [__('oriel::tables.reorder_not_reorderable')],
            ]);
        }

        $claimed = $request->input('keys');

        if (! is_array($claimed) || $claimed === []) {
            throw ValidationException::withMessages([
                'keys' => [__('oriel::tables.reorder_empty')],
            ]);
        }

        $keys = [];

        foreach ($claimed as $key) {
            if (! is_scalar($key)) {
                throw ValidationException::withMessages([
                    'keys' => [__('oriel::tables.reorder_empty')],
                ]);
            }

            $keys[] = (string) $key;
        }

        if (count(array_unique($keys)) !== count($keys)) {
            throw ValidationException::withMessages([
                'keys' => [__('oriel::tables.reorder_duplicate')],
            ]);
        }

        if (! $this->everyKeyIsInScope($request, $keys)) {
            throw ValidationException::withMessages([
                'keys' => [__('oriel::tables.reorder_out_of_scope')],
            ]);
        }

        return $keys;
    }

    /**
     * Whether every claimed key resolves inside the view the reader was looking
     * at, over EITHER source.
     *
     * The query path asks a COUNT over the scoped builder rather than
     * materializing the matching set, so a claim against a large table costs one
     * cheap query. The array path reuses `matchingKeys()`, whose records() branch
     * ADR-0022 D2 built deliberately rather than leaving the array source a
     * second-class citizen; there is nothing to stream there, so the set is
     * already in memory.
     *
     * @param  list<string>  $keys
     */
    private function everyKeyIsInScope(Request $request, array $keys): bool
    {
        if ($this->records !== null) {
            $matching = $this->matchingRecordKeys($request);

            return array_diff($keys, $matching) === [];
        }

        $query = $this->searchedAndFilteredQuery($request);

        if ($query === null) {
            return false;
        }

        return $this->constrainToRowKeys(clone $query, $keys)->count() === count($keys);
    }

    /**
     * The permute write (ADR-0055 D4, posture seven). Call it with the keys
     * `validateReorder()` returned; calling it with anything else writes an
     * unvalidated claim, which is the one thing this pair exists to prevent.
     *
     * Inside one transaction: re-read the claimed rows' current sequence values,
     * normalise any nulls from the table's current maximum, sort the multiset,
     * and reassign it in the claimed order. Rows the reader never saw are never
     * read and never written, so their positions survive a reorder made under a
     * filter, a search, or on another page.
     *
     * STALENESS IS LAST-WRITE-WINS, and that is documented rather than guarded.
     * The transaction re-reads current values, so the reader gets the order they
     * asked for regardless of what moved underneath. A version check would need a
     * sequence snapshot on the wire, which is a bigger claim than the feature
     * needs.
     *
     * KEYS ARE BOUND, NEVER ESCAPED INTO SQL, where v5 interpolates each record
     * key into a raw `CASE` string through `Connection::escape()`. The write is
     * one constrained update per row whose value actually changes, which for a
     * single drag is the span between the source and the destination rather than
     * the whole page.
     *
     * @param  list<string>  $orderedKeys
     */
    public function applyReorder(array $orderedKeys): void
    {
        // An array source can be VALIDATED (the boundary above serves both, since
        // ADR-0022 D2 gave records() a real matchingKeys()), but it cannot be
        // written: there is no column and no connection. Loudly, because an app
        // that reached here believes something was persisted.
        if ($this->records !== null) {
            throw new LogicException('applyReorder() cannot write to a table fed by records(): an array source has no database column to persist a sequence to. Validate the claim with validateReorder() and persist it yourself, or feed the table with query().');
        }

        if (! $this->isReorderable() || $this->query === null || $orderedKeys === []) {
            return;
        }

        $column = (string) $this->reorderColumn;

        // Held in a local rather than read off $this inside the closure: the null
        // guard above cannot narrow a property across the closure boundary, and
        // re-reading it there would be a second read of something that must not
        // change mid-transaction anyway.
        $base = $this->query;

        DB::connection($base->getModel()->getConnectionName())->transaction(function () use ($base, $orderedKeys, $column): void {
            /** @var array<string, Model> $models */
            $models = [];

            foreach ($this->constrainToRowKeys(clone $base, $orderedKeys)->get() as $model) {
                $models[$this->resolveRowKey($model)] = $model;
            }

            // A key that vanished between the validation read and this one is a
            // concurrent delete, not a forged claim. It drops out of the permute
            // rather than failing the whole write, because the reader's remaining
            // rows still have a well defined order and refusing would leave them
            // with none.
            $present = array_values(array_filter(
                $orderedKeys,
                static fn (string $key): bool => isset($models[$key]),
            ));

            if ($present === []) {
                return;
            }

            $values = $this->heldSequenceValues($base, $models, $present, $column);

            sort($values);

            // A descending sequence means the row the reader dragged to the TOP
            // holds the largest value, so the sorted multiset is handed out from
            // the other end. Nothing else in the write knows about direction.
            if ($this->reorderDirection === 'desc') {
                $values = array_reverse($values);
            }

            foreach ($present as $index => $key) {
                $model = $models[$key];
                $next = $values[$index];

                // Only rows that actually move are written. A single drag inside a
                // page of twenty five touches the span it crossed, not the page.
                if ($this->sequenceValueOf($model, $column) === $next) {
                    continue;
                }

                if ($this->writesToPivot($column)) {
                    $this->pivotWriteQuery()->where((string) $this->reorderPivotKeyColumn, $key)->update([$column => $next]);

                    continue;
                }

                $this->constrainToRowKeys(clone $base, [$key])->update([$column => $next]);
            }
        });
    }

    /**
     * Whether this table's sequence lives on the pivot rather than on the model
     * the base query selects from. v5 asks the same question of the same list
     * at the same moment (`tables/src/Concerns/CanReorderRecords.php:29-32`).
     */
    private function writesToPivot(string $column): bool
    {
        return $this->reorderPivotQuery !== null && in_array($column, $this->reorderPivotColumns, true);
    }

    private function pivotWriteQuery(): QueryBuilder
    {
        /** @var Closure(): QueryBuilder $factory */
        $factory = $this->reorderPivotQuery;

        return $factory();
    }

    /**
     * The value a row currently holds in the sequence column.
     *
     * A pivot column is hydrated onto the pivot RELATION rather than onto the
     * model, and the aliased attribute it arrived as is unset once it lands
     * there (`RelationManager::pivotQuery()`), so reading it off the model
     * finds either nothing or — worse, and this is the shape the defect took —
     * the related table's own column of the same name, which made the whole
     * permute a silent no-op.
     */
    private function sequenceValueOf(Model $model, string $column): mixed
    {
        if (! $this->writesToPivot($column)) {
            return $model->getAttribute($column);
        }

        $pivot = $model->getRelation((string) $this->reorderPivotAccessor);

        return $pivot instanceof Model ? $pivot->getAttribute($column) : null;
    }

    /**
     * The sequence values the claimed rows hold, with nulls normalised.
     *
     * A column nobody has populated holds null everywhere, and a multiset of
     * nulls cannot express an order, so the first drag on such a table would
     * otherwise be a no-op. The nulls are filled from the table's CURRENT
     * MAXIMUM, in the claimed order, so they take fresh values above every row
     * that already had one and the reader's first drag lands exactly as dropped.
     *
     * @param  Builder<covariant Model>  $base
     * @param  array<string, Model>  $models
     * @param  list<string>  $present
     * @return list<int>
     */
    private function heldSequenceValues(Builder $base, array $models, array $present, string $column): array
    {
        $values = [];
        $nulls = [];

        foreach ($present as $index => $key) {
            $held = $this->sequenceValueOf($models[$key], $column);

            if ($held === null) {
                $nulls[] = $index;

                continue;
            }

            // A non-numeric value in a sequence column is not something to guess
            // at: it is normalised alongside the nulls rather than cast into a
            // number the author never wrote.
            if (! is_numeric($held)) {
                $nulls[] = $index;

                continue;
            }

            $values[$index] = (int) $held;
        }

        if ($nulls !== []) {
            // The maximum across the WHOLE base query, not just the claim, so a
            // normalised value cannot collide with a row the reader never saw.
            // On a pivot the base is a two-table join, so the maximum has to be
            // taken over the pivot query or it reads the RELATED table's column.
            $max = $this->writesToPivot($column)
                ? $this->pivotWriteQuery()->max($column)
                : (clone $base)->max($column);
            $next = is_numeric($max) ? (int) $max : 0;

            foreach ($nulls as $index) {
                $values[$index] = ++$next;
            }
        }

        ksort($values);

        return array_values($values);
    }

    /**
     * The order the table takes while the reorder mode is on: the sequence
     * column, at its declared direction, and nothing else.
     *
     * IT DOES NOT SUPPRESS THE `defaultKeySort` TIEBREAKER, and that is a
     * deliberate divergence recorded at D5. `applyOrder()` appends the key sort
     * behind whatever order it was handed, so returning this list puts the
     * sequence column first and leaves the tiebreaker behind it. v5's
     * `applySortingToTableQuery()` early-returns BEFORE its own tiebreaker
     * (`CanSortRecords.php:84-86`, v5.7.6), so rows tying on a duplicate or null
     * sequence list in an unstable order there, and a reader dragging inside that
     * tie sees rows jump.
     *
     * @return list<SortExpression>
     */
    private function reorderOrder(): array
    {
        $expression = SortExpression::column((string) $this->reorderColumn);

        return [$this->reorderDirection === 'desc' ? $expression->descending() : $expression->ascending()];
    }

    /**
     * Whether the reader has the reorder mode switched on, read from this table's
     * own slice of the query string (ADR-0037 T1).
     *
     * A URL-BOUND MODE, where v5 holds a component boolean. Oriel has no
     * component state to hold one in, and a mode in the URL is shareable and
     * survives the back button. v5 URL-binds it too, but only on the panel page,
     * through `#[Url(as: 'reordering')]` on `ListRecords` and
     * `ManageRelatedRecords`.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string.
     */
    private function isReordering(array $state): bool
    {
        if (! $this->isReorderable()) {
            return false;
        }

        $raw = $state['reordering'] ?? null;

        return $raw === '1' || $raw === 1 || $raw === true || $raw === 'true';
    }

    /**
     * The reorder props. `url` is what makes the mode reachable at all, so a
     * table that declared no endpoint emits nothing and the client draws no
     * toggle. `method` is minimized away at its `post` default like every other
     * verb on the wire.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string.
     * @return array<string, mixed>
     */
    private function reorderProps(array $state): array
    {
        if (! $this->isReorderable()) {
            return [];
        }

        $reorder = ['url' => (string) $this->reorderUrl];

        if ($this->reorderMethod !== 'post') {
            $reorder['method'] = $this->reorderMethod;
        }

        if ($this->isReordering($state)) {
            $reorder['active'] = true;
        }

        // The two icons ride the reorder block, and ONLY when an author changed
        // one. The renderer already draws v5's own default pair, so emitting
        // them unconditionally would add two keys to every reorderable table's
        // fixture to say what the renderer already knows — the same reasoning
        // that kept the extreme-links labels conditional (ADR-0071).
        //
        // The LABELS are not here: they are node-owned translatable defaults
        // (ADR-0014) and already have wire homes in the `translations` block, so
        // a custom label replaces the localized string in place.
        $idle = $this->reorderTrigger(false);
        $active = $this->reorderTrigger(true);

        if ($idle['iconChanged']) {
            $reorder['icon'] = $idle['icon'];
        }

        if ($active['iconChanged']) {
            $reorder['activeIcon'] = $active['icon'];
        }

        return ['reorder' => $reorder];
    }

    /**
     * Author errors, checked at serialization because the two setters may be
     * called in either order and only serialization sees both, which is the
     * `jsonPath()` / `records()` precedent.
     *
     * Half a declaration is refused rather than silently ignored. `reorderable()`
     * with no endpoint would draw a handle that can never persist anything, and
     * `reorderUsing()` with no column would post a claim the server has nowhere to
     * write. Both are the author saying something they did not finish saying.
     */
    private function assertReorderIsComplete(): void
    {
        if ($this->reorderColumn !== null && $this->reorderUrl === null) {
            throw new InvalidArgumentException('This table calls reorderable() but no reorderUsing(): Oriel routes nothing, so a reorder has nowhere to post and the handle could never persist anything. Declare the endpoint your application owns.');
        }

        if ($this->reorderUrl !== null && $this->reorderColumn === null) {
            throw new InvalidArgumentException('This table calls reorderUsing() but no reorderable(): there is no sequence column to write the new order to. Name one, as reorderable(\'position\').');
        }

    }
}
