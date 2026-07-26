<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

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
        foreach ($this->flatColumns as $column) {
            if ($column->searchable) {
                return true;
            }
        }

        return false;
    }

    /**
     * The trimmed search term from the request, or null when it is absent or
     * blank. Only query() reaches this; records() never consults the request.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string (ADR-0037 T1).
     */
    private function resolveSearchTerm(array $state): ?string
    {
        $param = $state['search'] ?? null;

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
     * pagination scope already on the builder. The (mutated) builder is returned
     * so rendering and the ADR-0022 resolution API share one applier without a
     * by-reference parameter.
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    private function applySearch(Builder $query, ?string $term): Builder
    {
        if ($term === null) {
            return $query;
        }

        $columns = $this->searchableColumnKeys();

        if ($columns === []) {
            return $query;
        }

        return $query->where(function (Builder $builder) use ($columns, $term): void {
            foreach ($columns as $column) {
                // A dot-path key compiles to the arrow form here (the ADR-0035
                // amendment, DB2), so a searchable JSON path reaches
                // json_extract rather than a two-part column name.
                $builder->orWhere($this->qualifyPathForQuery($column), 'like', '%'.$term.'%');
            }
        });
    }

    /**
     * The in-memory twin of applySearch for a records() array source (ADR-0022
     * D2): a row matches when any searchable column value contains the term,
     * case insensitively, matching the SQL LIKE. A blank term or no searchable
     * column does not constrain, exactly as the query path returns the builder
     * unchanged.
     *
     * @param  array<string, mixed>  $record
     */
    private function recordMatchesSearch(array $record, ?string $term): bool
    {
        if ($term === null) {
            return true;
        }

        $columns = $this->searchableColumnKeys();

        if ($columns === []) {
            return true;
        }

        $needle = mb_strtolower($term);

        foreach ($columns as $column) {
            $value = $this->resolveArrayState($record, $column);

            if (is_scalar($value) && str_contains(mb_strtolower((string) $value), $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function searchableColumnKeys(): array
    {
        $keys = [];

        foreach ($this->flatColumns as $column) {
            if ($column->searchable) {
                $keys[] = $column->key;
            }
        }

        return $keys;
    }
}
