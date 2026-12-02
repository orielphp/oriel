<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Components\Table;

/**
 * Resolves a selection envelope (`{mode: 'explicit', records}` or `{mode: 'all', deselected}`)
 * into keys. An explicit list is the client's claim, and `exists:` proves only that the rows are
 * real, not that they match the filters or had a checkbox; selectedKeys() holds both modes to the
 * same gates. Reads through `$request->input()`, so a bulk POST and a prefill GET both work; table
 * state is read from the query string separately, and no key collides.
 *
 * @phpstan-import-type ResolvedDataSource from Table
 */
trait ResolvesSelection
{
    /** @var array<string, array<string, mixed>|Model>|null the rows a records() closure's selection resolved, by key */
    private ?array $selectionRows = null;

    /**
     * Every selected `_key`, in both modes, gated by existence, search, filters and selectability.
     * All mode resolves through matchingKeys() (chunk over filteredQuery() for a large table).
     * Explicit mode is bounded by the claimed keys, in claimed order, deduplicated.
     *
     * @return list<string>
     */
    public function selectedKeys(Request $request): array
    {
        $withinFilters = $this->deselectsAllRecordsWhenFiltered();

        if ($this->dataSource !== null) {
            $tracking = $this->selectionMode($request) === 'all';

            return $this->withinSelectionCap($this->dataSourceSelectedKeys(
                $tracking ? [] : $this->envelopeKeys($request, 'records'),
                $tracking ? $this->envelopeKeys($request, 'deselected') : [],
                $tracking,
                $request,
            ));
        }

        if ($this->selectionMode($request) === 'all') {
            return $this->withinSelectionCap(array_values(array_diff(
                $withinFilters ? $this->matchingKeys($request) : $this->selectableKeys($request),
                $this->envelopeKeys($request, 'deselected'),
            )));
        }

        return $this->withinSelectionCap(
            $this->survivingKeys($this->envelopeKeys($request, 'records'), $request, $withinFilters),
        );
    }

    /**
     * The selection as v5's `$records`: the models of selectedKeys() through the table's own query,
     * with the loads, aggregates and sort its rows carry, or, for a table with no query (records()
     * or a data source), the selected rows themselves, as v5's `getSelectedTableRecords()` answers (`tables/src/Concerns/HasBulkActions.php:241-253`).
     *
     * @return Collection<int, array<string, mixed>|Model>|EloquentCollection<array-key, Model>
     */
    public function selectedRecords(Request $request): Collection
    {
        $keys = $this->selectedKeys($request);
        $query = $this->getQuery(isResolvingRecord: true);

        if ($query === null) {
            $rows = $this->selectionRows ?? $this->staticRowsByKey();

            $selected = [];

            foreach ($keys as $key) {
                if (isset($rows[$key])) {
                    $selected[] = $rows[$key];
                }
            }

            return new Collection($selected);
        }

        if ($keys === []) {
            return $query->getModel()->newCollection();
        }

        // As selectedQuery() and v5's getSelectedTableRecordsQuery(): the columns' loads and aggregates, then the table's sort.
        return $this->applyOrder(
            $this->eagerLoadColumnRelationships($this->applyColumnAggregates($this->constrainToRowKeys($query->clone(), $keys))),
            $this->resolveOrder($this->tableState($request)),
        )->get();
    }

    /**
     * The cap on the resolved list: refuses rather than truncating, as v5 does here, since
     * truncation would silently act on an arbitrary subset. The other site is filteredQuery().
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    private function withinSelectionCap(array $keys): array
    {
        $cap = $this->getMaxSelectableRecords();

        if ($cap !== null && count($keys) > $cap) {
            throw new LogicException(sprintf(
                'This selection resolves to %d records and the table caps it at %d (maxSelectableRecords). The client refuses the click that would exceed the cap, so a request that gets here bypassed it.',
                count($keys),
                $cap,
            ));
        }

        return $keys;
    }

    /**
     * matchingKeys() without the search and filter gates, for
     * deselectAllRecordsWhenFiltered(false), where the reader legitimately holds keys outside the
     * current filter, as in v5. Existence and selectability still gate.
     *
     * @return list<string>
     */
    private function selectableKeys(Request $request): array
    {
        if ($this->records !== null) {
            return $this->selectableRecordKeys();
        }

        if ($this->query === null) {
            return [];
        }

        $query = $this->requireTabbedQuery($request);

        if (! $this->checksIfRecordIsSelectable()) {
            return $this->pluckRowKeys($query);
        }

        $keys = [];

        foreach ($this->lazyByRowKey($query) as $model) {
            if (! $this->isRecordSelectable($model)) {
                continue;
            }

            $keys[] = $this->resolveRowKey($model);
        }

        return $keys;
    }

    /**
     * A records() array's rows by `_key`, keyed as selectableRecordKeys() keys them.
     *
     * @return array<string, array<string, mixed>>
     */
    private function staticRowsByKey(): array
    {
        $rows = [];

        foreach ($this->records ?? [] as $index => $record) {
            $rawKey = $record['_key'] ?? $index;
            $rows[is_scalar($rawKey) ? (string) $rawKey : (string) $index] = $record;
        }

        return $rows;
    }

    /**
     * The array-source twin.
     *
     * @return list<string>
     */
    private function selectableRecordKeys(): array
    {
        $keys = [];

        foreach ($this->records ?? [] as $index => $record) {
            if (! $this->isRecordSelectable($record)) {
                continue;
            }

            $rawKey = $record['_key'] ?? $index;
            $keys[] = is_scalar($rawKey) ? (string) $rawKey : (string) $index;
        }

        return $keys;
    }

    /**
     * Anything but `all` is explicit: a bad value defaults to the narrower set.
     *
     * @return 'all'|'explicit'
     */
    private function selectionMode(Request $request): string
    {
        return $request->string('mode')->toString() === 'all' ? 'all' : 'explicit';
    }

    /**
     * `input()` so a body and a query string both answer.
     *
     * @return list<string>
     */
    private function envelopeKeys(Request $request, string $key): array
    {
        $raw = $request->input($key, []);

        if (! is_array($raw)) {
            return [];
        }

        abort_if(count($raw) > self::MAX_CLAIMED_KEYS, 413);

        return array_values(array_map(
            static fn (mixed $value): string => is_scalar($value) ? (string) $value : '',
            $raw,
        ));
    }

    /**
     * Which keys still match, in order, through the same gates and the same
     * searchedAndFilteredQuery() path as the render, but bounded by the given keys.
     * `$withinFilters`: reconciliation always passes true (an action moving a record out of the
     * filter drops it); selectedKeys() passes the deselect flag.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    private function survivingKeys(array $keys, Request $request, bool $withinFilters = true): array
    {
        if ($keys === []) {
            return [];
        }

        $surviving = match (true) {
            $this->records !== null => array_intersect($keys, $this->selectableRecordKeys()),
            $this->dataSource !== null => $this->dataSourceSelectedKeys($keys, [], false, $request),
            default => $this->survivingQueryKeys($keys, $request, $withinFilters),
        };

        $lookup = array_flip($surviving);

        // Given order, deduplicated.
        $seen = [];

        return array_values(array_filter(
            $keys,
            static function (string $key) use ($lookup, &$seen): bool {
                if (! array_key_exists($key, $lookup) || array_key_exists($key, $seen)) {
                    return false;
                }

                $seen[$key] = true;

                return true;
            },
        ));
    }

    /**
     * A records() closure's selection, as in v5: through resolveSelectedRecordsUsing() when
     * declared, else against the current page re-run with the request's state. Selectability gates
     * either way.
     *
     * @param  list<string>  $keys
     * @param  list<string>  $deselected
     * @return list<string>
     */
    private function dataSourceSelectedKeys(array $keys, array $deselected, bool $tracking, Request $request): array
    {
        // A handler meets the same refusals as the page, before the closure runs.
        $this->assertClosureSourceIsServable();

        if ($this->resolveSelectedRecordsUsing !== null) {
            $records = $this->resolvedSelectionRows($this->evaluate($this->resolveSelectedRecordsUsing, [
                'keys' => $keys,
                'records' => $keys,
                'deselectedKeys' => $deselected,
                'deselectedRecords' => $deselected,
                'isTrackingDeselectedKeys' => $tracking,
                'isTrackingDeselectedRecords' => $tracking,
            ]));
        } else {
            // except() when tracking deselections, only() otherwise.
            $records = array_filter(
                $this->keyedDataSourceRows($this->dataSourceItems($this->resolveDataSource($request)['result'])),
                static fn (int|string $key): bool => ! $tracking || ! in_array((string) $key, $deselected, true),
                ARRAY_FILTER_USE_KEY,
            );
        }

        $this->selectionRows = $records;
        $selected = [];

        foreach ($records as $key => $record) {
            if ($this->isRecordSelectable($record)) {
                $selected[] = (string) $key;
            }
        }

        if ($tracking || $this->resolveSelectedRecordsUsing !== null) {
            return array_values(array_unique($selected));
        }

        return array_values(array_filter(array_unique($keys), static fn (string $key): bool => in_array($key, $selected, true)));
    }

    /**
     * Held to rows and keyed by the render's rule; a bad result is refused by name.
     *
     * @return array<string, array<string, mixed>|Model>
     */
    private function resolvedSelectionRows(mixed $resolved): array
    {
        $items = match (true) {
            $resolved instanceof Collection => $resolved->all(),
            is_array($resolved) => $resolved,
            default => null,
        };

        if ($items === null || array_filter($items, static fn (mixed $row): bool => ! is_array($row) && ! $row instanceof Model) !== []) {
            throw new InvalidArgumentException(sprintf(
                'The resolveSelectedRecordsUsing() callback of table "%s" returned %s. It returns the selected rows: an array or a Collection of arrays or Eloquent models.',
                $this->id,
                $items === null ? get_debug_type($resolved) : 'a list holding something that is not a row',
            ));
        }

        /** @var array<array-key, array<string, mixed>|Model> $items */
        return $this->keyedDataSourceRows($items);
    }

    /**
     * @param  list<string>  $keys
     * @return list<string>
     */
    private function survivingQueryKeys(array $keys, Request $request, bool $withinFilters = true): array
    {
        $query = $withinFilters
            ? $this->searchedAndFilteredQuery($request)
            : $this->tabbedQuery($request);

        if ($query === null) {
            return [];
        }

        // Row identity: with duplicates the survivors are pivot keys, so constrain the row key
        // column.
        $query = $this->constrainToRowKeys($query, $keys);

        if (! $this->checksIfRecordIsSelectable()) {
            return $this->pluckRowKeys($query);
        }

        $surviving = [];

        foreach ($this->lazyByRowKey($query) as $model) {
            if (! $this->isRecordSelectable($model)) {
                continue;
            }

            $surviving[] = $this->resolveRowKey($model);
        }

        return $surviving;
    }

    /** @return Builder<covariant Model>|null */
    abstract private function searchedAndFilteredQuery(Request $request, bool $isResolvingRecord = false): ?Builder;

    /** @return ResolvedDataSource */
    abstract private function resolveDataSource(Request $request): array;

    /**
     * @param  LengthAwarePaginator<array-key, mixed>|Paginator<array-key, mixed>|CursorPaginator<array-key, mixed>|Collection<array-key, mixed>  $result
     * @return array<array-key, array<string, mixed>|Model>
     */
    abstract private function dataSourceItems(LengthAwarePaginator|Paginator|CursorPaginator|Collection $result): array;

    /**
     * @param  array<array-key, array<string, mixed>|Model>  $items
     * @return array<string, array<string, mixed>|Model>
     */
    abstract private function keyedDataSourceRows(array $items): array;
}
