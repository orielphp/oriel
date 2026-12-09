# ADR-0173: The shell's content width

Date: 2026-12-09
Status: accepted and built (2026-12-09), on the maintainer's election of the same day: the default shell's main area gets a maximum width, 7xl as Filament v5 has it, settable for the whole shell and per page, with a value that means no limit. BREAKING for the look of every application on the default shell.

## Context

`OrielShell` (ADR-0154) drew its page at the full width of the inset. On a wide screen a table or a form then stretched across the whole window, where Filament v5 holds the main area to `Width::SevenExtraLarge` (80rem) and centres it. ADR-0100 recorded that `$maxContentWidth` is page local and only its fallback is the Panel's, and that an application reached it by passing a value through `extraProps()` to its own layout. Oriel has no Panel, so the fallback has to live in the shell.

## Where v5 does the work (read in the v5.11.4 documentation, the source tree was not at hand)

- `docs/05-panel-configuration.md`: `Panel::maxContentWidth(Width|string|null)` restricts the content so it does not become too wide on large screens. The default is `Width::SevenExtraLarge`. The options are the `Width` cases `ExtraSmall` to `SevenExtraLarge`, `Full`, `MinContent`, `MaxContent`, `FitContent`, `Prose` and the `Screen` family.
- `docs/06-navigation/02-custom-pages.md`: a page overrides `getMaxContentWidth()`, or sets `$maxContentWidth`, and the panel's value is the fallback. `Width::Full` is no limit.
- The layout puts the width class on the main content element, so the top bar stays full width.
- ADR-0171 already records `BasePage::getMaxContentWidth()` as the fallback of a simple page's card width.

## Decision

1. **The shell limits its main area.** `OrielShell` takes `maxContentWidth`, a `Width` token, `"7xl"` by default. The renderer wraps the page in an inner element inside `[data-slot="shell-content"]` (`data-slot="shell-content-limit"`), centred, full width of its container and bounded by the token's `max-w` class. The header row stays full width. `"full"` draws no limit.
2. **A page declares its own.** `Page` gains `protected Width|string|null $maxContentWidth = null` and `getMaxContentWidth()`, v5's names, on the base class so every page kind that renders in the shell inherits them, resource pages included. `SimplePage` declared both for its card; they are lifted, not repeated, and its card width is still `getMaxWidth() ?? getMaxContentWidth()`.
3. **How it travels.** A declared width is sent beside the envelope as the page prop `maxContentWidth`, a `Width` value, by `Page::layoutProps()`. It is absent when the page declares none. The shell prefers the page's prop to its own, so a page's value wins over the shell's, as v5's page wins over the panel's. A host that overrides `layoutProps()` calls `parent::layoutProps()`, as `SimplePage` does not need to.
4. **The vocabulary gains `Full`.** `Width::Full` (`'full'`) is v5's no limit. A string that is not a `Width` value is refused with an `InvalidArgumentException` when the page renders. This differs from a simple page's `maxWidth`, which also accepts the class string v5's simple layout puts on its main: a content width is a token the renderer maps, and the shell's wrapper takes no free class. The other `Width` consumers take `Full` as v5 does (a modal, a slide over, a confirmation, a picker menu and an action group dropdown map it to `max-w-full`), except `filtersFormWidth()`, which refuses it with `Width::Screen` and `Width::SevenExtraLarge`: a filters form gains nothing from filling the viewport.
5. **One map in the renderer.** The Width token to `max-w` class map that `OrielSimplePage` held now lives in `src/lib/maxWidth.ts` and serves the simple page and the shell. An unknown token is the class string itself, as the simple page has always treated one. This also fixes `OrielSimplePage` drawing `full` as a class named `full`.
6. **`extraProps()` still wins on the same key.** Extra props are spread after the layout props, so an application that sent `maxContentWidth` through `extraProps()` (ADR-0100) keeps working: the shell reads the page prop whichever way it arrived. Declare the property instead.

## BREAKING

Every application whose layout mounts `OrielShell` now has its pages held to 80rem and centred, where they filled the inset. Nothing else changes on the wire. To keep the old look, pass `max-content-width="full"` to the shell, or declare `Width::Full` on a page. A host with its own layout, which does not mount `OrielShell`, is unaffected and may read the `maxContentWidth` page prop.

## Divergences

- No Panel, so no `Panel::maxContentWidth()`: the shell prop is the panel's setting.
- v5's `MinContent`, `MaxContent`, `FitContent`, `Prose` and the `Screen` family beyond `screen` are not in Oriel's `Width` vocabulary. They are not added here.
- The wrapper is an inner element of `shell-content`, which keeps its padding, not the content element itself.

## Tests

Core: `tests/PageContentWidthTest.php` (declared as a case and as its value, `Full`, absent, a refused class string, a simple page sending `maxWidth` alone) and the `Full` refusal in `tests/TableApiReviewTest.php`. Renderer: `tests/shell.test.ts`, "OrielShell content width" (default 7xl, the shell prop, the page prop winning, `full`, an unknown token). Playground: `tests/Browser/OrielShellTest.php`, "the content limit", which measures the wrapper at 1920px in both modes and a page declaring `Full` spanning the inset.
