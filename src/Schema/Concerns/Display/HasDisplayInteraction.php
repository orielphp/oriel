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
     * The placeholder rules this component's url and action obey (ADR-0059 D5).
     * A Column and an Entry both resolve against a record, so {key} is theirs to
     * substitute and Row stays the default that every shipped consumer keeps. A
     * standalone display node such as a Stat has no record at all, so it selects
     * Standalone and a {key} it could never fill is refused at construction
     * rather than shipped as a broken link.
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
     * One thing happens on click (ADR-0033 L2). Filament v5 permits both url()
     * and action() and then silently drops the action, because its wrapper-tag
     * match checks the url first; Oriel rejects the combination at construction
     * rather than discarding something the author explicitly wrote.
     *
     * Copyability is the same rule, not a second one, so it is enforced here
     * rather than by each copyable type overriding this hook. A copyable
     * element IS a click target, so pairing it with url() or action() nests two
     * interactive controls; the refusal fires in either declaration order,
     * because every setter that can create the pair calls back into this hook.
     * A type that is not copyable answers false to the predicate below and is
     * untouched.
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
     * Whether this component's own value is a copy target. False here, so every
     * display type answers the question and only the copyable ones override it.
     * This is the single predicate both the construction refusal above and the
     * table's row-anchor eligibility (Column::isRecordLinkEligible) consult, so
     * a new copyable type is covered by declaring itself copyable and nothing
     * else, mirroring how Table reads copyability off the serialized column.
     */
    protected function isCopyableDisplay(): bool
    {
        return false;
    }

    /**
     * What the copy click already belongs to, for the refusal message. A column
     * says "cell", which is the wording that shipped and that its suite pins;
     * anything else names itself.
     */
    protected function copyTargetNoun(): string
    {
        return $this->selfInjectionName();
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
