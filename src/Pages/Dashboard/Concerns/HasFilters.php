<?php

declare(strict_types=1);

namespace Oriel\Oriel\Pages\Dashboard\Concerns;

/**
 * v5's dashboard filters (`Filament\Pages\Dashboard\Concerns\HasFilters`): the page's `$filters`,
 * read from `filters[...]` in the URL and, when the URL carries none, from the session, where every
 * page visit that builds with them keeps them. Page code reads `$this->filters`, as v5's page does (ADR-0161).
 */
trait HasFilters /** @phpstan-ignore trait.unused */
{
    /** @var array<string, mixed>|null */
    public ?array $filters = null;

    /** Asked by `Page` before anything builds, on every route that builds content, as Livewire mounts a trait. */
    public function mountHasFilters(): void
    {
        $filters = $this->request()->query('filters');
        $this->filters = is_array($filters) && $filters !== [] ? $filters : null;

        $key = $this->getFiltersSessionKey();

        if ($this->filters === null && $this->persistsFiltersInSession() && session()->has($key)) {
            $stored = session()->get($key);
            $this->filters = is_array($stored) ? $stored : null;
        }

        if ($this->filters !== null) {
            $this->normalizeFilterValuesFromQueryString($this->filters);
        }
    }

    /**
     * v5's hook for a change to the filters, asked by `Page` once the page's envelope has built: a
     * value a field refuses (a 422) is never kept, so it cannot come back on every later visit.
     */
    public function updatedFilters(): void
    {
        if ($this->persistsFiltersInSession()) {
            session()->put($this->getFiltersSessionKey(), $this->filters);
        }
    }

    /**
     * A query string carries every value as a string, so v5's three literals come back typed.
     *
     * @param  array<array-key, mixed>  $data
     */
    protected function normalizeFilterValuesFromQueryString(array &$data): void
    {
        foreach ($data as &$value) {
            if (is_array($value)) {
                $this->normalizeFilterValuesFromQueryString($value);
            } elseif ($value === 'null') {
                $value = null;
            } elseif ($value === 'false') {
                $value = false;
            } elseif ($value === 'true') {
                $value = true;
            }
        }
    }

    public function getFiltersSessionKey(): string
    {
        return 'oriel.dashboard.'.hash('sha256', static::class).'.filters';
    }

    public function persistsFiltersInSession(): bool
    {
        return true;
    }
}
