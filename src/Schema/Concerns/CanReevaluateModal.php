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
 * An action modal as a reactive scope (ADR-0100 D6, built by ADR-0102).
 *
 * v5 binds a modal's schema to the page's own Livewire component, under
 * `mountedActions.{n}.data` (`actions/src/Concerns/InteractsWithActions.php:774-803`,
 * v5.8.4), which is why `live()`, `$set` and `afterStateUpdated()` work in a
 * modal there. Oriel's page owns the re-evaluation endpoint instead, so the page
 * hands it to the action (`reactive()`), the renderer posts the modal's own state
 * to it naming the action by its key, and the page answers with the action alone.
 *
 * The schema is evaluated by the ONE reactive engine a page form uses: the
 * action lends its fields to a Form that runs the pass and is never serialized.
 * A second engine would be a second set of semantics to keep in step with the
 * first, and every guarantee ADR-0048 and ADR-0065 bought (the seed, the fill,
 * the written paths, the hook for the changed field) holds here unchanged.
 *
 * What a modal's closures can see is exactly what a page form's can: the
 * modal's own state through `$get`, its own fields through `$set`, and
 * `$operation`, which is null in a modal. That last is a divergence: v5 sets a
 * modal schema's operation to the mounted action names joined by dots
 * (`InteractsWithActions.php:797-802`), and Oriel's operation vocabulary is the
 * three page operations only. No record rides the request, because no Oriel
 * form closure receives one; a row's values reach a row's modal through
 * prefill, as they always have.
 */
trait CanReevaluateModal
{
    private ?FormState $modalState = null;

    /**
     * Where this modal's state posts to be re-evaluated. The Page calls this for
     * you, for a keyed action whose modal schema reads state, exactly as it calls
     * Form::reactive() for a page form.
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
     * The state a re-evaluation of this modal is answering. Set by the Page from
     * the posted payload, and only when the payload names this action.
     */
    public function state(FormState $state): static
    {
        $this->modalState = $state;

        return $this;
    }

    /**
     * Whether the modal's schema has anything a re-evaluation would answer, asked
     * the way a form asks it. The slots are not asked: they draw beside the form,
     * so nothing in them is posted.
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
     * An action is the BOUNDARY of a reactive scope. Its modal's fields belong to
     * its own scope, so a surrounding form's pass, or an outer modal's, stops
     * here rather than pushing its context onto them. Without the boundary an
     * action nested in a wired modal's schema, or sitting inside a page form, had
     * its own `live()` field satisfied by someone else's context and shipped a
     * flag nothing answered (found by ADR-0102's refuter; the page-form half is
     * older than that record). Each action marks or wires its own fields in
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
     * The key a re-evaluation names this action by. Public for the Page, which
     * matches it against the posted payload.
     */
    public function reactiveScopeKey(): ?string
    {
        return $this->keyValue();
    }

    /**
     * The key, refusing an action that has none: the page cannot wire a modal a
     * re-evaluation would have no way to name.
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
     * Refuses this action inside a form, by name rather than through the field's
     * generic "no endpoint" refusal, which would point at the wrong fix. The page
     * re-evaluates a modal by rebuilding its action on its own, with no form state
     * to evaluate the form around it against.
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
     * Runs the reactive pass when the page wired one, and otherwise marks the
     * schema as owning no endpoint, which is what makes a `live()` field in an
     * unwired modal refuse rather than ship an inert flag.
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

        // The slots draw above, below and beside the form, so their fields are
        // never posted and cannot be live.
        foreach ($this->slotComponents() as $slotted) {
            $slotted->markReactivityUnavailable('a modal action schema\'s content slot');
        }

        return $written === [] ? [] : ['reactiveWrites' => $written];
    }
}
