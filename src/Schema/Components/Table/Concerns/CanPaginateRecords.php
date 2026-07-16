<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Illuminate\Http\Request;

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
     */
    private function resolvePerPage(Request $request): int
    {
        $requested = $request->integer('per_page');

        return in_array($requested, $this->perPageOptions, true) ? $requested : $this->defaultPerPage;
    }
}
