<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Enums\Operation;
use Oriel\Oriel\Schema\Support\FormState;
use Oriel\Oriel\Schema\Support\PlaceholderScope;
use Oriel\Oriel\Schema\Support\ReactiveContext;

/**
 * An action modal as a reactive scope.
 *
 * The page owns the re-evaluation endpoint and hands it to the action (`reactive()`); the renderer
 * posts the modal's state to it, naming the action by its key, and the page answers with the
 * action alone.
 *
 * The schema runs through the one reactive engine a page form uses: the action lends its fields to
 * a Form that runs the pass and is never serialized, so the seed, the fill, the written paths and
 * the changed-field hook behave the same.
 *
 * A modal's closures see what a page form's see: the modal's own state through `$get`, its own
 * fields through `$set`, and `$operation`, which is null in a modal because Oriel's operation
 * vocabulary is the three page operations only.
 *
 * `$record` is the action's record, else the record of the form it sits in. A table serializes a
 * row action once for every row, so a row action whose modal reads the record sends no fields:
 * opening it names the row, and the page answers with the modal drawn against that row's record,
 * resolved through the table's own query.
 */
trait CanReevaluateModal
{
    private ?FormState $modalState = null;

    /** @var list<MountedAction> */
    private array $mountedActions = [];

    /** @var list<string> */
    private array $openingFields = [];

    /**
     * Where this modal's state posts to be re-evaluated. The Page calls this for a keyed action
     * whose modal schema reads state, as it calls Form::reactive() for a page form.
     */
    public function reactive(string $url): static
    {
        if ($url === '') {
            throw new InvalidArgumentException('A reactive modal needs the URL its state posts to for re-evaluation.');
        }

        if (! $this->hasForm && $this->mountUsing === null && ! $this->rowModalReadsRecord() && ! $this->mountsForRefusal()) {
            throw new InvalidArgumentException('reactive() wires a modal form or a mount pass, and this action declares neither schema() nor mountUsing(), nor draws its row in a modal with no form.');
        }

        return $this->prop('reactive', $url);
    }

    /**
     * The name its round trip names it by, sent where it is not the key: a table's action sharing
     * its key with a page action.
     *
     * @internal
     */
    public function reactiveName(string $name): static
    {
        return $this->prop('reactiveKey', $name);
    }

    /**
     * The state a re-evaluation of this modal answers, set by the Page from the posted payload
     * only when it names this action.
     */
    public function state(FormState $state): static
    {
        $this->modalState = $state;

        return $this;
    }

    /**
     * This modal's chain for a re-evaluation, root first, itself last, set by the Page from its own
     * walk and the posted state.
     *
     * @internal
     *
     * @param  list<MountedAction>  $mountedActions
     * @param  list<string>  $openingFields  the fields the renderer still holds at their first-paint seed
     */
    public function mountedActions(array $mountedActions, array $openingFields = []): static
    {
        $this->mountedActions = $mountedActions;
        $this->openingFields = $openingFields;

        return $this;
    }

    /**
     * Whether a closure in the modal's form asks for `$parentAction` or `$mountedActions`. The
     * reactive walk, since it reaches item templates and is what hands the parent out.
     */
    public function modalReadsParent(): bool
    {
        if ($this->mountUsing !== null && self::asksForParent($this->mountUsing)) {
            return true;
        }

        foreach ($this->componentChildren() as $child) {
            foreach ($child->reactiveComponents() as $component) {
                if ($component->readsParentAction()) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Whether the modal's schema has anything a re-evaluation would answer, asked as a form asks
     * it. The slots are not asked: they draw beside the form, so nothing in them is posted.
     */
    public function needsReactiveEvaluation(): bool
    {
        // A confirmation or a content modal has nothing to re-evaluate but its mount.
        if (! $this->hasForm) {
            return $this->mountUsing !== null || $this->rowModalReadsRecord();
        }

        return $this->rowModalReadsRecord() || $this->reevaluatesOtherwise();
    }

    /** Whether the modal re-evaluates for a reason other than its row: its mount or its form. */
    private function reevaluatesOtherwise(): bool
    {
        // Its mount runs on the modal form's re-evaluation.
        if ($this->mountUsing !== null) {
            return true;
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
     * An action in a table row, or drawn inside a row action's modal, that fetches the row on its
     * own round trip, whatever record it holds now: its form draws from the record, or its mount
     * reads it. A modal with no form draws only what its opener lends it.
     */
    public function rowModalReadsRecord(): bool
    {
        // A table's own formless row action whose content or footer reads the row is answered on a mount pass, as a mounter's is.
        if ($this->placeholderScope !== PlaceholderScope::Row || (! $this->hasForm && $this->mountUsing === null && ! ($this->isMarkedPerRow() && $this->modalDrawsRecord()))) {
            return false;
        }

        // It, or something above it, was drawn with the row and asks its visibility of it, so every
        // round trip names that row to ask it again.
        if ($this->asksRow()) {
            return true;
        }

        // Its table sits under something asked its visibility of the outer row, which a round trip
        // must name to ask it again; one that never round trips names nothing.
        if ($this->asksOuterRow() && $this->reevaluatesOtherwise()) {
            return true;
        }

        // An opener holding its own record lends it in place of the row, as v5's
        // prepareModalAction() does. A formless one that mounts is answered alone on its mount
        // pass, with nothing lent, so what it draws reads the row it fetches there.
        return $this->openerRecord === null && ($this->mountReadsRecord() || $this->modalDrawsRecord() || $this->fillFormReadsRecord());
    }

    /**
     * Whether this action's round trips name its row: it fetches it, or it keeps its own record and
     * something above it asks its visibility of the row.
     *
     * @internal
     */
    public function namesItsRow(): bool
    {
        return ! $this->answering && $this->rowModalReadsRecord() && ($this->record === null || $this->asksLentRow() || $this->asksOuterRow() || $this->hiddenWithItsGroup());
    }

    private function mountReadsRecord(): bool
    {
        return $this->mountUsing !== null && self::asksForRecord($this->mountUsing);
    }

    /**
     * Its fields, its content and its footer actions: everything the modal draws. A nested action
     * with a form fetches its own row, so it counts only by its own closures; one without a form
     * draws against the record this modal lends it, so what its modal draws counts here.
     */
    private function modalDrawsRecord(): bool
    {
        if ($this->schemaReadsRecord()) {
            return true;
        }

        foreach ([...$this->componentChildren(), ...$this->slotComponents()] as $child) {
            foreach ($child->reactiveComponents() as $component) {
                if ($component->readsRecord() || ($component instanceof Action && ! $component->opensFormModal() && ! $component->hasMountUsing() && $component->getRecord() === null && $component->modalDrawsRecord())) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * A row's record reaches its modal through the modal form's round trip to the page, so a modal
     * with no form, or a table no page serves, cannot fetch one.
     */
    private function refuseRecordItCannotFetch(): void
    {
        if ($this->placeholderScope !== PlaceholderScope::Row || $this->record !== null) {
            return;
        }

        // Read the record its opener lends it first: only a modal nothing lends one is refused.
        if (! $this->hasForm && $this->modalDrawsRecord() && $this->modalRecord() === null && ! $this->rowModalReadsRecord()) {
            throw new LogicException(sprintf('The row action "%s" draws a modal that reads $record, and a row\'s record is fetched with its modal\'s form. Declare the fields it shows in schema().', $this->reactiveScopeLabel()));
        }

        if ($this->rowModalReadsRecord() && ! $this->hasProp('reactive')) {
            throw new LogicException(sprintf('The row action "%s" draws a modal that reads $record, which is fetched from the Page that serves its table, and only for the table\'s own row actions and what their modals draw. Serialize the table inside a Page\'s content(), declare the action in its recordActions(), and keep the table out of a column\'s or an entry\'s action modal: the page answers only what its walk reaches, and it does not walk into those, so read the row\'s values there through prefill().', $this->reactiveScopeLabel()));
        }
    }

    /**
     * Until the page resolves the row's record, nothing a modal naming its row draws is drawn: a
     * form's fields and content arrive on its round trip, a formless mounter's on its mount pass,
     * and a confirmation draws none.
     */
    protected function withholdsChildren(): bool
    {
        return $this->namesItsRow() || $this->refusedAtMount();
    }

    /**
     * Whether its modal may be refused under authorizationNotification(), for this reader or for
     * one row: it is then wired for a mount pass, so a refused reader's click asks and gets v5's
     * toast (`InteractsWithActions.php:179-185`) where an allowed reader's opens at once.
     */
    public function mountsForRefusal(): bool
    {
        return $this->hasAuthorizationNotification() && $this->asksAuthorization() && $this->opensModal();
    }

    /**
     * Refused at mount for this reader with no row to ask: drawn with nothing of its modal, which
     * is data the reader may not see, and opening only on its mount pass, which refuses it.
     */
    public function refusedAtMount(): bool
    {
        return $this->mountsForRefusal() && ! $this->authorizationLeftForRow() && $this->refusedUnderNotification() !== null;
    }

    /**
     * An action bounds a reactive scope: its modal's fields belong to its own scope, so a
     * surrounding form's or outer modal's pass stops here. Otherwise an action nested in a wired
     * modal, or inside a page form, would have its `live()` field satisfied by someone else's
     * context and ship a flag nothing answers. Each action marks or wires its own fields in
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
     * The key a re-evaluation names this action by, matched by the Page against the posted
     * payload.
     */
    public function reactiveScopeKey(): ?string
    {
        return $this->keyValue();
    }

    /**
     * The key, for a caller that requires one. Unset, it is derived from a literal label's slug
     * and stamped, so the node carries what the caller names it by; a Closure label derives none.
     *
     * @internal
     */
    public function deriveKey(): ?string
    {
        $label = $this->propValue('label');
        $slug = is_string($label) ? Str::slug($label) : '';

        return $this->keyValue() ?? ($slug === '' ? null : $this->key($slug)->keyValue());
    }

    /**
     * The key, refusing an action without one or a literal label to derive it from: a modal the
     * re-evaluation cannot name cannot be wired.
     */
    public function requireReactiveScopeKey(): string
    {
        return $this->deriveKey() ?? throw new LogicException(sprintf(
            'The action "%s" %s, and it has no key(). A re-evaluation names the action it answers, so give it one: ->key(\'%s\').',
            $this->reactiveScopeLabel(),
            match (true) {
                $this->writesState() => 'writes form state on its click\'s reactive pass',
                $this->namesItsRow() => 'fetches its row\'s record on its own round trip',
                ! $this->hasForm && $this->mountUsing !== null => 'runs mountUsing() on a mount pass',
                $this->mountsForRefusal() && ! $this->needsReactiveEvaluation() => 'opens on a mount pass that refuses it under authorizationNotification()',
                default => 'opens a modal whose schema reads state (a live() field, a hook, or a closure asking for $get or $set)',
            },
            Str::slug($this->reactiveScopeLabel()),
        ));
    }

    /**
     * The key a nested action names this action by when it reads it as a parent, refusing an action
     * without one.
     */
    public function requireParentScopeKey(): string
    {
        return $this->deriveKey() ?? throw new LogicException(sprintf(
            'The action "%s" is read as a parent and has no key(). A nested action names its parents by key, so give it one: ->key(\'%s\').',
            $this->reactiveScopeLabel(),
            Str::slug($this->reactiveScopeLabel()),
        ));
    }

    /**
     * This modal's fields lent to a Form that is never serialized, so a nested action can read this
     * action's posted state against its own schema.
     */
    public function modalSchemaForm(): Form
    {
        return Form::make()->record($this->getRecord())->schema($this->componentChildren());
    }

    /**
     * Refuses this action inside a form, by name rather than through the field's generic "no
     * endpoint" refusal, which would point at the wrong fix. The page re-evaluates a modal by
     * rebuilding its action alone, with no form state to evaluate the form around it.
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
     * Runs the reactive pass when the page wired one, and otherwise marks the schema as owning no
     * endpoint, so a `live()` field in an unwired modal refuses rather than ships an inert flag.
     *
     * @return array<string, mixed> the props the pass adds to the action node
     */
    private function prepareModalScope(?Operation $operation): array
    {
        $record = $this->modalRecord();

        if (! $this->hasProp('reactive')) {
            if ($this->mountUsing !== null) {
                throw new LogicException(sprintf(
                    'The action "%s" declares mountUsing(), which runs on a mount pass, and only a modal its page draws can answer one: put the action in a modal\'s footer or content inside a Page\'s content(), not in a form field\'s slot or a modal a server effect opens.',
                    $this->reactiveScopeLabel(),
                ));
            }

            if ($this->modalReadsParent()) {
                throw new LogicException(sprintf(
                    'The action "%s" reads $parentAction or $mountedActions, and a modal is handed its parents only when its page re-evaluates it: put the action in a modal\'s footer or content, inside a Page\'s content(), not in a form field\'s slot.',
                    $this->reactiveScopeLabel(),
                ));
            }

            foreach ([...$this->componentChildren(), ...$this->slotComponents()] as $component) {
                $component->markReactivityUnavailable('a modal action schema');
                $this->lendRecord($component, $record, $operation);
            }

            return [];
        }

        // Only a form sends an open pass, so only a form is told it reads its parents.
        $readsParent = $this->hasForm && $this->modalReadsParent();
        $written = $this->hasForm ? Form::make()->record($record)->operation($operation)->mountedActions($this->mountedActions, $this->openingFields)->schema($this->componentChildren())->evaluateReactiveScope($this->modalState) : [];

        // The slots draw above, below and beside the form, so their fields are never posted and
        // cannot be live.
        foreach ($this->slotComponents() as $slotted) {
            $slotted->markReactivityUnavailable('a modal action schema\'s content slot');
            $this->lendRecord($slotted, $record, $operation);
        }

        // A modal reading its parents re-evaluates as it opens, so a value drawn from them is
        // right at first paint; one that mounts opens only on its mount pass's
        // answer.
        return [
            ...($written === [] ? [] : ['reactiveWrites' => $written]),
            ...($readsParent ? ['readsParent' => true] : []),
            ...($this->mountUsing !== null ? ['opensAfterMount' => true] : []),
        ];
    }

    /**
     * The slots draw beside the form and are never re-evaluated, so nothing in them has parents.
     * Static, so a withheld modal refuses it as the page loads too.
     */
    private function refuseParentReadersInSlots(): void
    {
        foreach ($this->slotComponents() as $slotted) {
            foreach ($slotted->reactiveComponents() as $component) {
                if (! $component instanceof Action && $component->readsParentAction()) {
                    throw new LogicException(sprintf(
                        'A component in the content of the action "%s" reads $parentAction or $mountedActions, and a modal is handed its parents only in its form: the content draws beside the form and is never re-evaluated.',
                        $this->reactiveScopeLabel(),
                    ));
                }
            }
        }
    }

    /** @return Model|array<string, mixed>|null */
    private function modalRecord(): Model|array|null
    {
        return $this->getRecord() ?? $this->reactiveContext()?->record;
    }

    /** @param  Model|array<string, mixed>|null  $record */
    private function lendRecord(Component $component, Model|array|null $record, ?Operation $operation): void
    {
        if ($record !== null || $operation !== null) {
            $component->applyReactiveContext(ReactiveContext::recordOnly($record, $operation));
        }
    }
}
