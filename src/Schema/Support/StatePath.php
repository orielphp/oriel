<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

/**
 * Resolves a path an author wrote inside a schema closure to an absolute state
 * path (ADR-0048).
 *
 * Shared by Get and Set because the rule has to be identical for both: reading and
 * writing the same spelling must reach the same value, and two copies of this is
 * exactly where that would eventually stop being true.
 *
 * A class with a static method rather than a namespaced function, which is not a
 * style preference: a plain function needs a `files` autoload entry, and this
 * package is consumed through a Composer PATH repository, so that entry only takes
 * effect once every consumer regenerates its own autoloader. The first live check of
 * this record died on precisely that (`Call to undefined function
 * ...\resolveStatePath()` on a freshly built playground), and a class needs nothing
 * but PSR-4.
 */
final readonly class StatePath
{
    /**
     * The prefix is the calling component's own container path, so inside
     * `lines.2.hourly_rate` the prefix is `lines.2` and a bare `kind` resolves to
     * `lines.2.kind`. An empty prefix (a top-level field, or a component with no
     * name of its own) makes relative and absolute identical.
     */
    public static function resolve(string $prefix, string $path, bool $isAbsolute): string
    {
        if ($path === '' || $isAbsolute || $prefix === '') {
            return $path;
        }

        return $prefix.'.'.$path;
    }
}
