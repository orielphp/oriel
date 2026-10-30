# ADR-0078: Actions on a global search result, and the popup role that permits them

Date: 2026-09-08

Status: Accepted

## Context

The last item of the ninth election, and the record it needed was never about actions. `getGlobalSearchResultActions()` had been filed `rejected` since ADR-0052, re-examined once, re-sized once, and elected once, and across all of that the thing standing in the way changed twice. It is worth stating the sequence, because each step was a correction rather than a refinement.

ADR-0052 refused the member on the grounds that v5's callback "receives a live component instance", the seam already refused for `createOptionAction()` and `manageOptionActions()`. The rejection re-examination (2026-08-18) falsified that: `getGlobalSearchResultActions(Model $record)` is an ordinary `public static function` receiving only the record, and v5's host is `class GlobalSearch extends Component` with no `HasActions` at all. Nothing here was ever component-bound.

ADR-0072 D1b then elected the member to be BUILT at S, and returned it to filed when the size was measured rather than estimated. Two measurements moved it, and the decisive one was Oriel's own markup: a probe placing one anchor inside a `role="option"` raised `[serious] Interactive controls must not be nested` on every option. v5 has no such constraint because v5 uses no roles here at all. So what actually blocked the port was never v5's architecture; it was the accessibility structure ADR-0052 built as a deliberate divergence PAST v5.

That row then named its own resolution, and the ninth election took it: move the popup to the APG combobox-with-grid-popup pattern, the one popup role that permits interactive descendants while keeping `aria-activedescendant`. It also carried an unresolved falsifier, inherited deliberately: **if the grid popup cannot keep `aria-activedescendant` moving without a second keyboard axis, it is L.**

## The gate: the falsifier, settled by probe

The falsifier was settled before anything was built, with a throwaway probe against the real vendored input, driven by REAL key presses (the item-4 lesson: a programmatic `.focus()` and a real key press disagree in the decision-relevant direction), read from the accessibility tree rather than from the visual highlight, and scanned by axe on the open state.

**Verdict: M holds.** The evidence, in the order it decided things.

**The keyboard model keeps both axes, and the second one is opt-in.** This is the falsifier's actual subject, and the answer is APG's own `gridFocused` guard: left and right are swallowed ONLY while a row is active. Measured with real keys, the caret moved `8 → 6` on two ArrowLefts with no row active, and held at `6 → 6` (and live, `3 → 3`) once a row was active. So a reader who never walks into the popup never loses a key, and there is no second axis for them to absorb. The axis is entered, not imposed.

**The activedescendant chain tracks every move.** Row axis: down/down/down across a group boundary, wrapping at both ends, up wrapping back. Cell axis: right into the cells, wrapping inside the row, left wrapping to the last, and a row move re-entering at the title cell. Every id resolved to a real element in the accessibility tree, with a role and an accessible name.

**axe is clean, with a live positive control.** This is the part that could not be reasoned about, because ADR-0072 D1b's failing measurement is what created the row's current shape. Same page, same axe, same run, with only the two roles swapped in the live DOM:

| popup structure | violations |
| --- | --- |
| `grid` / `rowgroup` / `row` / `gridcell` | `page-has-heading-one[moderate]` (pre-existing, below the helper's floor) |
| `listbox` / `group` / `option` | **`nested-interactive[serious]x2`** plus the same moderate |

D1b's finding reproduced and cleared. `aria-required-children`, `aria-required-parent`, `aria-allowed-role` and `nested-interactive` all pass affirmatively rather than merely being absent, and the popup joins NO exclusion: it is scanned by the ordinary helper, not the marker-keyed one that is `Select`-scoped.

**One finding the project's own gate cannot see, and it is now a decision.** The probe read axe's `incomplete` array as well as `violations`, which `assertNoAccessibilityIssues()` does not. `aria-haspopup="grid"` produces a **critical** `aria-valid-attr-value` INCOMPLETE: "Unable to determine if aria-controls referenced ID exists on the page while using aria-haspopup". It was attributed by removing only that attribute — with it, one incomplete; without it, zero violations and zero incomplete; dropping `aria-controls` instead is a real `aria-required-attr[critical]` violation, so that is not an escape. This is an axe-core limitation (it declines to resolve `aria-controls` when a popup may be lazily rendered), not an authoring bug, and the attribute is kept, because ARIA 1.2 makes it a MUST: "Elements with the role combobox have an implicit `aria-haspopup` value of `listbox`. If the combobox popup element has a role other than `listbox`, authors MUST specify a value for `aria-haspopup` that corresponds to the role of its popup." Omitting it would leave the implicit default telling assistive tech the popup is a listbox, which is the one fact this record changes.

## Filament v5.8.1 verified

Re-verified against a fresh clone at v5.8.1 (`2a8d99a`), which is a bump from the v5.8.0 the previous session recorded; the row's evidence had been grounded at v5.7.8. Four claims hold at identical line numbers, two moved, and both moves were re-checked by hand rather than taken from a report.

- The template still carries **zero `role=` and zero `aria`** (`packages/panels/resources/views/livewire/global-search.blade.php`), against positive controls: `role=` appears in 10 v5 blade files and `aria` in 35, both unchanged.
- Result actions are still forced to `Action::LINK_VIEW` (`GlobalSearch/GlobalSearchResult.php:28`), and **now also to `Size::Small`** (`:29`), which is new at v5.8.1.
- `getGlobalSearchResultActions()` is still an ordinary static returning `[]` (`Resources/Resource/Concerns/HasGlobalSearch.php:67-70`), same lines.
- The host is still `class GlobalSearch extends Component` with no traits at all (`packages/panels/src/Livewire/GlobalSearch.php:10`).
- Action anchors are still siblings of the result anchor inside a roleless `<li>` (`global-search.blade.php:94-147`), same lines.
- **The "twenty-prop ceiling" is 22.** `packages/support/resources/views/components/link.blade.php` gained `formId` (`:8`) and `tag` (`:19`). The row's own size argument was written against 20, so the ceiling it was measured against has moved and this record re-states it rather than inheriting the number.

## Checkpoint verdicts

### D1 — the action subset: the whole portable half of 22 (elected: the widest option)

The recommendation was `label`/`icon`/`url` plus `disabled`, with the rest priced as later annotations. The maintainer elected `full`, and building it produced a more useful answer than either estimate: **14 of the 22 port, 6 are refused, and 2 are structurally absent**, and the difference between those last two categories is the part worth keeping.

PORTED: `href` (as `url`), `icon`, `iconPosition`, `iconSize`, `color`, `badge`, `badgeColor`, `badgeSize`, `size`, `weight`, `labelSrOnly` (as `hiddenLabel`), `target` (as `urlInNewTab`), `tooltip`, `disabled`.

REFUSED, because there is no capability here to point at: `form` and `formId` (bind the control to a Livewire form; there is no form in a search popup), `type` (an HTML button type, meaningful only for a control that submits a form), `loadingIndicator` (toggles Livewire's `wire:loading` treatment, a runtime affordance rather than a property of the link), and `iconAlias` (Filament's icon-alias registry, an indirection ADR-0024's named registry has no equivalent of, and adding one would be a second way to say one thing). One more is refused for **ambiguity rather than absence**, which is a distinction this project has not had to make before: `keyBindings` would put a global shortcut on an action rendered once per visible result, naming several controls at once with nothing to choose between them.

STRUCTURALLY ABSENT, which is not the same as refused: `spaMode` opts a link into Livewire's `wire:navigate`, and every Inertia navigation is already a client-side visit, so there is no non-SPA mode to opt out of. `tag` chooses between `<a>` and `<button>`, and Oriel DERIVES it from `url()` versus `action()`, so an author cannot contradict their own click behaviour the way v5's `tag`-beside-`href` permits.

**One narrowing is recorded rather than hidden, and it is why this lands `partial` rather than `full`.** v5's `Size` enum has five cases; Oriel's shared `TextSize` has four, with no `xl`, and its own docblock records that divergence as deliberate. So `size`, `iconSize` and `badgeSize` port onto a vocabulary one step narrower than v5's. Widening `TextSize` would repaint columns and entries that share it, which is not this member's decision to take, so three members are honestly one step short and the row says so.

### D2 — the keyboard contract, and the pin restated on a measurement

The recommendation was that the grid changes NOTHING for a reader who never touches actions, pinned by the ADR-0052 tests passing UNCHANGED. The first half holds and is the design constraint. **The pin as stated does not, and the honest version is more useful.**

The behaviour is preserved exactly: up and down walk results across group boundaries and wrap at both ends, Enter opens the active result, Enter with no cursor is still left alone so a surrounding form submits, the first Escape closes and the second clears, and a new result set still drops the cursor. Left and right are additive and guarded, per the gate.

What moves is where `aria-activedescendant` POINTS, and that is part of the role change rather than incidental to it. It names the title `gridcell` rather than the row, for two reasons, the second of which was measured rather than argued. The ARIA grid role says "authors SHOULD ensure the element that receives focus is a `gridcell`, `rowheader`, or `columnheader` element", and a row is not in that list; APG's own grid-popup example points at a cell on every move. And the announcement is better: the title cell is named `"Novaline Rollout"` where the row is named `"Novaline RolloutEditArchive"`, because a row's accessible name concatenates its action labels. A row-anchored variant was built first, precisely because it would have preserved the old assertions byte for byte, and it was discarded on that measurement.

Measured against the shipped suite, **31 of 33 renderer tests passed the grid change untouched**, and the two that did not are the feature: the popup's role name, and the click target moving from the row to the title cell (a row-wide click handler would swallow a click meant for an action cell inside it). One further assertion was **masked** rather than passing, and that is recorded because a masked assertion reads exactly like a passing one: the `role="option"` check sits in the same `it` block as the role name, so it never ran. At the browser layer ADR-0052's own keyboard test passes **unchanged and by name**, because it asserts `aria-activedescendant` is not null rather than which element it names.

### D3 — the wire and the registry: a narrow descriptor under Action's keys (elected: recommendation)

Global search has no protocol footprint at all, and still does not: the actions ride the endpoint's own JSON beside `title`, `url` and `details`, exactly as those do. **No fixture changed and none was added, and the protocol moved zero bytes for the second time on this surface.**

The descriptor is not an `Action` node, and the reason is the one this project applies everywhere else. A search popup has no modal host, no enclosing form, and no envelope, and it closes the moment a reader picks something, so `requiresConfirmation()`, `schema()`, `prefill()` and `keepOpen()` would have nowhere to happen. Reusing the class would have shipped those members inert, which is the thing this project refuses on principle. What IS shared is the KEY VOCABULARY, deliberately, so the renderer reads one dialect: `url` XOR `action` (guarded exclusive, both directions), `method` omitted at `post`, `color` omitted at `primary`, and `urlInNewTab` — note that last one, where `Action`'s authoring method is `openUrlInNewTab()` but the key it writes is `urlInNewTab`, and matching the key is what matters.

Rule 10, for the two halves that are not simply ports:

| Capability | Where v5 does the work | Verdict |
| --- | --- | --- |
| Producing the actions | `getGlobalSearchResultActions(Model $record)`, a static on the resource | PORTS unchanged, under v5's own name and signature. |
| Describing one action | An `Action` instance, re-defaulted to `LINK_VIEW` and `Size::Small` | RE-SHAPED. A descriptor carrying `Action`'s keys without `Action`'s machinery, per the inert-member rule. |
| Mutating from a result | `wire:click` added by `toLinkHtml()` | RE-SHAPED. A `sendJson` POST through the one non-visit seam, because there is no Livewire runtime to dispatch to. |
| The element | An authored `tag` prop beside an `href` | DERIVED, per D1. |

The application owns the mutating endpoint, on a route it registered, exactly as it owns the search endpoint (ADR-0052 D3). **The security boundary does not move and gains no new layer**, which is worth stating because a write is a bigger thing than a read: the write's authorization is the application's route middleware and its own controller, the same two places a cell action's write is authorized. Oriel adds no gate of its own here and does not pretend to.

### D4 — the demo and the mutation seam (elected: both action kinds)

The recommendation was one navigating action, keeping the whole feature GET-shaped. The maintainer elected one navigating and one mutating, which costs the live-click verification and buys the more honest demo.

`ProjectResource` declares both, and the pairing is not a convenient one: "Archive" posts to the very route the table's own cell action posts to, and archiving is exactly what that resource's `getGlobalSearchEloquentQuery()` excludes, so the row a reader archives from the popup is gone from the next search. The write and the D3 scoping boundary demonstrate each other. `UserResource` deliberately declares NONE, so the popup's rows are ragged with real resources rather than only in a unit test.

One endpoint serves both callers rather than two routes serving one capability, and the reply is negotiated: the cell action redirects back and its notification rides the ADR-0007 flash, while the search action gets JSON carrying the inline `oriel` bag, because a request that navigates nowhere produces no response for a flash to ride on.

## Three defects this work found in itself

**The tolerant parser silently dropped the whole feature, and only a DOM assertion caught it.** `tolerantGroups()` rebuilds each result from a whitelist of keys, which is the right design and meant `actions` was discarded on arrival. The server was correct end to end — the endpoint's JSON carried both actions, verified by reading it directly — and the popup rendered none. A test that asserted only the endpoint's payload, or only that the request fired, would have passed on a feature that reached nobody. The parser now carries actions under the same tolerance rule as the results themselves: an action needs a label AND somewhere to go, and one with neither is dropped rather than drawn as a control that does nothing.

**A declared colour reached the wire, the template and nothing else, and only the visual pass caught it.** `color: "danger"` was serialized, parsed, read by the class binding, and applied to no pixel: the template called `surfaceColor()`, which resolves a colour to a cva VARIANT for a button or badge and returns an empty `.class` alongside it, and the binding used only `.class`. A link is a text surface, so `textColor()` is the resolver, and `danger` maps to `text-destructive` there. Every test passed, because none of them asked what colour the control was — and axe could not help either, since a control that renders in the default foreground has no contrast problem. This is the condition-true-consequence-false shape this project has recorded before, and rule 3(b)'s visual pass is the only instrument that found it. The assertion added afterwards checks the semantic TOKENS rather than "some `text-` class", because the size tuner legitimately emits `text-xs` on every control, and it is positive-controlled: red on the defective call, green on the fix. Contrast was then measured in both modes with the colour actually landing, since the earlier axe runs had scanned an uncoloured control: `color-contrast` PASSES affirmatively in both, and the destructive token is theme-aware (`oklch(0.5 0.22 27)` in light, `oklch(0.74 0.18 25)` in dark).

**A stale bundle made a correct fix look like a broken one.** The parser fix landed after the last renderer build, so the playground bundled the previous `dist` and the browser tests failed against code that was already right. The order is renderer THEN playground, and mtime moving on both is the check; this is the third session to pay for it and the first to have the diagnostic ready.

## Consequences

**This member's history is the clearest case yet of a rejection outliving its reason.** It was refused on a claim about Filament that was false, re-examined and falsified, then held by a genuine constraint that was Oriel's own and nobody had connected to it, then sized against a ceiling that has since moved from 20 to 22. Three different reasons across four records, and only one of them was ever true. The rule rule 10 already encodes is the one that would have shortened this: a refusal names specific work, and re-reading it as a category ("a result links somewhere; it does not carry buttons") is what let a preference ride a technical claim for six weeks after the claim died.

**Reading axe's `incomplete` array found something the gate has never been able to see.** The project's helper reads `.violations` only, so a critical needs-review finding is invisible at every severity. One is now documented with its attribution measurement, deliberately kept, and named as a cost. Whether the gate should read `incomplete` is a wider question than this bundle and is filed rather than taken, because turning it on would surface needs-review findings across every existing axe assertion at once.

**The popup exceeds v5 structurally by more than before, not less.** v5's template still carries zero roles and zero aria, so the whole grid, the activedescendant chain, the live region, and the two-axis keyboard are Oriel's, and the port is of v5's CAPABILITY rather than its markup. The three narrowed size members are the only place this lands short.

## Filed, not built

- **Should the axe gate read `incomplete` as well as `violations`?** (S to change, unknown in blast radius.) The gate's severity floor is serious-and-above on `.violations`; needs-review findings are unread at every severity, and this bundle found a critical one. The cheap falsifier, named so a later session does not re-derive it: add `incomplete` to one existing assertion and run the playground's axe suite. If nothing else surfaces, it is a one-line helper change; if the suite lights up, each finding is its own triage and the change wants a bundle.
- **A fifth size step.** `size`, `iconSize` and `badgeSize` port onto `TextSize`'s four cases where v5 offers five. Adding `xl` is a one-case enum change and a class-map entry, and it repaints nothing by itself, but it widens a vocabulary that columns and entries share, so it belongs with whatever next touches those rather than here.
- **A confirmation on a result action.** Refused in D3 as an inert member, and the shape of the real answer is named: it needs the popup to survive its own action long enough to host a dialog, which is the ADR-0018 modal lifecycle reaching a surface outside the envelope.

## Amendment 2026-09-10 (the tenth election's verdict 1): a second size vocabulary, `Schema\Enums\Size`

This record typed three action props on `Schema\Enums\TextSize` (`src/Search/GlobalSearchResultAction.php:83,91,93@159fccda8f`) and filed the shortfall as "a fifth size step for the shared size vocabulary", reading Oriel's four-case `TextSize` against v5's five-case `Size` and proposing to add `xl` to the former. **The filing was falsified at the tenth election and the item was elected in a different shape.**

Re-read at v5.8.1 (`2a8d99a`) from a fresh clone, and re-confirmed as current stable by tag listing at the start of this session rather than assumed: **v5 has THREE size vocabularies, and Oriel's `TextSize` is at exact parity with the one it is named after.**

| v5 enum | Cases | What it types |
| --- | --- | --- |
| `Support\Enums\TextSize` | 4 (`xs`, `sm`, `md`, `lg`) | six display surfaces: TextColumn, ImageColumn, `Text`, `UnorderedList`, ImageEntry, TextEntry |
| `Support\Enums\Size` | 5 (`+ xl`) | `size` (`actions/src/Concerns/HasSize.php:10,21`) and `badgeSize` (`support/src/View/Concerns/CanGenerateButtonHtml.php:33,67`) |
| `Support\Enums\IconSize` | 6 (`+ xl`, `2xl`) | `iconSize` (`support/src/Concerns/HasIconSize.php:10,12`) |

So the filed change did not exist: adding `xl` to `TextSize` would DIVERGE from v5's own `TextSize`, and would still leave `iconSize` short. The real narrowing was never a missing step; it was that three ACTION props were typed on the DISPLAY vocabulary. Oriel's `Schema/Enums/TextSize.php` docblock had recorded the distinction correctly since ADR-0049, and neither the filing nor the parity row read it.

**The verdict was taken AGAINST the electing session's own recommendation**, which was to state the narrowing as deliberate on parity-is-the-floor grounds, since `xl` on a search-result action is breadth with no measured consumer and this project has refused twenty-plus inert v5 controls on exactly that reasoning. The reasoning that beat it: a second vocabulary is not an accident to be refused here, it is what v5 HAS, and what this project actually refuses is a vocabulary INVENTED for one surface. A five-case `Size` used by action-shaped surfaces is a port.

### What shipped

`Schema\Enums\Size`, five cases, and all three props on `GlobalSearchResultAction` type on it. `TextSize` is untouched and is left with exactly one consumer, `src/Schema/Concerns/Display/StylesDisplayText.php:34@bb665c2e34`, the display concern it is named for.

**`iconSize` moves too, and the sub-question the verdict left open was put at the checkpoint rather than defaulted.** The verdict says `size` and `badgeSize` reach parity and "`iconSize` still wants `IconSize`", without saying which vocabulary it sits on meanwhile. Elected: all three onto `Size`. Leaving `iconSize` on `TextSize` would have kept an action prop typed on the display vocabulary, which is the divergence the verdict itself named as the row's real problem, and would have left it two steps short rather than one. So `iconSize` is explicitly SHORT rather than parity, and porting `IconSize` is FILED rather than absorbed, because a third vocabulary wants its own decision about which surfaces carry it.

The renderer carries the second vocabulary as a SEPARATE literal class table, `ACTION_SIZE_CLASS` and `actionSizeClass()` beside the existing `SIZE_CLASS` and `sizeClass()` (`../oriel-vue3/src/lib/displayTuners.ts`), rather than a fifth entry in the display table. That separation IS the verdict: a fifth entry would let a display surface emit a size v5's own display vocabulary does not have, recreating the divergence in the renderer after removing it from the builder. Both directions are asserted, so the separation is a tested property rather than a comment: `xl` maps on the action table and is ignored with the ADR-0002 dev warning on the display one, and `2xl` (real in v5, on the enum this does not port) is ignored on both.

### The wire, and what did NOT move

Nothing. Global search has no protocol footprint at all (ADR-0052), so a result action is a plain descriptor in the endpoint's own JSON and there is no fixture to touch: `badgeSize` and `iconSize` return zero hits across `fixtures/**`. Canonical minimisation is unchanged and still asserted, an absent size being an absent key rather than a null, so the renderer's defaults stay the only place a default lives.

### One narrowing this amendment ADDS to the record rather than closes

Measured while re-verifying, and it is on a different axis from the vocabulary. v5 forces `->defaultSize(Size::Small)` on a result action (`GlobalSearchResult.php:29`) and its button generator resolves an unset size to `Size::Medium` rather than to no size class at all (`CanGenerateButtonHtml.php:63-64`, emitting `fi-size-md`), with an unset `badgeSize` resolving to `Size::ExtraSmall` (`:67`). Oriel's renderer defaults `size` to `xs` and `iconSize` to `sm` (`OrielGlobalSearch.vue:687,697`). The vocabularies now match and the defaults do not. It is left alone deliberately, because changing a default repaints every result action in every consumer and that is not a vocabulary member's decision, and it is filed beside the `IconSize` question so the next session inherits both rather than rediscovering them.

One citation in the row this amendment corrects: `badgeSize` is a `generateButtonHtml()` PARAMETER with inline default resolution, not a property with a fluent setter, so the earlier "types `badgeSize`" was right about the enum and loose about the mechanism.

## Related

- ADR-0052 established global search, the registry, and the listbox popup this record re-roles. Its "Not ported" line and its rule-10 "Result actions" row are superseded here, and its stated reason is corrected rather than quietly dropped.
- ADR-0072 D1b re-sized this member from S to M and named the grid shape, on the axe measurement this record's gate reproduces as a positive control.
- ADR-0033's amendment is why the mutating action rides `sendJson`: a bespoke transport 419'd on every real click while both test layers passed.
- ADR-0068 is the non-navigating-write lineage the mutating action follows, minus its form-level composition, which needs a form.
- ADR-0024 owns the curated icon registry the actions name icons from.

## Amendment, 2026-09-16: the third size vocabulary, and why it arrived from somewhere else

The tenth election's verdict 1 shipped `Schema\Enums\Size` and FILED `IconSize`, "because it wants its own decision about which surfaces carry it". The 1.0 gap read then carried that as DECIDE row 7, framed as the only thing keeping this row off `full`. Both the filing and the framing were right about this surface and incomplete about the decision.

**What forced it.** `IconColumn::size()` and `IconEntry::size()` took a bare `?string` with no vocabulary anywhere, and v5 types BOTH of them on `IconSize` (`tables/src/Columns/IconColumn.php:144`, `infolists/src/Components/IconEntry.php:123`, re-verified on a fresh clone at v5.8.2, `7f52d19`). The icon prop on those two was also INERT: `OrielTableCell.vue` drew every icon cell at a hard-coded `size-4` and read the declared size nowhere, so all six of v5's sizes and every value that is not a size painted identically. A member repairing those four surfaces therefore could not ship vocabulary-neutral — any typing at all is a choice of vocabulary, and the only non-narrowing choice is the enum v5 uses. So the decision was taken at the 2026-09-16 checkpoint on that measurement rather than deferred a third time.

**`Schema\Enums\IconSize` exists with v5's six cases, and `iconSize` on this surface types on it.** That closes the vocabulary axis, the last narrowing this row carried, and the row reaches `full`. Oriel now mirrors all three of v5's size vocabularies — four, five and six cases — each on the surfaces v5 puts it on, rather than two of the three. All three were re-confirmed at v5.8.2 rather than inherited from the tenth election's v5.8.1 reading, and all three held unchanged.

**The renderer's `ICON_SIZE_CLASS` gains `2xl` and the note above it is discharged.** It said the sixth case "belongs with the four OTHER Oriel surfaces whose icon size is still typed on no vocabulary at all", which named exactly the four this member repaired. That note was written by the eleventh election's visual pass, which found `iconSize` inert on THIS surface; the same shape was sitting on four more, and it took reading the type rather than looking at a screen to find it.

**One deliberate divergence travels with the enum.** v5's setters pass an unrecognised string straight through as a raw CSS size (`IconSize::tryFrom($size) ?? $size`). Oriel refuses it by name, because the renderer compiles sizes to authoring-time Tailwind class literals and an unknown value would reach a lookup that returns no class — which is exactly the silent acceptance the enum was introduced to end. Parity is the floor.
