# ADR-0021: Pages and partial reloads

Status: accepted

Date: 2026-07-17

## Context

Every screen in the playground reaches the renderer the same way. A controller builds an `Envelope` from the PHP builders, calls `Inertia::render` with a thin page component name and a single `envelope` prop, and a fifteen line Vue file mounts `OrielRenderer` inside a `Head`. The four demo pages are byte structurally identical apart from their title string and the envelope they assemble, and each one repeats the same three moves: instantiate the schema, wrap it in `Envelope::make`, and hand it to Inertia. The boilerplate is small per page but it is pure ceremony, and it is the seam where a page forgets to opt out of the authenticated layout or names its prop something other than `envelope`.

This record introduces a server side `Page` abstraction that owns that ceremony, and the client side page component and partial reload plumbing that pair with it. A `Page` is an invokable controller whose only author supplied surface is the content it renders and its title; the base class assembles the envelope, resolves the Inertia component name from config, and merges the response. The renderer ships a ready page component so an application writes one wrapper file instead of one per page, and table state changes on a page become scoped partial reloads that refetch only the envelope rather than the whole prop set.

The abstraction is deliberately narrow. It removes the controller and render boilerplate and it makes the envelope prop name a shared convention rather than a per page choice, and it does nothing else. Navigation, menus, panels, breadcrumbs, and page level header actions are not part of it. Hand wiring a controller with `Inertia::render` and a bespoke page component remains fully supported and unchanged; the `Page` is the boilerplate free default, not a required path.

The decisions were locked at a maintainer checkpoint under the ADR-0016 protocol v3, three rounds as announced. Round 1 settled the Page class shape and the route ergonomics (D1 and D2). Round 2 settled the client component resolution, the layout integration, the envelope prop name lock, and the page extras (D3 and D4). Round 3 settled the partial reload scope and its shared prop interaction, the refresh effect verdict, and the unblocked features statement (D5 to D7). Every decision elected the recommendation; no verdict reversed a direction floated in the session. Filament v5 practice was verified live at v5.1.1 for the content method, the title members, and the schema composition model, and Inertia v3 partial reload semantics were verified against the Inertia v3 docs and the inertia-laravel v3.1.1 source.

## Scope

The v1 surface is the server side `Page` class, one config key that names its Inertia component, the renderer's exported page component, and the partial reload scoping on the existing table state composable. A `Page` declares its content as a flat list of components wrapped in an implicit root stack, carries a title, and exposes an extra props escape hatch. Routes bind a page as a plain invokable controller. The renderer's page component renders the title and the envelope and provides the envelope prop name so the table composable can scope its visits to `only: ['envelope']`, falling back to a full reload when no name is provided. The shared prop interaction under a scoped visit is documented and the client reads the shared bag defensively.

A dedicated refresh effect is elected as deferred with its reasoning recorded here rather than shipped. Navigation, menus, panels, breadcrumbs, page level actions, and attribute based page discovery are out. Nothing in the wire protocol changes: the `Page` assembles the same `Envelope` through the same builders, so the schema does not bump, no fixture value changes, and `fixtures/pages/basic-page.json` is reproduced byte structurally by a parity test page through the full `Page` to `Envelope` path.

## Decision

### D1: The Page class

`Oriel\Oriel\Page` is an abstract, invokable single action controller. `__invoke(Request $request): \Inertia\Response` stashes the request, assembles the envelope, and returns `Inertia::render` with the configured component name and the merged props. Standard Laravel owns middleware and authorization on the route; the `Page` does not reinvent either.

Content is authored as a flat sibling list, mirroring Filament v5's `content(Schema $schema): Schema`, which takes a container of ordered sibling components with no forced single root (verified at v5.1.1, `packages/schemas`). Oriel has no `Schema` container type and introducing one for a single consumer is the kind of abstraction the ADR-0016 anti ceremony rule forbids, so the shape is adapted to Oriel's model: `protected function content(): array` returns `array<Component>`, and the base class wraps that list in an implicit root `Stack::make()->gap(6)->schema($this->content())` before `Envelope::make`. The gap of 6 is the framework default that matches the demo spacing and Filament's section rhythm; an author who needs a different root returns a single element list holding their own container. The single root that Oriel's envelope requires is supplied by the framework, and the author writes only the body, so the common page loses its outer `Stack::make()->schema([...])` ceremony.

The request is read through a `protected function request(): Request` accessor that returns the instance the invoker stashed, throwing a clear runtime error if it is read before `__invoke` runs. `content()` itself takes no request parameter, matching Filament, whose `content(Schema $schema)` carries only the content and reaches request state through the instance. The envelope assembly is exposed as `public function envelope(): Envelope` rather than hidden inside `__invoke`, both so the parity test can assert the built tree without an HTTP round trip and because the deferred select all matching feature (D7) will rebuild a page's table definition server side at submit time, a real second consumer that earns the public accessor.

Attribute based page discovery and Filament style panels are rejected for now (see Rejected): both need a registry and discovery layer Oriel deliberately lacks, and neither is required to remove the boilerplate this record targets.

### D2: Route ergonomics

A page binds as a plain invokable controller: `Route::get('/users', UsersPage::class)`. This is idiomatic Laravel, it adds no package owned surface, and it leaves middleware, authorization, and route naming to standard Laravel where they belong. A routing macro was weighed and rejected: it would save nothing over the invokable syntax while adding a global macro and a second way to register one route. Plain `Route::get` is the documented default.

### D3: Client component resolution, layout, and the envelope prop name

The renderer package exports a ready Inertia page component, `OrielPage`, which renders `Head` with the page title and `OrielRenderer` with the envelope, declaring the props `envelope` and an optional `title`. An application integrates it by owning one thin wrapper page rather than a resolver branch: a single `resources/js/pages/OrielPage.vue` imports the package component, forwards the props, and attaches the application layout through the existing layout mechanism. The glob based Inertia resolver is untouched, the application owns its layout, and every `Page` route renders this one component name. A resolver callback branch that returned the package component directly was weighed and rejected as coupling the application's resolver to a package internal for no gain.

The Inertia component name is resolved from config. `config/oriel.php`, inert until now, gains `oriel.inertia.page_component`, defaulting to `'OrielPage'`, and `Page::__invoke` renders that name. This is the F23 configuration surface finally earning a key: the name of the component an application binds its wrapper to is exactly the kind of integration seam config exists for, and it stays a single key rather than a section.

The envelope prop name is locked to the string `'envelope'` as a protocol adjacent convention. It is already the name `OrielRenderer` expects, the name every existing page and controller uses, and the name the partial reload scoping keys on. The `OrielPage` component provides it through a Vue injection key so the table composable never hardcodes it (D5), and the `Page` renders under it server side. Renaming was weighed and rejected as a needless breaking change to a public renderer prop with no functional gain.

### D4: Title and the extra props escape hatch

A page carries its title the way Filament v5 does (verified at v5.1.1, `packages/panels/src/Pages/BasePage.php`): `protected static ?string $title = null` with `public function getTitle(): string`, whose fallback when the static is unset is `Str::headline(class_basename(static::class))`, so `UsersPage` reads as "Users Page" until an author sets a title. The resolved title rides as an Inertia prop to the `OrielPage` component's `Head`. The fallback is cosmetic in practice, since a demo page sets its own title, but it keeps a page from shipping a blank tab title when an author forgets, and it matches the verified Filament behavior which is the ADR-0016 tiebreaker.

A page merges extra props through `protected function extraProps(): array`, returning an empty array by default and spread into the Inertia response beside `envelope` and `title`. It is a single overridable method, not an abstraction layer, and it keeps a `Page` from being a dead end when an application needs one additional prop such as a breadcrumb trail or page meta. Shipping it now rather than deferring is elected because the cost is one method returning an empty array and the value is that a `Page` never forces an author back to a hand wired controller for a single extra prop.

Navigation, menus, panels, breadcrumbs, and page level header actions are deferred (see Deferred). None has a consumer today and each is its own future record.

### D5: Partial reloads scoped to the envelope

A table state change (sort, filter, search, page, or per page) is a visit to the current URL that refetches the table, so it should refetch only the envelope. The table state composable's single `navigate` call gains `only: [propName]` alongside its existing `preserveState: true` and `preserveScroll: true`, where `propName` is the envelope prop name provided by the `OrielPage` component through the injection key, or an explicit override passed to the composable for a custom mount. When no name is provided, because the table is hand wired outside an `OrielPage` and the prop name is not guaranteed, the composable falls back to today's unscoped full reload, unchanged. Inertia's `router` treats a scoped visit to the same component as a partial reload and defaults `preserveState` to true for it; the scoping only narrows which props are fetched, so the un requested props' server closures never run.

The shared prop interaction is documented honestly rather than waved away. Inertia v3 filters shared props exactly like page props on a partial reload (verified against inertia-laravel v3.1.1 `PropsResolver`), so on an `only: ['envelope']` visit the shared `oriel` prop, which carries notifications, effects, and the modal chrome strings, is dropped from the response. This is correct by design and nothing a state change relies on is lost: a sort or a filter is a pure GET that flashes nothing, notifications and effects ride full action visits (a mutating action posts, the server 303 redirects, and the follow up is a full visit whose props include a fresh envelope and the shared bag), and Laravel flash data bypasses the `only` and `except` filter entirely in any case. The one real risk is a client consumer that reads `page.props.oriel` non defensively and throws or wrongly clears state when the bag is absent; the renderer reads the bag defensively so an absent `oriel` on a scoped visit is a no op. An alternative that wraps the shared bag in `Inertia::always()` so it survives every partial was weighed; it removes the client side fragility at the server but re evaluates the share on every state change and defeats the point of a lean partial, so the minimal scope plus a defensive client was elected.

### D6: The refresh effect stays deferred

A dedicated `Effect::refresh()` that maps to `router.reload({ only: ['envelope'] })` is elected as deferred, not shipped, and the reasoning is sharpened here so the deferral is a decision rather than an omission. Effects already arrive through visits that carry fresh props, and any data mutating action in the current model posts and 303 redirects, so its follow up is a full visit whose envelope is already fresh and whose table therefore already reflects the change. A refresh effect would be redundant with the visit that delivers it. The case that would justify it is an update that is not driven by a visit at all, a live or polled refresh, or an action deliberately built to avoid a redirect, and neither exists today. Shipping it now would be speculative surface against no consumer, which the ADR-0016 anti ceremony rule forbids. The effect is revisited when a non visit driven refresh need appears, and it stays grouped with the ADR-0018 targeted prop refresh deferral the index already records under planned work.

### D7: What pages unblock, and the breaking scan

Pages are the prerequisite the deferred features have been waiting on, and recording that here states why the abstraction matters beyond boilerplate removal.

Select all matching records across every page (ADR-0019 D2 and D3, reserved through the `mode` envelope) needs the filtered query reconstructable at submit time so the server can resolve every matching key, not just the page's visible keys. A `Page` holds its table definition and exposes `envelope()`, so the same page that rendered the table can rebuild it server side against the request to resolve the full matching set. This is sketched only and lands as its own record.

Modal prefill without a route (the ADR-0018 prefill option C, a generic endpoint that runs a `fillForm` closure server side on open) and per component partial reloads (scoping `only` to a sub prop once the envelope is decomposed into addressable regions) both become reachable once a page owns its schema server side across requests. Both are sketched only and deferred to their own records.

The breaking scan found nothing that forces a reshape. The `Page` assembles the same `Envelope` through the same builders, the config key and `extraProps` are additive, and `only: ['envelope']` is a new visit option with an unchanged fallback. No wire schema bump, no fixture value changes, and `basic-page.json` is reproduced byte structurally by the parity test page. There is no BREAKING option to surface under the ADR-0016 policy.

## Consequences

A screen is now a class that returns its content and a route that binds it. The controller, the `Envelope::make` wrap, the `Inertia::render` call, and the per page Vue file all move into the framework, and an application owns one wrapper page instead of one per screen. The envelope prop name stops being a per page choice and becomes a provided convention, so a page can no longer drift by naming its prop something the renderer does not expect.

Table interactions get faster and leaner: a sort or a filter refetches only the envelope, the un requested props' closures never run, and the shared bag is not resent on every keystroke. The cost is the documented shared prop drop on a scoped visit, absorbed by a defensive client, and the honest boundary that anything a state change must surface has to ride the envelope or a full visit, not the shared bag.

The config file earns its first key, and the renderer gains one exported component and a widened table composable. Nothing in the protocol moves, so the renderer and the fixtures are untouched by the wire, and hand wiring stays a supported path for a screen that wants full control.

## Alternatives considered

Returning a single root `Component` from `content()` rather than a flat list wrapped in an implicit stack was weighed. It is honest to the envelope's single root model and reproduces any fixture with no framework supplied root, but it reintroduces the outer `Stack::make()->schema([...])` the abstraction exists to remove, and it diverges from Filament's flat sibling list. The implicit stack was elected for the ergonomics, with the escape hatch of returning a single element list for a non default root.

Method injecting the request into `content(Request $request)` was weighed against the `$this->request()` accessor. Injection is explicit and unit testable in isolation, but it diverges from Filament's `content` signature and forces the parameter on every page even when the request is unused. The accessor was elected for the Filament parity and the clean override signature.

A documented resolver branch that returned the package's `OrielPage` directly from the Inertia resolver was weighed against the app owned wrapper. It avoids a wrapper file but couples the application's resolver to a package internal and adds resolver magic the glob plugin otherwise hides. The one wrapper file was elected as the zero magic path that keeps layout ownership with the application.

Wrapping the shared `oriel` prop in `Inertia::always()` so it survives every partial was weighed against the minimal scope plus a defensive client. It removes the client fragility server side but re evaluates the share on every state change and means the partial is not truly envelope scoped. The lean partial was elected, with the client reading the bag defensively.

Shipping `Effect::refresh()` this session was weighed against deferring it (D6). With no consumer and redirect driven visits already delivering fresh props, it was elected as deferred with the reasoning recorded.

## Rejected

- Attribute based page discovery: it needs a registry and a discovery pass Oriel has none of, and the anti ceremony rule forbids the abstraction without a second consumer. A page is a plain class bound by a plain route.
- Filament style panels: a panel is a navigation, layout, and discovery shell far beyond removing render boilerplate, and it presumes the discovery layer above. Out of scope for a page abstraction.
- A `Route::oriel()` routing macro: it saves nothing over the invokable controller syntax and adds a global macro and a second way to register one route.
- Renaming the envelope prop from `'envelope'`: no functional gain and it breaks the public `OrielRenderer` prop and every existing page.
- Introducing a `Schema` container type to mirror Filament's `content(Schema): Schema` signature exactly: a single consumer abstraction the anti ceremony rule forbids; the flat list plus implicit stack adapts the shape to Oriel's model without the new type.

## Deferred to later records

- Select all matching records across every page, which a `Page` unblocks by rebuilding its table definition server side at submit time to resolve the full matching set against the filtered query, with the `mode` envelope already reserved (ADR-0019).
- Modal prefill without a route, the ADR-0018 prefill option C, a generic endpoint resolving a `fillForm` closure server side on open, now reachable once a page owns its schema across requests.
- A dedicated refresh effect for targeted prop refresh (D6), grouped with the ADR-0018 deferral, waiting on a non visit driven refresh need.
- Per component partial reloads, scoping `only` to an addressable sub prop once the envelope is decomposed into regions.
- Navigation, menus, panels, breadcrumbs, and page level header actions, each its own record with no consumer today.

## References

Filament v5 custom pages verified live against `filamentphp/filament` at v5.1.1: the `content(Schema $schema): Schema` method and the schema as an ordered container of sibling components with no forced root (`packages/schemas`), and the title members `protected static ?string $title` with `getTitle(): string | Htmlable` and its class basename fallback (`packages/panels/src/Pages/BasePage.php`). Inertia v3 partial reloads verified against the Inertia v3 documentation and the `inertiajs/inertia-laravel` v3.1.1 source: `only` and `except` semantics and precedence, the `X-Inertia-Partial-Data` and `X-Inertia-Partial-Component` headers, shared props being filtered like page props on a partial (`PropsResolver`), flash data bypassing the filter (`Response`), and `preserveState` defaulting to true on a reload. Builds on ADR-0002 (the envelope and canonical form the `Page` assembles unchanged), ADR-0011 and ADR-0012 (the table state that scopes the partial), ADR-0016 (the checkpoint protocol v3, the anti ceremony rule, and the rigor levels), ADR-0018 (the effects channel and the prefill and refresh deferrals this record inherits), and ADR-0019 and ADR-0020 (the selection model and the reserved `mode` envelope that select all matching will use). Realizes the server page abstraction recorded as planned in the ADR index.

## Amendment 2026-09-24: page-level header actions decided (ADR-0100 D1)

The deferred page-level header actions are decided rather than open. Plain Pages keep composing their header inside `content()`, which the docs now show as a recipe, and the four generic resource pages gain v5-named hooks (filed at S). Breadcrumbs, navigation and menus stay deferred, now on ADR-0052's navigation clause by name.

## Amended by ADR-0145 (2026-10-19)

D4's derived title no longer keeps the suffix: the `Page` suffix is stripped, so `UsersPage` reads as "Users", and `$title` pins any other reading.

## Amended by ADR-0154 (2026-11-25)

"Attribute based page discovery" (Rejected, `docs/adr/0021-pages.md:97`) is reversed for navigation: the default shell is the second consumer the anti ceremony rule asked for. Discovery is a scan of GET routes whose controller extends `Page`, opted into by v5's navigation statics (`$navigationLabel`, `$navigationIcon`, `$navigationGroup`, `$navigationSort`), with an explicit `oriel.navigation.pages` list in config. Filament style panels (`:98`) stay rejected: no `Panel` class, no URL namespace, no plugin registry. The deferred navigation, menus and breadcrumbs (`:109`, and the 2026-09-24 amendment's clause) are decided: navigation and breadcrumbs ship as data drawn by the Vue owned `OrielShell`, and the user menu is a slot. `Page` gains `getBreadcrumbs()` and two reserved props, `orielNavigation` and `orielBreadcrumbs`, which `extraProps()` refuses. The decision text above stays as written.
