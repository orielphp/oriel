<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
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
 */
final class Table extends Component
{
    private string $id = '';

    /** @var list<TextColumn> */
    private array $columns = [];

    /** @var list<SelectFilter> */
    private array $filters = [];

    /** @var list<Action|ActionGroup> */
    private array $recordActions = [];

    /** @var Builder<covariant Model>|null */
    private ?Builder $query = null;

    /** @var list<array<string, mixed>>|null */
    private ?array $records = null;

    private ?string $defaultSortColumn = null;

    private string $defaultSortDirection = 'asc';

    /** @var list<int> */
    private array $perPageOptions = [10, 25, 50];

    private int $defaultPerPage = 10;

    private ?string $emptyStateHeading = null;

    private ?string $emptyStateDescription = null;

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

    /**
     * @param  array<TextColumn>  $columns
     */
    public function columns(array $columns): static
    {
        $this->columns = array_values($columns);

        return $this;
    }

    /**
     * The declarative filter vocabulary (ADR-0012 D3). Each filter is applied as
     * strict equality on a real column, and only a declared filter key with a
     * declared option value is ever applied.
     *
     * @param  array<SelectFilter>  $filters
     */
    public function filters(array $filters): static
    {
        $this->filters = array_values($filters);

        return $this;
    }

    /**
     * The per row actions (ADR-0012 D4), following Filament's v4 recordActions
     * name. Each entry is an ordinary ADR-0008 Action or an ADR-0015 ActionGroup
     * defined once for the table; a url() or action() may carry the {key}
     * placeholder, which the renderer substitutes for each row's key. Only {key}
     * is allowed, so any other placeholder is rejected here at construction
     * rather than left to produce a broken link at render, and the check recurses
     * through a group's children so a grouped action is validated identically.
     *
     * @param  array<Action|ActionGroup>  $actions
     */
    public function recordActions(array $actions): static
    {
        foreach ($actions as $action) {
            $this->assertOnlyKeyPlaceholder($action);
        }

        $this->recordActions = array_values($actions);

        return $this;
    }

    /**
     * The dynamic data source. Mutually exclusive with records(). It accepts a
     * builder for any model, since the table reads only declared column
     * attributes and never depends on the concrete model.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public function query(Builder $query): static
    {
        if ($this->records !== null) {
            throw new InvalidArgumentException('A table takes either query() or records(), never both.');
        }

        $this->query = $query;

        return $this;
    }

    /**
     * The static data source. Each row is an associative array of column data,
     * optionally carrying a "_key" row key (its list position is used
     * otherwise). Mutually exclusive with query().
     *
     * @param  array<array<string, mixed>>  $records
     */
    public function records(array $records): static
    {
        if ($this->query !== null) {
            throw new InvalidArgumentException('A table takes either query() or records(), never both.');
        }

        $this->records = array_values($records);

        return $this;
    }

    /**
     * The initial order used when the request carries no sort. The direction is
     * validated to asc or desc at build time.
     */
    public function defaultSort(string $column, string $direction = 'asc'): static
    {
        $normalized = strtolower($direction);

        if (! in_array($normalized, ['asc', 'desc'], true)) {
            throw new InvalidArgumentException(sprintf('The sort direction "%s" must be "asc" or "desc".', $direction));
        }

        $this->defaultSortColumn = $column;
        $this->defaultSortDirection = $normalized;

        return $this;
    }

    /**
     * @param  array<int>  $options
     */
    public function perPageOptions(array $options): static
    {
        $this->perPageOptions = array_values($options);

        return $this;
    }

    public function defaultPerPage(int $perPage): static
    {
        $this->defaultPerPage = $perPage;

        return $this;
    }

    public function emptyStateHeading(string $heading): static
    {
        $this->emptyStateHeading = $heading;

        return $this;
    }

    public function emptyStateDescription(string $description): static
    {
        $this->emptyStateDescription = $description;

        return $this;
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
        $props['emptyStateHeading'] = $this->emptyStateHeading ?? (string) trans('oriel::tables.empty_heading');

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
        $translations = ['perPage' => (string) trans('oriel::tables.per_page')];

        if ($this->hasSearchableColumn()) {
            $translations['search'] = (string) trans('oriel::tables.search');
        }

        if ($this->filters !== []) {
            $translations['filters'] = (string) trans('oriel::tables.filters');
            $translations['filterAny'] = (string) trans('oriel::tables.filter_any');
            $translations['filtersReset'] = (string) trans('oriel::tables.filters_reset');
            $translations['clearFilters'] = (string) trans('oriel::tables.clear_filters');
            $translations['removeFilter'] = (string) trans('oriel::tables.remove_filter');
        }

        if ($this->hasSearchableColumn() || $this->filters !== []) {
            $translations['filteredEmptyHeading'] = (string) trans('oriel::tables.filtered_empty_heading');
            $translations['filteredEmptyDescription'] = (string) trans('oriel::tables.filtered_empty_description');
            $translations['filteredEmptyReset'] = (string) trans('oriel::tables.filtered_empty_reset');
        }

        if ($this->recordActions !== []) {
            $translations['actions'] = (string) trans('oriel::tables.actions');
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
        $row = ['_key' => (string) ($record['_key'] ?? $index)];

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
            $query->orderBy($sort['column'], $sort['direction']);
        }

        $perPage = $this->resolvePerPage($request);
        $page = max(1, $request->integer('page', 1));

        $paginator = $query->paginate(perPage: $perPage, pageName: 'page', page: $page);

        if ($page > $paginator->lastPage()) {
            $paginator = $query->paginate(perPage: $perPage, pageName: 'page', page: $paginator->lastPage());
        }

        $rows = array_map($this->serializeModelRow(...), $paginator->items());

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
        $row = ['_key' => (string) $model->getKey()];

        foreach ($this->columns as $column) {
            $key = $column->key();
            $row[$key] = $column->format($model->getAttribute($key));
        }

        return $row;
    }

    /**
     * Resolves the effective sort. A request sort naming a whitelisted
     * (sortable) column wins; a request sort naming any other column is ignored
     * and the default order applies, per ADR-0011 D3.
     *
     * @return array{column: string, direction: string}|null
     */
    private function resolveSort(Request $request): ?array
    {
        $param = $request->query('sort');

        if (is_string($param) && $param !== '') {
            $first = explode(',', $param)[0];
            $descending = str_starts_with($first, '-');
            $column = ltrim($first, '-');

            if ($this->isSortableColumn($column)) {
                return ['column' => $column, 'direction' => $descending ? 'desc' : 'asc'];
            }
        }

        return $this->defaultSortState();
    }

    /**
     * @return array{column: string, direction: string}|null
     */
    private function defaultSortState(): ?array
    {
        return $this->defaultSortColumn !== null
            ? ['column' => $this->defaultSortColumn, 'direction' => $this->defaultSortDirection]
            : null;
    }

    /**
     * The page size, taken from the request only when it is one of the declared
     * per page options, and clamped to the default otherwise (ADR-0011 D3).
     */
    private function resolvePerPage(Request $request): int
    {
        $requested = $request->integer('per_page');

        return in_array($requested, $this->perPageOptions, true) ? $requested : $this->defaultPerPage;
    }

    private function isSortableColumn(string $key): bool
    {
        foreach ($this->columns as $column) {
            if ($column->key() === $key && $column->isSortable()) {
                return true;
            }
        }

        return false;
    }

    private function hasColumn(string $key): bool
    {
        foreach ($this->columns as $column) {
            if ($column->key() === $key) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the table offers a global search, which is derived: the search
     * input exists when at least one column is marked searchable(), following
     * Filament, with no separate enabling switch (ADR-0012 D2).
     */
    private function hasSearchableColumn(): bool
    {
        foreach ($this->columns as $column) {
            if ($column->isSearchable()) {
                return true;
            }
        }

        return false;
    }

    /**
     * The trimmed search term from the request, or null when it is absent or
     * blank. Only query() reaches this; records() never consults the request.
     */
    private function resolveSearchTerm(Request $request): ?string
    {
        $param = $request->query('search');

        if (! is_string($param)) {
            return null;
        }

        $trimmed = trim($param);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * Applies the global search as a grouped OR of partial matches, but only
     * across columns marked searchable() (ADR-0012 D2 and D3). A column that is
     * not searchable is never consulted, which is the search side of the
     * serializer whitelist. The group keeps the OR from leaking past any sort or
     * pagination scope already on the builder.
     *
     * @param  Builder<covariant Model>  $query
     */
    private function applySearch(Builder $query, ?string $term): void
    {
        if ($term === null) {
            return;
        }

        $columns = $this->searchableColumnKeys();

        if ($columns === []) {
            return;
        }

        $query->where(function (Builder $builder) use ($columns, $term): void {
            foreach ($columns as $column) {
                $builder->orWhere($column, 'like', '%'.$term.'%');
            }
        });
    }

    /**
     * @return list<string>
     */
    private function searchableColumnKeys(): array
    {
        $keys = [];

        foreach ($this->columns as $column) {
            if ($column->isSearchable()) {
                $keys[] = $column->key();
            }
        }

        return $keys;
    }

    /**
     * The applied filter values, keyed by filter name. A `filter[key]` parameter
     * is honored only when the key names a declared filter and the value is one
     * of that filter's declared options (ADR-0012 D3): both whitelists live
     * here, and anything else is dropped rather than passed to the query.
     *
     * @return array<string, string>
     */
    private function resolveFilters(Request $request): array
    {
        $raw = $request->query('filter');

        if (! is_array($raw)) {
            return [];
        }

        $applied = [];

        foreach ($this->filters as $filter) {
            $value = $raw[$filter->name()] ?? null;

            if (is_string($value) && $filter->hasOption($value)) {
                $applied[$filter->name()] = $value;
            }
        }

        return $applied;
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @param  array<string, string>  $applied
     */
    private function applyFilters(Builder $query, array $applied): void
    {
        foreach ($this->filters as $filter) {
            if (array_key_exists($filter->name(), $applied)) {
                $query->where($filter->column(), $applied[$filter->name()]);
            }
        }
    }

    /**
     * Rejects a row action whose url or action carries any placeholder other
     * than {key} (ADR-0012 D4). The placeholder vocabulary is fixed to the
     * reserved row key, so an unknown placeholder is a construction time error.
     */
    private function assertOnlyKeyPlaceholder(Action|ActionGroup $action): void
    {
        $this->assertNodeUsesOnlyKeyPlaceholder($action->toNode());
    }

    /**
     * Walks a serialized action or group node, rejecting any placeholder other
     * than {key} in a url or action. A group carries its actions in children, so
     * the walk descends into children to reach a grouped or sectioned action,
     * validating it identically to a flat one (ADR-0015 D5).
     *
     * @param  array<string, mixed>  $node
     */
    private function assertNodeUsesOnlyKeyPlaceholder(array $node): void
    {
        /** @var array<string, mixed> $props */
        $props = $node['props'] ?? [];

        foreach (['url', 'action'] as $key) {
            $value = $props[$key] ?? null;

            if (! is_string($value)) {
                continue;
            }

            preg_match_all('/\{(\w+)\}/', $value, $matches);

            foreach ($matches[1] as $token) {
                if ($token !== 'key') {
                    throw new InvalidArgumentException(sprintf(
                        'A row action may only use the {key} placeholder, but "%s" uses {%s}.',
                        $value,
                        $token,
                    ));
                }
            }
        }

        /** @var list<array<string, mixed>> $children */
        $children = $node['children'] ?? [];

        foreach ($children as $child) {
            $this->assertNodeUsesOnlyKeyPlaceholder($child);
        }
    }
}
