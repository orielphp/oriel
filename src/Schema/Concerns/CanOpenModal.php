<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Enums\Width;

/**
 * The modal an action opens. v5 keeps this surface in one `CanOpenModal` concern and Oriel follows
 * that topology. Every key is emitted only when set, so an action declaring none of it serializes
 * without a modal.
 */
trait CanOpenModal
{
    /** @var array<string, string|Width|Closure> */
    private array $modal = [];

    private bool|Closure $isModalSlideOver = false;

    /**
     * Null inherits the default, which is true in v5 and here; only an explicit false reaches the
     * wire.
     */
    private bool|Closure|null $closeModalByClickingAway = null;

    private bool|Closure|null $closeModalByEscaping = null;

    /** Each flag keeps its default until set, so a modal asking for none carries none of them. */
    private bool|Closure $isModalHeaderSticky = false;

    private bool|Closure $isModalFooterSticky = false;

    private bool|Closure $hasModalCloseButton = true;

    private bool|Closure $isModalAutofocused = true;

    private bool|Closure $isModalHidden = false;

    private bool|Closure $isModalClickThrough = false;

    private ?bool $hasModalSubmitAction = null;

    private ?bool $hasModalCancelAction = null;

    /** @var list<Component> */
    private array $modalContent = [];

    /** @var list<Component> */
    private array $modalContentFooter = [];

    /** @var list<Action> */
    private array $extraModalFooterActions = [];

    /** Whether the author set this piece of modal chrome, for a preset's default. */
    protected function hasModalChrome(string $key): bool
    {
        return array_key_exists($key, $this->modal);
    }

    public function modalHeading(string|Closure $heading): static
    {
        return $this->setModal('heading', $heading);
    }

    public function modalDescription(string|Closure $description): static
    {
        return $this->setModal('description', $description);
    }

    public function modalWidth(Width|Closure $width): static
    {
        return $this->setModal('width', $width);
    }

    public function modalSubmitActionLabel(string|Closure $label): static
    {
        return $this->setModal('submitLabel', $label);
    }

    public function modalCancelActionLabel(string|Closure $label): static
    {
        return $this->setModal('cancelLabel', $label);
    }

    /**
     * Renders the modal as an edge-anchored panel rather than a centred dialog, v5's name. The
     * renderer swaps the vendored `dialog` for the vendored `sheet`, which wraps the same reka
     * `DialogRoot`, so the focus trap, the dismissal guard and the close transition are shared.
     * v5's `slideOverPosition()` is not ported: the sheet defaults to the end edge.
     */
    public function slideOver(bool|Closure $condition = true): static
    {
        $this->isModalSlideOver = $condition;

        return $this;
    }

    /**
     * Pins the modal's heading while its body scrolls, v5's `stickyModalHeader()`. Worth having on
     * a long form, where the heading says what the fields belong to.
     */
    public function stickyModalHeader(bool|Closure $condition = true): static
    {
        $this->isModalHeaderSticky = $condition;

        return $this;
    }

    public function stickyModalFooter(bool|Closure $condition = true): static
    {
        $this->isModalFooterSticky = $condition;

        return $this;
    }

    /**
     * Takes away the corner close button, v5's `modalCloseButton(false)`. This removes an
     * accessibility affordance and ships anyway, as `closeModalByEscaping()` does: v5 offers it
     * for a forced decision, and the cost sits with the author who asks. Escape and the backdrop
     * still dismiss unless those are opted out too; an author who takes all three away has built a
     * dialog with no way out.
     */
    public function modalCloseButton(bool|Closure $condition = true): static
    {
        $this->hasModalCloseButton = $condition;

        return $this;
    }

    /**
     * Stops the modal moving focus to its first field on open, v5's `modalAutofocus(false)`.
     * Shipped on the close button's reasoning, and costlier to a keyboard reader: focus stays
     * where it was, though the dialog still traps it, so a tab reaches it.
     */
    public function modalAutofocus(bool|Closure $condition = true): static
    {
        $this->isModalAutofocused = $condition;

        return $this;
    }

    /**
     * Keeps the modal's machinery and draws no modal, v5's `modalHidden()`: a confirmation an
     * author wants to skip under a condition without writing two actions. The endpoint, chrome and
     * schema stay declared, and the click fires straight through.
     */
    public function modalHidden(bool|Closure $condition = true): static
    {
        $this->isModalHidden = $condition;

        return $this;
    }

    /**
     * Leaves the page behind the modal usable, v5's `modalClickThrough()`. v5's setter is a plain
     * `bool|Closure|null`, and its render is `aria-modal="false"` with no scroll lock, no focus
     * restore, no focus trap and no overlay element.
     *
     * Closing by clicking away is disabled with it, as in v5: a backdrop that dismisses is what
     * the reader is being given a page to click instead.
     */
    public function modalClickThrough(bool|Closure $condition = true): static
    {
        $this->isModalClickThrough = $condition;

        return $this;
    }

    /**
     * Author-supplied attributes on the modal's own card, v5's `extraModalWindowAttributes()`.
     * Raw: names and values reach the DOM as written. A separate bag from the overlay's, because
     * they are separate elements.
     *
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraModalWindowAttributes(array|Closure $attributes, bool $merge = false): static
    {
        return $this->pushExtraAttributes('modalWindow', $attributes, $merge);
    }

    /**
     * Author-supplied attributes on the backdrop behind the modal, v5's
     * `extraModalOverlayAttributes()`. `modalClickThrough()` removes the backdrop entirely, so a
     * bag declared beside it lands on nothing. v5 has the same hole (its overlay bag sits inside
     * the branch that flag skips), so this is parity.
     *
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraModalOverlayAttributes(array|Closure $attributes, bool $merge = false): static
    {
        return $this->pushExtraAttributes('modalOverlay', $attributes, $merge);
    }

    /**
     * Takes away the modal's submit or cancel control, v5's `modalSubmitAction(false)` and
     * `modalCancelAction(false)`. Only the false half: v5 also accepts an Action, or a closure
     * mutating the built one, which cannot cross the wire and would duplicate
     * `extraModalFooterActions()`. The flag has a use: a modal whose body is a report has nothing
     * to submit.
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
     * Opts out of dismiss-on-backdrop. The in-flight submit guard already blocks a dismissal while
     * a submit is on the wire; this is the always-on version.
     */
    public function closeModalByClickingAway(bool|Closure $condition = true): static
    {
        $this->closeModalByClickingAway = $condition;

        return $this;
    }

    /**
     * Opts out of dismiss-on-Escape, v5's paired flag. A dialog with no keyboard exit is an
     * accessibility cost the author takes deliberately.
     */
    public function closeModalByEscaping(bool|Closure $condition = true): static
    {
        $this->closeModalByEscaping = $condition;

        return $this;
    }

    /**
     * Arbitrary schema in the modal body, above the form. v5 takes a Blade view here; Oriel takes
     * a list of ordinary shipped nodes, so viewing a record in a modal is an Infolist and needs no
     * escape hatch.
     *
     * Content and a form coexist, as in v5 (content, then the schema, then the content footer).
     * Content alone is legal, which is how a read-only modal is written.
     *
     * @param  array<Component>  $components
     */
    public function modalContent(array $components): static
    {
        $this->modalContent = array_values($components);

        return $this->setModalSlot('modal-content', 'modalContent', $components);
    }

    /**
     * The same mechanism below the form, v5's `modalContentFooter()`.
     *
     * @param  array<Component>  $components
     */
    public function modalContentFooter(array $components): static
    {
        $this->modalContentFooter = array_values($components);

        return $this->setModalSlot('modal-content-footer', 'modalContentFooter', $components);
    }

    /**
     * Extra buttons in the modal's footer beside submit and cancel, ordered as v5 orders them:
     * submit, extras, cancel.
     *
     * Only a plain Action is accepted. v5 also allows an ActionGroup; a dropdown inside a dialog
     * is a second portalled overlay with its own focus model, so it is refused. A bulk action is
     * refused because a footer button is not the selection's dispatch site.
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
     * v5's second submit (`CanOpenModal.php:760-766`): a footer button submitting this modal's form
     * with its own arguments merged over this action's, which the handler reads to tell the two
     * apart, as v5's create-another does. Its `keepOpen()` keeps the modal open for the next entry
     * after its own submit, since here the handler cannot hold a modal open.
     *
     * @param  array<string, mixed>|null  $arguments
     */
    public function makeModalSubmitAction(string $name, ?array $arguments = null): Action
    {
        return Action::make(Str::ucfirst(str_replace(['-', '_'], ' ', Str::kebab(Str::before($name, '.')))))
            ->key($name)
            ->button()
            ->color('gray')
            ->arguments($arguments)
            ->submitsModalOf($this);
    }

    /**
     * @return list<Action>
     */
    public function modalFooterActionComponents(): array
    {
        return $this->extraModalFooterActions;
    }

    /**
     * Whether this action opens a modal. Content alone is enough, which makes a read-only modal
     * legal.
     */
    public function opensModal(): bool
    {
        return $this->opensFormModal() || $this->requiresConfirmation || $this->modalContent !== [];
    }

    private function setModal(string $key, string|Width|Closure $value): static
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
     * The author's modal text and width, each closure resolved; a closure resolving to null leaves
     * its key unset, so a confirmation's default still applies.
     *
     * @return array<string, mixed>
     */
    private function resolvedModalChrome(): array
    {
        $chrome = [];

        foreach ($this->modal as $key => $value) {
            $resolved = $this->evaluate($value);

            if ($resolved !== null) {
                $chrome[$key] = $resolved instanceof Width ? $resolved->value : $resolved;
            }
        }

        return $chrome;
    }

    /**
     * The chrome flags, folded into the `modal` prop rather than given props of their own, as
     * prefill and keepOpen are. Only non-defaults are emitted.
     *
     * @return array<string, mixed>
     */
    private function modalFlags(): array
    {
        $on = fn (bool|Closure|null $flag): bool => (bool) $this->evaluate($flag);
        $off = fn (bool|Closure|null $flag): bool => $flag !== null && ! (bool) $this->evaluate($flag);

        $flags = array_filter([
            'slideOver' => $on($this->isModalSlideOver) ? true : null,
            'closeByClickingAway' => $off($this->closeModalByClickingAway) ? false : null,
            'closeByEscaping' => $off($this->closeModalByEscaping) ? false : null,
            'stickyHeader' => $on($this->isModalHeaderSticky) ? true : null,
            'stickyFooter' => $on($this->isModalFooterSticky) ? true : null,
            'closeButton' => $off($this->hasModalCloseButton) ? false : null,
            'autofocus' => $off($this->isModalAutofocused) ? false : null,
            'hidden' => $on($this->isModalHidden) ? true : null,
            'clickThrough' => $on($this->isModalClickThrough) ? true : null,
            'submitAction' => $this->hasModalSubmitAction === false ? false : null,
            'cancelAction' => $this->hasModalCancelAction === false ? false : null,
        ], static fn (?bool $flag): bool => $flag !== null);

        // The two attribute bags ride the same chrome object as every other modal key.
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
     * Every modal capability needs a modal to sit in. Checked at serialization so declaration
     * order stays free.
     */
    private function assertModalCapabilitiesHaveAModal(): void
    {
        $setters = ['heading' => 'modalHeading()', 'description' => 'modalDescription()', 'width' => 'modalWidth()', 'submitLabel' => 'modalSubmitActionLabel()', 'cancelLabel' => 'modalCancelActionLabel()'];

        $declared = [
            ...array_values(array_intersect_key($setters, $this->modal)),
            ...array_keys(array_filter([
                'slideOver()' => $this->isModalSlideOver !== false,
                'closeModalByClickingAway()' => $this->closeModalByClickingAway !== null,
                'closeModalByEscaping()' => $this->closeModalByEscaping !== null,
                'stickyModalHeader()' => $this->isModalHeaderSticky !== false,
                'stickyModalFooter()' => $this->isModalFooterSticky !== false,
                'modalCloseButton()' => $this->hasModalCloseButton !== true,
                'modalAutofocus()' => $this->isModalAutofocused !== true,
                'modalHidden()' => $this->isModalHidden !== false,
                'modalClickThrough()' => $this->isModalClickThrough !== false,
                'modalSubmitAction()' => $this->hasModalSubmitAction !== null,
                'modalCancelAction()' => $this->hasModalCancelAction !== null,
                'extraModalWindowAttributes()' => $this->hasExtraAttributeSlot('modalWindow'),
                'extraModalOverlayAttributes()' => $this->hasExtraAttributeSlot('modalOverlay'),
                'modalContentFooter()' => $this->modalContentFooter !== [],
                'extraModalFooterActions()' => $this->extraModalFooterActions !== [],
            ])),
        ];

        if ($declared === [] || $this->opensModal()) {
            return;
        }

        throw new InvalidArgumentException(sprintf('%s applies to an action that opens a modal, so declare a schema(), a requiresConfirmation(), or a modalContent().', implode(' and ', $declared)));
    }
}
