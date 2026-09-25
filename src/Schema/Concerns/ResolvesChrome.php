<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use InvalidArgumentException;

/**
 * A node-owned chrome string, resolved through the package translations at serialization. Call
 * sites emit it even at the English default, so the wire carries the active locale's copy and the
 * renderer keeps English only as a fallback.
 *
 * Shared rather than a Component method because a Column is not a Component, yet a SelectColumn
 * with a create-option modal owns that modal's words as a node does. The loud-miss guard is why it
 * is shared rather than copied.
 *
 * `$replace` lets an interpolating string (a `:count`) route through the same guard. Static so
 * static callers reach it too (RelationManager, the constraint option builders); a
 * `$this->chrome(...)` call resolves to a static method unchanged.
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

        // Laravel answers a missing key with the key itself, which would reach the browser as the
        // literal text "oriel::forms.select_loading". A miss must be loud where it is caused. A
        // missing key comes back unreplaced, so the guard still catches one when $replace is
        // non-empty.
        if (! is_string($resolved) || $resolved === $namespaced) {
            throw new InvalidArgumentException(sprintf('The chrome string "%s" has no translation. Publish the package translations or add the key; a missing one would otherwise render as its own name.', $namespaced));
        }

        return $resolved;
    }
}
