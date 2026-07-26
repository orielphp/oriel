<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

/**
 * The page-size configuration and the request clamp (ADR-0011 D3): a per_page
 * request value is honored only when it is one of the declared options, and
 * clamped to the default otherwise.
 */
trait CanPaginateRecords
{
    /** @var list<int> */
    private array $perPageOptions = [10, 25, 50];

    private int $defaultPerPage = 10;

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

    /**
     * The page size, taken from the request only when it is one of the declared
     * per page options, and clamped to the default otherwise (ADR-0011 D3).
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string (ADR-0037 T1).
     */
    private function resolvePerPage(array $state): int
    {
        $raw = $state['per_page'] ?? null;
        $requested = is_scalar($raw) ? (int) $raw : 0;

        return in_array($requested, $this->perPageOptions, true) ? $requested : $this->defaultPerPage;
    }

    /**
     * The requested page number, floored at 1 (ADR-0011 D3 bounds the upper end
     * against the paginator's own last page).
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string (ADR-0037 T1).
     */
    private function resolvePage(array $state): int
    {
        $raw = $state['page'] ?? null;

        return max(1, is_scalar($raw) ? (int) $raw : 1);
    }
}
