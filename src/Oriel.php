<?php

declare(strict_types=1);

namespace Oriel\Oriel;

use Oriel\Oriel\Navigation\OrielNavigation;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Search\SearchRegistry;
use Oriel\Oriel\Support\Registrations;

/**
 * Where a package tells Oriel what it ships, from its service provider's `boot()`. Oriel has no
 * Panel to register on, so these are the three things a package cannot reach by itself: the
 * resources and pages the navigation and global search list, and the translation namespaces that
 * fall back from a region to its language. Render hooks and `configureUsing()` have their own
 * entry points. A registration made while a request runs ends with that request.
 */
final class Oriel
{
    /**
     * Lists resources in the navigation and global search beside the ones discovered or named in
     * `oriel.search.resources`. Each must extend `Resource` and register its routes, or reading the
     * list throws. The navigation still applies its own gates to them.
     *
     * @param  list<class-string<Resources\Resource>>  $resources
     */
    public static function resources(array $resources): void
    {
        Registrations::addResources($resources);
    }

    /**
     * Lists pages in the navigation beside the routed ones. Each must be bound by a GET route with
     * no required parameter, or building the navigation throws.
     *
     * @param  list<class-string<Page>>  $pages
     */
    public static function pages(array $pages): void
    {
        Registrations::addPages($pages);
    }

    /**
     * Adds custom entries to the sidebar beside the ones Resources and Pages declare: an external
     * link, a page outside Oriel, a second entry for a page. Each is placed by its group and sort.
     *
     * @param  list<Navigation\NavigationItem>  $items
     */
    public static function navigationItems(array $items): void
    {
        Registrations::addNavigationItems($items);
    }

    /**
     * Gives a translation namespace the fallback `oriel` has: a locale with no lines of its own,
     * such as `en_GB`, loads its language's, such as `en`.
     */
    public static function translations(string $namespace): void
    {
        Registrations::addTranslations($namespace);
    }

    /** Clears every registration of the current lifecycle, or the boot-time ones before boot. For tests. */
    public static function flush(): void
    {
        Registrations::flush();
        SearchRegistry::flush();
        OrielNavigation::flush();
    }
}
