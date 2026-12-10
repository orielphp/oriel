# ADR-0178: Custom colors as CSS tokens

Date: 2026-12-10
Status: accepted and built (2026-12-10), on the maintainer's decision. Additive: no wire change, no change to a builder and no registration call. Renderer commit 2009b0b, playground commit 454a9de

## Context

Every component that takes a color accepted six names, and the renderer fell back to the default with a development warning for any other. v5 lets an app register its own colors in PHP with `FilamentColor::register()`, as a shade array from 50 to 950 or one hex value it expands (checked against the v5 styling and colors documentation). Oriel's renderer cannot mint a class for a name it meets at run time, because the host's Tailwind reads class literals from the renderer's `dist` and nothing else.

## Decision

1. **CSS tokens only.** An app, or a package, declares `--color-<name>` and `--color-<name>-foreground` on `:root`, with its own values under `.dark`, and `->color('<name>')` works on every component that takes a color. No JavaScript registration and no PHP registration. The name travels as written and PHP does not validate it.
2. **Mechanism.** `customColorClass()` in the renderer (`src/lib/customColor.ts`) returns a class `oriel-color-<name>` for a name whose token exists, and inserts one rule for that name into a constructed stylesheet: `--oriel-color`, `--oriel-color-foreground` and `--oriel-color-text`, each a `var()` of the app's token. A constructed stylesheet is used because a content security policy that blocks inline style elements allows it. The literal utilities in `colorVariant.ts` read those three fixed properties (`bg-(color:--oriel-color)`, `text-(color:--oriel-color-foreground)`, `text-(color:--oriel-color-text)` and the tint pair), so Tailwind finds every class in `dist` and `check:classes` guards them. Inline custom properties on each element were the alternative. They would change the return type of about twenty class helpers and every component that calls one, where a class string needs no new plumbing.
3. **Optional text token.** `--color-<name>-text` serves text and icons and falls back to `--color-<name>`, as the built-in `warning` has `--warning-text`. A missing foreground token falls back to `--primary-foreground`.
4. **Strict name pattern.** The name becomes part of a CSS property name, so only lower case letters and digits joined by single dashes, starting with a letter, are accepted. Any other name is treated as unknown. A hostile matrix and a positive control are in `tests/customColor.test.ts`.
5. **A missing token** is detected with one `getComputedStyle` read of the root for `--color-<name>`, repeated until the token is found and then remembered. A name with no token draws exactly what an unknown name drew before, with the same development warning, so the six built-in names and every unknown name draw as before.
6. **Surfaces reached.** Badge, action, wizard control, toggle button, filter chip and confirmation surfaces (solid), tag chip, text, icon, entry and table cell colors, stat and field hint colors, menu item tint, container icon, callout and navigation badge tint, modal icon, notification icon color, toggle and toggle column track, and chart colors.

## Divergences from v5

- CSS tokens where v5 registers a shade array in PHP. Oriel has no generated shades and no `Color::hex()` expansion.
- The surface, foreground and optional text tokens are three values where v5 derives a ramp.
- Three places stay closed sets that PHP validates and throws on: `getNavigationBadgeColor()` (`OrielNavigation::BADGE_COLORS`), a notification `status()` and a callout `status()`. The renderer draws a custom color on a navigation badge if the wire carried one, but core refuses it first. Widening it is a change in core `src/`.

## Tests

Renderer: `tests/customColor.test.ts` (class strings per surface, the one rule per name, the text token's fallback, a missing token behaving as before with the same warning, sixteen hostile names beside a positive control). Playground: `tests/Browser/OrielCustomColorTest.php` (computed `background-color` and `color` on a badge, a button, text and a table cell in both modes, `ember`'s text token winning, `ghost` falling back, axe on the state).

## Doubts

- A token declared on an element other than the root is not seen.
- A token that is added to the page after the renderer first met its name draws the default until the next render of that name.

## Amendment (2026-12-10): the navigation badge takes a color you define

The line that names `getNavigationBadgeColor()` among the closed sets (`docs/adr/0178-custom-colors-as-css-tokens.md:23`) no longer holds. `OrielNavigation` accepts the six names or a name matching `^[a-z][a-z0-9]*(-[a-z0-9]+)*$`, the shape the renderer draws, and throws on anything else with a message that names both. The notification and callout `status()` stay closed: they are statuses, not colors. A search of `src/` for other places that refuse a color name outside the six found none: the only other color check is `FileUpload`'s `isColor()`, which validates a CSS color for the image editor's fill and is unrelated. Tests: `tests/NavigationTest.php`, red first with nine failures.
