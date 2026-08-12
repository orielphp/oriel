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
 */
trait ResolvesChrome
{
    protected function chrome(string $key): string
    {
        $namespaced = "oriel::{$key}";
        $resolved = trans($namespaced);

        // Laravel answers a missing key with the KEY, so an unresolved chrome
        // string used to reach the browser as the literal text
        // "oriel::forms.select_loading" (ADR-0061 Part 0b). That is the
        // string-fallback lesson: a miss must be loud where it is caused, not
        // rendered as itself in a listbox where only a reader notices.
        if (! is_string($resolved) || $resolved === $namespaced) {
            throw new InvalidArgumentException(sprintf('The chrome string "%s" has no translation. Publish the package translations or add the key; a missing one would otherwise render as its own name.', $namespaced));
        }

        return $resolved;
    }
}
