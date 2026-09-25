<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanDeselectRecordsAfterCompletion;
use Oriel\Oriel\Schema\Concerns\CanOpenModal;
use Oriel\Oriel\Schema\Concerns\CanReevaluateModal;
use Oriel\Oriel\Schema\Concerns\HasLabel;
use Oriel\Oriel\Schema\Concerns\HasParentActions;
use Oriel\Oriel\Schema\Concerns\HasWizard;
use Oriel\Oriel\Schema\Concerns\InteractsWithSelectedRecords;
use Oriel\Oriel\Schema\Support\KeyBinding;
use Oriel\Oriel\Schema\Support\PlaceholderScope;

/**
 * A button node (ADR-0008, ADR-0018). On click it either navigates with url()
 * or submits with action(), and those two stay mutually exclusive. An action()
 * button additionally opens a modal when it declares a confirmation
 * (requiresConfirmation()) or an inline form (schema()), following Filament,
 * where schema() defines the form and action() is the submit target. Modal
 * chrome, its heading, description, and width, is unified under one "modal"
 * prop whether the modal is a confirmation or a form (ADR-0018 D8); "confirm"
 * is then a marker selecting the confirmation treatment.
 */
class Action extends Component
{
    use CanDeselectRecordsAfterCompletion;
    use CanOpenModal;
    use CanReevaluateModal;
    use HasLabel;
    use HasParentActions;
    use HasWizard;
    use InteractsWithSelectedRecords;

    private bool $requiresConfirmation = false;

    private bool $hasForm = false;

    /** @var bool|string|array<string, mixed>|Closure|null */
    private bool|string|array|Closure|null $prefill = null;

    private bool $keepOpen = false;

    private ?string $variant = null;

    /**
     * ADR-0082. `outlined` is a TREATMENT rather than a third variant value:
     * v5 keeps it orthogonal to button/link (an outlined button is still a
     * button), so folding it into $variant would make the two settable only one
     * at a time and lose the pairing an author writes.
     */
    private bool $outlined = false;

    /** @var list<string> */
    private array $keyBindings = [];

    private string|int|float|null $badge = null;

    private ?string $badgeColor = null;

    private ?PlaceholderScope $placeholderScope = null;

    private ?Closure $visibleForRecord = null;

    private ?Closure $hiddenForRecord = null;

    /**
     * The label is the visible button text and comes first, following Heading
     * and Badge where the make() argument is display content, not a separate
     * identifier.
     */
    public static function make(?string $label = null): static
    {
        // `static::` rather than `self::`, matching Component::make(). `self::`
        // resolves the method in THIS class's scope, so a subclass overriding
        // instantiate() was never dispatched to and its defaults never ran
        // (found by ADR-0080's presets, which set theirs there so an
        // application's configureUsing() still wins). No subclass overrode it
        // before, so this changes no existing behaviour.
        $action = static::instantiate();

        if ($label !== null) {
            $action->label($label);
        }

        $action->configure();

        return $action;
    }

    /**
     * Navigation: the button performs a GET to this url. Mutually exclusive
     * with action(), and with a modal form, since a form submits through
     * action() rather than navigating.
     */
    public function url(string|Closure $url): static
    {
        $this->guardExclusive('action');

        if ($this->hasForm) {
            throw new InvalidArgumentException('An action with a modal form submits through action(), so it cannot also navigate with url().');
        }

        return $this->prop('url', $url);
    }

    /**
     * Opt-in: a url action opens in a new tab. Omitted when false per
     * canonical form.
     */
    public function openUrlInNewTab(bool $condition = true): static
    {
        return $condition ? $this->prop('urlInNewTab', true) : $this;
    }

    /**
     * The effectful path: the button posts to this url and the server route
     * does the work. Mutually exclusive with url(). When the action also
     * declares a schema(), this is the route its modal form submits to.
     */
    public function action(string|Closure $url): static
    {
        $this->guardExclusive('url');

        return $this->prop('action', $url);
    }

    /**
     * An inline modal form, following Filament: the schema is the form and
     * action() is where it submits, so the two coexist. A form submits through
     * action(), so it forbids url(), and an action opens either a confirmation
     * or a form in v1, not both. The fields serialize as the node's children,
     * through the ordinary pipeline, so field visibility and closures resolve
     * exactly as they do anywhere else.
     *
     * @param  array<Component>  $components
     */
    public function schema(array $components): static
    {
        if ($this->isWizard) {
            throw new InvalidArgumentException('An action declares either steps() or schema(), not both, because the steps ARE the modal body.');
        }

        if ($this->hasProp('url')) {
            throw new InvalidArgumentException('An action with a modal form submits through action(), so it cannot also navigate with url().');
        }

        if ($this->requiresConfirmation) {
            throw new InvalidArgumentException('An action opens either a confirmation or a form modal, not both.');
        }

        $this->hasForm = $components !== [];

        return parent::schema($components);
    }

    /**
     * The button commits its enclosing form through that form's non-navigating
     * save endpoint (ADR-0068 D4), instead of navigating or posting to a url of
     * its own. This is the trigger three of the audit's four consumers use: the
     * entry form's "Save and next", the judging screen's Next and Previous, and
     * the checkout's discount apply are all a button that writes and stays.
     *
     * It carries NO url, and that is the point: the endpoint belongs to the form,
     * declared once by `Form::saveUsing()`, so two buttons saving the same form
     * cannot disagree about where it writes. That makes this a THIRD click
     * behaviour alongside url() and action(), and it is guarded exclusive with
     * both for the same reason they are guarded against each other.
     */
    public function savesForm(bool $condition = true): static
    {
        if (! $condition) {
            return $this;
        }

        foreach (['url', 'action'] as $conflicting) {
            if ($this->hasProp($conflicting)) {
                throw new InvalidArgumentException('An action that saves its form has no url of its own: the endpoint is the form\'s, declared by Form::saveUsing().');
            }
        }

        return $this->prop('savesForm', true);
    }

    public function savesEnclosingForm(): bool
    {
        return $this->propValue('savesForm') === true;
    }

    /**
     * Guards the url()/action() exclusivity: an action carries exactly one
     * click behaviour, so setting the second when the first is present is
     * author misuse and fails fast.
     *
     * savesForm() is the third behaviour and guards itself in both directions,
     * since it is reached from either side.
     */
    private function guardExclusive(string $conflicting): void
    {
        if ($this->hasProp('savesForm')) {
            throw new InvalidArgumentException('An action that saves its form has no url of its own: the endpoint is the form\'s, declared by Form::saveUsing().');
        }

        if ($this->hasProp($conflicting)) {
            throw new InvalidArgumentException('An action declares either url() or action(), never both.');
        }
    }

    /**
     * "post" is the wire default, so only a non-default verb is emitted. For a
     * modal form this is the verb it submits with. Mirrors Form::method().
     */
    public function method(string $method): static
    {
        return $this->propUnless('method', $method, 'post');
    }

    /**
     * A Filament color name. "primary" is the default action color and renders
     * the default button variant, so it is omitted, the same canonical rule
     * that omits a "post" method.
     */
    public function color(string $color): static
    {
        return $this->propUnless('color', $color, 'primary');
    }

    /**
     * A disabled action is the non-default; emitted only when true.
     */
    public function disabled(bool $condition = true): static
    {
        return $condition ? $this->prop('disabled', true) : $this;
    }

    /**
     * PER-RECORD visibility for a row action (ADR-0080 D1), which is a
     * different question from visible() and deliberately a different setter.
     *
     * visible()/hidden() decide whether a component serializes AT ALL, once,
     * when a parent places it into its children. A row action is serialized
     * ONCE for the whole table (Table's recordActions prop) and then drawn
     * against every row, so a condition that varies BY RECORD cannot live
     * there: by the time rows exist the action node is already built. v5 has
     * no such split because its action is re-evaluated per row inside a warm
     * Livewire component; Oriel's answer is to keep the once-only gate and add
     * a per-row one beside it, whose result rides the row rather than the node.
     *
     * The closure is evaluated with the record injected as `record`, once per
     * row, and its result is collected into the row's reserved hidden-actions
     * key rather than changing the serialized action.
     */
    public function visibleForRecord(Closure $callback): static
    {
        $this->visibleForRecord = $callback;

        return $this;
    }

    /**
     * The inverse of visibleForRecord(), kept as its own condition for the same
     * reason hidden() is kept beside visible(): a preset reads better saying
     * what it hides. v5's own family splits exactly here, with RestoreAction
     * and ForceDeleteAction using visible() and DeleteAction using hidden().
     */
    public function hiddenForRecord(Closure $callback): static
    {
        $this->hiddenForRecord = $callback;

        return $this;
    }

    /**
     * Whether this action asked any per-record question at all. The table
     * checks this before it walks rows, so a table whose actions are all
     * record-blind pays nothing and emits no reserved key.
     */
    public function hasRecordVisibility(): bool
    {
        return $this->visibleForRecord !== null || $this->hiddenForRecord !== null;
    }

    /**
     * Both conditions resolved against one record, mirroring isVisible()'s
     * shape: visible AND not hidden. An unset condition does not vote.
     */
    public function isVisibleForRecord(mixed $record): bool
    {
        $bag = ['record' => $record];

        if ($this->visibleForRecord !== null && ! (bool) $this->evaluate($this->visibleForRecord, $bag)) {
            return false;
        }

        return ! ($this->hiddenForRecord !== null && (bool) $this->evaluate($this->hiddenForRecord, $bag));
    }

    /**
     * Refused: the renderer draws an action's button from label(), and Action
     * carries no icon() API at all to fall back on, so a suppressed label
     * would leave an invisible control. v5 renders an icon-only button from
     * hiddenLabel(), which Oriel cannot express until an icon surface lands
     * on Action; ActionGroup's trigger is refused for the same reason.
     */
    public function hiddenLabel(bool|Closure $condition = true): static
    {
        throw new InvalidArgumentException('hiddenLabel() has no renderer support on an action: the button is drawn from label() and Action has no icon() API to fall back on, so hiding the label would leave an invisible control. An icon surface on Action has to land first.');
    }

    /**
     * Opt-in confirmation gate. On the wire the modal chrome travels in the
     * "modal" prop and "confirm" is the marker whose presence requires
     * confirmation (ADR-0018 D8). An action opens either a confirmation or a
     * form modal in v1, not both.
     */
    public function requiresConfirmation(bool $condition = true): static
    {
        if ($condition && $this->hasForm) {
            throw new InvalidArgumentException('An action opens either a confirmation or a form modal, not both.');
        }

        $this->requiresConfirmation = $condition;

        return $this;
    }

    /**
     * Opt in prefill for a form modal (ADR-0018 amendment A2/A4, widened by
     * ADR-0065 D1). Left unset the modal opens instantly on the schema's field
     * defaults with no fetch. The bare marker fetches the action's own url with a
     * content negotiated GET, the one-route edit pattern; a string, or a closure
     * that returns one, fetches that url instead.
     *
     * An ARRAY is the literal mode: the data is carried inline on the node and the
     * modal opens on it with no round trip at all. This is what Filament spells
     * `fillForm([...])`, and the verb stays prefill() because one setter now holds
     * both readings, exactly as v5 holds both of its own on one `mountUsing` slot
     * (`fillForm()` IS a `mountUsing()` call, verified at v5.7.6
     * `packages/actions/src/Concerns/CanBeMounted.php`). Holding one slot is what
     * makes "a literal and a url together" unrepresentable rather than refused:
     * there is no both-state to guard, and a later call replaces an earlier one
     * the way every other fluent setter does.
     *
     * Nested data rides: v5's `Schema::fill()` writes an array through
     * `data_set()` and keeps its hierarchy, so a repeater's rows are legal here.
     * An empty array emits nothing, matching the empty-string case, since
     * prefilling with no values is what declaring no prefill already does.
     *
     * A literal cannot depend on a table selection, because the server resolves it
     * when the node serialises and a selection is made afterwards on the client. A
     * bulk action wanting the selection uses the ADR-0050 selection-carrying GET,
     * which is the url mode.
     *
     * Meaningful only on a form modal; guarded in resolveProps() so it may be
     * declared before schema() in the chain.
     *
     * @param  bool|string|array<string, mixed>|Closure  $prefill
     */
    public function prefill(bool|string|array|Closure $prefill = true): static
    {
        $this->prefill = $prefill;

        return $this;
    }

    /**
     * Keep a form modal open after a successful submit, for a create-another
     * flow (ADR-0018 amendment A1/A3). The default is to close on success, so
     * this is the opt-out; it is Oriel's extension for the keep-open Filament has
     * no setter for, named under the modalSubmitActionLabel precedent. Meaningful
     * only on a form modal. Omitted when false per canonical form.
     */
    public function keepOpen(bool $condition = true): static
    {
        $this->keepOpen = $condition;

        return $this;
    }

    /**
     * Renders as a solid button, Filament's `button()` (ADR-0035 N3c). The wire
     * key is emitted only when an author is explicit, so every action that has
     * ever shipped keeps its context's own default: a button on a page or a row,
     * a link inside a toast, which is where v5 applies its own LINK default.
     */
    public function button(): static
    {
        $this->variant = 'button';

        return $this;
    }

    /**
     * Renders as a text link, Filament's `link()`.
     */
    public function link(): static
    {
        $this->variant = 'link';

        return $this;
    }

    /**
     * Draws the button as an outline rather than a solid (ADR-0082), v5's
     * `outlined()`. Orthogonal to button()/link(): an outlined link is
     * meaningless, so the renderer ignores it there rather than refusing the
     * pair, which is v5's own tolerance.
     *
     * The COLOUR survives it. v5's outlined button keeps its colour in the
     * border and the text; this design system's `outline` variant is colour
     * neutral, so the renderer applies the colour's own foreground class on top
     * rather than letting a danger action come out grey.
     */
    public function outlined(bool $condition = true): static
    {
        $this->outlined = $condition;

        return $this;
    }

    /**
     * Keyboard shortcuts that fire this action (ADR-0082), v5's
     * `keyBindings()`. One binding or a list, in v5's own Mousetrap spelling:
     * `mod+s`, `ctrl+k`, `shift+alt+n`. `mod` is Command on a Mac and Control
     * everywhere else, which is Mousetrap's convention and the reason to keep
     * the spelling rather than invent one.
     *
     * THE SUBSTRATE IS NEW ON BOTH SIDES, and that is why this member is larger
     * than the rest of this row. v5 binds through Alpine's `x-mousetrap`
     * directive, which is a library and a directive Oriel has neither of; the
     * renderer therefore grows its own listener. What it does NOT grow is a
     * dependency: the matching is a comparison of four modifier booleans and a
     * key, which is smaller than the adapter that would wrap a library.
     *
     * Bindings are validated at construction, so a typo is an error where it is
     * written rather than a shortcut that silently never fires.
     *
     * @param  string|list<string>  $bindings
     */
    public function keyBindings(string|array $bindings): static
    {
        $list = is_string($bindings) ? [$bindings] : $bindings;

        foreach ($list as $binding) {
            if (trim($binding) === '') {
                throw new InvalidArgumentException('A key binding is a non-empty string such as "mod+s".');
            }

            KeyBinding::assertValid($binding);
        }

        $this->keyBindings = $list;

        return $this;
    }

    /**
     * A count or a short word rendered inside the trigger (ADR-0082), v5's
     * `badge()`. The same vocabulary the global-search result action already
     * carries (ADR-0078), which is where the wire keys come from.
     *
     * A null badge is the absence of one, so `badge(null)` clears rather than
     * drawing an empty pill.
     */
    public function badge(string|int|float|null $badge): static
    {
        $this->badge = $badge;

        return $this;
    }

    /**
     * The badge's own colour, from the shared ADR-0008 vocabulary. Meaningful
     * only beside a badge, and guarded as such at serialization: a colour with
     * nothing to colour is the inert control this project refuses.
     */
    public function badgeColor(string $color): static
    {
        $this->badgeColor = $color;

        return $this;
    }

    /**
     * Author-supplied attributes on the trigger element (ADR-0085), v5's
     * `extraAttributes()` over `Action`. RAW: the names and the values reach the
     * DOM as written, which is the trust boundary ADR-0083 D1 elected and
     * `docs/security-audit.md`'s fifth outbound-sink row carries.
     *
     * This is the last unbuilt member of the trigger-chrome row; `rateLimit()`
     * and `rateLimitedNotification()` were refused by ADR-0082 on app-owned
     * throttling, so the row is complete once this lands.
     *
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraAttributes(array|Closure $attributes, bool $merge = false): static
    {
        return $this->pushExtraAttributes('trigger', $attributes, $merge);
    }

    /**
     * Whether this action opens a modal form, which a notification refuses to
     * carry (ADR-0035 N3a). Read from the builder rather than a serialized node
     * so the guard never forces a schema to serialize early.
     */
    public function opensFormModal(): bool
    {
        return $this->hasForm;
    }

    /**
     * The node as a notification carries it: the ordinary node, plus the
     * variant resolved to a concrete value rather than left to context. A toast
     * is the context that has no button default, so the default is applied here
     * exactly as v5's HasActions::getActions() stamps defaultView(LINK_VIEW)
     * on its way out (ADR-0035 N3c).
     *
     * @return array<string, mixed>
     */
    public function toNotificationNode(): array
    {
        $node = $this->toNode();

        /** @var array<string, mixed> $props */
        $props = $node['props'] ?? [];
        $props['variant'] = $this->variant ?? 'link';
        $node['props'] = $props;

        return $node;
    }

    /**
     * The raw string values the table registration guards scan for {token}
     * placeholders (ADR-0012 D4, ADR-0019 D1): url, action, and a string
     * prefill. Read from the builder rather than a serialized node so
     * registering an action never forces its schema to serialize (a
     * relationship select has no model context yet, ADR-0031 D6). A closure
     * value cannot be read here at all, so it is scanned once it resolves, in
     * resolveProps(), under the scope placeholderScope() stamped.
     *
     * @return list<string>
     */
    public function placeholderCandidates(): array
    {
        $candidates = [];

        foreach (['url', 'action'] as $key) {
            $value = $this->propValue($key);

            if (is_string($value)) {
                $candidates[] = $value;
            }
        }

        if (is_string($this->prefill)) {
            $candidates[] = $this->prefill;
        }

        // A modal footer action carries its own url and action (ADR-0040 M3),
        // so the registration scan has to reach it exactly as it reaches an
        // action nested in a group (ADR-0015 D5). Without this a {key} inside a
        // toolbar action's footer would slip past the guard.
        foreach ($this->modalFooterActionComponents() as $footerAction) {
            $candidates = [...$candidates, ...$footerAction->placeholderCandidates()];
        }

        return $candidates;
    }

    /**
     * Stamps the registration context's placeholder rules onto this action, so
     * serialization can apply them to whatever a url(), action(), or prefill()
     * Closure resolves to (ADR-0017 amendment 2026-07-25). Registration scans
     * the literal strings itself; only the resolved value needs this. Set by
     * the table concern that registers the action, and forwarded through a
     * group; the last registration wins, since one action instance belongs to
     * one context.
     */
    public function placeholderScope(PlaceholderScope $scope): static
    {
        $this->placeholderScope = $scope;

        // Forwarded to the modal's footer actions for the same reason a group
        // forwards it to its children: they serialize in this action's context,
        // so a Closure url of theirs answers to this context's rules.
        foreach ($this->modalFooterActionComponents() as $footerAction) {
            $footerAction->placeholderScope($scope);
        }

        return $this;
    }

    /**
     * Applies the stamped registration rules to the resolved url, action, and
     * string prefill. A literal already failed at registration, so what this
     * catches is the Closure case (ADR-0017 amendment 2026-07-25); rescanning
     * the literal too costs nothing and keeps one rule with one call site.
     *
     * @param  array<string, mixed>  $props
     * @param  array<string, mixed>  $chrome
     */
    private function assertResolvedPlaceholders(array $props, array $chrome): void
    {
        if ($this->placeholderScope === null) {
            return;
        }

        foreach ([$props['url'] ?? null, $props['action'] ?? null, $chrome['prefill'] ?? null] as $value) {
            if (is_string($value)) {
                $this->placeholderScope->assert($value);
            }
        }
    }

    /**
     * Refuses a deferred container in this action's schema or slots. Walked from
     * the action's own children and slots, because the action is the boundary of
     * the reactive walk this refusal rides (ADR-0102). Public for the page, which
     * runs it before a withheld container's follow-up first serializes the
     * action, and before its own key checks could report a missing key instead
     * (ADR-0103, the review's F10).
     */
    public function refuseDeferredContainersInSchema(): void
    {
        foreach ([...$this->componentChildren(), ...$this->slotComponents()] as $component) {
            $component->refuseDeferredContainers('a modal action schema', includeSelf: true);
        }
    }

    /**
     * Assembles the modal chrome and the confirm marker (ADR-0018 D8). The
     * "modal" prop is emitted whenever the action opens a modal that carries
     * chrome. For a confirmation its heading and its submit and cancel labels
     * are node owned translatable defaults (ADR-0014), always present and
     * resolved to the author's override when set; a form modal carries only the
     * chrome the author set and defaults its heading to the button label in the
     * renderer. "confirm" is a bare marker. A form modal declares the action()
     * it submits to.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        // An action's schema is a component list rather than a Form, so it owns
        // an endpoint only when the page wired one onto it (ADR-0102); unwired,
        // nothing beneath it can be live (the fifth election, 0c C2). Run here
        // rather than in schema(), because resolveProps() runs before the
        // children serialize and the schema may still be mutated after the
        // setter returns.
        $props = [...$props, ...$this->prepareModalScope()];

        $this->refuseDeferredContainersInSchema();

        if ($this->hasForm && ! array_key_exists('action', $props)) {
            throw new InvalidArgumentException('An action with a modal form declares the action() it submits to.');
        }

        if ($this->hasForm && is_string($props['action'])) {
            $method = $props['method'] ?? 'post';

            RelationManager::refuseRelationFieldsItCannotSave(
                $props['action'],
                is_string($method) ? $method : 'post',
                Form::relationshipFieldNamesIn([...$this->componentChildren(), ...$this->slotComponents()]),
            );
        }

        if (($this->prefill !== null || $this->keepOpen) && ! $this->hasForm) {
            throw new InvalidArgumentException('prefill() and keepOpen() apply only to a form modal, so declare a schema().');
        }

        /** @var array<string, mixed> $chrome */
        $chrome = $this->modal;

        if ($this->requiresConfirmation) {
            $chrome['heading'] ??= $this->chrome('actions.confirm_heading');
            $chrome['submitLabel'] ??= $this->chrome('actions.confirm_submit');
            $chrome['cancelLabel'] ??= $this->chrome('actions.confirm_cancel');
        }

        if ($this->prefill !== null) {
            $prefill = $this->evaluate($this->prefill);

            if ($prefill === true) {
                $chrome['prefill'] = true;
            } elseif (is_string($prefill) && $prefill !== '') {
                $chrome['prefill'] = $prefill;
            } elseif (is_array($prefill) && $prefill !== []) {
                // The literal mode (ADR-0065 D1). One wire key holds all three
                // readings and the client discriminates on type, so the dialect
                // stays single: true fetches this action's url, a string fetches
                // that url, an object IS the data and fetches nothing.
                $chrome['prefill'] = $prefill;
            }
        }

        if ($this->keepOpen) {
            $chrome['keepOpen'] = true;
        }

        // The ADR-0040 modal capabilities, guarded together and folded into the
        // same chrome bag prefill and keepOpen ride in (ADR-0018 amendment A4).
        $this->assertModalCapabilitiesHaveAModal();
        $this->assertParentCancellationHasAModal();
        $this->assertWizardOwnsItsFooter();

        $chrome = [...$chrome, ...$this->modalFlags()];

        if ($this->cancelParentActions) {
            $chrome['cancelParentActions'] = true;
        }

        $chrome = [...$chrome, ...$this->parentActionFlags()];

        if ($this->variant !== null) {
            $props['variant'] = $this->variant;
        }

        // ADR-0082's trigger chrome. Each omitted at its default, so every
        // action shipped before this stays byte identical.
        if ($this->keyBindings !== []) {
            $props['keyBindings'] = $this->keyBindings;
        }

        if ($this->outlined) {
            $props['outlined'] = true;
        }

        // ADR-0085. Emitted only when the author set one, so an action that asks
        // for no bag carries no key and every node shipped before this stays
        // byte identical.
        $trigger = $this->resolvedExtraAttributes('trigger');

        if ($trigger !== []) {
            $props['extraAttributes'] = (object) $trigger;
        }

        if ($this->badgeColor !== null && $this->badge === null) {
            throw new InvalidArgumentException('badgeColor() colours a badge, and this action has none. Set badge() as well, or drop the colour: a colour with nothing to colour would ship a prop nothing reads.');
        }

        if ($this->badge !== null) {
            $props['badge'] = $this->badge;

            if ($this->badgeColor !== null) {
                $props['badgeColor'] = $this->badgeColor;
            }
        }

        // Selection capabilities (ADR-0040 S1, T2): ordinary top-level props,
        // not modal chrome, because a bulk action carrying neither a form nor a
        // confirmation still wants them.
        $this->assertSelectionAccessIsDispatchable();
        $this->assertDeselectionHasASelection();

        if ($this->accessesSelectedRecords) {
            $props['accessesSelectedRecords'] = true;
        }

        if ($this->deselectRecordsAfterCompletion) {
            $props['deselectRecordsAfterCompletion'] = true;
        }

        $this->assertResolvedPlaceholders($props, $chrome);

        if ($chrome !== []) {
            $props['modal'] = (object) $chrome;
        }

        if ($this->requiresConfirmation) {
            $props['confirm'] = true;
        }

        return $props;
    }

    protected function type(): string
    {
        return 'action';
    }
}
