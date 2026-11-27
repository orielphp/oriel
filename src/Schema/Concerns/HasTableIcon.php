<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;

/** v5's `tableIcon()`: the icon an action draws in a table: a row, its header or its toolbar when it sets no icon() of its own. */
trait HasTableIcon
{
    private string|Closure|null $tableIcon = null;

    public function tableIcon(string|Closure|null $icon): static
    {
        $this->tableIcon = $icon === '' ? null : $icon;

        return $this;
    }
}
