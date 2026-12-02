<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\FileUpload;
use Oriel\Oriel\Schema\Components\Fields\ModalTableSelect;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Form\Concerns\CanBeValidated;
use Oriel\Oriel\Schema\Components\Form\Concerns\CanSaveWithoutNavigating;
use Oriel\Oriel\Schema\Components\Wizard\Step;
use Oriel\Oriel\Schema\Concerns\CanBeDisabled;
use Oriel\Oriel\Schema\Concerns\FindsSelectFields;
use Oriel\Oriel\Schema\Concerns\HasInlineLabel;
use Oriel\Oriel\Schema\Contracts\CanEntangleWithSingularRelationships;
use Oriel\Oriel\Schema\Contracts\CanSaveThroughRelationship;
use Oriel\Oriel\Schema\Contracts\DefersLoading;
use Oriel\Oriel\Schema\Contracts\OwnsSubtreeState;
use Oriel\Oriel\Schema\Enums\Operation;
use Oriel\Oriel\Schema\Support\FormState;
use Oriel\Oriel\Schema\Support\ReactiveContext;
use SplObjectStorage;

final class Form extends Component
{
    use CanBeDisabled;
    use CanBeValidated;
    use CanSaveWithoutNavigating;
    use FindsSelectFields;
    use HasInlineLabel;

    /**
     * The request attribute a resource page's save handler sets before its FormRequest resolves,
     * so a composed request validates against the operation and record the page rendered with.
     */
    public const string REQUEST_CONTEXT = 'oriel.form-context';

    /** The request key a page form's "create another" submit adds, so the page stays on its create form (ADR-0160). */
    public const string ANOTHER_KEY = '_oriel_another';

    private ?Operation $operation = null;

    /** @var Model|array<string, mixed>|null */
    private Model|array|null $record = null;

    /** @var class-string<Model>|null */
    private ?string $modelClass = null;

    /** @var list<MountedAction> */
    private array $mountedActions = [];

    /** @var list<string> */
    private array $openingFields = [];

    private ?FormState $submittedState = null;

    /** @var array<string, mixed> */
    private array $heldFill = [];

    #[\Override]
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

    public function method(string $method): static
    {
        return $this->propUnless('method', $method, 'post');
    }

    /**
     * v5's `Schema::live()` on a filters form: a GET form that submits itself on every change, with
     * no submit button, so a dashboard's filters apply as they are picked (ADR-0161).
     */
    public function live(bool $onBlur = false, int|string|null $debounce = null, bool|Closure $condition = true): static
    {
        if ($onBlur || $debounce !== null) {
            throw new InvalidArgumentException(sprintf('A live form visits 150ms after its last change and takes neither onBlur nor a debounce; %s was given.', $onBlur ? 'onBlur' : 'a debounce'));
        }

        return $this->propUnlessResolved('live', $condition, false);
    }

    /** v5's `Schema::statePath()` on a GET form: its fields ride the query under this key (`filters[startDate]`). */
    public function statePath(?string $path): static
    {
        return $path === null || $path === '' ? $this->forgetProp('statePath') : $this->prop('statePath', $path);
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
     * A second submit, v5's "Create & create another": it adds ANOTHER_KEY to the body, and the
     * page answering it returns to an empty create form. Null removes it.
     */
    public function createAnotherLabel(string|Closure|null $label): static
    {
        return $label === null ? $this->forgetProp('createAnotherLabel') : $this->prop('createAnotherLabel', $label);
    }

    /** A Cancel link beside the submit, v5's form Cancel action, to the url given; null removes it. */
    public function cancelUrl(?string $url, string|Closure|null $label = null): static
    {
        if ($url === null) {
            return $this->forgetProp('cancelUrl')->forgetProp('cancelLabel');
        }

        return $this->prop('cancelUrl', $url)->prop('cancelLabel', $label ?? $this->chrome('actions.confirm_cancel'));
    }

    /**
     * Opt-in reset to the creation defaults after success. Off by default, since an edit form's
     * props refresh after save.
     */
    public function resetOnSuccess(bool $condition = true): static
    {
        return $condition ? $this->prop('resetOnSuccess', true) : $this;
    }

    /**
     * Maps record state onto field defaults by name, walking the built tree now; on a form with no
     * schema yet it is held and replayed by schema(). Each field converts through its own
     * fillDefault(); nulls, unknown keys and ill-fitting shapes are ignored. Overrides an existing
     * default: the record wins.
     *
     * @param  array<string, mixed>  $state
     */
    public function fill(array $state): static
    {
        $state = array_map(self::enumsAsValues(...), array_filter($state, static fn (mixed $value): bool => $value !== null));

        if ($state === []) {
            return $this;
        }

        if ($this->componentChildren() === []) {
            $this->heldFill = array_replace($this->heldFill, $state);

            return $this;
        }

        $this->fillComponents($this->componentChildren(), $state);

        return $this;
    }

    /** Replays a fill() or model() called before it. */
    #[\Override]
    public function schema(array $components): static
    {
        parent::schema($components);

        if ($this->heldFill !== []) {
            $this->fillComponents($this->componentChildren(), $this->heldFill);
        }

        if ($this->modelClass !== null) {
            $this->resolveSelectsUsing($this->componentChildren(), $this->modelClass);
        }

        return $this;
    }

    /**
     * v5's name for schema() (schemas/src/Concerns/HasComponents.php:51), as a schema closure
     * handed the modal's Form as `$schema` calls it.
     *
     * @param  array<Component>  $components
     */
    public function components(array $components): static
    {
        return $this->schema($components);
    }

    /**
     * The components schema() declared, the default slot only.
     *
     * @return list<Component>
     */
    public function getComponents(): array
    {
        return $this->componentChildren();
    }

    /**
     * @param  list<Component>  $components
     * @param  array<string, mixed>  $state
     */
    private function fillComponents(array $components, array $state): void
    {
        foreach ($components as $component) {
            if ($component instanceof Action) {
                continue;
            }

            if ($component instanceof Field) {
                $name = $component->propValue('name');

                if (is_string($name) && array_key_exists($name, $state)) {
                    $this->fillField($component, $state[$name]);
                }

                continue;
            }

            $this->fillComponents($component->componentChildren(), $state);
            $this->fillComponents($component->slotComponents(), $state);
        }
    }

    /**
     * The form owns no record, so the page that filled it calls this too; a resource page does it
     * for you.
     */
    public function fillRelationships(Model $parent): static
    {
        $this->applyRelationshipContext($parent);

        foreach ($this->relationshipContainers() as $container) {
            $container->fillFromRelationship($container->getRelatedRecord($parent));
        }

        foreach ($this->relationshipFields() as $field) {
            $state = $field->stateFromRelationship($parent);

            if ($state !== null) {
                $this->fill([$field->getName() => $state]);
            }
        }

        foreach ($this->relationshipRepeaters() as $repeater) {
            $repeater->fillFromRelationship($repeater->relatedRecords($parent));
        }

        return $this;
    }

    /**
     * By each field's full name, for a prefill read to merge with the record's attributes.
     *
     * @return array<string, mixed>
     */
    public function relationshipState(Model $parent): array
    {
        $this->applyRelationshipContext($parent);

        $state = [];

        foreach ($this->relationshipContainers() as $container) {
            $state = [...$state, ...$container->stateFromRelationship($container->getRelatedRecord($parent))];
        }

        foreach ($this->relationshipFields() as $field) {
            $state[$field->getName()] = $field->stateFromRelationship($parent);
        }

        foreach ($this->relationshipRepeaters() as $name => $repeater) {
            $state[$name] = $repeater->stateFromRelationship($parent);
        }

        return $state;
    }

    /**
     * Once per relation: the first visible container naming it decides, as in v5, and only the
     * fields containers draw are written. A relationship repeater saves from its validated rows,
     * claims checked first. Call after saving the parent; a BelongsTo saves the parent again once
     * it points at its record.
     *
     * @param  array<string, mixed>  $validated
     */
    public function saveRelationships(Model $parent, array $validated): void
    {
        // Checked again over the saved record: a page calls this without the pre-check, and a
        // hook may have changed the relation's membership. A form drawn for a create judges what
        // it offers as drawn, with no record, so a part drawn only on a create still saves.
        $drawnWithoutRecord = $this->operation === Operation::Create;
        $claimed = $this->claimsAgainst($parent, $validated, $drawnWithoutRecord);

        $sharing = [];

        foreach ($this->relationshipContainers(visibleOnly: true) as $container) {
            $sharing[(string) $container->getRelationshipName()][] = $container;
        }

        foreach ($sharing as $name => $containers) {
            $drawn = array_merge(...array_map(static fn (CanEntangleWithSingularRelationships $container): array => $container->savedFieldNames(), $containers));

            /** @var array<string, mixed>|null $state a relation's state is keyed by its fields' own names */
            $state = is_array($validated[$name] ?? null) ? self::onlyPaths($validated[$name], $drawn) : null;

            $containers[0]->saveRelationship($parent, $state, $containers);
        }

        // Only a field the form offers writes, as v5 saves no disabled or hidden field's
        // relationship; one validation excluded is absent and keeps what the record has.
        foreach ($this->relationshipFields(offeredOnly: true) as $field) {
            $name = $field->getName();

            if (array_key_exists($name, $validated)) {
                $field->saveRelationship($parent, $validated[$name]);
            }
        }

        foreach ($claimed as [$repeater, $rows]) {
            $repeater->saveRelationship($parent, $rows, $drawnWithoutRecord);
        }
    }

    /**
     * Every relationship repeater's claims checked before the record is written, so a refused one
     * never reaches the page's hooks. A null record is a create: no record is a member yet.
     *
     * @param  array<string, mixed>  $validated
     *
     * @throws ValidationException
     */
    public function validateRelationshipClaims(?Model $record, array $validated): void
    {
        if ($this->relationshipRepeaters() === []) {
            return;
        }

        if ($record === null && $this->modelClass === null) {
            throw new LogicException('validateRelationshipClaims() on a create needs the form\'s model(), to know the relation a claim names.');
        }

        $this->claimsAgainst($record ?? new ($this->modelClass)(), $validated, drawnWithoutRecord: $record === null);
    }

    /**
     * What was shown is judged against what was validated, with the record as the closures'
     * record, or none for a form drawn for a create, as the create page drew it; then the offered
     * repeaters' claims. The form now holds the reader's values as defaults, so it may not be
     * rendered.
     *
     * @param  array<string, mixed>  $validated
     * @return list<array{Repeater, list<array<string, mixed>>}>
     *
     * @throws ValidationException
     */
    private function claimsAgainst(Model $parent, array $validated, bool $drawnWithoutRecord): array
    {
        $this->consumedByValidation = true;
        $this->record = $drawnWithoutRecord ? null : $parent;
        // Over the parent, so a field validation excluded reads what the record holds.
        $this->pushState(FormState::make(array_replace($parent->attributesToArray(), $validated)));

        $claimed = [];

        foreach ($this->relationshipRepeaters(offeredOnly: true) as $name => $repeater) {
            if (array_key_exists($name, $validated)) {
                $claimed[] = [$repeater, $repeater->claimedRows($validated[$name], $parent, $drawnWithoutRecord)];
            }
        }

        return $claimed;
    }

    /** A fill's closures see the record being read, and the state filled so far. */
    private function applyRelationshipContext(Model $parent): void
    {
        $this->applyReactiveContext(ReactiveContext::make(FormState::make($this->seedState()), $this->operation, fn (string $path): ?Field => $this->fieldAt($path), $parent, $this->modelClass));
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
     * For saving the parent, as v5 marks a relation container dehydrated(false).
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function withoutRelationships(array $validated): array
    {
        $names = [
            ...array_map(static fn (CanEntangleWithSingularRelationships $container): string => (string) $container->getRelationshipName(), $this->relationshipContainers()),
            ...array_map(static fn (CanSaveThroughRelationship $field): string => $field->getName(), $this->relationshipFields()),
            ...array_keys($this->relationshipRepeaters()),
        ];

        return array_diff_key($validated, array_flip($names));
    }

    /**
     * Refused: an Oriel Form is the page's submit root, which HTML cannot nest, and owns no record.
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
     * A form inside this one (an option form) is its own and is not searched, nor is an action's modal.
     *
     * @return list<CanEntangleWithSingularRelationships>
     */
    private function relationshipContainers(bool $visibleOnly = false): array
    {
        return self::relationshipContainersIn([...$this->componentChildren(), ...$this->slotComponents()], $visibleOnly);
    }

    /**
     * The fields whose value is written through their relation rather than the record's
     * attributes, outside relation containers. One inside a container is refused: the container
     * saves the related record's attributes and nothing else. Offered only: visible, enabled and
     * dehydrated, under visible containers; a disabled field's relation is not saved even when it
     * calls dehydrated(), as v5 saves it only under saveRelationshipsWhenDisabled().
     *
     * @return list<CanSaveThroughRelationship&Field>
     */
    private function relationshipFields(bool $offeredOnly = false): array
    {
        return self::relationshipFieldsWithin([...$this->componentChildren(), ...$this->slotComponents()], false, $offeredOnly);
    }

    /**
     * @param  array<Component>  $components
     * @return list<CanSaveThroughRelationship&Field>
     */
    private static function relationshipFieldsWithin(array $components, bool $contained, bool $offeredOnly): array
    {
        $found = [];

        foreach ($components as $component) {
            if ($component instanceof Form || $component instanceof Action || ($offeredOnly && ! $component->isVisible())) {
                continue;
            }

            if ($component instanceof CanSaveThroughRelationship && $component instanceof Field) {
                if (! $component->savesThroughRelationship() || ($offeredOnly && ($component->isDisabled() || ! $component->isDehydrated()))) {
                    continue;
                }

                if ($contained) {
                    throw new LogicException(sprintf('The %s "%s" sits in a relation container and saves through its own relationship("%s"), which the container cannot write. Name it for a BelongsTo foreign key, or move it out of the container.', Str::of(class_basename($component))->headline()->lower(), $component->getName(), (string) $component->getRelationshipName()));
                }

                if (str_contains($component->getName(), '.')) {
                    throw new LogicException(sprintf('The %s "%s" has a dotted name and saves through its relationship("%s"), so its value would land in an attribute the relation never reads. Name it without dots.', Str::of(class_basename($component))->headline()->lower(), $component->getName(), (string) $component->getRelationshipName()));
                }

                $found[] = $component;

                continue;
            }

            $found = [...$found, ...self::relationshipFieldsWithin(
                [...$component->componentChildren(), ...$component->slotComponents()],
                $contained || ($component instanceof CanEntangleWithSingularRelationships && $component->getRelationshipName() !== null),
                $offeredOnly,
            )];
        }

        return $found;
    }

    /**
     * The repeaters whose rows are records of a relation, by name, offered as relationshipFields()
     * judges it. One inside a relation container is refused by the container.
     *
     * @return array<string, Repeater>
     */
    private function relationshipRepeaters(bool $offeredOnly = false): array
    {
        $found = [];
        $walk = function (array $components) use (&$walk, &$found, $offeredOnly): void {
            foreach ($components as $component) {
                if ($component instanceof Form || $component instanceof Action || ($offeredOnly && ! $component->isVisible())) {
                    continue;
                }

                if (! $component instanceof Repeater) {
                    $walk([...$component->componentChildren(), ...$component->slotComponents()]);

                    continue;
                }

                $name = $component->propValue('name');

                if (is_string($name) && $component->hasRelationship() && ! ($offeredOnly && ($component->isDisabled() || ! $component->isDehydrated()))) {
                    $found[$name] = $component;
                }
            }
        };

        $walk([...$this->componentChildren(), ...$this->slotComponents()]);

        return $found;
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
     * Judged while a modal builds, before any state: a container its operation hides is left out,
     * and one whose visibility reads state is counted.
     *
     * @return list<string>
     */
    public function relationshipFieldNamesUnderOperation(): array
    {
        $this->applyReactiveContext(ReactiveContext::make(FormState::unavailable(), $this->operation, static fn (string $path): ?Field => null, $this->record, $this->modelClass));

        $shown = static function (Component $component): bool {
            try {
                return $component->isVisible();
            } catch (LogicException) {
                return true;
            }
        };

        $found = [];
        $walk = function (array $components) use (&$walk, &$found, $shown): void {
            foreach ($components as $component) {
                if ($component instanceof Form || $component instanceof Action || ! $shown($component)) {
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
     * For a check that must know what a modal posts.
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
     * The names of the fields this form saves through their own relations.
     *
     * @return list<string>
     */
    public function relationshipSyncFieldNames(): array
    {
        return array_map(static fn (CanSaveThroughRelationship $field): string => $field->getName(), $this->relationshipFields());
    }

    /**
     * Every relation this form writes through, anywhere in its tree: a field's own relationship()
     * and a container's. A nested resource refuses the one that is its inverse. A relationship
     * Repeater is not listed: it accepts only a HasOne or HasMany (a BelongsTo is refused where it
     * saves), so it cannot save through the inverse.
     *
     * @return list<array{kind: string, name: string, relationship: string}>
     */
    public function savedRelations(): array
    {
        $found = [];
        $walk = function (array $components) use (&$walk, &$found): void {
            foreach ($components as $component) {
                if ($component instanceof Form || $component instanceof Action) {
                    continue;
                }

                $relationship = match (true) {
                    $component instanceof CanSaveThroughRelationship => ['field', $component->getName(), $component->getRelationshipName()],
                    $component instanceof CanEntangleWithSingularRelationships => ['container', Str::of(class_basename($component))->headline()->lower()->toString(), $component->getRelationshipName()],
                    default => null,
                };

                if ($relationship !== null && $relationship[2] !== null) {
                    $found[] = ['kind' => $relationship[0], 'name' => $relationship[1], 'relationship' => $relationship[2]];
                }

                $walk([...$component->componentChildren(), ...$component->slotComponents()]);
            }
        };

        $walk([...$this->componentChildren(), ...$this->slotComponents()]);

        return $found;
    }

    /**
     * The relationship fields a modal draws outside relation containers, for the same check.
     *
     * @param  list<Component>  $components
     * @return list<CanSaveThroughRelationship>
     */
    public static function relationshipSaveFieldsIn(array $components): array
    {
        $found = [];
        $walk = function (array $components) use (&$walk, &$found): void {
            foreach ($components as $component) {
                if ($component instanceof Form || $component instanceof Action || ($component instanceof CanEntangleWithSingularRelationships && $component->getRelationshipName() !== null)) {
                    continue;
                }

                if ($component instanceof CanSaveThroughRelationship) {
                    if ($component->getRelationshipName() !== null) {
                        $found[] = $component;
                    }

                    continue;
                }

                $walk([...$component->componentChildren(), ...$component->slotComponents()]);
            }
        };

        $walk($components);

        return $found;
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
                if ($component instanceof Form || $component instanceof Action || ($visibleOnly && ! $component->isVisible())) {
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
     * A nested modal's chain, root first, itself last, for its closures' `$parentAction` and
     * `$mountedActions`. Set by the action whose fields this form lends.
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
     * The model the form's relationship selects resolve against, applied to the built tree now and
     * again by schema(). Resource pages call it.
     *
     * @param  class-string<Model>  $model
     */
    public function model(string $model): static
    {
        $this->modelClass = $model;
        $this->resolveSelectsUsing($this->componentChildren(), $model);

        return $this;
    }

    /**
     * A relation container gives its selects the related model, as in v5.
     *
     * @param  list<Component>  $components
     * @param  class-string<Model>  $model
     */
    private function resolveSelectsUsing(array $components, string $model): void
    {
        foreach ($components as $component) {
            if ($component instanceof CanSaveThroughRelationship) {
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
     * For async-search selects without an explicit optionsUrl. Called by the Resource pages.
     *
     * @param  callable(string): string  $urlFor
     */
    public function prepareAsyncOptionUrls(callable $urlFor): static
    {
        $this->injectAsyncOptionUrls($this->selectFieldsIn($this->componentChildren()), $urlFor);

        return $this;
    }

    /**
     * For selects whose options a resource's create-option route creates. A resource form calls
     * it with the same resolver as prepareAsyncOptionUrls(): the route answers a POST to that url.
     *
     * @param  callable(string): string  $urlFor
     */
    public function prepareCreateOptionUrls(callable $urlFor): static
    {
        foreach ($this->selectFieldsIn($this->componentChildren()) as $select) {
            if ($select->createsOptionsThroughRoute()) {
                $select->routeCreateOptionsTo($urlFor($select->getName()));
            }
        }

        return $this;
    }

    /** The select a create-option request names, among those the page draws enabled; null 404s. */
    public function findCreateOptionSelect(string $name): ?Select
    {
        return array_find(
            $this->answerableSelectsIn($this->componentChildren()),
            static fn (Select $select): bool => $select->getName() === $name && $select->createsOptionsThroughRoute(),
        );
    }

    /** Null makes the route 404. */
    public function findAsyncSelect(string $name): ?Select
    {
        return $this->asyncSelectNamed($this->answerableSelectsIn($this->componentChildren()), $name);
    }

    /**
     * The url is where the renderer POSTs the form state to rebuild the schema; the answer is an
     * ordinary Inertia partial. A url rather than a boolean because not every form has somewhere
     * to re-evaluate (a prefetched modal form, a hand-wired envelope). Pages call this for you.
     */
    public function reactive(string $url): static
    {
        if ($url === '') {
            throw new InvalidArgumentException('A reactive form needs the URL its state posts to for re-evaluation.');
        }

        return $this->prop('reactive', $url);
    }

    /**
     * Whether a re-evaluation would answer anything (a closure condition or prop, or a hook).
     * Otherwise the form serializes as non-reactive, so it costs no round trip.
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
     * Its key, else its action, else its save url, all already on the node. Never a position,
     * which shifts between requests and could send a draft to another record. Public for the Page.
     */
    public function reactiveScopeKey(): ?string
    {
        $action = $this->propValue('action');
        $save = $this->propValue('save');

        // An empty action names nothing.
        return $this->keyValue()
            ?? (is_string($action) && $action !== '' ? $action : null)
            ?? (is_array($save) && is_string($save['url'] ?? null) ? $save['url'] : null);
    }

    /**
     * What `$operation` resolves to and visibleOn()/hiddenOn()/disabledOn() gate on. Resource
     * pages set it.
     */
    public function operation(Operation|string|null $operation): static
    {
        $this->operation = is_string($operation)
            ? (Operation::tryFrom($operation) ?? throw new InvalidArgumentException(sprintf('Unknown operation "%s".', $operation)))
            : $operation;

        return $this;
    }

    public function getOperation(): ?Operation
    {
        return $this->operation;
    }

    /**
     * What `$record` resolves to in this form's closures, and a relation container's parent.
     * Resource record pages set it; a records() row's modal gets the row's array, as v5's schema's
     * BelongsToModel::record() takes one.
     *
     * @param  Model|array<string, mixed>|null  $record
     */
    public function record(Model|array|null $record): static
    {
        $this->record = $record;

        return $this;
    }

    /** @return Model|array<string, mixed>|null */
    public function getRecord(): Model|array|null
    {
        return $this->record;
    }

    /**
     * The operation and record a resource page's save handler put on the request, for a form the
     * request built; one the form already has is kept.
     */
    public function adoptRequestContext(Request $request): static
    {
        $context = $request->attributes->get(self::REQUEST_CONTEXT);

        if (! is_array($context)) {
            return $this;
        }

        if ($this->operation === null && ($context['operation'] ?? null) instanceof Operation) {
            $this->operation = $context['operation'];
        }

        if ($this->record === null && ($context['record'] ?? null) instanceof Model) {
            $this->record = $context['record'];
        }

        if ($this->modelClass === null && is_string($context['model'] ?? null) && is_a($context['model'], Model::class, true)) {
            $this->modelClass = $context['model'];
        }

        return $this;
    }

    /**
     * Put on the request by a resource page's save handler before its FormRequest resolves.
     */
    /**
     * @param  class-string<Model>|null  $model  what `$model` resolves to with no record, as a create form's resource or relationship gives it
     */
    public static function shareRequestContext(Request $request, Operation $operation, ?Model $record, ?string $model = null): void
    {
        $request->attributes->set(self::REQUEST_CONTEXT, ['operation' => $operation, 'record' => $record, 'model' => $model]);
    }

    /**
     * Set by the Page from the posted payload; absent on a first render, where the seed is the
     * literal defaults.
     */
    public function state(FormState $state): static
    {
        $this->submittedState = $state;

        return $this;
    }

    /**
     * The page refuses a reactive modal action inside a form: it rebuilds a modal's action with no
     * form state for its surroundings.
     *
     * @return list<Component>
     */
    #[\Override]
    public function actionSearchChildren(): array
    {
        return [];
    }

    /**
     * The call route's walk into a page form (ADR-0170 amendment of 2026-11-30), which runs a
     * component action's closure without form state, unlike a reactive modal action.
     *
     * @internal
     *
     * @return list<Component>
     */
    public function callSearchChildren(): array
    {
        return parent::actionSearchChildren();
    }

    /**
     * Runs the reactive pass without serializing, for a modal that draws the same fields, so one
     * engine serves both. Returns the paths a `$set` wrote.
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
     * The reactive context lands here: a child's visible() must see `$get` before its parent
     * places it, and toNodeGuarded() resolves these props before walking the children. The state
     * only arrives after assembly, so an eager walk like fill()'s cannot work.
     *
     * @return array<string, mixed>
     */
    #[\Override]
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

        if ((isset($props['live']) || isset($props['statePath'])) && ($props['method'] ?? 'post') !== 'get') {
            throw new LogicException('A form takes live() and statePath() only with method(\'get\'): each change submits the form as a visit, which only a GET form makes.');
        }
        $props['submitLabel'] ??= $this->chrome('forms.submit');

        // Always emitted: the form cannot know whether the response will carry an error no field
        // answers for.
        $props['translations'] = [
            'orphanErrors' => $this->chrome('forms.orphan_errors'),
        ];

        // The client does not follow a changed default (it would clobber a keystroke that raced
        // the request), so the paths a `$set` wrote travel as their own list.
        $written = $this->submittedState?->writtenPaths() ?? [];

        if ($written !== []) {
            $props['reactiveWrites'] = $written;
        }

        return $props;
    }

    /**
     * A container may defer inside a form, and so may a wizard step itself, but no container
     * defers inside a repeater item, a builder block or a wizard step. Public for the page.
     */
    public function refuseDeferredItemAndStepContainers(): void
    {
        foreach ($this->reactiveComponents() as $component) {
            $surface = match (true) {
                $component instanceof Repeater => 'a repeater item',
                $component instanceof Builder => 'a builder block',
                $component instanceof Wizard => 'a wizard step',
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
                if ($descendant instanceof ModalTableSelect && $surface !== 'a wizard step') {
                    throw new LogicException(sprintf('The modal table select "%s" sits inside %s. Its table loads on the page\'s own requests, which do not redraw a row or a modal, so it is not supported there yet.', $descendant->getName(), $surface));
                }

                if ($descendant instanceof DefersLoading && ! $descendant instanceof Table && ! ($descendant instanceof Step && $surface === 'a wizard step') && $descendant->declaresLoadingDeferral()) {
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
     * The page chose what to withhold before any hook ran; a section a `$set` wrote into is sent
     * now, or the written value would reach no field.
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

            foreach (self::withheldOutsideActions($component) as $descendant) {
                $name = $descendant instanceof Field ? $descendant->propValue('name') : null;

                if (is_string($name) && isset($paths[$name])) {
                    $component->release();

                    break;
                }
            }
        }
    }

    /**
     * Seeds the state, pushes the context onto the subtree, and fires the changed field's hooks.
     * On a first render the seed is the literal defaults (the record, after fill()); a closure
     * default contributes nothing, since evaluating it needs the seed. A hidden field's value
     * stays in the state, as v5's Get does with `withHidden: true`.
     */
    private function prepareReactiveContext(): void
    {
        if ($this->operation === null && $this->record === null && ! $this->hasProp('reactive')) {
            return;
        }

        $this->pushState($this->submittedState);
    }

    /**
     * The ungated body: validation calls it with the posted body even on a form with no
     * re-evaluation endpoint.
     */
    private function pushState(?FormState $state): void
    {
        // Captured before the fill, which makes the new value current.
        $old = $this->seedState();
        $parentDefaults = $this->parentReadingDefaults();

        if ($state !== null) {
            // The posted state is the truth, and subtree-owning fields need it before any
            // condition runs.
            $this->fill($state->all());

            // A field in a deferred container is absent until sent; its seed stands in.
            $state->fillAbsent($this->deferredSeed($old));
        }

        $state ??= FormState::make($old);

        $context = ReactiveContext::make($state, $this->operation, fn (string $path): ?Field => $this->fieldAt($path), $this->record, $this->modelClass, $this->mountedActions);

        $this->applyReactiveContext($context);

        $updated = $state->updatedPath();

        $this->adoptParentDefaults($state, $parentDefaults);
        $this->callStateWriter($state);

        if ($updated === null) {
            return;
        }

        $field = $this->fieldAt($updated);

        if ($field === null) {
            return;
        }

        $field->rememberOldState($old);
        $field->callAfterStateUpdated($state);

        // v5's callAfterStateUpdated() bubbles to the parent component (schemas HasState.php), so
        // an item field's change also runs its repeater's or builder's hooks, after its own.
        $owner = $field->propValue('name') === $updated && ($item = self::itemPath($updated)) !== null ? $this->fieldNamed($item['owner']) : null;

        if ($owner instanceof Repeater || $owner instanceof Builder) {
            $owner->rememberOldState($old);
            $owner->callAfterStateUpdated($state);
        }

        $this->applyWrittenState($state);
    }

    /**
     * Runs the closure of the action whose click sent this pass, then writes what it set back, as
     * a hook's writes are. Only an action this form draws and enables: a hidden or disabled one,
     * one under a hidden container, an item action hidden for its item or clicked in an item the
     * state does not hold, or a key naming none runs nothing.
     */
    private function callStateWriter(FormState $state): void
    {
        $key = $state->calledAction();

        if ($key === null) {
            return;
        }

        $drawn = [];
        /** @var SplObjectStorage<Component, Field> $owners */
        $owners = new SplObjectStorage;
        $walk = function (array $components, ?Field $owner = null) use (&$walk, &$drawn, $owners): void {
            foreach ($components as $component) {
                if ($component instanceof Form || ! $component->isVisible()) {
                    continue;
                }

                $drawn[] = $component;

                if ($owner !== null) {
                    $owners[$component] = $owner;
                }

                // A group's members are its field's own actions, as v5's prepareActionGroup() hands them the component.
                $walk($component->componentChildren(), $component instanceof ActionGroup ? $owner : null);
                $walk($component->drawnSlotComponents(), $component instanceof Field ? $component : null);
            }
        };
        $walk([...$this->componentChildren(), ...$this->slotComponents()]);

        // A call naming a field runs that field's own action, so one key on many fields (v5's factory
        // idiom) runs the clicked one. A call naming none keeps the first match.
        $field = $state->calledItem() === null ? $state->calledField() : null;

        foreach ($drawn as $component) {
            if ($component instanceof Action && $component->writesState() && $component->deriveKey() === $key && ! $component->isDisabled()
                && ($field === null || ($owners[$component] ?? null)?->propValue('name') === $field)) {
                if (($refusal = $component->refusedUnderNotification()) !== null) {
                    $component->sendUnauthorizedNotification($refusal);

                    return;
                }

                // A field's own action (an affix or a hint) gets the field and its state, as v5's schema component action does.
                $owner = $owners[$component] ?? null;
                $component->callWritingState($owner instanceof Field ? ['component' => $owner, 'schemaComponent' => $owner, 'state' => $state->get((string) $owner->stateName()), 'schemaComponentState' => $state->get((string) $owner->stateName())] : []);
                $this->applyWrittenState($state);

                return;
            }

            $item = $state->calledItem();

            if ($item !== null && $component instanceof Field && $component->propValue('name') === $state->calledField() && ($action = $component->itemActionWritingState($key, $item)) !== null) {
                // Its authorization reads the item, as the call route asks it.
                if (($refusal = $action->mergeArguments(['item' => (string) $item])->refusedUnderNotification()) !== null) {
                    $action->sendUnauthorizedNotification($refusal);

                    return;
                }

                $action->callWritingState(['arguments' => ['item' => (string) $item], 'component' => $component]);
                $this->applyWrittenState($state);

                return;
            }
        }
    }

    /**
     * A nested modal's parent-drawn defaults. A re-evaluation answers a field with its
     * posted value, so a default drawn from the parents would never reach a field the form already
     * holds; the renderer names the fields still at their first-paint seed until an answer lands,
     * and those take the parent-drawn value, written back as a `$set` is.
     *
     * @param  array<string, array{0: Field, 1: Closure}>  $defaults  by field name, read before the fill
     */
    private function adoptParentDefaults(FormState $state, array $defaults): void
    {
        if ($defaults === []) {
            return;
        }

        foreach ($defaults as $name => [$field, $default]) {
            $drawn = $field->evaluate($default);

            if ($drawn !== $state->get($name)) {
                $state->set($name, $drawn);
            }
        }

        $this->applyWrittenState($state);
    }

    /**
     * The closure defaults that read the parents, of the fields the renderer named as untouched,
     * taken before a fill replaces them with the posted values.
     *
     * @return array<string, array{0: Field, 1: Closure}>
     */
    private function parentReadingDefaults(): array
    {
        if ($this->mountedActions === [] || $this->openingFields === []) {
            return [];
        }

        $defaults = [];

        foreach ($this->formFields([...$this->componentChildren(), ...$this->slotComponents()]) as $field) {
            $name = $field->propValue('name');
            $default = $field->propValue('default');

            if (is_string($name) && in_array($name, $this->openingFields, true) && $default instanceof Closure && $field->readsParentAction()) {
                $defaults[$name] = [$field, $default];
            }
        }

        return $defaults;
    }

    /**
     * Writes what `$set` wrote back onto the owning fields, so a hook is visible. Only the written
     * paths: the reader may have typed elsewhere while the request was in flight.
     */
    private function applyWrittenState(FormState $state): void
    {
        foreach ($state->writtenPaths() as $path) {
            $item = $this->fieldNamed($path) === null ? self::itemPath($path) : null;

            if ($item !== null) {
                $this->fieldNamed($item['owner'])?->writeItemState($item['index'], $item['rest'], $state->get($path));

                continue;
            }

            $value = $state->get($path);

            if ($value === null) {
                $this->fieldNamed($path)?->forgetDefault();

                continue;
            }

            if (($field = $this->fieldNamed($path)) !== null) {
                $this->fillField($field, $value);
            }
        }
    }

    /** A field's fill, with the record the form fills from for a file upload's retained token to name. */
    private function fillField(Field $field, mixed $value): void
    {
        if ($field instanceof FileUpload) {
            $field->retainedFor($this->record instanceof Model ? $this->record : null);
        }

        $field->fillDefault($value);
    }

    /**
     * `items.2.data.text` into owner, index and remainder, or null for a flat name. The index is
     * the first numeric segment, since nesting is refused: the owner may be dotted (`meta.items`)
     * and a simple row (`tags.1`) has no remainder.
     *
     * @return array{owner: string, index: int, rest: string}|null
     */
    private static function itemPath(string $path): ?array
    {
        if (preg_match('/^(.+?)\.(\d+)(?:\.(.+))?$/', $path, $matches) !== 1) {
            return null;
        }

        return ['owner' => $matches[1], 'index' => (int) $matches[2], 'rest' => $matches[3] ?? ''];
    }

    /**
     * What a deferring container withholds from this form: its subtree, less the modal of an
     * action, whose fields post outside the form.
     *
     * @return list<Component>
     */
    private static function withheldOutsideActions(DefersLoading&Component $container): array
    {
        $found = [];
        $pending = $container->componentChildren();

        while (($component = array_shift($pending)) !== null) {
            if ($component instanceof Action) {
                continue;
            }

            $found[] = $component;
            array_push($pending, ...$component->componentChildren(), ...$component->slotComponents());
        }

        return $found;
    }

    /**
     * Seed entries for fields inside a deferring container. Named slots are sent at once, so their
     * fields never appear here.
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

            foreach (self::withheldOutsideActions($component) as $descendant) {
                $name = $descendant instanceof Field ? $descendant->propValue('name') : null;

                if (is_string($name)) {
                    $names[$name] = true;
                }
            }
        }

        return array_filter($seed, static fn (string|int $path): bool => isset($names[(string) $path]) || isset($names[explode('.', (string) $path)[0]]), ARRAY_FILTER_USE_KEY);
    }

    /**
     * An ordinary field seeds its literal default (the record, after fill()); a subtree-owning
     * field seeds subtreeSeed() at the dotted paths a row condition reads. seedComponents() rather
     * than reactiveComponents(): item templates are named for authoring (`kind`), and descending
     * would clobber a top-level field of that name.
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
     * The field a state path addresses: an exact name first, else an item path resolved to the
     * field inside its owner (`items.2.detail` finds `detail` under `items`).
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

        if (! $owner instanceof OwnsSubtreeState) {
            return null;
        }

        // A clone bound to the row, so the hook reads its own state and resolves `$get` in its row
        // (ADR-0158); the template's field is named without the row.
        $row = $this->reactiveContext()?->state->get($item['owner'].'.'.$item['index']);

        return array_find(
            $owner->itemSchemaFor((string) $item['index'], $row)->reactiveComponents(),
            static fn (Component $descendant): bool => $descendant instanceof Field && $descendant->propValue('name') === $path,
        );
    }

    private function fieldNamed(string $name): ?Field
    {
        return array_find(
            $this->reactiveComponents(),
            static fn (Component $component): bool => $component instanceof Field && $component->propValue('name') === $name,
        );
    }

    #[\Override]
    protected function type(): string
    {
        return 'form';
    }
}
