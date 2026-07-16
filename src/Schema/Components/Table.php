<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Table\Concerns\CanPaginateRecords;
use Oriel\Oriel\Schema\Components\Table\Concerns\CanSearchRecords;
use Oriel\Oriel\Schema\Components\Table\Concerns\CanSortRecords;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasColumns;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasEmptyState;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasFilters;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasQuery;
use Oriel\Oriel\Schema\Components\Table\Concerns\HasRecordActions;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/**
 * A table node (ADR-0011). It is a v1 leaf: it carries no children, slots, or
 * key, and it computes its props (columns, rows, sort, pagination, empty state)
 * at serialization time through resolveProps(), so a table serializes the same
 * whether it is the tree root or nested inside a container.
 *
 * Two data sources are supported. query() is dynamic: at serialization the
 * table reads the current request, applies the whitelisted sort and the
 * pagination bounds, and serializes a page of records. records() is static: it
 * serializes the given rows on a single page, which is what powers the fixtures
 * and any table whose data is already in hand.
 *
 * The serializer owns the security boundary (ADR-0011 D3): a row carries only
 * the declared column keys plus the reserved `_key`, sorting is confined to
 * columns marked sortable(), and the page and page size are bounded.
 *
 * The fluent configuration is composed from Filament-style capability concerns
 * (columns, filters, record actions, sorting, search, pagination, empty state,
 * and the data source). This class keeps the serialization spine that weaves
 * their output into the canonical node and owns the ADR-0011 D3 boundary.
 */
final class Table extends Component
{
    use CanPaginateRecords;
    use CanSearchRecords;
    use CanSortRecords;
    use HasColumns;
    use HasEmptyState;
    use HasFilters;
    use HasQuery;
    use HasRecordActions;

    private string $id = '';

    /**
     * The id is required. It is an optional parameter only to stay signature
     * compatible with the base make(), and a missing id fails fast.
     */
    public static function make(?string $id = null): static
    {
        if ($id === null || $id === '') {
            throw new InvalidArgumentException('A table requires a non-empty id.');
        }

        $table = self::instantiate();
        $table->id = $id;
        $table->configure();

        return $table;
    }

    protected function type(): string
    {
        return 'table';
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        if ($this->columns === []) {
            throw new InvalidArgumentException('A table requires at least one column.');
        }

        if ($this->defaultSortColumn !== null && ! $this->hasColumn($this->defaultSortColumn)) {
            throw new InvalidArgumentException(sprintf('The default sort column "%s" is not a declared column.', $this->defaultSortColumn));
        }

        $state = $this->records !== null
            ? $this->serializeRecords()
            : $this->serializeQuery(request());

        $props = [
            'id' => $this->id,
            'columns' => array_map(static fn (TextColumn $column): array => $column->toArray(), $this->columns),
        ];

        if ($this->hasSearchableColumn()) {
            $search = ['enabled' => true];

            if ($state['search'] !== null) {
                $search['value'] = $state['search'];
            }

            $props['search'] = $search;
        }

        if ($this->filters !== []) {
            $props['filters'] = array_map(
                function (SelectFilter $filter) use ($state): array {
                    $wire = $filter->toArray();

                    if (array_key_exists($filter->name(), $state['filters'])) {
                        $wire['value'] = $state['filters'][$filter->name()];
                    }

                    return $wire;
                },
                $this->filters,
            );
        }

        if ($this->recordActions !== []) {
            $props['recordActions'] = array_map(
                static fn (Action|ActionGroup $action): array => $action->toNode(),
                $this->recordActions,
            );
        }

        if ($state['rows'] !== []) {
            $props['rows'] = $state['rows'];
        }

        if ($state['sort'] !== null) {
            $props['sort'] = $state['sort'];
        }

        $props['pagination'] = $state['pagination'];

        // The empty state heading is a node owned translatable default
        // (ADR-0014): always present, the author's value when set and the
        // localized default otherwise. The optional description stays minimized.
        $props['emptyStateHeading'] = $this->emptyStateHeading ?? $this->chrome('tables.empty_heading');

        if ($this->emptyStateDescription !== null) {
            $props['emptyStateDescription'] = $this->emptyStateDescription;
        }

        $props['translations'] = $this->translations();

        return $props;
    }

    /**
     * The node owned chrome strings, resolved through trans() at serialization
     * and always present per active feature (ADR-0014). Only the strings a
     * feature actually renders are emitted: the per page label is the one a
     * plain table always shows, search rides a searchable column, the filter and
     * chip strings ride declared filters, the filtered empty copy rides either,
     * and the actions header rides record actions. The renderer keeps English
     * literals only as tolerance fallbacks for a missing key.
     *
     * @return array<string, string>
     */
    private function translations(): array
    {
        $translations = ['perPage' => $this->chrome('tables.per_page')];

        if ($this->hasSearchableColumn()) {
            $translations['search'] = $this->chrome('tables.search');
        }

        if ($this->filters !== []) {
            $translations['filters'] = $this->chrome('tables.filters');
            $translations['filterAny'] = $this->chrome('tables.filter_any');
            $translations['filtersReset'] = $this->chrome('tables.filters_reset');
            $translations['clearFilters'] = $this->chrome('tables.clear_filters');
            $translations['removeFilter'] = $this->chrome('tables.remove_filter');
        }

        if ($this->hasSearchableColumn() || $this->filters !== []) {
            $translations['filteredEmptyHeading'] = $this->chrome('tables.filtered_empty_heading');
            $translations['filteredEmptyDescription'] = $this->chrome('tables.filtered_empty_description');
            $translations['filteredEmptyReset'] = $this->chrome('tables.filtered_empty_reset');
        }

        if ($this->recordActions !== []) {
            $translations['actions'] = $this->chrome('tables.actions');
        }

        return $translations;
    }

    /**
     * The static source does not consult the request (ADR-0011 D2), so it never
     * carries a search value or an applied filter, which keeps a records based
     * table deterministic.
     *
     * @return array{rows: list<array<string, mixed>>, sort: array{column: string, direction: string}|null, pagination: array<string, mixed>, search: string|null, filters: array<string, string>}
     */
    private function serializeRecords(): array
    {
        $records = $this->records ?? [];

        $rows = [];

        foreach ($records as $index => $record) {
            $rows[] = $this->serializeRecordRow($record, $index);
        }

        $pagination = [
            'page' => 1,
            'perPage' => $this->defaultPerPage,
            'total' => count($records),
            'lastPage' => 1,
            'perPageOptions' => $this->perPageOptions,
        ];

        return [
            'rows' => $rows,
            'sort' => $this->defaultSortState(),
            'pagination' => $pagination,
            'search' => null,
            'filters' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    private function serializeRecordRow(array $record, int $index): array
    {
        $rawKey = $record['_key'] ?? $index;
        $row = ['_key' => is_scalar($rawKey) ? (string) $rawKey : (string) $index];

        foreach ($this->columns as $column) {
            $key = $column->key();
            $row[$key] = $column->format($record[$key] ?? null);
        }

        return $row;
    }

    /**
     * @return array{rows: list<array<string, mixed>>, sort: array{column: string, direction: string}|null, pagination: array<string, mixed>, search: string|null, filters: array<string, string>}
     */
    private function serializeQuery(Request $request): array
    {
        $query = $this->query;

        if ($query === null) {
            throw new InvalidArgumentException('A table needs a data source: call query() or records().');
        }

        $search = $this->resolveSearchTerm($request);
        $this->applySearch($query, $search);

        $filters = $this->resolveFilters($request);
        $this->applyFilters($query, $filters);

        $sort = $this->resolveSort($request);

        if ($sort !== null) {
            $query->orderBy($sort['column'], $sort['direction'] === 'desc' ? 'desc' : 'asc');
        }

        $perPage = $this->resolvePerPage($request);
        $page = max(1, $request->integer('page', 1));

        $paginator = $query->paginate(perPage: $perPage, pageName: 'page', page: $page);

        if ($page > $paginator->lastPage()) {
            $paginator = $query->paginate(perPage: $perPage, pageName: 'page', page: $paginator->lastPage());
        }

        $rows = array_values(array_map($this->serializeModelRow(...), $paginator->items()));

        $pagination = [
            'page' => $paginator->currentPage(),
            'perPage' => $perPage,
            'total' => $paginator->total(),
            'lastPage' => $paginator->lastPage(),
            'perPageOptions' => $this->perPageOptions,
        ];

        return [
            'rows' => $rows,
            'sort' => $sort,
            'pagination' => $pagination,
            'search' => $search,
            'filters' => $filters,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeModelRow(Model $model): array
    {
        $modelKey = $model->getKey();
        $row = ['_key' => is_scalar($modelKey) ? (string) $modelKey : ''];

        foreach ($this->columns as $column) {
            $key = $column->key();
            $row[$key] = $column->format($model->getAttribute($key));
        }

        return $row;
    }
}
