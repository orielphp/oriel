# Navigation and clusters

The application shares the navigation from `HandleInertiaRequests::share()` by spreading `OrielNavigation::share()`, from `Oriel\Oriel\Navigation\OrielNavigation`. The `OrielShell` Vue layout draws it.

- A resource is listed when global search's directory scan finds it (`search.path` in `config/oriel.php`) or `Oriel::resources()` names it, and its routes are registered.
- A page is listed once it declares `$navigationLabel`, `$navigationIcon`, `$navigationGroup` or `$navigationSort`.
- `getNavigationItems()` on a page or resource returns `NavigationItem` objects. `Oriel::navigationItems()` adds items no class owns, and `Oriel::navigationGroups()` declares and orders groups.
- The classes are `Oriel\Oriel\Oriel`, `Oriel\Oriel\Navigation\NavigationItem` and `Oriel\Oriel\Navigation\NavigationGroup`.

A cluster gathers pages and resources behind one item: extend `Oriel\Oriel\Clusters\Cluster` and set `$cluster` on each member. `php artisan make:oriel-cluster Settings` writes one.

Docs: https://oriel.mintlify.site/pages/navigation and https://oriel.mintlify.site/pages/clusters
