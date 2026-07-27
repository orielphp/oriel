<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema;

use Closure;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Concerns\CanGrow;
use Oriel\Oriel\Schema\Concerns\CanOrderColumns;
use Oriel\Oriel\Schema\Concerns\CanSpanColumns;
use Oriel\Oriel\Schema\Concerns\Configurable;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;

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

    private bool|Closure $visibleCondition = true;

    private bool|Closure $hiddenCondition = false;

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
        return (bool) $this->evaluate($this->visibleCondition) && ! (bool) $this->evaluate($this->hiddenCondition);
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
     * A node owned chrome string (ADR-0014), resolved through the package
     * translation namespace at serialization. Its call sites emit it even when
     * it equals the English default, so the wire carries the active locale's
     * copy and the renderer keeps English only as a tolerance fallback.
     */
    protected function chrome(string $key): string
    {
        return (string) trans("oriel::{$key}");
    }

    /**
     * Sets a prop unless the value equals its wire default, in which case the
     * prop is omitted per ADR-0002 canonical form. The omit-when-default half
     * of the ternary setter idiom, shared by the setters that carry a
     * non-empty default such as a "post" method or a "primary" color.
     */
    protected function propUnless(string $name, mixed $value, mixed $default): static
    {
        return $value === $default ? $this : $this->prop($name, $value);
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
        $props = array_map(fn (mixed $value): mixed => $this->evaluate($value), $this->props);

        foreach ($this->propDefaults as $name => $default) {
            if (array_key_exists($name, $props) && $props[$name] === $default) {
                unset($props[$name]);
            }
        }

        return $props;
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
