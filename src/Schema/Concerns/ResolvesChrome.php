<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use InvalidArgumentException;

/**
 * A node owned chrome string (ADR-0014), resolved through the package
 * translation namespace at serialization. Its call sites emit it even when it
 * equals the English default, so the wire carries the active locale's copy and
 * the renderer keeps English only as a tolerance fallback.
 *
 * Extracted from Component at its second kind of consumer (ADR-0061 V1): a
 * Column is not a Component and has no prop() helper, but a SelectColumn that
 * carries a create-option modal owns that modal's words the same way a node
 * does. The loud-miss guard is the reason this is shared rather than copied.
 *
 * The optional $replace parameter is what makes the seam reachable at all for
 * an interpolating string. It was measured, not guessed: `chrome(string $key)`
 * alone left 16 sites structurally unable to route through it, and one of them
 * (`Fields/RuleBuilder.php`) sat in the MIDDLE of a chrome() block, calling
 * trans() directly for the single key in the array that needed a `:count`.
 * Adding it was verified additive against all 190 existing call sites, none of
 * which passes a second argument.
 *
 * STATIC since 2026-09-08 (ninth election, verdict 9). The body reads no
 * instance state, so this is source compatible with every existing
 * `$this->chrome(...)` call site, which PHP resolves to a static method
 * without complaint. The reason to change it is reach rather than style: the
 * largest cluster of direct package translation calls in the package sits in
 * STATIC methods on `RelationManager`, which could not reach an instance
 * method at all, and `Constraint`/`DateConstraint` each carry static option
 * builders in the same position. Those 32 sites now route through the loud
 * miss guard rather than around it. `RelationManager.php` recorded the
 * question this answers, and its docblock is corrected in step.
 */
trait ResolvesChrome
{
    /**
     * @param  array<string, string|int|float>  $replace
     */
    protected static function chrome(string $key, array $replace = []): string
    {
        $namespaced = "oriel::{$key}";
        $resolved = trans($namespaced, $replace);

        // Laravel answers a missing key with the KEY, so an unresolved chrome
        // string used to reach the browser as the literal text
        // "oriel::forms.select_loading" (ADR-0061 Part 0b). That is the
        // string-fallback lesson: a miss must be loud where it is caused, not
        // rendered as itself in a listbox where only a reader notices.
        //
        // A missing key comes back unreplaced, so the guard still catches one
        // when $replace is non-empty: Laravel interpolates into the line it
        // found, and there is no line to interpolate into.
        if (! is_string($resolved) || $resolved === $namespaced) {
            throw new InvalidArgumentException(sprintf('The chrome string "%s" has no translation. Publish the package translations or add the key; a missing one would otherwise render as its own name.', $namespaced));
        }

        return $resolved;
    }
}
