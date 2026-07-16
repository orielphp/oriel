<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

/**
 * The placeholder prop, shared by the free-text fields and the select. A plain
 * string prop set through the shared prop() helper.
 */
trait HasPlaceholder
{
    public function placeholder(string $placeholder): static
    {
        return $this->prop('placeholder', $placeholder);
    }
}
