<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;

/**
 * A multi-step action modal. The steps become a single `Wizard` node and that becomes the schema,
 * so `steps()` inherits every form-modal guard (it needs `action()`, refuses `url()` and
 * `requiresConfirmation()`, accepts `prefill()` and `keepOpen()`).
 *
 * `startOnStep()` and `skippableSteps()` are not duplicated onto the action: configure a
 * `Wizard::make($steps)` and pass it to `schema()` instead.
 */
trait HasWizard
{
    private bool $isWizard = false;

    /**
     * The modal body as an ordered, gated wizard. Exactly one wizard node is the whole body: the
     * renderer infers that the body owns the footer from a lone wizard root, which holds because
     * schema() and steps() refuse each other both ways.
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

        // The wizard validates its own children first, so a bad step reports as a step problem.
        $wizard = Wizard::make($steps);

        // Through schema() so the url() and confirmation guards apply and the form marker is set.
        // The flag is set afterwards, because schema() refuses an action that is already a wizard.
        $this->schema([$wizard]);

        $this->isWizard = true;

        return $this;
    }

    public function isWizard(): bool
    {
        return $this->isWizard;
    }

    /**
     * Extra footer actions beside a wizard would do nothing, so they are refused. Checked at
     * serialization so declaration order is free.
     */
    private function assertWizardOwnsItsFooter(): void
    {
        if (! $this->isWizard || $this->extraModalFooterActions === []) {
            return;
        }

        throw new InvalidArgumentException('An action with steps() cannot also declare extraModalFooterActions(): the wizard owns the modal footer, because that is where its Back and Next controls live. v5 accepts the pairing and then discards the extra actions; here it is refused rather than ignored.');
    }
}
