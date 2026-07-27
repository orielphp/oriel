<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Wizard\Step;
use Oriel\Oriel\Schema\Concerns\HasLabel;

/**
 * An ordered, gated container (ADR-0041 W1), mirroring the verified Filament v5
 * `Wizard::make(array|Closure $steps)` with `steps()`, `startOnStep()`,
 * `skippable()`, `persistStepInQueryString()`, and the two footer action
 * customisers.
 *
 * A Wizard is Tabs with forced ordering and a validation gate, and it is built
 * that way rather than forked: the renderer reuses the ADR-0032 T2 concealed
 * errors composable verbatim, and the hidden-step error contract is the
 * hidden-tab contract with one extension (revealing means NAVIGATING back, so
 * the reader's position moves with the reveal).
 *
 * The gate itself never reaches the wire. Advancing a step sends a Precognition
 * validate-only request scoped to that step's field names and their `name.*`
 * wildcards, and the FormRequest stays the single authority on validation
 * (ADR-0005, ADR-0041 P1). There is no new endpoint and no new wire contract
 * beyond this node and its steps.
 *
 * A Wizard OUTSIDE a form is legal (W3, elected at the checkpoint over the
 * recommendation to refuse): a read-only stepper is a real want, and a gate-free
 * wizard is also what `skippable(true)` produces, so refusing one while shipping
 * the other would have been incoherent. Where there is no enclosing form there
 * is nothing to validate, so every step advances freely.
 */
final class Wizard extends Component
{
    use HasLabel;

    /** @var array<string, mixed> */
    private array $nextAction = [];

    /** @var array<string, mixed> */
    private array $previousAction = [];

    /**
     * @param  array<Component>  $steps  v5's own make() signature, unlike Tabs, whose v5 make() takes the label.
     */
    public static function make(array $steps = []): static
    {
        $wizard = self::instantiate();
        $wizard->configure();

        return $steps === [] ? $wizard : $wizard->steps($steps);
    }

    /**
     * The steps, Filament's name for what is the default slot underneath. Each
     * entry gains a label-derived node key when it has none, so the renderer
     * always has a stable identity to activate by and to persist.
     *
     * Typed as the base component rather than as Step on purpose, the same
     * reasoning Tabs records: the runtime guard is the real contract, and
     * narrowing the docblock would make static analysis assume it is dead while
     * an untyped caller could still reach it.
     *
     * @param  array<Component>  $steps
     */
    public function steps(array $steps): static
    {
        if ($steps === []) {
            throw new InvalidArgumentException('A wizard needs at least one step; an empty wizard renders a progress list with nothing to walk.');
        }

        foreach ($steps as $step) {
            if (! $step instanceof Step) {
                throw new InvalidArgumentException(sprintf(
                    'A wizard accepts only Step children, but a %s was given; wrap it in a Step.',
                    get_debug_type($step),
                ));
            }

            $step->defaultKeyFromLabel();
        }

        return $this->schema($steps);
    }

    /**
     * The step open on first render, as Filament's 1-indexed position. 1 is the
     * default and is omitted per canonical form; the renderer applies the same
     * default from its side. Bounds against the declared steps are deliberately
     * NOT checked here, because steps() may be called after this; the renderer
     * falls back to the first step for a position it cannot resolve.
     */
    public function startOnStep(int|Closure $startStep): static
    {
        if (! $startStep instanceof Closure) {
            $this->assertPosition($startStep);

            return $this->propUnless('startOnStep', $startStep, 1);
        }

        /** @return int */
        $resolveStartStep = function () use ($startStep): int {
            $resolved = $this->evaluate($startStep);

            if (! is_int($resolved)) {
                throw new InvalidArgumentException('A startOnStep() closure must resolve to an integer position.');
            }

            $this->assertPosition($resolved);

            return $resolved;
        };

        return $this->propUnlessResolved('startOnStep', $resolveStartStep, 1);
    }

    /**
     * Removes the gate. v5's `skippable(true)` does NOT merely permit jumping
     * ahead: `Wizard::nextStep()` wraps its entire validation block in
     * `if (! $this->isSkippable())`, so a skippable wizard validates nothing on
     * advance and every step's marker is reachable. Ported with that behaviour
     * intact and stated, because "skippable" reads like a navigation affordance
     * and is in fact a gate switch.
     */
    public function skippable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('skippable', $condition, false);
    }

    /**
     * Opt in to reproducing the current step from the URL, the v5 name and the
     * v5 shape: the argument is the query-string parameter name and the value
     * written is the step's node key. Which step you are on is navigational
     * state, so this reuses the ADR-0032 T3 machinery unchanged rather than the
     * ADR-0025 localStorage carve-out, which is for view preferences.
     */
    public function persistStepInQueryString(string|Closure|null $key = 'step'): static
    {
        if (! $key instanceof Closure) {
            return $this->propUnless('stepQueryStringKey', $this->assertQueryStringKey($key), null);
        }

        /** @return string|null */
        $resolveKey = function () use ($key): ?string {
            $resolved = $this->evaluate($key);

            if ($resolved !== null && ! is_string($resolved)) {
                throw new InvalidArgumentException('A persistStepInQueryString() closure must resolve to a string or null.');
            }

            return $this->assertQueryStringKey($resolved);
        };

        return $this->propUnlessResolved('stepQueryStringKey', $resolveKey, null);
    }

    /**
     * Customise the "Next" control, v5's name and v5's closure shape: the
     * callback receives the default Action and returns the modified one.
     *
     * The DIVERGENCE is what the wizard reads back off it. In v5 the returned
     * object is a real Action that Livewire dispatches; here the control is a
     * client gesture that issues a Precognition request and moves a local index,
     * so it has no url() and no action() to carry. Only `label` and `color`
     * survive to the wire, and an Action carrying anything else is refused by
     * name rather than silently trimmed, which is the inert-control line the
     * project doctrine draws.
     */
    public function nextAction(?Closure $callback): static
    {
        $this->nextAction = $this->resolveFooterAction('nextAction', $callback, 'forms.wizard_next');

        return $this;
    }

    /**
     * Customise the "Back" control. Same shape and same refusals as
     * nextAction(); v5's default for this one is a gray button, which is the
     * renderer's default here too, so `color` is emitted only when overridden.
     */
    public function previousAction(?Closure $callback): static
    {
        $this->previousAction = $this->resolveFooterAction('previousAction', $callback, 'forms.wizard_previous');

        return $this;
    }

    /**
     * The step controls and the error marker's accessible text are node owned
     * chrome (ADR-0014), always emitted: whether any step will carry an error is
     * unknowable at serialization, so the locale's copy has to be on the wire
     * before it is needed. The final step's primary control is deliberately NOT
     * here; it is the enclosing Form's submit label, or the modal's, so a wizard
     * never carries a second spelling of a button that already has one.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        $props['translations'] = [
            'next' => $this->chrome('forms.wizard_next'),
            'previous' => $this->chrome('forms.wizard_previous'),
            'hasErrors' => $this->chrome('forms.step_has_errors'),
            'stepProgress' => $this->chrome('forms.wizard_step_progress'),
            'unavailable' => $this->chrome('forms.wizard_unavailable'),
        ];

        if ($this->nextAction !== []) {
            $props['nextAction'] = (object) $this->nextAction;
        }

        if ($this->previousAction !== []) {
            $props['previousAction'] = (object) $this->previousAction;
        }

        return $props;
    }

    protected function type(): string
    {
        return 'wizard';
    }

    /**
     * Runs the author's closure against a default Action and extracts the only
     * two props a client gesture can honour. A null callback clears any earlier
     * customisation, mirroring v5, whose setter takes `?Closure`.
     *
     * @return array<string, mixed>
     */
    private function resolveFooterAction(string $setter, ?Closure $callback, string $defaultLabelKey): array
    {
        if ($callback === null) {
            return [];
        }

        $default = Action::make($this->chrome($defaultLabelKey));
        $resolved = $this->evaluate($callback, ['action' => $default]) ?? $default;

        if (! $resolved instanceof Action) {
            throw new InvalidArgumentException(sprintf('A %s() closure returns the Action it was given, modified; it returned %s.', $setter, get_debug_type($resolved)));
        }

        /** @var array<string, mixed> $props */
        $props = $resolved->toNode()['props'] ?? [];

        $unsupported = array_diff(array_keys($props), ['label', 'color']);

        if ($unsupported !== []) {
            sort($unsupported);

            throw new InvalidArgumentException(sprintf(
                'A %s() Action carries %s, which a wizard control cannot honour: the control issues a validate-only request and moves a local step index, so it never navigates or submits. Only label() and color() reach the wire.',
                $setter,
                implode(', ', array_map(static fn (string $prop): string => sprintf('"%s"', $prop), $unsupported)),
            ));
        }

        return $props;
    }

    private function assertPosition(int $position): void
    {
        if ($position < 1) {
            throw new InvalidArgumentException(sprintf('startOnStep() is a 1-indexed position, so %d is not a step.', $position));
        }
    }

    /**
     * An empty parameter name would write a nameless query parameter, so it is
     * rejected rather than silently normalised; null is the documented way to
     * turn persistence back off.
     */
    private function assertQueryStringKey(?string $key): ?string
    {
        if ($key === '') {
            throw new InvalidArgumentException('The step query-string parameter name cannot be empty; pass null to stop persisting.');
        }

        return $key;
    }
}
