# ADR-0177: Top navigation and right to left in the shell

Date: 2026-12-10
Status: accepted and built (2026-12-10), on the maintainer's instruction to build what is not blocked for a technical reason. Additive: a new `OrielShell` prop and a direction the shell now follows. Renderer commit 25b7cdf, playground commit 553f199

## Context

The parity row for navigation listed top navigation as refused and right to left as a known limit of the shell, "since the vendored sidebar places itself by physical sides". Both were checked against the code before building.

v5's `Panel::topNavigation()` replaces the sidebar with a top bar. A group becomes a dropdown, ungrouped items stay links, and a phone falls back to the sidebar drawer. Oriel has no Panel, so the switch is a prop of the shell.

Right to left was blocked by assumption, not by rule 2 of `docs/agents.md`. The vendored sidebar and sheet take a physical `side` of `left` or `right` (the sidebar's `left-0` and `right-0` follow that prop, and the sheet's slide follows `data-side`), so the adapter can choose the side from the document's direction. The vendored files stay byte identical.

## Decision

1. **`topNavigation` on `OrielShell`**, false by default, named after v5. The bar draws the brand, the navigation, global search, the bell, the theme button and the user menu. An ungrouped item is a link. A labelled group is a vendored dropdown menu button. Icons, badges, badge colors, badge tooltips (as the link's accessible description) and the current mark are the sidebar's, and a group holding the current item is marked. The navigation is a `nav` named by the `main` label inside a `header` that is not inside `main`.
2. **A phone keeps the sidebar sheet**, opened from a trigger in the bar, as v5 does below its breakpoint. The switch is the vendored provider's 768px breakpoint, where v5 switches at its `lg` breakpoint.
3. **Placement differs from the sidebar.** The breadcrumb trail moves from the header to the top of the page content, where v5 draws it. The `user` slot draws in the bar with `collapsed` true. A list too long for the bar scrolls sideways, which v5's own overflow handling was not checked against.
4. **Right to left follows `dir` on `<html>`**, observed at run time, with no prop. `useInlineSides()` (`src/composables/orielDirection.ts`) gives the `side` of the sidebar, its phone sheet and the notifications panel. `OrielShell` wraps its tree in reka's `ConfigProvider` with the same direction, because reka's menus place themselves by the `dir` they are given and read the page's only through it. This also gives every reka widget inside the shell the page's direction.
5. **Three vendored parts that place themselves physically are overridden from the adapter through `class`**, not edited: the inset's `ml-0` margins (`rtl:ms-0!`, `rtl:me-2!` and the collapsed `rtl:ms-2!`), the menu badge's `right-1` (`rtl:right-auto rtl:left-1`) and the trigger and breadcrumb chevrons, which upstream marks `cn-rtl-flip` for a migration this repository does not run (`rtl:[&_svg]:rotate-180`). The rail's tooltip is `side="right"` in the vendored file and flips by collision, which the browser test measures.

## Divergences from v5

- The 768px breakpoint (decision 2) and the sideways scroll (decision 3).
- v5 has `extraTopbarAttributes()` on a navigation group and collapsible groups. Oriel has neither `extraTopbarAttributes()` nor, at the time, collapsible groups, which ADR-0181 built for the sidebar.
- `dir` is read from the `html` element only.

## Tests

Renderer: `tests/shell.test.ts` (top navigation: no sidebar, header outside main, links and menus, icons, badges, tooltip description, current marks, slots, phone sheet; right to left: sides, live change, sheet and panel sides, reka direction, the overrides). The reka direction test was proven red by pinning `dir="ltr"`. Playground: `tests/Browser/OrielShellTopNavigationTest.php` measures the bar's geometry, a menu's position under its button and from the inline start, the sidebar, rail, tooltip, phone sheet and notifications panel by painted position, and scans each state with axe in both modes. Removing the inset overrides fails it (0 matches expected 8).

## Doubts

- The search field's key hint reads `K⌘` in right to left, a bidi ordering of the field's own text that this record leaves alone.
- At widths between 768 and about 1100px with many groups the bar scrolls sideways. A measured overflow menu would be the next step.

## Amendment, 2026-12-10: page content follows the direction

The first record mirrored the shell only. Page content now follows the document's direction too.

- Oriel's own components use logical sides (`ms-`, `pe-`, `text-start`, `border-s`, `rounded-e`, `end-`). A test in the renderer reads every source file outside the vendored `ui` tree and fails on a physical utility, with an allowlist that gives a reason per entry and a count of the files it read. A token with an `rtl:` variant is a deliberate flip and passes.
- Icons that point along the inline axis carry shadcn's `cn-rtl-flip` marker, which the vendored files ship unconverted. One unlayered rule in `styles/oriel.css` mirrors every marked icon, vendored or not, on a right to left page.
- The vendored files that draw a part on a physical side are mirrored by `data-slot` rules in the same stylesheet, so no vendored file changes: select and menu item padding and check marks, the switch thumb, the alert action, the native select, the calendar caption and the field description. The slide-over passes the shell's `side`, so a right to left page opens it from the left.
- Reka's menus, selects and popovers place themselves by the direction they are given. Every `OrielNodeRenderer` now provides it once, unless a root above already did, by running reka's own provider setup rather than rendering the provider, which would be a fragment that takes the tree's root element and its fallthrough attributes. The shell keeps its own provider for chrome outside a tree. Reka does not export the provide half, so this leans on the provider's setup function and a renderer test pins it.
- Keys that move along the inline axis (the editor toolbar, global search cells, the column manager's move keys) mirror in right to left.
- The toaster's `start` and `end` follow the direction, and its default alignment is now `end`, which is the right edge in left to right as before. `left` and `right` stay physical.
- A table's checkbox column restores its end padding with an `rtl:` pair beside the vendored physical rule. Charts and the image editor's move and rotate buttons stay physical on purpose.

Not built: sticky table columns did not exist in Oriel, so there was no pinned side to mirror (amended 2027-01-01: `Column::sticky()` pins a column to the start edge, which mirrors in a right to left page). The vendored button, badge and tabs classes that pad around `data-icon` on a physical side are not reached, because Oriel's adapters do not set that attribute. Upstream shadcn-vue ships `migrate rtl`, which rewrites these classes in place and replaces the marker with `rtl:rotate-180`. Re-vendoring is a download, so it is left as an option.

The sweep behind this amendment, from the committed renderer change: 24 physical utility sites in Oriel components became logical sides, 8 groups mirror by an `rtl:` variant, the `cn-rtl-flip` marker or an `isRtl` key check, and 9 groups stay physical on purpose (charts, pinned row coordinates, the image editor's picture directions, v5's `left` and `right` alias names, hotkey names, merge tag pointer coordinates, native date and number inputs, phone number text and `-space-x-` that Tailwind v4 already compiles to inline margins). 9 vendored groups are mirrored by `data-slot` rules and 9 more are not reached: padding around `data-icon` on button, badge and tabs, the vendored button group's rounding, the pager's `pl-1.5!` and `pr-1.5!`, `data-inset` menu items, vertical tabs, slide in animations, the default close buttons of Sheet and Dialog, and the sidebar rail, menu action and sub menu parts. Context7 on 2026-12-21: upstream shadcn-vue ships `npx shadcn-vue@latest migrate rtl [path]`, which sets `rtl: true` in `components.json`, rewrites physical classes to logical ones and adds `rtl:` variants. It was not run here, because it rewrites the vendored files.

## Amendment, 2026-12-21: the vendored files are migrated to logical classes

The maintainer approved the download and the rewrite as its own build. In the renderer, `npx shadcn-vue@latest migrate rtl --yes` ran with the installed CLI, shadcn-vue 2.9.0. It resolved to the local binary, so nothing was downloaded and `package.json` did not change. It set `rtl: true` in `components.json`, so a later `add` emits right to left aware files too. The vendored files are now the output of `add` plus `migrate rtl`, and rule 2 of `docs/agents.md` says so.

- 45 files under `src/components/ui` were rewritten, and every change but one is a physical to logical class swap or an `rtl:` variant. The exception is a defect in the migration: it cut the class on `AlertDialogTitle` at `group-has-data-[slot=alert-dialog-media]`, dropping `/alert-dialog-content:col-start-2`. That class is restored by hand, marked `oriel edit` and registered in `tests/vendored-edits.test.ts` as a defect repair. The seven earlier registered edits are unchanged and still hold.
- Removed from `styles/oriel.css`: the `cn-rtl-flip` rule and every `data-slot` rule (text alignment, select and menu item padding, the check marks, the alert action and padding, the native select, the shortcut, the field error and the calendar caption). The vendored files now do each of these. Oriel's own icons that point along the inline axis use `rtl:rotate-180`, and the editor toolbar's mirrored icons use `rtl:-scale-x-100`.
- Kept in `styles/oriel.css`: the switch thumb rules. Upstream leaves the thumb's `translate-x` physical.
- The blocked list in the sweep above is closed except for what upstream still draws on a physical side: the sheet's `side` classes (the `side` prop itself is physical, so the shell passes `start` on a phone and `left` on a desktop), the switch thumb, the sidebar rail, the `pr-8` in `sidebar/index.ts`, the vertical tabs underline (upstream's `data-vertical` variants never match reka's `data-orientation`, so they are dead in both directions), the alert dialog header's `text-left` (the confirmation dialog passes `text-start`) and the calendar grid's `space-x-1`. Each entry in the physical direction test's allowlist carries its reason, and the test now reads `src/components/ui` too.
- Two Oriel overrides were removed because the migrated parts make them redundant: the badge and inset margin pair in the shell chrome, and the submenu chevron override in `OrielMenuItems`. The second was a regression of the first amendment, which pushed the chevron off the row end in left to right.

Proof: the renderer test files assert the new classes, and `tests/Browser/OrielRtlContentTest.php` measures the formerly blocked parts in the playground (pager button padding, button group rounding, select item padding and check position, calendar caption padding, confirmation dialog header alignment, switch thumb travel and the select popover offset against its left to right twin). Against the pre migration build, 13 of those 29 tests failed. The button group, switch, select item and calendar caption assertions already passed before, because Oriel's own logical classes and the stylesheet rules covered them, so those are regression guards. The left to right screenshots, 562 images in both modes, are unchanged apart from the submenu chevron fix above and the right to left shell shot.
