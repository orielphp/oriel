# ADR-0062: compound item machinery

Status: accepted, SPLIT at implementation. The reconciliation, the research and all six checkpoint verdicts are complete and recorded here. One defect found and fixed; a second found and filed unfixed. None of the cluster's nine capability members shipped, and the reason is stated rather than softened: the session ran out of room to carry any of them through renderer, playground, geometry assertions and visual pass, and shipping their PHP builders alone would have put wire props on the protocol that nothing reads.
Date: 2026-08-13
Amends: ADR-0043 (the clone contract), ADR-0061 V2 (the OptionSearch escape posture, corrected below)

Filament v5 verified at **v5.7.6, commit `e220b31`**, confirmed current stable by querying packagist's version list (nothing above `v5.7.6`) and cloned at the tag. Same reference ADR-0056 through ADR-0061 cite, so the v5 half has not decayed since 2026-08-05.

## The cluster reconciliation

The election's bundle 9 names nine members across **two** parity rows, `Repeater` and `Builder`. Three corrections, and the first two are the useful ones.

**The session brief's expected territory was already shipped.** The brief opened this bundle expecting "item-level tuners (collapse/collapsed, cloneable, item labels, add/delete/reorder toggles, min/max items if unbuilt)". Every one of those landed in ADR-0043 and is visible in `Repeater.php` as a declared setter. The brief was written from the bundle's TITLE; the election's own member list was correct. This is the fifth time in this roadmap that a claim about Oriel's own code, read off a summary rather than off the code, has turned out false, and the first time the reading came from the session brief rather than from an earlier record.

**The ceiling was ONE row, not two, and it was knowable before any work started.** Row `Repeater` is `partial` for eight reasons, two of which (`relationship()`, `orderColumn()`) the election EXPLICITLY places outside this bundle. So that row could not convert whatever shipped. Row `Builder` is `partial` for five, of which `defaultItems()` is already a recorded deliberate refusal, so it was the only convertible row. That is the same ceiling correction ADR-0061 had to make after the fact; making it before the fact is the improvement.

**Two row-blindnesses, both of the completeness kind rather than the depth kind.** `persistCollapsed()` and `addActionAlignment()` are live v5 members with no parity row at all — neither is named as deferred, so nothing in the inventory knows they exist. Separately, the "technically constrained" table still carries `| Repeater / Builder | forms-fields | partial | Needs a recursive, variable-length node shape with index-stable validation-error mapping |`, an entry the ADR-0043 close-out already falsified in prose two tables above it. Re-annotated with this ADR.

## Verdicts

**D1 — itemLabel derivation.** No decision was needed: the premise was already the shipped design. `Repeater::itemFor()` evaluates the closure server-side against `state` (the row) and `index`, which is exactly v5's own injection pair, and a closure cannot travel, so ADR-0058's argument holds unchanged. What IS decidable is `truncateItemLabel()`, elected **v5-literal, ON by default**. The stated cost turned out not to exist: the renderer's item label already carries `truncate` unconditionally, so Oriel's shipped default ALREADY matches v5's and porting the setter is purely additive — it only has to make the `false` case removable. Recorded because the checkpoint priced the option wrongly in the maintainer's favour and the correction should not be lost.

**D2 — collapse ownership.** Also already correct, and verified rather than assumed on both sides. v5 holds collapse in Alpine `x-data` seeded once from PHP, keeps it across a Livewire round trip via `wire:ignore.self`, and persists it to `localStorage` only under `persistCollapsed()`. Oriel holds `collapsed` on its own `CollectionItem`, seeded from `collapsedByDefault()`, and preserves it across a reactive patch because the wire re-read takes only `describe()`'s shape fields and never the collapse flag. Same posture, no divergence to elect. `persistCollapsed()` is filed, not built, as an unnamed row.

Collapse × the ADR-0053 B4 per-row conditional: they do not interact, and the reason is structural. A conditional flip arrives as an `only: ['envelope']` reactive patch, the watch re-reads SHAPES only, and `collapsed` is not a shape field, so a hidden-by-condition field inside a collapsed item resolves exactly as it does inside an expanded one and the item stays collapsed across the round trip. A collapsed item's values still submit: collapse is `v-show`, so the fields stay mounted and the row stays in `rows`. Both are pinned indirectly by the existing suite rather than by a test named for them, which is honest to state as a gap.

**D3 — clone semantics. A live defect, not a decision.** See below.

**D4 — the action family.** The closure seams REFUSED, `addActionAlignment()` elected to ship (unbuilt, see the split). Every v5 customisation seam here is `xxxAction(?Closure $callback)` invoked as `fn (Action $action) => …`, the closure-travel shape ADR-0046 and ADR-0053 have each already refused. `addBetweenAction()` is refused twice over: it is hardcoded `->visible(false)` at `Repeater.php:322`, so it renders nothing at all unless that same refused closure turns it on. `addActionAlignment()` is the one member of that row that is a declarative prop rather than a closure, and it is declared on BOTH compound fields (`Repeater.php:256`, `Builder.php:226`), so it belongs in a shared concern — the ADR-0060 placement lesson, which also absorbs the `addActionLabel()` currently duplicated verbatim on the two classes.

**D5 — the CARRIED sub-claims, both closed.** They had been carried twice; they are now verified, and they fall opposite ways.

- **TagsInput at depth: the claim is FALSE.** It IS exercised inside a Builder block — `oriel-playground/app/Resources/ProjectResource.php` gives its `quote` block the schema `[Textarea::make('quote'), TagsInput::make('sources')]`, with an in-code comment saying the nesting is deliberate, and `tests/Feature/ProjectContentBuilderTest.php` asserts the resulting `content.*.data.sources` node name and round-trips real array values through fill, validate and persist. The claim should never have been carried a second time.
- **KeyValue at depth: the claim is TRUE.** KeyValue appears nowhere inside a Repeater item or Builder block in any of the three repos — not in a test, a fixture, or a playground demo. Neither does v5 do it in its own suite: `tests/src/Forms/Components/KeyValueTest.php` and the dedicated `RepeaterTest.php`/`BuilderTest.php` share no ground. Filed with a command-backed negative, elected to be BUILT, and not built (see the split).

**D6 — the mutation seam.** Clone identity, elected and executed. See below.

## The defect this bundle actually shipped

`useItemCollection.duplicateItem()` copied a row with a shallow `{ ...row }`. A Builder's row is `{type, data: {…}}`, so a duplicated block and the block it came from held ONE `data` object; the nested write path walks INTO that object to reach `data.text`, so **editing the copy rewrote the original**, in the DOM and in the submitted payload alike.

A Repeater was never affected, and the difference is depth rather than luck: a repeater's leaf write replaces at the row's top level (`row['meta'] = value`) and never descends, while a builder's always descends one segment. That scope is now a positive control in `tests/repeater.test.ts` rather than a claim, which matters because the moment a repeater row grows a nested value it would have joined the builder.

`commit()` carried the same shallow copy and is fixed with it: it handed the form a payload still pointing at this field's own nested objects, so a later in-place write could reach into state already handed over, including state a request is carrying. `deepCloneRow()` closes both, rebuilding plain objects and arrays while carrying Files, Dates and Blobs by reference on purpose — those are values a row legitimately holds and that a structural copy would corrupt or refuse.

**Why the existing suite did not catch it.** The shipped clone test asserted that a duplicate's VALUES match its source, which is true of an aliased clone too. Nothing edited the copy afterwards. That is rule 11's shape one level out: the test named the feature and asserted an adjacent property that a broken implementation satisfies just as happily.

## A second defect, found and NOT fixed

Part 0b set out to close the last unescaped LIKE surface: the table's own search interpolates a reader's term raw at three sites, so searching `%` matches every row. Pinned red, exactly as filed.

The fix is not the three-line change the item assumed, and the reason is a defect in **already-shipped** code. `OptionSearch` (ADR-0061 V2) escapes with `addcslashes($search, '%_\\')` and emits no `ESCAPE` clause. Verified directly against SQLite:

- unescaped `%` → matches every row (the known defect),
- `addcslashes` with **no** `ESCAPE` clause → matches **nothing**,
- `addcslashes` with an explicit `ESCAPE '\'` → correct.

MySQL treats backslash as its default LIKE escape, so the shipped posture works there; SQLite has no default escape character, so on SQLite the select and relation-manager picker searches almost certainly return nothing for any term containing `%` or `_`. The playground runs SQLite. Applying the same posture to the table's search reproduced exactly that: the red pin went from "matches everything" to "matches nothing", which is a different wrong answer, so the change was reverted rather than shipped.

The correct fix emits an explicit `ESCAPE` on every LIKE, across all three surfaces at once, and it is a design question rather than a patch because Laravel's fluent `where()` has no ESCAPE affordance and dropping to `whereRaw` loses the JSON-arrow compilation the dotted-path branch depends on. **Filed as its own item, at S/M, with this evidence attached.** It should be elected before any further search work, because every surface that escapes today is escaping into a clause that cannot read the escape.

## Rule-10 mapping

| Row member | Verdict | The seam |
| --- | --- | --- |
| `truncateItemLabel()` | PORT (unbuilt) | Pure CSS class in v5; Oriel already truncates, so only the `false` case is new |
| `itemHeaders(false)` | PORT with a guard (unbuilt) | Removes the whole header row in v5; Oriel would refuse combining it with an opted-in control the header is the only place to draw |
| `simple()` | PORT (unbuilt) | Genuinely changes the state shape to a flat scalar list; wrap on fill, unwrap on commit |
| `table()` | PORT (unbuilt) | Render-only over an unchanged shape; v5 pairs columns to fields positionally and silently drops the overflow, which Oriel would refuse |
| `addActionAlignment()` | PORT to a shared concern (unbuilt) | Declarative prop on both fields |
| `addAction()` / `deleteAction()` / `cloneAction()` / … | REFUSE | `fn (Action $action) => …`; a closure cannot travel (ADR-0046, ADR-0053) |
| `addBetweenAction()` | REFUSE | The same closure seam, and inert without it (`visible(false)` hardcoded) |
| `blockPickerColumns()` | PORT (unbuilt) | Breakpoint-keyed grid; `GridVocabulary` already speaks it |
| `blockPickerWidth()` | PORT (unbuilt) | Bounded token; Oriel's `Width` already covers it |
| `blockPreviews()` | REFUSE | An author-supplied Blade view per block type, fed raw state — a template seam Oriel does not own and cannot put on the wire |
| `itemNumbers()` / `blockNumbers()` | Stay refused | Confirmed near-inert in v5 (below) |

## v5 findings worth keeping

- **`itemNumbers()` is near-inert.** Its only consumer sits INSIDE `if (filled($itemLabel))` (`Repeater.php:1682-1694`), so `itemNumbers(true)` with no `itemLabel()` renders nothing at all. Oriel's existing decision to number unconditionally is vindicated rather than merely different.
- **`minItems` is inert as a client gate.** `getMinItems()` has no reader outside its own trait, and neither `Repeater::isDeletable()` nor `Builder::isDeletable()` consults it, so v5's delete button never stops at the floor. Oriel's `atMin` does. Oriel is ahead here, which is the rarer direction.
- **`table()` silently drops fields.** Once the positional counter reaches the declared column count, remaining schema components — including `Hidden` ones — are not echoed into the row at all (`Repeater.php:2059`).
- **The block picker has no keyboard navigation.** No arrow-key handling exists in the dropdown component, the Blade wrapper, or the picker view; entries rely on native tab order. Oriel's picker has had pointer AND keyboard selection since ADR-0043.
- **The item action factories are duplicated, not shared.** `getCloneAction`, `getDeleteAction`, `getReorderAction`, `getCollapseAction` and six more are hand-copied between `Repeater.php` and `Builder.php` with near-identical bodies and no shared trait.

## What is filed

Everything in the rule-10 table marked "unbuilt", each with its semantics and v5 cites recorded above, plus: `persistCollapsed()` and `addActionAlignment()` as newly-named rows; the KeyValue depth-coverage gap (D5, elected and unbuilt); and the LIKE `ESCAPE` defect at S/M, which now blocks the Part 0b carry.

## Execution, 2026-08-13 (ADR-0063)

Written the same day this record was, by the session that executed it. Three things here were WRONG and are corrected there rather than left standing.

**The rule-10 table's Repeater names are Repeater-only.** `truncateItemLabel()` and `itemHeaders()` have Builder equivalents spelled `truncateBlockLabel()` and `blockHeaders()`, so each row member is a PAIR of setters. `Builder` does not extend `Repeater` in v5 at all: both extend `Field`, which is why every shared-looking member is two parallel declarations.

**`addBetweenAction()` is not refused twice over on the Builder.** The hardcoded `->visible(false)` this record cites is `Repeater.php:322` only; `Builder.php:299` is `visible(fn (Builder $c) => $c->isAddable())`. So the add-between BUTTON is a live v5 affordance on that field and Oriel simply lacks it. The closure-seam refusal for customising the action stands; the inertness claim does not.

**The clone-scope claim is false.** This record says a repeater escaped the defect on depth and warns that "the moment a repeater row grows a nested value it would have joined the builder". Building exactly that row (a KeyValue, D5's own subject) and reverting `deepCloneRow` to the shallow copy leaves it GREEN while all three builder tests go red. The property was never the value's shape, it is the write path: `addressOf()` gives `items.0.meta` a one-segment path, so a repeater replaces at the row's top level whatever the value is, and `bindItemFields()` refuses a dotted field name at construction. The immunity is structural.

**`blockPickerWidth()` derives itself** from the column count when undeclared (`Builder.php:1192-1214`), which this table did not record and without which `blockPickerColumns()` is broken by construction. Both levers were built and then shed on the visual pass; see ADR-0063.

**The LIKE `ESCAPE` defect filed above is fixed**, and it was wider than the filing: five compilers over six authoring surfaces, the global search palette and the QueryBuilder's text constraint having been named by nothing. D5's KeyValue depth gap is closed. The nine members' remaining state, and the identity blocker that keeps `relationship()` unbuilt, are in ADR-0063.

## Amended by ADR-0147 (2026-10-20)

D4's refusal of the closure seams is narrowed. ADR-0147 D34 builds `deleteAction()`, `cloneAction()` and `addAction()` on Repeater and Builder in the bounded shape of `ModalTableSelect::selectAction()`: the closure receives the control as an Action, and only its label (the button's accessible name, with the row's position appended when the label lacks it) and a confirmation with its colour survive; any other setting is refused by name. A confirmation on `Builder::addAction()` is refused, because the add opens the block picker, and `addBetweenAction()` stays refused.
