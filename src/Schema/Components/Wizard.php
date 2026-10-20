<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Wizard\Step;
use Oriel\Oriel\Schema\Concerns\CanBeDisabled;
use Oriel\Oriel\Schema\Concerns\HasInlineLabel;
use Oriel\Oriel\Schema\Concerns\HasLabel;
use Oriel\Oriel\Schema\Support\GridVocabulary;

/**
 * v5's Wizard: steps(), startOnStep(), skippable(), persistStepInQueryString() and the two footer
 * customisers. Built as Tabs with ordering and a gate, reusing the hidden-tab error handling
 * (revealing an error navigates back). The gate is a Precognition validate-only request scoped to
 * the step's fields and their `name.*` wildcards; the FormRequest stays the authority. Legal
 * outside a form, where nothing is validated and every step advances.
 */
final class Wizard extends Component
{
    use CanBeDisabled;
    use HasInlineLabel;
    use HasLabel;

    /** @var int|non-empty-array<string, int>|null */
    private int|array|null $stepColumns = null;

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
     * Each step gains a label-derived node key when it has none. Typed as Component because the
     * runtime guard is the contract.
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
     * The grid every step lays its content out in, v5's. A step is one column unless this or the
     * step's own columns() says otherwise, and the step's own wins.
     *
     * @param  int|array<string, int|null>  $columns
     */
    public function columns(int|array $columns = 2): static
    {
        $this->stepColumns = GridVocabulary::normalizeColumns($columns);

        return $this;
    }

    /**
     * v5's 1-indexed position; 1 is omitted. Not bounds-checked, since steps() may come later; the
     * renderer falls back to the first step.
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

    /** Removes the gate entirely, as v5's does: a skippable wizard validates nothing on advance. */
    public function skippable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('skippable', $condition, false);
    }

    public function hiddenLabel(bool|Closure $condition = true): static
    {
        throw new InvalidArgumentException('hiddenLabel() has no renderer support on a wizard: its label is only the progress list\'s accessible name and is never drawn, so there is nothing to hide. Use hiddenLabel() on a Step to show it as an icon only.');
    }

    /**
     * v5's hiddenHeader(): the strip is removed, not hidden. Each panel is labelled by its step
     * button, which lives in the strip, so the renderer swaps to an aria-label from the step's
     * label, as v5 does (a label is always present). Visually hiding the buttons instead would
     * leave one invisible tab stop per step.
     */
    public function hiddenHeader(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('hiddenHeader', $condition, false);
    }

    /**
     * v5's name and shape: the parameter name, with the step's node key as the value, reusing the
     * Tabs query-string machinery.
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
     * v5's name and closure shape. Here the control is a client gesture (a Precognition request,
     * then a local index), so only `label` and `color` travel; an Action carrying anything else is
     * refused by name.
     */
    public function nextAction(?Closure $callback): static
    {
        $this->nextAction = $this->resolveFooterAction('nextAction', $callback, 'forms.wizard_next');

        return $this;
    }

    /**
     * Same shape and refusals as nextAction(). Gray is the default, so `color` travels only when
     * overridden.
     */
    public function previousAction(?Closure $callback): static
    {
        $this->previousAction = $this->resolveFooterAction('previousAction', $callback, 'forms.wizard_previous');

        return $this;
    }

    /**
     * The last step's primary control. Without it, the enclosing Form::submitLabel() or
     * modalSubmitActionLabel() labels the button; when set, this wins, since a form hosting a
     * wizard has exactly that one button.
     */
    public function submitLabel(string|Closure $label): static
    {
        return $this->prop('submitLabel', $label);
    }

    /**
     * The first step's cancel in a modal, as v5 draws one. Always drawn in a modal wizard; this
     * setter renames it (the default word rides `translations`). Outside a modal nothing is drawn:
     * a page's dismiss is wherever the author routes.
     */
    public function cancelLabel(string|Closure $label): static
    {
        return $this->prop('cancelLabel', $label);
    }

    /**
     * Step controls and the error marker's text are always emitted, since whether a step will
     * carry an error is unknown here.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        if ($this->componentChildren() === []) {
            throw new InvalidArgumentException('A wizard needs at least one step; an empty wizard renders a progress list with nothing to walk.');
        }

        foreach ($this->componentChildren() as $step) {
            if ($step instanceof Step) {
                $step->inheritColumns($this->stepColumns);
            }
        }

        $props['translations'] = [
            'next' => $this->chrome('forms.wizard_next'),
            'previous' => $this->chrome('forms.wizard_previous'),
            'hasErrors' => $this->chrome('forms.step_has_errors'),
            'stepProgress' => $this->chrome('forms.wizard_step_progress'),
            'unavailable' => $this->chrome('forms.wizard_unavailable'),
            // Always carried: only the client knows whether a modal will draw the cancel.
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
     * Runs the closure on a default Action and keeps the two props a client gesture can honour.
     * Null clears it, as in v5.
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

    /** An empty name is refused; null turns persistence off. */
    private function assertQueryStringKey(?string $key): ?string
    {
        if ($key === '') {
            throw new InvalidArgumentException('The step query-string parameter name cannot be empty; pass null to stop persisting.');
        }

        return $key;
    }
}
