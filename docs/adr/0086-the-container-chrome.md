# ADR-0086: The container chrome, and the callout built on it

Date: 2026-09-19
Status: accepted

Position 5 of the 1.0 gap sequence, second half. The gap read's best clustering find was that Section's residue, Callout and a general EmptyState are ONE mechanism rather than three rows, and that the ship order is not optional: build the chrome first, or it gets written three times. This record builds the chrome and the first of the two components that consume it.

## What shipped

**Section's residue closes whole.** All eight members the parity row named — `icon()`/`iconColor()`/`iconSize()`, `compact()`, `secondary()`, `divided()`, `contained()`, `afterHeader()`, `headerActions()`/`footerActions()` — are built or shown to be already expressible. **Callout ships whole**, its first consumer.

**ALL FIVE OF THE CLUSTER'S MEMBERS SHIPPED, not the two the descope ladder allowed for.** Chrome first was the whole argument for the ship order and it paid: `EmptyState` is the chrome plus a heading and a footer, `Text`'s residue is a vocabulary that already existed on the record-bound surfaces, and the three primes are one small node each. D7 and D8 below carry what those three cost and what two of them corrected.

The chrome itself is three traits and one component. `Schema\Concerns\HasContainerIcon` carries the icon family, `CanBeCompact` and `CanBeContained` carry the two flags v5 shares between `Section` and `EmptyState`, and `layout/OrielContainerIcon.vue` is the renderer half. The trait names and their membership are v5's, counted at v5.8.2 (`7f52d19`, fresh clone) rather than inherited: `CanBeCompact` and `CanBeContained` go on `Section` and `EmptyState` and NOT on `Callout`, which is why they ship with their second consumer rather than ahead of it.

## D1 — the Callout naming verdict, recorded before any of it was built

The maintainer's verdict, taken in the session's first checkpoint: **`status(string)` free-form on the wire and the node, plus `danger()`/`info()`/`success()`/`warning()` shortcuts that supply the default icon. No `error` alias in core; the consumer's `error` to `danger` translation lives in an app-side factory per ADR-0077, documented with the trial consumer citation.**

The recommendation put to the maintainer had to be corrected first, and the correction is the reason the verdict reads as it does. **v5 does NOT carry a closed four-name vocabulary.** `Callout::status()` is typed `string | Closure | null` (`Callout.php:127`); the four names are convenience shortcuts (`:139-154`); and the `match` at `:159-171` uses them only to pick a DEFAULT ICON. An unrecognised status still renders — `getColor()` falls through to the status as a colour name (`:181-190`), and `toEmbeddedHtml()` drops the screen-reader label rather than announcing a raw translation key. So "v5's four names on the wire" was a description of the shortcuts rather than of the contract.

Two Oriel facts pointed the same way. ADR-0008 and ADR-0010 BOTH record that core's `color()` performs no enum validation, that the wire is deliberately tolerant, and that the renderer degrades an unknown name with a development warning — ADR-0010 lists "validating the colour name in the core builder" under its rejected alternatives by name. And Oriel already ships a danger-to-error translation, at the RENDERER boundary rather than in core: ADR-0010 maps the wire `danger` onto vue-sonner's `toast.error`.

**The demand that made this a question at all, re-measured read-only and unmoved from the position-5a record**: `alert-warning` 72, `alert-error` 86, `alert-info` 65, `alert-success` 17, `alert-danger` 12 — **252 occurrences across 101 distinct files** in the trial consumer, against a positive control of 159 files carrying `btn-primary`. The consumer's own shared alert type admits three levels, `info`, `warning` and `error`: no `danger`, no `success`. (A first pass at re-measurement read 240, and the difference was the counting method rather than the code — `rg -c` counts LINES. The recorded figures are occurrence counts and reproduce exactly.)

So the largest single variant in the measured consumer has no name in Oriel, deliberately. `docs/04-components/11-callout.md` carries the factory that translates it, and says why the translation belongs there.

## D2 — the vendored-edit policy, and the alert that needed no edit

The session's other opener was an XS record of its own, and it ships as an **amendment to ADR-0085** rather than here: the two permitted grounds for editing a vendored file, the marker each edit carries, the registry, and the guard that fails red when a re-vendor drops one. It went in first because this record vendors a new component.

**Callout mounts shadcn-vue's `alert`, CLI-vendored, unedited.** Rule 2 forbids a hand-rolled lookalike where the registry has the component, and it has this one. Two things about the vendoring are worth recording.

The CLI also injected a Google Fonts `@import` into `styles/tokens.css`, which is a property of the `font` setting in `components.json` rather than of the alert. It was reverted: a distributed renderer does not reach out to a font CDN, and nothing about the component needs it.

**The vendored `role="alert"` is wrong for this component and needed no vendored edit to fix.** `Alert.vue` hard-codes `role="alert"`, which is a LIVE REGION: every callout on a page would announce itself on arrival and interrupt whatever was being read. v5's callout carries no role at all. Oriel passes `role="note"` — the passive role for content ancillary to what sits beside it — and a fallthrough attribute REPLACES the template's own for everything but `class` and `style`, which was verified by execution rather than by reading the Vue documentation. So the tree gains a vendored component and no fourth registered edit.

## D3 — the icon is decorative, and the falsifier is discharged by a browser rather than by a reading

The gap read carried Section's own falsifier: ADR-0028 L5 ties the collapse trigger's accessible name to the heading, so **if adding an icon to that header forces the trigger's naming to be restructured, the icon family alone is its own sitting and the row is L.** Position 5a discharged it NEGATIVE by reading `OrielSection.vue:149-162` — the trigger computes its name from its own text content and already encloses an `aria-hidden` chevron — and stated the limit of that discharge in the same breath: it is a reading, not a run, and ADR-0081's lesson is that axe cannot see a MISSING aria relationship, so a presence check is not the check.

**The run is now in the suite, and it confirms the reading.** `tests/Browser/OrielContainerChromeTest.php` reads the accessible name a browser computes, through axe's own `accessibleTextVirtual`, off a section that has an icon, a description, a header action and a collapse trigger. The trigger's computed name is exactly `Delivery`. Three things make that assertion non-vacuous: the icon count in the header is asserted FIRST (two — the chrome icon and the chevron) so the name is measured against an icon that exists; the count inside the trigger is asserted separately (one — the chevron only); and the sibling header action computes its own different name (`Reschedule`), so the computation is live rather than returning the same string for everything.

The structural reason it holds is in the markup rather than in luck: **the icon is placed outside the trigger.** v5 lays a section header out the same way — icon, text container, after-header region — and Oriel's header is now a flex row for that reason, overriding the vendored card's own two-column grid, which cannot seat an icon beside a title-plus-description block without a third column.

**The size holds. Section is M.**

## D4 — two of Section's eight residue members were already expressible, and that is a dissolve rather than a build

`footerActions()` and `footerActionsAlignment()` have no Oriel setters, and will not get any.

v5 keeps them because its footer takes a `Schema` and its footer actions take `Action`s, so `Section::setUp()` has to resolve the second into the first through `Schema::start()`/`end()`/`center()`/`between()` per the alignment. In Oriel an Action IS a Component (`Schema/Components/Action.php` extends `Component`), and alignment is `Flex::align()`, so `footer([Flex::make([$action->grow(false)])->align('end')])` is the whole of `footerActions($action)` plus `footerActionsAlignment(Alignment::End)` — with no second setter, and without minting a fifth alignment vocabulary.

**The `grow(false)` is not decoration, and leaving it out is how this record's first draft got the composition WRONG.** A flex item grows by default (ADR-0032 F1), so a lone action fills the row and `align('end')` has no free space to distribute: the alignment silently does nothing, and the serialization assertion that the composition works passes anyway because the wire is correct and the LAYOUT is not. The error survived the unit suites, the fixtures and the browser suite, and was caught by looking at the rendered page — which is what CLAUDE.md rule 3(b) is for, and this is the clean instance of it. Two further defects came out of the same pass: a callout's footer region and a section's vendored footer both shrink-wrapped their child, so an aligned Flex had no room even with `grow(false)`; both are now regions a single child spans, and the section's footer with an aligned action is on the demo page for the next reader to look at.

The claim is pinned rather than asserted: `tests/ContainerChromeTest.php` serializes the composition and, beside it, a bare `footer([$action])` as the control, so a green cannot mean the slot is simply swallowing whatever it is handed.

`headerActions()` is the mirror image and goes the other way: it is KEPT, because it is v5's own other name for the after-header slot. v5's `setUp()` calls `$this->afterHeader(fn (Section $c): array => $c->getHeaderActions())`, so header actions are the DEFAULT CONTENT of that slot and setting `afterHeader()` replaces them. Oriel writes one slot from both setters, which reproduces that precedence exactly: whichever call comes last wins. Callout carries the same pairing twice, `actions()`/`footer()` and `controlActions()`/`controls()`, for the same reason.

## D5 — the status resolves server-side, into three separate wire facts

A named status writes a colour, an icon and an announcement, and the resolution happens in `Callout::resolveProps()` — which is where v5 does it too, in `getColor()`, `getIcon()` and `toEmbeddedHtml()`. The renderer holds none of the mapping.

The announcement is the half that matters, and it is the reason the status cannot be a purely visual concern. A callout's colour and icon tell a sighted reader what kind of callout this is and tell a screen-reader user nothing whatever, so v5 prefixes the heading with a visually hidden status word, and Oriel does the same from `resources/lang/en/schemas.php` through the ADR-0014 chrome bag. **A status outside the four resolves none of the three**, which is v5's behaviour rather than a tolerance Oriel added: its icon `match` falls through to null, and it drops a label it has no translation for rather than reading out a raw key.

The browser suite asserts both halves of the announcement, and the second half needed a correction mid-session. `innerText` reports clipped text AS TEXT, so "the status is not visible" cannot be asserted from it; what is asserted instead is the announcement's GEOMETRY — a 1px box — beside a control that the heading around it is a real laid-out box.

## D6 — the callout's text is NOT tinted, and axe is what decided that

This is the record's one deliberate visual divergence from v5, and it was found by the gate rather than by taste.

v5 colours a callout's heading with a numeric ramp (`text-{color}-600 dark:text-{color}-400`), which clears contrast because the ramp has a step chosen for text on a pale fill. **Oriel's palette is semantic rather than numeric** (ADR-0010): there is one `--warning`, tuned for a foreground ON a solid warning fill at oklch lightness 0.80. Putting it on a 10% tint over the page background fails WCAG AA outright, and axe's colour-contrast rule raised it as `serious` the first time the demo page ran — on the heading, and then a second time on the description, whose vendored `text-muted-foreground` is tuned against the page background rather than against a tint.

So the surface and the icon carry the status, the heading takes the ordinary foreground, and a tinted callout's description is un-muted. **A contrast-safe text ramp is a palette question rather than a callout one**, and it is not filed as a gap row because nothing in the parity inventory asks for one.

## D7 — the empty state, the text residue and the three primes

**`EmptyState` is the chrome plus two things.** Its whole trait set is a strict subset of Section's, so what it adds is a REQUIRED heading and a footer. The heading is required at construction rather than in the signature, because `Component::make()` declares no parameters and PHP refuses a subclass that adds a mandatory one; the invariant is checked and thrown loudly instead, which is what ADR-0016 already asks for. `compact()` means something different here than on a section: it turns the block ON ITS SIDE — icon beside the text, everything start-aligned — rather than tightening padding, which is v5's own `fi-compact` rule for this component and is asserted from the painted boxes rather than from a class.

**It is NOT the table's empty state, and the two stay separate.** A table's is chrome on the table, knows whether it is filtered and can offer a reset; this one is a node an author places. v5 keeps the same split.

**`Text`'s residue was "already written, just not mixed in", and that was half right.** The vocabulary existed — the same enums, wire keys and renderer classes the record-bound display surfaces use — but the TRAITS did not transfer: `Display\StylesDisplayText` and `Display\HasTextIcon` are record-shaped, with per-record closures and `*CellDecoration()` seams a stateless node has no use for. So `Schema\Concerns\StylesStatelessText` is a new trait over an old vocabulary, and `fontFamily()` is the one member with nothing behind it at all: a new enum, a new wire key, a new mapping. **`iconColor()` is NOT ported, and the parity row was wrong rather than Oriel being short**: v5's `Text` uses `HasIcon`, `HasIconPosition` and `HasIconSize` and no `HasIconColor` (v5.8.2). Adding it would put a member on Oriel's Text that upstream has not got.

**The three primes are one small node each, and the icon inverts a rule.** Every other icon in Oriel sits beside words that already say what it means, so it is `aria-hidden`. A BARE `Icon` has no words beside it, so `label()` makes it content (announced through `role="img"`) and an unlabelled one stays hidden on the reading that an author who named nothing meant decoration — the same asymmetry `HasIconDisplay` already records against `HasTextIcon`. Both halves are on the demo page and both are asserted, so neither passes on the other's behalf. `Image` requires its alt text, with `alt: ''` as the explicit decorative case; the entry-side `HasImageDisplay` is not its seam, exactly as the gap read corrected itself to say. `UnorderedList` is a children-only container whose point is the list SEMANTICS rather than the bullets.

## D8 — two claims in this record were wrong, and the visual pass is what found both

Neither was caught by a suite, and both are the same shape: a mechanism assumed rather than looked up, which is precisely what CLAUDE.md rule 10 names.

**The footer-alignment recipe shipped without `grow(false)`**, so a lone action filled the row and `align('end')` had nothing to distribute. The wire was right and the layout was not, so the builders, the fixtures and the browser assertions were all green while the button sat on the wrong side of the card. It is corrected in the docs, the parity row, the test and D4, and the assertion that now guards it measures the button's right edge against the region's inner edge with its left edge as the control. Two regions were also shrink-wrapping their child, so the alignment had no room even with the flag; both now span.

**`UnorderedList` was going to record a deliberate divergence on column direction, and the divergence did not exist.** v5 flows its list column-MAJOR (`GridDirection::Column`), Oriel's first cut was a row-major grid, and the draft reasoning was that matching it would need a `grid-flow-col` plus a row count computed from the item count — a class the host's Tailwind scan could never generate. Read at source instead: v5's CSS resolves that direction to `columns-(--cols)`, **CSS multi-column**, which needs no row count at all and is an ordinary static utility. Oriel now uses the same mechanism and the flow matches, asserted from the painted boxes. A divergence recorded on a mechanism nobody looked up would have been a false entry in the one document that exists to be true.

## Mutation checks

Recorded in the session report. The three that falsified the vendored-edit guard are in the ADR-0085 amendment where that guard lives.

## Rows

- **Section (bordered group with heading/description)** — `partial` to **`full`**. All eight named residue members are built, or, in the case of `footerActions()`/`footerActionsAlignment()`, shown to be the shipped `footer()` plus a `Flex`, pinned with a control.
- **Callout** — `missing` to **`full`**. Heading, description, the icon family, colour, status and its four shortcuts, and both action regions under both of v5's names for each.
- **EmptyState prime (generic)** — `missing` to **`full`**. The chrome, a required heading and a footer, as its own node rather than the table's.
- **Text / Badge display components** — `partial` to **`full`**. Every member of v5's `Text` but `js()`, which is the JS-expression row's standing refusal reached from another side, plus the recorded badge-as-a-node divergence.
- **Icon / Image / UnorderedList primes** — `missing` to **`full`**. Three nodes, none of them a stateless mode of the record-bound entry beside it.

## Amended by ADR-0145 (2026-10-19)

A Callout `status()` outside danger, info, success and warning is refused, and `collapsible()`, `collapsed()` and `persistCollapsed()` on a Section with no heading are refused at serialization.

## Amended by ADR-0147 (2026-10-20)

D4's dissolve is reversed by election. ADR-0147 D31 adds `Section::footerActions()` and `footerActionsAlignment()` as sugar over the `Actions::make()` row (ADR-0146 D26), so the footer they write is byte for byte the composition this record names. D4's ground still holds as a statement of what was expressible; the maintainer elected v5's names over it. Each call adds to the list, as v5's does, `footer()` writes the same slot so the last call wins, and the array takes components only, not v5's closure items.

## Amendment (2026-12-09): a section header wraps its after-header region

The renderer drew a section header as one row at every width, so a field in `afterHeader()` squeezed the title and description on a phone, and in any narrow container. v5's header content is `flex flex-wrap` with a `w-max max-w-full` text block and a `max-w-full shrink-0` region (`schemas/resources/css/components/section.css`, `.fi-section-header-content`), so the region wraps below the text at its own width, left aligned. `OrielSection` now wraps the title block and the region in one flex row with `flex-wrap`, gives the title block a 16rem flex basis and the region `max-w-full`. The region wraps when it cannot sit beside a title block of that width, which reads the header's own width, so a narrow modal or grid column wraps as a phone does. Where the row has room nothing moves: the region sits at the right edge as before. Header actions are the same slot and wrap the same way. v5's `w-max` text block wraps the region whenever the title and description in one line would not fit beside it; the 16rem basis is the departure, so a long description wraps inside the title block as it did. No wire change. Falsifier: `tests/Browser/OrielContainerChromeTest.php` in the playground, by geometry at 1280px and 390px, and the renderer's `tests/section-chrome.test.ts`.
