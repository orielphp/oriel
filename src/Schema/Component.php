<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema;

use Closure;
use InvalidArgumentException;
use LogicException;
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
use Oriel\Oriel\Schema\Contracts\DefersLoading;
use Oriel\Oriel\Schema\Contracts\OwnsSubtreeState;
use Oriel\Oriel\Schema\Enums\DeferTrigger;
use Oriel\Oriel\Schema\Enums\Operation;
use Oriel\Oriel\Schema\Support\FormState;
use Oriel\Oriel\Schema\Support\ReactiveContext;
use ReflectionFunction;
use ReflectionNamedType;

/**
 * Base schema builder emitting the ADR-0002 node shape.
 *
 * A prop holding a Closure is resolved once at serialization (ADR-0017); the
 * wire never carries a closure, only the value it resolved to.
 */
abstract class Component
{
    use CanGrow;
    use CanOrderColumns;
    use CanSpanColumns;
    use Configurable;
    use EvaluatesClosures;

    // The machinery only (ADR-0085). No public setter lands here, because a bag
    // has to be DRAWN by an adapter and only five surfaces draw one; a setter on
    // every component would be a capability the other forty-five do not have.
    use HasExtraAttributes;
    use ResolvesChrome;

    /**
     * The protocol schema's slotName pattern: kebab-case, same shape as an
     * unnamespaced type name.
     */
    private const string SLOT_NAME_PATTERN = '/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/';

    /** @var array<string, mixed> */
    private array $props = [];

    /** @var array<string, mixed> */
    private array $propDefaults = [];

    /** @var list<Component> */
    private array $children = [];

    /** @var array<string, list<Component>> */
    private array $slots = [];

    private ?string $key = null;

    /** See resolveRelativeTo(). */
    private ?string $containerStatePath = null;

    private bool|Closure $visibleCondition = true;

    private bool|Closure $hiddenCondition = false;

    /**
     * What this component's closures can see beyond themselves (ADR-0048),
     * pushed down by the owning Form before serialization. Null on every path
     * that predates that record, which is what keeps ADR-0017's empty-bag
     * behaviour byte-identical for a form that declares no reactivity.
     */
    private ?ReactiveContext $reactiveContext = null;

    /**
     * The container that has declared reactivity unavailable to this component's
     * position, or null when nothing has claimed either way (the fifth election,
     * 0c C2). Named rather than boolean so the refusal can say WHICH container
     * refused, which is the difference between a message an author can act on
     * and one they have to go and read the source for.
     *
     * Null is deliberately NOT the same as "reactivity is unavailable". A bare
     * component serialized on its own is in no container at all, and every
     * `fixtures/nodes/**` entry is exactly that, so an absent mark means
     * unclaimed rather than refused.
     */
    private ?string $reactivityUnavailableIn = null;

    final private function __construct() {}

    /**
     * A clone is DEEP through children and named slots.
     *
     * A component that expands one declared subtree once per item (ADR-0036's
     * RepeatableEntry, ADR-0043's Repeater) must be able to mutate each copy
     * without touching the template it came from. PHP's default shallow clone
     * copies the children ARRAY but shares the component OBJECTS inside it, so
     * renaming a field nested inside an item's Grid would rename the template's
     * field too, and every item would end up agreeing on the last name written.
     * Deep-cloning here rather than at each call site keeps that property from
     * depending on which class does the expanding.
     *
     * Props are not deep-copied. A prop is a scalar, an array, or a Closure, and
     * a Closure is immutable, so there is nothing an item could mutate through
     * one that another item would see.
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
    }

    /**
     * Constructs an instance without applying global configuration. A type with
     * construction sugar in its own make() builds through this, applies the
     * sugar, then calls configure(), so a global default (ADR-0013) sees the
     * fully constructed instance. Only this base may reach the private
     * constructor, so a subclass make() constructs through here rather than
     * `new static`.
     */
    protected static function instantiate(): static
    {
        return new static;
    }

    public static function make(): static
    {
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

        return $this;
    }

    /**
     * A named region. "default" is forbidden per ADR-0002: default content
     * is always expressed via children.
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

    /**
     * Whether a key was set. Hierarchy-internal: a Tab derives a default key
     * from its label (ADR-0032 T1) and must not overwrite an authored one.
     */
    protected function hasKey(): bool
    {
        return $this->key !== null;
    }

    /**
     * The key itself, for a caller that needs to NAME this component rather
     * than merely know it was keyed (ADR-0080 D1a: a row's reserved
     * hidden-actions list carries the keys of the actions that row hides).
     *
     * Protected rather than public on the ADR-0033 L2 reasoning read the other
     * way: Table reaches this on an Action because both extend Component and
     * PHP allows a protected member on a sibling instance under a shared
     * ancestor, and no caller outside that hierarchy needs it, so widening
     * would manufacture a public contract nothing asked for.
     */
    protected function keyValue(): ?string
    {
        return $this->key;
    }

    /**
     * Whether this component appears on the wire at all (ADR-0017 D3). A
     * component must be both visible and not hidden to serialize; a falsy
     * result omits the component and its entire subtree, evaluated only when
     * a parent is about to place this component into its children or slots
     * (a root passed to Envelope::make() is never gated by its own
     * visibility, since there is no parent to omit it from).
     */
    public function visible(bool|Closure $condition = true): static
    {
        $this->visibleCondition = $condition;

        return $this;
    }

    /**
     * The inverse of visible(): stored as its own condition rather than a
     * negation of visible()'s, so a hidden() closure keeps its own
     * reflectable parameter signature for name and type based injection.
     */
    public function hidden(bool|Closure $condition = true): static
    {
        $this->hiddenCondition = $condition;

        return $this;
    }

    /**
     * Public rather than protected since ADR-0033 L2. Table could always call
     * this on an Action because both extend Component, and PHP lets a class
     * reach a protected member on a sibling instance under a shared ancestor.
     * A Column is not a Component, so a column holding a cell action cannot,
     * and widening is the honest fix: toNode() and placeholderCandidates() on
     * the same class are already public for exactly the same callers.
     */
    public function isVisible(): bool
    {
        $bag = $this->evaluationBag();

        return (bool) $this->evaluate($this->visibleCondition, $bag) && ! (bool) $this->evaluate($this->hiddenCondition, $bag);
    }

    /**
     * Shows this component only for the given operations, and hides it for the
     * rest (ADR-0048 D5). The v5 signature exactly, including accepting the enum,
     * its string value, or a list mixing both, because v5 unwraps `Operation` to
     * its backing value and compares strings.
     *
     * A closure rather than a resolved boolean, so the answer is computed when the
     * operation is known rather than when the schema is assembled: a resource
     * builds ONE form() for both its create and its edit page (ADR-0029), so a
     * value baked in at construction would be whichever page happened to build
     * first.
     *
     * @param  Operation|string|array<Operation|string>  $operations
     */
    public function visibleOn(Operation|string|array $operations): static
    {
        $wanted = self::operationValues($operations);

        return $this->visible(static fn (?string $operation): bool => $operation !== null && in_array($operation, $wanted, true));
    }

    /**
     * The inverse of visibleOn(). Kept as its own condition slot rather than a
     * negated visibleOn(), for the reason hidden() records: the two slots are
     * independent and a component must be both visible and not hidden.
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
     * Pushes the reactive context onto this component and its whole subtree
     * (ADR-0048). Public because the caller is the owning Form, a sibling rather
     * than an ancestor, exactly as subtreeComponents() records for the Infolist
     * walk.
     */
    public function applyReactiveContext(ReactiveContext $context): void
    {
        foreach ($this->reactiveComponents() as $component) {
            $component->reactiveContext = $context;
        }
    }

    /**
     * Every component a reactive pass has to reach, which is subtreeComponents()
     * PLUS the item template an OwnsSubtreeState field keeps to one side.
     *
     * The distinction is real rather than pedantic and it cost this session a red
     * test to find. A Repeater holds its declared item schema in its own
     * `$itemSchema` rather than in `children` or `slots` (ADR-0043), because that
     * schema is a template to be cloned per row rather than content to serialize in
     * place. subtreeComponents() walks children and slots only, and widening IT
     * would change the guards, the Infolist walk and the nesting refusal that all
     * depend on its current meaning. So reactivity gets its own walk, and the
     * template fields inside a repeater item can carry conditions like any other.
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
     * Every component the FIRST-RENDER state seed may read (ADR-0065 D4). The same
     * walk as reactiveComponents(), with one difference: a field that owns state
     * below itself is a LEAF here rather than a branch.
     *
     * The reason is that the two walks want opposite things from an item template.
     * Reactivity wants to REACH those fields, because that is where a per-row
     * condition is declared. The seed must not read them, because their names are
     * authoring names rather than state paths: a repeater child is declared as
     * `kind` and only ever becomes `items.0.kind` on the clone the serializer
     * makes. Seeding `kind` therefore did two wrong things at once, both measured
     * before this was written. It never produced the path any condition reads, so a
     * prefilled row's condition resolved against nothing on the first render. And
     * it wrote a TOP-LEVEL key, so a repeater whose item field happened to share a
     * name with a real top-level field overwrote that field's seeded value and
     * broke an entirely unrelated condition.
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

        foreach ([...$this->componentChildren(), ...$this->slotComponents()] as $child) {
            foreach ($child->seedComponents() as $descendant) {
                $found[] = $descendant;
            }
        }

        return $found;
    }

    /**
     * Whether anything on this component needs a reactive pass to be correct
     * (ADR-0048): a closure that ASKS FOR STATE, by declaring `$get` or `$set` by
     * name or by type.
     *
     * Asking the closure's signature rather than merely noticing that a prop holds a
     * closure is the whole of the precision here, and the full browser suite is what
     * forced it. ADR-0017 D2's canonical closure is `options(fn () => config(...))`,
     * which resolves identically on every pass and needs no reactivity at all.
     * Treating it as a reactive need made the shipped contact form reactive, so its
     * live validation on blur then raced an envelope patch it had no reason to
     * trigger, and two demos that had passed for months began timing out.
     *
     * Field overrides this to add its own hooks, which need a pass whatever their
     * signature says.
     */
    public function needsReactivity(): bool
    {
        foreach ([$this->visibleCondition, $this->hiddenCondition, ...array_values($this->props)] as $value) {
            if ($value instanceof Closure && self::readsState($value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a closure asks for the state utilities, by the same two routes
     * ADR-0017 D1's injection resolves them: the parameter NAME, or its declared
     * TYPE.
     */
    private static function readsState(Closure $closure): bool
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
     * Writes one value into one row of a field that owns the state beneath it
     * (ADR-0048 D4, over ADR-0043's two OwnsSubtreeState fields), so that a
     * `$set('items.2.detail', 'x')` reaches the client rather than dying in the
     * state object.
     *
     * The remainder after the index is a dotted path into the row, not a bare key,
     * which is what lets one implementation serve both shapes: a Repeater row is
     * `['detail' => ...]` and a Builder row is `['type' => ..., 'data' => [...]]`,
     * so `content.0.data.text` writes as far in as it needs to.
     *
     * Declared here rather than on Field for exactly the reason fillDefault() is:
     * PHP resolves protected visibility against the DECLARING class, and the caller
     * is Form.
     *
     * The base is a no-op, as fillDefault()'s is: a scalar field owns no rows, and
     * a path addressing one is author error the fill tolerance contract already
     * says to ignore rather than throw over.
     */
    protected function writeItemState(int $index, string $path, mixed $value): void {}

    /**
     * The named bag every closure on this component resolves against.
     *
     * The three keys are always present, even with no context pushed, and that is
     * a deliberate widening of ADR-0017 D2's empty bag rather than an oversight.
     * Without them a `fn (Get $get)` on a non-reactive form would fall through D1's
     * resolution order to `app()->make(Get::class)` and die on an unresolvable
     * constructor argument, naming the container instead of the mistake. With them
     * it reaches {@see FormState::unavailable()},
     * which says what is missing. No prop's serialized VALUE changes either way,
     * which is why no fixture moves; the only observable difference is the error a
     * closure gets when it asks for state that does not exist.
     *
     * @return array<string, mixed>
     */
    protected function evaluationBag(): array
    {
        $prefix = $this->statePathPrefix();

        return $this->reactiveContext?->namedBag($prefix) ?? ReactiveContext::unavailable()->namedBag($prefix);
    }

    /**
     * The container path a relative `$get` / `$set` on THIS component resolves
     * against (ADR-0048), which is this component's own state path minus its last
     * segment.
     *
     * It is derived from the name rather than tracked, because by the time a
     * condition runs, an expanded repeater item's field is already named
     * `lines.2.hourly_rate` (ADR-0043 renames the clone), so the row index the
     * author could not know is right there in the name. Dropping the last segment
     * gives `lines.2`, and a bare `kind` resolves inside the same row.
     *
     * A component with no name of its own resolves against the root, so a condition
     * on a layout container INSIDE a repeater item has to name its path absolutely.
     * That is a real limit and a narrow one: conditions live on fields, and a field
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
     * The path an UNNAMED component inside a container bound to a relation
     * resolves a relative `$get()` against (ADR-0104): the relation, as v5's
     * container `statePath` scopes every child. A field needs none, since its own
     * name carries the relation; a text or a layout inside the container would
     * otherwise read the form's root, so a `$get('name')` beside the team's name
     * field read the member's name. Set by the container's walk, never by an author.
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
     * Declares that nothing in this subtree can be reactive, because the caller
     * is a container that owns no re-evaluation endpoint (the fifth election,
     * 0c C2). The walk is reactiveComponents() and not subtreeComponents(), for
     * the reason that method records: a Repeater keeps its item schema to one
     * side, and a `live()` field in an item template is exactly as inert as a
     * top-level one.
     *
     * Called from the container's own resolveProps(), which runs before its
     * children serialize, so the mark is in place by the time a field resolves
     * its `live` prop and can refuse.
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
     * The ADR-0002 node shape in canonical form: empty props, children,
     * and slots are omitted, never serialized empty.
     *
     * @return array<string, mixed>
     */
    public function toNode(): array
    {
        return $this->toNodeGuarded([]);
    }

    /**
     * Kebab-case wire type, e.g. "text".
     */
    abstract protected function type(): string;

    protected function prop(string $name, mixed $value): static
    {
        $this->props[$name] = $value;

        return $this;
    }

    /**
     * Whether a prop has been set, used by builders that enforce a
     * mutually exclusive pair of props at build time.
     */
    protected function hasProp(string $name): bool
    {
        return array_key_exists($name, $this->props);
    }

    /**
     * A prop's current raw value, or null when unset. Hierarchy-internal
     * (ADR-0029): Form::fill() reads a field's name through this to match
     * state keys against fields without widening any public surface.
     */
    protected function propValue(string $name): mixed
    {
        return $this->props[$name] ?? null;
    }

    /**
     * The default-slot children, hierarchy-internal (ADR-0029): Form::fill()
     * traverses the built tree through this and slotComponents() to reach
     * fields nested inside layout containers.
     *
     * @return list<Component>
     */
    protected function componentChildren(): array
    {
        return $this->children;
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
     * Where a page looks next for an action whose modal re-evaluates (ADR-0102):
     * the children and the slots. A component that renders actions somewhere
     * else, as a table does in its props, adds them; a form and an action narrow
     * it, because neither's fields are a place such an action may sit.
     *
     * @return list<Component>
     */
    public function actionSearchChildren(): array
    {
        return [...$this->componentChildren(), ...$this->slotComponents()];
    }

    /**
     * Every Component in this subtree, this one included, in document order,
     * children before named slots (ADR-0036 E2).
     *
     * Public because the caller is a SIBLING component rather than an ancestor
     * class: an Infolist walks its own subtree to hand each Entry the record,
     * and to refuse a form Field that has no business inside one. PHP's
     * protected visibility resolves against the declaring class, so the walk
     * cannot recurse through componentChildren() from outside the object it
     * belongs to; recursing through a public method on each child can.
     *
     * @return list<Component>
     */
    public function subtreeComponents(): array
    {
        $found = [$this];

        foreach ([...$this->componentChildren(), ...$this->slotComponents()] as $child) {
            foreach ($child->subtreeComponents() as $descendant) {
                $found[] = $descendant;
            }
        }

        return $found;
    }

    /**
     * The internal hook Form::fill() writes record state through (ADR-0029).
     * The base is a no-op; Field and its subtypes override it to route a
     * loosely-typed record value into their own default() semantics. Declared
     * here rather than on Field because PHP protected visibility resolves
     * against the declaring class, and the caller is Form.
     */
    protected function fillDefault(mixed $value): void {}

    /**
     * Sets a prop unless the value equals its wire default, in which case the
     * prop is omitted per ADR-0002 canonical form. The omit-when-default half
     * of the ternary setter idiom, shared by the setters that carry a
     * non-empty default such as a "post" method or a "primary" color. The last
     * call wins, so a default passed after another value clears it: a slider
     * required by its own setup is `required(false)` again (ADR-0105).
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
     * The Closure aware form of propUnless() (ADR-0017 D2): a literal value is
     * compared to its wire default immediately, unchanged from propUnless(). A
     * Closure cannot be compared before it runs, so it is always stored, and
     * the same omission check re-runs in resolveProps() once it resolves.
     */
    protected function propUnlessResolved(string $name, mixed $value, mixed $default): static
    {
        if (! $value instanceof Closure) {
            return $this->propUnless($name, $value, $default);
        }

        $this->propDefaults[$name] = $default;

        return $this->prop($name, $value);
    }

    /**
     * The props to serialize. Components with static props (the common case)
     * store them through prop() and inherit this. A component whose props are
     * computed at serialization time overrides this so the same computation
     * runs whether the node is a tree root or nested inside a container, since
     * both paths serialize through here.
     *
     * Every Closure valued prop resolves here (ADR-0017 D2), with an empty
     * named bag: none of the curated component level props are record aware.
     * A subclass override that calls parent::resolveProps() first, as
     * Action, Form, and Table do, sees already resolved values.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $bag = $this->evaluationBag();

        $props = array_map(fn (mixed $value): mixed => $this->evaluate($value, $bag), $this->props);

        foreach ($this->propDefaults as $name => $default) {
            if (array_key_exists($name, $props) && $props[$name] === $default) {
                unset($props[$name]);
            }
        }

        return $props;
    }

    /**
     * Refuses a deferred container anywhere beneath this one, for a schema no
     * follow-up ever fills: a modal action's, whose open modal keeps the node it
     * opened with, and a filter's, which the page pass never sees (ADR-0099,
     * narrowed for page forms by ADR-0103). The walk is reactiveComponents(),
     * which reaches a repeater's item templates too. A table is not form state
     * and stays allowed.
     *
     * It asks whether deferLoading() was CALLED rather than evaluating it, so it
     * can run before any form serializes (a closure there may read form state
     * that does not exist yet). Public for a filter, whose schema is serialized
     * by the filter itself and is its own root.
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
     * The trigger this node's withheld content waits for, or null when nothing
     * is withheld on this request (ADR-0099). Only `CanDeferLoading` answers.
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
     * @return array<string, mixed>
     */
    private function toNodeGuarded(array $ancestors): array
    {
        $id = spl_object_id($this);

        if (isset($ancestors[$id])) {
            throw new LogicException(sprintf('Cannot serialize a cyclic component tree: a "%s" component contains itself.', $this->type()));
        }

        $ancestors[$id] = true;

        $node = ['type' => $this->type()];

        if ($this->key !== null) {
            $node['key'] = $this->key;
        }

        $props = $this->resolveProps();
        $withheld = $this->withheldTrigger();

        if ($withheld !== null) {
            $props[DefersLoading::WITHHELD_PROP] = $withheld->value;
        }

        if ($props !== []) {
            $node['props'] = $props;
        }

        $slots = array_filter(
            array_map(fn (array $components): array => self::toNodes($components, $ancestors), $this->slots),
            static fn (array $nodes): bool => $nodes !== [],
        );

        if ($slots !== []) {
            $node['slots'] = $slots;
        }

        // A withheld container keeps its named slots, which on a Section are its
        // header actions, footer and aside, and sends none of its content: v5
        // renders "the section and its header" at once and defers the child
        // schema (ADR-0099 member 6, as built).
        if ($withheld !== null) {
            return $node;
        }

        $children = self::toNodes($this->children, $ancestors);

        if ($children !== []) {
            $node['children'] = $children;
        }

        return $node;
    }

    /**
     * Filters out any component whose isVisible() is false before it is ever
     * turned into a node (ADR-0017 D3): an invisible component's entire
     * subtree, including any of its own closures, is never evaluated. This is
     * the only place visibility is checked; a root component reaches
     * toNodeGuarded() directly through toNode() and is never gated here.
     *
     * @param  array<Component>  $components
     * @param  array<int, true>  $ancestors
     * @return list<array<string, mixed>>
     */
    private static function toNodes(array $components, array $ancestors): array
    {
        $visible = array_filter($components, static fn (Component $component): bool => $component->isVisible());

        return array_values(array_map(static fn (Component $component): array => $component->toNodeGuarded($ancestors), $visible));
    }
}
