<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Support\PlaceholderScope;

/**
 * A display value that is clickable: a link, or an Action trigger. Anchor precedence is not here:
 * the rule that a cell url displaces the table's row anchor stops a cell anchor nesting inside a
 * row anchor, which HTML forbids and v5 emits anyway. That is a table concern and stays on Column
 * (isRecordLinkEligible); an infolist has no row anchor, so an entry's url() is unconditional.
 */
trait HasDisplayInteraction
{
    protected string|Closure|null $url = null;

    protected bool|Closure $openUrlInNewTab = false;

    protected ?Action $action = null;

    /**
     * A link on the rendered value, v5's url(). A static string is component-wide; a Closure is
     * per record and rides the resolved value. The url may carry {key} where a record key exists
     * to substitute.
     */
    public function url(string|Closure|null $url, bool|Closure $shouldOpenInNewTab = false): static
    {
        if (is_string($url)) {
            $this->urlPlaceholderScope()->assert($url);
        }

        $this->url = $url;
        $this->openUrlInNewTab = $shouldOpenInNewTab;

        $this->guardExclusiveCellBehaviour();

        return $this;
    }

    public function openUrlInNewTab(bool|Closure $condition = true): static
    {
        $this->openUrlInNewTab = $condition;

        return $this;
    }

    /**
     * The value becomes the trigger for a full Action node, inheriting confirmation and modal
     * opening with no separate vocabulary. The action's label is not rendered (the value is); it
     * becomes the trigger's accessible name, since a value alone is often not a usable name for a
     * control.
     */
    public function action(Action $action): static
    {
        $scope = $this->urlPlaceholderScope();

        foreach ($action->placeholderCandidates() as $candidate) {
            $scope->assert($candidate);
        }

        $action->placeholderScope($scope);

        $this->action = $action;

        $this->guardExclusiveCellBehaviour();

        return $this;
    }

    /**
     * The placeholder rules this component's url and action obey. A Column and an Entry resolve
     * against a record, so {key} is theirs to substitute and Row is the default. A standalone
     * display node such as a Stat has no record, so it selects Standalone, and a {key} it could
     * never fill is refused at construction.
     */
    protected function urlPlaceholderScope(): PlaceholderScope
    {
        return PlaceholderScope::Row;
    }

    /** Whether the component declares its own link. */
    public function hasCellUrl(): bool
    {
        return $this->url !== null;
    }

    /** Whether the component declares its own action. */
    public function hasCellAction(): bool
    {
        return $this->action !== null;
    }

    /**
     * The action a click on the value fires, for the page's own checks over every action it draws.
     *
     * @internal
     */
    public function cellAction(): ?Action
    {
        return $this->action;
    }

    /**
     * One thing happens on click. v5 permits both url() and action() and silently drops the
     * action, because its wrapper-tag match checks the url first; Oriel refuses the pair at
     * construction.
     *
     * Copyability is the same rule: a copyable element is a click target, so pairing it with url()
     * or action() nests two controls. The refusal fires in either declaration order, because every
     * setter that can create the pair calls this hook. A type that is not copyable answers false
     * below and is untouched.
     */
    protected function guardExclusiveCellBehaviour(): void
    {
        if ($this->url !== null && $this->action !== null) {
            throw new InvalidArgumentException(sprintf(
                'The %s "%s" sets both url() and action(); it does one or the other.',
                $this->selfInjectionName(),
                $this->stateKey(),
            ));
        }

        if ($this->isCopyableDisplay() && ($this->hasCellUrl() || $this->hasCellAction())) {
            throw new InvalidArgumentException(sprintf(
                'The %s "%s" is copyable and also sets url() or action(); a copyable swatch is already the %s\'s click target.',
                $this->selfInjectionName(),
                $this->stateKey(),
                $this->copyTargetNoun(),
            ));
        }
    }

    /**
     * Whether this component's value is a copy target. False here, overridden only by copyable
     * types. The one predicate both the refusal above and Column::isRecordLinkEligible consult, so
     * a new copyable type is covered by declaring itself copyable.
     */
    protected function isCopyableDisplay(): bool
    {
        return false;
    }

    /**
     * What the copy click already belongs to, for the refusal message: a column says "cell",
     * anything else names itself.
     */
    protected function copyTargetNoun(): string
    {
        return $this->selfInjectionName();
    }

    /**
     * The url and action wire keys in canonical form. A static url rides the definition; a Closure
     * one emits only a marker, because the url is per record and rides the resolved value.
     *
     * @return array<string, mixed>
     */
    protected function displayInteractionProps(): array
    {
        $props = [];

        if ($this->url instanceof Closure) {
            $props['urlPerRecord'] = true;
        } elseif ($this->url !== null) {
            $props['url'] = $this->url;
        }

        if ($this->url !== null && (bool) $this->evaluate($this->openUrlInNewTab)) {
            $props['urlInNewTab'] = true;
        }

        if ($this->action !== null && $this->action->isVisible()) {
            $props['action'] = $this->action->toNode();
        }

        return $props;
    }
}
