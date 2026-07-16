<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;

/**
 * The empty-state chrome (ADR-0011): an always-present localized heading
 * (ADR-0014, assembled by the serializer) and an optional description. This
 * concern owns only the authored values; the serializer resolves and emits
 * them.
 */
trait HasEmptyState
{
    private string|Closure|null $emptyStateHeading = null;

    private string|Closure|null $emptyStateDescription = null;

    public function emptyStateHeading(string|Closure $heading): static
    {
        $this->emptyStateHeading = $heading;

        return $this;
    }

    public function emptyStateDescription(string|Closure $description): static
    {
        $this->emptyStateDescription = $description;

        return $this;
    }
}
