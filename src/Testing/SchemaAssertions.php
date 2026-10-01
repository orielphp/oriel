<?php

declare(strict_types=1);

namespace Oriel\Oriel\Testing;

use Closure;
use PHPUnit\Framework\Assert;

/**
 * Test-facing assertions over a serialized envelope or node, so a test addresses a component by
 * name rather than hand-walking positional indexes into children and slots.
 *
 * The set and names come from v5's `Testing/` namespace, but not the mechanism: every v5 schema
 * assertion is a Livewire macro walking a live `Schema` the harness keeps. Oriel has no such
 * instance, so the schema is a parameter, which is why these are static methods rather than a
 * macro.
 *
 * `assertSchemaComponentVisible()` and `assertSchemaComponentHidden()` are refused. v5's live tree
 * retains hidden components, so its two queries differ; Oriel omits an invisible component's
 * subtree from serialization, so "visible" is exactly "exists" and "hidden" exactly "does not
 * exist". `assertSchemaComponentHidden()` would read as proof a node was rendered but concealed
 * when it proves only that nothing was sent.
 *
 * A component is addressed by its `name` prop, and a component with no name (a Section, a Grid, a
 * Text) by the `key()` its author gave it, which v5 uses for everything.
 *
 * A `hidden` field is different and is found normally: it is on the wire and carries a value, it
 * simply draws nothing.
 */
final class SchemaAssertions
{
    /**
     * The component addressed by `$name`, anywhere beneath `$schema`. A component's addressable
     * identity is its `name` prop, also its rule key. v5 addresses by `key()`; here the name is
     * what a test, a validation message and an error bag all agree on.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>|null
     */
    public static function schemaComponent(array $schema, string $name): ?array
    {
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
     * Every component of `$type` beneath `$schema`, in document order. v5 has no single equivalent
     * (its `$checkComponentUsing` closure answers about one component); a depth test asks which
     * types reached this far.
     *
     * @param  array<string, mixed>  $schema
     * @return list<array<string, mixed>>
     */
    public static function schemaComponentsOfType(array $schema, string $type): array
    {
        $found = ($schema['type'] ?? null) === $type ? [$schema] : [];

        foreach (self::schemaSubtrees($schema) as $child) {
            $found = [...$found, ...self::schemaComponentsOfType($child, $type)];
        }

        return $found;
    }

    /**
     * v5's `assertSchemaComponentExists($key, $schema, $checkComponentUsing)`, the schema first
     * because it cannot be implied. The closure receives the serialized node where v5's receives
     * the live Component; in both it keeps an existence assertion from being satisfied by the
     * wrong component.
     *
     * @param  array<string, mixed>  $schema
     * @param  (Closure(array<string, mixed>): bool)|null  $checkComponentUsing
     */
    public static function assertSchemaComponentExists(array $schema, string $name, ?Closure $checkComponentUsing = null): void
    {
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
     * v5's `assertSchemaComponentDoesNotExist()`, which is also this wire's spelling of v5's
     * `assertSchemaComponentHidden()` (see the class docblock).
     *
     * @param  array<string, mixed>  $schema
     */
    public static function assertSchemaComponentDoesNotExist(array $schema, string $name): void
    {
        Assert::assertNull(
            self::schemaComponent($schema, $name),
            sprintf('Failed asserting that no schema component named [%s] exists.', $name),
        );
    }

    /**
     * v5's `assertSchemaStateSet()` and `assertFormSet()`, over the state the wire carries: each
     * field's serialized `default`, which is what `getState()` returns server side. An expected
     * `null` asserts the key is present and null; absence is
     * `assertSchemaComponentDoesNotExist()`.
     *
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $state
     */
    public static function assertSchemaStateSet(array $schema, array $state): void
    {
        foreach ($state as $name => $expected) {
            $component = self::schemaComponent($schema, (string) $name);

            Assert::assertNotNull(
                $component,
                sprintf('Failed asserting state for [%s]: no schema component of that name exists.', $name),
            );

            $props = is_array($component['props'] ?? null) ? $component['props'] : [];

            Assert::assertSame(
                $expected,
                $props['default'] ?? null,
                sprintf('Failed asserting that [%s] carries the expected state.', $name),
            );
        }
    }

    /**
     * v5's `assertSchemaComponentStateNotSet()`: the component exists and its serialized `default`
     * differs from `$state`.
     *
     * @param  array<string, mixed>  $schema
     */
    public static function assertSchemaComponentStateNotSet(array $schema, string $name, mixed $state): void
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
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    public static function schemaComponentNames(array $schema): array
    {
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
