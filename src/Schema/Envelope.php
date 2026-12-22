<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;
use LogicException;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Concerns\WalksSerializedNodes;
use Oriel\Oriel\Schema\Enums\DeferTrigger;

/**
 * The page payload: a protocol version and the root node of the component tree.
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class Envelope implements Arrayable, JsonSerializable
{
    use WalksSerializedNodes;

    public const int PROTOCOL = 1;

    /**
     * @param  list<string>  $regions  The region names the surrounding page declares.
     * @param  array<string, DeferTrigger>  $deferred  Which of those the page defers, and under which trigger.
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
    #[\Override]
    public function toArray(): array
    {
        Action::refuseSaveTriggersOutsideForms([$this->schema]);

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
     * Stamps each deferred region's placeholder with the trigger the page declared. Derived rather
     * than authored: the deferral is declared once, in `Page::regions()`, so there is no second
     * place to disagree and no cross-guard is needed. Pure: it returns a new tree.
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
     * One branch of the stamping walk: `children` is a list of nodes, `slots` a map of name to
     * such a list.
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
     * Re-keys a serialized child as the string-keyed map it is. `is_array()` narrows only to
     * `array<mixed, mixed>`, and the remedies level 9 forbids (an inline `@var`, a cast) would be
     * assertions rather than checks, so this narrows for real, as
     * `WalksSerializedNodes::childNodes()` does.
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
     * A skeleton on a region the page does not defer paints nothing, ever, because its content
     * arrives with the first paint. Refused rather than ignored: the two calls sit in different
     * files, so serialization is the first point that sees both.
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
     * A poll refreshes a region, the only part of a page a reload can address. Region content is
     * serialized by `Page::regionNodes()`, never through here, so anything this walk sees carrying
     * a polling interval sits outside every region with nothing narrow to reload.
     *
     * Refused rather than degraded to a full-page reload, which would re-fetch the whole page on a
     * timer, the expensive path, without the author opting in; and rather than ignored, since a
     * setting that does nothing is an inert control.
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
     * Two tables with no query string identity on one page share every state key (`sort`,
     * `search`, `page`, `per_page`, `filter[...]`), so sorting one sorts the other. A Page
     * assembles content() into one Envelope, so this is where the whole tree exists as data and
     * the collision can be caught.
     *
     * The walk runs over the produced nodes, so a hidden table was already dropped and cannot
     * collide.
     *
     * The check is envelope-level: two tables split across two envelopes in one Inertia response,
     * or a bare `$table->toNode()` a host wires itself, are outside it. One cross-scope case is
     * inside it, because the envelope holds the declared region names: a region's table carries
     * the region's name as its identity, so a content() table using that name would share its
     * state keys.
     *
     * @param  array<string, mixed>  $schema
     * @param  list<string>  $regions
     */
    private static function guardTableIdentities(array $schema, array $regions): void
    {
        $bare = [];
        $named = [];
        $pickers = [];

        foreach (self::propsOfType($schema, 'table') as $props) {
            $identifier = $props['queryStringIdentifier'] ?? null;

            if (is_string($identifier)) {
                if (in_array($identifier, $regions, true)) {
                    throw new LogicException(sprintf(
                        'A table in content() declares the query string identity "%s", which is also the name of a region on this page. A region\'s table carries its region\'s name as its identity, so the two would share every table state key. Give this table another queryStringIdentifier().',
                        $identifier,
                    ));
                }

                // A repeater draws one picker table per row, all the same table: counted once.
                if (str_ends_with($identifier, '_table_select')) {
                    $copy = serialize($props);

                    if (isset($pickers[$copy])) {
                        continue;
                    }

                    $pickers[$copy] = true;
                }

                $named[$identifier] = ($named[$identifier] ?? 0) + 1;

                continue;
            }

            $id = $props['id'] ?? null;
            $bare[] = sprintf('"%s"', is_string($id) ? $id : 'unnamed');
        }

        // Two tables sharing an identifier collide as two bare ones do, because they nest under
        // the same prefix.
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
     * A region placeholder and a region declaration must agree. Both directions are errors and
     * both are silent without this check: a placeholder with no declaration renders nothing
     * forever, and a declaration with no placeholder resolves a subtree on every full visit that
     * nothing draws.
     *
     * This also guards a region rendered outside a Page: a hand-wired envelope has no `regions`
     * prop, so a placeholder there is refused rather than left as a permanent blank.
     *
     * The check is envelope-level and runs only when the envelope serializes, so it runs on the
     * full visit, not on each region-scoped partial reload.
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
    #[\Override]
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
