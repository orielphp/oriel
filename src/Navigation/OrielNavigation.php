<?php

declare(strict_types=1);

namespace Oriel\Oriel\Navigation;

use Closure;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Oriel\Oriel\Clusters\Cluster;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\CreateRecord;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\PolicyCheck;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Search\SearchRegistry;
use Oriel\Oriel\Support\ComponentCache;
use Oriel\Oriel\Support\Registrations;
use ReflectionProperty;

/**
 * The navigation list a shell draws: data, never chrome (ADR-0154). Resources come from the search
 * registry's discovery, gated by `viewAny`; pages from the GET routes that bind them, gated by
 * `canAccess()`. A host adds it from its own `HandleInertiaRequests::share()`, so an application
 * that draws no shell runs none of the policies or badge queries.
 */
final class OrielNavigation
{
    /** @var array<class-string<Page>, string>|null */
    private static ?array $routed = null;

    /**
     * One lazy shared prop: resolved on a full visit, skipped by a partial reload that does not
     * name it, which the Inertia client answers by keeping the previous value.
     *
     * @return array{orielNavigation: Closure(): array{groups: list<array{label?: string, items: list<array<string, mixed>>}>}}
     */
    public static function share(): array
    {
        return [Page::NAVIGATION_PROP => static fn (): array => self::payload()];
    }

    /**
     * Forgets the pages the route scan found, kept for the life of the process as the search
     * registry keeps its resources, for tests and applications that change routes at runtime. Which
     * of them opt in is asked on every payload, since a getter may answer per request.
     */
    public static function flush(): void
    {
        self::$routed = null;
    }

    /**
     * @return array{groups: list<array{label?: string, icon?: string, collapsed?: true, collapsible?: false, items: list<array<string, mixed>>}>}
     */
    private static function payload(): array
    {
        $items = [];

        $clusters = [];

        foreach (self::accessibleMembers() as $member) {
            if (($cluster = $member::getCluster()) !== null) {
                $clusters[$cluster] = true;

                continue;
            }

            array_push($items, ...$member::getNavigationItems());
        }

        // A cluster is one item, v5's, drawn only while a member may be opened.
        foreach (array_keys($clusters) as $cluster) {
            if ($cluster::shouldRegisterNavigation() && $cluster::canAccess()) {
                array_push($items, ...$cluster::getNavigationItems());
            }
        }

        array_push($items, ...Registrations::navigationItems());

        $entries = [];

        foreach ($items as $item) {
            if (($wire = $item->toArray()) !== null) {
                $entries[] = ['group' => $item->groupName(), 'sort' => $item->sortOrder(), 'parent' => $item->parentName(), 'item' => $wire];
            }
        }

        // The group label last, so groups whose first items tie are ordered by it; within a group
        // it is the same for every item.
        usort($entries, static fn (array $a, array $b): int => [$a['sort'], mb_strtolower($a['item']['label']), $a['group']]
            <=> [$b['sort'], mb_strtolower($b['item']['label']), $b['group']]);

        $groups = [];

        foreach ($entries as $entry) {
            $groups[$entry['group'] ?? ''][] = $entry;
        }

        $groups = self::nested($groups);

        $ungrouped = $groups[''] ?? null;
        unset($groups['']);

        $declared = [];

        foreach (Registrations::navigationGroups() as $group) {
            $declared[$group instanceof NavigationGroup ? $group->getLabel() : $group] = $group;
        }

        // A declared group takes its place first, in the order declared; the rest keep the order their items gave.
        $labels = [...array_filter(array_keys($declared), static fn (string|int $label): bool => isset($groups[$label])), ...array_diff(array_keys($groups), array_keys($declared))];

        return ['groups' => [
            ...($ungrouped === null ? [] : [['items' => $ungrouped]]),
            ...array_map(static function (string|int $label) use ($groups, $declared): array {
                $group = $declared[$label] ?? null;

                /** @var array{label: string, icon?: string, collapsed?: true, collapsible?: false, extraSidebarAttributes?: array<string, mixed>, extraTopbarAttributes?: array<string, mixed>, items: list<array<string, mixed>>} */
                return ['label' => (string) $label, ...($group instanceof NavigationGroup ? $group->attributes() : self::undeclared()), 'items' => $groups[$label]];
            }, $labels),
        ]];
    }

    /**
     * The resources and pages the reader may open, in the order the list draws them.
     *
     * @return list<class-string<Page>|class-string<resource>>
     */
    private static function accessibleMembers(): array
    {
        $members = self::resources();

        foreach (array_keys(self::pages()) as $page) {
            if ($page::shouldRegisterNavigation() && $page::canAccess()) {
                $members[] = $page;
            }
        }

        return $members;
    }

    /**
     * What a cluster's sub navigation lists: the items of every member the reader may open.
     *
     * @internal
     *
     * @param  class-string<Cluster>  $cluster
     * @return list<NavigationItem>
     */
    public static function clusterNavigation(string $cluster): array
    {
        $items = [];

        foreach (self::accessibleMembers() as $member) {
            if ($member::getCluster() === $cluster) {
                array_push($items, ...$member::getNavigationItems());
            }
        }

        return $items;
    }

    /**
     * Where the cluster opens: its first member in the order the sub navigation draws them, or
     * null when no member may be opened.
     *
     * @internal
     *
     * @param  class-string<Cluster>  $cluster
     */
    public static function clusterUrl(string $cluster): ?string
    {
        $url = Page::arrangeSubNavigation(self::clusterNavigation($cluster))[0]['url'] ?? null;

        return is_string($url) ? $url : null;
    }

    /**
     * Whether a request path belongs to a member of the cluster: a member's own path or any path
     * beneath it, which v5 answers with the cluster's route pattern.
     *
     * @internal
     *
     * @param  class-string<Cluster>  $cluster
     */
    public static function clusterHolds(string $cluster, string $path): bool
    {
        $path = '/'.ltrim($path, '/');

        foreach (self::clusterNavigation($cluster) as $item) {
            $url = $item->toArray()['url'] ?? null;
            $own = is_string($url) ? parse_url($url, PHP_URL_PATH) : null;

            if (is_string($own) && str_starts_with($own, '/') && ($path === $own || str_starts_with($path, rtrim($own, '/').'/'))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Each child entry moved under the item of its own group its parent names, as `children`. v5
     * drops a child whose parent it cannot find without a word; here it is a mistake in the
     * declaration, so it throws and says where the parent is.
     *
     * @param  array<string, list<array{group: ?string, sort: int, parent: ?string, item: array{label: string, icon?: string}}>>  $groups
     * @return array<string, list<array<string, mixed>>>
     */
    private static function nested(array $groups): array
    {
        $tops = [];

        foreach ($groups as $name => $entries) {
            foreach ($entries as $entry) {
                if ($entry['parent'] === null) {
                    $tops[$name][$entry['item']['label']] ??= $entry['item'];
                }
            }
        }

        $nested = [];

        foreach ($groups as $name => $entries) {
            $children = [];
            $where = $name === '' ? 'ungrouped list' : sprintf('"%s" group', $name);

            foreach ($entries as $entry) {
                $parent = $entry['parent'];

                if ($parent === null) {
                    continue;
                }

                $label = $entry['item']['label'];

                if (! isset($tops[$name][$parent])) {
                    $elsewhere = array_find_key($tops, static fn (array $top): bool => isset($top[$parent]));
                    $child = array_any($entries, static fn (array $other): bool => $other['parent'] !== null && $other['item']['label'] === $parent);

                    throw new InvalidArgumentException(match (true) {
                        $child => sprintf('The navigation item "%s" names "%s" as its parent, but "%s" is itself a child: parent items nest one level.', $label, $parent, $parent),
                        $elsewhere !== null => sprintf('The navigation item "%s" names the parent item "%s", but no item in the %s has that label. The "%s" item is in the "%s" group, and a child stays in its parent\'s group: give both the same group().', $label, $parent, $where, $parent, $elsewhere),
                        default => sprintf('The navigation item "%s" names the parent item "%s", but no item in the %s has that label.', $label, $parent, $where),
                    });
                }

                if (! isset($tops[$name][$parent]['icon'])) {
                    throw new InvalidArgumentException(sprintf('The navigation item "%s" has child items but no icon. A parent item needs an icon, as in v5, so the collapsed sidebar can still draw it.', $parent));
                }

                $children[$parent][] = $entry['item'];
            }

            foreach ($entries as $entry) {
                if ($entry['parent'] !== null) {
                    continue;
                }

                $item = $entry['item'];
                $label = $item['label'];

                // Children go to the first item of that label, which is the one the parent lookup found.
                if (isset($children[$label])) {
                    $item['children'] = $children[$label];
                    unset($children[$label]);
                }

                $nested[$name][] = $item;
            }
        }

        return $nested;
    }

    /**
     * What an undeclared group follows: the panel-wide switch.
     *
     * @return array{collapsible?: false}
     */
    private static function undeclared(): array
    {
        return Registrations::collapsibleGroups() ? [] : ['collapsible' => false];
    }

    /**
     * The registered resources the reader may list. A nested resource's list needs a parent record,
     * so it is left out.
     *
     * @return list<class-string<resource>>
     */
    private static function resources(): array
    {
        $explicit = config('oriel.search.resources');
        $listed = [];

        foreach (SearchRegistry::resources() as $resource) {
            if ($resource::isNested() || ! $resource::shouldRegisterNavigation()) {
                continue;
            }

            // getUrl() would throw RouteNotFoundException on every page visit. Discovery skips what
            // it cannot use; the explicit list throws, as it does for search.
            if (! Route::has($resource::getSlug().'.index')) {
                if ((is_array($explicit) && $explicit !== []) || in_array($resource, Registrations::resources(), true)) {
                    throw new InvalidArgumentException(sprintf(
                        '%s is listed in oriel.search.resources or registered with Oriel::resources(), and has no registered index route. Call %s::routes() from a routes file, or remove it.',
                        $resource,
                        class_basename($resource),
                    ));
                }

                continue;
            }

            if (PolicyCheck::allows('viewAny', $resource::getModel())) {
                $listed[] = $resource;
            }
        }

        return $listed;
    }

    /**
     * The url a routed page opens at, as the sidebar lists it, or null when no GET route binds it
     * without a required parameter. Served from the same memo.
     *
     * @internal
     *
     * @param  class-string<Page>  $page
     */
    public static function urlFor(string $page): ?string
    {
        return (self::$routed ??= ComponentCache::pages() ?? self::routedPages())[$page] ?? null;
    }

    /**
     * The listable pages and their urls: the explicit `oriel.navigation.pages` list when it is not
     * empty, else every routed page that declares a navigation static, then the pages a package
     * registered with `Oriel::pages()` either way.
     *
     * @return array<class-string<Page>, string>
     */
    private static function pages(): array
    {
        $routed = self::$routed ??= ComponentCache::pages() ?? self::routedPages();
        $explicit = config('oriel.navigation.pages');

        $registered = Registrations::pages();
        $pages = [];

        if (! is_array($explicit) || $explicit === []) {
            $pages = array_filter($routed, self::declaresNavigation(...), ARRAY_FILTER_USE_KEY);
            $explicit = [];
        }

        foreach ([...$explicit, ...$registered] as $page) {
            if (! is_string($page) || ! is_subclass_of($page, Page::class)) {
                throw new InvalidArgumentException(sprintf(
                    'oriel.navigation.pages or Oriel::pages() lists "%s", which is not a %s subclass.',
                    is_string($page) ? $page : get_debug_type($page),
                    Page::class,
                ));
            }

            $pages[$page] = $routed[$page] ?? throw new InvalidArgumentException(sprintf(
                'oriel.navigation.pages or Oriel::pages() lists %s, which no GET route without a required parameter binds. A page in the navigation needs a url to open.',
                $page,
            ));
        }

        return $pages;
    }

    /**
     * The first GET route binding each page with no required parameter. Read from the route table
     * rather than from Page::route(), so a page bound with Route::get() is found too; a compiled
     * route collection keeps the controller class, so this holds under route:cache.
     *
     * @internal
     *
     * @return array<class-string<Page>, string>
     */
    public static function routedPages(): array
    {
        $found = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $class = $route->getControllerClass();

            if ($class === null
                || isset($found[$class])
                || ! is_subclass_of($class, Page::class)
                || Str::parseCallback($route->getActionName(), '__invoke')[1] !== '__invoke'
                || ! in_array('GET', $route->methods(), true)
                || array_key_exists('resource', $route->defaults)
                || array_any([ListRecords::class, CreateRecord::class, EditRecord::class, ViewRecord::class], static fn (string $base): bool => is_a($class, $base, true))
                || preg_match('/\{[^}?]+\}/', $route->uri()) === 1) {
                continue;
            }

            // An optional parameter is left off, so the url opens the page without it.
            $found[$class] = '/'.ltrim((string) preg_replace('#/?\{[^}]+\?\}#', '', $route->uri()), '/');
        }

        return $found;
    }

    /**
     * A discovered page is listed only when it declares a navigation static (ADR-0154 Q1). The
     * label is read as declared, since its getter always answers.
     *
     * @param  class-string<Page>  $page
     */
    private static function declaresNavigation(string $page): bool
    {
        return new ReflectionProperty($page, 'navigationLabel')->getValue() !== null
            || $page::getNavigationIcon() !== null
            || $page::getNavigationGroup() !== null
            || $page::getNavigationParentItem() !== null
            || $page::getNavigationSort() !== null
            || $page::getCluster() !== null;
    }
}
