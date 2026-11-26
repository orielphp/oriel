# ADR-0032: Layout completion — Tabs, Flex, column order, and persisted collapse

Status: accepted

Date: 2026-07-25

## Context

ADR-0028 shipped the bounded layout vocabulary (Grid, Section, Fieldset, `columnSpan`) and left four things open in its own Deferred section: `persistCollapsed()`, `columnStart()` and `columnOrder()`, Section footer and aside regions, and container-query breakpoints. The parity report carried Tabs and Flex/Split as missing rows alongside them. This record closes all of that except container queries and the table-columns layout components.

Everything below was verified live against `filamentphp/filament` at `ref=5.x`, against reka-ui and the shadcn-vue registry, and against the W3C ARIA Authoring Practices and WCAG 2.2, per the ADR-0016 discipline. Three verified findings changed decisions that would otherwise have gone the other way, and are recorded here because each contradicts something previously assumed:

- **`persistCollapsed()` is `localStorage`, not session.** ADR-0028's context says v5 persists it to the session, keyed off the heading. Both halves are wrong. `Filament\Schemas\Components\Concerns\CanBeCollapsed` sets a flag, and `Section::toEmbeddedHtml()` emits Alpine's `$persist(...).as("section-${collapseId ?? $el.id}-isCollapsed")`, which is the browser's `localStorage`. The key is `getId()`, an explicit `id()` else the auto schema key, never the heading text. So Oriel's `localStorage` carve-out (ADR-0025 D4) matches v5 here rather than diverging, and ADR-0028's sentence is corrected by this record.
- **`columnStart()` lives in `CanSpanColumns`, `columnOrder()` in a sibling `CanOrderColumns`.** The split is Filament's, and Oriel mirrors it rather than tidying the two into one trait.
- **v5 auto-activates an erroring tab but marks nothing.** See D2.

The checkpoint (protocol v3) ran as Round 1: T1 to T3, Round 2: F1 to F2, Round 3: P1 to P3. The maintainer elected the fuller option over the recommendation in four places (T1, F1, F2, P3); every other verdict took the recommendation. No sub-question was left to default.

## Decision

### T1: The Tabs surface

`Tabs::make(?string $label = null)` with `->tabs([Tab::make(?string $label)])`, per the verified v5 shape where `tabs()` is a thin alias of `components()` and `Tab` inherits `schema()` and `columns()` (default 2) from the base component. Elected: the full v5 surface. `Tabs` carries `activeTab(int|Closure)` (Filament's 1-indexed position, defaulting to 1), `contained(bool)` (v5's default is `true`, so only `contained(false)` reaches the wire), `vertical(bool)`, `scrollable(bool)` (v5's default is to scroll), and `persistTabInQueryString()` (T3). `Tab` carries `icon()`, `iconPosition()`, `badge()`, `badgeColor()`, and `badgeIcon()`.

Two v5 methods are deliberately absent, recorded rather than silently dropped. `deferBadge()` is `#[ExposedLivewireMethod] #[Renderless]` in v5: it fetches badge values after paint through a non-navigating server callback, which Oriel does not define (the same architectural blocker the parity report already records for Wizard). `Tab::query()` / `modifyQueryUsing()` scopes the records of a table beneath the tabs rather than laying anything out; that is table-scoped tabs, a different feature.

The label names the tab list. The APG requires a tablist to carry an accessible name, and Oriel has no visible label element for one, so the label rides to the renderer as the `aria-label`.

A tab's identity is the ADR-0002 node `key`, auto-derived at construction from `Str::slug` of the label when the author sets none. This is exactly the role Filament gives `key()` (its `Tab::setUp()` derives the same slug), and it is load-bearing twice over: the renderer activates a tab by it, and T3 writes it to the URL. A positional index was rejected because it breaks the moment a `visible()` condition removes a tab.

Children discipline: a `Tabs` child that is not a `Tab` throws at construction, in the spirit of `ActionGroup`'s nesting cap. A non-Tab child has no trigger to render and would silently vanish from the tab list.

Renderer-side, `unmountOnHide` is set to `false`. reka unmounts an inactive panel by default; that would drop each field adapter's local state on every tab switch and leave an erroring field with no rendered error node at all. Filament renders every panel and hides it with CSS, and this matches.

### T2: The hidden-tab error contract

**A form may never silently hide a validation failure.** This is the centre of the record.

The verified v5 behaviour is the tiebreaker input, and it is a partial answer. `InteractsWithSchemas::validate()` catches `ValidationException` and dispatches a `form-validation-error` browser event; the root `Schema` binds `x-on:form-validation-error.window`; the handler finds the **first** `[data-validation-error]` element in DOM order, walks every ancestor dispatching a custom `expand` event, and scrolls the field into view. `Tab` binds `x-on:expand="tab = <key>"`, and so do `Wizard\Step` and collapsible `Section` — one generic mechanism, three consumers. But nothing marks a tab trigger: there is no `hasErrors` anywhere on `Tabs`, the `role="tab"` button binds only `aria-selected`, and `grep -i error` over both tabs stylesheets is empty. The maintainer's position on issue #9832 is that scrolling the error into view suffices.

Elected: **activate the first erroring tab AND mark every erroring tab**, which is deliberately past v5. Activation alone reveals one failure; with errors in two tabs the second stays silent until the first is fixed and the form resubmitted, which is precisely the silent-hiding this contract exists to forbid.

The mechanism is a renderer composable, `useConcealedErrors`, and it is the session's primary test surface. A concealing container declares its regions (a tab each, or the section's single content region); the composable walks each region's wire subtree, collects the field names the registry recognises as fields, and matches them against the form's error bag. Two properties carry the contract:

- **Dotted child keys count.** A compound field fails as `skills.0` or `metadata.apiKey` (ADR-0027 D2), so exact-name matching would miss exactly what compound aggregation exists to surface. The form context's `errorsFor()` already folds children under their field, so asking it per collected name is sufficient and reuses one rule.
- **Revealing fires on a change of the erroring set, never on every render.** A user who deliberately switches away after a failed submit to check something else is not dragged back; a fresh submit that changes which regions fail reveals again. When errors span multiple tabs, the first in declaration order is activated and all of them stay marked until their errors clear.

Gating on the registry rather than on "has a `name` prop" keeps a non-field node that happens to carry a name (a table, for instance) out of the match set. Outside a form the composable is inert: there is nothing to conceal a failure from.

The marker's accessible conveyance is decided by the specs, not by taste. The APG Tabs pattern has **no** guidance on error state at all, so this is nearest-applicable reasoning and is documented as such. WAI-ARIA 1.2 lists `tab`'s supported properties as `aria-disabled, aria-expanded, aria-haspopup, aria-posinset, aria-selected, aria-setsize`; `aria-invalid` reaches it only through global inheritance, where the spec flags it *deprecated on this role*. `aria-describedby` is in the same inherited list with no such flag. WCAG 1.4.1 (failure technique F81) forbids colour as the only indicator, and 3.3.1 wants the error presented "in text or a text alternative". So the marker is an icon (a non-colour visual) plus visually-hidden text reached through `aria-describedby`, and never `aria-invalid` on the trigger. The icon is imported directly rather than resolved through the author-facing curated registry (ADR-0024), so a host's `registerIcons()` cannot change or remove what marks a failing tab.

Elected sub-question: the **same composable serves a collapsed Section**, which hides a failure identically and which P1 makes hide it across visits. This mirrors v5's own architecture, where one mechanism serves tabs, steps, and sections.

Nothing about any of this travels on the wire. The error bag is already on the client by the time a submit has failed, so the wire carries only the marker's translatable text (X1).

### T3: Active-tab persistence

Elected: both halves as recommended. Client state is the default, with nothing on the wire and the first tab active, matching v5's `activeTab = 1`. `persistTabInQueryString(string|Closure|null $key = 'tab')` is the opt-in, v5's name and v5's shape: the argument *is* the parameter name, and the value written is the tab's node key. `localStorage` was rejected as a candidate: which tab you are on is navigational, not a per-user view preference like column order (ADR-0025 D4), so storing it would make a shared link and a private preference disagree about the same state.

The write is a `replaceState`, not a visit: reproducing the tab in the URL is worth doing, but changing tabs is not a navigation and must not push a history entry per click. On a full visit the parameter is read back, and a value naming no declared tab falls back to `activeTab` rather than opening nothing. An `only:['envelope']` partial reload preserves the active tab because the component instance survives the envelope swap — the same property ADR-0028 L5 relies on for the collapsed section, asserted in the browser suite rather than assumed.

### F1: Flex

`Flex::make(array $schema)->from(string $breakpoint)` per the verified v5 shape, with `grow(bool)` on the base component exactly where Filament puts `CanGrow`. The row is horizontal at every width by default; `from()` names the breakpoint at which it becomes horizontal, stacking below. The breakpoint is drawn from the ADR-0028 vocabulary through the same guard and the same literal class tables, extended rather than duplicated. Growing is the default (v5's `canGrow(bool $default = true)`), so only `grow(false)` reaches the wire.

Elected: also mirror v5's alignment setters. `align()` takes the main-axis distribution and `verticalAlignment()` the cross-axis one, over a bounded `FlexVocabulary`. Filament shares one `Alignment` enum across text and flex contexts, so its case list is wider than a flex container can use: Oriel accepts `start`, `center`, `end`, and `between`, folds Filament's `left` and `right` onto the logical `start` and `end` (Tailwind's `justify-start`/`justify-end` are already logical properties), and rejects `justify` as a text treatment rather than a main-axis distribution.

`columnSpan()` and `columnStart()` stay grid-only and are ignored inside a Flex, restating ADR-0028 L2's documented inertness. `columnOrder()` is not ignored: the CSS `order` property applies to flex items as much as grid items, so the flex adapter emits it.

Scope note: there is no `Schema\Components\Split` in v5 (verified by directory listing). `Split` and `Stack` exist only under `Tables\Columns\Layout`, which is table-column layout and out of scope for this bundle.

### F2: `columnOrder()` and `columnStart()`

Elected: both, since v5 has both, plus Tailwind's named and negative variants. The vocabulary admits 1 to 12, -1 to -12, and the prop's own keyword: `first` and `last` for order, `auto` for start. `order-none` is deliberately absent because Tailwind v4 dropped it. Zero is rejected for both: an omitted `columnOrder` already means `order: 0`, so declaring it would emit a class that changes nothing, and grid lines are 1-based so `col-start-0` names no line.

One asymmetry is Filament's and is mirrored rather than tidied away. `columnSpan()` stores a bare value as `['default' => 1, 'lg' => $span]`, but `columnOrder()` and `columnStart()` store `['lg' => $value]` with **no implicit base**, because CSS already defaults order to 0 and start to auto. So a bare `columnOrder(3)` emits only its `lg` row, where a bare `columnSpan(3)` emits a base row and an `lg` row.

Guards, closure handling (ADR-0017, re-running the guard against the resolved value), and canonical minimisation are the existing `columnSpan` code paths, generalised over an optional implicit base. The renderer's literal tables gain roughly 300 rows across the two props and six breakpoints; `check:classes` samples each new family so a generation break reds the build.

A note on mechanism: Filament renders order and start as `fi-grid-col-order` classes driven by inline `--col-order-lg` custom properties, not as Tailwind utilities. Oriel's literal class tables are a deliberate divergence in mechanism for the reason ADR-0028 L1 gives, and the authoring surface is unchanged by it.

### P1: `persistCollapsed()`

`Section::persistCollapsed(bool|Closure $condition = true)`, the v5 name, implying `collapsible()` for the same reason `collapsed()` does. Storage is `localStorage`, which per the Context finding is what v5 does too, so **no storage divergence is recorded here**; the column manager's session divergence (ADR-0025 D4) is a different feature and stands unchanged.

Elected: derive the key silently, requiring no explicit identifier. The identity is the node `key()` when the author set one, else the heading, hashed together with the page path, mirroring the column manager's `tableId` precedent and matching v5, which also derives silently (custom `id()` else auto key, else the DOM element id). Requiring an explicit key was rejected as ceremony v5 does not impose; a heading-less section cannot collapse at all, so the fallback chain can never be empty. `hashString` moves to a shared module so the two persistence surfaces cannot drift.

The read is SSR-safe behind a `window` guard, and sanitized on load: the key may hold only one of two booleans, so a stale shape, a hand-edited value, or another application's collision is dropped rather than coerced. With nothing stored, the wire's `collapsed()` flag is the initial state, so the author's declared default is never overridden by a preference that does not exist. Returning a section to its declared state clears the key rather than storing it, so a later change to `collapsed()` reaches readers who never touched it.

### P2: Fixtures and demo

Elected: two node fixtures (`nodes/tabs.json`, `nodes/flex.json`) and one new page fixture (`pages/tabbed-form.json`), with **zero edits to any existing fixture**, so the byte-check has nothing to enumerate. The page fixture exercises tabs nesting a grid, span with order and start on its items, a flex row in the second tab, the URL persistence opt-in, and a persisted collapsible section carrying both new regions.

The playground profile form is the flagship: its sections become tabs, and `skills` — validated at both parent and child level — sits in the third tab, which is what the T2 browser test drives. A Flex row carries the contact preference beside the interests list, one date field is reordered ahead of the field declared before it, and the users page's about-section gains `persistCollapsed()` with an explicit `key()` and a footer region.

Translations bag: one key added, `forms.tab_has_errors` ("Contains errors"). It is emitted unconditionally by `Tabs`, because whether any tab will carry an error is unknowable at serialization, so the active locale's copy has to be on the wire before it is needed (ADR-0014's setterless chrome pattern).

### P3: Section footer and aside

Elected: ship them now rather than defer. `footer(array)` and `aside(array)` are typed setters over the ADR-0002 slots map, so an empty region serializes to nothing at all. The renderer lays content and aside out as a two-column split from `md` up, stacking below it; the section's own `columns()` grid governs the content region alone, so the two never compete for one axis.

Container-query breakpoints stay deferred: they need their own vocabulary, their own class tables, and a container-type opt-in on every parent. That is a bundle, not a rider.

**Breaking scan: none.** Every change is a new node type, a new prop, a new named region, or a new fixture. The wire stays additive within protocol v1 (the open `props` object), and an older renderer ignores the new props and the new types render through the ADR-0002 unknown-type path.

## Amendment (2026-07-25): the geometry of T1's scroll container and P3's footer

Two defects shipped with this record, both of which every presence assertion and every axe pass waved through because the DOM was correct and only the boxes were wrong.

T1's `scrollable` made the tab list a horizontal scroll container. CSS Overflow §3 promotes an untouched `visible` axis to `auto` as soon as the other one scrolls, so the vertical axis became scrollable too, and the vendored trigger's line-variant underline (absolute, `bottom-[-5px]`) supplied a single pixel of overflow for it to scroll. The result was a full-height scrollbar drawn beside a tab list that fitted its container with room to spare. Measured on the playground profile at 1280: `scrollWidth` and `clientWidth` both 249, `scrollHeight` 33 against `clientHeight` 32, and a 15px scrollbar gutter. Three adapter-layer rules fix it, none of them touching the vendored tree: the underline is hidden (it is permanently invisible under `variant="default"`, the only variant Oriel renders, so exposing a line variant later means revisiting this along with the list's height), the vertical axis is pinned so nothing can reopen it, and the horizontal scrollbar chrome is suppressed. The chrome is not cosmetic: the list is a fixed 32px strip, so a classic 15px scrollbar takes half of it and crushes the triggers from 25px to 10px, measured at a 280px viewport. With the chrome gone the adapter scrolls the active trigger into view on every change, because the browser does not do it on focus here and a keyboard user would otherwise activate a tab sitting outside the box (WCAG 2.4.11).

P3's footer region rides the vendored card's `has-data-[slot=card-footer]:pb-0`, which hands the card's bottom padding to the footer that is going to draw the bottom edge. `:has()` answers on DOM presence, and `v-show` leaves an element in the DOM at `display:none`, so a collapsed section kept a footer that contributed no height while the card kept no padding: the heading sat flush on the bottom edge, 16px of padding above it and none below. The footer now renders under `v-if`, so presence tracks visibility and the collapsed card is evenly padded whether or not the section has a footer. The content region deliberately stays on `v-show`, because its fields keep local state and their errors have to stay renderable for the T2 reveal; a footer holds supplementary chrome, so remounting it costs nothing.

Both fixes are covered by computed-geometry browser assertions (scroll extents, resolved padding, painted trigger positions) rather than presence, and that requirement is now a standing testing rule in the renderer and playground briefs for any wire flag that changes layout.

F1's reflow, recorded here as asserted but not visually confirmed, is confirmed: `agent-browser set viewport <w> <h>` applies the override that the top-level command name did not, and the row stacks at 390 and sits side by side at 1280.

## Alternatives considered

- **T1**: a lean surface (label, schema, columns, activeTab), deferring icon, badge, contained, vertical, and scrollable. Recommended and not elected; the maintainer took the full surface, which doubled the ARIA matrix by admitting `vertical()`.
- **T2**: exact v5 fidelity (activate, do not mark). Rejected because it leaves a second failing tab silent. Marking without activating was also rejected: it shows a failed save with no visible message until the reader hunts for the mark, worse than v5 for the common single-error case. Doing nothing is the bug this record exists to prevent.
- **T2**: `aria-invalid` on the trigger. Rejected on the spec: ARIA 1.2 deprecates it for `role="tab"`.
- **T3**: `localStorage` for the active tab. Rejected as navigational state masquerading as a preference.
- **F1**: Flex without `grow()`. Rejected: the asymmetric row is the main reason to reach for Flex over Grid.
- **F2**: `columnOrder` only, deferring `columnStart`. Rejected because v5 has both, so shipping one invents a gap Filament does not have.
- **P1**: requiring an explicit `key()` before persisting. Rejected as ceremony v5 does not impose, at the cost that rewording a heading forgets the preference unless a key is set (documented).
- **P3**: deferring footer and aside. Recommended and not elected.

## Consequences

The ADR-0028 deferral list is closed except container queries. The Schema/layout parity domain moves from Partial to Strong, with Wizard the only structural component still absent. Oriel now exceeds Filament in one user-visible respect (marked erroring tabs) and falls short in two recorded ones (`deferBadge`, `Tab::query`), both blocked on the same missing non-navigating server callback that blocks Wizard — which makes that callback the single highest-value primitive still unbuilt.

Two containers can now conceal a form field, and both are wired to the same reveal-and-mark mechanism, so adding a third concealing container in future means implementing `ConcealableRegion` rather than reinventing the contract.

## Deferred

- Container-query breakpoints (`@md` style), which v5 also supports.
- `Tables\Columns\Layout\Split` and `Stack`, the table-column layout components.
- `Tab::deferBadge()` and `Tab::query()`, both blocked as described above.
- Wizard, unchanged.
- Highlighting *which* item of a compound field failed, still deferred from ADR-0027 D2; the tab mark says a tab contains an error, and the field says something in it is wrong.

## References

Filament v5 verified live at `ref=5.x`: `packages/schemas/src/Components/Tabs.php`, `Tabs/Tab.php`, `Flex.php`, `Section.php`, `Components/Concerns/{CanBeCollapsed,CanPersistTab,HasId,HasKey}.php`, `packages/support/src/Concerns/{CanSpanColumns,CanOrderColumns,CanGrow,HasFromBreakpoint,CanBeContained}.php`, `packages/support/src/View/ComponentAttributeBag.php`, `packages/schemas/src/Concerns/InteractsWithSchemas.php`, `packages/schemas/src/Schema.php`, `packages/schemas/resources/js/index.js`, `packages/schemas/resources/js/components/tabs.js`, and issues #9832 and #16515. reka-ui `Tabs` and `RovingFocus` sources, and the shadcn-vue `tabs` registry item. W3C ARIA Authoring Practices (Tabs pattern), WAI-ARIA 1.2 (`tab` role, `aria-invalid`), WCAG 2.2 (1.4.1 with failure F81, 3.3.1). Tailwind v4 `order` and `grid-column` documentation.

Builds on ADR-0002 (node keys, canonical form, tolerant runtime), ADR-0005 (the error bag), ADR-0014 (chrome translations), ADR-0016 (checkpoint policy and concern placement), ADR-0017 (serialization-time closures), ADR-0024 (the icon registry), ADR-0025 (the localStorage precedent), ADR-0027 D2 (compound dotted-key aggregation), and ADR-0028 (the bounded vocabulary this record extends, and whose `persistCollapsed()` storage claim it corrects).

## Divergence recorded (2026-07-25, during ADR-0033)

`scrollable(false)` behaves differently from v5 and the difference was not noticed when T1 shipped. Verified at v5.1.1: `Tabs::$isScrollable` defaults true, and when it is false the Alpine component `tabsSchemaComponent` runs `updateTabsWithinDropdown()` on init and on a debounced resize, measuring each tab's pixel width against the container and moving the overflowing ones into an ellipsis "more tabs" dropdown rendered by an `x-filament::dropdown` in `tabs.blade.php`. Oriel's `scrollable(false)` wraps the list onto a second line instead.

Both keep every tab reachable, and the scrolling default (the case almost every table hits) is equivalent. The parity row keeps its status with this divergence noted rather than dropping to partial: the method exists and is honoured, and only the false branch's overflow treatment differs. Building the measure-and-collapse dropdown was weighed and not taken; it is a resize-observing pixel-measurement loop for a case a wrapped list already handles accessibly. Recorded in `docs/04-components/08-tabs.md` and in the parity row.

## Amended by ADR-0145 (2026-10-19)

The claim at :23 that v5's Tab defaults to two columns misread v5: Tab and Step lay out one column and inherit `Tabs::columns()` and `Wizard::columns()`. The name at :66 misread v5 too: the main axis setter is `alignment()`, and `align()` is a deprecated alias.


## Amendment (2026-11-26): ADR-0157

The refusals of `Tab::deferBadge()` and `Tab::query()` are superseded. Both grounds are gone: the non navigating GET exists (the options and columns endpoints), and a table already owns request state and scopes. ADR-0157 builds them for a table's tabs, with v5.12's name `lazyLoadedBadge()` and `deferBadge()` as its deprecated alias. On a layout tab inside `Tabs` both stay inert, and are now refused there by name.
