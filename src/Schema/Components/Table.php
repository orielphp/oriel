<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;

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

        $table = parent::make();
        $table->id = $id;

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

        [$rows, $sort, $pagination, $searchValue] = $this->records !== null
            ? $this->serializeRecords()
            : $this->serializeQuery(request());

        $props = [
            'id' => $this->id,
            'columns' => array_map(static fn (TextColumn $column): array => $column->toArray(), $this->columns),
        ];

        if ($this->hasSearchableColumn()) {
            $search = ['enabled' => true];

            if ($searchValue !== null) {
                $search['value'] = $searchValue;
            }

            $props['search'] = $search;
        }

        if ($rows !== []) {
            $props['rows'] = $rows;
        }

        if ($sort !== null) {
            $props['sort'] = $sort;
        }

        $props['pagination'] = $pagination;

        if ($this->emptyStateHeading !== null) {
            $props['emptyStateHeading'] = $this->emptyStateHeading;
        }

        if ($this->emptyStateDescription !== null) {
            $props['emptyStateDescription'] = $this->emptyStateDescription;
        }

        return $props;
    }

    /**
     * The static source does not consult the request (ADR-0011 D2), so it never
     * carries a search value, which keeps a records based table deterministic.
     *
     * @return array{0: list<array<string, mixed>>, 1: array{column: string, direction: string}|null, 2: array<string, mixed>, 3: string|null}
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

        return [$rows, $this->defaultSortState(), $pagination, null];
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
     * @return array{0: list<array<string, mixed>>, 1: array{column: string, direction: string}|null, 2: array<string, mixed>, 3: string|null}
     */
    private function serializeQuery(Request $request): array
    {
        $query = $this->query;

        if ($query === null) {
            throw new InvalidArgumentException('A table needs a data source: call query() or records().');
        }

        $search = $this->resolveSearchTerm($request);
        $this->applySearch($query, $search);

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

        return [$rows, $sort, $pagination, $search];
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
}
