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
- v5 has `extraTopbarAttributes()` on a navigation group and collapsible groups. Oriel has neither (the parity row already refuses collapsible groups).
- `dir` is read from the `html` element only.

## Tests

Renderer: `tests/shell.test.ts` (top navigation: no sidebar, header outside main, links and menus, icons, badges, tooltip description, current marks, slots, phone sheet; right to left: sides, live change, sheet and panel sides, reka direction, the overrides). The reka direction test was proven red by pinning `dir="ltr"`. Playground: `tests/Browser/OrielShellTopNavigationTest.php` measures the bar's geometry, a menu's position under its button and from the inline start, the sidebar, rail, tooltip, phone sheet and notifications panel by painted position, and scans each state with axe in both modes. Removing the inset overrides fails it (0 matches expected 8).

## Doubts

- The search field's key hint reads `K⌘` in right to left, a bidi ordering of the field's own text that this record leaves alone.
- At widths between 768 and about 1100px with many groups the bar scrolls sideways. A measured overflow menu would be the next step.
