<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Enums\DeferTrigger;

/**
 * `deferLoading()` on a table and on the display containers that hold a child schema
 * (`Schema::deferLoading()`). The setter only declares the wish: whether this request withholds is
 * `Page`'s decision, since it depends on the kind of request and on which keys the renderer says
 * it has loaded.
 */
trait CanDeferLoading
{
    private bool|Closure $isLoadingDeferred = false;

    private bool $isWithheld = false;

    public function deferLoading(bool|Closure $condition = true): static
    {
        $this->isLoadingDeferred = $condition;

        return $this;
    }

    public function isLoadingDeferred(): bool
    {
        return (bool) $this->evaluate($this->isLoadingDeferred);
    }

    public function declaresLoadingDeferral(): bool
    {
        return $this->isLoadingDeferred !== false;
    }

    /**
     * What this node withholds while it is withheld: its children and every descendant under them,
     * less the modal of an action, which is drawn on its own request. Named slots of the node itself
     * are sent at once, so they are not in it.
     *
     * @return list<Component>
     */
    public function withheldSubtree(): array
    {
        $found = [];

        Component::walkComponents($this->componentChildren(), static function (Component $component) use (&$found): void {
            $found[] = $component;
        }, Component::STOP_AT_ACTION);

        return $found;
    }

    public function deferredLoadingKey(): ?string
    {
        return $this->keyValue();
    }

    public function withhold(): static
    {
        $this->isWithheld = true;

        return $this;
    }

    public function release(): static
    {
        $this->isWithheld = false;

        return $this;
    }

    public function isWithheld(): bool
    {
        return $this->isWithheld;
    }

    /** A container waits for the viewport, as in v5; a table overrides this with `Load`. */
    protected function deferredLoadingTrigger(): DeferTrigger
    {
        return DeferTrigger::Visible;
    }

    protected function withheldTrigger(): ?DeferTrigger
    {
        return $this->isWithheld ? $this->deferredLoadingTrigger() : null;
    }
}
