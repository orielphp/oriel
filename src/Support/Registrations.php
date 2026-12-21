<?php

declare(strict_types=1);

namespace Oriel\Oriel\Support;

use Illuminate\Container\Container;
use Oriel\Oriel\Navigation\NavigationItem;

/**
 * What a package registers from its service provider: resources and pages for the navigation and
 * global search, and translation namespaces that fall back from a region to its language.
 *
 * It lives in the container as `OrielView` does: a singleton collects the boot-time registrations,
 * and afterwards every lifecycle works on a scoped clone, so one made during a request ends with it.
 *
 * @internal Register through `Oriel\Oriel\Oriel`.
 */
final class Registrations
{
    /** The container key of the scoped clone, bound by `OrielServiceProvider`. */
    public const string SCOPED = 'oriel.registrations';

    /** @var list<string> */
    private array $resources = [];

    /** @var list<string> */
    private array $pages = [];

    /** @var list<string> */
    private array $translations = [];

    /** @var list<NavigationItem> */
    private array $navigationItems = [];

    /** @param  list<string>  $classes */
    public static function addResources(array $classes): void
    {
        self::current()->resources = array_values(array_unique([...self::current()->resources, ...$classes]));
    }

    /** @param  list<string>  $classes */
    public static function addPages(array $classes): void
    {
        self::current()->pages = array_values(array_unique([...self::current()->pages, ...$classes]));
    }

    public static function addTranslations(string $namespace): void
    {
        self::current()->translations = array_values(array_unique([...self::current()->translations, $namespace]));
    }

    /** @return list<string> */
    public static function resources(): array
    {
        return self::current()->resources;
    }

    /** @return list<string> */
    public static function pages(): array
    {
        return self::current()->pages;
    }

    /** @return list<string> */
    public static function translations(): array
    {
        return self::current()->translations;
    }

    /** @param  list<NavigationItem>  $items */
    public static function addNavigationItems(array $items): void
    {
        self::current()->navigationItems = [...self::current()->navigationItems, ...$items];
    }

    /** @return list<NavigationItem> */
    public static function navigationItems(): array
    {
        return self::current()->navigationItems;
    }

    public static function flush(): void
    {
        $current = self::current();
        $current->resources = $current->pages = $current->translations = $current->navigationItems = [];
    }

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
