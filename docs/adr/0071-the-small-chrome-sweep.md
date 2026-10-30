# ADR-0071: The small chrome sweep

Status: accepted (split at a member boundary; ALL SIX filed members resolved, four built 2026-08-27, the last built 2026-08-28, one refused)

Date: 2026-08-27

## Context

The sixth election's fourth item, the small chrome sweep: a cluster the fifth election carried, plus three riders the sixth attached. No design decisions were expected, no protocol change, and the best rows-per-session ratio in the remainder. The election's own falsifier was that the size rested on `recordClasses()` staying a plain closure-per-record, and that it becomes M if v5's conditional class-array shape must be supported.

Seven of the cluster's members shipped whole. Six did not, and the record below carries their sizing and their verdicts so a later session reads settled work rather than rediscovering it.

## The cluster reconciliation

The election named ELEVEN members. `docs/filament-parity.md` carries TEN rows for them, because `striped()` and `recordClasses()` share row 114, "Table striping and per-row classes". The election's arithmetic ("about eight rows" plus three riders) counts methods rather than rows.

Four of the ten rows could not reach `full` from this bundle even with their elected member shipped whole, and naming that up front is the difference between a reconciliation and a count:

| Row | Why it cannot close here |
| --- | --- |
| Bulk selection and processing limits | Names FOUR methods; only `maxSelectableRecords()` was elected. |
| Pagination modes and extreme links | Names TWO; `paginationMode(Simple\|Cursor)` is explicitly out of scope. |
| Record reordering | Already `partial` with TWO residues; only the trigger action was elected, and the `BelongsToMany` pivot branch stays. |
| Record action placement | Names TWO things: the position enum and `modifyUngroupedRecordActionsUsing()`. |

Reconciled is not complete.

## Filament v5, re-verified

Every claim below was read at v5.7.6, SHA `e220b31`, from a fresh clone taken this session. The tag and the SHA both match what ADR-0070 recorded three days earlier, so nothing decayed; the re-clone is what makes that a statement rather than an assumption.

## D1: the rule-10 table

| Member | Verdict | Where v5 does the work, and whether Oriel owns that seam |
| --- | --- | --- |
| `striped()` | PORT | A table-level flag read in the row's class array. Oriel owns the row template. |
| `recordClasses()` | PORT | A record-injected closure resolved into a class list. Oriel owns the row builder. |
| `pushColumns()` | PORT | v5's own `columns()` IS a reset plus a push. Oriel owns the setter. |
| `modifyUngroupedRecordActionsUsing()` | PORT | Build-time mutation of a live `Action` object. Oriel holds live `Action` builders at the same moment. |
| `extremePaginationLinks()` | PORT | Pager chrome inside the multi-page gate. Oriel owns the pager. |
| Notification placement | PORT, minus two inert cases | A static setter read by the toaster's own view. Oriel's toaster is a host-mounted component (the ADR-0052 shape). |
| Global search suffix | PORT, past v5 on two axes | Panel config read by the search field's view. Same ADR-0052 shape. |
| `RecordActionsPosition` | SIZED, NOT BUILT | Four of five cases are distinguishable in Oriel; see the verdict below. |
| `maxSelectableRecords()` | SIZED, NOT BUILT | v5 enforces server-side and client-side both; Oriel owns both seams. |
| Editable-column lifecycle hooks | SIZED, NOT BUILT | v5 owns the WRITE and Oriel does not; see the elected shape below. |
| `reorderRecordsTriggerAction()` | SIZED, NOT BUILT | Renderer chrome here rather than an `Action` node. |
| `paginated(false)` | SIZED, NOT BUILT | Oriel owns the seam; the interplay is measured below. |

### The falsifier, answered, and its consequence declined

v5's parameter is `array|string|Closure|null` and the array form is `array<string|int, bool|string>` — the `Arr::toCssClasses()` conditional shape, declared in the property, the parameter and the return docblocks and spread straight into a Blade `@class()` array beside v5's own conditional entries (`Table/Concerns/HasRecordClasses.php:14,19,30-41`, `packages/tables/resources/views/index.blade.php:2220-2225`). v5's published docs show only the plain-string return, so the shape is source-only.

So the falsifier's CONDITION is true. Its CONSEQUENCE is not. The election assumed the shape would have to travel; it does not, because Oriel resolves the closure server side and Laravel already ships the exact normaliser v5's Blade compiles to. The union collapses to one class string before the wire. The protocol gains one reserved key and the renderer learns nothing new. The row stayed S.

This is worth stating as a general shape rather than as one row's luck: a falsifier that names a v5 CAPABILITY is answered by reading v5, but its size consequence has to be re-derived against the seam Oriel actually owns.

## D2: the three riders' shapes

**`paginated(false)`** is settled but unbuilt. v5's `paginated()` takes `bool|array|Closure` and the array form forwards to `paginationPageOptions()` and then hard-sets the condition true, so it can never disable (`Table/Concerns/CanPaginateRecords.php:62-72`). With pagination off, `getTableRecords()` returns `$query->get()`, and the view's `$hasPagination` is derived from the runtime TYPE of `$records`, so the whole bar goes as one unit. Pagination is also force-disabled whenever the table `isGroupsOnly()`, independent of the setter.

The three interplay cells, measured rather than assumed:

- **Select-all and select-all-matching: UNAFFECTED.** `canSelectAllRecords()` never consults `isPaginated()`.
- **The all-records count language: unaffected**, gated only on selection being enabled.
- **Summaries: the one real branch.** v5 ANDs the configured page-summary flag with `$records instanceof Paginator && $records->hasPages()`, so the page row vanishes and the survivor is re-headed. **Oriel already converges here**: `src/Schema/Components/Table/Concerns/HasSummaries.php:84,91@1cad6820b8` gate the page row on `$hasPages` and head the survivor `summary_total` in both states. The cell needs a pin, not a change.

The elected wire answer is to OMIT the `pagination` prop, which is canonical minimisation and which the renderer must answer in two places: the prop is currently the one table-body prop emitted unconditionally, and the per-page `<Select>` currently has no `v-if`.

**`extremePaginationLinks()`** SHIPPED. See below.

**`reorderRecordsTriggerAction()`** is settled but unbuilt. v5 takes a `?Closure` receiving `action` and `isReordering` and mutates a default icon-button `Action`. Oriel's toggle is a real `<Button>` carrying `:aria-pressed` and wire-driven labels; a grep for `aria-pressed` across the whole Filament monorepo returns exactly ONE hit, the theme switcher, so Oriel already exceeds v5 here and converting the toggle into an `Action` node would lose that. The elected shape is a narrow chrome setter reading LABEL and ICON per state and refusing anything else by name, which is the shipped ADR-0041 footer-customiser pattern.

## D3: the optional rider, `stopPollingWhen()` — elected IN, then descoped

The maintainer elected it in at XS/S as shape (a), a server-evaluated condition per tick. It is the first rung of the descope ladder and it was taken. The verdict is kept, and the research that re-sized it is the useful part:

**The filing's stated cost was wrong.** It was filed as "needs a new wire channel". It does not. Oriel's `src/Schema/Concerns/CanPoll.php:48@1cad6820b8` already types `pollingInterval` as `string|Closure|null` and already evaluates it at serialization; the poll's own reload re-serializes the region; so a closure that answers `null` on a later tick simply drops the interval prop. What is missing is one line in the renderer: `orielPoll.ts`'s `fire()` declares `onSuccess` as a zero-argument arrow function and discards the Inertia page argument, so nothing client-side ever reads the new interval.

**The filed NAME has no v5 equivalent.** `stopPolling`, `pausePolling` and `poll(false)` do not exist anywhere in the Filament packages (grep, exit 1, against the positive control `function poll(` which finds two real hits). v5's mechanism is `poll(string|Closure|null)` re-evaluated on every render including the poll's own tick, with the consumer gating the attribute itself. Standing rule 1 therefore points at `pollingInterval(Closure)`, not at a new method name.

**And the consumer count is one, not two.** ADR-0070:156 says "Both surviving consumers lack one and both want one". Only ONE of the two is a poll: the dashboard card is a one-shot `mounted()` fetch, verified by a `setTimeout|setInterval` grep returning nothing against the positive control of the same grep on the consumer's settings poll returning two hits. A one-shot fetch has nothing terminal to stop. That correction belongs to ADR-0070's record and is made here.

**One thing the consumer says that the elected shape does not serve.** The consumer's real poll already has its stop condition in every tick's payload (a status field the polled model sets) and simply never checks it. That is shape (b)'s case, and it is recorded because a session building this should weigh it against v5's own shape rather than inherit the election blind.

## D4: demos and the mutation seam

Every shipped member is dogfooded in the playground and pinned by a browser test. The mutation seam is `recordClasses()`' conditional evaluation, chosen before any of it was built, on two grounds: it is the member that widens the ADR-0011 D3 reserved-key whitelist, and it stages non-degenerately, because a mutant that applies the class to every row is red only on a demo whose condition genuinely splits the rows.

## What shipped

**`striped()`.** v5's alternation is ported exactly, and it is not the obvious one: the flag starts FALSE and flips after each row closes, so the FIRST row is bare and the second is tinted, and it resets at every group header. One divergence: v5 accepts `striped()` in columns-layout mode and silently draws nothing, because its striping class appears only in the classic-table row's class array; Oriel refuses the call at construction, the treatment that mode already gives `toggleable()` and `fixed()`.

**`recordClasses()`.** All four v5 forms. One reserved row key, `_class`, carrying the RESOLVED string. One addition past v5: a resolved value that is not a class list is refused by name at serialization, where v5's `Arr::wrap()` would hand a nested array to Blade and render "Array" into the attribute.

**`pushColumns()`**, with `columns()` re-decomposed into reset-then-push so the append path IS the insertion path, which is v5's own structure and means the three declaration-time guards run from one place. One divergence: v5 keys its set by name and a pushed column silently REPLACES a declared one, so a global push can take over a column an author configured by hand; Oriel keeps the duplicate-key refusal.

**`modifyUngroupedRecordActionsUsing()`**, with `pushRecordActions()` beside it for the same structural reason. One addition: the ADR-0012 D4 placeholder scope is re-checked on a url the modifier introduced, since that guarantee is made at construction and the modifier writes after it.

**`extremePaginationLinks()`**, riding the `pagination` block so everything the bar draws is described in one place, and emitted on the `records()` source too so both sources keep ONE pagination shape. The renderer needed no new vendoring: `PaginationFirst` and `PaginationLast` were already in the shadcn-vue pagination set. The two labels are emitted only by a table that asked for the controls, deliberately unlike the six unconditional pagination strings beside them, because unconditional would have added a key to every table fixture in the repository.

**Notification placement**, as `alignment` and `verticalAlignment` props on the host-mounted toaster. TWO of v5's seven `Alignment` cases are NOT reproduced and this is a divergence rather than a gap: `Justify` and `Between` are legal and settable and have no matching rule anywhere in v5's own notification stylesheet, so passing either is a silent no-op. TWO defects in Oriel's own centring rule were found by MEASUREMENT rather than reading, and both are recorded in the rule: a `transform` there replaces vue-sonner's own horizontal `translate(-50%)`, so a centre-centre toaster landed half its own width off; and a toast is `position: absolute` inside a zero-height list, so `-50%` of the list centred the list's top EDGE and left the toast hanging half its height low. The rule also carries a deliberately redundant attribute selector so it wins on SPECIFICITY rather than source order, because a host that vendors its own sonner re-imports the library stylesheet from JavaScript after `oriel.css`.

**The global search field suffix.** TWO deliberate divergences on the derivation: v5 resolves the platform SERVER side from three `str_contains` checks against the request User-Agent and renders nothing at all for a platform it does not recognise, where a renderer can ask the machine it is running on; and v5 uppercases the whole derived string, so its own output is `CTRL+K` and `⌘+K`, neither of which is how the platform writes a shortcut. PAST v5 on accessibility: v5's suffix is loose visible text with no relationship to the input, so a reader who cannot see it is never told the shortcut exists. Oriel's hint is `aria-hidden` and the shortcut rides `aria-keyshortcuts` on the field, present whenever bindings are declared and independent of whether a hint is drawn.

## What did not ship, and its elected shape

Six members. Each has its verdict recorded here and in its parity row, so a later session reads sized work.

**`RecordActionsPosition`: FOUR cases, not five.** v5 has five, and two are not distinguishable in Oriel as it stands: `AfterCells` differs from `AfterColumns` only when the SEPARATE, unelected `RecordCheckboxPosition` enum is set to `AfterCells`, and Oriel's selection cell is always leading. Shipping it would ship a case that silently equals another, which is the pattern the omit-inert-controls doctrine names. Elected: `BeforeCells`, `BeforeColumns`, `AfterColumns` and `AfterContent`, with `AfterCells` refused at construction by name.

**Editable-column lifecycle hooks: BOTH, via a `completeEdit()` twin** (maintainer's election). v5's order is validate → before → write → after, and its before-hook CANNOT veto: `updateState()` calls it as a bare statement and discards the return, and `catch (Halt` appears nowhere in the tables package against the positive control of five real catches in the actions and panels packages. So v5's before-hook can only abort destructively. Oriel core never performs the write at all, so `beforeStateUpdated()` maps onto `validateEdit()`'s tail and `afterStateUpdated()` needs a second core-called method, the `validateReorder()`/`applyReorder()` twin shape already proven twice.

**`maxSelectableRecords()`.** v5 enforces it on the server as well as the client, which is the load-bearing finding: `getSelectedTableRecordsQuery()` applies a `LIMIT`, and the non-DB path throws a `LogicException`. Oriel's equivalent seam is `ResolvesSelection::selectedKeys()`, the one place both selection modes converge into a bounded key list. One place to exceed v5: at the cap a v5 reader sees a bare disabled checkbox with no tooltip, no message and no lang string anywhere near it.

**`reorderRecordsTriggerAction()`**, **`paginated(false)`** and **`stopPollingWhen()`**: shapes above.

## Consequences

Six parity rows moved and none was added. Four reached `full` and two moved from `missing` to `partial` with the half that shipped named in the row. The Notifications domain reached zero `missing` rows, which the fifth election's slate had identified as one row away.

The reserved row-key whitelist is four keys wide, and `_class` is the first whose value is author-authored text. It is not a markup sink: it lands in the row's `class` attribute through Vue's own binding, pinned by a hostile value that stays one attribute value rather than becoming a second attribute.

A cost worth stating for consumers: a class named only in PHP is invisible to a Tailwind content scan that looks at templates. That is inherent to any server-decided class rather than anything Oriel adds, and it is documented with the feature.

## Rejected

- **`Alignment::Justify` and `Alignment::Between`.** Inert in v5 itself.
- **`RecordActionsPosition::AfterCells`.** Would silently equal `AfterColumns` without a member this bundle did not elect.
- **Porting v5's silent column replacement in `pushColumns()`.** A global push taking over an author's column without saying so is the class of silence this project refuses.
- **Uppercasing the shortcut hint.** v5's own output, and not the platform's convention.

## Filed, not built

**ALL SIX ARE NOW RESOLVED** (five built, one refused; 2026-08-27 and 2026-08-28, the amendments at the end of this record). The entries are kept with their original sizing, because what they were sized at and what they cost is the useful comparison. **NOTHING ON THIS LIST IS OPEN.**

- **`paginated(false)`, S. BUILT.** Wire answer elected (omit the prop), interplay measured, two renderer sites named — and one of those two turned out to need no touch, while the measured interplay cell was wrong about Oriel.
- **`RecordActionsPosition`, S/M. BUILT.** Four cases elected, the fifth refused by name. Held at its size; `AfterContent` turned out to be v5's columns-layout default rather than an authorable position.
- **`maxSelectableRecords()`, S/M. BUILT** at the M the seventh election re-derived it to. Seam named, and the place to exceed v5 named with it; the second seam and a v5 defect came with it.
- **Editable-column lifecycle hooks, M. BUILT** at the M it was filed and re-derived at. Shape elected and held: both hooks, via a `completeEdit()` twin. Shipped 2026-08-28 as the seventh election's item 3, closing bundle 4 outright. Two things this record had not traced turned up in the execution, and both sharpened D1 rather than moving it: v5's before-hook cannot refuse by THROWING either, because its caller wraps only the rules check, and v5 carries two different shapes for one hook name depending on whether it sits on a column or on a field.
- **`reorderRecordsTriggerAction()`, S. BUILT.** Shape elected: label and icon per state, refusing anything else by name. Held at its size; its carrier could not be v5's `Action`, which has no icon surface.
- **A terminal stop for a poll, XS/S. BUILT at XS.** Elected in, descoped as the ladder's first rung, then shipped by the seventh election's item 1 as one test and one sentence. Its filed cost was wrong (no new wire channel), its filed name has no v5 equivalent, and its consumer count is one rather than two. The named `stopPollingWhen()` setter stays refused.

## Amendment 2026-08-27 (the seventh election session): six sizes re-derived, two of this record's own counts corrected

The seventh election prepared this record's six filed items as its bundle 4, and the election's method rule is that a size is re-derived against today's code rather than inherited, because four of the sixth election's five bundles corrected the entry that elected them and the correction was almost always to a size. Filament re-verified at v5.7.6 (`filamentphp/filament`, `e220b31`), a fresh clone, confirmed still current stable rather than assumed.

**Four sizes hold, one moved up, one moved down, and both moves were found on ORIEL's side rather than Filament's.** `paginated(false)` holds at S, `RecordActionsPosition` at S/M, `reorderRecordsTriggerAction()` at S, and the editable-column lifecycle hooks at M.

**`maxSelectableRecords()` MOVED from S/M to M, because `selectedKeys()` is not the only place a selection resolves.** This record named `ResolvesSelection::selectedKeys()` as "the one place both selection modes converge into a bounded key list", and that is true of the method but not of the feature. `selectedKeys()`'s own docblock and `Table.php` both direct a reader to "chunk over `filteredQuery()` for a large one", and `docs/10-tables/05-bulk-actions.md` teaches `filteredQuery()` plus `chunkById()` as THE pattern a large all-mode bulk action should use, in preference to `selectedKeys()`. That path returns a raw Builder and never materialises a key list, so a cap enforced only inside `selectedKeys()` would not bound the very case the cap exists for, a select-all-matching selection with a short except list. v5 needs two enforcement sites for exactly this reason, a `limit()` on the Builder path and a `LogicException` on the resolved-array path (`packages/tables/src/Table/Concerns/HasBulkActions.php:263` and `:308`, both inside `getSelectedTableRecordsQuery()`, applied identically in tracking and non-tracking modes). A faithful port therefore needs two here too, plus the reader-facing message this record already named as the place to exceed v5, which is a new wire prop and a decision about where the message lives. Two enforcement sites, two repos and an undecided affordance is M.

**The terminal poll stop MOVED from XS/S to XS, and the reason is that the capability ALREADY SHIPS.** Both halves were executed rather than read. Server: `pollingInterval()` accepts `string|Closure|null` and `pollProps()` returns an empty array whenever the resolved value is not a string (`../../src/Schema/Concerns/CanPoll.php`), so a Closure resolving to null omits the prop from the wire. Measured by running it: a literal `'10s'` and a Closure returning `'10s'` each serialize `10000`, while `pollingInterval(fn () => null)` and `pollingInterval(fn () => $done ? null : '10s')` each serialize the key ABSENT. Client: both consumers pass a reactive computed off the node's own prop (`../../../oriel-vue3/src/components/OrielChart.vue:77-80` and `OrielStat.vue:44-47`, each calling `useOrielPoll(region, computed(() => props.pollingInterval))`), and `useOrielPoll` watches it with `immediate: true`, routing an undefined value straight into `detach()` and a cleared interval (`../../../oriel-vue3/src/composables/orielPoll.ts:176-206`). A probe drove exactly that transition and was reverted: a mounted poll at 5000ms fired one reload and registered `{ live: 5000 }` as the positive control, and once the ref went undefined it fired nothing across sixty seconds and the registry was empty.

**So both filed reasons for this item are wrong, and the second was this record's own.** ADR-0070 filed it at S needing "a new wire channel". This record re-weighed it to XS/S and said the missing piece was that `orielPoll.ts` "discards Inertia's page argument". The page argument is irrelevant: `router.reload` is an ordinary Inertia visit, so Inertia replaces the page props itself and Vue's reactivity carries the prop's disappearance into the watcher without the composable ever reading the payload. The deliverable is one renderer test asserting the composition, since the suite covers interval-to-interval at `../../../oriel-vue3/tests/orielPoll.test.ts:233` and mounted-already-undefined at `:78` but never running-to-undefined, plus one sentence of documentation saying this is how a poll is stopped. Whether to add a named `stopPollingWhen()` setter on top is cosmetic, and this record already noted that the filed name has no v5 equivalent.

**Two of this record's own positive-control COUNTS are wrong. Both load-bearing claims beside them survive**, which is worth stating rather than glossing: a wrong control number is still a defect, because the control is what a later session re-runs in order to trust the claim.

- **`aria-pressed` is not "exactly ONE hit" across the monorepo (D3, `:71`).** Excluding `dist/`, `node_modules/` and minified bundles it appears three times in two files: `packages/forms/src/Components/RichEditor/RichEditorTool.php:222` and `:226`, and `packages/panels/resources/views/components/theme-switcher/button.blade.php:18`. A search restricted to `*.blade.php` returns exactly the one hit, which is the likely origin of the count. The conclusion is untouched and now rests on a tighter check: `aria-pressed` appears nowhere in `packages/tables` at all, against the positive control that `getReorderRecordsTriggerAction()` is present at `packages/tables/src/Table/Concerns/CanReorderRecords.php:71`. v5's reorder trigger carries no pressed state, so Oriel's toggle still exceeds it.
- **The `catch (Halt` control is eight occurrences across six files, not five (`:111`).** Two in `packages/actions/src/Concerns/InteractsWithActions.php`, two in `packages/panels/src/Resources/Pages/EditRecord.php`, and one each in `CreateRecord.php`, `Auth/Pages/EditProfile.php`, `Tenancy/RegisterTenant.php` and `Tenancy/EditTenantProfile.php`. The load-bearing negative is unchanged at zero occurrences in `packages/tables`, so v5's editable-column before-hook still cannot veto and can only abort destructively.

## Amendment 2026-08-27 (the cheap-truth run): the four sized members built, plus the poll's terminal stop

The seventh election's items 1 and 2. An amendment rather than a new record, on the ADR-0054 rule that a new decision CLASS earns its own record and an extension of the pattern does not: every shape below was elected in D2 or in the amendment above, and none of them opens a class this record does not already hold. Filament re-verified at v5.7.6 (`filamentphp/filament`, `e220b31`), a fresh clone, re-confirmed still current stable before the work rather than after.

**The rider first: a poll's terminal stop shipped as one test and one sentence.** The amendment above established that the capability already works end to end, so the deliverable was the probe it ran, kept: `../../../oriel-vue3/tests/orielPoll.test.ts` now asserts the running-to-undefined transition, with the positive control that the timer was live and did fire before the interval disappeared. Verified non-vacuous by breaking `attach()`'s unconditional `detach()`, under which it is the only one of the eleven tests in that file to fail. The documentation is a fifth entry under "What stops a poll" in `../20-widgets.md`, and it is deliberately the one framed as something you DO configure, since the other four are automatic. The named `stopPollingWhen()` setter stays refused.

### D1: the cap's message affordance — an announced state (maintainer's election)

Re-verified before the checkpoint and the negative held: at the cap a v5 reader gets a bare disabled checkbox. There is no lang key for it anywhere in the Filament packages, no `title` attribute anywhere in `packages/tables/resources/views/index.blade.php` at all, and no tooltip, measured against the real selection lang keys beside it as the positive control. Oriel's capped checkbox therefore carries `tables.selection_cap_reached` as its accessible name and as its tooltip, interpolated client side with `:max`. The string rides the CAP rather than the selection, so a table that declared none stays byte identical.

### D2: the row-position prop — refuse a mode-illegal case (maintainer's election)

One prop, `recordActionsPosition`, string-backed in `Schema/Enums/` beside `HeaderActionsPosition`, four cases, `after-cells` refused by name. A case its render mode cannot honour is refused at construction, which is the treatment `striped()`, `toggleable()` and `fixed()` already get in columns-layout mode rather than v5's silent acceptance. The guard runs at serialization as well, because `columns()` may be called after the position and the mode is not known until both have been — the `guardStriping()` precedent exactly.

### D2b: the cap's second enforcement site — limit plus count-and-refuse (maintainer's election)

Raised at the checkpoint rather than inherited, because a measurement changed the shape. `selectedKeys()` throws, which is v5's own choice on its equivalent resolved-list path. `filteredQuery()` applies `limit()` AND throws when the matching count exceeds the cap. The extra half is a deliberate divergence and the reason for it is in "What was measured" below.

### What shipped

**`paginated(false)`.** The elected wire answer, omit the block, plus the six pagination strings that describe a bar there is no bar to draw. `CanPaginateRecords` gains `paginated(bool|array|Closure)` and `isPaginated()`; the spine branches where v5's does, `$query->get()` instead of a paginator, which is why v5's view can derive `$hasPagination` from the record set's runtime TYPE. v5's array-form quirk is ported rather than dropped: an array forwards to `paginationPageOptions()` and re-enables a table that had switched pagination off, and it is documented with the feature instead of being quietly fixed.

**`reorderRecordsTriggerAction()`.** v5's name and v5's closure arguments, called once per state. The carrier is a new `Schema\Configurations\ReorderTrigger` rather than v5's `Action`, and it is the one divergence here that was forced rather than chosen: see the corrections below. Labels replace the existing `translations` entries in place (ADR-0014's node-owned translatable default), icons ride the reorder block and only when an author changed one, so `table-reorder.json` gained nothing. The renderer's own default pair now SWAPS by state, which closes a gap rather than adding a capability.

**`RecordActionsPosition`.** Four cases across two render modes. `columnSpan` needed no change and that is worth stating: it sums both extras, so it is position independent by construction, and what a position actually moves is order and which edge a spacer sits on. Nine sites in `OrielTable.vue` plus two child components, not the six the re-derivation named.

**`maxSelectableRecords()`.** A wire prop, a client cap that mirrors v5's `areRecordsToggleable()` including its cap-of-one early true, two server enforcement sites, and D1's affordance.

### What was measured, and what it corrected

**ADR-0071 D2's own interplay cell was wrong about Oriel.** That section measured select-all and select-all-matching as UNAFFECTED by `paginated(false)`, and it is true of v5 and false here. `orielSelection.ts` read the matching total off the pagination block alone, so omitting the block zeroed the all-mode count, hid the cross-page offer, and would have painted "All 0 selected" on a table where everything was in fact selected. The fix is one line and is exactly correct rather than a fallback: unpaginated means the page IS the matching set. **The general shape is the same one this record already named for the falsifier**: a v5 capability question is answered by reading v5, and its consequence has to be re-derived against the seam Oriel owns.

**The second named renderer site for `paginated(false)` was moot.** D2 named `OrielTablePagination.vue:105-114`, the per-page `<Select>` with no `v-if`, and the observation is accurate. The consequence is not: the bar is already gated at `OrielTable.vue:1606` on the prop's presence, so omitting the prop removes the whole bar and the Select with it. One of the two named sites needed touching, not two.

**Three citations in the amendment above are wrong, and the load-bearing claims survive.** The cap's two enforcement sites are in `packages/tables/src/Concerns/HasBulkActions.php`, the Livewire trait, and NOT in `packages/tables/src/Table/Concerns/HasBulkActions.php`, which holds only the property, the setter and the getter; there are two same-named traits in two namespaces. The pairing is swapped: `:263-265` is the `LogicException` on the resolved-collection path and `:308-310` is the `limit()` on the builder path, where the amendment's prose reads the other way round. And there are THREE sites rather than two, the third being `:345-347`, `$relationship->limit()` on the `BelongsToMany`-allows-duplicates branch.

**A v5 DEFECT that a faithful port would have inherited, and this is why D2b exists.** v5 caps the builder path with a bare `$query->limit($max)` and then streams that query with `lazyById($chunkSize)`. Laravel's `orderedLazyById()` never reads `getLimit()`: it clones and calls `forPageAfterId($chunkSize, ...)`, which overwrites the limit. `orderedChunkById()` does honour it, tracking `$remaining = $this->getLimit()`. So v5's own server-side cap is silently discarded on `chunkSelectedRecords()`, the documented path the cap exists for, and Oriel's own bulk-actions docs offer both iterators as equivalents. A count-and-refuse holds whichever one an application reaches for. **The measurement is the whole argument**: read as source the two Laravel methods look interchangeable, and only the `getLimit()` asymmetry between them distinguishes a cap that holds from one that does not.

**`AfterContent` is not an authorable fifth position in v5, it is the columns-layout DEFAULT.** No blade branch tests it anywhere: v5's getter returns it whenever a content grid or columns layout is in use (`Table/Concerns/HasRecordActions.php:112-125`), and the card's action block renders unconditionally, with the enum only flipping a `BeforeColumns` ordering class (`index.blade.php:1349`). So Oriel's default is mode-derived too, the prop is minimised against the MODE's default rather than one constant, and no existing table fixture gained a key. The four-case count is honest because each case does real work in at least one mode.

**The elected `reorderRecordsTriggerAction()` shape rested on a surface that does not exist.** D2 elected "a narrow chrome setter reading LABEL and ICON per state ... which is the shipped ADR-0041 footer-customiser pattern", and that pattern hands the author a real `Action`. Oriel's `Action` has NO icon API at all, and says so itself: `hiddenLabel()` refuses on exactly that ground and states that an icon surface has to land first (`src/Schema/Components/Action.php:222@cccfd00785`). Adding one would land on every action surface in the codebase and is a member of its own, not part of an S. The PATTERN is what shipped — hand over the resolved default, read the two things the control can honour, refuse the rest — with a carrier that can hold both. It also agrees with this record's own D1 verdict, which already said the toggle is renderer chrome rather than an `Action` node.

**And the aria-pressed negative is now checked one layer deeper.** `aria-pressed` is absent from `packages/tables` and also from `packages/support/resources/views/components/icon-button.blade.php`, the view v5's `->iconButton()` trigger actually renders through, against `getReorderRecordsTriggerAction()` as the positive control. v5's toggle carries no pressed state anywhere in its chain, so Oriel's still exceeds it, and the two default icons it swaps (`ArrowsUpDown` and `Check`) are ported as the renderer's own defaults.

### Two defects found in Oriel's own half while building

**A mutable-carrier aliasing bug, caught by its own test at authoring.** `ReorderTrigger` is a builder the closure mutates in place and returns, so the resolved trigger IS the default object; asking it afterwards what its default icon had been returned the author's answer, and the "emit only what changed" comparison could never fire. Reading the default before evaluating is the fix. This is the ADR-0062 Builder clone-aliasing shape on a new surface.

**A silent `defineProps` omission, caught by a probe rather than by a type error.** `maxSelectableRecords` was added to the selection composable's own prop interface and not to `OrielTable.vue`'s `defineProps`, and `useOrielSelection(props, ...)` reads the component's RESOLVED props. Vue exposes only what `defineProps` names, so the cap arrived as `undefined` however faithfully the wire carried it, `vue-tsc` was silent because the composable's interface made it optional, and the client cap did nothing while every server test passed.

### Two more defects, found by the visual pass rather than by any test

Both are in the leading actions cell, both were invisible to every assertion that had been written, and both are the reason rule 3(b) is not a formality.

**`text-align` on the cell is inert against the flex row inside it.** The cell's class changed from `text-right` to `text-left` and the buttons did not move a pixel, because `OrielTableRowActions` is a `flex justify-end` container. The justification belongs there, not on the `<td>`.

**A cell that declares no width takes its share of the table's leftover track.** Measured on the playground's labels table, a leading actions cell was 355px wide, so its right-aligned buttons sat hard against the first data column with a ~220px hole behind them, reading as a floating column rather than as the row's controls. Trailing, the identical slack is invisible: it sits BEFORE buttons that end at the table's edge and looks like padding. A leading cell therefore shrinks to its content (`w-0 whitespace-nowrap`), and the freed width goes to the data — measured again afterwards at 151px with the buttons 8px from the checkbox and the two data columns 61px and 144px wider.

Scoped to the leading case deliberately. Shrinking a trailing actions cell too is arguably better everywhere, and it would repaint every table in every consumer that has row actions, which is not this member's decision to take.

### Divergences recorded

- **The cap explains itself.** v5's capped checkbox is bare (D1).
- **The cap REFUSES where v5 truncates**, on both server sites, and the streamed one also carries v5's `limit()` (D2b, and the `lazyById()` measurement above).
- **A mode-illegal position is refused at construction** where v5 accepts it and renders the nearest thing (D2).
- **`ReorderTrigger` rather than `Action`**, forced by the missing icon surface and agreeing with D1's own verdict.
- **`paginated(false)` drops the six pagination strings**, where v5 has no notion of conditional chrome strings.
- **The reorder toggle's icon swaps by state**, which v5 does and Oriel did not.
- **A leading actions cell hugs the start edge and shrinks to its content.** v5's markup is position-identical and its alignment comes from a separate `recordActionsAlignment()` this bundle did not build, defaulting to End — a default chosen for the only position it ever applied to, so this applies the same intent per position rather than contradicting a decision v5 took.

### Consequences

Four members moved from the "Filed, not built" list above; two remained at the time, the editable-column lifecycle hooks (M, both, via a `completeEdit()` twin, BUILT the next day in the completion amendment below) and the `stopPollingWhen()` sugar (refused rather than filed). Four new fixtures, no existing fixture touched. The reserved row-key whitelist is unchanged. No new mutating path: the cap bounds READS and the positions are chrome.

One cost worth naming for consumers, because it surfaced in the playground rather than in review: a cap changes what a table can do, so declaring one on a table whose existing bulk demo selected a whole page of more rows than the cap made that demo impossible. The demo was rewritten to tick two rows individually and the select-all-on-page refusal became its own pin. That is the feature working, but it is a migration cost an application should expect.

## Amendment 2026-08-28 (the completion): the editable-column lifecycle hooks, and bundle 4 CLOSED

The seventh election's item 3, and the last open member of this record's filed list. An amendment rather than a new record, on the ADR-0054 rule that a new decision CLASS earns its own record and an extension of the pattern does not: the shape was elected in this record's own "What did not ship" section, re-verified unchanged at the seventh election, and executed here. What it adds to the family is a new VERB rather than a new class, which is why it is recorded as this record's completion and not as ADR-0073. Filament re-verified at v5.7.6 (`filamentphp/filament`, `e220b31`), a fresh clone, re-confirmed still current stable from the releases API before the work rather than assumed.

**The elected shape HELD** at re-verification, one session old: both hooks, the before one onto `validateEdit()`'s tail and the after one via a core-called `completeEdit()` twin.

### What v5 says today, and where this record was incomplete rather than wrong

Every claim this record made about the veto survives. Two things it did not say change how D1 reads, and one of its own control counts is wrong for the third time.

**The before-hook cannot veto by throwing a ValidationException either, and that is the sharper form of the finding.** This record's argument was that `updateState()` discards the hook's return (`Columns/Concerns/CanUpdateState.php:51`, still a bare statement) and that nothing catches `Halt`. Both hold. What it did not trace is the caller: `updateTableColumnState()` wraps ONLY `$column->validate($input)` in its try/catch, and `$column->updateState($input)` sits outside it (`Concerns/HasColumns.php:67-75`). So a ValidationException raised from v5's before-hook does not become the `['error' => ...]` the cell renders; it escapes v5's own error contract as an uncaught exception. v5's hook therefore has no clean refusal at all, by return OR by throw. **This is what makes D1's verdict a repair rather than an embellishment**: Oriel's placement is not "the same hook plus a veto", it is the same hook in the one position from which a refusal can reach the reader.

**The two hooks have DIFFERENT SHAPES in v5 depending on which surface they sit on, and Oriel already shipped one of them.** v5's column hook is a single `?Closure` the setter assigns, so a second call replaces the first (`CanUpdateState.php:20-22,31-43`). v5's FIELD hook of the same name appends to an array and clears on null (`schemas/src/Components/Concerns/HasState.php:126-137`), which is what `Field::afterStateUpdated()` ports (`../../src/Schema/Components/Fields/Field.php:203`). One method name, two shapes, in v5 itself. Ported as found rather than unified, because unifying would mean one of the two Oriel surfaces silently disagreeing with the Filament surface it is named after.

**No old value is injected on either column hook, and this is v5's own asymmetry too.** `'old'` and `$old` appear nowhere in `packages/tables/src/Columns/` or in `HasColumns.php` (rg, exit 1), against the positive control that v5's FIELD hook injects both `old` and `oldRaw` (`schemas/.../HasState.php:222-227`). The parameters a column hook can take are `state` (passed explicitly at the call site), plus `record`, `livewire`, `rowLoop`, `table` and `column` from the column's own resolver and evaluation identifier (`Columns/Column.php:60,100-110`). Oriel injects `state`, `record` and `column`, which is that list minus the two members that have no meaning without a Livewire component. **The omission costs nothing** and the reason is worth stating rather than inheriting: the before-hook runs before the write, so the record it is handed still holds the previous value.

**Nothing wraps the write and the after-hook in a transaction.** The only `DB::transaction` in v5's tables package is the reorder (`Concerns/CanReorderRecords.php:28`), against which the absence over `Columns/` and `HasColumns.php` was measured (rg, exit 1). D2b's verdict therefore matches v5 rather than diverging from it.

**Exactly two hook-shaped methods exist on that path.** `mutateStateUsing` and `beforeStateUpdatedUsing` return nothing anywhere in the monorepo, so nothing was left behind. v5's own docs teach only `beforeStateUpdated`/`afterStateUpdated`, identically across all four editable columns, with the example `function ($record, $state)`, and disclose none of the caveats above. All four ranges were read rather than inherited: `tables/docs/02-columns/06-select.md:456-468`, `07-toggle.md:18-30`, `08-text-input.md:65-77`, `09-checkbox.md:18-30`. **The parity row's own citation was to a file that does not exist**, `02-columns/02-toggle.md`, where `02-` in that directory is the TEXT column and the toggle is `07-`. Corrected in the row. It is a small thing and it is the same class as the control counts above: a citation nobody re-runs is a citation nobody can check.

**The `catch (Halt` control is TEN occurrences across EIGHT files, not eight across six.** The amendment above corrected an earlier "five" to eight and still missed `packages/schemas/src/Components/Wizard.php:117` and `packages/spatie-laravel-settings-plugin/src/Pages/SettingsPage.php:87`. Third correction to one number. The load-bearing negative is untouched and was re-run here: zero occurrences in `packages/tables`. That this control keeps being wrong while the claim beside it keeps being right is itself the argument for stating the command rather than the number, which this amendment does.

### D1: the veto contract, elected (b), the veto via validateEdit's tail

Recorded as a divergence: Oriel's before-hook can refuse a write and v5's cannot, in either sense. The reason it is cheap rather than clever is placement. The hook runs at the tail of `validateEdit()`, so a `ValidationException` from it leaves through the same site a failed rule leaves through, and the handler's existing catch converts it into the 422 the cell already renders. No cell-side handling, no new response key, no renderer change.

It runs LAST rather than first, after the three security refusals and the rules, so a hook can trust what it is handed: a declared, editable column, and for a select a value this row was actually offered. A hook that ran first would have to re-check all of it.

### D2: `completeEdit()`, and the verb the family gains

The family had two verbs and now has three, and the third is a precedent rather than a name:

- `validate*` refuses, or hands back exactly what may be written (`validateEdit`, `validateReorder`, `validateSave`, `validateRelationship`, `validateSavedView`).
- `apply*` means THE PACKAGE performs the write, which `applyReorder()` literally does.
- `complete*` means the APPLICATION has already written and the package runs what the author declared for that moment.

`applyEdit()` was rejected on exactly that distinction: it would have claimed a write this method does not perform. `afterEdit()` was rejected for naming the moment rather than the role, which reads as a hook rather than as a method a controller calls.

The signature mirrors `validateEdit()`'s arity, `(string $columnName, mixed $value, mixed $record)`. An undeclared or non-editable name **throws** here where `validateEdit()` refuses the same name through the error bag, and the asymmetry is deliberate: by the time this runs the name has already survived the whitelist, so a mismatch is the handler passing something it did not validate. That is `editOptions()`'s posture on the identical question.

**D2b, the failure posture: propagate, and document the cost.** Nothing is caught. An after-hook that throws reaches the application's handler with the write committed, because there is no transaction to undo and wrapping a write this package did not perform would be a rollback pretense. The ADR-0046 tolerance shape was weighed and not taken: that tolerance is client side, where the recipient may legitimately have vanished, whereas here the caller is the application's own controller and swallowing its exception would hide an application bug behind a 200. **The cost is real and is documented with the feature rather than buried**: the cell rolls back optimistically on any non-2xx, so a throwing after-hook leaves the reader looking at the old value while the row holds the new one. An application that prefers tolerance wraps the one call it already makes; an application could not choose strictness if this method swallowed.

### The guard, which is an addition past v5

A hook on a column with no `updateStateUsing()` endpoint is refused at serialization, in either chaining order, because nothing but the edit path calls one and only an endpoint opens that path. v5 accepts the inert pair silently. The guard sits at serialization rather than in the setter for the `guardStriping()` reason this record already used for `recordActionsPosition`: the pair is not knowable until both calls have been made.

**The cost, named rather than discovered later.** A shared column factory reused across a writable table and a read-only one now has to add the hook conditionally instead of unconditionally. That is accepted deliberately, and the line it draws is between a setter that is merely inert and one that is inert CODE: `disabled()` on a non-editable column is also unreachable and is not refused, because it declares a state rather than behaviour the author expects to run.

### Why this is a member at all, when the Action lifecycle hooks are rejected

Worth stating, because the two rows sit beside each other and the arguments look interchangeable. The action row is rejected because an action's handler IS that one action, so before and after are earlier and later lines in a route the author already writes per action (`../06-actions.md`, the ADR-0072 recipe). **The column case breaks on the word "per".** One cell handler serves every editable column on a table, so per-column logic written there becomes a `match ($column)` restating a declaration the builder already holds. That is the same argument ADR-0033 D2b made for putting `rules()` on the column, and it is the reason this row was filed `missing` rather than `rejected` in the first place.

### What shipped

Two setters and two dispatchers on `IsEditable`, two methods on the `Editable` contract, the before-hook call at `validateEdit()`'s tail, `completeEdit()` beside it, and the serialization guard. **Zero wire change and zero renderer change**, which was predicted and is worth confirming rather than assuming: v5's own client reads only `response?.error` off this path (`tables/resources/js/components/columns/toggle.js:62`), and Oriel's response shape is unchanged, so there was nothing for the renderer to learn. No fixture was touched and none was added.

**Both playground write sites migrated**, which is the part that keeps the hook from being an inert control turned inward. `ProjectCellController` and `TaskCellController` both call `completeEdit()` after their save, and the tasks one does so while its table declares no hook, deliberately: whether a column has one is the table's business rather than the handler's, and a controller that only calls it when it knows a hook exists is a controller someone has to remember to edit later.

One thing the migration changed that was not part of the shape: `ProjectCellController` now serializes its response cell AFTER the hook rather than before. An after-hook may legitimately touch the record, and a cell built from an attribute read before it would report the value the hook replaced.

**The demo is the projects `status` column**, and it was chosen so that neither hook is provable by accident. The before-hook refuses `done` while the project has unfinished tasks, which is a rule the per-row option closure cannot express because it depends on a RELATION rather than on the row's own column, so `done` is a value the whitelist genuinely offers and the rules genuinely accept and the hook is the only thing that refuses it. The after-hook stamps `archived_at`, a SIBLING column, which is why it could not have been folded into the edit's own value, and which is directly visible because that column already renders Archive or Archived.

### One thing the demo taught, and it is about honesty rather than about the feature

The after-hook was first written to stamp `archived_at` on `done` and clear it otherwise. **The clearing arm was unreachable**, because the same per-row option closure that makes the veto interesting also means a done project is offered only `done`, so no cell edit can ever move a project out of that status. It was cut rather than shipped with a test that reached it through the model instead of through the feature. A demo branch no reader can reach is the inert control this project refuses, one level down.

### Consequences

**Bundle 4 is CLOSED.** Every member this record filed is now built or explicitly refused: five in the cheap-truth run, this one here, and the `stopPollingWhen()` sugar refused rather than filed. One parity row moved, from `missing` to `full`, and none was added.

The family has a completion-side verb it did not have, and the next capability that needs one has a precedent to follow rather than a decision to re-take.

## Amendment 2026-09-08 (the ninth election's verdict 7): `recordActionsAlignment()`, the presentation pair's setter half

The ninth election's verdict 7 shipped `recordActionsAlignment()`, the half of the row actions presentation pair this record filed as unbuilt at its own `:214` and `:228`. An amendment rather than a new record, on the ADR-0054 rule that a new decision class earns its own record and an extension of the pattern does not: the shape was named in this record's own D2 divergence note and in the amendment above's D2, and building it opens no new class. Filament re-verified at v5.8.0 (`filamentphp/filament`, `7de38ea`), the tag the ninth election itself moved to.

**v5's shape, re-read rather than inherited from the earlier citation.** `recordActionsAlignment(string | Closure | null $alignment = null)` sits at `Table/Concerns/HasRecordActions.php:83`, stored raw and evaluated in the getter at `:127`. v5 does not derive the alignment from the position at all, it exposes both as separate setters, and that separation is the whole reason this is a pair rather than one member with two names.

**Oriel takes the position setter's own shape rather than a new one.** `recordActionsAlignment(Alignment|string|Closure|null $alignment): static` at `src/Schema/Components/Table/Concerns/HasRecordActions.php:116`, with `getRecordActionsAlignment()` at `:147` and a private `defaultRecordActionsAlignment()` at `:155`. It takes the same `Alignment` enum a column's `alignment()` takes rather than a second vocabulary, and that enum's own docblock already states the contract it inherits: the reference renderer maps `start`, `center` and `end`, and the remaining members ride the wire and degrade under the ADR-0002 tolerant runtime until a renderer maps them (`src/Schema/Enums/Alignment.php:19-21`).

**The default is derived from the position, and the setter is absolute, which is the shape `recordActionsPosition()` already had.** `defaultRecordActionsAlignment()` reads `getRecordActionsPosition()` and returns `Alignment::Start` for `BeforeCells` and `BeforeColumns`, `Alignment::End` otherwise (`HasRecordActions.php:155-161`). `src/Schema/Components/Table.php:351-354@620a24e777` mirrors the position's own minimisation exactly: `$props['recordActionsAlignment']` is written only when the resolved alignment differs from the position-derived default. So a table that never calls the setter gains no wire key, and one that only moves its actions to a leading position still gains no alignment key, because moving them already changes what the default is. No existing fixture gained a key: the demo lives in its own new fixture, `fixtures/nodes/table-record-actions-alignment.json`, built specifically because widening the position fixture would have asked for the position's own default and shown nothing (`tests/BuilderParityTest.php:1947-1959`).

**The default itself is this record's own divergence, not a new one.** `src/Schema/Components/Table/Concerns/HasRecordActions.php:139-146@620a24e777` restates the measurement this record's D2 already made: v5 right-aligns every position by default and leaves a leading cell to take its share of the leftover track, measured there as a 355px cell with a 220px hole behind the buttons. Oriel hugs a leading cell to the start edge instead, so the derived default is `Start` when the position is leading and `End` otherwise, which is the same intent applied per position rather than a departure from a decision v5 took, since v5 never took one for the leading case.

**The renderer puts the class on the flex row, not the cell, because the earlier measurement still holds.** `OrielTableRowActions.vue` (`../oriel-vue3/src/components/table/OrielTableRowActions.vue`) computes `alignClass` over an `align` prop at `:57-74` and applies it to the flex container at `:83`, not to the enclosing `<td>`: `text-align` on the cell was already measured inert against the flex row inside it, which is the finding this record recorded at its own `:214`. The arm set is v5's own, read from `index.blade.php:2263` at v5.8.0: `left` folds into `start`, `right` into `end`, `justify` into `between` (`OrielTableRowActions.vue:48-65`). That maps more of the shared `Alignment` vocabulary than a column's `alignment()` does, and it is the enum's own recorded contract rather than drift, because `between` is meaningless on a cell's text and useful on a row of buttons. An unmapped value degrades to the positional default rather than to no justification at all (`OrielTableRowActions.vue:67-74`).

**One inconsistency the build left behind.** `OrielTableRowActionsCell.vue:30-34` still reads "v5's markup is position-identical and its alignment comes from a separate `recordActionsAlignment()` this bundle did not build", in the same file whose own `align` prop doc two paragraphs below it (`:40-46`) already describes that prop as the wire's `recordActionsAlignment`, passed straight through. The comment was not updated when the setter shipped.

**A citation this record itself carried wrong, corrected elsewhere and worth restating here.** `docs/adr/README.md` had cited this pair at `:216` and `:228`; `:216` is a blank line between the two paragraphs, and the pair sits at `:214` and `:228`. The ninth election's own re-verification pass found and corrected it in `README.md` on 2026-09-08, and it is restated here because the wrong citation was of this record's own lines.

**A lesson from the test, and it is the most useful thing here.** The playground's `../oriel-playground/CLAUDE.md` rule 3(c) requires a geometry assertion for a wire flag that changes layout, and the first version of the one written for this member measured the wrong element. It took the flex row's own `getBoundingClientRect()`, and a row is a block-level flex container that fills its cell's content box for every alignment alike, so it returned identical numbers whatever the justification was and could never have failed. The shipped version (`../oriel-playground/tests/Browser/OrielProjectCollaboratorsTest.php:673-710`) measures the first and last `button` against the row's own left and right edges instead, with the track-versus-content slack asserted first as a positive control (`:731`), because without slack every alignment paints identically and the gap assertions below it would be vacuous. This is the same class of mistake as the `text-align`-on-the-cell finding above: an assertion on the container rather than on the thing that actually moves.

**The paired half is deliberately still not built, and it is filed with its own measurement.** The playground's Collaborators table gives its trailing actions cell 269px of track for 131px of buttons (`../oriel-playground/app/Resources/RelationManagers/CollaboratorsRelationManager.php:106` carries the `recordActionsAlignment(Alignment::Center)` demo), so 138px of the table's width is spent on nothing, invisible only because the buttons already sit at the far edge. Electing the setter first is what makes generalising the trailing-cell shrink safe, since a consumer whose table it repaints now has a named way to say otherwise, which is this record's own stated condition for taking that decision.

**Measured visual pass in both modes at 1280 and 390.** At 1280 the Collaborators table's slack (269px track, 131px of buttons) splits 69/69 either side of the centred row. At 390 the table scrolls horizontally and the actions cell is content-width rather than sharing leftover track, so alignment is a measured no-op there, which is what any justification does against zero free space rather than a defect in the feature.

### Consequences

No parity row moved: "Record action placement" was already `full` before this build, carrying the setter as a named-but-unbuilt divergence; this build replaces that divergence's text with the shipped method and keeps the row at `full`. `docs/filament-parity.md`'s row is rewritten in place rather than reclassified. `docs/10-tables/04-row-actions.md` gains a new section, "Aligning the actions inside their cell", with a runnable snippet and the 269px/131px measurement quoted for the reader. One new fixture, `fixtures/nodes/table-record-actions-alignment.json`; no existing fixture touched.

## Amendment 2026-09-10 (the tenth election's bundle 3): the trailing cell shrinks, gated on the alignment rather than the position

The other half of the presentation pair this record filed, and it did NOT ship in the shape it was filed in. The filing said to give the trailing actions cell the same unconditional `w-0 whitespace-nowrap` the leading one had, and the reason it was elected is that `recordActionsAlignment()` had shipped in the amendment above, so a consumer the repaint reached had a named way to say otherwise.

**That reasoning is false, and measuring it is what found out.** A shrunk cell has no free track, so every `justify-*` value inside it paints identically. The proof was already in the repository: the playground's leading Labels table, shrunk since this record shipped, measures a 151px cell holding a 135px flex row holding 135px of buttons, 8px of padding each side and nothing to justify within. So an unconditional trailing shrink would have made a setter inert on the one position that is the DEFAULT, two days after that setter shipped, and it had a live consumer to flatten: `CollaboratorsRelationManager.php:106` declares `Alignment::Center` and measured a 269px track centring 131px of buttons with 77px on each side. The suite refused it too, which is the cleanest evidence of all: `OrielProjectCollaboratorsTest.php:731`'s positive control asserts `trackWidth > contentWidth + 20`, and it holds only because that cell has no width constraint, so an unconditional shrink turns a correctly-written geometry test red rather than passing under it.

**So the width is decided by the ALIGNMENT, not by the position.** No declared alignment means the cell is worth its content; a declared one means the cell keeps the track that alignment is a claim about. `leading` drops out of the width decision entirely and stays only where it belongs, as the source of the positional default justification inside `OrielTableRowActions.vue`.

What that costs and what it buys, measured on `/oriel-projects/1/edit` at 1280 in both modes:

| Table | Declares | Before | After |
| --- | --- | --- | --- |
| Tasks (trailing) | nothing | 195px cell, 103px of buttons, 84px spent on nothing | 119px cell, 0px slack, 84px to the data |
| `/oriel-projects` index (trailing) | nothing | wide | 71px, content width |
| `/oriel-users` index (trailing) | nothing | wide | 44px, content width |
| Collaborators (trailing) | `Alignment::Center` | 285px cell, 139px of slack, centred | unchanged, and the centring still works |
| Labels (leading) | nothing | 151px, already shrunk | unchanged |

Three of five consumer tables repaint rather than all four trailing ones, and the escape hatch now does what the filing assumed it already did: a consumer who wants the old look declares `end` and gets a track back.

**The same rule retires a latent defect on the leading branch.** A declared alignment on a leading table was already inert, for the same reason, since the amendment above shipped. No consumer had declared one, so nothing was observably broken; it is fixed by construction rather than by a separate change.

`text-right` is DELETED. This record measured it inert against the flex row inside the cell, and it was doing nothing in either branch.

**`whitespace-nowrap` is KEPT, and it is REDUNDANT rather than inert**, which is a distinction worth having and was found while writing the gate's unit pin. The vendored `TableCell` carries nowrap unconditionally (`../oriel-vue3/src/components/ui/table/TableCell.vue:13`), so every actions cell has been nowrap since before this record named it, tracked cells included. Deleting it would make the property depend on a class in a file rule 2 keeps byte-identical to upstream; deleting an inert class costs nothing. So `w-0` is the only discriminator between a shrunk cell and a tracked one, and the tests assert it as such rather than asserting nowrap's absence.

**PAST v5 in both branches, deliberately, and this is re-verified rather than inherited.** At v5.8.1 (`2a8d99a`) v5 gives its actions cell only `whitespace-nowrap` and NO width class at any of its four positions (`packages/tables/resources/css/cell.css:60-62`), while giving `w-1` to every other shrink cell it has: the reorder handle (`:56`), the record checkbox (`:64`) and the selection cell (`:121`). Its alignment goes on the inner `fi-ta-actions` div and never on the `<td>` (`index.blade.php:2259-2262,2305,2386,2432`), exactly as Oriel's does, so the width treatment is identical across all four of v5's positions and all of its alignment values. The actions cell is the odd one out in v5's own stylesheet, and this is the omit-inert-controls doctrine pointed the other way: parity is the floor.

### Verification

Rule 3(c) makes this geometry rather than presence, and the trap this record itself paid for travels with it: the flex row is a block-level flex container that fills the cell's content box for every alignment alike, so a row measurement answers identical numbers whatever the justification is. The browser assertion measures the BUTTONS against the cell's edges, less the cell's own resolved padding, and asserts BOTH halves of the gate in ONE test on ONE page, because the two halves are each other's positive control: same page, same mode, same rendering path, differing in exactly one input. A mutant that shrinks unconditionally fails the tracked half; a mutant that shrinks nothing fails the shrunk half; neither can pass both. The unit layer pins the CONDITION cheaply off the two existing fixtures, which already differ in exactly the right way (`table-record-actions-position.json` declares no alignment, `table-record-actions-alignment.json` declares `center`), and no fixture byte moved.

## Amendment 2026-09-25: the select-breadth flake verdict was wrong

This record's session reported the renderer's `select-breadth.test.ts` flake (filed at about one run in four, in two `lazyOptions` request-count assertions) as FALSIFIED: 67 full-suite runs and 60 solo runs, zero failures. That verdict went into the session report and never into this record, so it is written here with its correction.

The flake was real. The prefilled edit-value test mounts a searchable async select on real timers and is never unmounted. reka writes the selected label into the input at mount, the select searched for any text in its input, and so 1000ms after that test the leaked timer sent `GET /opts?search=Amara%20Okafor`. Whichever later test was then counting requests read one too many. That only happens when the file takes longer than the debounce to get from that mount to a counting test, which is true under CPU load and false on a quiet machine, so 127 quiet runs outran a load-dependent race rather than falsifying it. Reproduced deterministically at pre-fix `49383bb`: a probe that mounts the prefilled select and then waits 1200ms before a lazy open counted `["/opts?search=Amara%20Okafor", "/teams/options?search="]` where one request was expected, and the same probe passes on the fix. The fix is the ADR-0031 amendment of this date, which stops the search at its source rather than masking the leak in the test file.

## References

Builds on ADR-0011 D3 (the reserved-key whitelist this widens), ADR-0012 D4 (the placeholder scope the action modifier re-checks), ADR-0013 (`configureUsing()`, which is what `pushColumns()` and the action modifier exist for), ADR-0017 (the closure category `recordClasses()` joins), ADR-0020 (the pagination bar the extreme links land on), ADR-0034 (the summaries interplay `paginated(false)` must answer, and the duplicate-key refusal `pushColumns()` keeps), ADR-0052 (the host-mounted-component shape both XS members follow), ADR-0055 D3 (the pagination naming family, and the scope exclusion this bundle inherited), ADR-0062 (the whole-or-not-at-all standard this record splits under rather than dilutes), and ADR-0070 (whose poll consumer count is corrected here).
