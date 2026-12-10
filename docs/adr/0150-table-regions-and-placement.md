# ADR-0150: Table regions and placement

Date: 2026-10-26
Status: accepted 2026-10-26, both rounds elected (D1 A, D3 A, D4 A, D5 A; D2 B). A DECIDE record under the checkpoint protocol (ADR-0016 amendment of 2026-07-17). Built 2026-10-26, see the build amendment at the end.

## Context

The trial consumer's large list page (`docs/consumer-trial.md`, trial two) places five pieces of table chrome where an Oriel table cannot put them today:

- its three context selectors beside the H1, which the Oriel page draws as component hatch nodes in the page content, because they are app context rather than filters (this works today and needs nothing);
- an Export dropdown and a Broadcast button at the right of the search row;
- the saved-view shortcuts as a bar under the search island;
- the column manager's cog in the header of the overflow column;
- column visibility and order saved on the server per reader and area.

What Oriel has, measured on 2026-10-26:

- `filtersLayout()` covers nine of v5's ten `FiltersLayout` cases (v5 also has `Hidden`), and every one is drawn inside the table node. `OrielTable.vue` has no `<slot>` at all, and its regions are drawn in a fixed order: header, filters above the content, the view notice, the toolbar, the table, pagination.
- `headerActionsPosition()` takes `Adaptive` or `Bottom` only.
- The toolbar accepts no host content: search, the filter trigger, the column manager, saved views, the bulk menu and toolbar actions are all Oriel's.
- Column visibility and order are kept in the browser (`orielColumnManager.ts`, one `localStorage` payload per table). ADR-0025 refused server persistence twice, each time for want of a consumer. The trial consumer is one.
- `SavedView` carries parameters and a column order and hidden set (`SavedView::columns()`).
- Of the table's chrome elements only the record link takes an attribute bag (`extraRecordLinkAttributes()`, ADR-0085); the table, toolbar and pagination take none.
- `docs/filament-parity.md` rejects "Table content render hooks" on the ground that a render hook injects markup through a global, string-keyed registry. The options below are not that: they are typed node arrays on one table, serialised as page content is, carrying no markup.

What v5 offers for the same placements: `TablesRenderHook::TOOLBAR_START`, `TOOLBAR_END`, `TOOLBAR_BEFORE`, `TOOLBAR_AFTER`, `HEADER_BEFORE`, `HEADER_AFTER`, `CONTENT_BEFORE` and `CONTENT_AFTER`, and `Table::header()` taking a view: placement by markup through the render-hook registry.

## The round plan

Two rounds. Round one batches the four decisions that depend on nothing unanswered: D1, D3, D4 and D5. Round two asks D2, which places a filter in a region and so depends on D1's region model; a D1 refusal reshapes D2's options, and round two restates them against the verdict.

## Round one

### D1. Named regions inside a table for host nodes

Should a table accept nodes of the host's own in named regions (`toolbarStart`, `toolbarEnd`, `aboveContent`, `belowContent`, `footer`), serialised like page content?

- **A. Build the five regions as node arrays on the table** (S to M, additive, not BREAKING). Covers the trial consumer's Export and Broadcast (`toolbarEnd`), a shortcuts bar (`aboveContent`) and footers; each region is a list of ordinary nodes, so an Action, a Custom node or a Text is placed without markup. Trade-off: five new places a table draws nodes from, each a renderer region and a wire prop to keep in step.
- **B. Build only `toolbarEnd`** (S). The trial consumer's one concrete need, the smallest surface. Trade-off: the next consumer asks for the next region, one at a time.
- **C. Refuse, and place host nodes beside the table in the page content** (nothing). Keeps the table closed, as the render-hook refusal does. Trade-off: the trial consumer's search row cannot carry its Export and Broadcast, which sit inside it.

Recommendation: **A.** The parity row's refusal ground (a global markup registry) does not apply to typed node arrays, and the trial consumer needs three of the five today.

### D3. Server-persisted column visibility and order, opt in

Should a table be able to keep a reader's column visibility and order on the server?

- **A. `persistColumnsUsing(Closure $load, Closure $save)`, a pair of host closures** (S). The renderer posts the manager's state to a route the page registers and reads the initial state from the load closure; the host owns storage (the trial consumer's own settings service). Trade-off: a write endpoint per table, and ADR-0025's browser default stays the default.
- **B. A per-reader default saved view** (S to M). Reuses `SavedView::columns()`: the reader's last column state becomes their default view. Trade-off: couples column state to the saved views feature, which the trial consumer has separately.
- **C. Keep the refusal.** Trade-off: the trial consumer's readers lose the server-kept column settings they have today.

Recommendation: **A.** ADR-0025 refused for want of a consumer, and the trial consumer is one; closures keep storage the host's. ADR-0025 is amended only once this is elected.

### D4. Saved-view shortcuts

Should a saved view be drawable as a shortcut in a bar, as the trial consumer's shortcuts bar draws them?

- **A. A `shortcut()` flag on `SavedView`, drawn as a bar of links above the content** (S). Trade-off: one more saved view surface to style and test.
- **B. Host links in a Custom node** (nothing in Oriel; S in the host, after D1 A or B for placement). Trade-off: the host rebuilds the view URLs Oriel already knows.
- **C. Refuse.** Trade-off: the trial consumer's bar is lost.

Recommendation: **A.**

### D5. Attributes on the table's chrome

Should the table, its toolbar and its pagination take an attribute bag for host CSS hooks, as the record link does?

- **A. Build three bags under ADR-0085's rules** (XS). Trade-off: three more RAW bag surfaces in the security audit's outbound table.
- **B. Refuse; hosts key on the existing `data-slot` attributes.** Trade-off: a host styling one table among several has nothing to tell them apart by.

Recommendation: **A.**

## Round one verdicts (2026-10-26)

The maintainer elected every recommendation:

- **D1: A.** Five named regions on a table (`toolbarStart`, `toolbarEnd`, `aboveContent`, `belowContent`, `footer`), each a node array serialised as page content is. Additive.
- **D3: A.** `persistColumnsUsing(Closure $load, Closure $save)`, opt in, with storage left to the host. ADR-0025 is amended when this is built.
- **D4: A.** A `shortcut()` flag on `SavedView`, drawn as a bar of links above the content.
- **D5: A.** Attribute bags on the table, its toolbar and its pagination, under ADR-0085's rules.

No sub-question was left open.

## Round two

### D2. A filter drawn outside the table node, bound to its filter state

Should a filter be drawable in a region outside the table node (the trial consumer draws its state choice beside the H1), still applying through the table?

- **A. `placement()` on a filter, naming a page-level region** (M, after D1). The filter's control is drawn there and writes the table's filter state. Trade-off: the first table state written from outside the table node, so the renderer needs a shared state channel between a page region and a table.
- **B. A Custom node writing the filter's query-string namespace** (nothing in Oriel; S in the host). The query format is documented (`?filter[key][value]=`). Trade-off: the host depends on the wire's query format, and a deferred Apply is bypassed.
- **C. Refuse, and keep filters inside the table, `AboveContent` being the nearest shape.** Trade-off: the trial consumer's state choice stays a navigation link (which, as app context rather than a filter, it already is on the Oriel page).

Recommendation: **A** after D1. If D1 is refused, this round restates B and C only.

**Restated after round one (2026-10-26).** D1 A gives a table five regions of its own, so a filter can now leave the filter panel without leaving the table node. The options become:

- **A. `placement()` naming a page-level region, outside the table node** (M). The filter's control sits anywhere on the page and writes the table's filter state. Trade-off: the first table state written from outside the table node, so the renderer needs a state channel between a page region and a table.
- **B. `placement()` naming one of the table's own D1 regions** (S). For example, a filter drawn in `toolbarStart` or `aboveContent`, inside the table node, so it shares the table's state and its deferred Apply with no new channel. Trade-off: a filter cannot sit beside the page heading, outside the table's box.
- **C. Refuse.** Filters stay in the filter layouts, and D1's regions take host nodes only. Trade-off: a filter bar in the toolbar has to be rebuilt as a host node writing the query string.

Recommendation, revised from A to **B**. The one placement the trial consumer needs outside the table, its state choice beside the H1, is app context rather than a filter. The Oriel page already draws it as a link selector in the page content, so no filter has to leave the table node. B covers placing a filter in the toolbar, which round one's regions now make the common case, at S with no cross-node state.

## Round two verdict (2026-10-26)

- **D2: B.** A filter's `placement()` names one of the table's own D1 regions. The filter is drawn inside the table node, shares the table's filter state and deferred Apply, and needs no state channel from outside the table. A page-level placement (A) is not built. If a consumer later needs a filter outside the table's box, A is the shape to revisit.

The checkpoint is closed. The elected build is sized at about M overall: D1 S to M, D2 S after D1, D3 S, D4 S, D5 XS. D1 comes first, since D2 and D4's bar both draw into its regions.

## Consequences

Electing D1 A amends the parity row "Table content render hooks" with the distinction above and adds a row per region family; electing D3 A amends ADR-0025; electing D5 A adds three rows to `docs/security-audit.md`'s outbound sinks. A verdict leaving a sub-question open is restated once in the next round, then defaulted to the recommendation and recorded here.

## Amendment (2026-10-26): the build

All five elected decisions are built in the core, the renderer and the playground, on `main` in each, unpushed.

**v5 re-verified first.** A sparse clone of `filamentphp/filament` at `5.x` (`b9bd79c`, 2026-10-26) places `TOOLBAR_START` first inside `.fi-ta-header-toolbar`, ahead of the reorder trigger and the toolbar actions; `TOOLBAR_END` last inside it, after the search, filter and column manager group; `CONTENT_BEFORE` after the filter indicators and before the content; `CONTENT_AFTER` after the content and before the pagination. v5 has no hook after the pagination. v5's table root takes `extraAttributes()` through its base concern, and there is no toolbar or pagination setter, so `extraToolbarAttributes()` and `extraPaginationAttributes()` are Oriel extensions. The record above holds.

**D1.** `HasContentRegions` gives `Table` `toolbarStart()`, `toolbarEnd()`, `aboveContent()`, `belowContent()` and `footer()`. Each is a named slot under the `TableRegion` enum's kebab-case value, because the protocol already carries named regions as `slots` on any node, so no wire key was invented and a slot serializes exactly as page content does, a hidden node dropping out and a withheld table keeping its slots. A bulk action is refused in a region with the header's own guard, now naming the region. `actionSearchChildren()` includes the regions, so an action in one is found by the page's reactive search, and the options walk recurses into a table's regions. The renderer receives slots as Vue slots: `OrielTable.vue` gains its first `<slot>` elements, the toolbar its `start` slot ahead of the bulk menu and its `end` slot at the tail of the trailing group, so it stays at the end edge when the row wraps; `above-content` sits after the toolbar, chips and selection banner, `below-content` between the records and the pagination, and `footer` last of all. The toolbar and the pagination bar gained `data-slot` names (`table-toolbar`, `table-pagination`).

**D2.** `BaseFilter::placement(TableRegion|string|Closure|null)` travels as `placement` on the filter's wire. The renderer splits the panel's filters from the placed ones: the layout, its trigger and the trigger's badge take only the unplaced, and a table whose every filter is placed draws no trigger. A region with placed filters draws them through the shared filter form in an inline mode, one row with its own Apply over the same pending buffer, so one Apply applies every staged filter, and live filters navigate per change. The pending buffer is now seeded per filter set: the layout's on becoming visible, the placed ones whenever the applied state arrives. **A composition fix after the first screenshot review:** a visible label above an inline control made the toolbar row tall and set the badge and the search out of line, so in inline mode the label is visually hidden and the empty option carries the filter's name, and the inline Apply is full height.

**D3.** `persistColumnsUsing(Closure $load, Closure $save)` sits in `HasColumnManager`; both closures receive `$viewer` and `$request`, and `$save` receives `$columns`. Storage needed an endpoint and the decision named it page-registered, so `Page::route()` registers a fourth route, `POST {uri}/_oriel/columns/{orielTable}/{orielRegion?}` to `Page::persistColumns()`, and `PageRoutes` forwards every registrar call to all four. `Resource::routes()` registers the same endpoint for the list page. The page names the url on every visible persisting table of each scope as it renders, refuses two persisting tables one id in a scope, and a persisting table on a page whose endpoint is not routed throws as it serializes. The posted state and the loaded state both pass `boundColumnState()`, the saved views' bound, and a stored order that splits a group gives way to the declared layout on load rather than failing the page. A table with no manager refuses the call. The wire is `columnManager.persist: {url, state?}`. The renderer's `useColumnManager` takes a host store in place of `localStorage`: it hydrates from `state`, tells the host only of a state it does not already hold, once per task (so a reset's two writes post once and hydration posts nothing), and `lib/columnPersistence.ts` posts through the non-visit seam one request at a time, latest state winning. A failure toasts `columnsSaveFailed`, or the session expiry string. The browser stays the default. **CSRF, rule 6:** neither Pest layer can prove it, so it was verified live on the playground under Laravel 13.34.0: no token 419, a forged token 419, the real one 204, and the state read back on the next visit. The probe added one row to the playground's sessions table.

**D4.** `SavedView::shortcut()` travels as `shortcut: true` on the view, with a `savedViewShortcuts` string for the bar's name only when a view is one. The renderer draws a `<nav>` of real links above the above-content region, each `href` the address `applyView()` visits (the table's owned parameters dropped, `view` set, through the namespace), a plain click applying through the state visit and a modified click left to the browser. The applied view is `aria-current`, filled and ringed; the bar hides in reorder mode as the picker does.

**D5.** `HasChromeAttributes` adds `extraAttributes()`, `extraToolbarAttributes()` and `extraPaginationAttributes()` under ADR-0085's rules: RAW, the author's key wins, `class` concatenates, a record-reading closure refused, and a pagination bag on an unpaginated table refused as inert. Each is bound last on its element. The surface pin in `tests/ExtraAttributesTest.php` gained the three, and `docs/security-audit.md` gained three outbound sink rows and one inbound seam row (the column endpoint).

**Fixtures.** Five new: `table-regions`, `table-filter-regions`, `table-column-persistence`, `table-saved-view-shortcuts`, `table-chrome-bags`, each with its parity builder and a renderer rendering check.

**Verification.** Playground `/oriel-table-regions` demos all five, with six browser tests asserting painted geometry for the regions (at 1280 and at 390) and the requests for the shortcut, the placed filter's Apply and the column save. A three-hunk mutation against committed work (the end region moved to the start, the host store dropped, the shortcut click's apply removed), with both bundles rebuilt, turned exactly the four tests it targeted red, and the restore turned them green.

**Parity.** "Table content render hooks" moves from rejected to full: its ground, a global string-keyed markup registry, does not apply to typed node lists on one table, which stays the refusal for the registry itself. New rows: "Table toolbar render hooks" (full), "Table footer region" (oriel-only), "Filter placement in a table region" (oriel-only). The column manager, toggleable, session persistence, saved views and attribute bag rows are restated. The inventory is 269 rows. ADR-0025 is amended for D3.

**An independent review before the report** (four read-only reviewers over the three diffs) found six things, fixed in the same session: the resource columns route lacked the optional region segment the page names for a table in a region, so a resource page's region table would have posted to a 404 (fixed, and a region round trip now tested on a page); the placed filters' buffer was reseeded on every new filters array, so a poll could overwrite a staged value (now keyed on the applied values, red first); the phone-width browser test never proved the row wrapped, the staged-filter test asserted a negative with no settled signal or request check, and the persistence test's storage check could fail on an unrelated key (all three tightened); and three doc sentences overstated (corrected). A sixth: a shortcut's `href` was read from `window.location` at render, so a server render (the playground's Inertia config enables SSR) would have drawn an address the client disagrees with; the link now takes its address once mounted, and a server render test pins it.

**Not built, as elected.** A filter outside its table's box (D2 A). v5's `TOOLBAR_BEFORE`, `TOOLBAR_AFTER`, `HEADER_BEFORE` and `HEADER_AFTER` were not part of the checkpoint and have no row.

**The endpoint half of the CSRF proof is now pinned (2026-10-27).** The build's "neither Pest layer can prove it" overstated: the endpoint's requirement is provable in Pest by rebinding the middleware the installed framework's web group runs, as four other endpoints already were. `tests/ColumnPersistenceTest.php` re-enables `PreventRequestForgery` on Laravel 13 or `ValidateCsrfToken` on Laravel 12 for a page routed in the `web` group: no token answers 419 and saves nothing, the token the renderer sends answers 204 and saves. It was shown red with the rebinding removed (204 where 419 was asserted), and on a Laravel 12.70.1 install it passed with the pair and failed with a Laravel 13 only binding, which is inert there. Only the renderer's compliance, that it sends the token, stays live-verified.

**The columns endpoint answers with Laravel's own response (2026-10-27).** Applied on the trial consumer, the save failed with a 500: a response middleware in the trial consumer calls `header()` on every response, and `Page::persistColumns()` returned a bare Symfony `Response`, which has no such method. It now returns `response()->noContent()`, still a 204, and `tests/ColumnPersistenceTest.php` routes the page behind a middleware that sets a header (red before the change). A host middleware written that way would also fail on Laravel's own file downloads, so it stays the host's to harden; Oriel's JSON endpoints already answered with Laravel's classes.

## Amended by ADR-0179 (2026-12-10)

The parity row's ground, "a global, string-keyed markup registry" (`docs/adr/0150-table-regions-and-placement.md:24`), and the build amendment's line that the distinction "stays the refusal for the registry itself" are superseded for the registry. The refusal was of markup, and a registry whose hooks return typed nodes carries none. `OrielView::registerRenderHook()` now accepts `TablesRenderHook::ContentBefore`, `ContentAfter`, `ToolbarStart` and `ToolbarEnd`, which append to the regions this record built. `TOOLBAR_BEFORE`, `TOOLBAR_AFTER`, `HEADER_BEFORE` and `HEADER_AFTER` still have no region and wait on the renderer. The decisions and the build above stay as written.
