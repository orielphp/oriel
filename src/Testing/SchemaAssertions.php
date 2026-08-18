<?php

declare(strict_types=1);

namespace Oriel\Oriel\Testing;

use Closure;
use PHPUnit\Framework\Assert;

/**
 * Test-facing assertions over a SERIALIZED envelope or node (the depth-coverage
 * sweep, 2026-08-17). Oriel shipped none of these until now and every test
 * hand-walked the array by positional index, which is why a node three levels
 * down inside a repeater's `template` slot was addressed as
 * `['children'][0]['slots']['template'][0]['children'][2]` and why nothing
 * reached into a slot unless the author remembered slots existed.
 *
 * THE SET IS DERIVED FROM v5's `Testing/` NAMESPACE, and the names are v5's, but
 * the mechanism cannot be. Every v5 schema assertion is a Livewire test macro
 * that walks a LIVE `Schema`'s `getFlatComponents()` on a component instance the
 * harness keeps in memory. Oriel has no such instance by design, so the schema
 * is a PARAMETER here rather than implied by the call chain — the one unavoidable
 * signature divergence, and it is why these are a trait rather than a macro.
 *
 * TWO v5 MEMBERS ARE REFUSED, not ported, and the reason is a property of this
 * wire rather than a preference. `assertSchemaComponentVisible()` and
 * `assertSchemaComponentHidden()` exist in v5 because its live tree RETAINS a
 * hidden component and its two queries differ (`getFlatComponents(withHidden:
 * true)` against `false`). ADR-0017 omits an invisible component's entire
 * subtree from serialization, so on this wire "visible" is exactly "exists" and
 * "hidden" is exactly "does not exist". Shipping both pairs would be four names
 * for two assertions — the inert control the project doctrine refuses, and worse
 * than absent, because `assertSchemaComponentHidden()` would read as proof that
 * a node was rendered-but-concealed when it proves only that nothing was sent.
 *
 * Note that a `hidden` FIELD is a different thing and is found normally: it is
 * on the wire and carries a value, it simply draws nothing.
 */
final class SchemaAssertions
{
    /**
     * The component addressed by `$name`, anywhere beneath `$schema`.
     *
     * A component's addressable identity is its `name` prop, which is also its
     * rule key (the ADR-0064 doctrine that a node's name stays the rule key).
     * v5 addresses by `key()` instead, because a v5 component has one whether or
     * not it holds state; here the name is what a test, a validation message and
     * an error bag all already agree on.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>|null
     */
    public static function schemaComponent(array $schema, string $name): ?array
    {
        if (self::nameOf($schema) === $name) {
            return $schema;
        }

        // Children AND slots. A repeater's wildcard template lives in a slot,
        // and so does every modal body and section footer, so a walk that
        // followed only `children` would report a template field absent while
        // it sat one key away.
        foreach (self::schemaSubtrees($schema) as $child) {
            $found = self::schemaComponent($child, $name);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Every component of `$type` beneath `$schema`, in document order.
     *
     * v5 has no single equivalent; its nearest is the `$checkComponentUsing`
     * closure on an existence assertion, which answers about ONE component. A
     * depth test asks the other question — which types reached this far — so
     * this exists for the sweep's own use rather than as a port.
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
     * v5's `assertSchemaComponentExists($key, $schema, $checkComponentUsing)`,
     * with the schema moved to the front because it cannot be implied.
     *
     * The optional closure IS ported: v5 hands it the live Component, this hands
     * it the serialized node, and in both cases it is the seam that keeps an
     * existence assertion from being satisfied by the wrong component.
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
     * v5's `assertSchemaComponentDoesNotExist()`.
     *
     * On this wire it is also the honest spelling of v5's
     * `assertSchemaComponentHidden()`, per the class note above.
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
     * v5's `assertSchemaStateSet()` / `assertFormSet()`, over the state the wire
     * actually carries: each field's serialized `default`.
     *
     * This is the group v5's own mechanism ports most cleanly, because a resolved
     * default is what `getState()` returns server-side anyway. An expected value
     * of `null` asserts the key is present and null, not that it is absent —
     * absence is `assertSchemaComponentDoesNotExist()`.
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
     * Every addressable name beneath `$schema`, which is what makes a failed
     * existence assertion diagnosable rather than a bare false.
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
     * A node's own addressable name, or null when it has none. Narrowing lives
     * here rather than at four call sites: `props` is `mixed` on an untyped
     * decoded envelope, and level 9 is right to say so.
     *
     * @param  array<string, mixed>  $schema
     */
    private static function nameOf(array $schema): ?string
    {
        $props = $schema['props'] ?? null;

        if (! is_array($props)) {
            return null;
        }

        $name = $props['name'] ?? null;

        return is_string($name) ? $name : null;
    }

    /**
     * The one traversal every method here shares: children first, then every
     * named slot. Kept private because it is the shape of the wire (ADR-0002)
     * rather than something a test should reach for.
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
     * A wire node is a JSON object, so its keys are strings, and `is_array()`
     * alone proves only `array<mixed, mixed>`. Rebuilding the node from its
     * string keys is the real guard ADR-0016 asks for where a mixed
     * serialization boundary meets level 9, rather than an inline `@var`. It is
     * also behaviour identical: an int keyed array reaching here carries no
     * `type`, no `props` and no `children`, so it contributed nothing to a walk
     * before and contributes nothing now.
     *
     * The imprecision was invisible locally and failed CI, because CI resolves
     * PHPStan fresh (2.2.8 reports it, 2.2.5 does not) while the core package
     * gitignores its lock by design.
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
