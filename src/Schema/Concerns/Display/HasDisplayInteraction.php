<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Support\PlaceholderScope;

/**
 * A display value that is clickable: a link, or an Action trigger (ADR-0033
 * L1/L2, extracted by ADR-0036 E1).
 *
 * ANCHOR PRECEDENCE IS NOT HERE, deliberately. ADR-0033's rule that a cell
 * url displaces the table's row anchor exists to stop a cell anchor nesting
 * inside a row anchor, which HTML5 forbids and Filament v5 emits anyway. That
 * rule is a TABLE concern and stays on Column (isRecordLinkEligible). An
 * infolist has no row anchor, so an entry's url() is unconditional and nothing
 * competes for it.
 */
trait HasDisplayInteraction
{
    protected string|Closure|null $url = null;

    protected bool|Closure $openUrlInNewTab = false;

    protected ?Action $action = null;

    /**
     * A link on the rendered value, Filament v5's url(). A static string is
     * component wide; a Closure is per record and rides the resolved value.
     * The url may carry the {key} placeholder where a record key exists to
     * substitute.
     */
    public function url(string|Closure|null $url, bool|Closure $shouldOpenInNewTab = false): static
    {
        if (is_string($url)) {
            PlaceholderScope::Row->assert($url);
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
     * The value becomes the trigger for a full ADR-0008 Action node, so it
     * inherits confirmation hoisting (ADR-0015) and modal opening (ADR-0018)
     * with no separate vocabulary.
     *
     * The action's label is not rendered (the value itself is); it becomes the
     * trigger's accessible name, since a value alone is often not a usable name
     * for a control.
     */
    public function action(Action $action): static
    {
        foreach ($action->placeholderCandidates() as $candidate) {
            PlaceholderScope::Row->assert($candidate);
        }

        $action->placeholderScope(PlaceholderScope::Row);

        $this->action = $action;

        $this->guardExclusiveCellBehaviour();

        return $this;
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
     * One thing happens on click (ADR-0033 L2). Filament v5 permits both url()
     * and action() and then silently drops the action, because its wrapper-tag
     * match checks the url first; Oriel rejects the combination at construction
     * rather than discarding something the author explicitly wrote.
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
    }

    /**
     * The url/action wire keys in canonical form. A static url rides the
     * definition; a Closure one emits only a marker, never the url, because
     * the url itself is per record and rides the resolved value instead.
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
