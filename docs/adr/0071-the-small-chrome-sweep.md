# ADR-0071: The small chrome sweep

Status: accepted (split at a member boundary)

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

v5's parameter is `array|string|Closure|null` and the array form is `array<string|int, bool|string>` — the `Arr::toCssClasses()` conditional shape, declared in the property, the parameter and the return docblocks and spread straight into a Blade `@class()` array beside v5's own conditional entries (`Table/Concerns/HasRecordClasses.php:14,19,30-41`, `resources/views/index.blade.php:2220-2225`). v5's published docs show only the plain-string return, so the shape is source-only.

So the falsifier's CONDITION is true. Its CONSEQUENCE is not. The election assumed the shape would have to travel; it does not, because Oriel resolves the closure server side and Laravel already ships the exact normaliser v5's Blade compiles to. The union collapses to one class string before the wire. The protocol gains one reserved key and the renderer learns nothing new. The row stayed S.

This is worth stating as a general shape rather than as one row's luck: a falsifier that names a v5 CAPABILITY is answered by reading v5, but its size consequence has to be re-derived against the seam Oriel actually owns.

## D2: the three riders' shapes

**`paginated(false)`** is settled but unbuilt. v5's `paginated()` takes `bool|array|Closure` and the array form forwards to `paginationPageOptions()` and then hard-sets the condition true, so it can never disable (`Table/Concerns/CanPaginateRecords.php:62-72`). With pagination off, `getTableRecords()` returns `$query->get()`, and the view's `$hasPagination` is derived from the runtime TYPE of `$records`, so the whole bar goes as one unit. Pagination is also force-disabled whenever the table `isGroupsOnly()`, independent of the setter.

The three interplay cells, measured rather than assumed:

- **Select-all and select-all-matching: UNAFFECTED.** `canSelectAllRecords()` never consults `isPaginated()`.
- **The all-records count language: unaffected**, gated only on selection being enabled.
- **Summaries: the one real branch.** v5 ANDs the configured page-summary flag with `$records instanceof Paginator && $records->hasPages()`, so the page row vanishes and the survivor is re-headed. **Oriel already converges here**: `HasSummaries.php:84,91` gate the page row on `$hasPages` and head the survivor `summary_total` in both states. The cell needs a pin, not a change.

The elected wire answer is to OMIT the `pagination` prop, which is canonical minimisation and which the renderer must answer in two places: the prop is currently the one table-body prop emitted unconditionally, and the per-page `<Select>` currently has no `v-if`.

**`extremePaginationLinks()`** SHIPPED. See below.

**`reorderRecordsTriggerAction()`** is settled but unbuilt. v5 takes a `?Closure` receiving `action` and `isReordering` and mutates a default icon-button `Action`. Oriel's toggle is a real `<Button>` carrying `:aria-pressed` and wire-driven labels; a grep for `aria-pressed` across the whole Filament monorepo returns exactly ONE hit, the theme switcher, so Oriel already exceeds v5 here and converting the toggle into an `Action` node would lose that. The elected shape is a narrow chrome setter reading LABEL and ICON per state and refusing anything else by name, which is the shipped ADR-0041 footer-customiser pattern.

## D3: the optional rider, `stopPollingWhen()` — elected IN, then descoped

The maintainer elected it in at XS/S as shape (a), a server-evaluated condition per tick. It is the first rung of the descope ladder and it was taken. The verdict is kept, and the research that re-sized it is the useful part:

**The filing's stated cost was wrong.** It was filed as "needs a new wire channel". It does not. Oriel's `CanPoll.php:48` already types `pollingInterval` as `string|Closure|null` and already evaluates it at serialization; the poll's own reload re-serializes the region; so a closure that answers `null` on a later tick simply drops the interval prop. What is missing is one line in the renderer: `orielPoll.ts`'s `fire()` declares `onSuccess` as a zero-argument arrow function and discards the Inertia page argument, so nothing client-side ever reads the new interval.

**The filed NAME has no v5 equivalent.** `stopPolling`, `pausePolling` and `poll(false)` do not exist anywhere in the Filament packages (grep, exit 1, against the positive control `function poll(` which finds two real hits). v5's mechanism is `poll(string|Closure|null)` re-evaluated on every render including the poll's own tick, with the consumer gating the attribute itself. Standing rule 1 therefore points at `pollingInterval(Closure)`, not at a new method name.

**And the consumer count is one, not two.** ADR-0070:156 says "Both surviving the consumer consumers lack one and both want one". Only ONE of the two is a poll: `the-consumer:.../reviewer-dashboard/Card.vue:114` is a one-shot `mounted()` fetch, verified by a `setTimeout|setInterval` grep returning nothing against the positive control of the same grep on `SettingDomain.vue` returning two hits. A one-shot fetch has nothing terminal to stop. That correction belongs to ADR-0070's record and is made here.

**One thing the consumer says that the elected shape does not serve.** the consumer's real poll already has its stop condition in every tick's payload (`status.status === 'online'`, `the-consumer:app/Domain/Accounts/Models/Domain.php:58`) and simply never checks it. That is shape (b)'s case, and it is recorded because a session building this should weigh it against v5's own shape rather than inherit the election blind.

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

- **`paginated(false)`, S.** Wire answer elected (omit the prop), interplay measured, two renderer sites named.
- **`RecordActionsPosition`, S/M.** Four cases elected, the fifth refused by name.
- **`maxSelectableRecords()`, S/M.** Seam named, and the place to exceed v5 named with it.
- **Editable-column lifecycle hooks, M.** Shape elected: both hooks, via a `completeEdit()` twin.
- **`reorderRecordsTriggerAction()`, S.** Shape elected: label and icon per state, refusing anything else by name.
- **A terminal stop for a poll, XS/S.** Elected in, descoped as the ladder's first rung. Its filed cost was wrong (no new wire channel), its filed name has no v5 equivalent, and its consumer count is one rather than two.

## Amendment 2026-08-27 (the seventh election session): six sizes re-derived, two of this record's own counts corrected

The seventh election prepared this record's six filed items as its bundle 4, and the election's method rule is that a size is re-derived against today's code rather than inherited, because four of the sixth election's five bundles corrected the entry that elected them and the correction was almost always to a size. Filament re-verified at v5.7.6 (`filamentphp/filament`, `e220b31`), a fresh clone, confirmed still current stable rather than assumed.

**Four sizes hold, one moved up, one moved down, and both moves were found on ORIEL's side rather than Filament's.** `paginated(false)` holds at S, `RecordActionsPosition` at S/M, `reorderRecordsTriggerAction()` at S, and the editable-column lifecycle hooks at M.

**`maxSelectableRecords()` MOVED from S/M to M, because `selectedKeys()` is not the only place a selection resolves.** This record named `ResolvesSelection::selectedKeys()` as "the one place both selection modes converge into a bounded key list", and that is true of the method but not of the feature. `selectedKeys()`'s own docblock and `Table.php` both direct a reader to "chunk over `filteredQuery()` for a large one", and `docs/10-tables/05-bulk-actions.md` teaches `filteredQuery()` plus `chunkById()` as THE pattern a large all-mode bulk action should use, in preference to `selectedKeys()`. That path returns a raw Builder and never materialises a key list, so a cap enforced only inside `selectedKeys()` would not bound the very case the cap exists for, a select-all-matching selection with a short except list. v5 needs two enforcement sites for exactly this reason, a `limit()` on the Builder path and a `LogicException` on the resolved-array path (`packages/tables/src/Table/Concerns/HasBulkActions.php:263` and `:308`, both inside `getSelectedTableRecordsQuery()`, applied identically in tracking and non-tracking modes). A faithful port therefore needs two here too, plus the reader-facing message this record already named as the place to exceed v5, which is a new wire prop and a decision about where the message lives. Two enforcement sites, two repos and an undecided affordance is M.

**The terminal poll stop MOVED from XS/S to XS, and the reason is that the capability ALREADY SHIPS.** Both halves were executed rather than read. Server: `pollingInterval()` accepts `string|Closure|null` and `pollProps()` returns an empty array whenever the resolved value is not a string (`../../src/Schema/Concerns/CanPoll.php`), so a Closure resolving to null omits the prop from the wire. Measured by running it: a literal `'10s'` and a Closure returning `'10s'` each serialize `10000`, while `pollingInterval(fn () => null)` and `pollingInterval(fn () => $done ? null : '10s')` each serialize the key ABSENT. Client: both consumers pass a reactive computed off the node's own prop (`../../../oriel-vue3/src/components/OrielChart.vue:77-80` and `OrielStat.vue:44-47`, each calling `useOrielPoll(region, computed(() => props.pollingInterval))`), and `useOrielPoll` watches it with `immediate: true`, routing an undefined value straight into `detach()` and a cleared interval (`../../../oriel-vue3/src/composables/orielPoll.ts:176-206`). A probe drove exactly that transition and was reverted: a mounted poll at 5000ms fired one reload and registered `{ live: 5000 }` as the positive control, and once the ref went undefined it fired nothing across sixty seconds and the registry was empty.

**So both filed reasons for this item are wrong, and the second was this record's own.** ADR-0070 filed it at S needing "a new wire channel". This record re-weighed it to XS/S and said the missing piece was that `orielPoll.ts` "discards Inertia's page argument". The page argument is irrelevant: `router.reload` is an ordinary Inertia visit, so Inertia replaces the page props itself and Vue's reactivity carries the prop's disappearance into the watcher without the composable ever reading the payload. The deliverable is one renderer test asserting the composition, since the suite covers interval-to-interval at `../../../oriel-vue3/tests/orielPoll.test.ts:233` and mounted-already-undefined at `:78` but never running-to-undefined, plus one sentence of documentation saying this is how a poll is stopped. Whether to add a named `stopPollingWhen()` setter on top is cosmetic, and this record already noted that the filed name has no v5 equivalent.

**Two of this record's own positive-control COUNTS are wrong. Both load-bearing claims beside them survive**, which is worth stating rather than glossing: a wrong control number is still a defect, because the control is what a later session re-runs in order to trust the claim.

- **`aria-pressed` is not "exactly ONE hit" across the monorepo (D3, `:71`).** Excluding `dist/`, `node_modules/` and minified bundles it appears three times in two files: `packages/forms/src/Components/RichEditor/RichEditorTool.php:222` and `:226`, and `packages/panels/resources/views/components/theme-switcher/button.blade.php:18`. A search restricted to `*.blade.php` returns exactly the one hit, which is the likely origin of the count. The conclusion is untouched and now rests on a tighter check: `aria-pressed` appears nowhere in `packages/tables` at all, against the positive control that `getReorderRecordsTriggerAction()` is present at `packages/tables/src/Table/Concerns/CanReorderRecords.php:71`. v5's reorder trigger carries no pressed state, so Oriel's toggle still exceeds it.
- **The `catch (Halt` control is eight occurrences across six files, not five (`:111`).** Two in `packages/actions/src/Concerns/InteractsWithActions.php`, two in `packages/panels/src/Resources/Pages/EditRecord.php`, and one each in `CreateRecord.php`, `Auth/Pages/EditProfile.php`, `Tenancy/RegisterTenant.php` and `Tenancy/EditTenantProfile.php`. The load-bearing negative is unchanged at zero occurrences in `packages/tables`, so v5's editable-column before-hook still cannot veto and can only abort destructively.

## References

Builds on ADR-0011 D3 (the reserved-key whitelist this widens), ADR-0012 D4 (the placeholder scope the action modifier re-checks), ADR-0013 (`configureUsing()`, which is what `pushColumns()` and the action modifier exist for), ADR-0017 (the closure category `recordClasses()` joins), ADR-0020 (the pagination bar the extreme links land on), ADR-0034 (the summaries interplay `paginated(false)` must answer, and the duplicate-key refusal `pushColumns()` keeps), ADR-0052 (the host-mounted-component shape both XS members follow), ADR-0055 D3 (the pagination naming family, and the scope exclusion this bundle inherited), ADR-0062 (the whole-or-not-at-all standard this record splits under rather than dilutes), and ADR-0070 (whose poll consumer count is corrected here).
