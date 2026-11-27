# ADR-0165: Server costs per request

Date: 2026-11-27
Status: accepted and built (2026-11-27). The core half of the maintainer's performance round of 2026-11-27 ("improve performance across the playground pages and dashboards wherever possible"), measured against the round's baseline (the showcase groundwork's `upgrade-perf/5-baseline.md`). Server side rendering is not part of it (the maintainer's "Split first, then decide").

## Context

The baseline's query log named three things core did more than once per request: the page's widget bands were built four times on a first paint, the resource directory and the route table were scanned on every request, and two table columns named through a relationship ran one query per row. Each part below says where the work was, what changed, the test that was red first and the measured cost before and after. PHP times come from a script in the agent's scratchpad that boots the playground against a copy of its database with production settings (`APP_ENV=production`, route cache, opcache) and times the HTTP kernel or the call with `hrtime` over 20 calls after 2 warm ones.

## Part 1: an author hook runs once per request

**Where the work was.** `InteractsWithHeader::bandWidgets()` called `getHeaderWidgets()` or `getFooterWidgets()` for the band itself, for `widgetRegions()`, which `Page` reads for the region props, the deferred triggers and the envelope's region names, and once more per region inside each deferred closure. The HR dashboard, whose widget methods query in their bodies, built its widgets 4 times on a first paint and 17 times on the deferred request that loads its five widgets.

**Decision.** `Page::oncePerRequest()` keeps a hook's result for the request in hand, in a `WeakMap` keyed by the request, so a route's cached page instance (Laravel keeps one per route) builds afresh on the next request and nothing outlives its request. Without a request (a test building `envelope()` directly) it builds every time. The bands go through it. `content()`, the header actions and `getBreadcrumbs()` already ran once per request.

**Tests.** Red first: core `LazyWidgetsTest` "evaluates each author hook once on a first paint" (4 header and 4 footer builds), "evaluates a band once on its deferred request" (5 and 5), "evaluates each hook once when a partial redraws the envelope" (4 and 4); "builds the widgets afresh on the next request to the same page instance" guards the other side.

**Measured.** HR dashboard (`/hr`, an Inertia visit): 333 ms to 87 ms of PHP, 59 to 23 queries; its deferred widget request (`regions.widgets-header-0` to `-4`): 1420 ms to 84 ms, 204 to 12 queries.

## Part 2: discovery is cached as v5 caches its components

**Where v5 does the work.** `filament/src/Panel/Concerns/HasComponents.php`: `cacheComponents()` writes the discovered pages, resources and widgets with `var_export` to `bootstrap/cache/filament/panels/{id}.php` (`filament.cache_path`), `restoreCachedComponents()` reads it in place of discovery while it exists, `clearCachedComponents()` deletes it; the commands are `filament:cache-components` and `filament:clear-cached-components`, and `SupportServiceProvider` registers `filament:optimize` and `filament:optimize-clear` with Laravel's `optimizes()`, so `optimize` and `optimize:clear` run them.

**Decision.** `oriel:cache-components` writes `SearchRegistry::discovered()` and `OrielNavigation::routedPages()` to `components.php` under `oriel.cache_path` (null is `bootstrap/cache/oriel`), `oriel:clear-cached-components` deletes it, and the service provider registers both with `optimizes()` under the key `oriel`, so `optimize` and `optimize:clear` run them. While the file exists the registry and the navigation read it in place of their scans; without it they scan as before, so development needs no command and a deploy that runs `optimize` is never stale. The explicit `search.resources` and `navigation.pages` lists still win, since `config:cache` already caches them. There is no `oriel:optimize` wrapper: v5's also caches Blade icons, which Oriel has none of. Unlike v5, the file is read in the console too, which keeps the read path one path; the cache command itself always scans.

**Tests.** Red first: core `CachedComponentsTest` (3 of 4 failed: the cached read, the two commands, the optimize registration); "discovers ... with no cache" is the positive control.

**Measured.** Per process, which under PHP-FPM is per request (CLI with a warm opcache file cache and a cold class table, the playground's 20 resources, 902 routes, route cache on): the resource scan 8.2 ms to 0.2 ms, the route scan 13.0 ms to 4.3 ms (what remains is loading the 27 listed page classes, which the navigation reads anyway).
