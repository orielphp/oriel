<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema;

use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Concerns\Configurable;

/**
 * Base schema builder emitting the ADR-0002 node shape.
 *
 * Props hold plain values only for now; closure-valued props are deferred
 * to a future ADR on reactivity.
 */
abstract class Component
{
    use Configurable;

    /**
     * The protocol schema's slotName pattern: kebab-case, same shape as an
     * unnamespaced type name.
     */
    private const string SLOT_NAME_PATTERN = '/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/';

    /** @var array<string, mixed> */
    private array $props = [];

    /** @var list<Component> */
    private array $children = [];

    /** @var array<string, list<Component>> */
    private array $slots = [];

    private ?string $key = null;

    final private function __construct() {}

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
     * The props to serialize. Components with static props (the common case)
     * store them through prop() and inherit this. A component whose props are
     * computed at serialization time overrides this so the same computation
     * runs whether the node is a tree root or nested inside a container, since
     * both paths serialize through here.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        return $this->props;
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

        if ($this->children !== []) {
            $node['children'] = self::toNodes($this->children, $ancestors);
        }

        return $node;
    }

    /**
     * @param  array<Component>  $components
     * @param  array<int, true>  $ancestors
     * @return list<array<string, mixed>>
     */
    private static function toNodes(array $components, array $ancestors): array
    {
        return array_values(array_map(static fn (Component $component): array => $component->toNodeGuarded($ancestors), $components));
    }
}
