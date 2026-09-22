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
     * Suppresses the step strip, v5's own name and v5's own shape. The strip
     * really is removed rather than concealed, and the panel's accessible name
     * moves with it.
     *
     * THE PANEL KEEPS A NAME, which is the whole of this member's cost. Every
     * panel is named by its own step button (`OrielWizard.vue`,
     * `aria-labelledby="buttonId(step.id)"`) and that button lives inside the
     * strip, so a bare removal would leave a dangling idref on every panel —
     * the `aria-valid-attr-value`/`noId` class the ADR-0009 axe-incomplete gate
     * exists to catch. v5 solves it by swapping the name source rather than by
     * keeping the strip: `Wizard\Step.php:166` gates the reference on
     * `! $wizard->isHeaderHidden()` and `:177-178` substitutes an `aria-label`
     * from the step's own label. The renderer copies that, and needs one fewer
     * branch than upstream because `Step::make()` already forbids an empty
     * label, so there is always a word to fall back to.
     *
     * CORRECTS ADR-0083 D2, which re-sized this XS to XS-S on the reasoning
     * that the correct shape "keeps the buttons and hides them visually". That
     * remedy is wrong in both directions: v5 does not take it, and `sr-only`
     * (this renderer's only visually-hidden idiom) leaves an element focusable,
     * so a wizard whose author asked for no header would make a keyboard reader
     * tab through one invisible button per step before reaching a field. The
     * trap ADR-0083 named is real; the fix it prescribed is not. Re-sized back
     * to XS at ADR-0090.
     */
    public function hiddenHeader(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('hiddenHeader', $condition, false);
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
     * The last step's primary control, labelled by the wizard rather than by
     * whatever encloses it. The enclosing word still reaches the button when
     * this one is absent, which is the shape ADR-0041 S1 shipped and which
     * `tests/wizard.test.ts` pins on both of its paths — a page form's
     * `Form::submitLabel()` and an action modal's `modalSubmitActionLabel()`.
     *
     * PRECEDENCE, and it is the narrower scope that wins: a wizard that sets
     * its own submit label shadows both of those. The reason is that the two
     * enclosing spellings name a control the enclosure would have drawn for
     * itself, while this one names the control the WIZARD draws on its last
     * step, and a form hosting a wizard has exactly one of those buttons. See
     * ADR-0087 for the measurement this rests on; v5 cannot settle it, because
     * v5's wizard inherits nothing to shadow (its `$submitAction` is null and
     * the enclosing context injects the whole control), and the nearest v5
     * fact — `modifyWizardUsing` running AFTER the context fills the slot at
     * `actions/src/Concerns/HasSchema.php:71-75`, v5.8.2 `7f52d19` — puts the
     * wizard-level word last too.
     */
    public function submitLabel(string|Closure $label): static
    {
        return $this->prop('submitLabel', $label);
    }

    /**
     * The first step's dismiss control, in modal context only, where v5 draws
     * one too (`schemas/src/Components/Wizard.php:523-526` renders the cancel
     * slot under `x-show="isFirstStep()"`, and `HasSchema.php:65` fills it from
     * `getModalCancelAction()`).
     *
     * THE CONTROL SHIPS WITH THE WORD, because Oriel had neither. A form modal
     * here draws an icon-only dismiss in its corner (`OrielModal.vue:469`) and
     * no worded cancel at all; `modalCancelActionLabel()` looks like the seam
     * and is not, because it reaches `OrielConfirmDialog` alone
     * (`OrielAction.vue:183`), which never hosts a wizard. A setter with
     * nothing to label would be the inert control `resolveFooterAction()`
     * refuses by name a few lines below.
     *
     * THE CONTROL IS NO LONGER OPT IN, and this setter now only renames it.
     * ADR-0087 shipped the cancel behind the word, a stated divergence from v5,
     * and filed the flip for an election that wanted it. BREAKING, elected
     * 2026-09-22 and recorded at ADR-0090: a modal wizard draws a first-step
     * cancel whether or not anyone named it, and this setter shadows the
     * default word rather than summoning the button. The default rides the
     * always-emitted `translations` block below, which is why four frozen
     * fixtures moved with the verdict.
     *
     * Outside a modal the word has no control to sit on and the renderer draws
     * nothing, which is the one inert case this setter allows: a page form's
     * dismiss is the page the author routed away to, not a button a wizard can
     * invent.
     */
    public function cancelLabel(string|Closure $label): static
    {
        return $this->prop('cancelLabel', $label);
    }

    /**
     * The step controls and the error marker's accessible text are node owned
     * chrome (ADR-0014), always emitted: whether any step will carry an error is
     * unknowable at serialization, so the locale's copy has to be on the wire
     * before it is needed.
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
            // The cancel's default word. It rides here rather than beside
            // `cancelLabel` because the control is drawn whether or not an
            // author named it (ADR-0090), and a wizard outside a modal cannot
            // know at serialization that nothing will draw it — the enclosure
            // decides that, on the client. A page wizard therefore carries one
            // word it never paints, which is the cost the flip was elected with.
            'cancel' => $this->chrome('forms.wizard_cancel'),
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
