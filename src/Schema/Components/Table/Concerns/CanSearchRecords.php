<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Global search, derived from the columns (ADR-0012 D2): the search input
 * exists when a column is searchable(), and the term applies as a grouped OR of
 * partial matches across only the searchable columns, the search side of the
 * serializer whitelist (ADR-0012 D3). This concern carries no state; it is
 * fully derived from the declared columns.
 */
trait CanSearchRecords
{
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
