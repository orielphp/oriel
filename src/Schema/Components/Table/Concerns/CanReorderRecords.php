<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Effects\Effect;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Configurations\ReorderTrigger;
use Oriel\Oriel\Schema\Support\SortExpression;
use Oriel\Oriel\Schema\Support\WriteResponse;

/**
 * Record reordering, and the boundary an app's reorder handler calls before writing. reorderable()
 * names the sequence column, a condition and the direction, in v5's order; reorderUsing() names
 * where to post. The app owns the route and its authorization, since Oriel does not own the write.
 *
 * The write permutes the values the claimed rows already hold rather than renumbering 1..N, so a
 * reorder under a filter, a search or across pages leaves unseen rows' positions intact.
 */
trait CanReorderRecords
{
    private ?string $reorderColumn = null;

    private string|Closure|null $reorderDirection = null;

    private bool|Closure $reorderCondition = true;

    private ?string $reorderUrl = null;

    /** @var (Closure(): QueryBuilder)|null */
    private ?Closure $reorderPivotQuery = null;

    private ?string $reorderPivotAccessor = null;

    private ?string $reorderPivotKeyColumn = null;

    /** @var list<string> */
    private array $reorderPivotColumns = [];

    private string $reorderMethod = 'post';

    private ?Closure $modifyReorderTriggerUsing = null;

    /** v5's pair, idle and reordering, in the lucide registry's names. */
    private const string REORDER_ICON = 'arrow-up-down';

    private const string REORDER_DONE_ICON = 'check';

    /**
     * Positional order, as in v5: the sequence column, whether the reorder is on, then the
     * direction. The column reaches SQL as an identifier, so it is validated. A Closure condition
     * or direction resolves at serialization and at each request that reads the reorder.
     */
    public function reorderable(string $column, bool|Closure|string $condition = true, string|Closure|null $direction = null): static
    {
        if (is_string($condition)) {
            throw new InvalidArgumentException(sprintf(
                'The second argument of reorderable() is the condition, as in v5, and "%s" is not one. The direction is the third: reorderable(\'%s\', direction: \'%s\').',
                $condition,
                $column,
                $condition,
            ));
        }

        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'The reorder column "%s" is not a plain identifier. A sequence column reaches the database by name, so it may hold letters, digits and underscores only.',
                $column,
            ));
        }

        if (is_string($direction)) {
            self::normalizeReorderDirection($direction);
        }

        $this->reorderColumn = $column;
        $this->reorderCondition = $condition;
        $this->reorderDirection = $direction;

        return $this;
    }

    /** @return 'asc'|'desc' */
    private function resolvedReorderDirection(): string
    {
        $direction = $this->evaluate($this->reorderDirection);

        return is_string($direction) ? self::normalizeReorderDirection($direction) : 'asc';
    }

    /** @return 'asc'|'desc' */
    private static function normalizeReorderDirection(string $direction): string
    {
        $normalized = strtolower($direction);

        if ($normalized !== 'asc' && $normalized !== 'desc') {
            throw new InvalidArgumentException(sprintf('The reorder direction "%s" is not one of asc, desc.', $direction));
        }

        return $normalized;
    }

    /**
     * Marks the rows as pivot rows, so a pivot-owned sequence column is written to the pivot. Four
     * facts rather than a relation handle, so the table stays model-agnostic; the relation manager
     * is the only caller. The column list is pushed rather than a verdict, since the reorder
     * column is named later, as v5 does.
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

    /**
     * Takes the reorder away whole: nothing draws the toggle, and a claim a controller hands to
     * validateReorder() is refused. A read only relation manager calls it after the author's
     * table(), which is where the author declared the reorder.
     */
    public function withoutReorder(): static
    {
        $this->reorderUrl = null;

        return $this;
    }

    public function reorderUsing(string $url, string $method = 'post'): static
    {
        $this->reorderUrl = $url;
        $this->reorderMethod = strtolower($method);

        return $this;
    }

    /**
     * v5's name and closure arguments, called once per state with that state's default. The
     * carrier is a ReorderTrigger, not an Action: the toggle is renderer chrome, and only its label
     * and icon exist to change.
     */
    public function reorderRecordsTriggerAction(?Closure $callback): static
    {
        $this->modifyReorderTriggerUsing = $callback;

        return $this;
    }

    /**
     * The localized label and default icon, with the author's closure applied.
     *
     * @return array{label: string, icon: string, iconChanged: bool}
     */
    private function reorderTrigger(bool $isReordering): array
    {
        $default = ReorderTrigger::make(
            $this->chrome($isReordering ? 'tables.reorder_records_done' : 'tables.reorder_records'),
            $isReordering ? self::REORDER_DONE_ICON : self::REORDER_ICON,
        );

        // Read before evaluating: the closure mutates and returns the same object.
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

    private function reorderTriggerLabel(bool $isReordering): string
    {
        return $this->reorderTrigger($isReordering)['label'];
    }

    public function isReorderable(): bool
    {
        return $this->reorderColumn !== null && $this->reorderUrl !== null && (bool) $this->evaluate($this->reorderCondition);
    }

    public function getReorderColumn(): ?string
    {
        return $this->reorderColumn;
    }

    /**
     * Validates a reorder claim and returns the keys to write, the twin of validateEdit(); a
     * ValidationException gives the standard 422. It refuses whole: an empty list, a duplicate or
     * an out-of-scope key rejects everything. Scope is the filtered query the reader saw (the
     * request carries the table's query string).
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

        abort_if(count($claimed) > self::MAX_CLAIMED_KEYS, 413);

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
     * The whole server side of a reorder, and the one answer to it, the twin of respondToEdit():
     * validateReorder(), the write, then the response. A success is 200 with an empty object and
     * the inline `oriel` bag for `$with`; a ValidationException is 422 with `message`, `errors`
     * under `keys` and a danger toast; an AuthorizationException is 403 with `message` and a toast;
     * anything else propagates as a 500, whose body no client shows. The write defaults to
     * applyReorder(); a closure replaces it and may ask for `$keys`. Authorize inside the closure
     * or before calling.
     *
     * @param  list<Notification|Effect>  $with
     */
    public function respondToReorder(Request $request, ?Closure $write = null, array $with = []): JsonResponse
    {
        try {
            $keys = $this->validateReorder($request);

            if ($write !== null) {
                $this->evaluate($write, ['keys' => $keys]);
            } else {
                $this->applyReorder($keys);
            }
        } catch (ValidationException $exception) {
            return WriteResponse::invalid($exception, __('oriel::tables.write_reorder_rejected_title'), __('oriel::tables.write_reorder_rejected_body'));
        } catch (AuthorizationException $exception) {
            return WriteResponse::forbidden($exception);
        }

        return WriteResponse::accepted([], $with);
    }

    /**
     * A COUNT over the scoped builder on the query path; matchingKeys() in memory on the array
     * path.
     *
     * @param  list<string>  $keys
     */
    private function everyKeyIsInScope(Request $request, array $keys): bool
    {
        if ($this->records !== null) {
            $matching = $this->selectableRecordKeys();

            return array_diff($keys, $matching) === [];
        }

        $query = $this->searchedAndFilteredQuery($request);

        if ($query === null) {
            return false;
        }

        return $this->constrainToRowKeys(clone $query, $keys)->count() === count($keys);
    }

    /**
     * The permute write. Pass only what validateReorder() returned. In one transaction: re-read
     * the claimed values, fill nulls from the current maximum, sort, and reassign in claimed
     * order. Unseen rows are never touched. Last write wins. Keys are bound, never escaped into
     * SQL. One update per row that actually changes.
     *
     * @param  list<string>  $orderedKeys
     */
    public function applyReorder(array $orderedKeys): void
    {
        // An array source can be validated but not written: it has no column or connection.
        if ($this->records !== null) {
            throw new LogicException('applyReorder() cannot write to a table fed by records(): an array source has no database column to persist a sequence to. Validate the claim with validateReorder() and persist it yourself, or feed the table with query().');
        }

        if (! $this->isReorderable() || $this->query === null || $orderedKeys === []) {
            return;
        }

        $column = (string) $this->reorderColumn;

        // A local: the null guard cannot narrow a property across the closure.
        $base = $this->requireScopedQuery();

        DB::connection($base->getModel()->getConnectionName())->transaction(function () use ($base, $orderedKeys, $column): void {
            /** @var array<string, Model> $models */
            $models = [];

            foreach ($this->constrainToRowKeys(clone $base, $orderedKeys)->get() as $model) {
                $models[$this->resolveRowKey($model)] = $model;
            }

            // A key gone since validation is a concurrent delete: it drops out rather than failing
            // the rest.
            $present = array_values(array_filter(
                $orderedKeys,
                static fn (string $key): bool => isset($models[$key]),
            ));

            if ($present === []) {
                return;
            }

            $values = $this->heldSequenceValues($base, $models, $present, $column);

            sort($values);

            // Descending: the top row holds the largest value.
            if ($this->resolvedReorderDirection() === 'desc') {
                $values = array_reverse($values);
            }

            foreach ($present as $index => $key) {
                $model = $models[$key];
                $next = $values[$index];

                // Only rows that move are written.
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

    /** v5 asks the same of the same list. */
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
     * A pivot column lands on the pivot relation, and its alias is unset
     * (RelationManager::pivotQuery()), so reading the model finds nothing or the related table's
     * same-named column.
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
     * Nulls cannot express an order, so they are filled from the current maximum in claimed order,
     * and a first drag lands as dropped.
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

            // A non-numeric value is normalised with the nulls rather than cast.
            if (! is_numeric($held)) {
                $nulls[] = $index;

                continue;
            }

            $values[$index] = (int) $held;
        }

        if ($nulls !== []) {
            // The maximum across the whole base query, so it cannot collide with an unseen row; on
            // a pivot, over the pivot query.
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
     * The sequence column at its direction. The key tiebreaker still follows, so tied rows stay
     * stable while dragging.
     *
     * @return list<SortExpression>
     */
    private function reorderOrder(): array
    {
        $expression = SortExpression::column((string) $this->reorderColumn);

        return [$this->resolvedReorderDirection() === 'desc' ? $expression->descending() : $expression->ascending()];
    }

    /**
     * URL-bound, so shareable and back-button safe.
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
     * Without a url the client draws no toggle; `method` is omitted at `post`.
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

        // Icons travel only when an author changed one (the renderer draws the default pair);
        // labels ride `translations`.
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
     * Checked at serialization, since the setters come in either order. Half a declaration is
     * refused: a handle that cannot persist, or a claim with nowhere to write.
     */
    private function assertReorderIsComplete(): void
    {
        if (! (bool) $this->evaluate($this->reorderCondition)) {
            return;
        }

        if ($this->reorderColumn !== null && $this->reorderUrl === null) {
            throw new InvalidArgumentException('This table calls reorderable() but no reorderUsing(): Oriel routes nothing, so a reorder has nowhere to post and the handle could never persist anything. Declare the endpoint your application owns.');
        }

        if ($this->reorderUrl !== null && $this->reorderColumn === null) {
            throw new InvalidArgumentException('This table calls reorderUsing() but no reorderable(): there is no sequence column to write the new order to. Name one, as reorderable(\'position\').');
        }

    }
}
