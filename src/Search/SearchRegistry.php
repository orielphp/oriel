<?php

declare(strict_types=1);

namespace Oriel\Oriel\Search;

use InvalidArgumentException;
use Oriel\Oriel\Resources\Resource;
use SplFileInfo;
use Symfony\Component\Finder\Finder;

/**
 * The cross-resource registry global search needs (ADR-0052 D1), and the whole
 * reason this record carries a design decision rather than only a feature.
 *
 * v5 enumerates through the Panel (`DefaultGlobalSearchProvider::getResults()`
 * calls `Filament::getResources()`, v5.7.5). This project records the Panel as
 * REJECTED, so the question was whether enumeration goes with it. It does not.
 * The rejection names two things: a PHP-owned app shell, which Inertia's
 * persistent Vue layout already owns, and a Panel that owns a URL namespace and
 * retroactively scopes every route through it. A list of classes is neither. The
 * test this design is held to is that it stays a MANIFEST and never becomes a
 * shell, and it passes on all three counts: it renders nothing, it owns no URL
 * namespace (the application registers the endpoint itself, through
 * `OrielSearch::routes()`, inside whatever middleware group it chooses, exactly
 * as ADR-0037 has RelationManagers register their own routes), and it claims no
 * navigation.
 *
 * Discovery is the elected posture (maintainer, over the recommended explicit
 * manifest) because it is closest to v5's own. The objection recorded against it
 * was opacity: an application cannot see what is searchable without running the
 * scanner. That is answered by keeping v5's OTHER half as well, since v5 has
 * both `discoverResources()` and `resources([...])`. An explicit list short
 * circuits discovery entirely, so an application that wants the list visible in
 * its own configuration can have it, and the two are not two mechanisms for one
 * concept but the same pair v5 ships.
 */
final class SearchRegistry
{
    /** @var list<class-string<\Oriel\Oriel\Resources\Resource>>|null */
    private static ?array $cache = null;

    /**
     * Every registered resource that can be searched THIS request, ordered by
     * `getGlobalSearchSort()` then by class name, so the palette's category
     * order is stable rather than filesystem-dependent.
     *
     * @return list<class-string<\Oriel\Oriel\Resources\Resource>>
     */
    public static function searchable(): array
    {
        $resources = array_values(array_filter(
            self::resources(),
            static fn (string $resource): bool => $resource::canGloballySearch(),
        ));

        usort($resources, static fn (string $a, string $b): int => [$a::getGlobalSearchSort() ?? 0, $a] <=> [$b::getGlobalSearchSort() ?? 0, $b]);

        return $resources;
    }

    /**
     * The registered resources, before any per-request gate.
     *
     * @return list<class-string<\Oriel\Oriel\Resources\Resource>>
     */
    public static function resources(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        /** @var array<mixed>|null $explicit */
        $explicit = config('oriel.search.resources');

        return self::$cache = is_array($explicit) && $explicit !== []
            ? self::validated($explicit, 'oriel.search.resources')
            : self::discovered();
    }

    /**
     * Forgets the resolved list. Registration is read once per request in
     * production; tests and any application that rewrites the config at runtime
     * need a way back.
     */
    public static function flush(): void
    {
        self::$cache = null;
    }

    /**
     * @return list<class-string<\Oriel\Oriel\Resources\Resource>>
     */
    private static function discovered(): array
    {
        $path = config('oriel.search.path');
        $namespace = config('oriel.search.namespace');

        if (! is_string($path) || ! is_string($namespace) || ! is_dir($path)) {
            return [];
        }

        $namespace = rtrim($namespace, '\\').'\\';
        $found = [];

        foreach (Finder::create()->files()->in($path)->name('*.php') as $file) {
            $class = $namespace.str_replace(
                ['/', '.php'],
                ['\\', ''],
                self::relativePath($file, $path),
            );

            // Discovery SKIPS what it cannot use rather than throwing. A
            // directory scan sees whatever the application put there, including
            // abstract bases and unrelated helpers, and a scanner that refused
            // them would make an ordinary file layout unusable. The explicit
            // list is the surface that throws, because there every entry is
            // something the author typed on purpose.
            if (! class_exists($class) || ! is_subclass_of($class, Resource::class)) {
                continue;
            }

            $reflection = new \ReflectionClass($class);

            if ($reflection->isAbstract()) {
                continue;
            }

            $found[] = $class;
        }

        sort($found);

        return $found;
    }

    /**
     * @param  array<mixed>  $resources
     * @return list<class-string<\Oriel\Oriel\Resources\Resource>>
     */
    private static function validated(array $resources, string $source): array
    {
        $validated = [];

        foreach ($resources as $resource) {
            if (! is_string($resource) || ! class_exists($resource)) {
                throw new InvalidArgumentException(sprintf(
                    '%s lists "%s", which is not a class that exists. Every entry must be a %s subclass.',
                    $source,
                    is_string($resource) ? $resource : get_debug_type($resource),
                    Resource::class,
                ));
            }

            if (! is_subclass_of($resource, Resource::class)) {
                throw new InvalidArgumentException(sprintf(
                    '%s lists "%s", which is not a %s. Global search enumerates resources, so every entry must extend that class; remove this one or leave the list empty to discover them from %s instead.',
                    $source,
                    $resource,
                    Resource::class,
                    is_string(config('oriel.search.namespace')) ? config('oriel.search.namespace') : 'the configured namespace',
                ));
            }

            $validated[] = $resource;
        }

        return $validated;
    }

    private static function relativePath(SplFileInfo $file, string $path): string
    {
        return ltrim(str_replace(rtrim($path, '/'), '', $file->getPathname()), '/');
    }
}
