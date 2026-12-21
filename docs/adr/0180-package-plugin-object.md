# ADR-0180: A plugin object for packages

Date: 2026-12-10
Status: accepted and built (2026-12-10), on the maintainer's request for a documented way to ship Oriel features in a package. Additive: no wire change, no PHP change. Renderer commit a0f2bf5

## Context

Filament v5 plugins are a `Plugin` class bound to a Panel, plus `FilamentAsset` for scripts and styles (checked against the v5 plugin documentation). Oriel has no Panel and keeps that refusal. The pieces a package needs existed but were scattered: routes through `Resource::routes()` and `Page::route()`, defaults through `configureUsing()`, custom nodes, render hooks, and on the Vue side a map handed to `createDefaultRegistry()` and `registerIcons()`.

## Decision

1. **A typed `OrielPlugin`** (`name`, `components`, `icons`, `chartPlugins`) a package exports from its npm entry, and `createOriel({ plugins, components })` installed with `app.use()`. The returned object also exposes `registry`.
2. **Layers, later wins:** the core types, each plugin in list order, then the application's own `components`. The application's map replaces a plugin or core key silently, as it always could. A plugin replacing an earlier plugin's key, or a core key, or registering a key that is not `vendor:name`, warns in development only. A plugin icon replacing a different registered icon warns the same way. The same plugin object listed twice counts once.
3. **App-wide provide.** `createOriel` provides the registry through `registryKey` at the app level. `OrielRenderer` and `OrielPage` fall back to it when no `registry` prop is given, and `OrielModalHost`, which sits outside every renderer, resolves its preload against it. Before this a modal's content could resolve only the default registry. An explicit `registry` prop still wins.
4. **Nothing else changes.** `createDefaultRegistry(map)` and `registerIcons()` work as before. Icons and chart plugins are global by nature and register in `install()`.
5. **No PHP in this decision.** Packages use the service provider, `Resource::routes()` exposed through a static method the application calls, and render hooks.

## Gaps in core, not built here

- Resources are discovered only from the single `oriel.search.path`. A package's resource reaches the sidebar and global search only when the application lists it in `oriel.search.resources`, which then replaces discovery, so the application lists its own too. Smallest fix: a registration call merged into `SearchRegistry::resources()` after the explicit or discovered list.
- `oriel.navigation.pages` has the same replace behavior for pages, though the route scan finds package pages without it.
- The component cache stores only the scan result, so a registered resource would need adding at read time, not write time.
- The `oriel` translation namespace gets a region to language fallback and a package namespace does not.

## Tests

Renderer: `tests/plugin.test.ts` with the fixture `tests/acme-plugin.ts` (one component, one icon, one custom field drawn from a wire tree, install outside a renderer, prop precedence, duplicate, core override, namespace warning, production silence, application override, duplicate icon).

## Doubts

- `OrielModalHost` itself has no mounted test for the installed registry, only the node renderer path and the code.

## Amendment (2026-12-10): the core gaps are built

`Oriel\Oriel\Oriel` is the one entry point a package calls from `boot()`, named for v5's `Panel::resources()` and `pages()` (checked against the v5 panel configuration documentation): `resources(array)`, `pages(array)`, `translations(string)` and `flush()` for tests. The registrations live in `Support\Registrations`, which follows `OrielView`: a singleton collects boot-time registrations and every lifecycle works on a scoped clone, bound in `OrielServiceProvider`.

1. **Resources.** `SearchRegistry::resources()` keeps its scan, cache or explicit list memo and merges the registered list at read time, validated like the explicit list (the message names `Oriel::resources()`) and de-duplicated. The navigation still applies `shouldRegisterNavigation`, nesting and `viewAny`, and throws for a registered resource with no index route as it does for the explicit list.
2. **The cache.** Read time merge. The file keeps only what the scans found, so a cache written before or after the registration, or cleared, never drops or doubles a registered resource. Write time inclusion was refused because the file would go stale the moment a package registered something it did not hold.
3. **Pages.** The registered list merges after the explicit list or the declared-navigation scan, and each page needs a GET route with no required parameter, as an explicit entry does. A registered page lists even without a navigation static.
4. **Translations.** `LanguageFallbackLoader` consults `Registrations::translations()` beside the `oriel` namespace. Nothing else changes for a package that does not opt in.
5. **Tests.** `tests/PackageRegistrationsTest.php` (twelve cases, eleven red with the merge removed) and `tests/PackageEndToEndTest.php` (a fixture provider under `tests/Fixtures/Package` registering a resource with routes, a page, a hook, a `configureUsing()` default and a namespace, all five red with the registrations removed).

Still not possible for a package: changing which directory the application's own `oriel.search.path` scan reads.
