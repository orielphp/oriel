# ADR-0157: List tabs

Date: 2026-11-26
Status: accepted and built (2026-11-26). Decided by the maintainer on 2026-11-26 (build list tabs with Filament's names, the active tab on the table and in the URL, the lazy badge authorized as the list), the rest defaulted to the option closest to Filament v5 and listed under "Defaulted".

## Context

The showcase rebuilds the Filament demo, whose four list pages (Orders, Employees, Leave Requests, Expenses) open on a strip of tabs: `null => Tab::make('All')` and one tab per status, each with `->query()` narrowing the table, a count `->badge()`, a `->badgeColor()` and `->lazyLoadedBadge()` (demo `app/Filament/Resources/Shop/Orders/Pages/ListOrders.php`, branch 5.x). Oriel had refused both halves: ADR-0032 refused `deferBadge()` for want of a non navigating server call and called `Tab::query()` "a different feature", and ADR-0125 parked "preset query tabs" and the manager tab's deferred badge. Both grounds are gone: the non navigating GET exists (the options and columns endpoints, the renderer's `getJson`), and tables already carry scopes (`modifyQueryUsing()`). The maintainer decided on 2026-11-26 to build it.

The research is `oriel-showcase-groundwork/design-1-list-tabs.md` with the tabs corrections in `design-5-synthesis.md`. The v5 facts below were re-read on 2026-11-26 at Filament's `5.x` branch (the demo requires `^5.12`).

## Where v5 does the work

- The page. `ListRecords` uses `HasTabs` and binds `#[Url(as: 'tab')] public ?string $activeTab` (`packages/panels/src/Resources/Pages/ListRecords.php`). `mount()` calls `loadDefaultActiveTab()`, which keeps a filled URL value and otherwise takes `getDefaultActiveTab()`, the first array key (`packages/panels/src/Resources/Concerns/HasTabs.php`). Labels default from the key (`generateTabLabel()`: `_` and `-` to spaces, first letter upper).
- The query. The page hands the table `modifyQueryUsing($this->modifyQueryWithActiveTab(...))`. A blank active tab applies nothing; a key no tab declares applies nothing (so `?tab=bogus` lists everything and marks nothing); while resolving one record a tab with `excludeQueryWhenResolvingRecord()` applies nothing. Because it is a table scope, every table read narrows: rows, counts, summaries, select all, export, record resolution.
- Changing tab. `updatedActiveTab()` resets the page and the column manager; it leaves search and filters alone, so the tab composes with them, and it does not deselect.
- The strip. `getTabsContentComponent()` is a schema `Tabs` labelled `list-records.tabs.label` ("Filter records"), `tabPanels(false)`, `contained(false)`, drawn before the table. Without panels the container is `role="group"` and each item a `<button>` with `aria-pressed` (`packages/schemas/src/Components/Tabs.php`, v5.12 and later; v5.9 drew a tablist with no panels).
- The badge. `Tab` has `badge()`, `badgeColor()`, `badgeIcon()`, `badgeIconPosition()`, `badgeTooltip()`, `icon()`, `iconPosition()`, `query()` (an alias of `modifyQueryUsing()`), `excludeQueryWhenResolvingRecord()` and `lazyLoadedBadge()`, with `deferBadge()` kept as a `@deprecated` alias (`packages/schemas/src/Components/Tabs/Tab.php`). An eager badge is evaluated on every render. A lazy one draws a placeholder and is asked once per page load by `x-intersect.once`, through one renderless call, `getLazyLoadedTabBadges()`, which evaluates only the lazy badges. The badge closure receives no query: the demo counts against the model (`Order::query()->where(...)->count()`), so its counts ignore the table's own scopes, search and filters.

## Oriel's seam

A page is stateless per request and has no property to bind; the table owns request state (`tableState()`, the one place it is read) and is the single definition every endpoint rebuilds (`Resource::getTable()`: the list, bulk routes, export, import, options, record lookups). A tab declared only on the page would be invisible to every endpoint but the page's own GET, so "select all matching, then delete" on a Cancelled tab would delete every order. So the seam is the table, with `ListRecords::getTabs()` as v5's authoring surface feeding it through `Resource::getTable()`. The lazy badge is a value fetch, and the seam that owns value fetches is the page's GET endpoint family.

## Decision

**API.** v5's names on Oriel's existing `Tab` (one class, as v5):

- `Tab::query(?Closure)` and `Tab::modifyQueryUsing(?Closure)`, given `query`, narrowing it in place; what it adds to the where clause is grouped (`GroupedScope`), so an `orWhere` cannot widen the table, and a closure returning another builder is refused, as a table scope is.
- `Tab::excludeQueryWhenResolvingRecord(bool|Closure = true)`.
- `Tab::lazyLoadedBadge(bool|Closure = true)` and `Tab::deferBadge()` as its deprecated alias (v5 keeps both; offered as the maintainer asked).
- `Tab::badgeColor(string|Closure)` (a closure is new; `'primary'` is still omitted). `badge()`, `badgeIcon()`, `icon()`, `iconPosition()` unchanged.
- `Table::tabs(array<string|int, Tab>)` and `Table::defaultTab(string|int|null)`, `Table::getTabs()`. Oriel names: v5 has no table level member.
- `ListRecords::getTabs(): array` and `ListRecords::getDefaultActiveTab(): string|int|null` (v5 names and defaults). `Resource::getTable()` instantiates the resource's index page and hands both to the table.

**State.** `tab` joins the table's logical parameters, namespaced under a query string identifier (`orders[tab]`). A null key is PHP's empty string, the unscoped tab; the renderer writes `tab=` for it, which Laravel reads as null and the table as the empty key, so the unscoped tab stays reachable when the default is another. No parameter means the default tab. A key no tab declares narrows nothing and marks nothing, as v5.

**Query placement.** `tabbedQuery()` is the scoped query with the request's tab applied, and every read that carries the request starts there: `searchedAndFilteredQuery()` (rows, summaries, groups, matching keys, `filteredQuery()`, `findRecord()`, reorder validation, survival of a selection within filters), `selectedQuery()` and `selectableKeys()` (so a selection is held to the tab even under `deselectAllRecordsWhenFiltered(false)`), and both export paths. `getQuery()` stays tab free, so `Resource::recordRouteBindingQuery()` is unchanged and an edit URL carrying no `?tab=` still opens a record outside the default tab. `findRecord()` passes `isResolvingRecord`, so `excludeQueryWhenResolvingRecord()` works for row actions.

**Badges.** An eager badge is evaluated at serialization; a lazy one is not, and its place is marked. Every badge closure receives `query`: the table's scoped query (its `modifyQueryUsing()` scopes, a nested resource's parent scope) with that tab's scope applied, and none of the reader's search or filters, so `->badge(fn (Builder $query) => $query->count())` respects the resource's scopes. The demo's `fn (): int => Order::query()->count()` ports unchanged and counts as it does in v5. N tabs cost N counts, eager on every render, lazy once per page load.

**The endpoint.** `Page::route()` registers a fifth route, `GET {uri}/_oriel/tab-badges/{orielTable}/{orielRegion?}` to `Page::tabBadges()`, and `Resource::routes()` registers the same for the list page inside `AuthorizeResourceAccess`. The page names the url on every visible table with a lazy badge, per scope, as it names the columns endpoint (two such tables one id in one scope are refused); a table with a lazy badge where no endpoint is routed (a relation manager's table, a create, edit or view page) refuses to serialize. The endpoint asks `canAccess()` and the page's `authorizeAccess()`, finds the table by id in the content or a region, and answers `{key: {label, color?, icon?}}` for the lazy badges only; an unknown table or region, a hidden one, or one with no lazy badge is a 404. On a resource it asks `viewAny` through the list's middleware, so a reader refused the list is refused the counts. This settles ADR-0155's question for this endpoint only.

**Saved views (amends ADR-0069).** `tab` joins `SavedView::CAPTURED_PARAMETERS` and `HasSavedViews::STATE_PARAMETERS`. A capture stores the resolved active tab on a table with tabs; applying a view drops the reader's `tab` with the other owned parameters and the view restores its own; a stored key no longer declared reports drift under the family `tab`. The family's label travels only on a table with tabs, so no existing fixture changes.

**The collision.** A table without a query string identifier reads the bare `tab`, which `Tabs::persistTabInQueryString()` also writes by default. A page refuses at render (on the serialized envelope) when a tabbed table without an identifier and a Tabs layout persisting under `tab` meet; the message names both fixes (an identifier, or another key).

**Other tables.** A table on any page gets the whole feature through `tabs()`: a `query()` table on a plain `Page`, and a relation manager's table through its `table()`, its state namespaced by the manager's identifier. A `records()` closure receives `$activeTab` as a ninth named argument (v5 reaches it through `$livewire`), and a tab `query()` there is refused; a `records()` array, which reads no request state, refuses `tabs()`. Lazy badges need a page endpoint, so a relation manager's table cannot have one yet.

**Refusals (inert controls).** On a layout tab inside `Tabs`: `query()`, `excludeQueryWhenResolvingRecord()` and `lazyLoadedBadge()`. On a table's tab: `schema()`. A `query()` on the empty key (v5 never applies it). A `defaultTab()` naming no tab. An empty key tab with no label.

## Strip semantics

A labelled `<nav>` ("Filter records", v5's string) of links, the active one `aria-current="true"`, each link's `href` the current address with `tab` set and the page dropped. A plain click is the table's state visit (`navigate({tab, page: null})`, an Inertia partial with `preserveState` and `preserveScroll`), v5's `resetPage()`; a modified click is left to the browser. Keyboard behaviour is the browser's: each link is in the tab order, Enter follows it. No roving tabindex and no arrow keys.

Why links: a tab here is a table state the URL already holds, it owns no panel, and a link gives a shareable address and a new tab on a modified click. The vendored tabs primitive (reka) is a tablist with panels; without panels it repeats v5.9's ARIA defect, and making it panel-less would need a vendored edit, so it was not used. v5.12's own answer, a `role="group"` of `aria-pressed` buttons, agrees that a tablist is wrong; a link also carries the address. The same choice as ADR-0150's saved view shortcuts, which this strip matches in look.

The lazy badge's placeholder is an `aria-hidden` spinner inside the link, and no live region announces the counts (several arriving together would chatter); the link's accessible name gains the count when it lands. The renderer asks once on mount, not on intersection (v5 waits for the strip to enter the viewport; the strip is the first thing in the table, so the two coincide on a list page). A failed request drops the placeholder and warns in development.

## Wire (protocol 1, additive)

A table node may carry `tabs`, a list of `{key, label, icon?, iconPosition?, badge?, badgeLazy?, active?}`, `badge` being `{label, color?, icon?}`; `tabBadgesUrl` when a badge is lazy; translations `tabsLabel`, and `savedViewFamilyTab` beside saved views on a table with tabs. Emitted before the header props, v5's DOM order. Nothing new on a table without tabs. The protocol number does not change: props are open and a renderer ignores what it does not read, so an older renderer draws the narrowed rows with no strip. `_oriel/tab-badges` joins the reserved names (`docs/advanced/wire-protocol.mdx`). Fixture `fixtures/nodes/table-tabs.json`, built by `BuilderParityTest` and rendered by the renderer's fixture test.

## Divergences from v5

- The tab is table state read from the request, not a page property: every endpoint that rebuilds the table sees it, and `getQuery()` (record route binding) never does. v5 binds records through the resource's Eloquent query, not the table, so its binding is tab free too.
- Badge closures receive `query`, the scoped query with the tab applied (an Oriel extension; v5 injects nothing tab related).
- Changing tab clears the selection, as a filter change does; v5 keeps it. Kept, a selection in "all" mode would be re-resolved by the server against the new tab.
- The strip is a nav of links (above).
- The lazy badges are asked on mount rather than on intersection.
- Not built, named under gaps: `badgeTooltip()` and `badgeIconPosition()` (the existing `Tab` has neither, on layout tabs either), the column manager reset on a tab change (v5 re-applies column defaults, which may depend on the tab), `RelationManager::getTabs()` (v5's entry point on a manager; a manager's `table()` can call `tabs()`), and lazy badges on a relation manager's table (no page endpoint).

## Defaulted

Each to the option closest to v5, recorded for the maintainer:

1. An unknown key narrows nothing and marks no tab (v5), rather than falling back to the default.
2. Counts receive the scoped query without the reader's search and filters (v5's counts ignore both).
3. Lazy badges are fetched once per page load and go stale after a write (v5).
4. `deferBadge()` ships as a deprecated alias (v5 ships it; the maintainer asked for both names).
5. Tabs on a `records()` closure: `$activeTab` injected, `query()` refused; on a `records()` array: refused.
6. The selection clears on a tab change (above).

## What it amends

- ADR-0032: the refusals of `deferBadge()` and `Tab::query()` are superseded (amendment there).
- ADR-0069: `tab` joins the captured and state parameters (amendment there).
- ADR-0125: the two PARK rows (manager tab deferred badge, preset query tabs) are partly built (amendment there).
- ADR-0155: the tab badges route is a list route asked `viewAny` (amendment there).
- ADR-0137: row 30's preset query tabs are reachable through a manager table's `tabs()` (amendment there).
- Parity: the Tabs row and its note, a new "List page tabs" row, the RelationManagers row.

## Tests

- Core `tests/ListTabsTest.php` (28 tests): the tab scopes rows; the default tab (first key, a narrowing first key, `defaultTab()`, the empty value); labels and the active mark; an unknown key; tab with search, filter, sort and pagination together; summaries; the identifier; select all matching then a bulk delete on the Cancelled tab deletes only cancelled orders; an explicit selection and a kept selection held to the tab; `matchingKeys()` and `filteredQuery()`; `findRecord()` with and without `excludeQueryWhenResolvingRecord()`; record binding opens a record outside the default tab; reorder validation; a `records()` closure's `$activeTab`; eager badge value and colour with one count query and none for the lazy ones; the lazy endpoint's answer (two counts, inside the resource scope); its `viewAny` refusal as the list's; its 404s; a plain page's endpoint; a lazy badge with no endpoint refused; saved view capture, restore and drift; the collision refusal with two positive controls; canonical minimisation; the refusals. `tests/ExportTest.php`: the export and the export of a selection inside the tab. `tests/ListPageViewAnyTest.php`: the new route is placed and answers 403 to a refused reader. Mutation checked: dropping the tab from the selection paths turns the bulk delete test red; never applying the tab turns twelve tab tests and the export test red.
- Renderer `tests/table-tabs.test.ts` (12 tests): the strip drawn from the tree in order with its label, badges and icon, the active one current; hrefs with the page dropped, other parameters kept, the empty key written, the identifier applied; a plain click's visit URL and options; a modified click left alone; links in the tab order with no roving tabindex or role; nothing drawn without tabs; no address in a server render; the lazy badge's one real GET (XHR stub), its placeholder, its drawn answer and no refetch on a later render; no request without a lazy badge; a failed request; the selection cleared on a tab change. `tests/fixture-rendering.test.ts` renders the fixture; `tests/table-saved-view-shortcuts.test.ts` now keeps a foreign parameter other than `tab`, which applying a view drops. Mutation checked: removing the tab from the selection signature and keeping the page on a tab change each turn their test red.

## Owed to the next round (rule 3, a playground page)

On the Orders resource of the showcase, once it declares `getTabs()`:

- Geometry: the strip sits above the table box (its bottom above the toolbar's top) at 1280 wide, and wraps with no horizontal page scroll at 390.
- Keyboard and focus: Tab reaches each link in order, Enter on one loads that tab, and focus is visible on it.
- Rule 9: a click's real request carries `tab` and no `page`, as an Inertia partial; the badge GET is sent once to `_oriel/tab-badges/<table>`.
- In flight: the placeholder is drawn while the badge GET is held (rule 12, a patched `XMLHttpRequest.prototype.send`), and an axe scan of that state.
- Axe scans of the drawn strip, light and dark.
- End to end: select all matching on the Cancelled tab, bulk delete, and only cancelled orders go.
- Screenshot diff review, light and dark, of the Orders list with the strip, with a shot added for it.

## Amendment (2026-11-26, verification)

The verifier found three defects and fixed each red first. The tab badges endpoint evaluated a hidden tab's lazy badge, so its count reached a reader who cannot see the tab; it now skips hidden tabs, as v5's `getLazyLoadedTabBadges()` reads only visible components. A `badgeColor()` or `badgeIcon()` closure now receives `badge`, the evaluated label, as v5's `getBadgeColor($badge)`; it failed with an unresolvable parameter before. The renderer's reorder claim did not carry the page's query string, so `validateReorder()` resolved the default tab and refused a reorder on any other narrowing tab (and under any filter, which the reordering docs already said was sent); it now goes through `withPageQuery()` as a bulk action does. A named `tab` that is hidden still narrows, as v5's `modifyQueryWithActiveTab()` reads every declared tab, and an array `tab` reads as a key no tab declares.


## Amendment (2026-11-26): a tab badge keeps its contrast

The danger badge is the vendored badge's destructive variant, a 10 percent (light) or 20 percent (dark) tint of the destructive colour under destructive text, so whatever is behind it shows through. On the current tab, and on a hovered one, that is the strip's muted fill, and the Orders "Cancelled" badge measured 4.02 to 1 in dark mode. The strip now seats every badge on the page background (`data-slot="table-tab-badge"`), and the renderer's light `--destructive` token is darkened to `oklch(0.5 0.22 27)`, since its text on its own tint was 3.99 to 1 on any background. `tests/table-tab-badge-contrast.test.ts` computes each badge colour's ratio in both modes from `styles/tokens.css` and the vendored badge classes, alpha blended as the browser paints. The same computation over the playground's tokens gives the measured 4.02 over the old muted backdrop, and 5.73 (dark) and 5.3 (light) over the background; a host's own tokens are the host's to check. The browser assertion owed is the axe scan of the Orders list with the Cancelled tab current, in dark mode.
