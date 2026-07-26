<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use InvalidArgumentException;

/**
 * The default sort configuration plus the request resolution and the sortable
 * whitelist (ADR-0011 D3): a request sort naming a sortable() column wins, any
 * other is ignored and the default order applies.
 */
trait CanSortRecords
{
    private ?string $defaultSortColumn = null;

    private string $defaultSortDirection = 'asc';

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
     * Resolves the effective sort. A request sort naming a whitelisted
     * (sortable) column wins; a request sort naming any other column is ignored
     * and the default order applies, per ADR-0011 D3.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string (ADR-0037 T1).
     * @return array{column: string, direction: string}|null
     */
    private function resolveSort(array $state): ?array
    {
        $param = $state['sort'] ?? null;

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

    private function isSortableColumn(string $key): bool
    {
        foreach ($this->flatColumns as $column) {
            if ($column->key === $key && $column->sortable) {
                return true;
            }
        }

        return false;
    }
}
