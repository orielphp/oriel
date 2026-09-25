<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

/**
 * Walks a tree of serialized nodes rather than builders, one traversal for Envelope's identity
 * guard and the region guards. Walking produced nodes gets visibility for free: an invisible
 * component was already dropped at serialization, so it cannot take part in a guard about what a
 * reader sees.
 *
 * @internal
 */
trait WalksSerializedNodes
{
    /**
     * The props of every node of the given type, in document order.
     *
     * @param  array<string, mixed>  $node
     * @return list<array<string, mixed>>
     */
    protected static function propsOfType(array $node, string $type): array
    {
        $found = [];

        if (($node['type'] ?? null) === $type) {
            $props = $node['props'] ?? [];
            $found[] = is_array($props) ? $props : [];
        }

        foreach (self::childNodes($node) as $child) {
            $found = [...$found, ...self::propsOfType($child, $type)];
        }

        return $found;
    }

    /**
     * Every node carrying the given prop, as `[type, props]` pairs in document order. The type
     * comes back because the guards name the offending node, and a prop can appear on several
     * types (both `stat` and `chart` carry a poll).
     *
     * @param  array<string, mixed>  $node
     * @return list<array{type: string, props: array<string, mixed>}>
     */
    protected static function nodesCarrying(array $node, string $prop): array
    {
        $found = [];
        $props = is_array($node['props'] ?? null) ? $node['props'] : [];

        if (array_key_exists($prop, $props)) {
            $type = $node['type'] ?? null;
            $found[] = ['type' => is_string($type) ? $type : '', 'props' => $props];
        }

        foreach (self::childNodes($node) as $child) {
            $found = [...$found, ...self::nodesCarrying($child, $prop)];
        }

        return $found;
    }

    /**
     * A node's serialized children and named-slot contents as one list.
     *
     * @param  array<string, mixed>  $node
     * @return list<array<string, mixed>>
     */
    protected static function childNodes(array $node): array
    {
        $candidates = is_array($node['children'] ?? null) ? $node['children'] : [];

        foreach (is_array($node['slots'] ?? null) ? $node['slots'] : [] as $slot) {
            if (is_array($slot)) {
                $candidates = [...$candidates, ...$slot];
            }
        }

        /** @var list<array<string, mixed>> $children */
        $children = [];

        foreach ($candidates as $child) {
            if (is_array($child)) {
                // A serialized node is a string-keyed map by construction, which is_array() cannot
                // express (it narrows to array<mixed, mixed>), so the return type needs the
                // annotation above. PHPStan in CI caught this at level 9 while a local run of the
                // same version and lock reported clean.
                $children[] = $child;
            }
        }

        return $children;
    }
}
