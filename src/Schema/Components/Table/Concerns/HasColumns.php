<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Oriel\Oriel\Schema\Columns\Column;

/**
 * The table's declared columns: the base collection every other capability
 * reads to resolve a sort, a search, or the serialized row shape (ADR-0011).
 */
trait HasColumns
{
    /** @var list<Column> */
    private array $columns = [];

    /**
     * @param  array<Column>  $columns
     */
    public function columns(array $columns): static
    {
        $this->columns = array_values($columns);

        return $this;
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
}
