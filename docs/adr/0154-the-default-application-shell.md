# ADR-0154: The default application shell

Date: 2026-11-25
Status: decided 2026-11-25; stage 1 (core) built the same day, stages 2 to 4 not built (the stage 1 amendment at the end). The maintainer elected the look and decisions D1 to D8 below and answered Q1 to Q15 the same day; stage 0 re-read the v5 claims at source and recorded both in the amendment at the end, and the body below already reads as amended. This record is the design and the build's contract. The build sets the status to accepted, adds the record to `docs/releases/1.0.md` (the DocsGuard release notes case reads every accepted record), appends the amendments drafted in "Amendments this record makes" to ADR-0010, ADR-0021, ADR-0029, ADR-0052, ADR-0100 and ADR-0139, and moves the parity rows drafted in "Parity rows" (rule 5). Nothing here changes the protocol, a fixture or any source file.

Facts were read at core `3e62b191`, renderer 4e17e21 and playground 53250a3 on 2026-11-25. A review the same day corrected this record before its first commit. Every core `path:line` below is checked by the DocsGuard citation case. Sibling paths carry their repository's label. Facts about the vendored shadcn-vue sidebar were read from the playground's copy (style `new-york-v4`), because the renderer has no sidebar yet; the renderer's `reka-nova` copy is unread until the build vendors it (Risks, R1). The playground's copy is itself edited (its trigger draws Lucide's panel icons, `../oriel-playground/resources/js/components/ui/sidebar/SidebarTrigger.vue:3`, and `Sidebar.vue:4-7` imports differ), so every "upstream" fact here is a fact about an edited copy.

## Context

### What is missing

Oriel ships no application shell. A host draws its own layout around `OrielPage` (ADR-0021 D3) and mounts the three host components itself: `OrielToaster`, `OrielModalHost` and `OrielGlobalSearch` (`../oriel-vue3/src/index.ts:68-72`). There is no navigation data, no sidebar, no breadcrumb and no place for a bell or a user menu. The playground's Oriel pages use a hand written top bar, `OrielDemoLayout.vue`, whose 27 links are a hard coded array (`../oriel-playground/resources/js/layouts/OrielDemoLayout.vue:15-43`), with active state by exact path. Core says so in a comment: "Oriel draws no breadcrumb" (`src/Resources/Pages/InteractsWithHeader.php:28`).

The maintainer decided on 2026-11-25 that Oriel ships a default shell before 1.0, still owned by Vue. Three directions were drawn. "Inset" was elected. "Classic" (a bordered sidebar with a top bar) is the same vendored component's plain variant and is offered as a prop. "Top navigation" was rejected as the default and is not built here.

### What was rejected, and on what ground

| Row or record | Ground as written | Half that still binds | Half this record answers |
| --- | --- | --- | --- |
| Panel builder (`docs/filament-parity.md:403`) | Inertia's persistent Vue layout already owns the shell, so a PHP Panel would duplicate it across the boundary | No `Panel` class. No PHP owned shell state (collapsed, open groups, active item). No URL namespace: routes stay registered by the application. No plugin registry | None. The row stays rejected; its wording moves (Parity rows) |
| Navigation/sidebar (`docs/filament-parity.md:405`) | Sidebar chrome is persistent shell state in the Vue layout, and a NavigationItem node would bring back the PHP owned shell | No node on the wire, no envelope key, no PHP state. Navigation is a plain data list read by a Vue layout | The list itself. ADR-0052 already showed that rejecting the shell never rejected the list (its Consequences). The list now feeds a Vue shell |
| User menu / plugins (`docs/filament-parity.md:411`) | The user menu is chrome the Vue layout owns; plugins presuppose the Panel | Oriel draws no user menu (D5) and has no plugins | A named slot where the host's menu goes |
| Notification bell (`docs/filament-parity.md:342`) | A bell lives in the shell, outside any envelope, and Oriel has no shell | Oriel draws no bell and polls nothing | A named slot where the documented host pattern goes |
| ADR-0021 Rejected (`docs/adr/0021-pages.md:97-98`) | Attribute based page discovery needs a registry and a discovery pass, forbidden without a second consumer; panels are a navigation, layout and discovery shell | Panels stay rejected | The shell is the second consumer, so page discovery is no longer an abstraction without one (D2) |
| ADR-0021 Deferred (`docs/adr/0021-pages.md:109`) | Navigation, menus, panels and breadcrumbs, each its own record with no consumer today | Panels | Navigation and breadcrumbs are decided here; the menu is a slot |
| ADR-0052 D1 (`docs/adr/0052-global-search-and-the-registry.md:39`) | The registry passes the manifest-not-shell test: it renders nothing, owns no URL namespace, and claims no navigation | Renders nothing, owns no URL namespace | The third part. The list now feeds navigation (amended, below) |
| ADR-0100 (`docs/adr/0100-the-page-header-doctrine-sitting.md:33`, and the Panel's definition at `:13`) | Breadcrumbs are Panel only, derived from resource registration and gated by the Panel, and stay refused under every answer | Sub navigation, render hook injection points and the page table widget bridge stay refused | Breadcrumbs. They are derived by `Page`, sent as a page prop and drawn by a Vue component; no Panel gates them (amended, below) |
| ADR-0139 D7 (`docs/adr/0139-nested-resources.md:59`) | A nested child's `getSubheading()` names the parent "since Oriel draws no breadcrumb" | The subheading itself, for hosts that do not draw the shell (Q15) | The ground: Oriel now derives a trail that names the parent (amended, below) |
| ADR-0052 D2 and Rejected (`docs/adr/0052-global-search-and-the-registry.md:45-53`, `:124`) | No default shortcut; a host component must not seize a shortcut the application may bind | Still true of `OrielGlobalSearch` mounted on its own | The shell claims two shortcuts by default: upstream's Cmd or Ctrl plus B, and Cmd or Ctrl plus K passed to its global search (D8, Q8) |

The common thread: every ground was about PHP owning chrome or state, a node on the wire, or a URL namespace. None of the decisions below does any of those. PHP sends a list once per page visit; Vue owns everything drawn and every bit of state.

## The decisions

All eight were elected by the maintainer on 2026-11-25 and are recorded as decided. Each carries its ground, the alternatives in one line each, and its divergences from Filament v5.

### D-layout: the Inset look

The default look is the shadcn-vue sidebar's `inset` variant: the window is the sidebar colour, the sidebar has no border, and the page is a raised panel inset from the window edges. The full specification is in "The design specification".

- Ground: the mock read best in light and dark, it is the upstream component's own variant (no hand drawn lookalike, rule 2), and the playground's starter kit already uses the same variant (`collapsible="icon" variant="inset"`), so the look is proven in a `new-york-v4` host.
- Alternatives: classic bordered sidebar with a top bar (kept, as `variant="sidebar"`); top navigation (rejected as the default, a possible later mode, not built).
- Divergences from v5: v5's default is a full height bordered sidebar (20rem, `sidebarWidth()`) with a separate top bar; Oriel's is 16rem, inset, with the trigger, breadcrumbs and theme toggle in the panel's own header row (v5 draws breadcrumbs in the page header above the heading). v5's sidebar collapses on desktop only when `sidebarCollapsibleOnDesktop()` is set; Oriel's collapses to an icon rail by default.

### D1: Delivery

A layout component in the renderer package, `OrielShell`, with slots and props, plus the navigation data on its own as a composable, `useOrielNavigation()`, so a host can replace the chrome wholesale and keep the data. No mechanism publishes files into the host.

- Ground: upgrades reach every host, and the component joins the three host components already exported. Its props and slots are a public contract, as ADR-0052 D2 says of `OrielGlobalSearch`. The composable is not a second mechanism: it is the same data without chrome, as `OrielRenderer` is to `OrielPage`.
- Alternatives: files published into the host (no upgrades, Oriel cannot test what the host edited); both a component and a published copy (two supported paths for one concept).
- Divergence from v5: v5's shell is a server template inside the Panel, customised by render hooks and view publishing; Oriel's is a Vue component customised by slots and replaced through the composable.

### D2: Navigation source

Resources come from the existing discovery, `SearchRegistry::resources()`, the list before the search gate (`src/Search/SearchRegistry.php:50-62`). Pages are discovered by scanning the route table for GET routes whose controller extends `Page` and that have no required parameters. A page takes part by declaring Filament's statics. An explicit list in config overrides page discovery, as `oriel.search.resources` overrides resource discovery (`config/oriel.php:24-28`). Both `Resource` and `Page` carry Filament v5's names: `$navigationLabel`, `$navigationIcon` (an icon registry name), `$navigationGroup`, `$navigationSort`, `shouldRegisterNavigation()`, `getNavigationBadge()` and `getNavigationBadgeColor()`. The exact contract is in "The server side contract".

- Ground: zero ceremony for resources, which are already discovered for search, and v5's own posture (`discoverResources()` and `discoverPages()` beside explicit lists). Scanning the route table, not hooking `Page::route()`, finds both ways a page is bound: the playground has 27 `Page::route(` calls and 30 `Route::get(` lines, several binding a page class directly (`../oriel-playground/routes/web.php:112`). Core already reads the route collection where it must answer under a cached route file as on a fresh boot (`src/Resources/RelationManagers/RelationManager.php:575-592`, `src/Routing/RouteShadowing.php:21`).
- Alternatives: an explicit list only (no discovery debate, but every new resource needs a manual line and drifts from search's set); a Vue only array (no policy filtering, no reuse of labels, which is what the playground does today).
- One list, two gates: search excludes resources with no searchable attributes (`src/Resources/Concerns/HasGlobalSearch.php:61-67`); navigation must include them. Navigation does not reuse `SearchRegistry::searchable()`.
- This reverses ADR-0021's refusal of page discovery and amends ADR-0052's manifest-not-shell test. The exact amendments are drafted below.
- Divergences from v5: v5 discovers page classes in a directory; Oriel finds them through the routes that bind them, because a page here is a controller the application routes (ADR-0021 D2). v5 lists every discovered page unless `shouldRegisterNavigation()` says no; Oriel lists a page only when it declares any of `$navigationLabel`, `$navigationIcon`, `$navigationGroup` or `$navigationSort` (Q1). `$navigationIcon` is a string from the renderer's icon registry, not an icon set name or a `BackedEnum`. `$navigationGroup` is a string, not a `UnitEnum`. A page's label falls back to Oriel's derived title, which drops a "Page" suffix (ADR-0145), so a class v5 would label "Settings Page" reads "Settings" here.

### D3: Transport

One lazy Inertia shared prop, added by the host from its own `HandleInertiaRequests::share()` through `OrielNavigation::share()`. The prop's name is `orielNavigation`, reserved in `Page::__invoke` so a page's `extraProps()` cannot shadow it. Reserving it breaks a page that already returns that key from `extraProps()`; none is known, and the refusal names the key. No protocol change, no envelope key, no fixture change.

- Ground: the envelope is page content consumed by `OrielRenderer` inside the page, while the shell is the page's parent layout; navigation is per application, not per page. A plain closure is resolved on every full visit and skipped on a partial reload that does not name it (ADR-0021 D5; at inertia-laravel 3.5.1 `PropsResolver::resolve()` merges shared props in before filtering, `vendor/inertiajs/inertia-laravel/src/PropsResolver.php:173-175`, and the `only` filter applies to all of them, `:339`), and the Inertia client keeps an unrequested prop's previous value on a partial reload (`{ ...page.get().props, ...pageResponse.props }`, `../oriel-vue3/node_modules/@inertiajs/core/dist/index.js:2867` at `@inertiajs/core` 3.8.0). So a table sort neither runs the policies and badge queries nor blanks the sidebar.
- Why not inside the shared `oriel` bag: core already shares `oriel` from the service provider, wrapped in `Inertia::always()` so flashed notifications survive a partial reload (`src/OrielServiceProvider.php:118`). Anything nested in it resolves on every table state change, which would run every `viewAny` and every badge query on each sort and keystroke. Navigation is therefore a sibling key, and namespacing by nesting is refused for that reason.
- Why the host adds it rather than the package: shipping it from the service provider would add policy calls and badge queries to the responses of every host, including hosts that draw their own layout and never read it. The host opts in with one line, as it registers `OrielSearch::routes()` itself.
- Alternatives: a key on every envelope (a schema change, wrong direction of data flow, and absent on region partial reloads); a middleware the package ships (a second Inertia middleware with ordering concerns, less visible).
- Divergence from v5: none to name; v5 renders navigation server side on every server round trip, which has no Inertia equivalent.

### D4: First cut

In: the collapsible sidebar (icon rail on desktop, sheet on a phone); groups; the active item; global search mounted in the sidebar; a theme toggle driven by the host's appearance state; navigation badges under `getNavigationBadge()`, opt in per resource or page; breadcrumbs derived for resource pages, with a slot to override; `OrielModalHost` and `OrielToaster` mounted inside the shell; a notification bell slot.

Out: top navigation mode, nested or parent items (`$navigationParentItem`), clusters and sub navigation, multi panel, plugins, tenancy, auth pages, framework authorization.

- Ground: the smallest shell a host can adopt whole. Each "out" item is either Panel only in v5 (tenancy, auth pages, plugins, multi panel) or a second layout that doubles the browser and screenshot matrices (top navigation, clusters).
- Divergences from v5: no `NavigationBuilder`, `navigationItems()` or `navigationGroups()` (the explicit config list and the composable replace them); groups are not collapsible (v5's are by default, `collapsibleNavigationGroups()`); no `$activeNavigationIcon`; no `isActiveWhen()` (the active rule is fixed, below); no `getNavigationBadgeTooltip()` in this cut, filed (Q11).

### D5: User menu

Slot only. Oriel draws no default user row or menu; the host fills the `user` slot. The mock's user row is what a host would put there, and the playground shows it.

- Ground: the user's name, avatar, profile route and logout route are the application's (auth is not Oriel's), and a default row would have to guess all four.
- Alternatives: a default row reading `auth.user` from shared props (elected against by the maintainer).
- Divergence from v5: v5 draws a user menu with the theme switcher and Log out by default and takes `userMenuItems()`; Oriel draws nothing until the host fills the slot.

### D6: Customisation

Three channels: slots, the existing CSS tokens, and wholesale replacement through `useOrielNavigation()`. The renderer ships `--sidebar-*` fallbacks inside the `oriel-tokens` layer of `oriel.css`, as ADR-0010 ships the success, warning and info fallbacks, and the matching `--color-sidebar*` entries in its `@theme inline` block (today that block maps only success, warning and info, `../oriel-vue3/styles/oriel.css:115-121`; without the entries `bg-sidebar` and `text-sidebar-foreground` generate nothing in a host that lacks shadcn's sidebar theme). So a host that imports only `oriel.css` gets a styled sidebar and a host that defines its own tokens wins. This extends ADR-0010's token layer, which "adds only what is Oriel's to add" (`docs/adr/0010-theming.md:31`), to shadcn base tokens the shell needs (amended, below). No PHP render hooks.

- Ground for refusing render hooks: v5's `renderHook()` injects server templates at named points of a PHP drawn shell. A PHP insertion point into a Vue drawn layout is exactly the PHP owned shell the parity rows refuse, and every v5 hook position maps onto a Vue slot or onto the composable.
- Alternatives: render hooks (refused on that ground); published files (refused under D1).
- Divergence from v5: slots in place of `PanelsRenderHook::*`; tokens in place of `colors()`, `font()` and `viteTheme()`.

### D7: Visibility

A resource item shows when the model's `viewAny` policy allows it, the same check global search asks through `PolicyCheck` (`src/Resources/Concerns/HasGlobalSearch.php:66`). A page item shows when `canAccess()` allows it (`src/Page.php:231-234`). Both also honour v5's `shouldRegisterNavigation()` for a destination that is reachable but not listed. No per item closure.

- Ground: each item reuses a gate Oriel already asks. Pages: the gate the route asks (`canAccess()`). Resources: the gate search asks (`viewAny`), which the list page asks too once ADR-0155 is built (Q10). Host middleware is not consulted, so a listed link can still answer 403 from middleware. A closure would be a further gate that can disagree with these.
- Alternatives: policy only (no way to keep a detail page out of the list); a closure per item (a second gate).
- Divergence from v5: v5 also offers `visible()` and `hidden()` on a `NavigationItem` built in a `NavigationBuilder`; not ported, with the builder.
- Found while checking: a resource's own list page does not ask `viewAny` on its GET (the only `viewAny` reads in core are search and relation managers). So a resource hidden from the sidebar by policy can still be opened by URL. The maintainer elected to fix it inside this build, breaking (Q10 (b)): the list page asks `viewAny` on its GET, as v5's does, recorded as ADR-0155 and built in stage 1. Sidebar and list then answer the same gate.

### D8: The sidebar shortcut

Upstream's Cmd or Ctrl plus B toggles the sidebar, and Oriel accepts it. The maintainer's requirement: while focus is in an editable (an input, a textarea, a contenteditable, the rich editor, the markdown editor) the chord keeps its field meaning (bold) and the sidebar does not toggle.

Checked today: upstream `SidebarProvider` binds a `keydown` listener on the window that ignores focus and calls `preventDefault()` (`../oriel-playground/resources/js/components/ui/sidebar/SidebarProvider.vue:46-51`). An editor's own bold handler runs first on the editor element, then the event bubbles to the window and the sidebar toggles too. Upstream alone does not meet the requirement.

Mechanism: `OrielShell` adds a `keydown` listener on `document` in the bubble phase, mounted and removed with the shell. When the chord is Cmd or Ctrl plus B and the event target is editable, it calls `stopPropagation()`. Upstream's listener is a `useEventListener("keydown", …)` with no target, so it sits on the window in the bubble phase (`SidebarProvider.vue:46-51`); the event never reaches it, and nothing calls `preventDefault()` on the editor's behalf. "Editable" is the renderer's existing definition, `isTyping()` (`../oriel-vue3/src/composables/orielHotkeys.ts:69-80`: any `input`, `textarea`, `select`, or `isContentEditable`), exported and reused rather than restated; it is wider than the maintainer's list (it adds `select` and every input type, checkboxes included), named as an extension. The markdown editor's engine takes keys through a hidden `textarea`, so the markdown editor is covered by the same test; its bold shortcut stays bound (only preview, side by side and fullscreen are unbound, `../oriel-vue3/src/components/OrielMarkdownEditor.vue:219-223`). No vendored file is edited.

- Proof first: a playground browser test, red before the listener exists, with bold applied and the sidebar still expanded, in the rich editor, the markdown editor, a text input and a textarea, beside a positive control (focus outside any field, the chord collapses the sidebar).
- STOP condition: if the requirement cannot be met without editing vendored code, the build stops and asks the maintainer, because rule 2's three grounds (channel, accessibility, host root) do not cover removing or narrowing a listener.
- Ground: the chord is upstream's and familiar to users of shadcn admin layouts, and yielding it to fields is what makes it safe beside two editors whose bold is the same chord.
- Alternatives: refuse the shortcut (needs a vendored edit with no rule 2 ground, or keeping the provider out of the shell); a fourth rule 2 ground (a doctrine change for one listener).
- ADR-0052 D2 is amended: the shell claims two shortcuts by default, this one and the search shortcut below. A bare `OrielGlobalSearch` mounted outside the shell keeps its empty default and claims none.
- Divergence from v5: v5 binds no sidebar shortcut.

The search shortcut (Q8 (b), elected against the recommendation). The shell passes `['meta+k', 'ctrl+k']` as the global search's `keyBindings` when the host's `search` prop names none; a host overrides them with its own list or clears them with `[]`. The shell's own listener for the unmounted field (States) acts on the same list, so the chord works in the rail and on a phone too. Whether the chord yields to editable fields as Cmd or Ctrl plus B does is open (stage 0 question S1): the markdown editor's engine binds Cmd plus K to its link command, and `OrielGlobalSearch`'s listener fires inside fields today (`../oriel-vue3/src/components/OrielGlobalSearch.vue:440-448`). Divergence from v5: v5's `globalSearchKeyBindings()` defaults to none.

## The design specification

Measurements are CSS pixels at a 16px root. "Upstream" means the vendored shadcn-vue sidebar. Where the mock and upstream differ by a few pixels, upstream wins unless an adapter class can match the mock without a vendored edit, and the difference is named.

Radii are tokens, not literals: `rounded-md` and `rounded-xl` follow the host's `--radius` (6px and 12px in the playground, where `--radius` is 0.5rem; 8px and 14px under the renderer's 0.625rem). The literals below are the playground's, and only its geometry test asserts them.

### Regions, desktop (wider than 768px)

1. Window. `SidebarProvider` root, full viewport height, background `--sidebar`. With `variant="inset"` upstream paints the wrapper `bg-sidebar`.
2. Sidebar, 16rem (256px) of layout width, no border, padding 8px (so 240px of content), a column with 8px gaps, text `--sidebar-foreground`. Top to bottom:
   - Brand row, 48px tall (upstream `SidebarMenuButton` size `lg`), 8px inline padding, radius `--radius`: a 32px square tile (radius `--radius`, background `--primary`, glyph `--primary-foreground`), a 12px gap (the mock's; upstream's button gap is 8px, matched through the adapter's `class`), then the name (weight 600, `--foreground`) over an optional subtitle (12px, `--muted-foreground`). The row is a link to `homeUrl`. Slot `brand` replaces the contents.
   - Search, 36px tall, 1px `--sidebar-border`, background `--background`, radius `--radius`, placeholder in `--muted-foreground`, a 20px `kbd` hint at the trailing edge whenever key bindings are set, which by default they are (D8, Q8). This is `OrielGlobalSearch` (an inline combobox field, its template at `../oriel-vue3/src/components/OrielGlobalSearch.vue:462-510`), not a button. Its `class` prop lands only on the wrapper (`:462`) and the results panel is hard coded `absolute … w-full` (`:506`), so the build adds two additive members to that public component, both documented as public contract (ADR-0052 D2): an exposed `focus()` method and a results panel width prop, which the shell sets to at least 24rem (Q6). Drawn only when `searchUrl` is set. Slot `search` replaces it. The rail and phone behaviour is in States and Q13 and Q14.
   - Navigation, `nav` with the accessible name "Main", 8px above. Ungrouped items first, then each group under a 12px, weight 500 label in `--muted-foreground` (upstream `SidebarGroupLabel`, 32px tall where the mock draws 28px), 16px between groups. Items are 32px tall (upstream size `default`), 4px apart (upstream `SidebarMenu` `gap-1`; the mock draws 2px), 8px inline padding, radius `rounded-md`, 16px icon, 8px gap. Weight is upstream's: 500 on the active item only (the mock draws every item at 500). The active item has background `--sidebar-accent`, text `--sidebar-accent-foreground` and `aria-current="page"`. A badge sits at the trailing edge: at least 20px wide, 20px tall, radius `rounded-md`, 12px weight 500 tabular figures. A badge with no colour is neutral (`--sidebar-foreground` at 9% over transparent; on the active item, `--background` with a 1px `--sidebar-border`); a badge with a colour is tinted from that colour's token (Q3). Upstream `SidebarMenuBadge` is a sibling of the menu button, so its text is never part of the link's name; the adapter names the link `"{label}, {badge}"` through `aria-label` in every state.
   - User slot `user`, pushed to the bottom (`margin-top: auto`). Empty by default (D5). The mock's row (48px, a 32px initials tile on `--sidebar-accent`, name over email, an up and down chevron) is the playground's content, not Oriel's.
3. Page panel, upstream `SidebarInset` (a `main` element): margin 8px top, right and bottom and 0 left while expanded (upstream `m-2 ml-0`, and `ml-2` once collapsed), background `--background`, radius `rounded-xl`, one soft shadow (upstream `shadow-sm`), plus a 1px `--border` hairline that upstream does not draw, added by the adapter's `class`. Inside it:
   - Header row, a `header` element, 56px tall, 16px inline padding, 8px gaps, 1px `--border` bottom rule: the sidebar trigger (32px through the adapter's class; upstream `SidebarTrigger` draws 28px, `h-7 w-7`, `../oriel-playground/resources/js/components/ui/sidebar/SidebarTrigger.vue:21`), a 1px by 16px divider in `--border`, the breadcrumbs (`nav` named "Breadcrumb", an ordered list, ancestors as links in `--muted-foreground`, the current page in `--foreground` weight 500 with `aria-current="page"`, separators hidden from assistive technology), then at the trailing edge the `bell` slot and the theme toggle (32px). Slot `breadcrumbs` replaces the trail; slot `header` replaces the whole row.
   - Content, 24px padding, the default slot (the host passes the Inertia page here).
   - `OrielModalHost` and `OrielToaster` mounted once, after the panel. Prop `toaster` (an object passed through: `alignment`, `verticalAlignment`, `../oriel-vue3/src/components/OrielToaster.vue:46-52`); the shell passes its resolved appearance as the toaster's `theme`, since the toaster cannot follow a class based dark toggle. A host that mounts them itself sets `mountHosts` to false (an Oriel addition with no v5 counterpart).

### States

- Expanded: as above. `data-state="expanded"` on the sidebar.
- Icon rail (desktop, collapsed): the rail is 3rem of icons (upstream `SIDEBAR_WIDTH_ICON`) inside the inset variant's 1rem padding, so 64px of layout width (upstream's gap element, `group-data-[collapsible=icon]:w-[calc(var(--sidebar-width-icon)+(--spacing(4)))]`, `../oriel-playground/resources/js/components/ui/sidebar/Sidebar.vue:64-73`); the fixed container is 66px (`+2px`, `:82`) and the panel gains `ml-2`, so its left edge is at 72px. Items become 32px squares showing the icon alone, each with a tooltip carrying its label (upstream `SidebarMenuButton` `tooltip`). Group labels and badges hide (upstream). The brand row shows the tile alone. Search becomes a 32px icon button named by the `search` label; activating it expands the sidebar and focuses the field (Q13). The user slot receives the `collapsed` state as a slot prop so the host can draw its avatar alone. An item with no icon shows its label's first letter in the rail.
- The search key binding. `OrielGlobalSearch` attaches its key binding listener only while mounted (`../oriel-vue3/src/components/OrielGlobalSearch.vue:450-458`), and the vendored `Sidebar.vue` switches between the sheet and the desktop branch with `v-if` (`Sidebar.vue:33-52`), so the field is unmounted on a phone until the sheet opens. The field is not mounted in the rail. The shell therefore owns the key binding: it passes `keyBindings` to the field for the hint and its listener while the field is mounted, and keeps its own `document` listener for the same bindings that acts only while the field is not mounted. That listener expands the sidebar (desktop) or opens the sheet (phone), waits for the field to mount, and calls its exposed `focus()`.
- Phone (768px and narrower, upstream `useMediaQuery("(max-width: 768px)")`, `SidebarProvider.vue:22`): no sidebar in the flow. The panel fills the viewport with no inset margin, radius or shadow (upstream applies them from `md` only). The header row is 56px with 44px touch targets: the trigger (upstream names it "Toggle sidebar"; the adapter adds `aria-expanded`), the page title (the `title` page prop) in place of the breadcrumbs, a search button, the `bell` slot and the theme toggle. The trigger opens the sidebar as a sheet from the inline start edge.
- Sheet: upstream renders the mobile sidebar inside the vendored `Sheet`, a modal dialog with a focus trap, Escape to close, and an overlay. Its width is 18rem (288px, upstream `SIDEBAR_WIDTH_MOBILE`, set inline inside the vendored file); the mock draws 304px (Q7). Upstream names the dialog "Sidebar" through a visually hidden title and hides the sheet's close button; `OrielShell` draws its own 44px close button named "Close sidebar" in the brand row, phone only. Names follow upstream and the adapter ("Toggle sidebar", "Sidebar", "Close sidebar"), not the mock's "Open navigation", "Navigation" and "Close navigation". Navigation items in the sheet are 44px tall through the adapter's `class` (`max-md:h-11`), not a vendored edit. The search button in the phone header opens the sheet and focuses the field (Q14). Following a link closes the sheet.

### Light and dark

The shell reads only tokens: `--sidebar`, `--sidebar-foreground`, `--sidebar-accent`, `--sidebar-accent-foreground`, `--sidebar-border`, `--sidebar-ring`, `--background`, `--foreground`, `--muted-foreground`, `--border`, `--primary`, `--primary-foreground`, `--radius`, and for coloured badges the tokens the renderer's colour mapping already reads (`../oriel-vue3/src/lib/colorVariant.ts:15-16,35-36,129-134`: gray to muted, danger to destructive, success, warning and info to their own, primary to primary), reused rather than restated. Dark mode is the host's `.dark` class, as everywhere in Oriel (ADR-0010). The mock's dark values differ from light only in token values; the layout is identical. The `oriel-tokens` fallbacks are upstream's `--sidebar-*` values for `:root` and `.dark` (`../oriel-vue3/styles/tokens.css:83-90`, `:118-125`).

Theme toggle: drawn only when the host binds `appearance` (`'light' | 'dark' | 'system'`) with `v-model:appearance`. It is one button that switches between light and dark from the resolved mode (system resolves through `prefers-color-scheme`), named "Switch to dark theme" or "Switch to light theme" by the target state, and emits the new value. The host's own persistence stays authoritative; the shell writes no appearance cookie and touches no class (Q12). (Upstream's provider still writes its own `sidebar_state` cookie, R4.)

### Props, slots and the composable

Props (each a public contract, ADR-0052 D2): `variant` (`'inset' | 'sidebar'`, default `'inset'`), `brandName` (string), `brandSubtitle` (string), `homeUrl` (string, default `/`), `searchUrl` (string; absent means no search), `search` (an object passed through to `OrielGlobalSearch`: `keyBindings`, default `['meta+k', 'ctrl+k']` inside the shell and `[]` to clear, `label`, `placeholder`, `debounceMs`, `keyBindingSuffix`), `appearance` with `update:appearance`, `defaultOpen` (boolean; the host passes its cookie reading for server rendered first paint), `open` with `update:open`, `navigation` (defaults to the composable's value), `breadcrumbs` (defaults to the composable's value), `mountHosts` (default true), `toaster` (`alignment`, `verticalAlignment`), `labels` (an object overriding the shell's own accessible names and chrome strings: "Main", "Breadcrumb", "Skip to content", "Switch to dark theme", "Switch to light theme", "Close sidebar", "Search"; English defaults, so a host localises them as it localises `OrielGlobalSearch`'s `label` and `placeholder`).

Slots: `brand`, `search`, `user` (slot props: `collapsed`, `isMobile`), `header`, `breadcrumbs` (slot prop: the derived trail), `bell`, `default`.

`useOrielNavigation()` returns read only computed values: `groups` (the payload's groups, ungrouped first), `activeUrl` (the matched item's URL, or null), `isActive(url)`, and `breadcrumbs` (the page's trail, or an empty list). It reads `usePage().props` and works outside `OrielShell`, which is what lets a host draw its own chrome from the same data.

### Focus order and accessibility

- Landmarks: the sidebar's `nav` named "Main", the breadcrumb `nav` named "Breadcrumb", and the panel as `main`. Upstream makes the panel itself `main` (`../oriel-playground/resources/js/components/ui/sidebar/SidebarInset.vue:11-20`), so the header row sits inside `main`; the mock drew it outside. Accepted: a `header` inside `main` is not a banner landmark, and the page heading is still the first heading inside `main`.
- A visually hidden "Skip to content" link is the first focusable element and moves focus to `main`.
- Focus order, desktop: skip link, brand link, search field, navigation items in visual order, the user slot, then the header row (trigger, breadcrumb links, bell slot, theme toggle), then content. The DOM order is that order; no `tabindex` above zero.
- `aria-current="page"` on exactly one navigation item, and on the current breadcrumb.
- The trigger carries `aria-expanded` (expanded, or sheet open on a phone), bound through its attributes from the adapter. Upstream's trigger has neither attribute. In the playground's copy the trigger declares no `inheritAttrs: false`, so attributes fall through to its `Button` and no vendored edit is needed (R1 re-checks the renderer's copy; if it does not forward, the missing state is an accessibility defect under rule 2's accessibility ground). On desktop it also carries `aria-controls` naming the sidebar container. On a phone it carries no `aria-controls`: `Sidebar.vue` passes `$attrs` to `Sheet`, not to `SheetContent` (`Sidebar.vue:33`), so an id cannot reach the dialog without an edit.
- The sheet is a modal dialog with an accessible name, focus moves into it on open and returns to the trigger on close, Escape closes it, and content behind it is inert (upstream `Sheet`).
- Every item keeps its label as its accessible name, in the rail too (upstream renders the label visually hidden in the rail, and the tooltip repeats it). An item with a badge is named `"{label}, {badge}"` ("Projects, 12") through the adapter's `aria-label`, in every state, so the value is announced even where the badge is hidden.
- Touch targets in the phone header and sheet are at least 44px.
- Every state passes axe with no violations and no unreviewed incomplete results (ADR-0009 amendment), in light and dark.

## The server side contract

### The statics

One v5 named concern, `HasNavigation`, used by `Resource` and `Page`. Names and defaults beside v5's. v5 facts were re-read at source by stage 0 (the amendment at the end quotes each file and line):

| Member | Oriel | Filament v5 |
| --- | --- | --- |
| `$navigationLabel` / `getNavigationLabel()` | `?string = null`. Resource: falls back to the plural model label in title case, `Str::ucwords(getPluralModelLabel())` (`src/Resources/Resource.php:569-572`), as v5's `getTitleCasePluralModelLabel()`; Oriel has no `titleCaseModelLabel()` switch. Page: falls back to `$title`, then the same headline derivation `getTitle()` uses (`src/Page.php:1928-1934`), read statically because `getTitle()` is an instance method | `?string = null`. Resource: `$navigationLabel ?? getTitleCasePluralModelLabel()`. Page: `$navigationLabel ?? $title ??` the class basename kebabed, spaced and title cased, so `SettingsPage` reads "Settings Page" |
| `$navigationIcon` / `getNavigationIcon()` | `?string = null`, a name in the renderer's icon registry (`registerIcons()`, `resolveIcon()`), so a host registers any Lucide glyph it names | `string \| BackedEnum \| null = null`, a server side icon name from v5's default icon set (documented) |
| `$navigationGroup` / `getNavigationGroup()` | `?string = null` | `string \| UnitEnum \| null = null` (documented) |
| `$navigationSort` / `getNavigationSort()` | `?int = null`, lower first, an unsorted item counting as -1 | `?int = null`, lower first; the navigation item reads a null sort as -1 |
| `$shouldRegisterNavigation` / `shouldRegisterNavigation()` | `bool = true` | `bool = true` (documented) |
| `getNavigationBadge()` | `?string`, `null` by default (no badge) | `?string`, no badge by default (documented) |
| `getNavigationBadgeColor()` | `?string`, one of `danger`, `gray`, `info`, `primary`, `success`, `warning`; anything else throws when the payload is built. `null` draws a neutral badge (Q3, a divergence) | `string \| array \| null = null`; a null colour reaches the badge component, whose default is `primary`, so v5's uncoloured navigation badge is primary. Not ported: the array form (custom shades) and custom registered colour names, which v5 accepts and Oriel refuses |

### Discovery

- Resources: `SearchRegistry::resources()` (`src/Search/SearchRegistry.php:50-62`), the explicit `oriel.search.resources` list or the directory scan, unchanged. Excluded: nested resources (`isNested()`, `src/Resources/Resource.php:187`), since a nested child's index needs its parent record; resources whose `shouldRegisterNavigation()` is false. The URL is `getUrl('index')` (`src/Resources/Resource.php:829`), never the slug, because the application chooses the prefix (`../oriel-playground/routes/web.php:131` registers `UserResource` under `oriel-users`). `getUrl()` ends in `route()` (`src/Resources/Resource.php:449`), which throws `RouteNotFoundException` for a resource whose routes were never registered, and the closure runs on every full visit, so one such resource would break every page. A discovered resource with no registered index route is skipped. A resource the explicit `oriel.search.resources` list names with no registered index route throws when the payload is built, with a message naming the resource and the missing `Resource::routes()` call, as the explicit lists throw elsewhere.
- Pages: every route in the route table whose `methods()` include GET, whose `getControllerClass()` is a subclass of `Page` and whose URI has no required parameter. Excluded: routes carrying the `resource` default (resource pages, which the resource entry already lists; `Resource::routes()` sets it, `src/Resources/Resource.php:744`), subclasses of the four resource page bases, closure routes, routes with a required parameter (the playground's `oriel-owned-projects/{user}`, `../oriel-playground/routes/web.php:318`), pages that do not opt in (Q1), pages whose `shouldRegisterNavigation()` is false. `Page::route()` registers its options GET under the page's class too (`src/Page.php:209-222`); its required `{field}` parameter excludes it. Two GET routes to one page class: the first registered wins. The URL is `'/'.ltrim($route->uri(), '/')`, relative as `getUrl()` is (`src/Resources/Resource.php:823-825`).
- Explicit list: `config('oriel.navigation.pages')`, a list of page classes. Non empty, it replaces the route scan; each entry must be a `Page` subclass bound by a GET route with no required parameter, or it throws with a message naming it, as the search list does (`src/Search/SearchRegistry.php:127`, `:136`). Discovery skips what it cannot use; the list throws, the ADR-0052 asymmetry.
- Cost: one pass over the route table and one reflection check per route, memoised per request as `SearchRegistry` memoises (`src/Search/SearchRegistry.php:68` is its `flush()`). Under `route:cache` the action keeps its controller class string, so the scan works on cached routes, as core's existing route collection reads already rely on (`src/Resources/RelationManagers/RelationManager.php:575-592`); the build proves it with a test over a compiled route collection (Risks, R5).

### Order, groups, active item

- Within a group: `getNavigationSort()` ascending, an unsorted item counting as -1 as in v5 (so before every item sorted at 0 or above), then label ascending. Divergence: v5 breaks a tie by registration order (pages before resources, each in file name order), which its docs call alphabetical; Oriel's registration order is route table and directory scan order, which no author sets, so it breaks the tie by label.
- Ungrouped items come first, in one list with no label. Groups follow, ordered by their first item after sorting, then by group label (Q2 (a)). v5 without `navigationGroups()` orders them the same way except the tie, which it breaks by registration order. A config list standing in for `navigationGroups()` is filed until a host asks.
- Visibility (D7) is applied before ordering.
- Active item: computed in the client from the current URL path, ignoring query and hash. An item is active when the path equals the item's path or starts with it followed by `/`; the longest match wins; an item whose path is `/` matches only exactly. So a resource's item stays active on its create, edit and view pages and on its nested children's pages, which live under the parent's prefix. Not computed on the server, because the prop is skipped on partial reloads and the rule must work for a host's own chrome too. v5's `isActiveWhen()` is not ported.

### Badges

A badge is drawn only for an item whose class overrides `getNavigationBadge()` to return a non null string. With no colour it is neutral, where v5's is primary (Q3 (a), a divergence, as the elected mock draws it). Cost: each such method runs once per full page visit, inside the lazy prop, typically one count query each; never on a partial reload that does not name `orielNavigation`. A visit between pages is a full visit, so the cost is per page view, as v5's is per request. The docs say so, and that caching an expensive count is the author's job. The colour is read only when a badge is present.

### Breadcrumbs

`Page` gains v5's `getBreadcrumbs(): array` (URL keys to labels, the last entry the current page), empty by default. Resource pages derive it. Stage 0 found that v5 draws the longer trail, so by Q9's rule the trail is (b), v5's shape, recorded by the amendment at the end. "The resource crumb" is the plural label in title case (as the navigation label falls back), linked to the resource's index. "The record crumb" is `getRecordTitle()` (`src/Resources/Resource.php:555`), present only when the resource has a record title (`hasRecordTitle()`, `src/Resources/Resource.php:544-547`; v5 omits the crumb otherwise, where Oriel's `getRecordTitle()` would fall back to the model label), linked to the view page when the resource declares one and the reader's `view` policy allows it, else to the edit page when declared and `update` allows it, else unlinked:

- List: the resource crumb, then "List", current.
- Create: the resource crumb, then "Create", current.
- Edit: the resource crumb, the record crumb, then "Edit", current.
- View: the resource crumb, the record crumb, then "View", current.

The page crumbs are translated under `oriel::resources.*`, as ADR-0029 keys its chrome: `breadcrumb_list`, `breadcrumb_create`, `breadcrumb_edit`, `breadcrumb_view` (English "List", "Create", "Edit", "View", v5's English strings).

Nested resources: the trail starts with the parent's chain, outermost first. Each ancestor contributes its resource crumb (linked to its index, built with its own ancestors' parameters) and its record crumb (its record title, or its model label in title case when it has no record title attribute, as v5 does; linked by the same view, then edit, then unlinked rule). The child's own crumbs follow; its resource crumb links to `routeUrl('index')` with the parent record the route names, which `routeUrl()` already fills for every ancestor (`src/Resources/Resource.php:437-449`). Divergence: v5's nested child has no index page of its own, so its resource crumb links to the parent page that hosts the relation; Oriel's child has one.

The trail rides a second reserved page prop, `orielBreadcrumbs`, always sent as a closure so a partial reload skips it; an empty trail is `[]`. A plain page overrides `getBreadcrumbs()`; a host overrides the drawing through the `breadcrumbs` slot. Reserving the name breaks a page whose `extraProps()` already returns `orielBreadcrumbs` (none known); `src/Page.php:1937-1939` suggests a breadcrumb trail as an extra prop, and that doc comment moves to name `getBreadcrumbs()`.

### The payload

`OrielNavigation::share()` returns `['orielNavigation' => fn () => ...]`, which the host spreads into its `share()`. Keys are minimised as on the wire: an absent icon, badge or group label is omitted. The example is an edit page of a resource that declares a view page the reader may open.

```json
{
  "orielNavigation": {
    "groups": [
      { "items": [ { "label": "Dashboard", "url": "/oriel-dashboard", "icon": "layout-dashboard" } ] },
      { "label": "Work", "items": [
        { "label": "Projects", "url": "/oriel-projects", "icon": "folder-kanban", "badge": { "value": "12" } },
        { "label": "Notifications", "url": "/oriel-notifications", "icon": "bell", "badge": { "value": "3", "color": "warning" } }
      ] }
    ]
  },
  "orielBreadcrumbs": [
    { "label": "Projects", "url": "/oriel-projects" },
    { "label": "Apollo", "url": "/oriel-projects/1" },
    { "label": "Edit" }
  ]
}
```

### Reserved names

`Page::__invoke` refuses an `extraProps()` key that the page owns (`src/Page.php:250-284`: `envelope`, `title`, `regions`, `actionScope`, `formScope`). The build adds `orielNavigation` and `orielBreadcrumbs` to that refusal with the same message shape. Inertia merges page props over shared props, so without the refusal a page could shadow the navigation. A hand wired controller is outside the check; the docs name the two keys.

## Amendments this record makes

The build appends each of these to the named record under the repository's convention, a heading `## Amended by ADR-0154 (date)` at the end of the record, leaving the decision text untouched.

**ADR-0010.** The `oriel-tokens` layer (`docs/adr/0010-theming.md:31`) "adds only what is Oriel's to add". It now also ships fallbacks for shadcn's `--sidebar-*` base tokens and their `--color-sidebar*` entries in `@theme inline`, because the shell is Oriel's and draws with them. A host that defines the tokens unlayered still wins, as for the success, warning and info surfaces.

**ADR-0021.** "Attribute based page discovery" (Rejected, `docs/adr/0021-pages.md:97`) is reversed for navigation: the shell is the second consumer the anti ceremony rule asked for. Discovery is a scan of GET routes whose controller extends `Page`, opted into by v5's navigation statics, with an explicit list in config. Filament style panels (`:98`) stay rejected: no `Panel` class, no URL namespace, no plugin registry. The deferred navigation, menus and breadcrumbs (`:109`, and the 2026-09-24 amendment's clause) are decided: navigation and breadcrumbs ship in the Vue owned `OrielShell`, and the user menu is a slot. `Page` gains `getBreadcrumbs()` and two reserved props.

**ADR-0029.** "Panels, navigation" under Deferred (`docs/adr/0029-resources.md:102`) is decided: navigation ships in `OrielShell`, fed by the resource registry; panels stay rejected.

**ADR-0052.** The manifest-not-shell test (`docs/adr/0052-global-search-and-the-registry.md:39`) keeps two of its parts: the registry renders nothing and owns no URL namespace. Its third part, "it claims no navigation", no longer holds: the same list feeds navigation through a gate of its own (`viewAny`, `shouldRegisterNavigation()`, nested resources and resources with no registered routes excluded), while search keeps its own gate. The navigation is drawn by a Vue component outside the envelope, so the Panel rejection the test protected is unchanged. D2's keybinding default (`:53`) and the Rejected entry "A default cmd+k" (`:124`) stand for a bare `OrielGlobalSearch` mounted outside the shell, which still claims none. D2 is amended for the shell: it claims two shortcuts by default, upstream's Cmd or Ctrl plus B (yielded to editable fields), and Cmd or Ctrl plus K passed to its global search (`meta+k`, `ctrl+k`), which a host overrides or clears through the shell's `search` prop (ADR-0154 Q8 (b)). `OrielGlobalSearch` gains an exposed `focus()` and a results panel width prop, both additive and public contract under D2.

**ADR-0100.** "What is Panel-only, and stays refused under every answer" (`docs/adr/0100-the-page-header-doctrine-sitting.md:33`) no longer covers breadcrumbs, and the Panel's definition (`:13`) is read without "breadcrumbs" in its parenthesis; the decision text stays as written. v5 derives them from resource registration under the Panel; Oriel derives them in `Page::getBreadcrumbs()` and the resource pages, sends them as a page prop and draws them in a Vue component, so no Panel gates them. Sub navigation, the render hook injection points and the page table widget bridge stay refused.

**ADR-0139.** D7 (`docs/adr/0139-nested-resources.md:59`) grounds a nested child's `getSubheading()` default on "since Oriel draws no breadcrumb". That ground no longer holds once the shell draws a trail naming the parent. The default stays (Q15 (a)), on the new ground that a host drawing its own chrome may show no trail.

**Rule 2 (`docs/agents.md:13`).** No change. If D8 cannot be met without a vendored edit, the build stops and asks; it does not add a ground.

## Parity rows

Drafted for the build to apply in the same session (rule 5). The parser guard owns the vocabulary; `settled` is used where every remaining v5 member is refused on a stated ground.

- Panel builder (`docs/filament-parity.md:403`), stays `rejected`: "rejected: Oriel has no Panel class, no URL namespace and no plugin registry; the application registers its routes and Inertia's persistent Vue layout owns the shell. The default shell is a Vue component, `OrielShell` (ADR-0154), fed by one shared prop, and owns no PHP state."
- Navigation/sidebar (`:405`), `rejected` to `settled` (Q4): "`$navigationLabel`, `$navigationIcon` (an icon registry name), `$navigationGroup`, `$navigationSort`, `shouldRegisterNavigation()`, `getNavigationBadge()` and `getNavigationBadgeColor()` on Resource and Page; resources from the search registry's discovery, pages found by scanning GET routes to a Page with no required parameter, an explicit `oriel.navigation.pages` list overriding the scan; resources gated by `viewAny`, pages by `canAccess()`; one lazy shared prop, `orielNavigation`, drawn by the renderer's `OrielShell` (Inset sidebar, icon rail, phone sheet) or by a host's own chrome through `useOrielNavigation()`. Divergences: no node on the wire and no PHP state; a page is listed only when it declares a navigation static; a page's label fallback drops a "Page" suffix (ADR-0145); icons and groups are strings, not enums; badge colours are the six named ones, with no custom registered colours and no shade arrays; a badge with no colour is neutral, where v5's is primary; a sort tie is broken by label, not registration order; groups are not collapsible; the active item is matched by URL prefix rather than `isActiveWhen()`; the shell claims Cmd or Ctrl plus B and yields it to editable fields, and passes Cmd or Ctrl plus K to its global search by default. Refused: `NavigationBuilder`, parent items, clusters and sub navigation, top navigation, `$activeNavigationIcon`. Filed: the badge tooltip (Q11)."
- User menu / plugins (`:411`), stays `rejected`: "rejected: the menu's content (identity, profile and logout routes) is the application's, so `OrielShell` offers a `user` slot and draws no default; a plugin registry presupposes the Panel."
- Notification bell (`:342`), stays `rejected`: "rejected: Oriel draws no bell and polls nothing. `OrielShell` offers a `bell` slot in its header, where the documented pattern (a shared unread count plus a badge) goes; the playground demos it."
- New row, Breadcrumbs, `full` or `partial` by the build's result: "v5: `getBreadcrumbs()` on a page, derived on resource pages, `breadcrumbs()` on the panel. Oriel: `getBreadcrumbs()` on Page, derived on the four resource pages and their nested parent chain in v5's shape (resource, record, page crumb), sent as the reserved `orielBreadcrumbs` prop and drawn in `OrielShell`'s header, replaceable by slot. Divergences: no panel switch, a host that does not want them leaves the slot empty; v5 draws the trail in the page header above the heading, Oriel in the shell's header row."
- Narratives, summaries, docs and comments that name the old ground move with the rows:
  - `docs/filament-parity.md:422`, `:425`, `:428` ("claims no navigation"), `:465`, `:531`, `:537`;
  - `docs/parity-summary.md:87` and `:107`;
  - `docs/gap-to-one.md:383` ("Breadcrumbs, sub navigation and navigation items stay refused as panel chrome");
  - `docs/resources/nested.mdx:176` and `docs/resources/overview.mdx:210` ("Oriel draws no breadcrumb");
  - `docs/notifications/database.mdx:274` ("Oriel ships no notification bell"), which gains the `bell` slot;
  - `docs/adr/0029-resources.md:102` (Deferred: "Panels, navigation"), by amendment;
  - `src/Search/SearchRegistry.php:12-15` ("claims no navigation"), `src/Resources/Pages/InteractsWithHeader.php:26-28` ("draws no breadcrumb") and `src/Page.php:1937-1939` (the `extraProps()` doc suggesting a breadcrumb trail);
  - the playground's comment that "Oriel has no shell" (`../oriel-playground/app/Http/Middleware/HandleInertiaRequests.php:40-42`).

## Risks and unknowns

- R1, the vendored copy. Every upstream fact above was read from the playground's `new-york-v4` copy, which is itself edited (see the header). The renderer is `reka-nova`. The build vendors `sidebar` and `breadcrumb` with the CLI, declines every overwrite the CLI offers (`sheet/SheetContent.vue` and `button/index.ts` carry registered edits, `../oriel-vue3/tests/vendored-edits.test.ts:29-38`), and re-reads the listener, the widths, the cookie, the mobile sheet, the trigger's attribute fall through and `SidebarInset` before writing any adapter. A difference that breaks a decision is a stop and ask.
- R2, the shortcut proof (D8). Unproven until the red test exists. Unknowns: whether the rich editor's or the markdown editor's engine stops propagation itself (harmless, the test still holds); whether a host's own window listener for the same chord is starved while a field has focus (accepted, documented). In a plain input or textarea, yielding the chord lets the browser's own Ctrl plus B default run, which some browsers bind to a bookmarks panel; upstream's `preventDefault()` suppressed it. Accepted, documented: the field keeps its platform meaning. The stage 2 unit test first checks that its unit environment implements `isContentEditable`; if not, the browser test is the proof for contenteditable.
- R3, literal rem widths and rule 2. `SIDEBAR_WIDTH` 16rem, `SIDEBAR_WIDTH_ICON` 3rem and `SIDEBAR_WIDTH_MOBILE` 18rem are literal rem (`../oriel-playground/resources/js/components/ui/sidebar/utils.ts:6-8`). In a host whose root is not 16px they draw at the host's root size, the case the `host-root` ground exists for. The desktop pair is set as inline custom properties on the provider (`SidebarProvider.vue:72-75`) and a host can override them through its own `style`, so no edit is needed there. The mobile width is set inline on the sheet inside `Sidebar.vue` (`Sidebar.vue:39-42`) and is not reachable from outside. Accepted, no trial host in this build: restating it in spacing steps is a legitimate `host-root` edit, registered with its proof, when a host shows the drift.
- R4, the `sidebar_state` cookie and first paint. Upstream writes `sidebar_state` on every toggle (`SidebarProvider.vue:34`) and reads `document.cookie` for its default. Client rendered, the first paint is right. Server rendered, the server has no `document`, so the default is expanded and a collapsed reader sees a hydration flash unless the host passes `defaultOpen` from the cookie, which needs the cookie excluded from encryption (the playground does: `../oriel-playground/bootstrap/app.php:20`, `../oriel-playground/app/Http/Middleware/HandleInertiaRequests.php:39`). The docs carry the two host lines. The playground's starter kit sidebar shares the cookie name; harmless, noted.
- R5, route scan cost and route caching. One pass per request over the route table; small, but large applications have thousands of routes. Under `route:cache` the controller class string survives in the action (believed from Laravel's `Route::getControllerClass()`; core already reads the route collection on the same belief, `src/Resources/RelationManagers/RelationManager.php:575-592` and `src/Routing/RouteShadowing.php:21`; unproven on a compiled collection). The test plan proves it. Routes with a domain constraint are listed with a path only URL (accepted, documented).
- R6, mixed shadcn styles. The renderer's `reka-nova` sidebar inside a `new-york-v4` host. ADR-0010 supports the split; only the screenshot review proves the result in both modes.
- R7, partial reloads and the lazy prop. Closed. The client keeps an unrequested prop (D3). The server filters shared props as page props: at inertia-laravel 3.5.1 `PropsResolver::resolve()` merges shared props before filtering and the `only` filter applies to all of them (cited in D3). A region partial reload (`only: ['regions.x']`) also skips the prop. Rule 9 tests still assert both on the wire.
- R8, the 768px edge. Upstream's phone query is `max-width: 768px` while Tailwind's `md` is `min-width: 768px`, so at exactly 768px both apply. Geometry tests avoid that width and the docs name it.
- R9, the search panel in a 16rem column. `OrielGlobalSearch`'s results panel takes the field's width (`absolute … w-full`), about 240px in the sidebar. It must be allowed wider than the sidebar (Q6) and must not be clipped by the sidebar's stacking context or overflow. The width prop added in stage 2 carries it; a stage 3 geometry test proves the panel is neither clipped nor narrower than elected.
- R10, policy calls. One `viewAny` per resource per full visit, run in the lazy closure. A policy with side effects or a slow `Gate::before()` is the application's.

## The build plan

Sizes per ADR-0016's scale. The checkpoint for Q1 to Q15 is answered (2026-11-25); every answer feeds the core stage.

0. Research (S). Done 2026-11-25: the v5 claims re-read at source and this record corrected by the amendment at the end; ADR-0155 written for Q10.
1. Core (M). ADR-0155 first: the list page asks `viewAny` on its GET (Pest: a refusing `viewAny` answers 403 on the list GET, beside an allowing one and a model with no policy that answer 200; the release notes carry the breaking line ADR-0155 drafts; ADR-0155's status set to accepted). Then `HasNavigation` on Resource and Page; the page finder over the route table with its explicit list; `OrielNavigation::share()`; `getBreadcrumbs()` on Page, its four resource derivations and the nested parent chain, with the `oriel::resources.breadcrumb_*` keys; the two reserved prop refusals; config key `oriel.navigation.pages` with a comment block; docs (a new navigation page, the resources and pages pages, `DocsSnippetsTest`); the parity rows, narratives, docs and comments above; the six amendments; the release notes entry and the status. Pest:
   - discovery finds both bindings (`Page::route()` and `Route::get()`) and excludes parameterised, non GET, closure and resource page routes and pages that do not opt in;
   - `shouldRegisterNavigation()` false hides, beside a positive control; a refusing `viewAny` hides a resource and a refusing `canAccess()` hides a page, each beside a positive control; nested resources excluded;
   - a discovered resource with no registered routes is skipped beside a routed one that is listed; the explicit search list naming such a resource throws its named message;
   - sort, label and group order;
   - badge methods not called for an item without one, beside an item whose badge is called and sent;
   - the closure runs once on a full visit (the call counter's positive control) and not at all on an `only: ['envelope']` partial reload; the same pair for `orielBreadcrumbs`;
   - `getBreadcrumbs()` on each resource page kind (list, create, edit with and without a view page, view) and on a nested child, beside a plain page whose trail is `[]`; the record crumb linked to the view page, to the edit page when `view` refuses, unlinked when both refuse, and absent for a resource with no record title;
   - an unsorted item placed before one sorted at 0 and after one sorted at -2;
   - the colour vocabulary refused outside the six names; the explicit list throws on a non Page and on a parameterised page; the reserved names refused in `extraProps()`; the scan on a compiled (cached) route collection; the payload's exact shape, with relative URLs.
   Green bar: `composer test` (both passes), `composer analyse`, `composer format`.
2. Renderer (L). CLI vendor `sidebar` and `breadcrumb` in `reka-nova`, declining every overwrite, zero edits planned, any edit marked and registered in `tests/vendored-edits.test.ts`; `OrielShell`, `useOrielNavigation()`, the editable chord guard reusing an exported `isTyping()`, the shell's search key binding listener, the breadcrumb strip, the theme toggle, the `labels` and `toaster` props; `OrielGlobalSearch` gains an exposed `focus()` and a results panel width prop (both additive, documented as public contract); `--sidebar-*` fallbacks in `oriel-tokens` and `--color-sidebar*` in `@theme inline`; exports in `src/index.ts`; `NOTICES.md` if a dependency is added. Vitest: slots render and replace; the active rule (exact, prefix, longest wins, `/` exact only, query ignored); icon resolution with an unknown name drawing the letter fallback; the chord guard stops propagation for input, textarea, select and contenteditable targets and not for the body (positive control); the listener is removed on unmount; the toggle is absent without `appearance` and present with it; `mountHosts=false` mounts neither host beside the default mounting both; `labels` override every named string; the global search receives `['meta+k', 'ctrl+k']` when the host names no key bindings, the host's own list when it names one, and none when it passes `[]`.
3. Playground (L). Replace `OrielDemoLayout` with `OrielShell`; move the 27 links into statics on the pages and resources (groups chosen to read as the mock); the user row and the bell through slots; `defaultOpen` from the cookie; the comment that Oriel has no shell rewritten. Browser tests, each in light and dark, waiting on observed properties only (rules 12 and 13):
   - D8 red first: in the rich editor, the markdown editor, a text input and a textarea, Ctrl plus B (Meta where the runner's platform uses it) applies bold or inserts the markdown marker and the sidebar's `data-state` stays `expanded`; the positive control with focus on the body collapses it.
   - Geometry (rule 3c), at 1440 by 900: expanded sidebar layout width 256px and the panel's left edge at 256px, its top at 8px, its right gap 8px, radius 12px (the playground's `rounded-xl`), a 1px border; collapsed, the sidebar gap 64px (3rem plus 1rem, upstream inset) and the panel's left edge at 72px; header height 56px; nav item height 32px.
   - Search (R9): the results panel opened from the sidebar field is at least the elected width (Q6), lies wholly inside the viewport, and its bounding box is not clipped by an ancestor (the topmost element at its far corner is inside the panel).
   - Rail search (Q13): activating the rail's search button expands the sidebar and focuses the field; the default Cmd or Ctrl plus K does the same while collapsed, and focuses the field while expanded (Q8).
   - Phone, at 390 by 844: no sidebar in the flow, the panel at the full width with no margin; the header shows the page title; the trigger's `aria-expanded` flips; it opens a dialog 288px wide, items 44px tall, focus inside it, the close button named "Close sidebar" closes it, Escape closes it and focus returns to the trigger; a link closes it; the header's search button opens the sheet and focuses the field (Q14); no horizontal scroll.
   - Trigger on desktop: `aria-expanded` follows the state and `aria-controls` names an element that exists.
   - Skip link: first focusable, and activating it moves focus to `main`.
   - Active item: exactly one `aria-current="page"`, on the resource's item on its edit page (the prefix rule), beside a page with no matching item where none is current.
   - Badges: drawn with text and the link's accessible name is `"{label}, {badge}"` expanded and in the rail; absent on an item without one, whose name is its label.
   - Icon fallback: an item with no icon shows its label's first letter in the rail.
   - Breadcrumbs on an edit page: the elected trail (Q9), the last current.
   - Requests (rule 9): a table sort's partial reload carries `X-Inertia-Partial-Data: envelope` and its response has no `orielNavigation` or `orielBreadcrumbs` key while the sidebar still shows its items; a visit to another page carries both; the theme toggle emits and the host's appearance request is made.
   - Axe with incomplete results reviewed: expanded, rail, phone with the sheet open, in both modes.
   - Screenshot review: `node ../oriel/docs/bin/screenshots.mjs <prefix>` over every page (every shot changes, since the chrome changes), plus new shots for expanded, rail and phone sheet in both modes; each changed image reviewed old against new; projects, users and sessions row counts reported before and after. The whole browser suite runs at the end.
4. Audit (S). An independent review of the delta against this record; mutation checks on the gate (drop the `viewAny` clause), on the list page's `viewAny` (ADR-0155), the active matcher (drop the longest match) and the chord guard (remove `stopPropagation()`), each against committed work, red then restored (rule 7); the chord guard's mutation rebuilds the playground assets before the browser run (rule 8).

Total: L, over three to four sessions.

## Open questions for the maintainer

All fifteen were answered on 2026-11-25; the answers are recorded in the amendment at the end, and the body reads as answered. The questions stay as asked.

One round: none of these depends on another. Each has a recommendation; an unanswered question is restated once in the next round and then defaulted to it.

- Q1, which statics list a page (D2 elected that a page opts in with Filament's statics)? (a) Any of `$navigationLabel`, `$navigationIcon`, `$navigationGroup` or `$navigationSort`. (b) Only `$shouldRegisterNavigation = true`, the narrow form (v5's name with an inverted default). Recommend (a): any static says the author meant the page to be listed, and no inverted default.
- Q2, group order. (a) Derived: groups by their first item after sorting, then by label. (b) A config list, `oriel.navigation.groups`, standing in for v5's `navigationGroups()`, with (a) as the fallback. Recommend (a) now and (b) filed until a host asks.
- Q3, a badge with no colour. (a) Neutral, as the mock draws it (a divergence: v5's badge default is primary, stage 0 confirms it for navigation). (b) Primary, as v5. Recommend (a), recorded as a divergence.
- Q4, the navigation row's status. (a) `settled`, refusing the out list on its grounds (top navigation refused for now on the doubled matrices). (b) `partial`, keeping it in the 1.0 gap. Recommend (a).
- Q5, the resource discovery config's name. (a) Keep `oriel.search.*` as the one resource discovery, documented as feeding navigation too. (b) Rename to `oriel.resources.*` with the old keys as a fallback. Recommend (a): additive before 1.0, no churn.
- Q6, the search results panel's width in the shell. (a) At least 24rem, escaping the sidebar column. (b) The field's width, as today (about 240px). Recommend (a): result titles and details truncate badly at 240px.
- Q7, the sheet width. (a) Upstream's 18rem, no edit. (b) The mock's 304px, a vendored edit with no rule 2 ground. Recommend (a).
- Q8, the search shortcut inside the shell. (a) None by default, as ADR-0052 decided; the playground passes `meta+k` and `ctrl+k`, so the mock's hint shows there. (b) The shell passes them by default. Recommend (a).
- Q9, the breadcrumb trail on resource pages. (a) The elected two items: plural label, then the record title (or the create crumb); the list page shows the plural label alone. (b) v5's believed shape: (a) plus the page's own crumb ("List", "Create", "Edit", "View"). (c) The mock's list trail, "Projects / All projects", with (a) on the other pages. Recommend (a), as elected, unless stage 0 shows v5 draws (b); then (b), recorded by amendment.
- Q10, a resource's list page does not ask `viewAny` on its GET. (a) File it as its own record (v5's list page asks `canViewAny()`). (b) BREAKING: fix it inside this build. What breaks: an application whose policy refuses `viewAny` to a reader who can open the list today gets a 403. Migration: grant `viewAny` where the list should stay open. ADR plan: its own record. Recommend (a): it changes what existing applications can open, which is its own decision.
- Q11, `getNavigationBadgeTooltip()`. (a) File it. (b) Ship it now. Recommend (a): not elected, and a tooltip on a badge is hidden in the rail anyway.
- Q12, the theme toggle. (a) Two states from the resolved mode; choosing "system" stays in the host's settings. (b) A three state menu (light, dark, system), as v5's switcher. Recommend (a), the mock's single button.
- Q13, search in the icon rail. (a) A 32px icon button that expands the sidebar and focuses the field. (b) No search in the rail; the reader expands the sidebar first. Recommend (a): one click to search in every state.
- Q14, search on a phone. (a) A header button that opens the sheet and focuses the field. (b) Search only inside the sheet, reached through the trigger. Recommend (a): search is one tap, as on desktop.
- Q15, a nested child's `getSubheading()` default (ADR-0139 D7), now that the trail names the parent. (a) Keep it: a host drawing its own chrome may show no trail, and the heading area still names whose records these are. (b) Drop it to null, as v5 draws no such subheading. Recommend (a), on the new ground, recorded in the ADR-0139 amendment.

## References

Filament v5: the navigation statics and the badge methods from the v5.1.1 documentation (`docs/06-navigation/01-overview.md`, `docs/03-resources/01-overview.md`), and the six badge colour names from the badge component documentation (`docs/12-components/03-badge.md`), served by context7; panel methods (`sidebarWidth()` 20rem, `sidebarCollapsibleOnDesktop()`, `navigationGroups()`, `collapsibleNavigationGroups()`, `userMenuItems()`, `renderHook()`) and the breadcrumb placement in the page header from research notes, re-read at source by stage 0 (the amendment at the end). Inertia: `@inertiajs/core` 3.8.0 partial merge, read in the renderer's installed copy; inertia-laravel 3.5.1 `PropsResolver`, read in core's installed copy. shadcn-vue sidebar: the playground's vendored `new-york-v4` copy at 53250a3. Builds on ADR-0007 and ADR-0052 (host mounted components), ADR-0009 (axe incomplete gate), ADR-0010 (tokens and the `oriel-tokens` layer), ADR-0021 (pages, partial reloads), ADR-0029 (resources), ADR-0039 (regions), ADR-0100 (the page header doctrine), ADR-0139 (nested resources), ADR-0145 (derived titles), ADR-0146 (`viewAny` in the search gate).

## Amendment (2026-11-25): stage 0, the v5 facts and the maintainer's answers

### The v5 facts, re-read at source

Read on 2026-11-25 from Filament's `5.x` branch at commit 6ae6e466 (74 commits past the newest tag, v5.12.0), through the public repository. The context7 documentation (v5.1.1) says only that items without a sort are "sorted alphabetically" and that `navigationGroups()` orders groups; the source below settles what it leaves out. Nothing in this list stays unconfirmed.

- An unsorted item. `NavigationItem::getSort()` returns `$this->evaluate($this->sort) ?? -1` (`packages/panels/src/Navigation/NavigationItem.php:252-254`), so an item with no sort counts as -1: before every item sorted at 0 or above, after one sorted below -1. The record believed "before sorted items", true only for sorts of 0 and above; corrected in the body.
- The tie order. `NavigationManager::get()` sorts with `sortBy(fn ($item) => $item->getSort())` (`packages/panels/src/Navigation/NavigationManager.php:63`), and Laravel's `sortBy()` is `asort()` (`vendor/laravel/framework/src/Illuminate/Collections/Collection.php:1619`), stable in PHP 8, so a tie keeps registration order. Registration is pages, then page configurations, then resources, then resource configurations (`NavigationManager.php:196-218`), and discovery walks `Filesystem::allFiles()`, which sorts by file name (`packages/panels/src/Panel/Concerns/HasComponents.php:501-554`; `vendor/laravel/framework/src/Illuminate/Filesystem/Filesystem.php:588`). That file name order is what the docs call alphabetical. v5 has no label tiebreak; Oriel's label tiebreak is a divergence, recorded in the body.
- Group order without `navigationGroups()`. The ungrouped group sorts at -1 (`NavigationManager.php:155-157`); every labelled group that `navigationGroups()` does not name sorts at `count($registeredGroups)` (`:177-179`), which is 0 when none are registered. All labelled groups tie, the stable sort keeps the order `groupBy()` met them in (`:64-69`), and that is the order of each group's first item after the item sort. So v5 orders groups by their first item, as Q2 (a) does; only the tie differs (registration order in v5, label in Oriel).
- The breadcrumb trail. A resource page's `getBreadcrumbs()` is the resource crumbs plus the page's own crumb (`packages/panels/src/Resources/Pages/Page.php:333-339`). The resource crumb is `getResourceUrl() => $resource::getBreadcrumb()` (`Page.php:262`), and the resource's crumb is `$breadcrumb ?? getTitleCasePluralModelLabel()` (`packages/panels/src/Resources/Resource/Concerns/HasBreadcrumbs.php:9-12`). The page crumbs are "List", "Create", "Edit" and "View" (`packages/panels/src/Resources/Pages/ListRecords.php:71-74`, `CreateRecord.php:65-68`, `EditRecord.php:74-77`, `ViewRecord.php:51-54`, English strings in `packages/panels/resources/lang/en/resources/pages/*.php`). Edit and view insert the record title between them only when `hasRecordTitle()`, linked to the view page when it exists and `canView()` allows, else to the edit page when it exists and `canEdit()` allows, else unlinked (`packages/panels/src/Resources/Pages/Concerns/InteractsWithRecord.php:73-97`). So v5 draws Q9's (b): "Projects / List", "Projects / Create", "Projects / Apollo / Edit", "Projects / Apollo / View".
- The nested trail. For each ancestor, outermost first, v5 prepends the parent's index crumb and its record crumb: the record title when the parent has one, else its title cased model label, linked view then edit by the same policy rule, else unlinked (`Page.php:264-308`). The child's own resource crumb links to its index URL, which for a nested child is the parent page that hosts the relation (`packages/panels/src/Resources/Resource/Concerns/CanGenerateUrls.php:83-121`), since a v5 nested child has no index page; Oriel's has one, a divergence recorded in the body.
- A plain page's trail. `Filament\Pages\Page::getBreadcrumbs()` is empty unless the page sets `$breadcrumb` (`packages/panels/src/Pages/Page.php:203-227`), as this record has it. The panel's `hasNavigationHierarchyInBreadcrumbs` (default false, `packages/panels/src/Panel/Concerns/HasBreadcrumbs.php:11`) would prepend the navigation group and parent items; off by default, not ported.
- Placement. The page header draws the breadcrumbs before the `h1` (`packages/panels/resources/views/components/header/index.blade.php:37-44`); `breadcrumbs()` defaults to on (`HasBreadcrumbs.php:9`). As the record said.
- `Page::getNavigationLabel()`. `static::$navigationLabel ?? static::$title ??` the class basename kebabed, its hyphens spaced and `ucwords()` applied (`packages/panels/src/Pages/Page.php:409-415`). Confirmed: `SettingsPage` reads "Settings Page" in v5.
- `Resource::getNavigationLabel()`. `static::$navigationLabel ?? static::getTitleCasePluralModelLabel()` (`packages/panels/src/Resources/Resource/Concerns/HasNavigation.php:140-143`), which is `Str::ucwords(getPluralModelLabel())` unless title casing is switched off (`packages/panels/src/Resources/Resource/Concerns/HasLabels.php:82-89`). The record had both columns fall back to the plain plural label; Oriel's plural label is lower case (`src/Resources/Resource.php:531-537`, `:569-572`), so the fallback is now title cased, as v5's. Corrected in the statics table.
- The badge's default colour. `getNavigationBadgeColor()` returns null on resources and pages (`HasNavigation.php:158-161`; `packages/panels/src/Pages/Page.php:433-436`). The sidebar item passes it as `:color="$badgeColor"` (`packages/panels/resources/views/components/sidebar/item.blade.php:112-117`) to the badge component, whose `@props` default is `'color' => 'primary'` (`packages/support/resources/views/components/badge.blade.php:2`), and Blade's compiled `@props` replaces a null with the default (`$$__key = $$__key ?? $__value`, `vendor/laravel/framework/src/Illuminate/View/Compilers/Concerns/CompilesComponents.php:167`). So v5's uncoloured navigation badge is primary, and Q3 (a) is a divergence, as the record said.
- Navigation gates. A resource registers its item only when `shouldRegisterNavigation()`, it is not nested, and `canAccess()` allows (`HasNavigation.php:36-56`), and `canAccess()` is `canViewAny()` (`packages/panels/src/Resources/Resource/Concerns/HasAuthorization.php:35-38`); a resource with no index page yields no item (`HasNavigation.php:63-65`). A page registers when `shouldRegisterNavigation()` and `canAccess()` allow (`packages/panels/src/Pages/Page.php:132-148`). As D7 and Discovery have it.
- Panel defaults. `sidebarWidth` `'20rem'`, `collapsedSidebarWidth` `'4.5rem'`, `isSidebarCollapsibleOnDesktop` false, `isSidebarFullyCollapsibleOnDesktop` false, `hasCollapsibleNavigationGroups` true (`packages/panels/src/Panel/Concerns/HasSidebar.php:11-19`); `navigationGroups` `[]` (`packages/panels/src/Panel/Concerns/HasNavigation.php:18`); `globalSearchKeyBindings` `[]` (`packages/panels/src/Panel/Concerns/HasGlobalSearch.php:23`); `hasUserMenu` true with `userMenuItems()` (`packages/panels/src/Panel/Concerns/HasUserMenu.php:18`, `:36`); `renderHooks` `[]` with `renderHook()` (`packages/panels/src/Panel/Concerns/HasRenderHooks.php:14`, `:19`). Each matches what the record cites.
- Which policy each resource page asks in v5, read for Q10. Every resource page asks `$resource::canAccess()`, that is `viewAny`, on mount and on every later request (`packages/panels/src/Resources/Pages/Concerns/CanAuthorizeResourceAccess.php:9-25`, used by `packages/panels/src/Resources/Pages/Page.php:44`); `ListRecords::authorizeAccess()` itself is empty (`ListRecords.php:68`). Create also asks `create` (`CreateRecord.php:80-83`), edit `update` (`EditRecord.php:107-110`), view `view` (`ViewRecord.php:84-87`).

### The maintainer's answers (2026-11-25)

Every open question is closed. Thirteen follow the recommendation; Q8 and Q10 do not, chosen deliberately.

- Q1 (a): a page is listed when it declares any of `$navigationLabel`, `$navigationIcon`, `$navigationGroup` or `$navigationSort`.
- Q2 (a): groups ordered by their first item after sorting, then by label; the config list (`oriel.navigation.groups`) is filed.
- Q3 (a): a badge with no colour is neutral, a divergence from v5's primary (confirmed above).
- Q4 (a): the navigation row moves to `settled`.
- Q5 (a): `oriel.search.*` stays the one resource discovery, documented as feeding navigation too.
- Q6 (a): the search results panel in the shell is at least 24rem wide.
- Q7 (a): upstream's 18rem sheet, no vendored edit.
- Q8 (b), against the recommendation: the shell passes Cmd plus K and Ctrl plus K to its global search by default, and a host overrides or clears them. ADR-0052 D2 is amended: the shell claims two shortcuts by default, this and Cmd or Ctrl plus B; a bare `OrielGlobalSearch` outside the shell still claims none. Applied to D8, the search props, the build plan and the ADR-0052 amendment above.
- Q9: the rule was "(a) unless stage 0 shows v5 draws the longer trail, then (b)". It does (above), so the trail is (b), v5's: resource crumb, record crumb where the page has one, page crumb. Applied to the Breadcrumbs section, the payload example and the build plan.
- Q10 (b), against the recommendation, BREAKING, inside this build: a resource's list page asks the model's `viewAny` policy on its GET, as v5's does. Its own record is ADR-0155. Applied to D7 and the build plan.
- Q11 (a): `getNavigationBadgeTooltip()` filed.
- Q12 (a): a two state theme toggle.
- Q13 (a): a rail search button that expands the sidebar and focuses the field.
- Q14 (a): a phone header search button that opens the sheet and focuses the field.
- Q15 (a): the nested child's subheading stays, on the new ground recorded in the ADR-0139 amendment above.

### Questions stage 0 leaves open

Raised to the maintainer with the stage 0 report, none of them blocking stage 1's other work:

- S1, whether the default Cmd or Ctrl plus K yields to editable fields as Cmd or Ctrl plus B does. The markdown editor's engine binds Cmd plus K to its link command, and `OrielGlobalSearch`'s document listener fires inside a field today.
- S2, whether ADR-0155's `viewAny` also guards the list page's other endpoints (its reactive twin, export, import and options routes), as v5 asks `canAccess()` on every request to a resource page.
- S3, whether Page and Resource carry v5's `$breadcrumb` static (`getBreadcrumb()`), which renames one crumb without overriding the trail.
- S4, how the navigation row reads `settled` while the badge tooltip is filed rather than refused (Q4 beside Q11).

## Amendment (2026-11-25): stage 1, the core half built

Built on core `main` in four commits, each test proven red before its code: ADR-0155 (the list page asks `viewAny`), the navigation and breadcrumb data, its documentation, and this record's amendments, parity rows and release notes.

- `HasNavigation` (`src/Navigation/Concerns/HasNavigation.php`) carries the seven members of the statics table on `Resource` and `Page`. `Resource::getTitleCasePluralModelLabel()` and `getTitleCaseModelLabel()` are added under v5's names; Laravel 12.0, the floor, has no `Str::ucwords()`, so the title case is that method's body inline.
- `OrielNavigation::share()` (`src/Navigation/OrielNavigation.php`) returns the lazy prop. Pages come from the route table or `oriel.navigation.pages`, resources from `SearchRegistry::resources()`, both as Discovery says. Ordering sorts every item by sort, then label, then group label, and groups in that order, which gives Q2 (a) with the group label as the tiebreak.
- `Page::getBreadcrumbs()` and the resource pages' derivation live in `src/Page.php` and `src/Resources/Pages/InteractsWithHeader.php`, with the four `oriel::resources.breadcrumb_*` keys. `orielBreadcrumbs` is a closure prop on every page; `extraProps()` refuses it and `orielNavigation`, and the wire protocol page lists both as reserved, with a changelog entry.
- Tests: `tests/NavigationTest.php` and `tests/BreadcrumbsTest.php` cover the build plan's Pest list, including the scan over a compiled route collection (R5 is closed: the controller class survives `route:cache`).

Three choices the body left open, made here and named so a reader can overturn them:

- A route counts as binding a page only when it routes to the page's `__invoke` (`Page::route()`'s options GET and any other method are not the page). The body's "controller is a subclass of `Page`" did not say which method.
- A page in the explicit `oriel.navigation.pages` list needs no navigation static. Q1's opt in is the discovery rule; the list is the author naming the page, as `oriel.search.resources` lists a resource with no searchable attributes.
- A discovered page opts in when `$navigationLabel` is declared or any of `getNavigationIcon()`, `getNavigationGroup()` and `getNavigationSort()` answers non null, so a getter override counts as a static. The label is read as declared, since its getter always answers.

What stays for later stages: the drawing (stage 2) and the playground (stage 3). Every document written in stage 1 is worded for the finished build. Its sentences about the shell's chrome (the sidebar, the rail's letter fallback, a badge in the accessible name, the `bell` and `user` slots, `useOrielNavigation()`) become true in stage 2.

Repaired after the stage 1 audit (2026-11-25):

- The route scan is memoised for the process, as `SearchRegistry` memoises its discovery (the Discovery cost line's "per request" was wrong about that registry). Which scanned pages opt in, and the explicit list, are read on every payload, so a navigation getter that answers per request is honoured.
- A page whose route has only an optional parameter is listed at its path without the placeholder, not at the raw uri.
- Tests pin the discovery rules that had none: a resource page, and a page a resource binds with its `resource` default, are never listed as pages; only a route to `__invoke` binds a page; the first of two GET routes wins. The trail is tested two levels deep, and a nested list answers its parent's 404 before its own `viewAny`.
- The `parity-reexamination.md` narrative of the manifest not shell test, missed by the move list, now says the third part is retired.

S1 to S4 stay open. S2 shapes the list page's other endpoints, which stage 1 leaves unasked (ADR-0155's amendment). S3 keeps the new Breadcrumbs parity row `partial`, mapped as a DECIDE row in the gap read. S4 is unchanged: the navigation row reads `settled` with the badge tooltip filed, as Q4 and Q11 answered.
