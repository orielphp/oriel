<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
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

    /**
     * ADR-0082's modal chrome tail. Each is a nullable or false-defaulted flag
     * so a modal that asks for none stays byte identical on the wire.
     */
    private bool $isModalHeaderSticky = false;

    private bool $isModalFooterSticky = false;

    private bool $hasModalCloseButton = true;

    private bool $isModalAutofocused = true;

    private bool $isModalHidden = false;

    private bool $isModalClickThrough = false;

    private ?bool $hasModalSubmitAction = null;

    private ?bool $hasModalCancelAction = null;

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
     * Pin the modal's heading block while its body scrolls (ADR-0082), v5's
     * `stickyModalHeader()`. Worth having on a long form, where the heading is
     * the only thing saying what the fields belong to.
     */
    public function stickyModalHeader(bool $condition = true): static
    {
        $this->isModalHeaderSticky = $condition;

        return $this;
    }

    /** Pin the footer's actions while the body scrolls (ADR-0082). */
    public function stickyModalFooter(bool $condition = true): static
    {
        $this->isModalFooterSticky = $condition;

        return $this;
    }

    /**
     * Take away the corner close button (ADR-0082), v5's
     * `modalCloseButton(false)`.
     *
     * THIS REMOVES AN ACCESSIBILITY AFFORDANCE, and it ships anyway, on the
     * maintainer's 2026-09-17 verdict and on the precedent
     * `closeModalByEscaping()` set beside it: v5 offers it, it is not a defect
     * of v5's to fix but a deliberate author choice with a legitimate use (a
     * forced decision), and the cost sits with the author who asks for it.
     * Escape and the backdrop still dismiss unless those are opted out too, and
     * an author who takes all three away has built a dialog with no way out,
     * which is their decision to make loudly rather than ours to prevent.
     */
    public function modalCloseButton(bool $condition = true): static
    {
        $this->hasModalCloseButton = $condition;

        return $this;
    }

    /**
     * Stop the modal moving focus to its first field on open (ADR-0082), v5's
     * `modalAutofocus(false)`. Shipped on the same verdict and the same
     * reasoning as the close button, and it is the more expensive of the two to
     * a keyboard reader: without it, focus stays where it was and the reader
     * tabs blind into a dialog nothing moved them to. The dialog still traps
     * focus, so the tab does reach it.
     */
    public function modalAutofocus(bool $condition = true): static
    {
        $this->isModalAutofocused = $condition;

        return $this;
    }

    /**
     * Keep the modal's machinery and draw no modal (ADR-0082), v5's
     * `modalHidden()`. The use is a confirmation an author wants to skip under
     * a condition without writing two actions: the endpoint, the chrome and
     * the schema stay declared, and the click fires straight through.
     */
    public function modalHidden(bool $condition = true): static
    {
        $this->isModalHidden = $condition;

        return $this;
    }

    /**
     * Leave the page behind the modal usable, v5's `modalClickThrough()`.
     *
     * ADR-0082 filed this as blocked on the `extraAttributes()` decision, and
     * that was wrong: the two are unrelated. v5's setter is a plain
     * `bool|Closure|null` (`actions/src/Concerns/CanOpenModal.php:105` at
     * v5.8.2, `7f52d19`) and its render is five behaviours plus a class, with
     * no attribute bag anywhere — `aria-modal="false"`, no scroll lock, no
     * focus restore, no focus trap, no overlay element
     * (`support/resources/views/components/modal/index.blade.php:130,136-137,
     * 164,168,186`). The bag that does appear on that page,
     * `$extraModalOverlayAttributeBag` at `:171`, sits INSIDE the branch this
     * flag skips, which is the likeliest source of the misreading. Corrected
     * and built at the 2026-09-18 decision sitting.
     *
     * CLOSING BY CLICKING AWAY IS SILENTLY DISABLED with it, which is v5's own
     * behaviour (`index.blade.php:87-92`) rather than a simplification: a
     * backdrop that dismisses is exactly what a reader is being given a page
     * to click instead.
     */
    public function modalClickThrough(bool $condition = true): static
    {
        $this->isModalClickThrough = $condition;

        return $this;
    }

    /**
     * Author-supplied attributes on the modal's own card (ADR-0085), v5's
     * `extraModalWindowAttributes()`. RAW, per ADR-0083 D1: the names and the
     * values reach the DOM as written.
     *
     * A SEPARATE BAG FROM THE OVERLAY'S, because they are separate elements and
     * an author reaching the card is not reaching the backdrop. Folding them
     * would be the one merge this channel must not make.
     *
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraModalWindowAttributes(array|Closure $attributes, bool $merge = false): static
    {
        return $this->pushExtraAttributes('modalWindow', $attributes, $merge);
    }

    /**
     * Author-supplied attributes on the backdrop behind the modal (ADR-0085),
     * v5's `extraModalOverlayAttributes()`.
     *
     * THE OVERLAY IS NOT ALWAYS DRAWN, and this setter does not pretend
     * otherwise: `modalClickThrough()` takes the backdrop away entirely, which
     * is reka's own gating rather than a class (ADR-0083), so a bag declared
     * beside it lands on nothing. v5 has the same hole from the other side —
     * its `$extraModalOverlayAttributeBag` sits inside the branch that flag
     * skips (`index.blade.php:171`) — so this is parity rather than a divergence,
     * and it is written down here because it is the kind of silence a reader of
     * either codebase would otherwise have to find by experiment.
     *
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraModalOverlayAttributes(array|Closure $attributes, bool $merge = false): static
    {
        return $this->pushExtraAttributes('modalOverlay', $attributes, $merge);
    }

    /**
     * Take away the modal's submit or cancel control (ADR-0082), v5's
     * `modalSubmitAction(false)` / `modalCancelAction(false)`.
     *
     * ONLY THE FALSE HALF. v5's setters also accept an Action, or a closure
     * handed the built one to mutate, which is the shape ADR-0046/0053 refuses:
     * a closure cannot cross the wire, and an Action-valued footer control
     * would be a second way to say what `extraModalFooterActions()` already
     * says. What is left is the half that is a flag, and it is the half with a
     * use: a modal whose body is a report rather than a form has nothing to
     * submit.
     */
    public function modalSubmitAction(bool $condition): static
    {
        if ($condition !== false) {
            throw new InvalidArgumentException('modalSubmitAction() accepts only false, which removes the control. To change its words use modalSubmitActionLabel(); to add a control beside it use extraModalFooterActions(). An Action-valued override is refused (ADR-0046/0053): a closure cannot cross the wire.');
        }

        $this->hasModalSubmitAction = false;

        return $this;
    }

    /** @see self::modalSubmitAction() */
    public function modalCancelAction(bool $condition): static
    {
        if ($condition !== false) {
            throw new InvalidArgumentException('modalCancelAction() accepts only false, which removes the control. To change its words use modalCancelActionLabel(); to add a control beside it use extraModalFooterActions().');
        }

        $this->hasModalCancelAction = false;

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

        // ADR-0082's tail. Every one is emitted only at its non-default, so a
        // modal that asks for none of them carries none of them.
        if ($this->isModalHeaderSticky) {
            $flags['stickyHeader'] = true;
        }

        if ($this->isModalFooterSticky) {
            $flags['stickyFooter'] = true;
        }

        if (! $this->hasModalCloseButton) {
            $flags['closeButton'] = false;
        }

        if (! $this->isModalAutofocused) {
            $flags['autofocus'] = false;
        }

        if ($this->isModalHidden) {
            $flags['hidden'] = true;
        }

        if ($this->isModalClickThrough) {
            $flags['clickThrough'] = true;
        }

        if ($this->hasModalSubmitAction === false) {
            $flags['submitAction'] = false;
        }

        if ($this->hasModalCancelAction === false) {
            $flags['cancelAction'] = false;
        }

        // ADR-0085's two bags, folded into the same chrome object as every
        // other modal key rather than given props of their own, which is the
        // ADR-0018 amendment A4 placement prefill and keepOpen already take.
        $window = $this->resolvedExtraAttributes('modalWindow');

        if ($window !== []) {
            $flags['windowAttributes'] = (object) $window;
        }

        $overlay = $this->resolvedExtraAttributes('modalOverlay');

        if ($overlay !== []) {
            $flags['overlayAttributes'] = (object) $overlay;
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

        if ($this->isModalClickThrough) {
            $declared[] = 'modalClickThrough()';
        }

        if ($this->hasExtraAttributeSlot('modalWindow')) {
            $declared[] = 'extraModalWindowAttributes()';
        }

        if ($this->hasExtraAttributeSlot('modalOverlay')) {
            $declared[] = 'extraModalOverlayAttributes()';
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
