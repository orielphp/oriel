<?php

declare(strict_types=1);

namespace Oriel\Oriel\Navigation;

use Closure;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use InvalidArgumentException;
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
    /** v5's six named badge colours. */
    public const array BADGE_COLORS = ['danger', 'gray', 'info', 'primary', 'success', 'warning'];

    /** A color the application defines as CSS tokens (ADR-0178), which the renderer draws by this name shape. */
    private const string CUSTOM_COLOR_PATTERN = '/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/';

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
     * @return array{groups: list<array{label?: string, items: list<array<string, mixed>>}>}
     */
    private static function payload(): array
    {
        $entries = [];

        foreach (self::resources() as $resource) {
            $entries[] = [$resource, $resource::getUrl('index')];
        }

        foreach (self::pages() as $page => $url) {
            if ($page::shouldRegisterNavigation() && $page::canAccess()) {
                $entries[] = [$page, $url];
            }
        }

        $entries = array_map(static fn (array $entry): array => [
            'group' => $entry[0]::getNavigationGroup(),
            'sort' => $entry[0]::getNavigationSort() ?? -1,
            'item' => self::item(...$entry),
        ], $entries);

        // The group label last, so groups whose first items tie are ordered by it; within a group
        // it is the same for every item.
        usort($entries, static fn (array $a, array $b): int => [$a['sort'], mb_strtolower($a['item']['label']), $a['group']]
            <=> [$b['sort'], mb_strtolower($b['item']['label']), $b['group']]);

        $groups = [];

        foreach ($entries as $entry) {
            $groups[$entry['group'] ?? ''][] = $entry['item'];
        }

        $ungrouped = $groups[''] ?? null;
        unset($groups['']);

        return ['groups' => [
            ...($ungrouped === null ? [] : [['items' => $ungrouped]]),
            ...array_map(static fn (string|int $label, array $items): array => ['label' => (string) $label, 'items' => $items], array_keys($groups), $groups),
        ]];
    }

    /**
     * @param  class-string<resource>|class-string<Page>  $class
     * @return array{label: string, url: string, icon?: string, badge?: array{value: string, color?: string, tooltip?: string}}
     */
    private static function item(string $class, string $url): array
    {
        $item = ['label' => $class::getNavigationLabel(), 'url' => $url];

        if (($icon = $class::getNavigationIcon()) !== null) {
            $item['icon'] = $icon;
        }

        $badge = $class::getNavigationBadge();

        if (blank($badge)) {
            return $item;
        }

        $item['badge'] = ['value' => $badge];
        $color = $class::getNavigationBadgeColor();

        if ($color !== null && ! in_array($color, self::BADGE_COLORS, true) && preg_match(self::CUSTOM_COLOR_PATTERN, $color) !== 1) {
            throw new InvalidArgumentException(sprintf(
                '%s::getNavigationBadgeColor() returned "%s". A navigation badge takes one of "%s", a color name the application defines as CSS tokens (matching %s), or null for a neutral badge.',
                $class,
                $color,
                implode('", "', self::BADGE_COLORS),
                trim(self::CUSTOM_COLOR_PATTERN, '/'),
            ));
        }

        if ($color !== null) {
            $item['badge']['color'] = $color;
        }

        if (filled($tooltip = $class::getNavigationBadgeTooltip())) {
            $item['badge']['tooltip'] = $tooltip;
        }

        return $item;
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
            || $page::getNavigationSort() !== null;
    }
}
