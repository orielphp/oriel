<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;
use LogicException;

/**
 * The ADR-0002 page payload: a protocol version and the root node of the
 * component tree.
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class Envelope implements Arrayable, JsonSerializable
{
    public const int PROTOCOL = 1;

    private function __construct(private Component $schema) {}

    public static function make(Component $schema): self
    {
        return new self($schema);
    }

    /**
     * @return array{protocol: int, schema: array<string, mixed>}
     */
    public function toArray(): array
    {
        $schema = $this->schema->toNode();

        self::guardTableIdentities($schema);

        return [
            'protocol' => self::PROTOCOL,
            'schema' => $schema,
        ];
    }

    /**
     * Two tables with no query string identity on one page share every state
     * key (`sort`, `search`, `page`, `per_page`, `filter[...]`), so sorting one
     * sorts the other and paging one pages the other (ADR-0037 T1, guarded in
     * the 2026-07-26 amendment). ADR-0037 recorded the collision as unguardable
     * on the reasoning that the server never sees a page as a unit. That is
     * wrong for every table that reaches a browser: a Page assembles content()
     * into ONE Envelope, and this method is the point where the whole tree
     * exists as data.
     *
     * The walk runs over the PRODUCED nodes rather than the builders, which
     * gets visibility for free: a hidden table was already dropped by
     * Component's own serialization, so it cannot collide with a rendered one.
     *
     * The honest limit is that the check is envelope-level. Two tables split
     * across two envelopes in one Inertia response, or a bare `$table->toNode()`
     * a host wires up itself (still supported, ADR-0021), are outside it.
     *
     * @param  array<string, mixed>  $schema
     */
    private static function guardTableIdentities(array $schema): void
    {
        $bare = [];

        foreach (self::tableProps($schema) as $props) {
            if (array_key_exists('queryStringIdentifier', $props)) {
                continue;
            }

            $id = $props['id'] ?? null;
            $bare[] = sprintf('"%s"', is_string($id) ? $id : 'unnamed');
        }

        if (count($bare) < 2) {
            return;
        }

        $last = array_pop($bare);

        throw new LogicException(sprintf(
            'This page serializes %d tables with no query string identity: %s and %s. They would share every table state key, so sorting or paging one would move the others. Give all but one a queryStringIdentifier().',
            count($bare) + 1,
            implode(', ', $bare),
            $last,
        ));
    }

    /**
     * The props of every table node in a serialized tree, in document order.
     *
     * @param  array<string, mixed>  $node
     * @return list<array<string, mixed>>
     */
    private static function tableProps(array $node): array
    {
        $found = [];

        if (($node['type'] ?? null) === 'table') {
            $props = $node['props'] ?? [];
            $found[] = is_array($props) ? $props : [];
        }

        foreach (self::childNodes($node) as $child) {
            $found = [...$found, ...self::tableProps($child)];
        }

        return $found;
    }

    /**
     * A node's serialized children and named-slot contents as one list.
     *
     * @param  array<string, mixed>  $node
     * @return list<array<string, mixed>>
     */
    private static function childNodes(array $node): array
    {
        $candidates = is_array($node['children'] ?? null) ? $node['children'] : [];

        foreach (is_array($node['slots'] ?? null) ? $node['slots'] : [] as $slot) {
            if (is_array($slot)) {
                $candidates = [...$candidates, ...$slot];
            }
        }

        $children = [];

        foreach ($candidates as $child) {
            if (is_array($child)) {
                $children[] = $child;
            }
        }

        return $children;
    }

    /**
     * @return array{protocol: int, schema: array<string, mixed>}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Always throws JsonException on encoding failure. A caller-supplied
     * JSON_PARTIAL_OUTPUT_ON_ERROR is stripped because it takes precedence
     * over JSON_THROW_ON_ERROR and would emit a corrupt payload instead.
     */
    public function toJson(int $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE): string
    {
        return json_encode($this->toArray(), ($flags & ~JSON_PARTIAL_OUTPUT_ON_ERROR) | JSON_THROW_ON_ERROR);
    }
}
