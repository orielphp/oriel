<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

/**
 * The empty-state chrome (ADR-0011): an always-present localized heading
 * (ADR-0014, assembled by the serializer) and an optional description. This
 * concern owns only the authored values; the serializer emits them.
 */
trait HasEmptyState
{
    private ?string $emptyStateHeading = null;

    private ?string $emptyStateDescription = null;

    public function emptyStateHeading(string $heading): static
    {
        $this->emptyStateHeading = $heading;

        return $this;
    }

    public function emptyStateDescription(string $description): static
    {
        $this->emptyStateDescription = $description;

        return $this;
    }
}
