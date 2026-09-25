<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema;

use Closure;

/**
 * The process-wide store of global configuration closures. One registry keyed by class backs both
 * the component hierarchy and the notification builder, so a single flush clears every default.
 * The closures run at build time and are never serialized.
 */
final class ComponentConfiguration
{
    /** @var array<class-string, list<Closure>> */
    private static array $closures = [];

    /**
     * @param  class-string  $class
     */
    public static function register(string $class, Closure $callback): void
    {
        self::$closures[$class][] = $callback;
    }

    /**
     * The closures registered directly against a class, in registration order.
     *
     * @param  class-string  $class
     * @return list<Closure>
     */
    public static function for(string $class): array
    {
        return self::$closures[$class] ?? [];
    }

    public static function flush(): void
    {
        self::$closures = [];
    }
}
