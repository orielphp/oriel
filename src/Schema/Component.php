<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema;

use BackedEnum;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Concerns\CanGrow;
use Oriel\Oriel\Schema\Concerns\CanOrderColumns;
use Oriel\Oriel\Schema\Concerns\CanSpanColumns;
use Oriel\Oriel\Schema\Concerns\Configurable;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;
use Oriel\Oriel\Schema\Concerns\HasExtraAttributes;
use Oriel\Oriel\Schema\Concerns\ResolvesChrome;
use Oriel\Oriel\Schema\Contracts\CanEntangleWithSingularRelationships;
use Oriel\Oriel\Schema\Contracts\DefersLoading;
use Oriel\Oriel\Schema\Contracts\OwnsSubtreeState;
use Oriel\Oriel\Schema\Enums\DeferTrigger;
use Oriel\Oriel\Schema\Enums\Operation;
use Oriel\Oriel\Schema\Support\FormState;
use Oriel\Oriel\Schema\Support\ReactiveContext;
use ReflectionFunction;
use ReflectionNamedType;
use ReflectionParameter;
use TypeError;

/**
 * Base schema builder emitting the node shape. A prop holding a Closure is resolved once at
 * serialization; the wire never carries a closure, only the value it resolved to.
 */
abstract class Component
{
    use CanGrow;
    use CanOrderColumns;
    use CanSpanColumns;
    use Configurable;
    use EvaluatesClosures {
        evaluate as private evaluateNamed;
    }

    // The machinery only. No public setter lands here, because a bag must be drawn by an adapter
    // and only a few surfaces draw one; a setter on every component would promise a capability the
    // rest lack.
    use HasExtraAttributes;
    use ResolvesChrome;

    /**
     * The protocol schema's slotName pattern: kebab-case, the shape of an unnamespaced type name.
     */
    private const string SLOT_NAME_PATTERN = '/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/';

    /** @var array<string, mixed> */
    private array $props = [];

    private bool $isLazyLoaded = true;

    private ?string $placeholderHeight = null;

    /** @var array<string, mixed> */
    private array $propDefaults = [];

    /** @var list<Component> */
    private array $children = [];

    /** @var array<string, list<Component>> */
    private array $slots = [];

    /**
     * Per slot, v5's `Action|Closure` entries in declared order, for a slot holding a closure: each
     * closure resolves once, with this component's injections, when the slot is first read.
     *
     * @var array<string, list<Component|Closure>>
     */
    private array $slotEntries = [];

    /** @var array<string, true> */
    private array $resolvedSlotEntries = [];

    /**
     * The component whose schema() or slot() holds this one, for what a container cascades down.
     */
    private ?Component $container = null;

    private ?string $key = null;

    /** See resolveRelativeTo(). */
    private ?string $containerStatePath = null;

    private bool|Closure $visibleCondition = true;

    private bool|Closure $hiddenCondition = false;

    private bool $askedPerRow = false;

    /**
     * What this component's closures can see beyond themselves, pushed down by the owning Form
     * before serialization. Null for a form that declares no reactivity, which keeps its closures'
     * empty bag unchanged.
     */
    private ?ReactiveContext $reactiveContext = null;

    /**
     * The container that declared reactivity unavailable at this component's position, or null
     * when nothing has claimed either way. Named rather than boolean so the refusal can say which
     * container refused.
     *
     * Null is not "reactivity is unavailable": a bare component serialized on its own is in no
     * container at all, as every `fixtures/nodes/**` entry is, so an absent mark means unclaimed.
     */
    private ?string $reactivityUnavailableIn = null;

    final private function __construct() {}

    /**
     * A clone is deep through children and named slots.
     *
     * A component that expands one declared subtree once per item (RepeatableEntry, Repeater) must
     * mutate each copy without touching the template. PHP's shallow clone copies the children
     * array but shares the objects inside, so renaming a field inside an item's Grid would rename
     * the template's field too, and every item would agree on the last name written. Deep-cloning
     * here keeps that from depending on which class expands.
     *
     * Props are not deep-copied: a prop is a scalar, an array or an immutable Closure, so no item
     * can mutate one another sees.
     */
    public function __clone(): void
    {
        $this->children = array_map(
            static fn (Component $child): Component => clone $child,
            $this->children,
        );

        $this->slots = array_map(
            static fn (array $components): array => array_map(
                static fn (Component $component): Component => clone $component,
                $components,
            ),
            $this->slots,
        );

        $this->slotEntries = array_map(static fn (array $entries): array => array_map(static fn (Component|Closure $entry): Component|Closure => $entry instanceof Component ? clone $entry : $entry, $entries), $this->slotEntries);

        // A copy resolves its own closures, with its own state (a repeater item's).
        foreach (array_keys($this->resolvedSlotEntries) as $name) {
            $this->slots[$name] = [];
        }

        $this->resolvedSlotEntries = [];

        $this->adopt([...$this->children, ...array_merge(...array_values($this->slots) ?: [[]])], rebind: true);
    }

    /**
     * The first container to hold a component stays its container, so a form built around an
     * existing field for one request (an item action's, a modal's) cannot cut it off from the
     * disabled container it sits in. A clone rebinds its own copies.
     *
     * @param  array<Component>  $components
     */
    private function adopt(array $components, bool $rebind = false): void
    {
        foreach ($components as $component) {
            if ($rebind || $component->container === null) {
                $component->container = $this;
            }
        }
    }

    /** The author's disabled() on a component that offers it; the base declares none. */
    protected function declaredDisabled(): bool|Closure|null
    {
        return null;
    }

    /**
     * Whether what sits inside this component is cut off from the disabled state above it: an
     * action's modal form is judged by the action, never by the section the action sits in.
     */
    protected function cutsDisabledCascade(): bool
    {
        return false;
    }

    /**
     * v5's CanBeDisabled::isDisabled() reads `own || container->isDisabled()`, so a field's own
     * disabled(false) never overrides a disabled ancestor. A closure that reads form state counts
     * as enabled when `$withoutState` is set, as for a field's own, since the boundary has no row.
     */
    protected function isDisabledByContainer(bool $withoutState = false): bool
    {
        for ($above = $this->container; $above !== null; $above = $above->container) {
            if ($above->cutsDisabledCascade()) {
                return false;
            }

            if ($above->disablesWhatItHolds($withoutState)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether this ancestor's own declaration disables what it holds. A repeater's rows are judged
     * by the repeater's own dehydration, as they hang from a wrapper the chain does not cross.
     */
    protected function disablesWhatItHolds(bool $withoutState): bool
    {
        $declared = $this->declaredDisabled();

        if ($declared instanceof Closure && $withoutState && self::readsState($declared)) {
            return false;
        }

        try {
            return (bool) $this->evaluate($declared);
        } catch (TypeError) {
            return true;
        }
    }

    /**
     * Not written because a container above is disabled, which v5 decides by skipping the
     * container's whole child schema once the container is not dehydrated.
     */
    protected function isUnsavedByContainer(): bool
    {
        for ($above = $this->container; $above !== null; $above = $above->container) {
            if ($above->cutsDisabledCascade()) {
                return false;
            }

            if ($above->dropsWhatItHolds()) {
                return true;
            }
        }

        return false;
    }

    protected function dropsWhatItHolds(): bool
    {
        return $this->disablesWhatItHolds(false);
    }

    /**
     * As isUnsavedByContainer(), decided from the operation alone, as isHiddenAt() decides hidden.
     */
    protected function isUnsavedByContainerAt(string $operation): bool
    {
        for ($above = $this->container; $above !== null; $above = $above->container) {
            if ($above->cutsDisabledCascade()) {
                return false;
            }

            if ($above->dropsWhatItHoldsAt($operation)) {
                return true;
            }
        }

        return false;
    }

    protected function dropsWhatItHoldsAt(string $operation): bool
    {
        return self::conditionAt($this->declaredDisabled(), $operation) === true;
    }

    /**
     * Constructs an instance without applying global configuration. A type with construction sugar
     * in its make() builds through this, applies the sugar, then calls configure(), so a global
     * default sees the fully constructed instance. Only this base reaches the private constructor,
     * so a subclass make() constructs through here rather than `new static`.
     */
    protected static function instantiate(): static
    {
        return new static;
    }

    public static function make(): static
    {
        if (func_num_args() > 0) {
            throw new InvalidArgumentException(sprintf('%s::make() takes no arguments; pass children with ->schema([...]).', static::class));
        }

        $component = static::instantiate();
        $component->configure();

        return $component;
    }

    /**
     * The default slot.
     *
     * @param  array<Component>  $components
     */
    public function schema(array $components): static
    {
        $this->children = array_values($components);
        $this->adopt($this->children);

        return $this;
    }

    /**
     * A named region. "default" is forbidden: default content is always children.
     *
     * @param  array<Component>  $components
     */
    public function slot(string $name, array $components): static
    {
        if ($name === 'default') {
            throw new InvalidArgumentException('The "default" slot name is reserved; use schema() for default content.');
        }

        if (preg_match(self::SLOT_NAME_PATTERN, $name) !== 1) {
            throw new InvalidArgumentException(sprintf('Slot name "%s" must be kebab-case per the protocol schema.', $name));
        }

        $this->slots[$name] = array_values($components);
        $this->adopt($this->slots[$name]);

        return $this;
    }

    public function key(string $key): static
    {
        if ($key === '') {
            throw new InvalidArgumentException('The key must be a non-empty string per the protocol schema.');
        }

        $this->key = $key;

        return $this;
    }

    protected function hasKey(): bool
    {
        return $this->key !== null;
    }

    /**
     * The key itself, for a caller that needs to name this component rather than know it was keyed
     * (a row's hidden-actions list carries the keys of the actions it hides). Protected: Table
     * reaches it on an Action because both extend Component, which PHP allows on a sibling
     * instance, and nothing outside the hierarchy needs it.
     */
    protected function keyValue(): ?string
    {
        return $this->key;
    }

    /**
     * Whether this component appears on the wire at all. A component must be both visible and not
     * hidden to serialize; a falsy result omits it and its whole subtree, evaluated only when a
     * parent is about to place it. A root passed to Envelope::make() is never gated by its own
     * visibility, since there is no parent to omit it from.
     */
    public function visible(bool|Closure $condition = true): static
    {
        $this->visibleCondition = $condition;

        return $this;
    }

    /**
     * The inverse of visible(), stored as its own condition rather than a negation, so a hidden()
     * closure keeps its own parameter signature for name and type injection.
     */
    public function hidden(bool|Closure $condition = true): static
    {
        $this->hiddenCondition = $condition;

        return $this;
    }

    /**
     * The two visibility conditions as declared, for a comparison before and after a callback.
     *
     * @return array{0: bool|Closure, 1: bool|Closure}
     */
    protected function visibilityDeclaration(): array
    {
        return [$this->visibleCondition, $this->hiddenCondition];
    }

    /**
     * Hidden on this operation, for the save boundary, which has no row to evaluate a condition
     * against: decided by a literal or an operation-only closure (hiddenOn(), visibleOn()), and
     * otherwise not hidden.
     */
    protected function isHiddenAt(string $operation): bool
    {
        return self::conditionAt($this->hiddenCondition, $operation) === true
            || self::conditionAt($this->visibleCondition, $operation) === false;
    }

    /**
     * A condition decided from the operation alone: a literal, or a closure whose every parameter
     * is `operation` or `context`. Null when it needs anything more.
     */
    protected static function conditionAt(mixed $condition, string $operation): ?bool
    {
        if (is_bool($condition)) {
            return $condition;
        }

        if (! $condition instanceof Closure) {
            return null;
        }

        $arguments = [];

        foreach (new ReflectionFunction($condition)->getParameters() as $parameter) {
            if (! in_array($parameter->getName(), ['operation', 'context'], true)) {
                return null;
            }

            $arguments[$parameter->getName()] = $operation;
        }

        return (bool) $condition(...$arguments);
    }

    /**
     * v5's `$isLazyLoaded`: a component drawn in a page's widget band loads after the page unless
     * lazyLoaded(false). Read only there, so it never reaches the wire.
     */
    public function lazyLoaded(bool $condition = true): static
    {
        $this->isLazyLoaded = $condition;

        return $this;
    }

    /** @internal */
    public function isLazyLoaded(): bool
    {
        return $this->isLazyLoaded;
    }

    /**
     * v5's `$placeholderHeight`: the height of this widget's placeholder while it loads lazily,
     * for a widget whose drawn height its kind does not predict. Read only there.
     */
    public function placeholderHeight(?string $height): static
    {
        $this->placeholderHeight = $height;

        return $this;
    }

    /** @internal */
    public function getPlaceholderHeight(): ?string
    {
        return $this->placeholderHeight;
    }

    public function isVisible(): bool
    {
        return $this->isVisibleWith([]);
    }

    /**
     * Visibility with named values beside the bag: an item action is asked once per item, told
     * which.
     *
     * @param  array<string, mixed>  $named
     */
    public function isVisibleWith(array $named): bool
    {
        $bag = [...$this->evaluationBag(), ...$named];

        return ($this->leftForRow($this->visibleCondition, $bag) || (bool) $this->evaluate($this->visibleCondition, $bag))
            && ($this->leftForRow($this->hiddenCondition, $bag) || ! (bool) $this->evaluate($this->hiddenCondition, $bag));
    }

    /**
     * Whether asking this component's visibility needs the reader's form state, which a request
     * with no form has none of.
     *
     * @internal
     */
    public function visibilityReadsState(): bool
    {
        return array_any([$this->visibleCondition, $this->hiddenCondition], static fn (bool|Closure $condition): bool => $condition instanceof Closure && self::readsState($condition));
    }

    /**
     * Hidden by something the server can ask alone: a literal, or a closure that reads no form
     * state, asked with the record the request holds or none, as the page asks it. A closure that
     * cannot take that record (a typed `$record` with none held) is refused, so it fails closed.
     * A condition reading `$get` is the reader's own UI logic and never counts.
     *
     * @internal
     */
    public function isHiddenWithoutState(): bool
    {
        if ($this->visibilityReadsState()) {
            return false;
        }

        try {
            return ! $this->isVisible();
        } catch (TypeError) {
            return true;
        }
    }

    /**
     * Marks a table's row action as one whose visibility is asked once per row, as v5 asks it at
     * draw time: a condition reading `$record` is left out of isVisible() while no record is lent
     * and asked by recordConditionsHold() for each row.
     *
     * @internal
     */
    public function askedPerRow(): static
    {
        $this->askedPerRow = true;

        return $this;
    }

    /** @internal */
    public function isMarkedPerRow(): bool
    {
        return $this->askedPerRow;
    }

    /**
     * Whether this component's visibility reads the record and so is decided row by row.
     *
     * @internal
     */
    public function isAskedPerRow(): bool
    {
        return $this->askedPerRow && $this->visibilityReadsRecord();
    }

    /**
     * The conditions isVisible() leaves for a row, asked of that row.
     *
     * @internal
     */
    public function recordConditionsHold(mixed $record): bool
    {
        if (! $this->askedPerRow) {
            return true;
        }

        foreach ([[$this->visibleCondition, true], [$this->hiddenCondition, false]] as [$condition, $wanted]) {
            if ($condition instanceof Closure && self::asksForRecord($condition) && (bool) $this->evaluate($condition, ['record' => $record]) !== $wanted) {
                return false;
            }
        }

        return true;
    }

    /** @param  array<string, mixed>  $bag */
    private function leftForRow(mixed $condition, array $bag): bool
    {
        return $this->askedPerRow && ($bag['record'] ?? null) === null && $condition instanceof Closure && self::asksForRecord($condition);
    }

    /**
     * Shows this component only for the given operations, hiding it for the rest. v5's signature:
     * accepts the enum, its string value, or a list mixing both, since v5 unwraps `Operation` and
     * compares strings.
     *
     * A closure rather than a resolved boolean, so the answer is computed when the operation is
     * known: a resource builds one form() for both its create and edit page, so a value baked in
     * at construction would be whichever page built first.
     *
     * @param  Operation|string|array<Operation|string>  $operations
     */
    public function visibleOn(Operation|string|array $operations): static
    {
        $wanted = self::operationValues($operations);

        return $this->visible(static fn (?string $operation): bool => $operation !== null && in_array($operation, $wanted, true));
    }

    /**
     * The inverse of visibleOn(), in its own condition slot for the reason hidden() gives: a
     * component must be both visible and not hidden.
     *
     * @param  Operation|string|array<Operation|string>  $operations
     */
    public function hiddenOn(Operation|string|array $operations): static
    {
        $wanted = self::operationValues($operations);

        return $this->hidden(static fn (?string $operation): bool => $operation !== null && in_array($operation, $wanted, true));
    }

    /**
     * @param  Operation|string|array<Operation|string>  $operations
     * @return list<string>
     */
    protected static function operationValues(Operation|string|array $operations): array
    {
        $values = [];

        foreach (is_array($operations) ? $operations : [$operations] as $operation) {
            if ($operation instanceof Operation) {
                $values[] = $operation->value;

                continue;
            }

            if (Operation::tryFrom($operation) === null) {
                throw new InvalidArgumentException(sprintf(
                    'Unknown operation "%s". The operations are %s.',
                    $operation,
                    implode(', ', array_map(static fn (Operation $case): string => $case->value, Operation::cases())),
                ));
            }

            $values[] = $operation;
        }

        return $values;
    }

    /**
     * Pushes the reactive context onto this component and its whole subtree. Public because the
     * caller is the owning Form, a sibling rather than an ancestor.
     */
    public function applyReactiveContext(ReactiveContext $context): void
    {
        $components = $this->reactiveComponents();

        foreach ($components as $component) {
            $component->reactiveContext = $context;
        }

        // A relation container's fields belong to the related record, as v5 gives its child schema
        // that record. Document order, so a nested container reads the record its outer one set.
        foreach ($components as $component) {
            if (! $component instanceof CanEntangleWithSingularRelationships || $component->getRelationshipName() === null || $component->reactiveContext === null) {
                continue;
            }

            // A records() row's array has no relationships.
            $parent = $component->reactiveContext->record instanceof Model ? $component->reactiveContext->record : null;
            $parentModel = $parent !== null ? $parent::class : $component->reactiveContext->model;
            $scoped = $component->reactiveContext->withRecord(
                $parent === null ? null : $component->getRelatedRecord($parent),
                $parentModel === null ? null : $component->relatedModelFor($parentModel),
            );

            foreach (array_slice($component->reactiveComponents(), 1) as $descendant) {
                $descendant->reactiveContext = $scoped;
            }
        }
    }

    /**
     * Every component a reactive pass must reach: subtreeComponents() plus the item template an
     * OwnsSubtreeState field keeps to one side.
     *
     * A Repeater holds its declared item schema in `$itemSchema` rather than in children or slots,
     * because it is a template cloned per row. subtreeComponents() walks children and slots only,
     * and widening it would change the guards, the Infolist walk and the nesting refusal that
     * depend on it. So reactivity gets its own walk, and fields in a repeater item template can
     * carry conditions.
     *
     * @return list<Component>
     */
    public function reactiveComponents(): array
    {
        $found = [$this];

        foreach ([...$this->componentChildren(), ...$this->slotComponents(), ...$this->itemTemplateComponents()] as $child) {
            foreach ($child->reactiveComponents() as $descendant) {
                $found[] = $descendant;
            }
        }

        return $found;
    }

    /**
     * Every component the first-render state seed may read: reactiveComponents()'s walk, except
     * that a field owning state below itself is a leaf.
     *
     * Reactivity must reach the item template's fields, because per-row conditions are declared
     * there. The seed must not read them, because their names are authoring names, not state
     * paths: a repeater child declared as `kind` only becomes `items.0.kind` on the serializer's
     * clone. Seeding `kind` would resolve a prefilled row's condition against nothing, and write a
     * top-level key that could overwrite a real field of the same name.
     *
     * The owner is asked for `subtreeSeed()` instead, which knows its own paths.
     *
     * @return list<Component>
     */
    public function seedComponents(): array
    {
        $found = [$this];

        if ($this instanceof OwnsSubtreeState) {
            return $found;
        }

        foreach ([...$this->componentChildren(), ...$this->stateSlotComponents()] as $child) {
            foreach ($child->seedComponents() as $descendant) {
                $found[] = $descendant;
            }
        }

        return $found;
    }

    /**
     * Whether anything here needs a reactive pass: a closure that asks for state by declaring
     * `$get` or `$set`, by name or by type.
     *
     * Asking the signature rather than noticing a closure is what keeps `options(fn () =>
     * config(...))`, which resolves identically on every pass, from making a form reactive and
     * adding round trips it has no reason to make.
     *
     * Field overrides this to add its own hooks, which need a pass whatever their signature.
     */
    public function needsReactivity(): bool
    {
        return array_any(
            [$this->visibleCondition, $this->hiddenCondition, $this->declaredDisabled(), ...array_values($this->props), ...array_merge(...array_values($this->slotEntries) ?: [[]])],
            static fn (mixed $value): bool => $value instanceof Closure && self::readsState($value),
        );
    }

    /**
     * Whether asking this component's visibility reads `$record`, so it is asked against the record
     * it was drawn with.
     *
     * @internal
     */
    public function visibilityReadsRecord(): bool
    {
        return self::holdsRecordReader([$this->visibleCondition, $this->hiddenCondition]);
    }

    /**
     * Whether anything drawn here reads the record: a closure naming `$record` or typed on a
     * model. A row action's modal holding one is withheld until its row names the record.
     */
    public function readsRecord(): bool
    {
        // Every closure the component holds, private ones on subclasses and traits included, since
        // any of them is evaluated with the record.
        return self::holdsRecordReader((array) $this);
    }

    /** @param  array<mixed>  $values */
    protected static function holdsRecordReader(array $values): bool
    {
        return array_any(
            $values,
            static fn (mixed $value): bool => ($value instanceof Closure && self::asksForRecord($value)) || (is_array($value) && self::holdsRecordReader($value)),
        );
    }

    protected static function asksForRecord(Closure $closure): bool
    {
        foreach (new ReflectionFunction($closure)->getParameters() as $parameter) {
            if ($parameter->getName() === 'record') {
                return true;
            }

            $type = $parameter->getType();

            if ($type instanceof ReflectionNamedType && ! $type->isBuiltin() && is_a($type->getName(), Model::class, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a closure asks for the state utilities, by the two routes injection resolves them:
     * the parameter name or its declared type. A nested modal's parents count: they arrive only
     * through its page's re-evaluation.
     */
    protected static function readsState(Closure $closure): bool
    {
        foreach (new ReflectionFunction($closure)->getParameters() as $parameter) {
            if (in_array($parameter->getName(), ['get', 'set'], true)) {
                return true;
            }

            $type = $parameter->getType();

            if ($type instanceof ReflectionNamedType && in_array($type->getName(), [Get::class, Set::class], true)) {
                return true;
            }
        }

        return self::asksForParent($closure);
    }

    /** Whether a closure asks for `$set`, by name or type, or for the parents a nested modal's pass hands it. */
    protected static function asksForSet(Closure $closure): bool
    {
        foreach (new ReflectionFunction($closure)->getParameters() as $parameter) {
            $type = $parameter->getType();

            if ($parameter->getName() === 'set' || ($type instanceof ReflectionNamedType && $type->getName() === Set::class)) {
                return true;
            }
        }

        return self::asksForParent($closure);
    }

    /** Whether anything this component holds asks for `$parentAction` or `$mountedActions`. */
    public function readsParentAction(): bool
    {
        return self::holdsParentReader((array) $this);
    }

    /** @param  array<mixed>  $values */
    private static function holdsParentReader(array $values): bool
    {
        return array_any(
            $values,
            static fn (mixed $value): bool => ($value instanceof Closure && self::asksForParent($value)) || (is_array($value) && self::holdsParentReader($value)),
        );
    }

    protected static function asksForParent(Closure $closure): bool
    {
        foreach (new ReflectionFunction($closure)->getParameters() as $parameter) {
            $type = $parameter->getType();

            if (in_array($parameter->getName(), ['parentAction', 'mountedActions'], true)
                || ($type instanceof ReflectionNamedType && $type->getName() === MountedAction::class)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The item template a field expands per row, for the walk above. Empty for
     * every component that has none.
     *
     * @return list<Component>
     */
    protected function itemTemplateComponents(): array
    {
        return [];
    }

    /**
     * Writes one value into one row of a field that owns the state beneath it, so
     * `$set('items.2.detail', 'x')` reaches the client rather than dying in the state object.
     *
     * The remainder after the index is a dotted path into the row, so one implementation serves
     * both shapes: a Repeater row is `['detail' => ...]` and a Builder row `['type' => ..., 'data'
     * => [...]]`, so `content.0.data.text` writes as far in as it needs.
     *
     * Declared here rather than on Field, as fillDefault() is: PHP resolves protected visibility
     * against the declaring class, and the caller is Form. The base is a no-op: a scalar field
     * owns no rows, and a path addressing one is ignored like any fill tolerance case.
     */
    protected function writeItemState(int $index, string $path, mixed $value): void {}

    /**
     * The item action of this field whose click writes form state, keyed and visible for the item
     * at $index, or null. The base owns no items. Public because the caller is the Form.
     */
    public function itemActionWritingState(string $key, int $index): ?Action
    {
        return null;
    }

    /**
     * Every closure a component evaluates gets its bag, as v5 injects its utilities into every one;
     * a caller's own named values win.
     *
     * @param  array<string, mixed>  $named
     */
    protected function evaluate(mixed $value, array $named = []): mixed
    {
        if (! $value instanceof Closure) {
            return $value;
        }

        // Read only when asked: a field's state passes its own cast, which evaluates closures.
        $state = self::asksForState($value) ? $this->closureState() : [];

        return $this->evaluateNamed($value, [...$this->evaluationBag(), ...$state, ...$named]);
    }

    /**
     * The named bag every closure on this component resolves against.
     *
     * The keys are always present, even with no context pushed. Without them a `fn (Get
     * $get)` on a non-reactive form would fall through to `app()->make(Get::class)` and die naming
     * the container instead of the mistake. With them it reaches {@see FormState::unavailable()},
     * which says what is missing. No serialized value changes either way.
     *
     * @return array<string, mixed>
     */
    protected function evaluationBag(): array
    {
        $prefix = $this->statePathPrefix();

        return [
            ...($this->reactiveContext ?? ReactiveContext::unavailable())->namedBag($prefix),
            'component' => $this,
            'parentRepeaterItemIndex' => self::repeaterItemIndex($prefix),
        ];
    }

    /**
     * `$state` and `$rawState`: the state of the container this component sits in, as in v5, while
     * the form's state is known. Empty otherwise, so a closure asking for them is refused by name.
     *
     * @return array<string, mixed>
     */
    protected function closureState(): array
    {
        $state = $this->reactiveContext?->state;

        if ($state === null || ! $state->isAvailable()) {
            return [];
        }

        $prefix = $this->statePathPrefix();
        $tree = Arr::undot($state->all());
        $value = $prefix === '' ? $tree : data_get($tree, $prefix);

        return ['state' => $value, 'rawState' => $value];
    }

    /** The row a component's path sits in, its innermost index. */
    private static function repeaterItemIndex(string $prefix): int
    {
        preg_match_all('/(?:^|\.)(\d+)(?=\.|$)/', $prefix, $matches);

        $last = end($matches[1]);

        return $last === false ? 0 : (int) $last;
    }

    private static function asksForState(Closure $closure): bool
    {
        return array_any(
            new ReflectionFunction($closure)->getParameters(),
            static fn (ReflectionParameter $parameter): bool => in_array($parameter->getName(), ['state', 'rawState'], true),
        );
    }

    /**
     * The container path a relative `$get` or `$set` on this component resolves against: its own
     * state path minus the last segment.
     *
     * Derived from the name rather than tracked: by the time a condition runs, an expanded
     * repeater item's field is named `lines.2.hourly_rate`, so the row index the author could not
     * know is in the name. Dropping the last segment gives `lines.2`, and a bare `kind` resolves
     * inside the same row.
     *
     * A component with no name resolves against the root, so a condition on a layout container
     * inside a repeater item must name its path absolutely. Conditions live on fields, and a field
     * always has a name.
     */
    protected function statePathPrefix(): string
    {
        $name = $this->props['name'] ?? null;

        if (! is_string($name) || ! str_contains($name, '.')) {
            return $this->containerStatePath ?? '';
        }

        $segments = explode('.', $name);
        array_pop($segments);

        return implode('.', $segments);
    }

    /**
     * The path an unnamed component inside a container bound to a relation resolves a relative
     * `$get()` against: the relation, as v5's container `statePath` scopes every child. A field
     * needs none, since its name carries the relation; a text or layout inside the container would
     * otherwise read the form's root. Set by the container's walk, never by an author.
     */
    protected function resolveRelativeTo(?string $path): void
    {
        $this->containerStatePath = $path;
    }

    /**
     * The state this pass is evaluating against, for the components that need
     * the object rather than the bag (a Field firing its own hooks).
     */
    protected function reactiveContext(): ?ReactiveContext
    {
        return $this->reactiveContext;
    }

    /**
     * Declares that nothing in this subtree can be reactive, because the caller is a container
     * that owns no re-evaluation endpoint. The walk is reactiveComponents(), so a `live()` field
     * in a repeater item template is covered too.
     *
     * Called from the container's resolveProps(), which runs before its children serialize, so the
     * mark is in place when a field resolves its `live` prop and can refuse.
     */
    public function markReactivityUnavailable(string $container): void
    {
        foreach ($this->reactiveComponents() as $component) {
            $component->reactivityUnavailableIn ??= $container;
        }
    }

    /**
     * The container that refused reactivity for this position, if one has.
     */
    protected function reactivityUnavailableIn(): ?string
    {
        return $this->reactivityUnavailableIn;
    }

    /**
     * The node shape in canonical form: empty props, children and slots are omitted, never
     * serialized empty.
     *
     * @return array<string, mixed>
     */
    public function toNode(): array
    {
        return $this->toNodeGuarded([], null);
    }

    /**
     * A subtree serialized as its own root, seeded with what its ancestors cascade, so an answer
     * that replaces a node carries the same props the full page gave it.
     *
     * @param  list<Component>  $ancestors  Outermost first.
     * @return array<string, mixed>
     */
    public function toNodeWithin(array $ancestors): array
    {
        $inlineLabel = null;

        foreach ($ancestors as $ancestor) {
            $inlineLabel = $ancestor->resolveInlineLabel($inlineLabel);
        }

        return $this->toNodeGuarded([], $inlineLabel);
    }

    /** The author's setting on a component that offers inlineLabel(); the base declares none. */
    protected function declaredInlineLabel(): bool|Closure|null
    {
        return null;
    }

    /** Whether this component draws a label that can sit beside its content. */
    protected function drawsInlineLabel(): bool
    {
        return false;
    }

    /** Whether the resolved inline label reaches what is beneath this component. */
    protected function cascadesInlineLabel(): bool
    {
        return true;
    }

    /** Its own setting if it resolves to one, else what the container above cascades. */
    private function resolveInlineLabel(?bool $inherited): ?bool
    {
        $declared = $this->declaredInlineLabel();

        if ($declared === null) {
            return $inherited;
        }

        $own = $this->evaluate($declared);

        return $own === null ? $inherited : (bool) $own;
    }

    /**
     * Kebab-case wire type, e.g. "text".
     */
    abstract protected function type(): string;

    protected function forgetProp(string $name): static
    {
        unset($this->props[$name]);

        return $this;
    }

    protected function prop(string $name, mixed $value): static
    {
        $this->props[$name] = $value;

        return $this;
    }

    /** Whether a prop has been set, for builders enforcing a mutually exclusive pair of props. */
    protected function hasProp(string $name): bool
    {
        return array_key_exists($name, $this->props);
    }

    /**
     * A prop's raw value, or null when unset. Hierarchy-internal: Form::fill() reads a field's
     * name through this without widening the public surface.
     */
    protected function propValue(string $name): mixed
    {
        return $this->props[$name] ?? null;
    }

    /**
     * The default-slot children, hierarchy-internal: Form::fill() traverses the tree through this
     * and slotComponents() to reach fields nested in layout containers.
     *
     * @return list<Component>
     */
    protected function componentChildren(): array
    {
        return $this->children;
    }

    /**
     * One named slot's components, so a setter can add to it rather than replace it.
     *
     * @return list<Component>
     */
    protected function slotContents(string $name): array
    {
        $this->resolveSlotEntries($name);

        return $this->slots[$name] ?? [];
    }

    /**
     * Appends to a slot as v5's `prefixActions()` and `hintActions()` do: a closure among the entries
     * returns an action, a list of them or null, evaluated with this component's injections when
     * the slot is first read.
     *
     * @param  array<Component|Closure>  $entries
     */
    protected function appendSlotEntries(string $name, array $entries): static
    {
        if (! isset($this->slotEntries[$name]) && array_all($entries, static fn (mixed $entry): bool => $entry instanceof Component)) {
            /** @var list<Component> $entries */
            return $this->slot($name, [...$this->slotContents($name), ...$entries]);
        }

        $this->slotEntries[$name] = [...($this->slotEntries[$name] ?? $this->slots[$name] ?? []), ...array_values($entries)];
        unset($this->resolvedSlotEntries[$name]);

        return $this->slot($name, []);
    }

    /**
     * The named-slot components with every slot closure resolved, for a walk over what is drawn.
     *
     * @return list<Component>
     */
    protected function drawnSlotComponents(): array
    {
        $this->resolveSlotEntries();

        return $this->slotComponents();
    }

    /**
     * Resolves the slots holding a closure, once per context. A walk that runs before the form's
     * state is known (`$tentative`) leaves a closure that reads it for a later read.
     */
    private function resolveSlotEntries(?string $only = null, bool $tentative = false): void
    {
        foreach ($this->slotEntries as $name => $entries) {
            if (($only !== null && $name !== $only) || isset($this->resolvedSlotEntries[$name])) {
                continue;
            }

            $resolved = [];

            try {
                foreach ($entries as $entry) {
                    foreach (Arr::wrap($entry instanceof Closure ? $this->evaluate($entry) : $entry) as $component) {
                        $resolved[] = $component instanceof Component ? $component : throw new InvalidArgumentException(sprintf('A closure given to the "%s" slot of %s returned %s. Return an action, a list of actions, or null.', $name, static::class, get_debug_type($component)));
                    }
                }
            } catch (LogicException $exception) {
                if ($tentative && $this->reactiveContext?->state->isAvailable() !== true) {
                    continue;
                }

                throw $exception;
            }

            $this->resolvedSlotEntries[$name] = true;
            $this->slots[$name] = $resolved;
            $this->adopt($resolved);

            // Drawn after the form pushed its context, so it receives the field's.
            if ($this->reactiveContext !== null) {
                foreach ($resolved as $component) {
                    $component->applyReactiveContext($this->reactiveContext);
                }
            }
        }
    }

    /**
     * The named-slot components, flattened. See componentChildren().
     *
     * @return list<Component>
     */
    protected function slotComponents(): array
    {
        return array_merge(...array_values($this->slots) ?: [[]]);
    }

    /**
     * The slots whose components are state of the form that holds this one, as v5's child schemas
     * are (`getFlatComponents()`): every slot but the ones that post elsewhere, a Select's option
     * forms and the item template a Repeater or Builder expands once per row.
     *
     * @return list<Component>
     */
    protected function stateSlotComponents(): array
    {
        return array_merge(...array_values(array_diff_key($this->slots, array_flip(['template', Select::CREATE_OPTION_SLOT, Select::EDIT_OPTION_SLOT]))) ?: [[]]);
    }

    /**
     * Where a page looks next for an action whose modal re-evaluates: the children and the slots.
     * A component that renders actions elsewhere, as a table does in its props, adds them; a form
     * and an action narrow it, since neither's fields are a place such an action may sit.
     *
     * @return list<Component>
     */
    public function actionSearchChildren(): array
    {
        $this->resolveSlotEntries(tentative: true);

        return [...$this->componentChildren(), ...$this->slotComponents()];
    }

    /**
     * Every Component in this subtree, this one included, in document order, children before named
     * slots.
     *
     * Public because the caller is a sibling component: an Infolist walks its subtree to hand each
     * Entry the record and to refuse a form Field.
     *
     * @return list<Component>
     */
    public function subtreeComponents(): array
    {
        $found = [$this];

        $this->walk(static function (Component $component) use (&$found): void {
            $found[] = $component;
        });

        return $found;
    }

    /** The walk's boundary rules: another scope's own. The component is skipped whole. */
    public const int STOP_AT_FORM = 1;

    public const int STOP_AT_ACTION = 2;

    /** The walk's field rule and leaf rule. */
    public const int STATE_SLOTS_ONLY = 4;

    public const int STOP_AT_RELATION_CONTAINER = 8;

    /**
     * Visits every component below this one, in document order, children before named slots. The
     * one place a tree walk decides where it ends. A boundary (`STOP_AT_FORM`, `STOP_AT_ACTION`:
     * a form inside this one posts its own state, an action's modal posts outside the form that
     * holds the action) is skipped whole, unvisited. `STATE_SLOTS_ONLY` enters a field through the
     * slots that hold its form state (v5's child schemas) and not through the ones that post
     * elsewhere; `STOP_AT_RELATION_CONTAINER`, a container that saves its own record, is a leaf,
     * visited and not entered. A visitor returning false stops below that one component, for a
     * rule the walk does not name, such as visibility.
     *
     * @param  Closure(Component): mixed  $visit
     */
    public function walk(Closure $visit, int $stops = 0): void
    {
        self::walkComponents([...$this->componentChildren(), ...$this->slotComponents()], $visit, $stops);
    }

    /**
     * walk() over a list a caller already holds.
     *
     * @param  array<Component>  $components
     * @param  Closure(Component): mixed  $visit
     */
    public static function walkComponents(array $components, Closure $visit, int $stops = 0): void
    {
        foreach ($components as $component) {
            if (($stops & self::STOP_AT_FORM && $component instanceof Form) || ($stops & self::STOP_AT_ACTION && $component instanceof Action)) {
                continue;
            }

            if ($visit($component) === false
                || ($stops & self::STOP_AT_RELATION_CONTAINER && $component instanceof CanEntangleWithSingularRelationships && $component->getRelationshipName() !== null)) {
                continue;
            }

            self::walkComponents(
                $stops & self::STATE_SLOTS_ONLY && $component instanceof Field
                    ? $component->stateSlotComponents()
                    : [...$component->componentChildren(), ...$component->slotComponents()],
                $visit,
                $stops,
            );
        }
    }

    /**
     * The hook Form::fill() writes record state through. The base is a no-op; Field and its
     * subtypes route a loosely typed record value into their own default() semantics. Declared
     * here because PHP protected visibility resolves against the declaring class, and the caller
     * is Form.
     */
    protected function fillDefault(mixed $value): void {}

    /** A filled enum, as v5's state holds it, reaches the field as the value its options are keyed by. */
    protected static function enumsAsValues(mixed $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            is_array($value) => array_map(self::enumsAsValues(...), $value),
            default => $value,
        };
    }

    /**
     * What a `$set` of null writes: the field holds nothing, so it serializes no default. A fill
     * ignores a null, which is right for a record with no value and wrong here, where the form
     * may already hold one. Declared here for the same reason as fillDefault().
     */
    protected function forgetDefault(): void {}

    /**
     * Sets a prop unless the value equals its wire default, in which case it is omitted. Shared by
     * setters with a non-empty default such as a "post" method or a "primary" color. The last call
     * wins, so a default passed after another value clears it.
     */
    protected function propUnless(string $name, mixed $value, mixed $default): static
    {
        if ($value !== $default) {
            return $this->prop($name, $value);
        }

        unset($this->props[$name], $this->propDefaults[$name]);

        return $this;
    }

    /**
     * The Closure-aware form of propUnless(): a literal is compared to its default immediately. A
     * Closure cannot be compared before it runs, so it is stored, and resolveProps() re-runs the
     * check once it resolves.
     */
    protected function propUnlessResolved(string $name, mixed $value, mixed $default): static
    {
        if (! $value instanceof Closure) {
            return $this->propUnless($name, $value, $default);
        }

        $this->propDefaults[$name] = $default;

        return $this->prop($name, $value);
    }

    /** An author's replacement for a chrome string, or the localized default. */
    protected function overriddenChrome(string|Closure|null $override, string $key): string
    {
        if ($override !== null) {
            $resolved = $this->evaluate($override);

            if (is_string($resolved)) {
                return $resolved;
            }
        }

        return $this->chrome($key);
    }

    /**
     * The props to serialize. A component with static props stores them through prop() and
     * inherits this; one whose props are computed at serialization overrides it, so the same
     * computation runs whether the node is a root or nested.
     *
     * Every Closure-valued prop resolves here with the component's evaluation bag (`record`, `get`,
     * `set`, `operation` and the rest of evaluationBag()). A subclass override that calls parent::resolveProps() first, as Action, Form
     * and Table do, sees resolved values.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = array_map(fn (mixed $value): mixed => $this->evaluate($value), $this->resolvableProps());

        // A prop declared with a default drops a closure's null as it drops the default itself. A
        // plain prop() closure resolving to null still serializes null. A bool default makes the
        // prop a bool option, whose closure may answer anything truthy, as v5 casts it.
        foreach ($this->propDefaults as $name => $default) {
            if (is_bool($default) && isset($props[$name])) {
                $props[$name] = (bool) $props[$name];
            }

            if (array_key_exists($name, $props) && ($props[$name] === $default || $props[$name] === null)) {
                unset($props[$name]);
            }
        }

        return $props;
    }

    /**
     * The props resolveProps() evaluates; a subclass leaves out one a caller resolves elsewhere.
     *
     * @return array<string, mixed>
     */
    protected function resolvableProps(): array
    {
        return $this->props;
    }

    /**
     * Refuses a deferred container beneath this one, for a schema no follow-up ever fills: a modal
     * action's, whose open modal keeps the node it opened with, and a filter's, which the page
     * pass never sees. The walk is reactiveComponents(), reaching a repeater's item templates too.
     * A table is not form state and stays allowed.
     *
     * It asks whether deferLoading() was called rather than evaluating it, so it can run before
     * any form serializes. Public for a filter, whose schema it serializes as its own root.
     */
    public function refuseDeferredContainers(string $container, bool $includeSelf = false): void
    {
        $components = $this->reactiveComponents();

        foreach ($includeSelf ? $components : array_slice($components, 1) as $component) {
            if ($component instanceof DefersLoading && ! $component instanceof Table && $component->declaresLoadingDeferral()) {
                throw new LogicException(sprintf(
                    'A %s inside %s calls deferLoading(). A container defers in a page\'s content, in a region or in a page form, whose follow-up fills it; %s draws its fields from a node no follow-up fills, so the content would never arrive.',
                    class_basename($component),
                    $container,
                    $container,
                ));
            }
        }
    }

    /**
     * The trigger this node's withheld content waits for, or null when nothing is withheld on this
     * request. Only `CanDeferLoading` answers.
     */
    protected function withheldTrigger(): ?DeferTrigger
    {
        return null;
    }

    /**
     * Reusing an instance across sibling positions is fine; an instance
     * appearing in its own subtree would recurse forever, so the ancestor
     * chain is tracked and a cycle fails fast instead of exhausting the
     * stack.
     *
     * @param  array<int, true>  $ancestors  Object ids currently being serialized.
     * @param  bool|null  $inlineLabel  What the container above cascades.
     * @return array<string, mixed>
     */
    private function toNodeGuarded(array $ancestors, ?bool $inlineLabel): array
    {
        $id = spl_object_id($this);

        if (isset($ancestors[$id])) {
            throw new LogicException(sprintf('Cannot serialize a cyclic component tree: a "%s" component contains itself.', $this->type()));
        }

        $ancestors[$id] = true;
        $inlineLabel = $this->resolveInlineLabel($inlineLabel);

        $node = ['type' => $this->type()];

        if ($this->key !== null) {
            $node['key'] = $this->key;
        }

        $props = $this->resolveProps();

        if ($inlineLabel === true && $this->drawsInlineLabel()) {
            $props['inlineLabel'] = true;
        }

        $withheld = $this->withheldTrigger();

        if ($withheld !== null) {
            $props[DefersLoading::WITHHELD_PROP] = $withheld->value;
        }

        if ($props !== []) {
            $node['props'] = $props;
        }

        // A row modal awaiting its record sends neither its fields nor what is drawn around them.
        if ($this->withholdsChildren()) {
            return $node;
        }

        $cascaded = $this->cascadesInlineLabel() ? $inlineLabel : null;

        $this->resolveSlotEntries();

        $slots = array_filter(
            array_map(fn (array $components): array => self::toNodes($components, $ancestors, $cascaded), $this->slots),
            static fn (array $nodes): bool => $nodes !== [],
        );

        if ($slots !== []) {
            $node['slots'] = $slots;
        }

        // A withheld container keeps its named slots (on a Section, its header actions, footer and
        // aside) and sends none of its content, as v5 renders the section and its header at once
        // and defers the child schema.
        if ($withheld !== null) {
            return $node;
        }

        $children = self::toNodes($this->children, $ancestors, $cascaded);

        if ($children !== []) {
            $node['children'] = $children;
        }

        return $node;
    }

    /** A row action's modal awaiting its record, drawn once its row names it. */
    protected function withholdsChildren(): bool
    {
        return false;
    }

    /**
     * Filters out any component whose isVisible() is false before it becomes a node, so an
     * invisible component's subtree, its closures included, is never evaluated. The only place
     * visibility is checked; a root reaches toNodeGuarded() through toNode() and is never gated
     * here.
     *
     * @param  array<Component>  $components
     * @param  array<int, true>  $ancestors
     * @return list<array<string, mixed>>
     */
    private static function toNodes(array $components, array $ancestors, ?bool $inlineLabel): array
    {
        $visible = array_filter($components, static fn (Component $component): bool => $component->isVisible());

        return array_values(array_map(static fn (Component $component): array => $component->toNodeGuarded($ancestors, $inlineLabel), $visible));
    }
}
