<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Action;

/** The empty-state values; the serializer emits them, the heading always present. */
trait HasEmptyState
{
    private string|Closure|null $emptyStateHeading = null;

    private string|Closure|null $emptyStateDescription = null;

    private string|Closure|null $emptyStateIcon = null;

    /** @var list<Action> */
    private array $emptyStateActions = [];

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

    /** A curated registry name; no default glyph (v5 falls back to an outlined X). */
    public function emptyStateIcon(string|Closure $icon): static
    {
        $this->emptyStateIcon = $icon;

        return $this;
    }

    /**
     * Ordinary Action nodes, as v5 takes Action and ActionGroup; typically the create action that
     * would fill the table.
     */
    /**
     * @param  array<mixed>  $actions
     */
    public function emptyStateActions(array $actions): static
    {
        foreach ($actions as $action) {
            if (! $action instanceof Action) {
                throw new InvalidArgumentException(sprintf('An empty-state action must be an %s, got %s.', Action::class, get_debug_type($action)));
            }
        }

        $this->emptyStateActions = array_values($actions);

        return $this;
    }
}
