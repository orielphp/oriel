<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Form\Concerns\CanBeValidated;
use Oriel\Oriel\Schema\Components\Form\Concerns\CanSaveWithoutNavigating;
use Oriel\Oriel\Schema\Concerns\FindsSelectFields;
use Oriel\Oriel\Schema\Contracts\CanEntangleWithSingularRelationships;
use Oriel\Oriel\Schema\Contracts\DefersLoading;
use Oriel\Oriel\Schema\Contracts\OwnsSubtreeState;
use Oriel\Oriel\Schema\Enums\Operation;
use Oriel\Oriel\Schema\Support\FormState;
use Oriel\Oriel\Schema\Support\ReactiveContext;

final class Form extends Component
{
    use CanBeValidated;
    use CanSaveWithoutNavigating;
    use FindsSelectFields;

    private ?Operation $operation = null;

    private ?FormState $submittedState = null;

    /**
     * The action is the submit URL; passing it to make() mirrors the
     * Filament-style entrypoint where the essential argument comes first.
     */
    public static function make(?string $action = null): static
    {
        $form = self::instantiate();

        if ($action !== null) {
            $form->action($action);
        }

        $form->configure();

        return $form;
    }

    public function action(string $action): static
    {
        return $this->prop('action', $action);
    }

    /**
     * "post" is the wire default (ADR-0005 canonical form), so it is never
     * serialized; only a non-default verb is emitted.
     */
    public function method(string $method): static
    {
        return $this->propUnless('method', $method, 'post');
    }

    public function id(string $id): static
    {
        return $this->prop('id', $id);
    }

    public function submitLabel(string|Closure $label): static
    {
        return $this->prop('submitLabel', $label);
    }

    /**
     * Opt-in: on a successful submit the renderer resets the form to its
     * creation-time defaults. Omitted from the wire when false, because the
     * default is to preserve values. That default is correct for edit-style
     * forms whose props refresh after save, where a reset would wrongly
     * restore creation-time defaults instead. See ADR-0005 (resetOnSuccess
     * amendment).
     */
    public function resetOnSuccess(bool $condition = true): static
    {
        return $condition ? $this->prop('resetOnSuccess', true) : $this;
    }

    /**
     * Maps record state onto field defaults by name (ADR-0029 R4), eagerly:
     * the built tree is walked immediately, so fill() must be called after
     * the form's schema is complete. Each matching field routes the value
     * through its own fillDefault(), so canonical minimisation still applies
     * and the mapping stays compound-aware per the ADR-0027 shapes. A null
     * value is skipped (the renderer seeds the field's empty shape), a state
     * key matching no field is ignored, and a value whose shape does not fit
     * its field is ignored by that field, because record state legitimately
     * carries ids, timestamps, and columns the form does not show. fill()
     * overrides an existing default, including a closure default: on an edit
     * screen the record's state wins; a closure default on an unfilled field
     * still evaluates at serialization, unchanged.
     *
     * @param  array<string, mixed>  $state
     */
    public function fill(array $state): static
    {
        $state = array_filter($state, static fn (mixed $value): bool => $value !== null);

        if ($state !== []) {
            $this->fillComponents($this->componentChildren(), $state);
        }

        return $this;
    }

    /**
     * @param  list<Component>  $components
     * @param  array<string, mixed>  $state
     */
    private function fillComponents(array $components, array $state): void
    {
        foreach ($components as $component) {
            if ($component instanceof Field) {
                $name = $component->propValue('name');

                if (is_string($name) && array_key_exists($name, $state)) {
                    $component->fillDefault($state[$name]);
                }

                continue;
            }

            $this->fillComponents($component->componentChildren(), $state);
            $this->fillComponents($component->slotComponents(), $state);
        }
    }

    /**
     * Fills every container bound to a relation (ADR-0104) from the record the
     * parent reaches through it. v5 does this as the form loads; Oriel's form owns
     * no record, so the page that filled the form from its record calls this beside
     * `fill()`. A resource page calls it for you.
     */
    public function fillRelationships(Model $parent): static
    {
        foreach ($this->relationshipContainers() as $container) {
            $container->fillFromRelationship($container->getRelatedRecord($parent));
        }

        return $this;
    }

    /**
     * The relation containers' values for a record, by each field's full name,
     * for a prefill read to merge beside the record's own attributes.
     *
     * @return array<string, mixed>
     */
    public function relationshipState(Model $parent): array
    {
        $state = [];

        foreach ($this->relationshipContainers() as $container) {
            $state = [...$state, ...$container->stateFromRelationship($container->getRelatedRecord($parent))];
        }

        return $state;
    }

    /**
     * Writes each relation's validated state to its record (ADR-0104), once per
     * relation: the first VISIBLE container naming it decides, as v5's
     * first-sibling rule does after skipping hidden ones
     * (`schemas/src/Components/Concerns/EntanglesStateWithSingularRelationship.php:83-85`
     * and `:108-110`, v5.8.4), and a later one naming it shares the state
     * because its fields share the path. Only the fields those containers draw
     * are written (`:123-127`). Call it after saving the parent, with the parent
     * and what the request validated; a BelongsTo saves the parent again once it
     * points at its record (v5's inverted write).
     *
     * @param  array<string, mixed>  $validated
     */
    public function saveRelationships(Model $parent, array $validated): void
    {
        // What was shown is judged against what was validated, as a validation
        // call judges it against what was posted. The form now holds the
        // reader's values as its defaults, so it may not be rendered.
        $this->consumedByValidation = true;
        $this->pushState(FormState::make($validated));

        $sharing = [];

        foreach ($this->relationshipContainers(visibleOnly: true) as $container) {
            $sharing[(string) $container->getRelationshipName()][] = $container;
        }

        foreach ($sharing as $name => $containers) {
            $drawn = array_merge(...array_map(static fn (CanEntangleWithSingularRelationships $container): array => $container->savedFieldNames(), $containers));

            /** @var array<string, mixed>|null $state a relation's state is keyed by its fields' own names */
            $state = is_array($validated[$name] ?? null) ? self::onlyPaths($validated[$name], $drawn) : null;

            $containers[0]->saveRelationship($parent, $state);
        }
    }

    /**
     * @param  array<array-key, mixed>  $state
     * @param  list<string>  $paths
     * @return array<string, mixed>
     */
    private static function onlyPaths(array $state, array $paths): array
    {
        $picked = [];

        foreach ($paths as $path) {
            if (Arr::has($state, $path)) {
                Arr::set($picked, $path, Arr::get($state, $path));
            }
        }

        return $picked;
    }

    /**
     * The validated state without the relations' paths, which is what the parent
     * itself is saved with: v5 marks a relation container `dehydrated(false)`
     * (`:174`) for the same reason.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function withoutRelationships(array $validated): array
    {
        $names = array_map(static fn (CanEntangleWithSingularRelationships $container): string => (string) $container->getRelationshipName(), $this->relationshipContainers());

        return array_diff_key($validated, array_flip($names));
    }

    /**
     * Refused by name (ADR-0104). v5's Form component takes a relationship
     * because it is a schema nested inside another; an Oriel Form is the page's
     * submit root, which HTML does not let nest, and it owns no record.
     */
    public function relationship(string $name): never
    {
        throw new LogicException(sprintf(
            "Form::relationship('%s') is refused: a form is the page's submit root and owns no record. Fill it from the related record and save it to that record in your controller, or put the fields in a Section, Fieldset, Grid or Flex with relationship('%s').",
            $name,
            $name,
        ));
    }

    /**
     * Every container in this form bound to a relation, in document order. A form
     * inside this one (a select's option form, ADR-0046) is its own and is not
     * searched.
     *
     * @return list<CanEntangleWithSingularRelationships>
     */
    private function relationshipContainers(bool $visibleOnly = false): array
    {
        return self::relationshipContainersIn([...$this->componentChildren(), ...$this->slotComponents()], $visibleOnly);
    }

    /**
     * Every field this form's relation containers can draw, by full name.
     *
     * @return list<string>
     */
    public function relationshipFieldNames(): array
    {
        return self::relationshipFieldNamesIn([...$this->componentChildren(), ...$this->slotComponents()]);
    }

    /**
     * The relation fields this form saves under its operation, judged while a
     * modal builds and so before any state exists (ADR-0104's amendment, found
     * by the slider review's second pass): a container its operation hides is
     * left out, and one whose visibility reads state is counted, since that
     * cannot be known yet.
     *
     * @return list<string>
     */
    public function relationshipFieldNamesUnderOperation(): array
    {
        $this->applyReactiveContext(ReactiveContext::make(FormState::unavailable(), $this->operation, static fn (string $path): ?Field => null));

        $shown = static function (Component $component): bool {
            try {
                return $component->isVisible();
            } catch (LogicException) {
                // Its visibility reads state, and a modal building has none.
                return true;
            }
        };

        $found = [];
        $walk = function (array $components) use (&$walk, &$found, $shown): void {
            foreach ($components as $component) {
                if ($component instanceof Form || ! $shown($component)) {
                    continue;
                }

                if ($component instanceof CanEntangleWithSingularRelationships && $component->getRelationshipName() !== null) {
                    $found = [...$found, ...$component->fieldNames()];

                    continue;
                }

                $walk([...$component->componentChildren(), ...$component->slotComponents()]);
            }
        };

        $walk([...$this->componentChildren(), ...$this->slotComponents()]);

        return $found;
    }

    /**
     * Every field the relation containers among these components can draw, by
     * full name, for a check that must know what a modal posts (ADR-0104).
     *
     * @param  list<Component>  $components
     * @return list<string>
     */
    public static function relationshipFieldNamesIn(array $components): array
    {
        return array_merge([], ...array_map(
            static fn (CanEntangleWithSingularRelationships $container): array => $container->fieldNames(),
            self::relationshipContainersIn($components),
        ));
    }

    /**
     * @param  list<Component>  $components
     * @return list<CanEntangleWithSingularRelationships>
     */
    private static function relationshipContainersIn(array $components, bool $visibleOnly = false): array
    {
        $found = [];
        $walk = function (array $components) use (&$walk, &$found, $visibleOnly): void {
            foreach ($components as $component) {
                if ($component instanceof Form || ($visibleOnly && ! $component->isVisible())) {
                    continue;
                }

                if ($component instanceof CanEntangleWithSingularRelationships && $component->getRelationshipName() !== null) {
                    $found[] = $component;

                    continue;
                }

                $walk([...$component->componentChildren(), ...$component->slotComponents()]);
            }
        };

        $walk($components);

        return $found;
    }

    /**
     * The model context the form's relationship selects resolve against
     * (ADR-0031 D6), following Filament's model() naming. Eager like fill():
     * the built tree is walked immediately, so call it after the schema is
     * complete. The Resource pages call it automatically with the resource's
     * model.
     *
     * @param  class-string<Model>  $model
     */
    public function model(string $model): static
    {
        $this->resolveSelectsUsing($this->componentChildren(), $model);

        return $this;
    }

    /**
     * A relation container hands its own selects the related model, as v5 gives
     * its child schema that model (ADR-0104).
     *
     * @param  list<Component>  $components
     * @param  class-string<Model>  $model
     */
    private function resolveSelectsUsing(array $components, string $model): void
    {
        foreach ($components as $component) {
            if ($component instanceof Select) {
                $component->resolveUsingModel($model);

                continue;
            }

            $inner = $component instanceof CanEntangleWithSingularRelationships && $component->getRelationshipName() !== null
                ? $component->relatedModelFor($model)
                : $model;

            $this->resolveSelectsUsing([...$component->componentChildren(), ...$component->slotComponents()], $inner);
        }
    }

    /**
     * Injects the resource options route URL (ADR-0031 D2) into every
     * async-search select that carries no explicit optionsUrl. Called by the
     * Resource pages; an app wiring its own route uses optionsUrl() directly.
     *
     * @param  callable(string): string  $urlFor
     */
    public function prepareAsyncOptionUrls(callable $urlFor): static
    {
        $this->injectAsyncOptionUrls($this->selectFieldsIn($this->componentChildren()), $urlFor);

        return $this;
    }

    /**
     * The async-search select the resource options route was asked for
     * (ADR-0031 D2), or null so the route 404s.
     */
    public function findAsyncSelect(string $name): ?Select
    {
        return $this->asyncSelectNamed($this->selectFieldsIn($this->componentChildren()), $name);
    }

    /**
     * Opts the form into reactive re-evaluation (ADR-0048 D1, mechanism A). The
     * url is where the renderer POSTs the form's current state to have the schema
     * rebuilt; the response is an ordinary Inertia partial of the page's own
     * envelope, so the client's verified no-remount and deep-merge guarantees
     * (ADR-0039 R3) apply unchanged and no new client-server channel is minted.
     *
     * It is a URL rather than a bare boolean because not every form has somewhere
     * to re-evaluate against. A Page or Resource page owns a URL that rebuilds its
     * own schema; a form assembled inside a modal arrived through a prefill fetch,
     * and a hand-wired envelope has no page at all. Making the endpoint the
     * argument turns "this form cannot be reactive" into something the author
     * cannot accidentally express, the same shape as ADR-0039 R2 refusing a Region
     * outside a Page.
     *
     * The Page and Resource pages call this for you. It is only reached by hand on
     * a form wired outside both.
     */
    public function reactive(string $url): static
    {
        if ($url === '') {
            throw new InvalidArgumentException('A reactive form needs the URL its state posts to for re-evaluation.');
        }

        return $this->prop('reactive', $url);
    }

    /**
     * Whether this form has anything a re-evaluation would answer: a closure
     * condition, a closure-valued prop, or an afterStateUpdated hook, anywhere in
     * its subtree.
     *
     * A Page marks its forms reactive automatically, and this is what keeps that
     * from being a behaviour change for every form that predates ADR-0048. Marking
     * unconditionally was the first design and the full browser suite caught it:
     * a `live(onBlur: true)` field on a form with no conditions began doing a
     * re-evaluation round trip on every blur, which is pure cost and which changed
     * the timing that the existing form and profile demos assert. A form with
     * nothing to re-evaluate now serializes exactly as it did before.
     */
    public function needsReactiveEvaluation(): bool
    {
        foreach ($this->reactiveComponents() as $component) {
            if ($component === $this) {
                continue;
            }

            if ($component->needsReactivity()) {
                return true;
            }
        }

        return false;
    }

    /**
     * The name a re-evaluation addresses this form by (the ADR-0048 amendment of
     * 2026-09-24): its key, else its action, else the URL of its save that does
     * not navigate (ADR-0068), which is what names a save-only form. All three
     * already ride the node, so the renderer names the form it posts from without
     * a prop of its own. Never a position: a position shifts when the page's
     * content changes shape between two requests, and a name that shifted sent a
     * reader's draft to another record (the review's second pass). Public for the
     * Page, which matches it against the posted payload.
     */
    public function reactiveScopeKey(): ?string
    {
        $action = $this->propValue('action');
        $save = $this->propValue('save');

        // An empty action names nothing (review finding 5): the payload refuses
        // an empty name, so a form answering to one would never react.
        return $this->keyValue()
            ?? (is_string($action) && $action !== '' ? $action : null)
            ?? (is_array($save) && is_string($save['url'] ?? null) ? $save['url'] : null);
    }

    /**
     * What this form is being rendered for (ADR-0048 D5), which `$operation`
     * resolves to and which `visibleOn()` / `hiddenOn()` / `disabledOn()` gate on.
     * The Resource pages set it; a standalone Page form may set it by hand.
     */
    public function operation(Operation|string|null $operation): static
    {
        $this->operation = is_string($operation)
            ? (Operation::tryFrom($operation) ?? throw new InvalidArgumentException(sprintf('Unknown operation "%s".', $operation)))
            : $operation;

        return $this;
    }

    /**
     * The state a reactive re-evaluation is answering (ADR-0048). Set by the Page
     * from the posted payload; absent on an ordinary first render, where the seed
     * is the form's own literal defaults instead.
     */
    public function state(FormState $state): static
    {
        $this->submittedState = $state;

        return $this;
    }

    /**
     * A form's own descendants are out of the page's search for a reactive modal
     * action (ADR-0102): the page refuses one inside a form, because it rebuilds
     * a modal's action with no form state to evaluate its surroundings against.
     *
     * @return list<Component>
     */
    public function actionSearchChildren(): array
    {
        return [];
    }

    /**
     * Runs this form's reactive pass over its schema without serializing it, for
     * a container that draws the same fields itself: an action's modal, whose
     * schema the page re-evaluates through this one engine rather than a second
     * one (ADR-0102). Returns the paths a `$set` wrote.
     *
     * @return list<string>
     */
    public function evaluateReactiveScope(?FormState $state): array
    {
        $this->assertUniqueFieldNames();
        $this->pushState($state);

        return $state?->writtenPaths() ?? [];
    }

    /**
     * SERIALIZATION IS WHERE THE CONTEXT LANDS, and this is why.
     *
     * Two things have to be true at once: a child's `visible()` closure must see
     * `$get` by the time its parent decides whether to place it, and a form that
     * declares no reactivity must serialize byte-identically to how it did before
     * this record. toNodeGuarded() resolves the form's own props BEFORE it walks
     * its children or slots, so preparing the context here is the last moment at
     * which it is still early enough, and preparing it only when there is
     * something to prepare is what keeps the second promise. The alternative, an
     * eager walk in reactive() like fill()'s, cannot work: the state a
     * re-evaluation answers arrives after the schema is assembled.
     *
     * The submit label is a node owned translatable default (ADR-0014): it is
     * always present on the wire, resolved to the author's value when set and to
     * the localized default otherwise, so the renderer never has to supply an
     * English literal of its own.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        if ($this->consumedByValidation) {
            throw new LogicException('This form has answered a validation call, which pushed a request\'s body into its fields as state, so serializing it would paint the reader\'s values as the author\'s defaults. Build a fresh form to render (ADR-0073).');
        }

        $this->assertUniqueFieldNames();
        $this->prepareReactiveContext();
        $this->sendWrittenContainers();
        $this->refuseDeferredItemAndStepContainers();
        $this->assertSaveIsCoherent();

        $props = parent::resolveProps();
        $props['submitLabel'] ??= $this->chrome('forms.submit');

        // THE NOTICE FOR AN ERROR NOTHING ON THE PAGE CAN DRAW (ADR-0074).
        //
        // Emitted unconditionally, as every chrome string is, because the form
        // cannot know when it serializes whether the response it is about to
        // receive will carry a key no field answers for. The renderer holds the
        // English copy only as a tolerance fallback (ADR-0014).
        //
        // It is a form level string rather than a field level one for the reason
        // the notice exists: there is no field to hang it on. A key that HAS a
        // field is drawn beside that field, and a key whose field is a removed
        // repeater row is drawn by the collection's own removed-row notice
        // (ADR-0043 amendment 2); this covers only what neither of those reaches.
        $props['translations'] = [
            'orphanErrors' => $this->chrome('forms.orphan_errors'),
        ];

        // WHICH VALUES THE CLIENT MUST OVERWRITE, and why it needs telling.
        //
        // A $set changes a field's serialized `default`, and the client correctly
        // does NOT follow a changed default: the reader may have typed into that
        // field while the request was in flight, and re-asserting every default on
        // every patch would discard those keystrokes. So the written paths travel
        // as their own list, and the client overwrites exactly those and nothing
        // else. Without this the hook ran, the value serialized, and the input
        // stayed empty, which is what the first live check of this record found.
        //
        // Omitted when nothing was written, per ADR-0002 canonical form, so it
        // appears only on a re-evaluation response that actually ran a hook and
        // never on a first render. That is also why no fixture can hold it.
        $written = $this->submittedState?->writtenPaths() ?? [];

        if ($written !== []) {
            $props['reactiveWrites'] = $written;
        }

        return $props;
    }

    /**
     * A layout inside a form may defer its content (ADR-0103); a container
     * deferring inside a repeater item, a builder block or a wizard step may not
     * yet. Each of those needs an addressing and a pre-arrival answer of its own
     * that the layout build does not give it: an item's key has to survive the
     * reader adding and moving items, and a step's Next validates only the fields
     * the reader holds. Public for the page, which runs it before a form inside a
     * withheld container first serializes on the follow-up.
     */
    public function refuseDeferredItemAndStepContainers(): void
    {
        foreach ($this->reactiveComponents() as $component) {
            $surface = match (true) {
                $component instanceof Repeater => 'a repeater item',
                $component instanceof Builder => 'a builder block',
                $component instanceof Wizard => 'a wizard step',
                // An option form rides its select's slots and opens in a modal
                // mounted outside the page, which no follow-up reaches (the
                // review's F5).
                $component instanceof Select => 'an option form',
                default => null,
            };

            if ($surface === null) {
                continue;
            }

            $reason = $surface === 'an option form'
                ? 'An option form opens in a modal mounted outside the page, which no follow-up reaches'
                : 'A layout inside a form may defer its content, but deferring inside a repeater item, a builder block or a wizard step is not built yet, because each needs its own addressing and its own answer for a submit sent before it arrives';

            foreach (array_slice($component->reactiveComponents(), 1) as $descendant) {
                if ($descendant instanceof DefersLoading && ! $descendant instanceof Table && $descendant->declaresLoadingDeferral()) {
                    throw new LogicException(sprintf(
                        'A %s inside %s calls deferLoading(). %s (ADR-0103).',
                        class_basename($descendant),
                        $surface,
                        $reason,
                    ));
                }
            }
        }
    }

    /**
     * A `$set` that wrote into a withheld section's field sends that section on
     * this response (the review's F4). The page decided to withhold it before
     * any hook ran; left withheld, the written value would reach no field, and
     * the section would later arrive at its default.
     */
    private function sendWrittenContainers(): void
    {
        $written = $this->submittedState?->writtenPaths() ?? [];

        if ($written === []) {
            return;
        }

        $paths = array_flip([...$written, ...array_map(static fn (string $path): string => explode('.', $path)[0], $written)]);

        foreach ($this->subtreeComponents() as $component) {
            if (! $component instanceof DefersLoading || $component instanceof Table) {
                continue;
            }

            foreach ($component->withheldSubtree() as $descendant) {
                $name = $descendant instanceof Field ? $descendant->propValue('name') : null;

                if (is_string($name) && isset($paths[$name])) {
                    $component->release();

                    break;
                }
            }
        }
    }

    /**
     * Seeds the state, pushes the context onto the subtree, and fires the hooks
     * belonging to the field that changed.
     *
     * The seed on a first render is the fields' LITERAL defaults, which on an edit
     * screen is the record itself, because fill() has already written each value
     * through fillDefault() by then. A Closure default contributes nothing to the
     * seed, since evaluating it is what needs the seed; that is a real and
     * documented limit rather than a silent one, and it costs an author nothing
     * unless they both write a closure default AND read that same field from
     * another closure on the same first render.
     *
     * A HIDDEN field's value stays in the state, which is v5's behaviour too: its
     * `Get` resolves paths `withHidden: true`. So one condition may read a field
     * another condition has already hidden.
     */
    private function prepareReactiveContext(): void
    {
        if ($this->operation === null && ! $this->hasProp('reactive')) {
            return;
        }

        $this->pushState($this->submittedState);
    }

    /**
     * The body prepareReactiveContext() gates: seed, fill, push, and fire the
     * changed field's hooks. Validation composition (ADR-0073) calls it ungated
     * with the request's posted body, because a form is validated against its
     * own state whether or not it owns a re-evaluation endpoint.
     */
    private function pushState(?FormState $state): void
    {

        // Captured BEFORE the fill below, because the fill is what makes the new
        // value current, so afterwards there is no "old" left to read. v5 captures
        // the same thing at the same moment, in Livewire's `updating` hook rather
        // than its `updated` one.
        $old = $this->seedState();

        if ($state !== null) {
            // THE POSTED STATE IS THE TRUTH ON A RE-EVALUATION, and the fields have
            // to be told before any condition runs.
            //
            // Scalar fields survived without this by accident: the client ignores a
            // changed `default` (it would clobber a keystroke that raced the
            // request), so a stale one was invisible. A field that owns the state
            // beneath it does not get that luck. A Repeater builds its ROWS from its
            // own item state, so with nothing filled it expanded blank default rows,
            // which meant the reader's second line vanished and a condition inside a
            // row read null for a value plainly on screen. The first live check of
            // the nested case found exactly that.
            //
            // fill() is the right route rather than a new one: it already walks the
            // assembled tree, already matches by name, and already hands each field
            // its own slice through fillDefault(), which is where a Repeater turns a
            // list of rows into items and a FileUpload keeps a token a token.
            $this->fill($state->all());

            // A field inside a deferred container is absent from a re-evaluation
            // until the reader has been sent it (ADR-0103), and read as null a
            // condition beside it would flip on the reader's first keystroke
            // anywhere in the form. Its seed stands in wherever neither it nor
            // its owner was posted, in a validation call as in a re-evaluation.
            $state->fillAbsent($this->deferredSeed($old));
        }

        $state ??= FormState::make($old);

        $context = ReactiveContext::make($state, $this->operation, fn (string $path): ?Field => $this->fieldAt($path));

        $this->applyReactiveContext($context);

        $updated = $state->updatedPath();

        if ($updated === null) {
            return;
        }

        $field = $this->fieldAt($updated);

        if ($field === null) {
            return;
        }

        $field->rememberOldState($old);
        $field->callAfterStateUpdated($state);

        $this->applyWrittenState($state);
    }

    /**
     * Writes what `$set` wrote back onto the fields that own those paths, which is
     * the half that makes a hook VISIBLE. Without it a `$set` would mutate a state
     * object nobody serializes and the client would never learn the new value.
     *
     * Only the WRITTEN paths are applied, never the whole state, and that is a
     * correctness point rather than an optimisation. The client already holds every
     * other value, and the reader may have typed into another field while this
     * request was in flight; re-asserting the state the request was born with would
     * silently discard those keystrokes. The route is `fillDefault()`, the same
     * ADR-0029 R4 hook `fill()` uses, so a value whose shape does not fit its field
     * is ignored by that field exactly as record state already is.
     */
    private function applyWrittenState(FormState $state): void
    {
        foreach ($state->writtenPaths() as $path) {
            $item = self::itemPath($path);

            if ($item !== null) {
                $this->fieldNamed($item['owner'])?->writeItemState($item['index'], $item['rest'], $state->get($path));

                continue;
            }

            $this->fieldNamed($path)?->fillDefault($state->get($path));
        }
    }

    /**
     * Splits `items.2.data.text` into its owner, index and remainder, or null when
     * the path is an ordinary flat field name. The index must be the SECOND
     * segment, because that is the only position an OwnsSubtreeState field puts one
     * in (ADR-0043 refuses nesting two of them, so there is never a second index to
     * find).
     *
     * @return array{owner: string, index: int, rest: string}|null
     */
    private static function itemPath(string $path): ?array
    {
        if (preg_match('/^([^.]+)\.(\d+)\.(.+)$/', $path, $matches) !== 1) {
            return null;
        }

        return ['owner' => $matches[1], 'index' => (int) $matches[2], 'rest' => $matches[3]];
    }

    /**
     * The seed entries belonging to fields inside a container that defers its
     * loading, each owner's subtree paths included. Named slots are sent at
     * once, so their fields are never absent and never here.
     *
     * @param  array<string, mixed>  $seed
     * @return array<string, mixed>
     */
    private function deferredSeed(array $seed): array
    {
        $names = [];

        foreach ($this->subtreeComponents() as $component) {
            if (! $component instanceof DefersLoading || $component instanceof Table || ! $component->declaresLoadingDeferral()) {
                continue;
            }

            foreach ($component->withheldSubtree() as $descendant) {
                $name = $descendant instanceof Field ? $descendant->propValue('name') : null;

                if (is_string($name)) {
                    $names[$name] = true;
                }
            }
        }

        // A field's own name, dotted or not, or the owner a subtree path sits under.
        return array_filter($seed, static fn (string|int $path): bool => isset($names[(string) $path]) || isset($names[explode('.', (string) $path)[0]]), ARRAY_FILTER_USE_KEY);
    }

    /**
     * The state a FIRST render evaluates its conditions against (ADR-0065 D4).
     *
     * Two kinds of field answer differently, which is the whole of this method.
     * An ordinary field's value on a first render is its literal `default` prop,
     * because fill() has already written the record through fillDefault() by the
     * time this runs. A field that OWNS state below itself never carries one: its
     * values live in item state, so it is asked for `subtreeSeed()`, which returns
     * them at the dotted paths a condition inside a row actually reads.
     *
     * The walk is seedComponents() rather than reactiveComponents(), and the
     * difference is not a detail. Reactivity descends into an item template so a
     * per-row condition can be found; seeding must not, because those fields are
     * named for authoring (`kind`) rather than for state (`items.0.kind`). Reading
     * them here seeded the wrong key AND clobbered any top-level field of the same
     * name, which broke a condition that had nothing to do with the repeater.
     *
     * @return array<string, mixed>
     */
    private function seedState(): array
    {
        $seed = [];

        foreach ($this->seedComponents() as $component) {
            if (! $component instanceof Field) {
                continue;
            }

            $name = $component->propValue('name');

            if (! is_string($name)) {
                continue;
            }

            if ($component instanceof OwnsSubtreeState) {
                $seed = [...$seed, ...$component->subtreeSeed()];

                continue;
            }

            $default = $component->propValue('default');

            if (! $default instanceof Closure) {
                $seed[$name] = $default;
            }
        }

        return $seed;
    }

    /**
     * The field a state path addresses, for `$set`'s opt-in cascade and for the
     * hook the changed path belongs to.
     *
     * An exact name match first. Failing that, an item path resolves to the field
     * DECLARED INSIDE its owner: a Repeater child is authored with a plain name
     * (`detail`) and the Repeater supplies the path, so `items.2.detail` is found
     * by locating the field named `items` and then the descendant named `detail`
     * beneath it. Looking for a literal `items.*.detail` would find nothing, since
     * that name only ever exists on the expanded CLONES the serializer makes and
     * throws away.
     */
    private function fieldAt(string $path): ?Field
    {
        $exact = $this->fieldNamed($path);

        if ($exact !== null) {
            return $exact;
        }

        $item = self::itemPath($path);

        if ($item === null) {
            return null;
        }

        $owner = $this->fieldNamed($item['owner']);

        if ($owner === null) {
            return null;
        }

        foreach ($owner->reactiveComponents() as $descendant) {
            if ($descendant instanceof Field && $descendant->propValue('name') === $item['rest']) {
                return $descendant;
            }
        }

        return null;
    }

    private function fieldNamed(string $name): ?Field
    {
        foreach ($this->reactiveComponents() as $component) {
            if ($component instanceof Field && $component->propValue('name') === $name) {
                return $component;
            }
        }

        return null;
    }

    protected function type(): string
    {
        return 'form';
    }
}
