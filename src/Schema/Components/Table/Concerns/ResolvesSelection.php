<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use LogicException;

/**
 * Turning a request's selection envelope into keys (ADR-0050 D1).
 *
 * The envelope is the ADR-0019/0022 D5 shape, `{mode: 'explicit', records}` or
 * `{mode: 'all', deselected}`. Until now every application resolved it by hand,
 * and all three playground handlers wrote the same lines a slightly different
 * way:
 *
 *     $keys = $mode === 'all'
 *         ? array_diff($table->matchingKeys($request), $deselected)
 *         : $validated['records'];
 *
 * That last branch is the reason this concern exists rather than the recipe
 * staying in the docs. An explicit list arrives from the CLIENT, so it is a
 * CLAIM about what the reader selected, not an authority on it, and validating
 * it with `exists:` proves only that the rows are real. It does not prove they
 * match the current search and filters, and it does not prove the reader had a
 * checkbox to tick for them, which is precisely the ADR-0040 S2 selectability
 * guarantee `matchingKeys()` was given for the all-mode branch. So the two
 * modes were resolved to different standards, and the weaker one was the one an
 * author reached for first. `selectedKeys()` holds both to the all-mode
 * standard.
 *
 * It reads through `$request->input()`, so the same call answers a bulk POST,
 * whose envelope is in the body, and the ADR-0050 prefill GET, whose envelope
 * is in the query string. The table's own state (`search`, `sort`, `filter`,
 * `page`) is read separately through `tableState()`, which consults the query
 * string only, and none of its keys collides with the envelope's three.
 *
 * The key-level machinery lives here rather than in ReconcilesSelection because
 * both need it and neither owns it: reconciliation asks "which of these
 * survived", and this asks "which are selected", over the same three gates.
 */
trait ResolvesSelection
{
    /**
     * The reserved `_key` of every currently selected record, in both selection
     * modes, gated by existence, the search, the filters, and the ADR-0040 S2
     * selectability predicate.
     *
     * In `all` mode the selection is everything matching minus the except-list,
     * so it resolves through `matchingKeys()` and is as large as the matching
     * set; use it for a modest table and chunk over `filteredQuery()` for a
     * large one, exactly as `matchingKeys()`' own note says.
     *
     * In `explicit` mode it is BOUNDED by the claimed list, because the answer
     * cannot contain a key the client did not send. It therefore resolves
     * through the same bounded path reconciliation uses rather than through
     * `matchingKeys()`, which would resolve the whole matching set to answer a
     * question about a handful of keys. Claimed order is preserved and
     * duplicates are dropped, so a test can read the result rather than sort it.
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
     * The first of the cap's TWO server-side enforcement sites (ADR-0071's
     * `maxSelectableRecords()`, built by that record's amendment). This is the
     * resolved-list path, so it refuses rather than truncating, which is v5's own
     * choice on its equivalent path (`Concerns/HasBulkActions.php:263-265`,
     * v5.7.6, a `LogicException` naming both counts).
     *
     * TRUNCATING HERE WOULD BE WORSE THAN REFUSING, and that is why the
     * divergence on the OTHER site does not extend to this one: a truncated list
     * silently acts on an arbitrary subset of the reader's selection, chosen by
     * key order, and reports success. The second site is `filteredQuery()`.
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
     * matchingKeys() without the search and filter gates, for a table that
     * declared `deselectAllRecordsWhenFiltered(false)`.
     *
     * That flag is what makes this branch necessary rather than a nicety. It
     * tells the CLIENT to keep its selection across a query-state change, so on
     * such a table the reader legitimately holds keys that fall outside the
     * current filter, and re-gating them here would resolve three keys for a
     * banner honestly reporting forty. Which is exactly v5's own reading: its
     * selected-records query applies `filterTableQuery()` only
     * `if ($table->shouldDeselectAllRecordsWhenFiltered())`
     * (`tables/src/Concerns/HasBulkActions.php:323-325`, the flag defaulting to
     * true at `Table/Concerns/HasFilters.php:42`, both verified at v5.7.5).
     *
     * Existence and the ADR-0040 S2 selectability predicate still gate, in both
     * readings. Those are not query state the reader can change, so keeping them
     * cannot contradict the flag, and v5 keeps selectability here too
     * (`HasBulkActions.php:288-292`, applied after hydration in both branches).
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

        $query = clone $this->query;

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
     * The array-source twin of selectableKeys(), kept symmetric with the query
     * path exactly as ADR-0022 D2 kept the two matchers symmetric.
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
     * Anything that is not the literal `all` is explicit, so a missing or
     * malformed mode resolves the narrower set rather than the wider one. That
     * direction is deliberate: a client-supplied value that cannot be
     * whitelisted defaults to the least authority, the same reading
     * `tableState()` gives a malformed query string.
     *
     * @return 'all'|'explicit'
     */
    private function selectionMode(Request $request): string
    {
        return $request->string('mode')->toString() === 'all' ? 'all' : 'explicit';
    }

    /**
     * One side of the envelope, read as a list of strings. `input()` rather than
     * `query()` or `post()`, so the bulk POST's body and the prefill GET's query
     * string answer through one call.
     *
     * @return list<string>
     */
    private function envelopeKeys(Request $request, string $key): array
    {
        $raw = $request->input($key, []);

        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_map(
            static fn (mixed $value): string => is_scalar($value) ? (string) $value : '',
            $raw,
        ));
    }

    /**
     * Which of `$keys` still matches, in the order they were given.
     *
     * NOT a fork of matchingKeys(). It applies the identical three gates and
     * reaches the query through searchedAndFilteredQuery(), the same internal
     * path serializeQuery() renders through, so resolution and render cannot
     * disagree. What differs is the SCOPE: matchingKeys() answers "every key
     * that matches", which on a large table is the whole matching set, and this
     * question is bounded by the given keys, which are by definition few enough
     * to have fitted in a request. The predicate branch loads models for the
     * same reason matchingKeys() does, since a PHP closure is not SQL, but it
     * now loads at most as many as were sent.
     *
     * `$withinFilters` chooses which set the keys are held against.
     * Reconciliation always passes true, because ADR-0026 amendment 2's whole
     * point is that an action moving a record OUT of the current filter should
     * drop it. `selectedKeys()` passes the `deselectAllRecordsWhenFiltered()`
     * flag instead, for the reason selectableKeys() records.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    private function survivingKeys(array $keys, Request $request, bool $withinFilters = true): array
    {
        if ($keys === []) {
            return [];
        }

        $held = $withinFilters
            ? fn (): array => $this->matchingRecordKeys($request)
            : fn (): array => $this->selectableRecordKeys();

        $surviving = match (true) {
            $this->records !== null => array_intersect($keys, $held()),
            $this->dataSource !== null => $this->dataSourceSelectedKeys($keys, [], false, $request),
            default => $this->survivingQueryKeys($keys, $request, $withinFilters),
        };

        $lookup = array_flip($surviving);

        // Given order, deduplicated: the client holds a set, and a stable order
        // is what lets a test read the result rather than sort it first.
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
     * A records() closure's selection (ADR-0100 D3), resolved as v5 resolves it
     * (`tables/src/Concerns/HasBulkActions.php:241-260`, v5.8.4): through
     * `resolveSelectedRecordsUsing()` when the author declared one, which is how
     * a selection spans pages, and otherwise against the page the reader is on,
     * re-run with the request's own state. Selectability gates either way, in
     * the order given, as the other sources do.
     *
     * @param  list<string>  $keys
     * @param  list<string>  $deselected
     * @return list<string>
     */
    private function dataSourceSelectedKeys(array $keys, array $deselected, bool $tracking, Request $request): array
    {
        // A handler is held to the same refusals as the page, before the closure
        // runs: a table the build refuses must not answer a bulk request either
        // (found by the refuter, which resolved a crafted all-mode envelope on a
        // table that never offered select-all).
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
            // v5's `except()` when tracking deselections and `only()` otherwise;
            // the explicit half is the claimed-order filter below.
            $records = array_filter(
                $this->keyedDataSourceRows($this->dataSourceItems($this->resolveDataSource($request)['result'])),
                static fn (int|string $key): bool => ! $tracking || ! in_array((string) $key, $deselected, true),
                ARRAY_FILTER_USE_KEY,
            );
        }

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
     * What `resolveSelectedRecordsUsing()` returned, held to rows and keyed by
     * the one rule the render uses. Refused by name, where it was first worded as
     * a pager error blaming the records() closure (found by the refuter).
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
            : ($this->query === null ? null : clone $this->query);

        if ($query === null) {
            return [];
        }

        // Row identity, not model identity (ADR-0047 D4): with duplicates
        // allowed the surviving keys are pivot keys, so the constraint has to
        // be the row key column too, or whereKey would compare a pivot key
        // against the related model's key and resolve nothing.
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
}
