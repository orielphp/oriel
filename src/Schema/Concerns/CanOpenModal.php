<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Enums\Width;

/**
 * The modal an action opens (ADR-0018, extended by ADR-0040 M1 and M2).
 * Filament v5 keeps this whole surface in one `CanOpenModal` concern and Oriel
 * follows the topology (ADR-0016).
 *
 * The chrome setters move here unchanged from Action. What ADR-0040 adds is the
 * presentation flag (`slideOver`), the two dismissal flags, and the three body
 * and footer slots. Everything is emitted only when set, so an action that
 * declares none of it serializes exactly as it always did.
 */
trait CanOpenModal
{
    /** @var array<string, string> */
    private array $modal = [];

    private bool $isModalSlideOver = false;

    /**
     * Null is "inherit the default", which is true in v5 (`ModalComponent`'s
     * statics) and true here. Only an explicit false reaches the wire, so the
     * omitted state reads as dismissable.
     */
    private ?bool $closeModalByClickingAway = null;

    private ?bool $closeModalByEscaping = null;

    /** @var list<Component> */
    private array $modalContent = [];

    /** @var list<Component> */
    private array $modalContentFooter = [];

    /** @var list<Action> */
    private array $extraModalFooterActions = [];

    public function modalHeading(string $heading): static
    {
        return $this->setModal('heading', $heading);
    }

    public function modalDescription(string $description): static
    {
        return $this->setModal('description', $description);
    }

    public function modalWidth(Width $width): static
    {
        return $this->setModal('width', $width->value);
    }

    public function modalSubmitActionLabel(string $label): static
    {
        return $this->setModal('submitLabel', $label);
    }

    public function modalCancelActionLabel(string $label): static
    {
        return $this->setModal('cancelLabel', $label);
    }

    /**
     * Render the modal as an edge-anchored panel rather than a centred dialog
     * (ADR-0040 M1). v5 spells it the same way, and its slide-over is the same
     * markup with different CSS; Oriel's renderer swaps the vendored `dialog`
     * for the vendored `sheet`, which wraps the identical reka `DialogRoot`, so
     * the focus trap, the dismissal guard, and the close transition are shared.
     *
     * v5's `slideOverPosition()` is not ported: the vendored sheet defaults to
     * the end edge and a position token is a second decision with no demand yet.
     */
    public function slideOver(bool $condition = true): static
    {
        $this->isModalSlideOver = $condition;

        return $this;
    }

    /**
     * Opt out of dismiss-on-backdrop (ADR-0040 M1). The in-flight submit guard
     * (ADR-0018 amendment A5) already blocks a dismissal while a submit is on
     * the wire; this is the author-declared, always-on version.
     */
    public function closeModalByClickingAway(bool $condition = true): static
    {
        $this->closeModalByClickingAway = $condition;

        return $this;
    }

    /**
     * Opt out of dismiss-on-Escape, v5's paired flag.
     *
     * Recorded at the ADR-0040 checkpoint: the recommendation was NOT to port
     * this one, because a dialog with no keyboard exit is an accessibility
     * defect and the in-flight guard already covers the case the flag is
     * usually reached for. The maintainer elected exact v5 parity, so it ships,
     * and the accessibility cost is the author's to take deliberately.
     */
    public function closeModalByEscaping(bool $condition = true): static
    {
        $this->closeModalByEscaping = $condition;

        return $this;
    }

    /**
     * Arbitrary schema in the modal body, above the form (ADR-0040 M2).
     *
     * v5 takes a Blade view here. Oriel cannot, and the v-html reading the
     * parity report predicted was rejected on sight, so the row is reframed
     * rather than ported: the body is a list of ordinary shipped nodes, which
     * makes "view a record in a modal" expressible through an Infolist and
     * needs no escape hatch at all.
     *
     * Content and a form coexist, which is v5's own semantics rather than an
     * Oriel choice: `action-modal.blade.php` renders `getModalContent()`, then
     * the schema, then `getModalContentFooter()`. Content alone is legal too,
     * which is how a read-only modal is written.
     *
     * @param  array<Component>  $components
     */
    public function modalContent(array $components): static
    {
        $this->modalContent = array_values($components);

        return $this->setModalSlot('modal-content', 'modalContent', $components);
    }

    /**
     * The same mechanism below the form, matching v5's `modalContentFooter()`
     * (its `modalFooter()` is deprecated in favour of that name at v5.6.7).
     *
     * @param  array<Component>  $components
     */
    public function modalContentFooter(array $components): static
    {
        $this->modalContentFooter = array_values($components);

        return $this->setModalSlot('modal-content-footer', 'modalContentFooter', $components);
    }

    /**
     * Extra buttons in the modal's action footer, beside submit and cancel
     * (ADR-0040 M3). v5 orders them submit, extras, cancel, and Oriel renders
     * them in that order.
     *
     * Only a plain Action is accepted. v5 also allows an ActionGroup here;
     * Oriel refuses it for the same reason submenus stay deferred (ADR-0015
     * D2), namely that a dropdown inside a dialog is a second portalled overlay
     * with its own focus model. A bulk action is refused because a footer
     * button is not the selection's dispatch site.
     *
     * @param  array<Component>  $actions
     */
    public function extraModalFooterActions(array $actions): static
    {
        foreach ($actions as $action) {
            if (! $action instanceof Action || $action->type() !== 'action') {
                throw new InvalidArgumentException('extraModalFooterActions() accepts plain Action components only: an ActionGroup would open a second portalled overlay inside the dialog, and a BulkAction is dispatched from the toolbar, not a modal footer.');
            }
        }

        $this->extraModalFooterActions = array_values($actions);

        return $this->setModalSlot('modal-footer-actions', 'extraModalFooterActions', $actions);
    }

    /**
     * @return list<Action>
     */
    public function modalFooterActionComponents(): array
    {
        return $this->extraModalFooterActions;
    }

    /**
     * Whether this action opens a modal at all. Content alone is enough, which
     * is what makes a read-only modal legal.
     */
    public function opensModal(): bool
    {
        return $this->opensFormModal() || $this->requiresConfirmation || $this->modalContent !== [];
    }

    private function setModal(string $key, string $value): static
    {
        $this->modal[$key] = $value;

        return $this;
    }

    /**
     * @param  array<Component>  $components
     */
    private function setModalSlot(string $slot, string $setter, array $components): static
    {
        if ($this->hasProp('url')) {
            throw new InvalidArgumentException(sprintf('%s() belongs to a modal, so it cannot sit on a url() action, which navigates instead of opening one.', $setter));
        }

        return $this->slot($slot, $components);
    }

    /**
     * The chrome keys ADR-0040 adds, folded into the existing `modal` prop
     * rather than given props of their own, exactly as prefill and keepOpen
     * were (ADR-0018 amendment A4). Only non-defaults are emitted.
     *
     * @return array<string, mixed>
     */
    private function modalFlags(): array
    {
        $flags = [];

        if ($this->isModalSlideOver) {
            $flags['slideOver'] = true;
        }

        if ($this->closeModalByClickingAway === false) {
            $flags['closeByClickingAway'] = false;
        }

        if ($this->closeModalByEscaping === false) {
            $flags['closeByEscaping'] = false;
        }

        return $flags;
    }

    /**
     * Every ADR-0040 modal capability needs a modal to sit in. Checked at
     * serialization rather than in the setters, so declaration order stays
     * free, the same discipline the prefill and keepOpen guards use.
     */
    private function assertModalCapabilitiesHaveAModal(): void
    {
        $declared = [];

        if ($this->isModalSlideOver) {
            $declared[] = 'slideOver()';
        }

        if ($this->closeModalByClickingAway !== null) {
            $declared[] = 'closeModalByClickingAway()';
        }

        if ($this->closeModalByEscaping !== null) {
            $declared[] = 'closeModalByEscaping()';
        }

        if ($this->modalContentFooter !== []) {
            $declared[] = 'modalContentFooter()';
        }

        if ($this->extraModalFooterActions !== []) {
            $declared[] = 'extraModalFooterActions()';
        }

        if ($declared === [] || $this->opensModal()) {
            return;
        }

        throw new InvalidArgumentException(sprintf('%s applies to an action that opens a modal, so declare a schema(), a requiresConfirmation(), or a modalContent().', implode(' and ', $declared)));
    }
}
