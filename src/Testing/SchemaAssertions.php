<?php

declare(strict_types=1);

namespace Oriel\Oriel\Testing;

use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Testing\TestResponse;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Envelope;
use Oriel\Oriel\Testing\Concerns\AssertsActions;
use Oriel\Oriel\Testing\Concerns\AssertsSeeText;
use Oriel\Oriel\Testing\Concerns\AssertsTables;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\Response;

/**
 * Test-facing assertions over a serialized envelope or node, so a test addresses a component by
 * name rather than hand-walking positional indexes into children and slots. The set and names
 * come from v5's `Testing/` namespace, but not the mechanism: the schema is a parameter, so
 * these are static methods rather than a Livewire macro: there is no live instance.
 *
 * `assertSchemaComponentVisible()` and `assertSchemaComponentHidden()` are refused. Oriel omits
 * an invisible component's subtree from serialization, so "visible" is exactly "exists" and
 * "hidden" exactly "does not exist". `assertSchemaComponentHidden()` would read as proof a node
 * was rendered but concealed when it proves only that nothing was sent.
 *
 * A component is addressed by its `name` prop, and a component with no name (a Section, a Grid,
 * a Text) by the `key()` its author gave it.
 *
 * A `hidden` field is different and is found normally: it is on the wire and carries a value,
 * it simply draws nothing.
 *
 * Every method takes the schema as a serialized node, or as the Component, Envelope or Page
 * that serializes to one, so a page test passes the page. It also takes the TestResponse of an
 * Oriel page, from which the schema is read out of the Inertia page props: a full visit and an
 * `X-Inertia` visit alike, with the regions the response carries read in the place their
 * `Region` placeholder holds. A region addressed by name is a node holding its own content, so
 * passing it scopes an assertion to that region.
 */
final class SchemaAssertions
{
    use AssertsActions;
    use AssertsSeeText;
    use AssertsTables;

    /**
     * The component addressed by `$name`, anywhere beneath `$schema`. A component's addressable
     * identity is its `name` prop, also its rule key: the name is what a test, a validation message
     * and an error bag all agree on.
     *
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     * @return array<string, mixed>|null
     */
    public static function schemaComponent(array|Component|Envelope|Page|TestResponse $schema, string $name): ?array
    {
        $schema = self::serialized($schema);

        if (self::nameOf($schema) === $name) {
            return $schema;
        }

        // Children and slots: a repeater's wildcard template, every modal body and every section
        // footer live in a slot, so a walk following only `children` would miss them.
        foreach (self::schemaSubtrees($schema) as $child) {
            $found = self::schemaComponent($child, $name);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Every component of `$type` beneath `$schema`, in document order. A depth test asks which
     * types reached this far.
     *
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     * @return list<array<string, mixed>>
     */
    public static function schemaComponentsOfType(array|Component|Envelope|Page|TestResponse $schema, string $type): array
    {
        $schema = self::serialized($schema);

        $found = ($schema['type'] ?? null) === $type ? [$schema] : [];

        foreach (self::schemaSubtrees($schema) as $child) {
            $found = [...$found, ...self::schemaComponentsOfType($child, $type)];
        }

        return $found;
    }

    /**
     * The schema comes first because it cannot be implied. The closure receives the serialized node
     * and keeps an existence assertion from being satisfied by the wrong component.
     *
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     * @param  (Closure(array<string, mixed>): bool)|null  $checkComponentUsing
     */
    public static function assertSchemaComponentExists(array|Component|Envelope|Page|TestResponse $schema, string $name, ?Closure $checkComponentUsing = null): void
    {
        $schema = self::serialized($schema);

        $component = self::schemaComponent($schema, $name);

        Assert::assertNotNull(
            $component,
            sprintf(
                'Failed asserting that a schema component named [%s] exists. Present names: %s.',
                $name,
                self::schemaComponentNames($schema) === []
                    ? '(none)'
                    : implode(', ', self::schemaComponentNames($schema)),
            ),
        );

        if ($checkComponentUsing !== null) {
            Assert::assertTrue(
                $checkComponentUsing($component),
                sprintf('A schema component named [%s] exists but failed its own check.', $name),
            );
        }
    }

    /**
     * Also the spelling of `assertSchemaComponentHidden()` on this wire (see the class docblock).
     *
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     */
    public static function assertSchemaComponentDoesNotExist(array|Component|Envelope|Page|TestResponse $schema, string $name): void
    {
        Assert::assertNull(
            self::schemaComponent($schema, $name),
            sprintf('Failed asserting that no schema component named [%s] exists.', $name),
        );
    }

    /**
     * Asserts the state the wire carries: each field's serialized `default`, which is what
     * `getState()` returns server side, compared with `assertEquals()`, as v5 does. An expected
     * `null` asserts the key is present and null; absence is `assertSchemaComponentDoesNotExist()`.
     *
     * The closure form receives every serialized default keyed by the name that addresses it and
     * returns the expected map, so a field with no default is absent from the map.
     *
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     * @param  array<string, mixed>|Closure(array<string, mixed>): array<string, mixed>  $state
     */
    public static function assertSchemaStateSet(array|Component|Envelope|Page|TestResponse $schema, array|Closure $state): void
    {
        $schema = self::serialized($schema);

        if ($state instanceof Closure) {
            $state = $state(self::schemaState($schema));
        }

        foreach ($state as $name => $expected) {
            self::assertSchemaComponentStateSet($schema, (string) $name, $expected);
        }
    }

    /**
     * The component exists and its serialized `default` equals `$state`.
     *
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     */
    public static function assertSchemaComponentStateSet(array|Component|Envelope|Page|TestResponse $schema, string $name, mixed $state): void
    {
        $component = self::schemaComponent($schema, $name);

        Assert::assertNotNull(
            $component,
            sprintf('Failed asserting state for [%s]: no schema component of that name exists.', $name),
        );

        $props = is_array($component['props'] ?? null) ? $component['props'] : [];

        Assert::assertEquals(
            $state,
            $props['default'] ?? null,
            sprintf('Failed asserting that [%s] carries the expected state.', $name),
        );
    }

    /**
     * The component exists and its serialized `default` differs from `$state`.
     *
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     */
    public static function assertSchemaComponentStateNotSet(array|Component|Envelope|Page|TestResponse $schema, string $name, mixed $state): void
    {
        $component = self::schemaComponent($schema, $name);

        Assert::assertNotNull(
            $component,
            sprintf('Failed asserting state for [%s]: no schema component of that name exists.', $name),
        );

        $props = is_array($component['props'] ?? null) ? $component['props'] : [];

        Assert::assertNotEquals(
            $state,
            $props['default'] ?? null,
            sprintf('Failed asserting that [%s] does not carry the given state.', $name),
        );
    }

    /**
     * Every addressable name beneath `$schema`, which makes a failed existence assertion
     * diagnosable.
     *
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     * @return list<string>
     */
    public static function schemaComponentNames(array|Component|Envelope|Page|TestResponse $schema): array
    {
        $schema = self::serialized($schema);

        $names = [];

        $name = self::nameOf($schema);

        if ($name !== null) {
            $names[] = $name;
        }

        foreach (self::schemaSubtrees($schema) as $child) {
            $names = [...$names, ...self::schemaComponentNames($child)];
        }

        return $names;
    }

    /**
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     * @return array<string, mixed>
     */
    private static function serialized(array|Component|Envelope|Page|TestResponse $schema): array
    {
        return match (true) {
            $schema instanceof TestResponse => self::responseSchema($schema),
            $schema instanceof Component => $schema->toNode(),
            $schema instanceof Page => $schema->envelope()->toArray()['schema'],
            $schema instanceof Envelope => $schema->toArray()['schema'],
            default => $schema,
        };
    }

    /**
     * The envelope schema with every region the response carries grafted into its placeholder, so
     * every reader sees the page as drawn. A region with no placeholder in what the response
     * carries (a partial reload that asks only for regions) is kept under a `region` node of its
     * own, beneath a `regions` root. A placeholder whose region is not in the response stays empty.
     *
     * @param  TestResponse<Response>  $response
     * @return array<string, mixed>
     */
    private static function responseSchema(TestResponse $response): array
    {
        $page = match (true) {
            $response->headers->has('X-Inertia') => $response->json(),
            $response->original instanceof View => $response->original->getData()['page'] ?? null,
            default => null,
        };

        $props = is_array($page) || is_object($page)
            ? data_get(json_decode(json_encode($page, JSON_THROW_ON_ERROR), true), 'props')
            : null;

        $schema = is_array($props) ? self::asSchemaNode(data_get($props, 'envelope.schema')) : null;
        $regions = is_array($props) ? data_get($props, Page::REGIONS_PROP) : null;

        if ($schema === null && ! is_array($regions)) {
            Assert::fail('Failed asserting that the response is an Oriel page: it carries no Inertia page props with an envelope or regions. A partial reload that asks for neither carries none.');
        }

        $carried = [];

        foreach (is_array($regions) ? $regions : [] as $name => $nodes) {
            if (is_string($name) && is_array($nodes)) {
                $carried[$name] = $nodes;
            }
        }

        $schema = $schema === null ? null : self::graftRegions($schema, $carried);

        $unplaced = array_map(
            static fn (string $name, array $nodes): array => ['type' => 'region', 'props' => ['name' => $name], 'children' => $nodes],
            array_keys($carried),
            $carried,
        );

        return match (true) {
            $schema === null => ['type' => 'regions', 'children' => $unplaced],
            $unplaced === [] => $schema,
            default => ['type' => 'regions', 'children' => [$schema, ...$unplaced]],
        };
    }

    /**
     * Each region placeholder takes its region's nodes as children, taking them out of `$carried`
     * so what remains is the regions that found no placeholder.
     *
     * @param  array<string, mixed>  $node
     * @param  array<string, array<mixed>>  $carried
     * @return array<string, mixed>
     */
    private static function graftRegions(array $node, array &$carried): array
    {
        $props = self::asSchemaNode($node['props'] ?? null) ?? [];
        $name = $props['name'] ?? null;

        if (($node['type'] ?? null) === 'region' && is_string($name) && isset($carried[$name])) {
            $node['children'] = $carried[$name];
            unset($carried[$name]);
        }

        $children = [];

        foreach ((array) ($node['children'] ?? []) as $child) {
            $children[] = self::graftChild($child, $carried);
        }

        $slots = [];

        foreach ((array) ($node['slots'] ?? []) as $slot => $members) {
            foreach ((array) $members as $member) {
                $slots[$slot][] = self::graftChild($member, $carried);
            }
        }

        // An absent key stays absent: a node carries children or slots only when it has some.
        $node = [...$node, ...($children === [] ? [] : ['children' => $children]), ...($slots === [] ? [] : ['slots' => $slots])];

        return $node;
    }

    /** @param  array<string, array<mixed>>  $carried */
    private static function graftChild(mixed $child, array &$carried): mixed
    {
        $node = self::asSchemaNode($child);

        return $node === null ? $child : self::graftRegions($node, $carried);
    }

    /**
     * Every serialized default beneath `$schema`, keyed by the name that addresses it.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private static function schemaState(array $schema): array
    {
        $state = [];

        foreach (self::schemaComponentNames($schema) as $name) {
            $props = self::schemaComponent($schema, $name)['props'] ?? null;

            if (is_array($props) && array_key_exists('default', $props)) {
                $state[$name] = $props['default'];
            }
        }

        return $state;
    }

    /**
     * A node's own addressable name, or null. Narrowed here once, since `props` is `mixed` on an
     * untyped decoded envelope.
     *
     * @param  array<string, mixed>  $schema
     */
    private static function nameOf(array $schema): ?string
    {
        $props = $schema['props'] ?? null;
        $name = is_array($props) ? ($props['name'] ?? null) : null;

        if (is_string($name)) {
            return $name;
        }

        $key = $schema['key'] ?? null;

        return is_string($key) ? $key : null;
    }

    /**
     * The one traversal every method shares: children first, then every named slot. Private
     * because it is the shape of the wire, not something a test should reach for.
     *
     * @param  array<string, mixed>  $schema
     * @return list<array<string, mixed>>
     */
    private static function schemaSubtrees(array $schema): array
    {
        $subtrees = [];

        foreach ((array) ($schema['children'] ?? []) as $child) {
            $node = self::asSchemaNode($child);

            if ($node !== null) {
                $subtrees[] = $node;
            }
        }

        foreach ((array) ($schema['slots'] ?? []) as $slot) {
            foreach ((array) $slot as $child) {
                $node = self::asSchemaNode($child);

                if ($node !== null) {
                    $subtrees[] = $node;
                }
            }
        }

        return $subtrees;
    }

    /**
     * A wire node is a JSON object with string keys, but `is_array()` proves only `array<mixed,
     * mixed>`, so the node is rebuilt from its string keys: a real guard rather than an inline
     * `@var`. An int-keyed array carries no `type`, `props` or `children`, so it contributes
     * nothing to a walk either way. Newer PHPStan releases report the imprecision where older ones
     * did not, and the core package does not lock its tooling.
     *
     * @return array<string, mixed>|null
     */
    private static function asSchemaNode(mixed $child): ?array
    {
        if (! is_array($child)) {
            return null;
        }

        $node = [];

        foreach ($child as $key => $value) {
            if (is_string($key)) {
                $node[$key] = $value;
            }
        }

        return $node;
    }
}
