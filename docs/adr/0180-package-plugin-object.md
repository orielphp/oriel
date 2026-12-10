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
