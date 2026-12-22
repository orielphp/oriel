<?php

declare(strict_types=1);

namespace Oriel\Oriel\Pages\Dashboard\Concerns;

use Illuminate\Support\Arr;
use Oriel\Oriel\Page;

/**
 * v5's `HasFiltersAction`: the page's filters, set by a `FilterAction` in its header. Apply keeps
 * them as the live filters form does, in the URL and the session, then visits the page (ADR-0161).
 */
trait HasFiltersAction /** @phpstan-ignore trait.unused */
{
    use HasFilters;

    /**
     * What a `FilterAction` calls once its form validates: keeps the filters as the page's and
     * answers the url to visit, the page's own query kept and `filters[...]` replaced.
     *
     * @param  array<string, mixed>  $data
     */
    public function applyFilters(array $data): string
    {
        $this->filters = $data === [] ? null : $data;
        $this->updatedFilters();

        $query = Arr::except($this->request()->query(), [
            Page::CALL_REGION, Page::CALL_BULK, Page::CALL_TABLE, Page::CALL_ITEM, Page::CALL_FORM, Page::CALL_OUTER,
        ]);

        // A query string carries a boolean or null as a string, which HasFilters types back.
        $query['filters'] = $this->filters === null ? null : self::filtersForQuery($this->filters);

        return static::pageUrl($this->request()).($this->filters === null && count($query) === 1 ? '' : '?'.http_build_query(array_filter($query, static fn (mixed $value): bool => $value !== null)));
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private static function filtersForQuery(array $values): array
    {
        return array_map(static fn (mixed $value): mixed => match (true) {
            is_array($value) => self::filtersForQuery($value),
            is_bool($value) => $value ? 'true' : 'false',
            $value === null => 'null',
            default => $value,
        }, $values);
    }
}
