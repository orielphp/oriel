<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Action;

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

    /**
     * An icon above the empty state's heading, ADR-0082. Named from the ADR-0024
     * D3 curated registry the renderer resolves, exactly as every other icon in
     * this package is; v5 resolves a Heroicon through its own alias registry and
     * falls back to an outlined X, which Oriel does not reproduce, because a
     * default glyph nobody chose says nothing about the table it sits in.
     */
    public function emptyStateIcon(string|Closure $icon): static
    {
        $this->emptyStateIcon = $icon;

        return $this;
    }

    /**
     * Actions offered from the empty state, ADR-0082. Ordinary Action nodes, so
     * the whole action vocabulary reaches them: v5's own empty state takes the
     * same `array<Action | ActionGroup>` and renders them under the description.
     *
     * The natural use is the one v5's docs lead with, an empty table offering
     * the create action that would fill it, which is otherwise reachable only
     * from a header the reader has already scrolled past.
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
