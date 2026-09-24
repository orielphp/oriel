<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Enums\DeferTrigger;

/**
 * v5's `deferLoading()`, on a table (`Table::deferLoading()`) and on the display
 * containers that hold a child schema (`Schema::deferLoading()`, new in v5.8.0).
 * ADR-0099 records the contract.
 *
 * The setter only declares the wish. Whether THIS request withholds is the
 * page's decision, made by `Page`'s request-aware pass, because it depends on
 * what kind of request it is and on which keys the renderer says it has loaded.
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
     * What this node withholds while it is withheld: its children and every
     * descendant under them. Named slots are sent at once, so they are not in it.
     *
     * @return list<Component>
     */
    public function withheldSubtree(): array
    {
        $found = [];

        foreach ($this->componentChildren() as $child) {
            foreach ($child->subtreeComponents() as $descendant) {
                $found[] = $descendant;
            }
        }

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

    /** Sends this node's content after all on this response (ADR-0103). */
    public function release(): static
    {
        $this->isWithheld = false;

        return $this;
    }

    protected function isWithheld(): bool
    {
        return $this->isWithheld;
    }

    /**
     * A container waits for the viewport, as v5.8.0's schema deferral does
     * (ADR-0099 D2a). A table overrides this with `Load`.
     */
    protected function deferredLoadingTrigger(): DeferTrigger
    {
        return DeferTrigger::Visible;
    }

    protected function withheldTrigger(): ?DeferTrigger
    {
        return $this->isWithheld ? $this->deferredLoadingTrigger() : null;
    }
}
