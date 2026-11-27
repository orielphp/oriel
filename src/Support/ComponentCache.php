<?php

declare(strict_types=1);

namespace Oriel\Oriel\Support;

use Illuminate\Filesystem\Filesystem;
use Oriel\Oriel\Navigation\OrielNavigation;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Search\SearchRegistry;

/**
 * v5's cached components: the resource directory scan and the route scan, written to one file by
 * `oriel:cache-components` (which `optimize` runs) and read in their place while it exists.
 *
 * @internal
 */
final class ComponentCache
{
    public static function path(): string
    {
        $directory = config('oriel.cache_path');

        return (is_string($directory) ? $directory : app()->bootstrapPath('cache/oriel')).DIRECTORY_SEPARATOR.'components.php';
    }

    /** @return list<class-string<resource>>|null */
    public static function resources(): ?array
    {
        return self::read()['resources'] ?? null;
    }

    /** @return array<class-string<Page>, string>|null */
    public static function pages(): ?array
    {
        return self::read()['pages'] ?? null;
    }

    public static function write(): void
    {
        $files = new Filesystem;
        $files->ensureDirectoryExists(dirname(self::path()));
        $files->put(self::path(), '<?php return '.var_export([
            'resources' => SearchRegistry::discovered(),
            'pages' => OrielNavigation::routedPages(),
        ], true).';'.PHP_EOL);
    }

    public static function clear(): void
    {
        new Filesystem()->delete(self::path());
    }

    /** @return array{resources: list<class-string<resource>>, pages: array<class-string<Page>, string>}|null */
    private static function read(): ?array
    {
        $path = self::path();

        if (! is_file($path)) {
            return null;
        }

        /** @var array{resources: list<class-string<resource>>, pages: array<class-string<Page>, string>} */
        return require $path;
    }
}
