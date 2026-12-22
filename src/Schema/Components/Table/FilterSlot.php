<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table;

use Oriel\Oriel\Schema\Component;

/**
 * Where one filter draws inside a table's filtersFormSchema(): v5 hands that closure each filter's
 * form group, and a filter here is not a Component, so the closure gets this stand-in naming it.
 * The renderer draws the filter's own control in its place.
 */
final class FilterSlot extends Component
{
    private string $filter = '';

    public static function for(string $filter): static
    {
        $slot = self::instantiate()->prop('name', $filter);
        $slot->filter = $filter;

        return $slot;
    }

    public function filterName(): string
    {
        return $this->filter;
    }

    #[\Override]
    protected function type(): string
    {
        return 'table-filter-slot';
    }
}
