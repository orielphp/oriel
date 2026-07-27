<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;

/**
 * A multi-step action modal (ADR-0041 S1), mirroring the verified Filament v5
 * `Actions\Concerns\HasWizard`, whose `steps()` sets a wizard flag and then
 * calls `schema($steps)`. Oriel does the same thing one layer further: the steps
 * become a single `Wizard` node and THAT becomes the schema, so `steps()`
 * inherits every guard a form modal already has (it needs `action()`, it refuses
 * `url()`, it refuses `requiresConfirmation()`, it accepts `prefill()` and
 * `keepOpen()`) with no second copy of any of them.
 *
 * v5's companion `startOnStep()` and `skippableSteps()` are not duplicated onto
 * the action. They belong to the wizard, and the wizard is reachable: configure
 * a `Wizard::make($steps)` and pass it to `schema()` instead. One spelling per
 * capability.
 */
trait HasWizard
{
    private bool $isWizard = false;

    /**
     * The modal body as an ordered, gated wizard. Exactly one wizard node is
     * serialized as the whole body, and that is a guarantee rather than an
     * accident: the renderer infers "the body owns the footer" from a lone
     * wizard root, which only holds because schema() and steps() refuse each
     * other in both directions.
     *
     * @param  array<Step>  $steps
     */
    public function steps(array $steps): static
    {
        if ($this->isWizard) {
            throw new InvalidArgumentException('An action declares steps() once; call it with every step rather than twice.');
        }

        if ($this->hasForm) {
            throw new InvalidArgumentException('An action declares either steps() or schema(), not both, because the steps ARE the modal body.');
        }

        // The wizard validates its own children first, so a bad step is reported
        // as a step problem rather than as a mystery inside the action's schema.
        $wizard = Wizard::make($steps);

        // Through schema() rather than around it: that is what applies the
        // existing url()/confirmation guards and sets the form marker, so a
        // stepped action is a form modal in every respect the rest of the class
        // already understands. The flag is set afterwards, because schema()
        // refuses to run on an action that is already a wizard.
        $this->schema([$wizard]);

        $this->isWizard = true;

        return $this;
    }

    public function isWizard(): bool
    {
        return $this->isWizard;
    }

    /**
     * v5 does not refuse a wizard beside extra footer actions, it SILENTLY DROPS
     * them: `CanOpenModal::getModalFooterActions()` returns `[]` whenever
     * `isWizard()`, because the wizard renders its own footer. Reproducing that
     * would ship a call which compiles, serializes, and does nothing, the
     * inert-control defect the project doctrine refuses to mirror, so Oriel
     * refuses instead. Checked at serialization so declaration order is free.
     */
    private function assertWizardOwnsItsFooter(): void
    {
        if (! $this->isWizard || $this->extraModalFooterActions === []) {
            return;
        }

        throw new InvalidArgumentException('An action with steps() cannot also declare extraModalFooterActions(): the wizard owns the modal footer, because that is where its Back and Next controls live. v5 accepts the pairing and then discards the extra actions; here it is refused rather than ignored.');
    }
}
