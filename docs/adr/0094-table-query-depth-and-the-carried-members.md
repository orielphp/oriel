# ADR-0094: Table query depth, and the members that were carried to reach it

Date: 2026-09-22
Status: accepted

Gap position 7, cluster Q, plus the three members the previous positions carried and two riders that were one line each. Ten members shipped across nine parity rows, TWO rows closing outright, a tenth row filed and closed in the same change, and two rows moving off `missing`. Filament v5 re-confirmed at **v5.8.4 (`168ecae`)** on a fresh clone; the tag has not moved since ADR-0090 found it moving for the first time in four elections.

Every size below was re-derived at source before anything was written, because every cell in the map that named one was truncated mid-sentence. Three sizes moved and the reasons under two more were wrong while the numbers were right.

## D0. The map's generator does not exist, and the repair it was asked for is impossible

The brief for this session named an instrument repair: *dev's gap-map generator truncates table cells mid-word with a literal U+2026 at ~290 chars. Remove or raise the limit, regenerate.*

**There is no generator.** `docs/gap-to-one.md` is a hand-maintained file. The search that establishes it runs three ways, each with its own control: no file under `dev/` or `bin/` names the map (positive control: `dev/ParityParser.php` and `bin/build-parity-dashboard.php` both name `filament-parity.md`, the file that DOES have a generator); no composer script writes it (`parity:html` is the only generator script and its target is the dashboard); and `git log --all --diff-filter=A` over the whole history returns exactly two files matching `gap`, the map and its guard, with no tool beside them.

**And the text cannot be regenerated, because it was never written down.** `tests/GapToOneTest.php:220-224@1cf92b79` says so in the sentence that justifies the ceiling being a number rather than a ban: *"forbidding it outright would fail on 56 cells whose lost text cannot be recovered from anywhere: the full strings were never committed."* The truncation was applied by a session's own output, once, in 2026-09-15, and committed in that shape.

**So the repair this instrument can actually take is the one the ceiling was designed for**, and it is the one taken here: rewrite the cells a session touches, in full, from source — the five cluster-Q cells and the one carried member's — and ratchet the ceiling to the count that leaves. The count falls 47 to 23 in this change. It has now fallen four times — 73, 56, 47, 23 — by three different routes: rewriting grounds, closing rows, and re-deriving cells. **Three sessions have now opened this map on a truncated cell and had to re-derive the ground from nothing**, which is a recurring cost rather than a one-off, and the only thing that ends it is the count reaching zero.

## D1. The reordering row's last residue: a pivot is THREE write sites, not one

**`Record reordering` moves `partial` to `full`**, closing the only member it still named.

v5's pivot branch is 18 lines and ONE fork (`tables/src/Concerns/CanReorderRecords.php:29-46` at v5.8.4): `$relationship->newPivotQuery()->whereIn($keyColumn, $order)->update([$orderColumn => <CASE expression>])`, gated on `$relationship instanceof BelongsToMany && in_array($orderColumn, $relationship->getPivotColumns())`. The key column forks the way `recordKey()` already forks here — the pivot class's key under duplicates, `getRelatedPivotKeyName()` otherwise (`:33-35`).

**Oriel's write cannot fork in one place, and that asymmetry is the whole of the size.** v5 ASSIGNS `1..N`, so it has one statement to redirect. ADR-0055 D4 made Oriel's write a PERMUTE of the values the claimed rows already hold, which reads the sequence column in three places:

1. the held-value read, which is where the defect actually bit;
2. the null-normalising maximum, which must be taken over the pivot or it reads the related table's column;
3. the update itself.

**The defect this closes was SILENT, and the shape it took is worth recording because it is the opposite of what the row predicted.** The row says `applyReorder()`'s update "reaches the related model's table rather than the pivot", which is true of the statement. What a reader saw depended on the related table: with a `position` column of its own holding equal values, every held value read back the same, the permute became a no-op, and a drag did nothing at all with no error. With distinct values, the drag permuted the WRONG TABLE's rows. Neither state is an error anyone would report as a reorder bug.

The boundary needed **zero** changes. `validateReorder()`, `everyKeyIsInScope()`, `constrainToRowKeys()`, the reorder mode flag, `reorderOrder()`, the ADR-0071 trigger and the whole renderer take no edits, because a pivot key already travels as `_key` under ADR-0047 D4 and the scope query IS the relation.

**The seam is four facts rather than a relation handle**, shaped exactly like `recordKey()`'s three and for the same stated reason: `HasQuery` says the table "accepts a builder for any model, since the table reads only declared column attributes and never depends on the concrete model", and growing a `BelongsToMany` on the Table would reverse that for one feature. The column LIST is pushed rather than the verdict, because the subclass's `table()` names the reorder column after `getTable()` has run — which is when v5 tests the same list too.

## D2. The table's poll, and the guard that needed no code

**`Async and live table loading` moves `missing` to `partial`**, on the first of its two members.

`poll()` is S and the map's "much cheaper than the cell implies" is right about it: `CanPoll` is a shared concern with two consumers, the renderer's `useOrielPoll(region, interval)` names no node type, and mounting it on a Table is `use CanPoll;` beside twenty-five sibling concerns plus `pollProps()` in `resolveProps()`.

**`Envelope::guardPollPlacement()` needed no code at all**, and that is the finding worth keeping: it keys on the PROP rather than on the node type (`src/Schema/Envelope.php:200-207@1cf92b791e` over `nodesCarrying($node, 'pollingInterval')`), so a polling table outside a region is refused with a usable message that nobody wrote for it. The client half matches rather than duplicates: `orielPoll.ts:262-270` ignores a region-less interval and says so in development.

**The suppression while reordering is v5's own rule**, at `tables/resources/views/index.blade.php:899` — `(! $isReordering) && ($pollingInterval = ...)`. It lives in `Table::resolveProps()` rather than in `CanPoll`, which must stay node-agnostic for its two widgets. A poll landing mid-drag would replace the rows under the reader's hand.

**The name is Oriel's, not v5's, and that is rule 1 working rather than a divergence.** v5 spells this `poll()` on a Table and nothing at all on a widget; Oriel shipped `pollingInterval()` on the shared concern at ADR-0059 and a second spelling for the same capability would be worse than one that differs from upstream.

**`deferLoading()` is a DECIDE and is filed, not built.** The two mechanisms are not the same one and the substitution is lossy in a way the size depends on. v5 defers ONE table's query inside an already-painted page (`tables/src/Concerns/CanDeferLoading.php:9-28`, `index.blade.php:152,224-225`) with no region and no URL change. Oriel's deferral unit is the REGION, and `Inertia::defer()` addresses dotted paths from the props root, so there is no path that names one table inside `envelope`. Deferring a table today means wrapping it in a region, which forces a `queryStringIdentifier()` that renames every URL state parameter — the exact trade ADR-0070 D6 declined to impose on a shipped table. The question is whether Oriel gains a second deferral scope or documents the region as the answer; it is XS if refused and M if built, and it is not this session's to decide.

## D3. The filters chrome: family (a) ships, and the map's precedent was the wrong trait

**`Filter chrome and indicators` moves `missing` to `partial`**, on four of its ten members, and the row **re-sizes M to S-M**.

`filtersTriggerAction()`, `filtersApplyAction()`, `filtersRemoveAllAction()` and `hiddenFilterIndicators()` ship. `FiltersTrigger` is the THIRD instance of one carrier pattern, and the gap map names only the first of the two precedents because it was written before the second landed.

**The map's cited precedent is half wrong and the half that is wrong is load-bearing.** It says the family rides "the ReorderTrigger + ResolvesChrome precedent". `ResolvesChrome` is the package's TRANSLATION-STRING trait — `chrome(string $key)` over `trans()`, used by every node that emits a localized word — and it carries no configuration-object pattern at all. The pattern is `ReorderTrigger` (ADR-0071) and `ColumnManagerTrigger` (ADR-0082), and the second one's docblock already generalises it.

Three of the four members are label replacements over node-owned translatable defaults, so they REPLACE their translation key in place and add no wire surface, which is the ADR-0014 rule both earlier carriers follow. The only new keys are the trigger's icon, which has no string home, and the indicator flag.

**Two narrowings are recorded rather than discovered later.** `hiddenFilterIndicators()` hides ONE of v5's three indicator sources, because ADR-0012 A2 deliberately made the search term not a chip and there is no column-search chip either; and it leaves the trigger's active count alone, which is client-derived here and is a separate member of v5's own. `filtersRemoveAllAction()` renames a control whose executor deliberately does NOT reset the search, where v5's does (`tables/src/Concerns/HasFilters.php:136-137`) — ADR-0012 A2's refusal stands and this change does not widen it.

**`filtersResetActionPosition()` is excluded by name, and it is a DECIDE rather than chrome.** It is not inert in v5 — five call sites read it — but Oriel draws the reset only at v5's `Footer` while v5's DEFAULT is `Header`, so the port is not a setter: it is a header action slot, and then a choice between adopting v5's default (breaking, moving the control on every filtered table) or recording a default divergence. Same shape as the ADR-0055 D3 rename decision.

**The indicator family carries at S-M**, down from the map's implied M-and-a-new-channel. Measured, it needs one optional ARRAY on a per-filter wire object that `src/Schema/Components/Table.php:311-336@1cf92b791e` already assembles and conditionally extends twice (`value`, `selectedOptions`) — a new prop on a built channel, not a new channel. The colour rides the shipped badge map. `removeField()` is the cheapest member rather than the dearest: per-part client removal ships twice already (by member, by tree index) and the URL writer needs no change.

**One attribution is corrected.** The parity row credits ADR-0012's amendment with the per-value chip divergence. ADR-0012 A2 records "one chip per active filter" and never contemplates a multi-value filter; the divergence is ADR-0030's, and the renderer already cites it correctly.

## D4. The compound-filter-state defect, fixed on the seam a rule tree already used

**`Filter form layout` keeps its `partial`, on its other member**, and the defect the fifth election elected as BUILD is closed.

`Repeater`, `Builder` and `KeyValue` implement `ParsesFilterState`, the ADR-0054 D3 seam. The scalar whitelist is not widened, which was the point of that seam: widening it to "any nested array" removes the check rather than extending it.

**The defect was wider than the filing on both sides, and the worst member was not in it.** A Repeater's own wire shape resolved to `null`, so the filter read as ABSENT; its dotted fallback survived for index 0 alone, so every row a reader added disappeared silently. `KeyValue` was worse and unnamed: it owns no subtree state, so nothing about it looked compound, and `{env: prod, tier: gold}` flattened to `['prod', 'gold']` — every key gone, and the filter still reading as applied.

**A structured owner now claims its children's names too.** A compound field serializes its children under dotted names, and those names sit in `schemaFieldNames()` beside the owner's own. Left alone they take a second copy of the same reader input through the scalar branch, under a spelling that is not the field's wire contract — which is how the dotted form came to be the only half that survived. One prefix test closes it.

**The leaf rule is the outer whitelist one level down**: a row's values are scalars or lists of scalars, so a compound field nested inside another is refused rather than walked. That bound is deliberate and keeps the parse total.

**The row's OTHER member, `filtersFormSchema(fn)`, is REFUSED TODAY at M with its ground stated**: it stops the filter form being generated from the filters and makes it an author-supplied schema that the filters are then matched INTO, which is a different relationship between a filter and its form than ADR-0051 D1 shipped. That is a design question, not a port. The map records no size for it at all and implies the M is the compound half alone; the row is therefore **M-L rather than M**, with the compound half at S-M and this member at M.

## D5. `Group::date()`, and the filing that named a decision already made

**`Record grouping` keeps its `partial`**, on one of its four members.

v5's `isDate()` has four readers. TWO are live for Oriel today — the key folds to a day (`Grouping/Group.php:233`) and the title formats (`:317`) — and two, `groupByRaw("date(col)")` at `:343` and `whereDate()` at `:422`, serve per-group aggregates and a group scope, which are the OTHER two members of this same row. They are filed with those members rather than written inert here.

**The filing this replaces was wrong about its own blocker.** `Group.php`'s docblock said the title half "needs a display-format decision (which format, whose locale, which translation key) that no other Oriel surface has made yet". ADR-0066 D2 had already made and shipped one. The 1.0 gap read caught this and recorded the correction; this change confirms it at source rather than inheriting it.

**The vocabulary is extracted rather than duplicated, and the bound travels even though nothing forces it here.** On a date field the token set exists because the RENDERER computes the format. A group header's title is computed on the SERVER, where PHP's `date()` would take every token. It is bounded anyway: two spellings of "date display format" in one package, one stricter than the other with no way to tell from the call site which is which, is a divergence found from a bug report.

**The signature is wider than v5's by one argument, and the argument is what v5 reaches for elsewhere.** v5's `date(bool)` formats through the TABLE's `getDefaultDateDisplayFormat()`, a table-level setting Oriel does not have; rather than invent one to serve one member, the format rides the group that uses it. The default is the ISO day the key already is.

**Its three siblings carry with re-derived sizes.** Per-group summary rows move **M to S-M**, and both of the map's M-L justifications fail at source: the "mid-body row construct" it says does not exist is `OrielTableGroupHeader`, emitted from inside `<TableBody>` and positioned off the same server descriptor list a summary row would ride, so the work is lifting `OrielTableSummary.vue`'s row out of its `TableFooter` wrapper rather than inventing a construct. Across-all-pages group selection is S-M and is the row's only protocol change. `groupsOnly()` is REFUSED TODAY because it renders nothing except per-group summaries — it is blocked on its sibling, not sized. **The row as a whole re-sizes M-L to M.**

## D6. The two riders, and a refusal whose ground was a misreading

**`Step::hiddenLabel()` is a NEW parity row**, filed and closed in the same change at XS.

Oriel refused it outright, on the ground that "the progress list's label is the step's only accessible name in the renderer today, so suppressing it server side would leave a marker with no name". **That is a misreading of what the word means in v5, and ADR-0090 had already filed the correction with the right citation.** v5 keeps the label text inside the step's button and puts `fi-sr-only` on its span (`schemas/src/Components/Wizard.php:484`): the accessible name survives and only the pixels go.

**The brief that carried this rider cited the wrong mechanism** — `Wizard/Step.php:166,177-178`, which is `hiddenHeader()`'s aria-labelledby-or-aria-label gate, a different member of a different setter. The correct citation is `Wizard.php:484`, which is what ADR-0090 wrote down.

**The sibling refusals on `Tab` and `Tabs` STAND, and they stand more firmly than before.** Counted at source, `isLabelHidden()` has seven readers in v5 and NONE of them is a tab or a tab strip, so there the flag is genuinely inert — the opposite state from the one that dissolved this refusal.

**`MorphToSelect::typeSelectToggleButtons()`** ships at XS, buildable since ADR-0091 put `ToggleButtons` on the board and filed by ADR-0092 in the same breath. One flag and one ternary, mirroring v5's own at `forms/src/Components/MorphToSelect.php:85-99`. `searchable()` is deliberately not forwarded to the toggle branch — v5 does not forward it either, because a segmented control has no search affordance — and it still reaches the key selector below.

## D7. The Builder's block headings, and a "defect" that is not one

`blockLabels()` and `blockNumbers()` ship at XS each. Both are BUILDER-ONLY, and the asymmetry is v5's rather than a shortcut.

**The parity row's claim that `blockNumbers()` carries "the same inert-gating defect as `itemNumbers()`" is FALSE at v5.8.4.** On a Repeater the number renders only inside `if (filled($itemLabel))` and `$itemLabel` initialises to null, so `itemNumbers()` there IS inert until an unrelated setter is called. On a Builder `$hasBlockLabels` initialises TRUE and a Block always has a label, so the flag draws by default. The two are not the same member and only one of them is broken.

**`blockNumbers()` replaces a refusal whose ground does not survive.** The renderer numbered unconditionally because "several blocks of one type with identical headings and no way to refer to one of them is not a state worth offering". Measured: the position is in the accessible name of every per-block control already — reorder, collapse, clone and remove each take one — so turning the number off still leaves a reader a way to name a block, and where those controls are absent, so is the need.

**The nesting is v5's.** The number lives INSIDE the label element (`Builder.php:1598-1607`), so `blockLabels(false)` takes it with it whatever `blockNumbers()` says, and the renderer reproduces that rather than treating them as independent.

**`addBetweenAction()` carries, re-sized M to S.** The map calls it "the M pressure". Measured, the insert primitive already ships: `duplicateItem()` splices into `items` and `rows` at `position + 1`, which is the same operation an insert-after needs, and the picker markup is a reusable block. What it costs is a second set of picker triggers between items, each needing a distinct accessible name, plus the visual and axe pass a new affordance owes. That is S, and it is the row's remaining BUILD member beside `defaultItems()` (deferred) and `blockPreviews()` (refused).

## D8. `CheckboxColumn`, and the half that closes the gap the column alone would leave

**ADR-0083 D3, built.** The column plus a `name()` on BOTH editable boolean controls.

The capability argument that nearly refused this row survives whole and is now an assertion rather than a claim: the checkbox and the toggle emit the same endpoint block and the same cell, and differ only in the type. What stopped the refusal is that a `role="checkbox"` and a `role="switch"` are different affordances — the checkbox has a `mixed` state available and treats Enter as a no-op, the switch is boolean-only and toggles on Enter.

**The second half is what makes the verdict wider than the row.** v5's `CheckboxColumn` is a genuine `<input type="checkbox">`, so it posts inside an enclosing form for free. Neither Oriel primitive is native: reka's `SwitchRoot` and `CheckboxRoot` are ARIA-emulating buttons that emit their hidden native input only when a `name` prop is supplied, which Oriel passed nowhere. Shipping the column alone would have bought the affordance and left that gap open on both controls.

The demo converts the tasks relation manager's `done` column, which is what a checkbox is for, and leaves `is_featured` a toggle so both are still demonstrated.

## What shipped, and what carries

| Row | Before | After | Members |
| --- | --- | --- | --- |
| Record reordering | `partial` | **`full`** | the BelongsToMany pivot branch |
| Async and live table loading | `missing` | **`partial`** | table `poll()`; `deferLoading()` is a DECIDE |
| Filter chrome and indicators | `missing` | **`partial`** | trigger, apply, remove-all, hidden indicators |
| Filter form layout | `partial` | `partial` | compound filter state; `filtersFormSchema()` refused today |
| Record grouping | `partial` | `partial` | `Group::date()`; three members carry |
| Builder | `partial` | `partial` | `blockLabels()`, `blockNumbers()`; `addBetweenAction()` carries at S |
| CheckboxColumn (editable boolean) | `partial` | **`full`** | the column plus `name()` on both controls |
| MorphToSelect | `partial` | `partial` | `typeSelectToggleButtons()`; async key options carry |
| Wizard step hidden label | — (new row) | **`full`** | `Step::hiddenLabel()` |
| SelectColumn (editable select) | `partial` | `partial` | CARRIED WHOLE, named below |

**`SelectColumn`'s searchable family is carried, not entered**, and its ground is re-stated rather than inherited: the load-bearing fact is that `Table::editOptions()` already applies the search filter server-side (`src/Schema/Components/Table/Concerns/HasEditableColumns.php:266@1cf92b791e`), so the backend half is largely shipped and the remainder is one combobox-in-a-cell surface. It is the largest single member left in cluster F and it wants its own sitting.

## Sizes, moved and held

| Row | Recorded | Re-derived | Direction |
| --- | --- | --- | --- |
| Record grouping | M-L | **M** | down — the mid-body construct exists and ships |
| Filter chrome and indicators | M | **S-M** | down — a new prop on a built channel, not a new channel |
| Filter form layout | M | **M-L** | up — the map records no size for `filtersFormSchema()` at all |
| Record reordering | S-M | S-M | held, on different evidence: the pivot vocabulary, not the validate/apply twins |
| Async and live table loading | S-M | S-M | held; the number was right and the reason under it was the poll member alone |
| Builder's `addBetweenAction()` | M | **S** | down — the insert primitive is `duplicateItem()`'s own splice |

## Amended by ADR-0145 (2026-10-19)

`Builder::addBetweenAction()` refuses a closure typed `Action` or with a parameter named `$action`, naming the fix.

## Amended 2026-12-02 (code review C2-06)

D8 and the map said both editable boolean columns carried v5's `setUp()` default of `rules(['boolean'])`. Neither did: `ToggleColumn` and `CheckboxColumn` had no rule, so `validateEdit()` handed any posted value (`'maybe'`, `2`, a list) back for the application to write into a boolean column, and the one test of boolean validation added the rule by hand. Both columns now set `rules(['boolean'])` in `configure()`, as v5's `setUp()` does, and an author's `rules()` replaces it, as in v5 (`tables/src/Columns/ToggleColumn.php` and `CheckboxColumn.php`, `setUp()`). BREAKING: a cell edit of one of these columns that posts a non boolean value is now refused with a 422, where it was accepted.
