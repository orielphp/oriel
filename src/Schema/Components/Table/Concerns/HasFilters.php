<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/**
 * The declarative filter vocabulary (ADR-0012 D3): the filter collection, plus
 * the request resolution and query application. Only a declared filter key
 * carrying a declared option value is ever applied.
 */
trait HasFilters
{
    /** @var list<SelectFilter> */
    private array $filters = [];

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
     * The (mutated) builder is returned so rendering and the ADR-0022 resolution
     * API share one applier without a by-reference parameter.
     *
     * @param  Builder<covariant Model>  $query
     * @param  array<string, string>  $applied
     * @return Builder<covariant Model>
     */
    private function applyFilters(Builder $query, array $applied): Builder
    {
        foreach ($this->filters as $filter) {
            if (array_key_exists($filter->name(), $applied)) {
                $query->where($filter->column(), $applied[$filter->name()]);
            }
        }

        return $query;
    }

    /**
     * The in-memory twin of applyFilters for a records() array source (ADR-0022
     * D2): a row matches when every applied filter's column equals its value,
     * the strict equality the query path applies as a WHERE.
     *
     * @param  array<string, mixed>  $record
     * @param  array<string, string>  $applied
     */
    private function recordMatchesFilters(array $record, array $applied): bool
    {
        foreach ($this->filters as $filter) {
            if (! array_key_exists($filter->name(), $applied)) {
                continue;
            }

            $value = $record[$filter->column()] ?? null;

            if (! is_scalar($value) || (string) $value !== $applied[$filter->name()]) {
                return false;
            }
        }

        return true;
    }
}
