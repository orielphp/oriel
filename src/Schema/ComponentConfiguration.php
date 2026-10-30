<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema;

use Closure;
use Illuminate\Container\Container;

/**
 * The store of global configuration closures. One registry keyed by class backs both the component
 * hierarchy and the notification builder, so a single flush clears every default. The closures run
 * at build time and are never serialized.
 *
 * It lives in the container, as v5's `ComponentManager` does: a singleton collects what service
 * providers register while the application boots, and once it has booted every lifecycle (a
 * request, an Octane request, a queued job) works on a scoped clone of it. A closure registered
 * during a request therefore ends with that request, while the boot-time ones carry into the
 * next.
 */
final class ComponentConfiguration
{
    /** The container key of the scoped clone, bound by `OrielServiceProvider`. */
    public const string SCOPED = 'oriel.configuration';

    /** @var array<class-string, list<Closure>> */
    private array $closures = [];

    /**
     * @param  class-string  $class
     */
    public static function register(string $class, Closure $callback): void
    {
        self::current()->closures[$class][] = $callback;
    }

    /**
     * The closures registered directly against a class, in registration order.
     *
     * @param  class-string  $class
     * @return list<Closure>
     */
    public static function for(string $class): array
    {
        return self::current()->closures[$class] ?? [];
    }

    /**
     * Clears every default in effect: the current lifecycle's, or the boot-time ones before boot.
     */
    public static function flush(): void
    {
        self::current()->closures = [];
    }

    /**
     * The scoped clone once the provider's `booted()` hook has resolved it. That resolution is
     * remembered past a scope reset, so the next lifecycle re-clones from the singleton here.
     */
    private static function current(): self
    {
        $container = Container::getInstance();

        $scoped = $container->resolved(self::SCOPED) ? $container->make(self::SCOPED) : null;

        if ($scoped instanceof self) {
            return $scoped;
        }

        $container->singletonIf(self::class);

        return $container->make(self::class);
    }
}
