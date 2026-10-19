# ADR-0112: The item-container flags

Status: accepted

Date: 2026-09-27

## Context

ADR-0111 found, while re-deriving the Builder, that v5 declares five item-container flags on the Repeater and on the Builder, and a sixth on the Builder alone: `addable()`, `deletable()`, `reorderableWithButtons()`, `reorderableWithDragAndDrop()`, `inset()` and `blockIcons()`. No row had inventoried them, so the Repeater row moved `full` to `partial` and the Builder kept `partial` on them, sized S together and elected as one pass. This session is that pass. Editor content fakers (S-M) and nested action parent data (M) were on the ladder behind it and did not enter; both are carried named below.

One conflict with the brief, reported as found: the brief sized the pass S, and the checkpoint elected v5's reorder default, a breaking change that grew it to M (twelve frozen fixtures moved, every repeater and builder demo gained a grip).

## Research decay: Filament v5, re-verified

v5.9.0 (`222ece3`) is still the latest stable tag by `git ls-remote` on 2026-09-27, read from a fresh clone.

- **The declarations.** The Repeater declares `$isAddable`, `$isDeletable`, `$isReorderable` (default `true`), `$isReorderableWithDragAndDrop` (`true`) and `$isReorderableWithButtons` (`false`) at `packages/forms/src/Components/Repeater.php:50-58`; the Builder the same at `Builder.php:51-59`, plus `$hasBlockIcons` (`false`) at `:65`. v5's docs say it outright: "A button is displayed on each item to allow the user to drag and drop to reorder it" (`packages/forms/docs/12-repeater.md:143`). Oriel's `reorderable()` was opt-in, a divergence no record carried.
- **The gates.** `isReorderable()` is false while the field is disabled; `isReorderableWithDragAndDrop()` and `isReorderableWithButtons()` are each their flag AND `isReorderable()` (`Repeater.php:912-929`). `isAddable()` is false while disabled or at `maxItems`, `isDeletable()` while disabled (`:931-951`). The Builder's are the same (`Builder.php:1020-1058`).
- **What each OFF state removes.** The add action and the add-between action are drawn only when addable (`Repeater.php:1735, 1753`; `Builder.php:1808, 1836`); delete only when deletable; the drag handle only with drag and drop, the up and down pair only with buttons, the first item's up and the last item's down disabled (`Repeater.php:1639-1645`). The simple layout puts the same controls in its row (`:1830-1847`); the table keeps a reorder column only with more than one item and a reorder control, and an actions column only with a clone, delete or extra action (`:1952-1953`). The Builder's header is drawn only when something is in it, `$hasBlockIcons` counting (`Builder.php:1680`), and the icon sits before the label (`:1726-1728`).
- **The actions behind them.** Delete is visible when deletable, move up and move down when reorderable, the drag reorder when reorderable with drag and drop (`Repeater.php:424, 464, 504, 548`). So a mount of move up or move down still succeeds with the buttons off.
- **The duplicate is not an add.** `isCloneable()` checks disabled and `maxItems` only (`packages/forms/src/Components/Concerns/CanBeCloned.php:18-29`), so `addable(false)` keeps the duplicate, although the `maxItems` check already counts a duplicate as an added item.
- **The relationship save ignores the flags.** `saveToRelationship()` deletes every existing record the state no longer holds and creates one per state item without a record (`Repeater.php:1002-1090`); neither `isAddable()` nor `isDeletable()` is consulted, and Livewire state is client-writable.
- **`inset()` is dead.** Both classes keep it as `@deprecated No longer part of the design system` returning `$this` (`Repeater.php:838-843`, `Builder.php:835-840`); the docs do not mention it.
- **The keyboard.** v5's drag handle is a Sortable handle with no keyboard path, so with the buttons off (the default) a keyboard user cannot reorder. Oriel's grip has carried arrow keys since ADR-0043.

## Decisions

The checkpoint ran two rounds. The first asked D1 to D3 together; the second asked D5, which the adversarial review surfaced, and restated it once because the first answer's note described the other option.

- **D1, the reorder default: "BREAKING: default on, as v5".** Elected against the recommendation (keep opt-in). Reorder is on unless turned off, and the wire carries `reorderable: false` rather than `reorderable: true`. Two defaults yield, as v5's do: a relationship-backed repeater without an order column (v5's `relationship()` calls `reorderable(false)` and `orderColumn()` calls `reorderable($column)`, `Repeater.php:997` and `:956`), and a header-less stacked item, which has nowhere to draw the controls. A DECLARED reorder in either place is refused, as `reorderable()` without an order column already was.
- **D2, server enforcement: "Enforce on relationship saves".** On a relationship-backed repeater, `validateRelationship()` refuses the whole request when a row has no record key under `addable(false)`, or an existing record is left out under `deletable(false)`, as it refuses a claim on another parent's record. A plain repeater has no row identity, so there the flags are controls, as in v5.
- **D3, the duplicate: "A duplicate is an add".** `addable(false)` removes the duplicate with the other add controls.

One sub-question was defaulted and is recorded here: the default reorder and the default remove go quietly under `itemHeaders(false)`, as in v5, rather than requiring `deletable(false)` beside it (that would have broken every header-less repeater for no reader).

- **D5, closures at a guard: "Hide, never throw".** A contradiction between plain values (literal `true` and `false` written in the schema) is refused at construction, because it can never be right. A closure is followed: evaluated per request, and the control it would enable is simply not drawn, and folded off the wire. `addable(fn () => $user->can('add'))` beside `addActionLabel()` hides the button and its label for a reader who cannot add. This amends ADR-0063, which refused its header guard on evaluated closures, so the page threw only for the readers a closure enabled and a suite running as the other role stayed green; ADR-0067's order-column guard takes the same rule. A value lever (a label, an alignment, an item label) counts as declared whatever computes its value: only an on/off condition is followed.

## The members

**Repeater (shipped whole).** `addable()`, `deletable()`, `reorderable()` (now default on), `reorderableWithButtons()` and `reorderableWithDragAndDrop()`, in one shared concern the Builder uses too.

- The grip is still the drag handle and still takes the arrow keys, so drag and drop with the buttons off is not a drag-only reorder. `reorderableWithDragAndDrop(false)` removes the grip and its arrow keys, so without `reorderableWithButtons()` it would leave no way to reorder, and that is refused.
- The button pair are native buttons named "Move item N up" and "Move item N down", the ends disabled. Focus stays on the button that moved the row; when the move takes the row to the end of the list and that button goes disabled, focus passes to its partner rather than to the body.
- Every mode: stacked (the controls in the header, before the heading), simple (inline, before the value) and table (in the reorder column). In the table the actions column goes when no row has a duplicate or remove control, and a row's Hidden values then ride its last cell.
- `addable(false)` removes the add button and the duplicate and drops their chrome from the wire; add chrome beside a plain `addable(false)` is refused. `deletable(false)` removes the remove button.
- On a relationship-backed repeater D2 holds at `validateRelationship()`.

**Builder (shipped whole).** The same five on the same concern, plus `blockIcons()`. `addable(false)` removes the picker whole, the between-block pickers included, and drops the picker's props and words from the wire; the picker's levers beside a plain `addable(false)` are refused. `blockIcons()` draws each block's own icon in its header before the heading, hidden from assistive technology; one with no block icon, or beside `blockHeaders(false)`, is refused. A header left with nothing in it is not drawn, as in v5.

**`inset()` (refused, both).** A deprecated no-op in v5.9.0. There is nothing to port.

**Mode interplays, stated.** `simple()` and `table()` take every flag, their controls needing no header. `addBetweenAction()` and `searchable()` go with the picker under `addable(false)`. `relationship()` defaults the reorder off without an order column. `itemHeaders(false)` takes the default reorder and remove quietly and refuses a declared reorder, the buttons included. `disabled()` locks every add, duplicate, remove and reorder path.

## Found in passing

- **A disabled field could be reordered.** The grip rendered enabled on a disabled repeater or builder, and `move()` and `applyOrder()` never checked, so the arrow keys and a drag both reordered a field the reader could not otherwise touch. v5 hides the controls there. Fixed: the grip and the pair are disabled, the Sortable binding is dropped, and both mutators refuse.
- **The docs snippet check constructs and never serializes.** `tests/DocsSnippetsTest.php` runs each example's builder chain but never calls `toNode()`, so an example that the guards refuse at render passes. The Builder page carried one (`blockHeaders(false)` beside `reorderable()`, `collapsible()` and `cloneable()`), corrected here; the check itself is filed below.
- **Three summary sentences named shipped work as open.** The Forms: fields scorecard, its API-similarity paragraph and the closing paragraph of `filament-parity.md` still listed ToggleButtons' width, size and flow, `filtersResetAction()`, the testing helpers and `ImportColumn::enum()` after ADR-0111 shipped them; corrected.
- **The dark axe ledger lost its head at session start.** The baseline's dark-mode verifier failed with one exception "matching nothing", but the ledger held 240 scans to the light run's 411 and its first marker sat in the 31st test file: every record before `OrielPaginationModesTest` was gone, so the failure was lost evidence rather than a changed finding. The verifier's floor (200 scans) let the partial ledger through.

## Adversarial review

One Opus slice probed the write path and the flag logic by execution, then re-probed twice after the fixes. It found one critical, two high, five medium and several low findings; every one below was fixed red first unless marked recorded.

- **R1, critical, pre-existing.** `validateRelationship()` tested membership with `whereKey()`, which casts an integer key, while `saveRelationship()` matched claims by exact string. A key written `+5`, `05`, `5.0` or `5abc` passed as a member of record 5 and then missed it, so the save deleted record 5 and created a new one, under `addable(false)` and `deletable(false)` as well. The playground's `integer` rule let `+5` through. Claims now match a member's key exactly.
- **R3, high, pre-existing.** The rows `validateRelationship()` returned were the raw request rows, so a row carrying `project_id` moved a record to another parent through `fill()`. Rows now carry only the declared fields and the key; the re-probe found a literal `disabled()`, `dehydrated(false)` or `hidden()` field and a declared field named like the foreign key still leaked, so those are dropped too, and the foreign key and a morph type always are.
- **R2, high.** The flag closures were evaluated without the parent record at the boundary, so `fn (?Model $record) => ...` passed there while the page hid the control, and a typed `RrProject $record` crashed with a TypeError. They now receive `$record`, and after the re-probe `$operation` and `$context`.
- **R4, medium.** The save ignored the flags, so a record inserted after validation was deleted under `deletable(false)`, and a bare save created rows under `addable(false)`. The save now keeps it, and refuses any row it cannot match to a held record, a record deleted since validation included.
- **R5 and R6, medium and low.** Several guards evaluated closures and refused on the result, which threw only for the readers a closure enabled. The maintainer elected D5; every flag guard now refuses plain declarations only and folds what a closure turns on, the ADR-0063 header guard, the order-column guard, the simple and table levers and the picker's search levers included. The re-probe found three paths still depending on a closure's value (the no-reorder-control refusal, an order-column closure, the mode levers); converted.
- **R7, low.** A header-less item still carried the remove word for a control it never draws; dropped.
- **R8, low.** A renderer test dispatched through Vue Test Utils' `trigger()`, which skips a disabled element, so it passed without reaching the handler; it now dispatches on the element beside a positive control.
- **I6.** The adapters drew a duplicate from a wire carrying `cloneable` with `addable: false`; they now gate it themselves.
- **Round three.** The fix for R2 introduced N4 (medium): the operation was inferred from `$parent->exists`, but a create saves its parent before its rows, so the save read an edit and refused what a create-only flag allows; a parent saved in the request now reads as a create. The same round found a literal hide on a container not honoured, `disabledOn('edit')` and `hiddenOn('edit')` (the usual lock after creation) still written on an edit, a declared field named after the related primary key rewriting the key, and a table repeater's reorder refusal depending on a headers closure that decides nothing in that mode. All fixed red first: the boundary now decides any condition it can decide from the operation alone.
- **Mutation, as part of the review's close.** One renderer mutant survived the first pass: nothing pinned `deletable: false` in simple mode. Pinned, then killed.

Recorded, not changed: two activations inside one JavaScript task revert each other, which real input cannot produce; a HasOne accepts two keyless rows (pre-existing, unrelated); a scoped relation lets an edit move a record out of scope when the scope column is a declared field; `collapsed(fn)` implies a plain `collapsible()`, as v5's does, so a header-less item still refuses it; `addActionLabel(fn)` and `addActionAlignment(fn)` compute a value rather than a condition, so they count as declared beside a literal `addable(false)`; a numeric closure in `minItems()`, `maxItems()` or `defaultItems()` is still checked on its value, since a contradictory count has nothing to fold into; `disabled()` on a relationship-backed repeater is enforced in the UI only, where the flags now hold at the server.

## Divergences from v5

- `addable(false)` removes the duplicate.
- On a relationship-backed repeater, `addable(false)` and `deletable(false)` hold at the server.
- A reorder with neither control, a declared reorder with nowhere to draw or keep it, add chrome beside a plain `addable(false)`, and a `blockIcons()` that would draw nothing are refused.
- A record key must match a member's key exactly, and a row reaches the save with only the fields the form saves.
- A closure is followed, never refused.
- The grip takes the arrow keys, so drag and drop is never the only way to reorder.
- The button pair keeps focus on the moved row.

## Verification

- Core: 4,374 tests (4,310 at session start), PHPStan level 9 clean, Pint clean. Renderer: 2,003 passing and 1 skipped (1,982), typecheck clean, lint with the two warnings it started with (`OrielImage.vue`, self-closed `<img>`), and all three build guards, `check:classes` extended by four literals. Playground: 596 (591), Pint, Prettier, PHPStan, vue-tsc and ESLint clean.
- Browser suite, whole, both modes, at the final heads: 882 passing and 6 skipped of 888 in each (869 of 875 at the baseline), and the axe verifier found its 7 documented exceptions all still matching over 415 scans in each mode. A line-count and inode watch on the ledger saw it reset only at each suite's start. One earlier run was discarded: core was edited while its dark half ran.
- Mutation, against committed work, each file restored from a byte backup and checked clean against git: 21 core mutants (the default reorder, both D2 refusals, the duplicate fold, exact key matching, the row allowlist, the save's delete skip and its unmatched-row refusal, the no-control refusal, the header fold, the header guard, the remove word, the relationship default, the picker fold, the icon refusal, the flag context, the create inference, the hidden-container walk, the primary-key strip, the operation-only condition, the table headers exemption), all killed; 10 renderer unit mutants, all killed after the simple-mode pin; 4 browser mutants rebuilt through both bundles (focus hand-off, actions column, row alignment, empty header), all killed, each served chunk's hash differing from the base under the mutant and equal to it once restored, the alignment one also by its class literal, 1 then 0 then 1.
- Rule 6, against the transport: the flags gate existing writes and add no path, but D2 changes what the relationship save accepts, so it was driven live on `https://oriel-playground.test/oriel-locked-tasks`. A reorder saved through the real form (POST 200, CSRF live, payload order as moved) and the positions permuted; a forged add and a forged drop sent with the session's token came back 422 with their messages and wrote nothing; a tokenless off-browser POST got 419, the control proving CSRF was on the route. An in-page fetch without a token was not a valid control: Laravel's `PreventRequestForgery` accepts a same-origin `Sec-Fetch-Site`. The order was restored through the form and read back identical (write and restore).
- Visual, light and dark at 1280 and 390: every flag state on `/oriel-item-flags` and the locked page. The pass found the simple and table row controls riding 8 to 10px above their input (pre-existing for the grip and remove), fixed and pinned by a geometry test; no page overflow at 390.

## Filed, with sizes

- Editor content fakers (S-M), carried named. Re-derived at the clone this session, read only: `FakerProvider` registers `filamentRichContent()` and `filamentMarkdown()` on Laravel's Faker; `RichContentFaker` and `MarkdownFaker` are fluent document builders over a shared `ContentFaker`, macroable, with no wire or request import anywhere (`packages/forms/src/Components/ContentFaker.php`, `RichEditor/RichContentFaker.php`, `MarkdownEditor/MarkdownFaker.php`). Oriel's port would take the RichEditor field rather than v5's `RichContentAttribute` as its configuration and refuse the members built on concepts Oriel does not have (custom blocks, mentions, text colours, JSON storage).
- Nested action parent data (M), carried named and re-derived: v5 reads a parent's raw data off the live Livewire action stack (`$parentAction`, `getRawData()`, `$mountedActions`), and an Oriel nested action is its own request, so the parent's unvalidated form state would need a transport of its own and a live check, CSRF being in play.
- The docs snippet check serializing what it builds (S): run `toNode()` on each example that yields a component, so a refused combination fails the check.
- The axe verifier's floor (XS-S): compare the ledger's scan count against the other mode or the test markers rather than a fixed 200, so a ledger that lost its head fails loudly.

## Consequences

- Twelve frozen fixtures moved under D1, each regenerated from the server's output: `repeater.json`, `repeater-simple.json`, `builder.json`, `builder-add-between.json`, `builder-block-headings.json`, `builder-picker.json`, `builder-search.json` and `builder-unknown-type.json` gained the grip's `reorder` word; `repeater-chrome.json`, `repeater-relationship.json`, `repeater-table.json` and `builder-chrome.json` dropped `reorderable: true`. Two fixtures added: `nodes/repeater-flags.json` and `nodes/builder-flags.json`.
- `repeater` and `builder` gain `reorderableWithButtons` (true only), `reorderableWithDragAndDrop` (false only), `addable` and `deletable` (false only); `reorderable` flips to false only. `builder` gains `blockIcons` (true only). Translations gain `move_up` and `move_down` with the buttons; `reorder` follows the grip, `remove` the remove button, and the add chrome and `clone` leave with `addable(false)`.
- Two new refusal messages: `relationship_not_addable` and `relationship_not_deletable`.

## Amendment 2026-09-27 (ADR-0113 Part 0b): closure counts and key-named fields

- **Counts follow D5.** A contradiction between `minItems()`, `maxItems()` and `defaultItems()` that a closure decides is no longer refused at build; plain contradictions still are. This record's "a numeric closure is still checked on its value" is withdrawn. The verdict that sent it here assumed validation already enforced a closure count, and it did not: `derivedShapeRules()` compiled `min:`/`max:` only for literal ints, so a closure count was a client affordance the server never held, and a closure `maxItems()` did not cap the rows validation compiles. Both evaluate through `getMinItems()` and `getMaxItems()` now, v5's names.
- **A declared item field named after a column the relation writes is refused** (the foreign key, the related record's key, a morph type), where the relation is resolved and at build once the form names its record or model, as a dotted item name is. R3's strip dropped it in silence with the reader's value, and is removed as unreachable.

## Amended by ADR-0145 (2026-10-19)

`Repeater::defaultItems()` takes `int|Closure`, with the guards run on the resolved count.
