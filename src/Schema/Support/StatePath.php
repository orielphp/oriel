<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

/**
 * Resolves a path an author wrote inside a schema closure to an absolute state path, shared by Get
 * and Set so reading and writing the same spelling reach the same value.
 *
 * A class with a static method rather than a namespaced function: a function needs a `files`
 * autoload entry, which a Composer path-repository consumer only picks up after regenerating its
 * own autoloader. A class needs nothing but PSR-4.
 */
final readonly class StatePath
{
    /**
     * The prefix is the calling component's container path, so inside `lines.2.hourly_rate` the
     * prefix is `lines.2` and a bare `kind` resolves to `lines.2.kind`. As in v5, a leading `/`
     * makes a path absolute and each leading `../` climbs one container: `../../total` from that
     * row reads the form's `total`. An empty prefix (a top-level field, or a component with no
     * name) makes relative and absolute identical.
     */
    public static function resolve(string $prefix, string $path, bool $isAbsolute): string
    {
        if (str_starts_with($path, '/')) {
            return substr($path, 1);
        }

        if ($path === '' || $isAbsolute) {
            return $path;
        }

        while (str_starts_with($path, '../')) {
            $cut = strrpos($prefix, '.');
            $prefix = $cut === false ? '' : substr($prefix, 0, $cut);
            $path = substr($path, 3);
        }

        if ($prefix === '') {
            return $path;
        }

        return ltrim($path, './') === '' ? $prefix : $prefix.'.'.$path;
    }

    /** The name of the field that owns a path: its first segment, the whole path when it has no dot. */
    public static function owner(string $path): string
    {
        return explode('.', $path, 2)[0];
    }
}
