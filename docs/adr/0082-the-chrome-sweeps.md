# ADR-0082: The chrome sweeps

- Status: accepted
- Date: 2026-09-18
- Bundle: position 3 of the 1.0 gap sequence, the Ch1 and Ch2 clusters together, twelve rows

## Context

The gap map elects this position as "twelve rows, none larger than M, every one riding a mechanism Oriel has already built". Eleven of its thirteen cells were TRUNCATED by that document's own generator, so the ground and the member list of almost every row stopped mid-sentence in an ellipsis. Position 2 re-derived ten such grounds and two of the ten turned out to rest on something untrue; this position re-derived every one of its own against a fresh Filament v5.8.2 clone (`7f52d19`) and today's code, and the rate held.

**What the reconciliation found, before any of it was built.**

- **Two members DISSOLVED**, in the sense position 2 uses: they name a real v5 capability that has no gap here at all. `fetchSelectedRecords(false)` chooses whether v5's pipeline hands your closure hydrated models or a bare builder; Oriel's bulk action posts KEYS to a route the application owns and core never fetches anything, so there is no step to skip. `overlayParentActions()` opts into keeping a parent modal visible behind a nested one; Oriel's stack renders every entry in its own dialog, so that is already what happens and the flag's off state is a rendering mode Oriel does not have.
- **Four map claims were FALSE at source.** ReplicateAction is the SEVENTH preset, not the sixth. `ActionGroup`'s member is `dropdownMaxHeight()`, not `maxHeight()`, which does not exist at v5.8.2. `Actions::fullWidth()` is not "absent with no workaround"; it is Oriel's default with the polarity inverted. And "four of six members [of the trigger chrome] are one prop each with a shipped renderer home" can only be salvaged by counting `keyBindings()` among them, which needs a hotkey substrate neither side of this project has.
- **One row's size fell rather than rose.** The map sizes Modal chrome tail at M; three of its eleven members are not build work (one already refused in Oriel's own source, one belonging to the standing `extraAttributes()` DECIDE, one dissolved), which makes it S.

## Filament v5, re-verified

All claims re-derived at **v5.8.2** (`7f52d19`), confirmed the current stable tag on 2026-09-17 before the clone was taken, on a fresh clone rather than an inherited one.

## D1: the member list

Twelve rows confirmed, with two retirements inside them (the two dissolutions above) and the corrections listed in Context. Both halves of the `Actions::make()` DECIDE row resolve here rather than being carried: the node is covered by composition, one residue ships and one is refused.

## D2: the four decisions the maintainer took (2026-09-17)

1. **An author-declared `hidden()` on a column is enforced EVERYWHERE, not only on the wire.** Elected over the cheaper cut that drops the column from the tree and leaves search, sort and summaries operating on it. v5 gates its own search on the same `isHidden()` flag, and the cheaper cut would have meant a hidden searchable column silently widening what a search term reaches.
2. **`deferColumnManager()` matches v5's default, and that is BREAKING.** Elected over an additive opt-in, with v5's shape as the tiebreaker. Every table drawing a column manager now stages its toggles behind an Apply control.
3. **The two accessibility opt-outs ship.** `modalCloseButton(false)` and `modalAutofocus(false)` each remove something a reader relies on; elected on the precedent `closeModalByEscaping()` set, which shipped for exact v5 parity and put the cost on the author who asks for it.
4. **All three zero-demand mechanisms are built**: `keyBindings()`, `Actions::sticky()` and the dropdown geometry pair.

Two smaller questions were defaulted to their recommendation and are recorded here rather than asked, per the checkpoint protocol. `columnManagerTriggerAction()` ships the narrow label-and-icon subset now rather than waiting for an icon surface on `Action`. And `columnManagerResetActionPosition()` keeps Oriel's own footer default rather than adopting v5's header one, because the checkpoint elected exactly ONE breaking change on that surface and moving a control every reader already knows the position of is not it.

## What shipped

**Per-column chrome.** `width()`, `wrapHeader()`, `headerTooltip()`, `disabledClick()` and `verticalAlignment()` with its three shorthands. `disabledClick()` takes away the column's own url or action AND the table's `recordUrl()` row anchor, which is v5's own scope rather than a widening, so it is a fifth disqualifier on `isRecordLinkEligible()` and the anchor moves to the next eligible column.

**Author column visibility.** `hidden()`/`visible()`/`isHidden()` in v5's resolution order.

**Table chrome.** `searchPlaceholder()`, `defaultSortOptionLabel()`, `searchDebounce()`, `searchOnBlur()`, `emptyStateIcon()`, `emptyStateActions()`.

**Action chrome.** `badge()`/`badgeColor()`, `outlined()`, `keyBindings()`, and `ReplicateAction` as the seventh preset.

**ActionGroup chrome.** `tooltip()`, `buttonGroup()`, `dropdownPlacement()`, `dropdownAutoPlacement()`, `dropdownOffset()`, `dropdownWidth()`, `dropdownMaxHeight()`.

**Modal chrome.** `stickyModalHeader()`, `stickyModalFooter()`, `modalHidden()`, `modalCloseButton(false)`, `modalAutofocus(false)`, `modalSubmitAction(false)`, `modalCancelAction(false)`, `cancelParentActionsOnClose()`.

**Column manager chrome.** `deferColumnManager()` (breaking default), `columnManagerLayout()`, `columnManagerResetActionPosition()`, `columnManagerColumns()`, `columnManagerTriggerAction()`.

**Chart chrome.** `collapsible()`/`collapsed()` over the shared trait, `emptyStateHeading()`/`emptyStateDescription()`/`emptyStateIcon()`, and `registerChartPlugins()` as a client seam.

**Flex.** `sticky()`.

## The three decisions inside the build that are worth reading

**The column visibility enforcement is ONE mechanism rather than fifteen edits.** Fifteen sites across seven concerns read `$this->flatColumns` directly. The stored list is renamed to `$declaredFlatColumns` and `flatColumns` becomes a virtual property that filters it by the author's condition. Every reader is gated at once, behind the name it already reads, and the sixteenth is gated the day it is written. The condition resolves PER READ, which is what makes a Closure mean anything. The construction guards keep reading the declared set deliberately: a duplicate key is an error whatever today's condition says, and those guards run where no request exists for a Closure to resolve against.

**`keyBindings()` grows a mechanism rather than a dependency.** v5 binds through Alpine's `x-mousetrap` directive, which is a library plus a directive this project has neither of. What that directive does is compare four modifier booleans and a key, then click; that is the whole composable, and it is smaller than the adapter a library would need. The SPELLING stays Mousetrap's, because it is what a v5 author writes, and it is validated at construction so a typo is an error where it is written rather than a shortcut that never fires. One chord only: a sequence has no matcher here, so accepting one would take a binding the author believes in and never fire it.

**`Flex::sticky()` was built the wrong way first, and the measurement is the record.** `position: sticky` was tried on the reasoning that the browser already does what v5's two observers are written to reproduce. Measured in the playground, the row scrolled clean out of view: painted top -671 after an 800px scroll. A sticky element sticks within its PARENT's box, and a row in a flex-column page whose children each size to their own content has no range to stick through. That is why v5 uses `position: fixed`, and now so does this, with a place-holding element and two observers rather than an Alpine directive.

## What was refused, and on what

- **`persistSearchInSession()`, `persistColumnSearchesInSession()`, `persistColumnsInSession()`** — all three need the automatic write on every state change that ADR-0069 D5 refused BY NAME, with `SavedView::default()` shipped in its place; ADR-0025 D4 had already chosen localStorage over a session copy for the column preference. The parity row's own 2026-08-19 note said the URL-is-state doctrine did not support refusing them, and that note is correct and incomplete: ADR-0069's amendment is two days later and does refuse the mechanism.
- **`emptyState(view)` and `chart empty state actions`** — the first on ADR-0077 D1, which closed the View trio permanently; the second because v5 exposes it as a protected method a subclass overrides and Oriel's chart is a declarative builder, so the member would be invented rather than ported.
- **`rateLimit()`/`rateLimitedNotification()`** — v5 enforces them inside a Livewire mount step; Oriel's actions post to a route the application owns, so throttling is already the application's job, which is the line ADR-0035 Part B took for the same reason.
- **`ReplicateAction`'s three own members** — `mutateRecordDataUsing()` and `beforeReplicaSaved()` are closures running midway through a copy step that does not exist here (ADR-0046/0053), and `excludeAttributes()` has the sharper ground: it would put an attribute list the CLIENT sends in charge of which columns the server copies.
- **`modalSubmitAction()`/`modalCancelAction()`'s Action and closure forms** — the same closure-travel refusal, and a second way to say what `extraModalFooterActions()` already says.
- **`slideOverPosition()`** — the refusal already recorded in Oriel's own source, unchanged.
- **`registerModalActions()`** — v5's name-addressable registry for a live Livewire lookup, which has no analogue and no gap: an extra footer control is an ordinary Action node placed structurally.
- **`Actions::fullWidth()`** — refused as REDUNDANT rather than missing; v5's on state is Oriel's default and its off state is `grow(false)` per child.
- **`extraAttributes()`, `extraModalWindowAttributes()`, `extraModalOverlayAttributes()`, `modalClickThrough()`** — all blocked on the standing `extraAttributes()` DECIDE row, which must be answered once for all nine v5 surfaces rather than per row.

## Filed, not built

**`selectGroupsOnly()`**, and its shape is named so the next session does not re-derive it. v5's flag hides the per-row checkboxes and the select-all link, leaving the group checkbox as the only selection control, and that checkbox then selects every matching key in the group ACROSS EVERY PAGE (`tables/src/Concerns/HasBulkActions.php:173-206` at v5.8.2). Oriel's group checkbox is page-scoped and its own source says so. Shipping the flag on it would silently narrow v5, so the row needs the across-all-pages group selection ADR-0058 already filed at S/M, and that needs a THIRD state on the ADR-0022 selection envelope beside `explicit` and `all`. A new envelope mode is a protocol change, which this bundle's posture excludes by construction: additive props per member at most. It is the one row of the twelve that cannot be done inside a chrome sweep.

## Three defects found while building, none of them this record's subject

- **The renderer derived a column HEADING's wrapping from its CELL's**, because `headerClass()` returned `cellClass()` whole. v5 keeps `wrap()` and `wrapHeader()` apart. Corrected with the member rather than preserved beside it.
- **The stacked-avatar overflow pill fails contrast**: `text-muted-foreground` on `bg-muted` is #737373 on #f5f5f5, 4.34:1 against a 4.5 threshold. Twenty axe scans already ran on that page and none had seen it, because the pill appears only once a stack OVERFLOWS and no seed in the browser suite had more collaborators than the column's own limit.
- **An all-empty chart could not serialize at all.** `assertData()` refused a dataset with no points outright, so a query returning no rows THREW rather than drawing the empty state the author had just written. The guard's real subject is a MIX, which stays refused; a chart whose series are all empty is now legal, which is v5's own `isEmpty()`.

## Consequences

- **BREAKING**: every table with a column manager stages its toggles behind Apply. `deferColumnManager(false)` restores the old behaviour in one call.
- A column's heading no longer wraps because its cells do. A table relying on that gains `wrapHeader()`.
- One frozen fixture changes: a table with a column manager and no filters now carries the "Apply" string, which is the breaking change reaching the wire.
- Two glyphs and one more join the curated icon registry (`inbox`, `sliders-horizontal`, `columns-3`), each on the criterion the existing entries use: without them the headline case of a new member warns and draws nothing.
- `registerChartPlugins()` is a new host-facing export, the second after `registerIcons()`.

## Rejected

- **A second "Apply" chrome string** for the column manager — the deferred-filters string already says it, and one word with two keys is two things to translate and keep in step.
- **`position: sticky` for the sticky row** — measured and refuted; see above.
- **Emitting the chart's localized empty-state heading under a second key** — it has ridden `translations.no_data` since ADR-0061, and emitting it twice would change every shipped chart fixture to say what it already said.
- **A container-level `fullWidth()` on Flex** — the per-child `grow()` concern at the wrong scope and the opposite polarity.

## References

- ADR-0025 (the column manager and its D4 localStorage divergence), ADR-0030 (the deferred-filters shape the staged manager reuses), ADR-0033 L1 (the anchor precedence `disabledClick()` joins), ADR-0034 L1 (the columns-layout mode both empty states serve), ADR-0046/0053 (the closure-travel refusal), ADR-0058 (the across-all-pages group selection `selectGroupsOnly()` waits on), ADR-0063 (the geometry levers shed after a visual pass, and the bounded-literal-class device the dropdown width reuses), ADR-0069 D5 (the session-persistence refusal three members rest on), ADR-0077 D1 (the View trio's permanent closure), ADR-0078 (the badge vocabulary reused on a trigger), ADR-0081 (the Vue absent-boolean trap paid for again here).
- Filament v5.8.2 (`7f52d19`): `packages/tables/src/Columns/Column.php`, `Columns/Concerns/CanBeHidden.php`, `Columns/Concerns/CanBeDisabled.php`, `Columns/Concerns/HasTooltip.php`, `packages/support/src/Concerns/HasWidth.php`, `CanWrapHeader.php`, `HasVerticalAlignment.php`, `packages/tables/src/Table/Concerns/HasColumnManager.php`, `CanSearchRecords.php`, `CanSortRecords.php`, `HasEmptyState.php`, `packages/tables/src/Concerns/HasBulkActions.php`, `packages/actions/src/Concerns/CanOpenModal.php`, `HasParentActions.php`, `HasDropdown.php`, `HasKeyBindings.php`, `CanBeOutlined.php`, `CanBeRateLimited.php`, `packages/actions/src/ReplicateAction.php`, `packages/schemas/src/Components/Actions.php`, `packages/widgets/src/ChartWidget.php` and its `ChartWidget/Concerns/HasEmptyState.php`.

## Amendment 2026-09-23: the reset's position is reversed to Header, and the modal takes its reset from v5

**The Footer default this record chose for `columnManagerResetActionPosition()` is REVERSED, BREAKING.** D2's closing paragraph kept Oriel's footer against v5's header on the ground that the checkpoint had elected one breaking change on this surface and that moving a control every reader knows the position of was not it. That ground was sound for one control in isolation. It stopped being sound when the filter form's reset gained a position too (ADR-0097 D1): the maintainer elected v5's Header on BOTH resets at ADR-0095 C2 ("Adopt Header for BOTH (BREAKING, wider)"), because keeping Footer here while the filter form adopted Header would put the two reset controls one table carries in two different places for a reason no reader could name. One position doctrine across both controls outranks the stability of one of them. `ColumnManagerResetPosition`'s docblock and `HasColumnManager`'s default now say Header, the wire carries only `resetPosition: "footer"`, and a table that wants the old placement says `columnManagerResetActionPosition(ColumnManagerResetPosition::Footer)`.

**One fact this record did not have, found by re-verifying rather than inheriting.** v5.8.4 (`168ecae`) IGNORES the position inside a modal on both controls. Its column-manager modal renders `column-manager.content` rather than the component that reads the position (`index.blade.php:722`) and draws its reset as an extra modal footer action after Apply (`Table/Concerns/HasColumnManager.php:257-264`); the filters modal does the same (`index.blade.php:616`, `Table/Concerns/HasFilters.php:263-270`). This record's modal branch honoured a header position, added after the rule 3 pass found a table asking for the header in a modal and getting no reset at all, which was a real defect repaired in a direction v5 does not take. Asked at the 2026-09-23 checkpoint, the maintainer elected to mirror v5: a modal manager always puts its reset in its footer after Apply, and `columnManagerResetActionPosition()` beside `ColumnManagerLayout::Modal` is refused at serialization as an inert control, on the `filtersFormWidth()` precedent.

**The footer order is v5's too.** The manager's footer drew Reset before Apply; v5's is Apply then Reset (`column-manager/index.blade.php:59-75`), and so was the filter form's already. Both footers now read Apply, Reset.

**Blast radius, measured rather than carried.** Fixture bytes: zero, because canonical form omits the default on either side of the flip and no fixture sets a position; the MEANING of an absent key flips on the three fixtures carrying a manager (`nodes/table-interactive.json`, `pages/table-interactive.json`, `nodes/table-saved-views.json`), which no renderer test read placement from. The ADR-0095 record priced "0 assertions" and missed one: `tests/ColumnManagerChromeTest.php:50-55` pinned the Footer default and was rewritten. The browser assertion it named at `OrielProjectsTest.php:1523-1565` had drifted to `:1654-1699` and would NOT have moved on the flip, because the projects demo set Header explicitly; the demo now carries no position (a modal refuses one) and the assertion measures the modal's footer reset instead: one reset, below the last toggle, centred on the Apply row, right of Apply. The renderer had no placement test at all on either control, and now has one per position.

## Amended by ADR-0145 (2026-10-19)

The modal setters and `outlined()` are refused when the action opens no modal or draws as a link, and a toast action left at the toast's link default refuses `outlined()` too.

## Amended by ADR-0146 (2026-10-20)

`Actions::fullWidth()` is no longer refused. The refusal at line 71 held while `Actions::make()` was only the composition `Flex::make([Action::make(...)])`, where the on state is the default and the off state is `grow(false)` per child. The review's D26 added the row itself: `Actions::make([...])` is a Flex whose children default to `grow(false)`, and `fullWidth()` lets them grow so they share the row. It is built as a Flex subclass and writes no new wire node. ADR-0146 D26 lists what stays unported (hiding the row when every action is hidden, the label and content positions).

## Amended by ADR-0147 (2026-10-20)

The ActionGroup `tooltip()` listed at line 44 no longer renders as a native `title`. ADR-0147 D33 draws it through the vendored tooltip, opened on hover and focus, and the trigger also takes `icon()`, `iconPosition()`, `iconButton()` and `size()`. A flattened group refuses all five, `tooltip()` included, which it used to drop silently.

## Amendment (2026-11-29): ReplicateAction copies the record

The maintainer sent the refusal of `ReplicateAction`'s own members back for re-examination, and ADR-0170 removes its ground: Oriel now runs an action's closure on the page's call route, so the copy step exists. Re-read at 5.9.0 (`vendor/filament/actions/src/ReplicateAction.php`): `setUp()` fills the form from `Arr::except($record->attributesToArray(), getExcludedAttributes())` passed through `mutateRecordDataUsing()`, and its action replicates with `$record->replicate(getExcludedAttributes())`, fills the copy with `$data` (or, with no form and blank data, the mutated attributes), calls `callBeforeReplicaSaved()`, saves, and marks `success()`; `afterReplicaSaved()` is a deprecated alias of `after()`; `$replica` is injected by name; the success title is "Replicated".

Built under those names. `excludeAttributes()`'s other ground, a client-sent attribute list, never applied: the list is the author's, read on the server where the action is found again from the page's definition. `ReplicateAction` sets that closure as its default `action()`, so an author's `action('/url')` replaces it and posts to the application's route as before; its modal form, when a `schema()` is given, is filled from the record unless the author fills it (`Action::declaresPrefill()`). Divergences: no modal without a form (ADR-0163 Defaulted), and `using()` is not offered. Tests: core `tests/ReplicateActionTest.php` (the copy with excluded and mutated data around the hooks, the redirect with `$replica` and the notification; the form filled on the row's round trip, validated, and its data on the copy), two of three red before the change, the third (an application route) its positive control. Docs `docs/actions/prebuilt.mdx`.

## Amendment (2026-11-30): ReplicateAction's modal heading

BREAKING. v5's `ReplicateAction::setUp()` (5.9.0) heads its modal "Replicate :label" with `getRecordTitle()` and labels its submit "Replicate" (`actions/resources/lang/en/replicate.php`). Oriel's preset set neither, so a confirmed or form replicate was headed by its label alone, an accidental difference no ADR chose. Aligned: once the preset opens a modal (`requiresConfirmation()` or a `schema()`), it is headed by the record's title (`Action::recordConfirmationHeading()`, the table's title before the model label, as DeleteAction is) and submits with "Replicate"; an author's `modalHeading()` or `modalSubmitActionLabel()` given afterwards wins. Test: core `tests/ReplicateActionTest.php` (heading and submit label), red before the change.

