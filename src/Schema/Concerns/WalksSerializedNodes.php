<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

/**
 * Walks a tree of already-SERIALIZED nodes, rather than of builders.
 *
 * Extracted from Envelope's own identity guard (ADR-0037 amendment) when the
 * ADR-0039 region guards needed the same walk, so there is one traversal rather
 * than two that could disagree. Walking the produced nodes gets visibility for
 * free: an invisible component was already dropped by Component's serialization
 * (ADR-0017 D3), so it cannot participate in a guard about what a reader sees.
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
                // A serialized node is a string-keyed map by construction
                // (ADR-0002), which is_array() alone cannot express: it narrows
                // to array<mixed, mixed>, so the declared return type needs the
                // annotation above to hold. CI caught this at level 9 while a
                // local run of the same phpstan and lock reported clean, an
                // unexplained divergence recorded with the fix.
                $children[] = $child;
            }
        }

        return $children;
    }
}
