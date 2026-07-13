<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema;

use InvalidArgumentException;

/**
 * Base schema builder emitting the ADR-0002 node shape.
 *
 * Props hold plain values only for now; closure-valued props are deferred
 * to a future ADR on reactivity.
 */
abstract class Component
{
    /** @var array<string, mixed> */
    private array $props = [];

    /** @var list<Component> */
    private array $children = [];

    /** @var array<string, list<Component>> */
    private array $slots = [];

    private ?string $key = null;

    final private function __construct() {}

    public static function make(): static
    {
        return new static;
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

        $this->slots[$name] = array_values($components);

        return $this;
    }

    public function key(string $key): static
    {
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
        $node = ['type' => $this->type()];

        if ($this->key !== null) {
            $node['key'] = $this->key;
        }

        if ($this->props !== []) {
            $node['props'] = $this->props;
        }

        $slots = array_filter(
            array_map(self::toNodes(...), $this->slots),
            static fn (array $nodes): bool => $nodes !== [],
        );

        if ($slots !== []) {
            $node['slots'] = $slots;
        }

        if ($this->children !== []) {
            $node['children'] = self::toNodes($this->children);
        }

        return $node;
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
     * @param  array<Component>  $components
     * @return list<array<string, mixed>>
     */
    private static function toNodes(array $components): array
    {
        return array_map(static fn (Component $component): array => $component->toNode(), $components);
    }
}
