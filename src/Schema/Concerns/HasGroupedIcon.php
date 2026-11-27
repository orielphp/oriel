<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;

/** v5's `groupedIcon()`: the icon an action draws in a group's menu when it sets no icon() of its own. */
trait HasGroupedIcon
{
    private string|Closure|null $groupedIcon = null;

    public function groupedIcon(string|Closure|null $icon): static
    {
        $this->groupedIcon = $icon === '' ? null : $icon;

        return $this;
    }
}
