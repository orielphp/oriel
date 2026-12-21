<?php

declare(strict_types=1);

namespace Oriel\Oriel\Search;

use InvalidArgumentException;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Support\ComponentCache;
use Oriel\Oriel\Support\Registrations;
use SplFileInfo;
use Symfony\Component\Finder\Finder;

/**
 * The cross-resource registry global search needs. There is no Panel to enumerate through: a
 * list of classes renders nothing and owns no URL namespace (the application registers the
 * endpoint through `OrielSearch::routes()`). The same list feeds `OrielNavigation`, through a
 * gate of its own.
 *
 * Discovery is the default, closest to v5. An explicit `resources([...])` list, v5's other
 * half, short-circuits discovery, so an application wanting the list visible in its own
 * configuration can have it.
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
        if (self::$cache === null) {
            /** @var array<mixed>|null $explicit */
            $explicit = config('oriel.search.resources');

            self::$cache = is_array($explicit) && $explicit !== []
                ? self::validated($explicit, 'oriel.search.resources')
                : ComponentCache::resources() ?? self::discovered();
        }

        // Read time, never cached: a package's registrations merge with the scan, the cache file
        // and the explicit list alike, so a stale cache cannot drop or double one.
        return array_values(array_unique([...self::$cache, ...self::validated(Registrations::resources(), 'Oriel::resources()')]));
    }

    /**
     * Forgets the resolved list, read once per process in production (once per worker under
     * Octane), for tests and applications that rewrite the config at runtime.
     */
    public static function flush(): void
    {
        self::$cache = null;
    }

    /**
     * @internal
     *
     * @return list<class-string<\Oriel\Oriel\Resources\Resource>>
     */
    public static function discovered(): array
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

            // Discovery skips what it cannot use rather than throwing: a directory scan sees
            // abstract bases and unrelated helpers, and refusing them would make an ordinary
            // layout unusable. The explicit list throws, because every entry there was typed on
            // purpose.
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
