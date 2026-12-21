# ADR-0179: Typed render hooks

Date: 2026-12-10
Status: accepted and built (2026-12-10), on the maintainer's instruction to reopen the render hook refusal as typed hooks. Additive: one registry class, two enums and nine composition points in existing page and table code. The refusal of markup stays.

## Context

v5's `FilamentView::registerRenderHook(PanelsRenderHook::PAGE_START, fn (): string => ..., scopes: SomePage::class)` is a global registry of closures that return markup at named points of the panel. A plugin uses it to add content to pages it does not own. Oriel refused it in the parity rows and in ADR-0100 and ADR-0150, on the ground that it injects markup through a string keyed registry, and the doctrine is that markup on the wire is generated or sanitized, never passed through.

That ground refuses the return type, not the registry. A package still had no way to place anything on a page it does not own, which is the main thing a plugin author lacks. ADR-0150 already drew a distinction: typed node lists on one table carry no markup. This record applies it to the registry: a hook returns Oriel nodes (`Component` instances), never a string.

The hook list is v5.11.4's, read from the Filament documentation through Context7 on 2026-12-10 (`docs/09-advanced/01-render-hooks.md`): `PanelsRenderHook` and `TablesRenderHook`. Hook classes beyond those two (for example the widgets', which ADR-0059 notes) were not read.

## Decision

1. **The entry point is `Oriel\Oriel\Support\OrielView::registerRenderHook(PanelsRenderHook|TablesRenderHook $name, Closure $hook, string|array|null $scopes = null)`**, v5's `FilamentView::registerRenderHook()` under Oriel's naming. `OrielView::flushRenderHooks()` clears the current lifecycle's registrations, for tests.
2. **Hook names are two enums**, `Oriel\Oriel\Support\PanelsRenderHook` and `TablesRenderHook`, with a case per v5 constant Oriel serves from the server, in PascalCase (`PAGE_HEADER_ACTIONS_AFTER` is `PageHeaderActionsAfter`). A point the renderer would have to serve has no case yet, so a typo or an unbuilt hook fails at the call, not silently.
3. **A closure returns a `Component`, a list of them, or `null`.** Anything else, a string included, throws a `RuntimeException` that names the rule when the hook resolves. The closure receives `$page`, and `$table` on a table hook and `$record` on a record page, by name or by class. A closure that declares a name it is not given, with no default and no nullable type, throws.
4. **Scopes are classes.** A hook runs on a page that is an instance of one of its scopes, or whose resource is one of them (`Page::renderHookResource()`, the route's resource on a resource page). A table hook's scope is the page that draws the table, since a table has no class. A scope that is not a class throws at registration.
5. **Registration order is draw order**, hooks of one point first by registration. A page hook's nodes are placed where the point names. A table hook's nodes follow the nodes the author set on that region.
6. **The registry is `ComponentConfiguration`'s pattern.** A singleton collects what service providers register while the application boots. A scoped clone, resolved by `booted()`, serves every later lifecycle, so a registration made during a request, an Octane request or a job ends with it and the boot-time ones carry on. A package registers in a service provider's `boot()`.
7. **Composition is on the server.** `Page::composedContent()` is `content()` between the start and end hooks, and every walk that read `content()` now reads it, so a hooked action is routed and called as an author's own: the call route, the options and table endpoints, the modal scope and the form scope. `InteractsWithHeader` composes the heading, actions, header widget and footer widget points, `ListRecords` and `ManageRelatedRecords` the table points around their table, and `Page::withTableHooks()` fills each table's regions (`HasContentRegions::hookRegion()`), once per table (`claimRenderHooks()`), for the page's content and for a declared region's nodes. The wire is unchanged: hooked nodes are ordinary nodes, a hook region is an ordinary slot, so the renderer needs no change and no protocol key is added.
8. **The guards are the author's guards.** A bulk action in a table region is refused by the region's own check. A hidden hooked node is dropped as any node is. A hooked action's call is refused for a hidden action (404) and an unauthorized one (403) by the call route.
9. **A hook costs nothing when none is registered.** `hooked()` resolves an empty list, the header builds the same tree (a heading group of one is the bare heading), and `withTableHooks()` returns before it walks a table when no table hook exists. Every fixture and `tests/BuilderParityTest.php` pass unedited.

## What each v5 hook became

Built (24):

| v5 hook | Case | Draws |
| --- | --- | --- |
| `PAGE_START`, `PAGE_END` | `PageStart`, `PageEnd` | First and last in the page's root, around the header and the body |
| `SIMPLE_PAGE_START`, `SIMPLE_PAGE_END` | `SimplePageStart`, `SimplePageEnd` | The same on a simple page, instead of `PageStart` and `PageEnd` |
| `PAGE_HEADER_HEADING_BEFORE`, `PAGE_HEADER_HEADING_AFTER` | `PageHeaderHeading*` | Around the heading, in its group, the after hook above the subheading |
| `PAGE_HEADER_ACTIONS_BEFORE`, `PAGE_HEADER_ACTIONS_AFTER` | `PageHeaderActions*` | In the actions row, before and after the page's own actions |
| `PAGE_HEADER_WIDGETS_BEFORE`, `_AFTER`, `_START`, `_END` | `PageHeaderWidgets*` | Siblings of the band (before, after) and its first and last cells (start, end) |
| `PAGE_FOOTER_WIDGETS_BEFORE`, `_AFTER`, `_START`, `_END` | `PageFooterWidgets*` | The same around the footer band |
| `RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE`, `_AFTER` | `ResourcePagesListRecordsTable*` | Siblings of the list page's table |
| `RESOURCE_PAGES_MANAGE_RELATED_RECORDS_TABLE_BEFORE`, `_AFTER` | `ResourcePagesManageRelatedRecordsTable*` | Siblings of the related records page's table |
| `TablesRenderHook::CONTENT_BEFORE`, `CONTENT_AFTER` | `ContentBefore`, `ContentAfter` | The table's `above-content` and `below-content` regions |
| `TablesRenderHook::TOOLBAR_START`, `TOOLBAR_END` | `ToolbarStart`, `ToolbarEnd` | The table's `toolbar-start` and `toolbar-end` regions |

The header and widget hooks draw on a page whose `content()` returns `withHeader()`, as the resource pages and the dashboard do. A widget band's start and end hooks draw even when the page declares no widgets, so a package can add the first one. The actions hooks hand an action the page's record and defaults as the page does its own header actions.

Needs the renderer, not built here, because the place is in the Vue shell or in a component the server does not compose (47 panel hooks, 14 table hooks):

- Page sub navigation: the sidebar, start, end, top and mobile menu points, before and after each (12).
- Tabs: the list page's filter tabs and the resource tabs, start and end (4).
- Sidebar: `SIDEBAR_LOGO_BEFORE`, `SIDEBAR_LOGO_AFTER`, `SIDEBAR_NAV_START`, `SIDEBAR_NAV_END`, `SIDEBAR_START`, `SIDEBAR_FOOTER` (6).
- Top bar: `TOPBAR_BEFORE`, `TOPBAR_AFTER`, `TOPBAR_START`, `TOPBAR_END`, `TOPBAR_LOGO_BEFORE`, `TOPBAR_LOGO_AFTER` (6).
- User menu: `USER_MENU_BEFORE`, `USER_MENU_AFTER`, `USER_MENU_PROFILE_BEFORE`, `USER_MENU_PROFILE_AFTER` (4).
- Global search: before, after, start and end (4).
- Document and layout: `BODY_START`, `BODY_END`, `LAYOUT_START`, `LAYOUT_END`, `SIMPLE_LAYOUT_START`, `SIMPLE_LAYOUT_END`, `CONTENT_BEFORE`, `CONTENT_AFTER`, `CONTENT_START`, `CONTENT_END`, `FOOTER` (11). The envelope is the shell's content, so `PageStart` and `PageEnd` are what a package reaches today.
- Tables: `TOOLBAR_BEFORE`, `TOOLBAR_AFTER`, `HEADER_BEFORE`, `HEADER_AFTER` (outside the regions ADR-0150 built), the grouping selector, reorder trigger, search and column manager trigger, before and after each, and the selection indicator actions, before and after (14).

Not built, no renderer needed: `RESOURCE_RELATION_MANAGER_BEFORE` and `_AFTER`. A relation manager's table is an ordinary table the author places, and a table does not know its manager, so a scope on the manager class has nothing to match. The table hooks scoped to the page cover a manager's table.

Refused, with a technical reason (16 panel hooks, 2 table hooks):

- `HEAD_START`, `HEAD_END`, `STYLES_BEFORE`, `STYLES_AFTER`, `SCRIPTS_BEFORE`, `SCRIPTS_AFTER`: markup, scripts and styles in the document. Oriel's page is an Inertia component, the host owns the document, and the wire carries no markup the host wrote.
- The eight `AUTH_*` form hooks: they surround forms the Panel's login, registration and reset pages own. Oriel owns no authentication (ADR-0171), so the author's own page holds the nodes already.
- `TENANT_MENU_BEFORE` and `TENANT_MENU_AFTER`: Oriel has no tenancy.
- `TablesRenderHook::HEADER_CELL` and `FILTER_INDICATORS`: they replace a control the renderer draws and the server has no node for. A hook only adds nodes.

## Alternatives

- **String keyed names**, as v5. Refused: an enum fails a typo at the call and is the typed rule's own shape.
- **A facade named `FilamentView`.** Refused: Oriel names nothing after Filament's classes. `OrielView` is the closest shape.
- **Table hooks scoped per table class.** A table has no class in Oriel. v5's tiebreaker is the Livewire component that draws the table, which here is the page, so the page or its resource is the scope.
- **Build the shell hooks as props.** Left to the renderer, which another session owns. The server cannot place a node in the sidebar without a wire key for it.

## Consequences

The parity rows "Table content render hooks" and "Table toolbar render hooks" stay `full` and name the registry. A new `partial` row, "Panel render hooks", records what is built, what needs the renderer and what is refused, and enters `docs/gap-to-one.md` as BUILD, M-L, ANCHOR. The parity summary counts move to 282 rows and 10 partial.

`docs/security-audit.md` gains no surface row: the registry reads no request input of its own, and its output serializes through the same node path as the author's, with the type check as the only new belt. A package's hook is author code, trusted by design.

## Tests

`tests/RenderHooksTest.php`: page start and end in registration order, the refusal of a string, a list holding a string and an int, a non class scope, scopes by page and by resource class, the injected names, all twelve header and widget hooks in draw order, a table region filled after the author's nodes and once per table across a second walk (red when the claim is removed), a bulk action refused, hooked actions in a page hook, a header hook and a table region routed and called through `callAction()`, a hidden and an unauthorized hooked action refused with 404 and 403, a hooked node surviving a region reload with a table sort, the list page table hooks scoped to a resource, the empty case, the lifecycle scope after `forgetScopedInstances()`, and the flush. A mutation that made `OrielView::nodes()` return nothing failed 13 of the 16 tests the file held then, and one that removed the once-per-table claim failed the second walk test.

## Amendment (2026-12-10): relation manager hooks built, the typed parameter holds

`RESOURCE_RELATION_MANAGER_BEFORE` and `_AFTER` are built, and the "Not built" paragraph above no longer holds. The premise that a table does not know its manager was false: `RelationManager::getTable()` builds the table and now names `static::class` on it, so a page that draws a manager's table fills the table's above and below content regions from the two hooks. The manager class is an accepted scope, and the closure receives `$relationManager` (the class name) with `$table` and `$page`. v5 names no injected manager, so this is an Oriel addition. Divergence: v5 draws the points as siblings of the manager and Oriel draws them inside the table's regions, after the author's nodes. The page hook count is 22.

The "typed `$page`" limit named in the first report was inaccurate. The evaluator resolves a parameter by name, then by `instanceof` on its type, so an interface or a parent class of the page already resolves. `tests/RenderHooksPagesTest.php` pins it, and breaking the `instanceof` lookup fails that test.

## Amendment (2026-12-21): the table control, sub navigation and tab hooks built

Slices 1 and 2 of the renderer share are built: 14 table control hooks, 10 sub navigation hooks and 4 tab hooks, each a named slot the renderer draws. The count in "Not built, needs the renderer" was wrong: v5 names ten sub navigation hooks, not twelve, so the build is 45 panel hooks and 14 table hooks, 59 in all, of which 28 are built here and 31 are the shell's.

**Verified against v5.9.0 source before building.**

- A table control hook is not drawn only with its control. The reorder and grouping hooks wrap their control's condition, so they draw whenever the toolbar does. The search hooks sit inside the condition "global search, filters trigger or column manager", the column manager hooks inside "filters trigger or column manager", and the selection indicator hooks inside "selection is enabled". The design said to draw each with its control, and that is corrected to v5's placement. The header hooks draw whenever filled, a small divergence from v5, whose container hides when the header and the toolbar actions are both empty.
- The order between `RESOURCE_PAGES_LIST_RECORDS_TABS_*` and `RESOURCE_TABS_*` could not be verified. Both pairs are constants in v5.9.0 and neither is drawn by a view there, and the documentation names no placement. Oriel fills both pairs into the same two slots, `tabs-start` and `tabs-end`, the resource pair first. This is a choice, to be revisited when a source draws them.
- The sub navigation hooks are not all siblings of one element. The start, top and end hooks are outer siblings of the list component, the sidebar hooks sit inside the sidebar container around the list, and the phone menu hooks sit above the page header. The slots follow: `before` and `after` for the position's own pair (outside the navigation landmark), `sidebar-before` and `sidebar-after` inside it, and `mobile-before` and `mobile-after` below `lg`.

**Shape.** A `TablesRenderHook` case now names its slot (`slot()`), and `HasContentRegions::hookRegion()` takes the slot name, because `BaseFilter::placement()` accepts every `TableRegion` case and the renderer places filters in five of them only, so the new names are not regions. The ten new table slots, the six sub navigation slots and the two tab slots are table and node slots, carried by the existing `slots` map, so the protocol schema and the fixtures are unchanged and a node with no hook carries nothing new. A bulk action in a selection indicator slot throws, and says the indicator takes a plain action (decision D4). A table, a region or a form in a sub navigation or tab slot throws. The phone menu hooks are a below `lg` copy of slots above the page, not v5's own phone menu (decision D7).

**Renderer.** `OrielTable` forwards the slots, `OrielTableToolbar` and `OrielTableSelectionBanner` draw them beside their controls, and `OrielTableTabs` draws the two tab slots. `OrielSubNavigation` gained an aside that holds the list and its two outer slots and takes the list's width and order, so the navigation landmark holds the list alone.

**Tests.** `tests/RenderHooksTableControlsTest.php` and `tests/RenderHooksSubNavigationTest.php` here, `tests/table-control-hooks.test.ts` and `tests/render-hook-strips.test.ts` in the renderer, and one browser flow in the playground that runs a hooked action in a control slot through the call route.

## Amendment (2026-12-21): the shell channel and eleven chrome hooks built

Slice 3 builds the channel that carries nodes to the shell and the eleven hooks that use it: body start and end, layout start and end, simple layout start and end, content before, after, start and end, and the footer. The remaining 20 shell hooks (sidebar, topbar, user menu, global search) wait on the same channel and are a placement job, not a design one.

**Verified against v5.9.0 source before building.** `BODY_START` and `BODY_END` wrap the document's body in the base layout, so both layouts draw them. `FOOTER` draws in the panel layout after `CONTENT_AFTER` and in the simple layout after the card, so the simple page draws it too. `LAYOUT_START` and `LAYOUT_END` are the first and last children of the panel layout's flex row. `CONTENT_START` and `CONTENT_END` sit inside the main element around the page's slot, and `CONTENT_BEFORE` and `CONTENT_AFTER` are its siblings, outside the width limit.

**Channel (D1 a, D2 a).** A hook region is a reserved region named `hook-<point>` (`PanelsRenderHook::point()`), added to the page's `regions` prop beside the declared ones. `Page::hookRegions()` lists the chrome points that have a registered hook whose scope matches the page, decided by `OrielView::matches()`, which runs no closure. The leaf closure runs `OrielView::nodes()` only when Inertia's partial filter asks for the prop, so a table's own reload (`only: ['envelope']` or a region), a poll and a deferred region never run a chrome hook. The names stay out of `declaredRegions()`, so the envelope's placeholder check is untouched in both directions, and `regionDeclaration()`, `declaresRegion()` and so the call, reactive and options routes find them. A hooked action therefore builds its URL with `?region=hook-<point>`, opens its modal in the shell's modal host and answers its reactive pass through the same region, with the 404 and 403 gates of any region. `Region::make()` and a declared region's key refuse the `hook-` prefix. There is no switch: the regions exist whenever a hook matches, and none when none does, so a page with no chrome hook has the same bytes as before.

**Deny list (D6 a).** `Page::chromeHookNodes()` throws for a `Table`, `Region` or `Form` returned in a chrome point, naming the node and the hook. A table needs the page's state and endpoints, a region needs an envelope placeholder, and a form needs the page's form state and Precognition scope. A string is refused as everywhere else.

**Session table state.** A chrome region has no table, so it never reaches `PersistedTableState::apply()` and cannot count as a first fetch or write state. `tests/RenderHooksChromeTest.php` fetches it with and without `X-Oriel-Mount` after a table stored state.

**Renderer.** `OrielHookSlot` draws one point, with no box when empty, and provides the region name and the page's regions as `OrielRegion` does. `useOrielHooks()` reads the regions for a host that draws a point itself. `OrielShell` draws `body-*`, `OrielShellChrome` draws `layout-*`, `content-*` and `footer` in both shell modes, and `OrielSimplePage` draws `body-*`, `simple-layout-*` and `footer`. A persistent layout reads the current page's props, so a visit drops a hook the next page is not scoped to. Both are exported and counted by `check:exports`.

**Divergences.** (Superseded for the body and layout points by the 2026-12-21 placement amendment below.) `BODY_START` and `BODY_END` are the first and last children of the shell's root (outside the sidebar provider) and, on a simple page, the first and last children of its layout box, where v5 draws them outside its layout element. A closure registered for a page whose result is empty still adds an empty `hook-<point>` entry, because the scope decides existence, and a hook that gates itself on the page's query string finds nothing on an action's request. In the sidebar layout, a badge in `LAYOUT_START` or `BODY_START` is a flex item behind the fixed sidebar column, as in v5, where the same two hooks sit in the layout's flex row.

**Tests.** `tests/RenderHooksChromeTest.php` here (reserved regions, scope, zero wire change, no closure run on a table's reload, the envelope check, the deny list, the call route with its 404 and 403, a modal's reactive pass, session state), `tests/chrome-hooks.test.ts` in the renderer (placement of each point in both shell modes and right to left, the simple page, slot emptying, `OrielHookSlot` and `useOrielHooks`), and one browser flow in the playground (a footer action through its region, and a real visit dropping the hooked nodes).

## Amendment (2026-12-21): the shell points draw inside the content column

The first placement copied v5's markup: the layout points as children of the layout's flex row and the body points outside it. The review of the sidebar screenshot showed three defects. The body and layout start badges sat behind the fixed sidebar, a layout point was a flex item that narrowed the page, and the points at the column's edges had no padding and stretched an action to the full width. Parity is the floor, so the placement diverges.

**Placement.** In both shell modes all nine shell points (the content points, the footer and the body and layout pairs) draw inside the one content column: the body and layout starts above the top bar, `content.before` and `content.after` outside the width limit, `content.start` and `content.end` inside it, and the footer, the layout end and the body end last. The column is the inset in the sidebar layout and the wrapper around the top bar and the inset in the top navigation layout, so a point is never a flex item beside it. A `contained` `OrielHookSlot` wraps the outer points in a wrapping row with the page's horizontal padding, which keeps a node at its natural width. The simple page keeps v5's order and draws its own five points.

**Divergence.** v5's `LAYOUT_START` and `LAYOUT_END` are beside the sidebar and the content, and its `BODY_START` and `BODY_END` wrap the layout. Oriel's are above and below the content column, which keeps them visible and the page's width untouched. On a wide screen the outer points sit at the column's padded edge while the page is centered under its width limit.

**Tests.** The playground browser test measures every point in the sidebar, top navigation, collapsed rail, phone and right to left layouts: each is inside the viewport's width and topmost at its centre, and the content column keeps its left edge and width with the hooks registered. The renderer test asserts the placement order, that no point is a child of the flex row, the padding and the row wrapper, and the slot emptying when the page changes (mutation checked).


## Amendment (2026-12-21): the sidebar, top bar, user menu and global search points

Slices 4 and 5 build the last 20 hooks Oriel can draw, on the slice 3 channel. Every one is a `PanelsRenderHook` case in `PanelsRenderHook::CHROME`, sent as a reserved `hook-<point>` region, so the wire cost with no hook is zero, no closure runs on a table's own reload or a poll, scopes and the deny list apply, and a hooked action is called through `?region=hook-<point>`. The panel hook count is now 67 built of 83, the 16 refused being the head, styles, scripts (6), the auth forms (8) and the tenant menu (2), and two table hooks.

**What v5.9.0 does, read from its views.** `TOPBAR_BEFORE` and `TOPBAR_AFTER` are siblings of the topbar component in the layout, outside it. `TOPBAR_START` is the first child of the topbar `<nav>` and `TOPBAR_END` the last. `TOPBAR_LOGO_BEFORE` and `TOPBAR_LOGO_AFTER` wrap the logo link in the topbar's start group. `GLOBAL_SEARCH_BEFORE` and `GLOBAL_SEARCH_AFTER` are in the topbar end group around the search component, drawn only there, and `GLOBAL_SEARCH_START` and `GLOBAL_SEARCH_END` are the first and last children of the search container. `SIDEBAR_START` is the first child of the sidebar `<aside>`, `SIDEBAR_LOGO_BEFORE` and `SIDEBAR_LOGO_AFTER` are in the sidebar header row around the logo, `SIDEBAR_NAV_START` and `SIDEBAR_NAV_END` are the first and last children of the sidebar `<nav>`, and `SIDEBAR_FOOTER` is the last child of the `<aside>`, after the footer container. `USER_MENU_BEFORE` and `USER_MENU_AFTER` wrap the user menu's dropdown, and `USER_MENU_PROFILE_BEFORE` and `USER_MENU_PROFILE_AFTER` wrap the profile item, which v5 draws as the dropdown's header or as a list item. The descriptions in the v5 docs agree.

**Placement.** The sidebar points draw in the sidebar: start above the header, the logo points above and below the brand row, the navigation points as the first and last children of the navigation, and the footer last. Decision D3: they are hidden in the collapsed icon rail (`group-data-[collapsible=icon]:hidden`), drawn expanded and in the phone sheet, and not drawn in the top navigation layout on a desktop, which has no sidebar. The top bar points draw around and in the header row of both layouts: before and after the header outside it, start and end as its first and last children. The two top bar logo points draw in the top navigation layout only, beside the brand. The user menu points draw around the avatar button, and the profile points inside the open menu around the reader's name. The global search points draw around the field's container (before and after) and inside it (start and end), wherever the shell draws the field, in a column in the sidebar and a row in the top bar.

**Divergences.**
- The sidebar logo points draw above and below the brand row, not inside it. A node in the row squeezed the brand button to a sliver in the first screenshot review.
- The global search before and after points draw around the field wherever it is, the sidebar included. v5 draws them only in its top bar, so with the search in the sidebar they never draw there.
- Decision D7: the two profile points draw menu items, so they take actions only. A node that is not an action throws, and so does an action that requires confirmation, because a menu item has no dialog to confirm in. v5 draws any markup there. An item fires through the hook's own region, opens a modal as a grouped action does, and closes the menu.
- A host slot that replaces a shell default loses the hooks drawn inside it: `header` loses the top bar start and end, the logo points, the search points and the user menu points, `search` loses the four search points, and the top bar before and after points stay. The loss is documented and the renderer test asserts it with a positive control.
- The user menu uses a non modal dropdown now, so the open menu leaves the page's skip link reachable. The modal one hid it with `aria-hidden` while it held focus, which axe flags.

**Defect found while testing.** A first build of the profile items provided the hook's region and read it in the same component, so its modals carried no region. A component does not inject what it provides itself. Each item is its own component, and a test reads the region off the modal stack.

**Tests.** `tests/RenderHooksChromeTest.php` carries the 20 points through the channel, the user menu deny list and the confirmation refusal, and the no closure on a table's reload count over all 31. `tests/chrome-hooks-shell.test.ts` in the renderer asserts placement in both layouts, the rail class, the phone sheet, the logo points in top navigation only, the profile items, the region the modal opens with, and the host slot loss. The playground browser test measures the sidebar points inside the sidebar and in order, hidden in the rail, drawn in the phone sheet, the top bar points around and inside the bar in both layouts, the user menu points beside the trigger and the profile items inside the open menu, and the search points, each uncovered and in view with an axe scan. The six sidebar and top bar shots are `chrome-sidebar`, `shell-rail`, `shell-phone-sheet`, `chrome-top-navigation`, `shell-user-menu` and `shell-global-search`.
