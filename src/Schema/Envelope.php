<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;
use LogicException;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Concerns\WalksSerializedNodes;
use Oriel\Oriel\Schema\Enums\DeferTrigger;

/**
 * The ADR-0002 page payload: a protocol version and the root node of the
 * component tree.
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class Envelope implements Arrayable, JsonSerializable
{
    use WalksSerializedNodes;

    public const int PROTOCOL = 1;

    /**
     * @param  list<string>  $regions  The region names the surrounding page declares (ADR-0039).
     * @param  array<string, DeferTrigger>  $deferred  Which of those the page defers, and under which trigger (ADR-0070).
     */
    private function __construct(
        private Component $schema,
        private array $regions = [],
        private array $deferred = [],
    ) {}

    /**
     * @param  list<string>  $regions
     * @param  array<string, DeferTrigger>  $deferred
     */
    public static function make(Component $schema, array $regions = [], array $deferred = []): self
    {
        return new self($schema, $regions, $deferred);
    }

    /**
     * @return array{protocol: int, schema: array<string, mixed>}
     */
    public function toArray(): array
    {
        $schema = $this->schema->toNode();

        self::guardTableIdentities($schema, $this->regions);
        self::guardRegionPlacement($schema, $this->regions);
        self::guardPollPlacement($schema);
        self::guardSkeletonPlacement($schema, $this->deferred);

        return [
            'protocol' => self::PROTOCOL,
            'schema' => self::withDeferredRegions($schema, $this->deferred),
        ];
    }

    /**
     * Stamps each deferred region's placeholder with the trigger the page
     * declared (ADR-0070 D3).
     *
     * DERIVED rather than authored, which is the whole reason the marker is
     * trustworthy: the deferral is declared once, in `Page::regions()`, and this
     * writes what that declaration says onto the node the renderer reads. There
     * is no second place for an author to disagree with themselves, so unlike
     * the region NAME this needs no cross-guard in either direction.
     *
     * Pure: it returns a new tree rather than writing through a reference, so a
     * caller holding the un-stamped nodes still holds them.
     *
     * @param  array<string, mixed>  $node
     * @param  array<string, DeferTrigger>  $deferred
     * @return array<string, mixed>
     */
    private static function withDeferredRegions(array $node, array $deferred): array
    {
        if ($deferred === []) {
            return $node;
        }

        $props = is_array($node['props'] ?? null) ? $node['props'] : [];
        $name = $props['name'] ?? null;

        if (($node['type'] ?? null) === 'region' && is_string($name) && isset($deferred[$name])) {
            $node['props'] = [...$props, Region::DEFERRED_PROP => $deferred[$name]->value];
        }

        foreach (['children', 'slots'] as $key) {
            if (! is_array($node[$key] ?? null)) {
                continue;
            }

            $node[$key] = self::mapNodeBranch($node[$key], $key === 'slots', $deferred);
        }

        return $node;
    }

    /**
     * One branch of the stamping walk: `children` is a list of nodes, `slots` is
     * a map of name to such a list. Split out so the recursion above reads as
     * one rule rather than two near-identical loops.
     *
     * @param  array<mixed>  $branch
     * @param  array<string, DeferTrigger>  $deferred
     * @return array<mixed>
     */
    private static function mapNodeBranch(array $branch, bool $isSlotMap, array $deferred): array
    {
        $mapped = [];

        foreach ($branch as $key => $value) {
            $mapped[$key] = match (true) {
                ! is_array($value) => $value,
                $isSlotMap => self::mapNodeBranch($value, false, $deferred),
                default => self::withDeferredRegions(self::asNodeMap($value), $deferred),
            };
        }

        return $mapped;
    }

    /**
     * Re-keys a serialized child as the string-keyed map ADR-0002 says it is.
     *
     * `is_array()` narrows only to `array<mixed, mixed>`, so level 9 cannot see
     * that a node's keys are strings, and the two things it forbids as remedies
     * (an inline `@var` override, a cast) would both be assertions rather than
     * checks. This does the narrowing for real instead, which is the same answer
     * `WalksSerializedNodes::childNodes()` reached for the same reason.
     *
     * @param  array<mixed>  $value
     * @return array<string, mixed>
     */
    private static function asNodeMap(array $value): array
    {
        $node = [];

        foreach ($value as $key => $item) {
            $node[(string) $key] = $item;
        }

        return $node;
    }

    /**
     * A skeleton on a region the page does not defer paints nothing, ever,
     * because the content it would stand in for arrives with the first paint
     * (ADR-0070 D3).
     *
     * Refused rather than ignored. An accepted setting that does nothing is the
     * inert control this project declines to reproduce from v5 and declines to
     * introduce on its own, and the two calls arrive in different files, so
     * serialization is the first point that sees both.
     *
     * @param  array<string, mixed>  $schema
     * @param  array<string, DeferTrigger>  $deferred
     */
    private static function guardSkeletonPlacement(array $schema, array $deferred): void
    {
        foreach (self::propsOfType($schema, 'region') as $props) {
            $name = $props['name'] ?? null;

            if (! array_key_exists(Region::SKELETON_PROP, $props) || ! is_string($name)) {
                continue;
            }

            if (! isset($deferred[$name])) {
                throw new LogicException(sprintf(
                    'The "%s" region declares skeleton() but the page does not defer it, so the skeleton would never paint. Wrap its factory in DeferredRegion::make() in regions(), or drop the skeleton.',
                    $name,
                ));
            }
        }
    }

    /**
     * A poll refreshes an ADR-0039 REGION, because a region is the only part of
     * a page a reload can address (ADR-0059 D2). Region content travels in the
     * page's `regions` prop and is serialized by `Page::regionNodes()`, never
     * through here, so anything carrying a polling interval that this walk can
     * see is by construction outside every region and has nothing narrow to
     * reload.
     *
     * Refused rather than degraded to a full-page reload: a widget that
     * silently re-fetched the entire page on a timer would be a performance
     * regression an author never opted into, and the ADR-0039 measurement
     * exists precisely because the whole-envelope rebuild is the expensive
     * path. Refused rather than silently ignored for the ADR-0053 reason: an
     * accepted setting that does nothing is the inert control this project
     * declines to ship, in its own code as much as in v5's.
     *
     * @param  array<string, mixed>  $schema
     */
    private static function guardPollPlacement(array $schema): void
    {
        foreach (self::nodesCarrying($schema, 'pollingInterval') as $node) {
            throw new LogicException(sprintf(
                'A "%s" node declares pollingInterval() outside any region. A poll reloads the region its node sits in, so place it inside a Region::make($name) whose content the page declares in regions().',
                $node['type'],
            ));
        }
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
     * One cross-scope case IS inside it, because the envelope already holds the
     * declared region names: a region's table must carry the region's name as
     * its identity (ADR-0039 R2), so a content() table using that name shares
     * every state key with it (ADR-0099, found by probe).
     *
     * @param  array<string, mixed>  $schema
     * @param  list<string>  $regions
     */
    private static function guardTableIdentities(array $schema, array $regions): void
    {
        $bare = [];
        $named = [];

        foreach (self::propsOfType($schema, 'table') as $props) {
            $identifier = $props['queryStringIdentifier'] ?? null;

            if (is_string($identifier)) {
                if (in_array($identifier, $regions, true)) {
                    throw new LogicException(sprintf(
                        'A table in content() declares the query string identity "%s", which is also the name of a region on this page. A region\'s table carries its region\'s name as its identity, so the two would share every table state key. Give this table another queryStringIdentifier().',
                        $identifier,
                    ));
                }

                $named[$identifier] = ($named[$identifier] ?? 0) + 1;

                continue;
            }

            $id = $props['id'] ?? null;
            $bare[] = sprintf('"%s"', is_string($id) ? $id : 'unnamed');
        }

        // The second half of the collision, found while ADR-0039's region guard
        // needed the identity to be unique rather than merely present: two
        // tables SHARING an identifier collide exactly as two bare ones do,
        // because they nest under the same prefix. The original guard counted
        // only the absent case, so `queryStringIdentifier('tasks')` twice on one
        // page passed and then moved together (ADR-0037 amendment, 2026-07-26).
        foreach ($named as $identifier => $count) {
            if ($count > 1) {
                throw new LogicException(sprintf(
                    'This page serializes %d tables with the query string identity "%s". They would share every table state key under that prefix, so sorting or paging one would move the others. Give each one its own queryStringIdentifier().',
                    $count,
                    $identifier,
                ));
            }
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
     * A region placeholder and a region declaration must agree (ADR-0039 R2).
     * Both directions are errors, and both are silent without this check: a
     * placeholder with no declaration renders nothing forever, and a declaration
     * with no placeholder resolves a subtree on every full visit that nothing
     * ever draws.
     *
     * This is also the guard for a region rendered OUTSIDE a Page. Hand wiring
     * an envelope stays supported (ADR-0021), but a hand wired envelope has no
     * `regions` prop for a placeholder to resolve against, so placing one there
     * is refused rather than left to render as a permanent blank.
     *
     * The honest limit matches the sibling guard's: it is envelope-level, and it
     * runs only when the envelope is serialized. A region-scoped partial reload
     * does not serialize the envelope by design, so the cross check runs on the
     * full visit that reached the page, not on every subsequent region reload.
     *
     * @param  array<string, mixed>  $schema
     * @param  list<string>  $declared
     */
    private static function guardRegionPlacement(array $schema, array $declared): void
    {
        $placed = [];

        foreach (self::propsOfType($schema, 'region') as $props) {
            $name = $props['name'] ?? null;

            if (! is_string($name)) {
                continue;
            }

            if (in_array($name, $placed, true)) {
                throw new LogicException(sprintf(
                    'This page places the "%s" region twice. A region resolves to one subtree, so two placeholders would render the same content in two places and reload each other.',
                    $name,
                ));
            }

            $placed[] = $name;

            if (in_array($name, $declared, true)) {
                continue;
            }

            throw new LogicException($declared === []
                ? sprintf(
                    'This envelope places the "%s" region but declares none. A region\'s content travels in a page\'s "regions" prop, so a placeholder needs a Page whose regions() declares it; a hand wired envelope has no such prop.',
                    $name,
                )
                : sprintf(
                    'This page places the "%s" region but does not declare it. Declared regions: %s.',
                    $name,
                    implode(', ', $declared),
                ));
        }

        $unplaced = array_values(array_diff($declared, $placed));

        if ($unplaced !== []) {
            throw new LogicException(sprintf(
                'This page declares the %s region%s but never places %s. Add Region::make() to content() where the content belongs.',
                implode(', ', array_map(static fn (string $name): string => sprintf('"%s"', $name), $unplaced)),
                count($unplaced) === 1 ? '' : 's',
                count($unplaced) === 1 ? 'it' : 'them',
            ));
        }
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
