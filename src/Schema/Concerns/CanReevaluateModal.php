<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Support\FormState;

/**
 * An action modal as a reactive scope.
 *
 * v5 binds a modal's schema to the page's Livewire component under `mountedActions.{n}.data`,
 * which is why `live()`, `$set` and `afterStateUpdated()` work in a modal there. Here the page
 * owns the re-evaluation endpoint and hands it to the action (`reactive()`); the renderer posts
 * the modal's state to it, naming the action by its key, and the page answers with the action
 * alone.
 *
 * The schema runs through the one reactive engine a page form uses: the action lends its fields to
 * a Form that runs the pass and is never serialized, so the seed, the fill, the written paths and
 * the changed-field hook behave the same.
 *
 * A modal's closures see what a page form's see: the modal's own state through `$get`, its own
 * fields through `$set`, and `$operation`, which is null in a modal. That is a divergence: v5 sets
 * it to the mounted action names joined by dots, and Oriel's operation vocabulary is the three
 * page operations only. No record rides the request, because no Oriel form closure receives one; a
 * row's values reach its modal through prefill.
 */
trait CanReevaluateModal
{
    private ?FormState $modalState = null;

    /**
     * Where this modal's state posts to be re-evaluated. The Page calls this for a keyed action
     * whose modal schema reads state, as it calls Form::reactive() for a page form.
     */
    public function reactive(string $url): static
    {
        if ($url === '') {
            throw new InvalidArgumentException('A reactive modal needs the URL its state posts to for re-evaluation.');
        }

        if (! $this->hasForm) {
            throw new InvalidArgumentException('reactive() wires a modal form, and this action declares no schema().');
        }

        return $this->prop('reactive', $url);
    }

    /**
     * The state a re-evaluation of this modal answers, set by the Page from the posted payload
     * only when it names this action.
     */
    public function state(FormState $state): static
    {
        $this->modalState = $state;

        return $this;
    }

    /**
     * Whether the modal's schema has anything a re-evaluation would answer, asked as a form asks
     * it. The slots are not asked: they draw beside the form, so nothing in them is posted.
     */
    public function needsReactiveEvaluation(): bool
    {
        if (! $this->hasForm) {
            return false;
        }

        foreach ($this->componentChildren() as $child) {
            foreach ($child->reactiveComponents() as $component) {
                if ($component->needsReactivity()) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * An action bounds a reactive scope: its modal's fields belong to its own scope, so a
     * surrounding form's or outer modal's pass stops here. Otherwise an action nested in a wired
     * modal, or inside a page form, would have its `live()` field satisfied by someone else's
     * context and ship a flag nothing answers. Each action marks or wires its own fields in
     * prepareModalScope().
     *
     * @return list<Component>
     */
    public function reactiveComponents(): array
    {
        return [$this];
    }

    /**
     * The page searches an action's slots (a footer action may open a modal of
     * its own) and never its schema, whose fields are the modal's form.
     *
     * @return list<Component>
     */
    public function actionSearchChildren(): array
    {
        return $this->slotComponents();
    }

    /**
     * The key a re-evaluation names this action by, matched by the Page against the posted
     * payload.
     */
    public function reactiveScopeKey(): ?string
    {
        return $this->keyValue();
    }

    /**
     * The key, refusing an action without one: a modal the re-evaluation cannot name cannot be
     * wired.
     */
    public function requireReactiveScopeKey(): string
    {
        return $this->keyValue() ?? throw new LogicException(sprintf(
            'The action "%s" opens a modal whose schema reads state (a live() field, a hook, or a closure asking for $get or $set), and it has no key(). A re-evaluation names the action it answers, so give it one: ->key(\'%s\').',
            $this->reactiveScopeLabel(),
            Str::slug($this->reactiveScopeLabel()),
        ));
    }

    /**
     * Refuses this action inside a form, by name rather than through the field's generic "no
     * endpoint" refusal, which would point at the wrong fix. The page re-evaluates a modal by
     * rebuilding its action alone, with no form state to evaluate the form around it.
     */
    public function refuseReactiveScopeInsideForm(): void
    {
        throw new LogicException(sprintf(
            'The action "%s" opens a modal whose schema reads state, and it sits inside a form. The page re-evaluates a modal by rebuilding its action with no form state around it, so move the action out of the form.',
            $this->reactiveScopeLabel(),
        ));
    }

    private function reactiveScopeLabel(): string
    {
        $label = $this->propValue('label');

        return is_string($label) ? $label : 'action';
    }

    /**
     * Runs the reactive pass when the page wired one, and otherwise marks the schema as owning no
     * endpoint, so a `live()` field in an unwired modal refuses rather than ships an inert flag.
     *
     * @return array<string, mixed> the props the pass adds to the action node
     */
    private function prepareModalScope(): array
    {
        if (! $this->hasProp('reactive')) {
            foreach ([...$this->componentChildren(), ...$this->slotComponents()] as $component) {
                $component->markReactivityUnavailable('a modal action schema');
            }

            return [];
        }

        $written = Form::make()->schema($this->componentChildren())->evaluateReactiveScope($this->modalState);

        // The slots draw above, below and beside the form, so their fields are never posted and
        // cannot be live.
        foreach ($this->slotComponents() as $slotted) {
            $slotted->markReactivityUnavailable('a modal action schema\'s content slot');
        }

        return $written === [] ? [] : ['reactiveWrites' => $written];
    }
}
