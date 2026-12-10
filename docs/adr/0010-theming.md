# ADR-0010: Theming and tokens v1

Status: accepted

Date: 2026-07-15

## Context

Two earlier records left a shaped hole that this one fills. ADR-0003 settled that the renderer ships class names only and leans on the host to supply the shadcn-vue semantic token values those classes reference, and it explicitly deferred a shipped fallback token layer to a theming record. ADR-0008 named a shared Filament colour vocabulary of six names, rendered `primary`, `danger`, and `gray`, and deferred `success`, `warning`, and `info` to "the theming ADR, which owns the token layer those surfaces need". This is that record.

The hole shows up concretely in the playground. To render the vendored reka-nova components correctly a host must do two things the package never told it how to do in one place: register the reka-nova state variants (`data-checked`, `data-open`, and the rest) that those components' class names depend on, and point Tailwind's content scanner at the built renderer so its class literals are not tree-shaken away. The playground carries both by hand today, a block of nine `@custom-variant` declarations copied verbatim out of `shadcn-vue/dist/tailwind.css` and a manual `@source` line into `node_modules/@orielphp/vue3/dist` (published as `@orielphp/vue3` since 2026-11-06; written as `@oriel/vue3`, see ADR-0001:33). Copied vendored CSS in a consumer is exactly the drift ADR-0003 tried to avoid on the component side, and nothing regenerates it when the renderer's style base moves.

Alongside packaging, two smaller gaps are now due. The extended palette that ADR-0008 named but could not render needs real token values, and those values have to be legible, which forces an accessibility question the testing strategy had parked. ADR-0009 can already assert accessibility levels through the browser plugin but uses that power in report-only mode, so a contrast regression ships green. A survey of the current tokens found one that already fails: the playground still carries the pre-oklch red `#ef4444` for `--destructive`, which renders white-on-red at 3.6:1, below the 4.5:1 the vendored destructive badge and button need for their small text. The palette this record introduces must not add more of the same.

The renderer is consumed by a real Tailwind v4 build, so every packaging choice here was checked against the current Tailwind v4 behaviour rather than assumed. The confirmations that the decisions rest on are stated inline where they matter.

## Decision

### Single-import packaging

The package gains one shipped CSS entry, exported as `@orielphp/vue3/oriel.css`, that a shadcn-vue host consumes with exactly one line: `@import "@orielphp/vue3/oriel.css";`. The entry is raw authored CSS shipped as source; it never passes through the library build. The library build is a JavaScript bundler configured for a single ES entry and it emits no CSS, and more to the point the directives this file carries are meant to be resolved by the consumer's Tailwind pipeline, not pre-compiled here, so running them through the package build would destroy them.

The entry carries four things, each resting on a confirmed Tailwind v4 behaviour.

It declares `@source "../dist";` so the host scanner picks up the renderer's built class literals. Tailwind ignores `node_modules` by default, and `@source` is the sanctioned override for scanning a dependency built with Tailwind; the path is resolved relative to the stylesheet that contains the directive, not the host root, and `@source` accepts only a relative path, never a bare package specifier. The relative depth is therefore fixed against the packed layout, verified against `npm pack` output rather than the source tree, so that `oriel.css` sits one directory above the shipped `dist`. Because the package now registers its own scan path, the host drops its manual `@source` line.

It carries the reka-nova `@custom-variant` state layer, moved out of the consumer and into the package that owns the style base. Tailwind bundles all `@import`ed CSS into one compilation unit and variants are a global compile-time registry, so a variant registered in this imported file is in scope when the host's own classes compile. This is the load-bearing inference behind the single import and it is proven end to end rather than trusted: the playground deletes its hand-copied variant block, adopts the import, and the browser suite's toggle-switch assertion, whose track styling depends on `data-checked`, must stay green.

It registers the Oriel-added colour tokens with `@theme inline`, mapping `--color-success` to `var(--success)` and so on for each surface and its foreground. The `inline` modifier is deliberate and is the opposite of the naive reading of the Tailwind docs. Plain `@theme` is what makes a token host-overridable when the token holds a literal value, but our tokens hold a variable reference, and for that shape `inline` is required: it bakes the expression `var(--success)` into the utility, so `bg-success` resolves `--success` at the element and picks up a `.dark` redefinition, where plain `@theme` would emit `var(--color-success)` resolved where `--color-success` is declared and never see dark mode. Host overridability is not lost, because it comes from the token layer below, not from `@theme`.

It ships the fallback token values inside a named cascade layer, `@layer oriel-tokens`, holding the `:root` and `.dark` values for the added surfaces. Unlayered styles beat layered styles regardless of source order, a CSS specification guarantee, so any host that defines `--success` in the ordinary way overrides our fallback even if its CSS is imported before ours. The fallbacks carry no `!important`, since layered `!important` would perversely beat unlayered `!important` and defeat a host trying to force an override. The entry does not re-import Tailwind and does not redefine the host's own base tokens or its `dark` variant; it adds only what is Oriel's to add.

### A mixed-style host as the proof

The package refresh stays reka-nova. The playground deliberately stays new-york-v4. Keeping the consumer on a different shadcn style is not an oversight to fix later; it is the fixture that proves the packaging claim. If the single import supplies the reka-nova variants a new-york-v4 host would otherwise lack, and the reka-nova toggle switch still renders and flips inside that host, then the contract that "the package ships the definitions its class names depend on" holds across a style boundary. The proof is mechanical: delete the hand-inlined variant layer, add the one import, and the pre-existing toggle-switch browser assertion stays green; reverting the import must turn it red.

### The extended palette

`success`, `warning`, and `info` become Oriel-added semantic tokens, each with a foreground pair, defined in oklch with distinct light and dark values, and shipped only as layered fallbacks plus `@theme inline` utilities per the packaging decision above. They are never ADR-0008's rendered subset promoted; they are additive surfaces the host can override. The chosen fallback values, all clearing WCAG AA for normal text (4.5:1) in both modes against their own foreground, are:

- `success`: light `--success` `oklch(0.52 0.14 150)` on `--success-foreground` `oklch(0.985 0 0)` at 4.95:1; dark `--success` `oklch(0.72 0.15 152)` on `--success-foreground` `oklch(0.25 0.06 150)` at 6.73:1.
- `warning`: `--warning` `oklch(0.80 0.15 80)` on `--warning-foreground` `oklch(0.27 0.06 60)` at 8.05:1, the same pair in both modes because amber is intrinsically light and takes a dark foreground rather than white in either mode.
- `info`: light `--info` `oklch(0.54 0.17 250)` on `--info-foreground` `oklch(0.985 0 0)` at 4.80:1; dark `--info` `oklch(0.72 0.13 250)` on `--info-foreground` `oklch(0.22 0.06 255)` at 7.03:1.

The colour-to-class mapping consolidates into the renderer's single `colorVariant` module, consumed by both the badge and the action adapters. For the three rendered ADR-0008 names the mapping stays a vendored cva variant. For the three added surfaces, whose colours are not cva variants, the mapping returns utility classes (`bg-success text-success-foreground` and so on) applied through the vendored component's own `cn()` merge via its public `class` prop; the vendored cva definitions are not touched. This wires a class path the adapters did not previously use, and it keeps the byte-identical-vendored rule of ADR-0003 intact.

Three sub-decisions are recorded so they are not relitigated. The core `color(string)` builder stays a pure pass-through: it writes the raw name and performs no enum validation, exactly as ADR-0008 set it, so the wire stays renderer-agnostic and the tolerant runtime of ADR-0002 continues to own graceful degradation. Per-type colour constraints (which surfaces may accept which names) remain a parked question for a later record, not introduced here. An unknown colour keeps the ADR-0008 tolerance unchanged: the renderer falls back to the default and emits a development-mode warning rather than failing. And the fallback values above are a hard accessibility requirement, gated in the browser suite by the amendment this record makes to ADR-0009, not a matter of taste.

### Danger contrast is a host-owned fix

The destructive contrast failure is repaired where the failing token lives, in the host. The reka-nova destructive the renderer vendors is a soft treatment (`bg-destructive/10 text-destructive`), not a solid white-on-red fill, so the contrast that matters is the destructive-colored text against its own tint. The playground's pre-oklch red fails that for the small badge and button text in both modes (about 3.3:1 in light over the tint, and about 4.3:1 in dark). The playground tunes its own `--destructive` per mode to clear 4.5:1 on the composited tint: `oklch(0.50 0.22 27)` at about 5.3:1 in light, and a deliberately brighter `oklch(0.70 0.18 25)` at about 5.3:1 in dark, where a lighter red is needed to stay legible against the near-black surface rather than a darker one. The package ships no destructive fallback for shadcn hosts. A correctly configured current shadcn host already defines `--destructive`, and Oriel overriding it from an imported layer would fight a token the host legitimately owns; the failure here is specific to the playground still carrying a pre-oklch value, not a gap in the package. This is recorded as host guidance rather than a shipped fix, with the note that shadcn's own current default (`oklch(0.577 0.245 27.325)`, about 4.56:1 white-on-red) is itself only a marginal pass and degrades under the button's hover and dark opacity states, so hosts that need a comfortable margin should set their own value.

The paired decision promotes accessibility from report-only to a gate. ADR-0009 is amended so that every browser page test asserts no serious accessibility issues, in both the light default and the dark variant where a page has one. The mechanism already exists in the browser plugin, whose default assertion level is "serious"; this record only turns it on.

### Text::color

`Text` gains a `color(string)` method, the last component to adopt the shared vocabulary, added additively under ADR-0002 as a single optional prop on the existing `text` node with no schema change. It follows the canonical-minimisation pattern the badge and action already use to the letter: a plain string parameter, no enum, pass-through to `prop()`, and `primary` omitted so the default carries no prop. The Filament precedent is `TextEntry->color()`.

In text context the mapping is to foreground utilities rather than surface variants: `gray` to `text-muted-foreground`, `danger` to `text-destructive`, `success` to `text-success`, `warning` to `text-warning`, `info` to `text-info`, an unset colour to inherited colour (the default, which keeps a badge's child text node taking the badge variant's foreground with no plumbing), and an unknown colour to inherited colour with a development-mode warning. The default of colour-inherit is why the text node stayed safe in both its inline and block contexts through every prior record, and it stays the default here. Only `gray` is exercised on a rendered page in this slice, on the playground's muted version lines; the other names complete the vocabulary and carry the same author responsibility for legibility that any colour choice does, since a foreground colour on an arbitrary background is the author's contrast to own.

### vue-sonner structural CSS

The toaster's structural stylesheet is a packaging question because vue-sonner has required a manual stylesheet import since its 2.0 release and the playground carries that import by hand. The decision is to fold `@import "vue-sonner/style.css";` into `oriel.css` if and only if that bare specifier resolves through the host's build when imported transitively from inside `node_modules`, and to keep the documented host-side JavaScript import if it does not. The Tailwind bundler resolves bare specifiers and package export subpaths for its own `@import "tailwindcss"`, which makes transitive resolution likely, but no documentation guarantees it for a nested third-party stylesheet, so the choice was settled by an in-repo build test rather than by assumption: the host imports only the package entry, the build runs, and the compiled output is checked for the `[data-sonner-toaster]` rules. The test confirmed resolution. With the sonner `@import` folded into `oriel.css` and the playground's separate host-side JavaScript import of `vue-sonner/style.css` removed, the toaster's structural rules appear in the host's Tailwind-processed CSS and the toaster renders correctly across the browser suite, so the fold is adopted and a consuming host needs no separate sonner import. The theming is unaffected either way, because vue-sonner's light and dark rules ship inside that one stylesheet and are driven entirely by the `theme` prop the host already passes.

### Minor decisions

`OrielHeading` adopts the `--font-heading` token. The token is already defined and wired into Tailwind's theme but unused, aliasing `--font-sans`, so wiring the `font-heading` utility onto the heading element is a no-op today and a seam a host can theme tomorrow, at no cost and no risk. The toaster's theme stays host-passed, as ADR-0007 set it, because vue-sonner does not follow a class-based dark toggle on its own and the host is the only party that knows its resolved appearance; automatic detection is deferred.

## Alternatives considered

Compiling the CSS entry through the library build so consumers get pre-resolved CSS. Rejected: the entry's value is its unresolved directives (`@source`, `@custom-variant`, `@theme`), which only mean anything inside the consumer's Tailwind compilation. Pre-compiling here would freeze the token values, bake the wrong content-scan paths, and strip the variants, producing a file that does the opposite of what a single import is for.

Plain `@theme` instead of `@theme inline` for the added colours, on the reading that non-inline is what keeps a token host-overridable. Rejected: that reading is right only for a token holding a literal value. Our tokens hold `var(--success)`, and non-inline would emit a utility that resolves the colour where the theme variable is declared rather than at the element, breaking dark mode. Overridability is preserved by the layered token values, not by the theme mapping.

Validating the colour name in the core `color()` builder against the six-name vocabulary. Rejected, consistent with ADR-0008: the wire is deliberately tolerant, the renderer owns degradation with a warning, and a per-type constraint on which surfaces accept which names is a separate future decision that a blanket enum would pre-empt.

Shipping a destructive fallback from the package so hosts get contrast for free. Rejected: `--destructive` is a base shadcn token the host owns, an imported override would fight it, and the observed failure is a stale host value rather than a missing package default. Guidance plus a gate is the right pressure; a shipped override is not.

Keeping accessibility in report-only mode and trusting the visual review to catch contrast. Rejected for the same reason ADR-0009 rejected trusting the visual review for the toaster: a human step that runs when someone remembers it had already let a failing token ship. A palette whose entire justification is legibility needs an automated assertion that fails on its own.

## Consequences

A shadcn-vue host's entire theming contract with Oriel becomes one `@import` line, which replaces both the hand-copied reka-nova variant block and the manual content-scan path. The package gains two subpath exports, `oriel.css` for shadcn hosts and, per the non-shadcn provision below, `tokens.css`, and both must ship as raw source in the published `files` set rather than through the build.

The renderer's build discipline gains a sharper edge: because the packaged `@source` scans `dist` for class literals, the extended-palette utility strings must survive verbatim into the built output or Tailwind will not generate them, so the existing "grep the built classes" check now guards the palette, not just the vendored components.

Accessibility is a gate. Every playground page test asserts no serious accessibility issues in both modes, so a contrast regression on any rendered surface fails the browser suite rather than shipping. The extended palette and the playground's tuned `--destructive` are held to that gate from the moment they land.

`Text` completes the shared colour vocabulary across all four components that carry colour, and the vocabulary is now fully rendered rather than half-deferred, so an author's `success` on a badge or an action produces a real success surface instead of a silent fall back to the default.

## Non-shadcn hosts

A second optional entry, `@orielphp/vue3/tokens.css`, ships the full token set, base surfaces and Oriel additions together, layered, for a host that has no shadcn base of its own to build on. It is wired now and its full validation against a genuinely non-shadcn host is deferred, so it is offered as a candidate rather than a guaranteed contract. The inert Google Fonts `@import` that the current token source carries is stripped in the same move: it pulls a static Geist face over the network while the sans token names `'Geist Variable'`, a font the file never imports and the host is expected to provide, so the remote import buys nothing and only adds a network dependency.

## Deferred to later records

Per-type colour constraints: which components accept which of the six names, and whether an unsupported pairing is a wire-level or a renderer-level concern. Left parked so this record does not smuggle in a validation model.

Full validation of the non-shadcn `tokens.css` entry against a real non-shadcn host, and the theming contract such a host would rely on beyond the token names.

Automatic toaster theme detection, so a host need not pass its resolved appearance, which needs a reliable cross-host signal before it can replace the explicit prop.

A heading type scale and a real `--font-heading` value distinct from the sans face, beyond the no-op wiring adopted here.

## Amendment 2026-07-17: Toast status surfaces move onto the palette

The success toast measured about 2.2:1 in light mode, a WCAG AA failure surfaced during the ADR-0018 work. The cause was vue-sonner's built-in `rich-colors` palette (a pale tinted background with saturated text), which is outside Oriel's control and outside its token system. The fix stops passing `rich-colors` on the vendored toaster and colours the four status toasts from the ADR-0010 palette instead, so the toaster now shares the one theming system rather than carrying a second, unmanaged one.

Each status toast is a solid fill. The colours are injected through vue-sonner's own `--normal-bg` / `--normal-border` / `--normal-text` custom-property hooks, re-pointed per `data-type` in `oriel.css`: `success` to the success pair, `warning` to the warning pair, `info` to the info pair, and `error` (the wire `danger` status, which maps to `toast.error`) to the host `--destructive` with `--destructive-foreground`. Re-pointing `--normal-text` recolours the root, the title, and the icon in one move; vue-sonner hardcodes a fixed gray for the description, so the description is forced to inherit for the four status types. `danger` reuses the host-owned destructive fix of the section above: its dark-mode value is a bright, text-tuned red that white cannot clear on a solid fill, so the dark danger toast inks with `--background` (the darkest neutral) rather than white. All four statuses clear 4.5:1 for normal text in both modes, computed from the token values and pinned in the browser suite: the light-mode success-toast test reads the actually rendered surface and text colours and asserts the real ratio clears AA.

This lives only in `oriel.css` (the shadcn-host entry that already folds in the sonner stylesheet), not in `tokens.css`, which carries no sonner import. The residual judgment call left for the maintainer is the dark danger toast reading as a bright red fill with dark ink rather than the white-on-red of light mode; the alternative, a darker dark-mode danger fill kept white-inked, is noted and not taken.

## Amended by ADR-0154 (2026-11-25)

The `oriel-tokens` layer (`docs/adr/0010-theming.md:31`) "adds only what is Oriel's to add". With ADR-0154's renderer stage it also ships fallbacks for shadcn's `--sidebar-*` base tokens and their `--color-sidebar*` entries in `@theme inline`, because the default shell, `OrielShell`, is Oriel's and draws with them. A host that defines the tokens unlayered still wins, as for the success, warning and info surfaces. The decision text above stays as written.

## Amendment (2026-11-27): a text pairing for warning

The warning surface token is amber, `oklch(0.80 0.15 80)` in both modes, chosen to carry dark text. Painted as text it measured 1.90 to 1 on a white card in light mode, so a stat value or description, a column's text or a container icon coloured `warning` failed the axe gate. Measured from the renderer's own tokens on the card, popover and page surfaces: success 5.17 and info 5.01 to 1 in light mode, and success 7.68, warning 9.44 and info 7.26 to 1 in dark mode, all passing. Only warning gains a text pairing: `--warning-text`, `oklch(0.50 0.12 65)` in light mode (6.19 to 1 on white) and the surface value in dark mode, registered as `--color-warning-text`. The text mapping for `warning` is now `text-warning-text` (and the container icon's `text-warning-text!`); surfaces keep `--warning` and look as before. A host overriding `--warning` unlayered should define `--warning-text` too. Pinned by the renderer's `tests/text-colour-contrast.test.ts`, which measures every text colour against the card, popover and background in both modes (red first: warning on card 1.90).


## Amendment (2026-12-10): an explicit primary on text draws the primary token

**BREAKING.** The Text::color section above has `primary` omitted from the wire and an unset colour, `primary` included, inherited. With a theme whose primary token is a brand colour, `color('primary')` then drew plain body text, which v5 does not do (v5 draws its primary colour). The maintainer decided on 2026-12-10: text or a glyph whose author wrote `primary` explicitly draws `text-primary`, and an unset colour keeps inheriting, unchanged.

What changed. The renderer's `textColor()` and `textColorClass()` map `primary` to `text-primary`, so every display resolver follows: Text, Icon, text and icon columns and entries (their affix icons too), a stat's description and icon, a field's hint and affix icons, and a toast icon on a toast with no status. Core stops dropping the colour on `Text::color()` and `Icon::color()`, so an explicit `primary` rides the wire there; a Text drawn as a badge still omits it, since `primary` is the badge's own default. Columns, entries, stats, hints and affixes already carried it.

What stays as it was. Surfaces where primary is the surface or the documented default look: badge, action and toggle variants, tags, the callout tint and the modal icon disc. An action's `primary` inherits (`textColorInheritingPrimary()`), because core omits it from an action and the two cannot be told apart. A toast with a status is a solid fill, so its icon inherits an explicit `primary`, as the in-toast action does in ADR-0035 above.

Migration. An app that wrote `color('primary')` on text and relied on it inheriting now gets the primary token. Delete the call to keep the inherited colour. Under the default theme (`styles/tokens.css`) the primary token is `oklch(0.205 0 0)` in light mode and `oklch(0.922 0 0)` in dark mode, near neutrals beside the body text (`--foreground` is `oklch(0.145 0 0)` in light mode and `oklch(0.985 0 0)` in dark mode), so the visible change there is small. A host with a brand primary sees the brand colour. The host owns the contrast of its primary token on its card, popover and page; `tests/text-colour-contrast.test.ts` now measures `primary` beside the other colours, and the default tokens pass.

What the first change missed. A glyph or text whose colour equals the fill of the solid badge it sits in drew the fill on itself: a primary badge (an unset badge is primary) with a primary icon colour, or a Text or Icon child of the badge with the same colour, painted `text-primary` on `bg-primary`, and the same for success, warning and info. On a solid badge (primary, success, warning, info) a colour equal to the fill now inherits the badge's foreground, in the table text body's affix icon and in a Text or Icon drawn as a badge's child, which read the fill the badge provides. Any other colour stays as written, and gray and danger badges are not solid fills, so their own foreground is the colour. Renderer only. Red first: `tests/badge-solid-surface.test.ts`.
