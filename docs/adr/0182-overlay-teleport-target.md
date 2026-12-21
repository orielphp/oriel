# ADR-0182: The overlay teleport target

Date: 2026-12-21
Status: accepted and built 2026-12-21.

## Context

Dialogs, slide-overs, popovers, select lists, dropdown menus and tooltips are drawn by reka-ui portals, and every vendored portal in the renderer passes no target of its own, so each attaches to `body`. An app that themes an area by redefining tokens on a wrapper therefore lost them on every overlay, and the only advice was to move the class to `body`, which themes the whole page.

## Facts verified in the installed reka-ui 2.11.0

1. A portal's target is its own `to`, else the nearest `ConfigProvider`'s `teleportTo`, else `body`. `teleportTo` was added in reka-ui 2.10 and takes a selector or an element.
2. A nearer `ConfigProvider` replaces the context wholesale. It does not merge with the one above it.
3. The shell renders its own `ConfigProvider` for the direction, so it would shadow an app provider above it and reset the target to `body`. The shell-less path runs the provider's setup through `provideDirection()` only when no provider exists above.
4. No vendored file or adapter passes `to`, so the provider is the one seam. The files rewritten by the right to left migration keep that property, and no vendored edit was needed.

## Decision

`createOriel({ teleportTo })` takes a selector or an element and provides it to the app. The shell and `provideDirection()` hand it to reka's provider. With no option, the shell reads an outer provider's target so it does not reset it, and everything stays on `body` otherwise. The option is additive and costs nothing unset.

Proof: renderer tests cover the dialog, popover and menu for a selector, an element, no option, the shell-less path and an outer provider. One playground browser flow sets a token on the wrapper and checks a dialog and a select inside it take the computed value while a body-level probe does not, that focus stays trapped, that Escape closes the select and then the dialog, that the dialog stacks above the page and that a right to left document mirrors it.

## Consequences

The theming page documents the traps. A `transform`, `filter` or `will-change` on the wrapper makes it the containing block for fixed positioning, and a stacking context on it caps the overlays at its level. The target must exist when an overlay opens. A toast is not teleported and still takes the tokens of where `OrielToaster` is mounted.
