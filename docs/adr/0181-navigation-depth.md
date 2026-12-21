# ADR-0181: Navigation depth, slices one and two

Date: 2026-12-21
Status: accepted. Slice 1 (the item builder) built 2026-12-21. Slice 2 (declared and collapsible groups) built 2026-12-21 and recorded below. The maintainer elected, the same day, that groups are collapsible by default as in v5, with `collapsible(false)` per group as the opt out, and approved vendoring the shadcn-vue `collapsible` component. Additive: the `orielNavigation` prop of an application that uses none of this is byte-identical. The design is `designs/navigation-depth.md`, from a read-only scout.

## Context

v5's navigation is a list of `NavigationItem` and `NavigationGroup` objects, which `Panel::navigationItems()` and `Panel::navigationGroups()` extend. Oriel had the statics (label, icon, group, sort, badge) and a URL prefix rule for the active item, and refused `getNavigationItems()`, `isActiveWhen()`, the active icon, custom items, declared groups and collapsing.

## v5 facts, verified against the v5 source on 2026-12-21

1. `getNavigationItems(): array<NavigationItem>` is static on a Page and a Resource. Its default builds the one item the statics describe. `registerNavigationItems()` adds the result to the panel after `shouldRegisterNavigation()` and `canAccess()`.
2. `isActiveWhen(?Closure)` stores the closure. `isActive()` evaluates it. A v5 Page and Resource always set it to a route name pattern, so there is no default rule to compose with: the closure is the whole rule, and an item with none is never active. Oriel has no route name rule, so it keeps the URL prefix rule for an item that declares none, and an item that declares `isActiveWhen()` is active exactly when its closure answers true, outside the prefix match.
3. `activeIcon` applies to the item's icon in the sidebar and in the collapsed rail dropdown: `$item->isActive() ? ($item->getActiveIcon() ?? $item->getIcon()) : $item->getIcon()`.
4. Items sort by `getSort()`, default `-1`, then group by their order of first appearance. A group sorts by its position in `navigationGroups()`: an unlabelled group is `-1`, a declared group its index, an undeclared group `count(declared)`. Group order is therefore independent of item `sort`.
5. A group is collapsible when `collapsible()` says so, else when `Panel::collapsibleNavigationGroups()` says so, which is true by default. `collapsed()` sets both `collapsed` and `collapsible` to its argument. `collapsible(false)` after `collapsed()` makes the group not collapsible, and the sidebar draws it open.
6. A group that holds the active item does not open itself. The collapsed state is stored by label only, so an active item can sit inside a collapsed group.
7. `visible()` and `hidden()` combine: an item is hidden when `hidden` is true or `visible` is false. An item with no url is dropped.
8. `url($url, $shouldOpenInNewTab)` takes the flag as its second argument. `openUrlInNewTab()` sets it alone.

## Decision

1. **`Oriel\Oriel\Navigation\NavigationItem`**, a final builder: `make(string|Closure $label)`, `label()`, `url(string|Closure|null $url, bool|Closure $shouldOpenInNewTab = false)`, `openUrlInNewTab()`, `icon()`, `activeIcon()`, `group()`, `sort()`, `badge($value, $color = null)`, `badgeTooltip()`, `visible()`, `hidden()`, `isActiveWhen(?Closure)`. Every closure resolves through the container when the navigation is built, once per full visit. `toArray()` is the wire item, or null for a hidden item or one with no url.
2. **`getNavigationItems()`** on a Page and a Resource, default as v5's: one item from the statics, with the badge, its color and its tooltip read lazily so an unlisted item still asks nothing. `$activeNavigationIcon` and `getActiveNavigationIcon()` join the statics. `getNavigationUrl()` is the item's url: a resource's list, a page's routed path. The gates (`shouldRegisterNavigation()`, `viewAny`, `canAccess()`) still apply to the class as a whole.
3. **`Oriel::navigationItems(array $items)`** registers custom items through `Support\Registrations`, so a package registers from its service provider and a registration made during a request ends with it. Custom items sort with the rest.
4. **Wire keys**, each omitted when unused: item `activeIcon?`, `active?: bool` (present only when `isActiveWhen()` was declared), `external?: true`.
5. **Renderer.** `activeNavigationUrl()` leaves out an item that carries `active`. An item is current when `active` is true, or, with no `active` key, when its url is the active url. The active icon replaces the icon on a current item, in the sidebar and the top bar. An external item draws a plain anchor with `target="_blank"` and `rel="noopener"`, never an Inertia `Link`, and `navigableUrl` still refuses a script url.
6. **The badge color check moved** from `OrielNavigation` to `NavigationItem`, so a custom item is held to it. `NavigationItem::BADGE_COLORS` replaces `OrielNavigation::BADGE_COLORS`.

## Slice 2

7. **`Oriel\Oriel\Navigation\NavigationGroup`**, a final builder: `make(string|Closure $label)`, `label()`, `icon()`, `collapsed(bool|Closure = true)` (implies collapsible, as v5's), `collapsible(bool|Closure|null = true)`. `Oriel::navigationGroups(array)` takes groups or plain labels, and `Oriel::collapsibleNavigationGroups(bool|Closure = true)` is the panel wide switch. Both register through `Support\Registrations`.
8. **Order.** Declared groups come first in the order declared, then the groups only items name in the order their items gave. The ungrouped list stays first. A declared group with no visible items is left out. This is v5's order, whatever the item sort.
9. **Wire keys**, each omitted when unused: group `icon?`, `collapsed?: true`, `collapsible?: false`. `collapsible: false` is sent when the resolved value is false, either the group's own or the panel wide one. An application that declares nothing and leaves collapsing on sends nothing new.
10. **Sidebar.** A labelled group that is not `collapsible: false` draws its heading as a button (`SidebarGroupLabel` over the vendored `CollapsibleTrigger`) with the group icon, the label and a chevron, and its items in a `CollapsibleContent`. The button carries `aria-expanded` and `aria-controls`. The vendored `collapsible` component was added with `npx shadcn-vue@latest add collapsible`: four files under `src/components/ui/collapsible/`, no classes of its own, so `migrate rtl` had nothing to rewrite.
11. **State.** `useStorage` under `oriel.shell.collapsedGroups`, a map of label to the reader's choice. A group the reader never toggled follows the server's `collapsed`; a reader's choice, open or closed, beats it. A group that is not collapsible ignores storage. A closed group that holds the current item stays closed, as in v5 (fact 6).
12. **First paint.** Inertia server side rendering is not supported (`introduction/installation.mdx`), so the shell renders only in the browser. `useStorage` reads localStorage while the component sets up, before the first paint, so a closed group never draws open and then closes. There is no hydration to disagree with.
13. **Rail and top bar.** The icon rail draws every group's items whatever was folded, because it has no room for a header, and the top navigation draws labelled groups as menus. Neither is a collapsible.
14. **Side effects of the vendoring command**, undone by hand: the CLI raised `reka-ui` and `@lucide/vue` in `package.json` and the lockfile and added a Google Fonts `@import` to `styles/tokens.css`. None was approved, so the manifests, the lockfile and the stylesheet were restored and `node_modules` reinstalled from the lockfile.

## Divergences from v5

- `isActiveWhen()` is the only way to say what is active beyond the URL prefix rule. v5's default is a route name pattern, which Oriel's URL based shell cannot ask in the browser.
- Closures take no v5 `$get`-style injection beyond what the container resolves.
- `extraSidebarAttributes()` and `extraTopbarAttributes()` on a group are not built. The collapsed state is in localStorage by label, where v5's is Alpine's `$persist` under `collapsedGroups`, so the two do not share it.
- A group takes no enum, only a label, and `navigationGroups()` takes no enum class.
- The collapse has no height animation: the content mounts and unmounts.
- Clusters are not built, and a sub navigation item that names a parent item throws where v5 nests it (amendment, slices 3 and 4). Parent items in the sidebar and the top bar are built, as is a plain page's sub navigation.

## Tests

Core: `tests/NavigationItemsTest.php` (canonical form, omitted keys, closures at payload time, custom items registered and ordered, hidden items and emptied groups, active icon, many items from one page, `active` only when declared, a registration ending with its request, no new key unprompted) and the existing `tests/NavigationTest.php` unchanged, which pins the byte-identical prop. Core slice 2: `tests/NavigationGroupsTest.php`. Renderer: `tests/navigation-items.test.ts` and `tests/navigation-groups.test.ts`. Playground: `tests/Feature/NavigationDepthTest.php` and `tests/Browser/OrielNavigationDepthTest.php` (one flow across a real visit, and one that folds a group by keyboard, reloads, measures the closed group and scans axe in both states).

## Amendment 2026-12-21: slices 3 and 4

### v5 facts, verified against the v5 source on 2026-12-21

15. **Parent items.** `$navigationParentItem` is the parent's label. After the items are grouped, each group is split into items with no parent, keyed by label, and children; a child is attached to the item of its own group with that label. A child whose parent is missing, in another group, or itself a child is dropped without a word. An item that has children and no icon throws a `LogicException`. An item with no url is kept when it has children.
16. **Parent items collapse.** The sidebar draws a parent's children only when the parent is active or one of its children is active. A parent holding the active child is not itself active, it only carries a has active child mark. There is no toggle.
17. **Top bar and rail dropdown.** A labelled group's menu lists each parent followed by its children in one list, with a divider before and after the block. An ungrouped top bar item draws as a plain link and its children are not reachable.
18. **Sub navigation.** `getSubNavigation()` is an instance method returning items or groups, empty unless the page is clustered. `getSubNavigationPosition()` is static: the page's own `$subNavigationPosition`, else the cluster's, else the panel's. Items without a group draw first, then each group in the order its first item gave, items sorted by sort. A sub navigation item may have a parent item as well.
19. **The phone layout is a dropdown, not a select.** Below `md` (768px) the page draws a button whose label is the active item and whose menu holds the groups, with group labels as menu headers and every item a link. It draws for every position, above the page header. At `md` and up the start and end positions draw a sidebar and the top position draws tabs. The two phone hook slots wrap the button. (v5's phone menu reads the badge, icon and url of the parent item for every child entry, a defect not copied.)
20. **The sidebar's fully collapsible desktop mode** is the panel's `sidebarFullyCollapsibleOnDesktop()`, which hides the sidebar completely rather than to an icon rail. v5 draws a topbar button to open it again.

### Slice 3, parent items

21. **`NavigationItem::parentItem(string|Closure|null $label)`** and `$navigationParentItem` with `getNavigationParentItem()` on a Page and a Resource. The default `getNavigationItems()` passes it. A page that declares only a parent item is listed.
22. **Wire key**, omitted when unused: item `children?: item[]`, one level. An application that nests nothing sends a byte identical prop.
23. **Misconfiguration throws** an `InvalidArgumentException` naming the item, the parent and the group: no such label in the group, the label exists in another group (the message names it), the parent is itself a child, or the parent has no icon (v5's one throw). Where v5 drops the child silently, Oriel stops the page, because a navigation entry that vanishes is a defect nobody sees.
24. **Sidebar.** The vendored `SidebarMenuSub*` parts draw the children under the parent, only while the parent or a child is current (fact 16). The vendored classes are already logical (`border-s`, an `rtl:` offset), so the indent follows the page direction with no override. The parent link carries `data-has-active-child` and a medium weight. The icon rail hides the sub menu through the vendored `group-data-[collapsible=icon]:hidden`, so only the parent shows there, where v5 shows a group dropdown.
25. **Current rule.** A parent is current when it matches and no child is. Children join the longest prefix match, so a child url wins over its parent's. This holds in the top bar too.
26. **Top bar.** A labelled group's menu lists a parent with its children as one block between separators (fact 17). An ungrouped parent draws as a menu button with the parent as its first entry, where v5 leaves the children unreachable.

### Slice 4, sub navigation depth

27. **`Page::getSubNavigation()`** returns a list of `NavigationItem` and `NavigationGroup`, none by default, and a static `Page::getSubNavigationPosition()` reads `$subNavigationPosition`, else `Start`. A plain page that returns `withHeader($body)` from `content()` draws a `sub-navigation` node around its body when the list is not empty. A resource's record pages take the page's `$subNavigationPosition` when it is set, else the resource's, as before.
28. **`NavigationGroup::items(array $items)`** holds a group's items for a sub navigation, as v5's does. The sidebar ignores them: its items name their group with `NavigationItem::group()`.
29. **Wire keys**, each omitted when unused: sub navigation item `group?: string`, `badge?: {value, color?, tooltip?}`. An item's `activeIcon` and `external` are dropped, since a sub navigation draws one icon and opens in place. The items arrive ordered as v5 orders them: items without a group, then each group in the order of its first item, items sorted by `sort()`. The renderer groups runs of one label, so the server owns the order.
30. **Active.** An item that declares `isActiveWhen()` is active by its answer. Any other is active when its path equals the request's, where a record page's item is marked by the page class as before.
31. **Misconfiguration throws.** A sub navigation item that names a parent item throws an `InvalidArgumentException`. Sub navigation parent items are not built.
32. **Phone.** The aside, with its list and the hooks inside it, draws from `md`. Below `md` a button named for the active item (the list's label when none is active) opens a menu: each group's label as a header, every item a link with its own icon, badge and url, the active one `aria-current`. This is v5's dropdown. v5's mobile menu reads the badge, icon and url of the parent item for each child entry, which is a defect, so Oriel does not copy it. The `mobile-before` and `mobile-after` slots wrap the button, as v5's two hooks do. The menu is not modal, as every other dropdown in the renderer, so the page behind stays visible to assistive technology.
33. **Breakpoint.** The sub navigation used `lg` for both the column and the stacked layout. It is `md` now, v5's. A tablet shows a column beside the content at 768px, where the page was stacked before. Aligned as an accidental difference, not a decision.
34. **Top position and groups.** A group in the top row draws its label as muted text before its items with a rule before each group after the first. v5's top tabs were not read for groups, so this is Oriel's own drawing.
35. **Fully collapsible desktop sidebar (D9).** The shell takes `sidebarFullyCollapsibleOnDesktop`, which draws the vendored sidebar with `collapsible="offcanvas"`, so a closed sidebar leaves the layout entirely where the default shrinks to an icon rail. The top bar trigger is unchanged and opens it. It is a shell prop, as `topNavigation` is, so core carries nothing.
