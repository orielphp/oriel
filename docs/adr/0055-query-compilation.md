# ADR-0055: Query compilation

Status: accepted

Date: 2026-08-09

## Context

Bundle 3 of the depth election, and the largest thing that election placed. Three verticals, elected as one bundle because they are all "the query the table compiles" and independently landable: relation-path sort and search (V1), the `'all'` page size (V2), and record reordering (V3), which is Oriel's SECOND non-navigating mutation after the ADR-0033 cell edit.

The election filed V3 with its questions rather than its answers: "inherits that record's endpoint, authorization and sequence-guard questions". Those questions are answered here in full, at D4, D5 and D6, and the legality matrix D5 asked for is recorded cell by cell. **V3's EXECUTION is filed to its own session; its DESIGN is complete in this record.** That split was the planned outcome for an L whose third vertical is the largest, and it is the rung the descope ladder names first.

V1 exists because ADR-0038 P1 refused a relation path with a specific, reversible reason: "a relation path stays refused. A relation needs a join strategy; `owner->name` would reach the driver as perfectly valid SQL over a column that does not exist." This record supplies the join strategy. V2 and V3 (D3) also carry the pagination-naming rider the election attached as its own line item, placed here rather than re-filed because it renames the very methods V2 widens.

## Research decay: Filament v5, re-verified

Re-verified at **v5.7.6** (`e220b31`), confirmed as the current stable release through the packagist metadata endpoint and `git ls-remote --tags` before anything else was read. That is the same tag the depth election cites, so the version did not move; every claim below was nonetheless re-read from source at that tag rather than inherited.

| Fact | Source |
| --- | --- |
| A dotted `sortable()` column orders by a **correlated `LIMIT 1` subquery**, passed to `orderBy($subquery, $direction)`. Intermediate hops are joined INSIDE the subquery; the outer query gains no join | `packages/support/src/Services/RelationshipOrderer.php:18-28`, `packages/tables/src/Columns/Concerns/InteractsWithTableQuery.php:136-165` |
| A **to-many hop is refused for sorting**, not aggregated: `InvalidArgumentException`, whitelisting `BelongsTo`, `HasOne`, `MorphOne`, `BelongsToThrough`, `HasOneThrough`. The check is deferred to `applySort()`, so an author meets it on the first click rather than on the render | `RelationshipOrderer.php:52-61`; test at `filament/tests/src/Support/Services/RelationshipOrdererTest.php:72-79` |
| The relation/JSON/literal decision is per segment at runtime, `hasAttribute()` before `isRelation()`, and the walk stops at the first segment that is neither. The remaining dots become a JSON arrow path | `packages/support/src/Concerns/HasCellState.php:488-527`, `398-435`; `InteractsWithTableQuery.php:127-134` |
| Search compiles a dotted path to `whereRelation(chain, attribute, 'like', …)` over the WHOLE chain, relying on Laravel's own dotted `has()` nesting | `InteractsWithTableQuery.php:85-119` |
| Terms split CSV-aware (so a quoted phrase survives), one AND group per word, targets OR'd inside it | `packages/tables/src/Concerns/CanSearchRecords.php:132-138`, `140-205` |
| `'all'` becomes `perPage: getCountForPagination()` and is handed to the ordinary paginator. **No ceiling exists anywhere**, and it is absent from the default `[5, 10, 25, 50]` | `packages/tables/src/Concerns/CanPaginateRecords.php:29-59`; `packages/tables/src/Table/Concerns/CanPaginateRecords.php:118-121` |
| The page size is **not URL-bound**. `tableRecordsPerPage` carries no `#[Url]`, so `?perPage=` is inert; but `updatedTableRecordsPerPage()` persists whatever the component payload holds to the session with no re-check against the option list, where `getDefaultTableRecordsPerPageSelectOption()` does check | `Concerns/CanPaginateRecords.php:16`, `20-27`, `71-87` |
| The pagination surface is `paginated(bool\|array)`, `paginationPageOptions(array)`, `defaultPaginationPageOption(int\|string)`, `paginationMode()`, `extremePaginationLinks()`, `paginatedWhileReordering()`, `scrollToTopOnPageChange()` | `packages/tables/src/Table/Concerns/CanPaginateRecords.php:28-136` |
| Reordering is gated behind a MODE toggle (`toggleTableReordering()`), URL-bound only on the panel page through `#[Url] $isTableReordering` | `packages/tables/src/Concerns/CanReorderRecords.php:13`, `79-87`; `packages/panels/src/Resources/Pages/ListRecords.php:33-55` |
| The drop sends the FULL ordered key list of the container plus a `$draggedRecordKey` that the server **never reads** | `index.blade.php:1933-1943`; `Concerns/CanReorderRecords.php:18` |
| The write is one `UPDATE … SET col = CASE WHEN pk = X THEN 1 … END WHERE pk IN (…)` in a transaction, scoped by the PERSISTENT table query only. Record keys are interpolated through `Connection::escape()` rather than bound | `Concerns/CanReorderRecords.php:18-77` |
| While reordering, `applySortingToTableQuery()` early-returns an `orderBy(reorderColumn)` **before** the user sort, the default sort, and the `defaultKeySort` tiebreaker; the header sort control is also hidden in Blade | `packages/tables/src/Concerns/CanSortRecords.php:78-141`; `index.blade.php:1749` |
| Filters and search stay ACTIVE while reordering; pagination is switched OFF by default (`isPaginatedWhileReordering` defaults false), so the whole filtered set becomes one drag container | `packages/tables/src/Concerns/HasRecords.php:57-68`, `169-173`; `Table/Concerns/CanPaginateRecords.php:15` |
| Authorization IS re-checked on the write, through the same `Table::isReorderable()` both the render and the write call. But `$isReorderAuthorized` defaults **true**, so absent an explicit `authorizeReorder()` there is no gate at all | `Table/Concerns/CanReorderRecords.php:18`, `104-107`; `Concerns/CanReorderRecords.php:20-22` |

### Two v5 defects this record does not reproduce

Both were found while reading for V1, and both are behaviour rather than dead controls, so they are recorded here rather than in the inert list below.

1. **Reordering under an active filter corrupts the order.** The write assigns `1..N` across the keys the client sent, `whereIn`-scoped to the persistent query, while filters and search remain fully active. A reader who filters 100 rows down to 3 and drags renumbers those 3 to 1, 2, 3 — positions the 97 unfiltered rows already occupy. The same applies on page 2 if `paginatedWhileReordering()` is opted into. D4 diverges on exactly this.
2. **`searchable(['author.name'])` on a column whose own name has no dot compiles to a JSON arrow.** Relation detection reads `getName()` (`HasCellState.php:200`), the column's own name, not the target being iterated, so the dotted override falls into the non-relation branch and `getJsonSafeColumnName()` rewrites it to `author->name` against the base table. Oriel resolves every target on its own string and always has.

### Inert or broken v5 controls not reproduced (the streak reaches twenty-three)

The streak stood at twenty. Three more:

21. **`reorderTable()`'s `$draggedRecordKey` parameter is dead.** Both JS call sites send it (`$event.item.getAttribute('x-sortable-item')`); the method body never references it. The entire write is driven by `$order`.
22. **The reorder handle `<button>` is wired to nothing.** It carries an `aria-label` and is focusable, but has no `onclick`, no `x-on:click` and no `keydown` binding at either render site (`index.blade.php:1244-1250`, `2226-2233`). The actual SortableJS handle selector sits on the row ancestor, so the button is not even required for mouse dragging. Pressing Enter or Space on it does nothing.
23. **`RelationshipOrderer`'s `BelongsToThrough` branch is unreachable in a vanilla install.** The class imports `Znck\Eloquent\Relations\BelongsToThrough`, and `staudenmeir/belongs-to-through` appears in neither `filament/support`'s `require` nor its `require-dev` — only in the monorepo root's `require-dev`. This is the ADR-0053 phiki shape again, benign at runtime (`instanceof` against an undefined class is false and does not autoload) but a branch nobody can reach without separately installing a package Filament does not declare.

**And one accessibility defect, which is a first-class V3 requirement rather than a footnote.** There is no keyboard, switch-control or screen-reader-operable way to reorder a record in v5. Verified personally rather than taken from the report: `rg` for `aria-grabbed`, `role="application"` and `aria-dropeffect` across `packages/*/src` and `packages/*/resources`, excluding `dist`, returns **nothing**; the only `keydown` handlers in the tables views are the column-sort header (`index.blade.php:1790-1791`) and the filters dropdown's Escape. The one `aria-live` region tied to reordering announces "Drag and drop the records into order" and a loading spinner — it never announces an outcome or a new position. Parity is the floor, so D6 requires keyboard reordering, on the ADR-0025 precedent where Oriel's COLUMN reorder already ships one.

## Decisions

Locked at a maintainer checkpoint under the ADR-0016 protocol v3, two rounds as announced. Round 1: D1, D2, D3, batched because none depends on another. Round 2: D4, D5, D6, adapting to Round 1. **The maintainer elected the recommendation at all six.** Nothing was left open, so nothing was defaulted.

### D1: A relation path resolves in the PATH layer, and `SortExpression` gains nothing

`ResolvesRecordPaths` gains a third arm. The order of the arms is by how explicit each claim is: an author's own `jsonPath()` declaration first, then a real attribute, then a relation head, then the JSON cast inference, then the refusal.

- **Sorting** resolves the path to a correlated subquery, handed to `orderBy()` as a BUILDER.
- **Searching** resolves it to one `whereRelation()` over the whole chain, which Laravel's `has()` nesting splits into one EXISTS per hop.

`SortExpression` gains no member. That matters because the roadmap declared that seam closed until a second consumer asks, and because ADR-0045's "the composition seam is parameterized, not forked" property only survives if an expression order and a plain one keep travelling the same path. They do: `applyRelationOrder()` intercepts before `compile()` and applies one clause, and everything else is unchanged.

**Inference, not declaration, and the asymmetry with `jsonPath()` is what makes both right.** ADR-0038 P1 made JSON a contract because the question cannot be sniffed: `getCastType()` returns a class string for every `Castable`, so no list of cast names will ever recognise `AsArrayObject`. `Model::isRelation()` has no such hole. A declaration here would charge an author a keystroke for a check that cannot be wrong, and v5 infers too.

**The bounded limit, stated rather than discovered.** A relation path rides the plain `column()` member only. `nullness()`, `nullsFirst()`/`nullsLast()` and `coalesce()` refuse it, loudly and by name, for a reason that is about safety rather than effort: `OrderExpression` composes a portable `CASE` by running every column through `identifier()`, which refuses anything that is not a plain identifier or a JSON path, and that guard is what makes ADR-0045's "no raw SQL on a surface reachable from `?sort=`" a property instead of a convention. Worse, a correlated subquery carries BINDINGS and an `Expression` has nowhere to put them. Passing the builder to `orderBy()` instead routes it through `createSub()`, which lifts those bindings into the query's own `order` bucket — so a `MorphOne`'s class string travels bound, and the pin asserts it appears in the bindings and NOT in the SQL. Lifting the limit means teaching the subquery to select the `CASE`, not teaching the `CASE` to hold a subquery, and that is a second consumer's job.

**To-many splits by INTENT, not by type.** Refused under an order, which needs one value per row and has no non-arbitrary answer; welcome under a search, which asks whether any related row matches, which is exactly what an EXISTS says. This is more permissive than v5 in one direction and stricter in another, and both are deliberate. It also forced a real change to the eager render-path check: `assertPathColumnsAreQueryable()` now reads `sortable` and `searchable` separately, because as one combined condition it would have refused a searchable to-many table at construction.

**What is refused, and when.** A to-many hop under an order, and a polymorphic `MorphTo` whose related table differs per row, both **on the render request** rather than on the first reader who clicks a header — where v5 defers the identical check to `applySort()`. `HasOneThrough` is accepted only as the last hop, because joining one as an intermediate needs its `throughParent`, which Laravel exposes through no accessor and v5 reaches with `invade()`; reaching into a framework's protected state to compose SQL is not a trade this package makes for a shape nobody has asked for. `BelongsToThrough` is not supported at all, per finding 23 above.

**What this changes about ADR-0051's recorded divergence, and what stands.** ADR-0051 D3 recorded that Oriel resolved only a target's LEADING segment as a relation where v5 walks the whole chain. **That divergence is closed**: one walk now answers for both kinds of target, over the whole chain. A column's own dotted key reached the relation arm through nothing at all before this — it went to `qualifyPathForQuery()`, which refused every relation path, so `TextColumn::make('owner.name')->searchable()` failed at construction while `searchable(['owner.name'])` on the same table worked. Both are gone. **What stands** is the term-splitting divergence: Oriel splits on whitespace where v5's tokenizer lets a quoted phrase carry a space.

### D2: `'all'` is v5-literal — opt-in, uncapped, and bounded by the declaration

`paginationPageOptions([10, 25, 50, 'all'])`. Not in the default list, matching v5, so it exists only where an author wrote it.

**The DoS shape, stated honestly.** Choosing `'all'` loads and serializes every matching row, and Oriel's page size IS reachable from the URL where v5's is not. The reason it is still safe is that Oriel validates `per_page` strictly against the declared options and clamps anything else to the default — so `?per_page=all` against a table that never offered it is inert. **`'all'` therefore adds no new capability class**: `paginationPageOptions([1000000])` has been expressible since ADR-0011 and is equally uncapped. It adds a NAME for what the declaration already permitted.

The QueryBuilder bounds precedent was weighed and does not transfer. ADR-0054 bounded depth and rule count by default because the client chooses the SHAPE there; here the client chooses only from the author's own list. A ceiling would also make `'all'` silently mean "not all", which is a lie on a query surface. The size hazard is documented where an author reads it, on the `defaultKeySort` hazard-note doctrine.

Oriel is stricter than v5 in two places, both recorded as divergences: the clamp above, and a page size floored at 1, because `'all'` resolves to the filtered total, an empty table's total is zero, and `LengthAwarePaginator::lastPage()` divides by it. v5 has the same shape and no floor.

**What `'all'` does to its neighbours**, verified rather than assumed. **Select-all**: unaffected — ADR-0022's banner counts the matching set independently of the page, and with `'all'` the page IS the matching set, so the offer is a correct no-op. **Summaries**: the ADR-0034 page row and total row become identical by construction, since `forPage(1, total)` is the unwindowed query; both still render, as v5's do. **The bar**: `lastPage` is 1, so the numbered pager and the previous/next controls have nothing to draw and disappear, while the per-page control stays — which is the way back out, and is pinned as its own assertion because a collapse is only correct if the escape hatch survives it.

### D3: The pagination-naming rider is IN, both layers (BREAKING)

`perPageOptions()` → `paginationPageOptions()`, `defaultPerPage()` → `defaultPaginationPageOption()`, and the wire prop `pagination.perPageOptions` → `pagination.pageOptions`.

Placed here rather than re-filed because this is the one session that also had reason to widen those exact methods for `'all'`; doing both at once cost one pass over every call site instead of two. **Both layers, because the descope ladder forbids a half-rename**: stopping at the PHP surface would leave the same unelected divergence one layer down and owe the renderer its own breaking pass later.

What breaks: every `perPageOptions()`/`defaultPerPage()` call site, and any renderer or consumer reading `pagination.perPageOptions`. Twenty-five fixtures were rewritten, which is the sanctioned BREAKING exception to this session's zero-fixture-touch posture (ADR-0053 D2b rewrote a fixture on identical reasoning) rather than an accident, and it was pre-flagged at the checkpoint.

Scope held to the rename. `paginated(false)`, which disables pagination wholesale, is a separate capability with its own wire question and is NOT in this bundle.

### D4: The reorder endpoint — the client's claim, and what validates it

**Payload: the full ordered list of the keys the reader saw.** It is the only shape Oriel can accept statelessly — there is no Livewire component holding what the reader was looking at, so a "moved key plus position N" claim would need the server to reconstruct the order that gave N its meaning, and a concurrent insert between render and drop silently changes the answer. It is also the only shape that can express a multi-row move. v5's inert `$draggedRecordKey` second argument is not reproduced (finding 21).

**The write permutes the sequence values those rows ALREADY HOLD.** Inside the transaction, read the subset's current values, sort them, and reassign them in the claimed order. The multiset of sequence values in the table is unchanged; only their assignment permutes.

This is the record's sharpest divergence, and it exists because v5's `1..N` is wrong in cases D5 then has to forbid. Permutation is correct under an active filter, under an active search, and across a page boundary — all three of which v5 corrupts (defect 1 above). Rows the reader never saw keep the positions they had. Nulls are normalised first from the table's current maximum, so a table whose sequence column has never been populated still reorders on the first drag.

**Keys are bound, never escaped into SQL**, where v5 interpolates each record key into a raw `CASE` string through `Connection::escape()`.

**Authorization: the ADR-0033 hypothesis, verified and kept.** The package routes nothing; the handler is app-owned, because who may write is not a framework decision. A table emits a reorder endpoint only when the author declared one — `reorderUsing(string $url, string $method = 'post')`, the exact shape `updateStateUsing()` established — and a reorderable TYPE is never a grant of write access. Core supplies `Table::validateReorder(Request): array`, the twin of `validateEdit()`.

v5's `reorderable(condition:)` and `authorizeReorder()` are deliberately NOT reproduced. v5 re-evaluates them on the write, which is right for v5 because v5 owns the write; Oriel does not, so a package-level condition could only hide the UI while the app's own route stays open. That is theatre, and v5's own default (`$isReorderAuthorized = true`, no gate at all unless opted in) shows what it is worth. The endpoint declaration IS the condition, and the app's route is the gate.

**Refusal semantics.** A key outside the table's scoped query, a duplicate key, or an empty list refuses **whole** — 422, no partial write, no quiet category. **Staleness is last-write-wins, documented**: the transaction re-reads the current values and permutes them into the claimed order, so the reader gets what they asked for regardless of what moved underneath. A version check would need a sequence snapshot on the wire, which is a bigger claim than the feature needs.

**The authoring surface** keeps v5's names with v5's positional meaning: `reorderable(string $column, ?string $direction = null)` says WHICH column and which way, and `reorderUsing()` says where to post. Two calls rather than one, so no v5 parameter changes meaning underneath someone porting code.

### D5: The legality matrix, and a mode that lives in the URL

**Reorder mode is a query-string flag**, read through the same `tableState()` slice as sort, search and filters, namespaced by ADR-0037. Oriel has no component state to hold a boolean in, and a URL-bound mode is shareable and survives the back button, which v5's component boolean does not. (v5 URL-binds it too, but only on the panel page, through `#[Url]` on `ListRecords`.)

| Cell | Oriel | v5 | Divergence |
| --- | --- | --- | --- |
| Active sort | Order forced to the reorder column; the header sort control is suppressed | Identical: `applySortingToTableQuery()` early-returns, and Blade hides the control | None |
| Active filters | Stay active, and stay CORRECT, because the write permutes held values | Stay active and corrupt the order (defect 1) | Oriel is correct where v5 is not |
| Active search | Stay active, same reasoning | Same as filters | Same |
| Pagination | **Stays ON.** A page-local reorder is correct under D4's write | Switched OFF by default; `paginatedWhileReordering()` opts back in | **Deliberate.** v5's default silently loads every matching row the moment a reader enters the mode — an unbounded load nobody declared, which is precisely what D2 just decided an author must opt into by name. Keeping pagination makes the two decisions consistent |
| Page boundary | A drag cannot cross one, because the other page's rows are not in the DOM | Same, and moot by default since pagination is off | None |
| Selection | Preserved across the mode toggle; the drag handle displaces the checkbox and toolbar bulk actions hide while the mode is on | Identical | None |
| ADR-0026 reconciliation | **Not involved.** A reorder deletes nothing, so every selected key still exists and still matches; reconciliation answers "which of these survived", and the answer is trivially all of them | v5 has no equivalent channel | Recorded so a future session does not wire one needlessly |
| `defaultKeySort` | Still appends its tiebreaker behind the reorder column | Early-returns BEFORE it, so rows tying on a duplicate or null sequence are unstable | Oriel is correct where v5 is not |

### D6: The demo, the fixtures, and the accessibility floor

**Authorization asked and received** for one migration adding a nullable integer `position` column to the playground's `tasks` table, plus a seeder change stamping distinct positions, against `database/database.sqlite`. Tasks is the demo because a task list has a genuinely meaningful order and because it puts record reordering inside the Projects relation manager — the relation-manager context the election's depth-and-completeness bundle named as uncovered. The staging is non-degenerate by construction: several projects with differing task counts, so a filtered reorder and a page-2 reorder produce different row sets and D4's permutation is observable rather than indistinguishable from `1..N`.

**Keyboard reordering is a first-class requirement, not a nice-to-have.** v5 has none (verified above), parity is the floor, and ADR-0025 already shipped an accessible keyboard reorder for COLUMNS in this renderer — so the precedent, the vocabulary and the live-region pattern all exist. The drag UI is axe-scanned in all three states the standing rule names: idle, lifting, and dropped, in both modes, under `withoutMotion` so no transition is raced.

**Fixtures**: the reorder wire props are new fixture additions, pre-flagged, with no frozen fixture touched. The drag UI's vendored needs are named at execution time, and any `shadcn-vue` CLI run ships its whole-tree diff.

**Rule 6 applies in full.** A new mutating endpoint outside an Inertia visit cannot be proven by either Pest layer, exactly as the ADR-0033 cell edit shipped green while 419ing on every real click. A real drag against the running playground, with the CSRF posture confirmed and the database state checked and restored, is part of V3's definition of done.

## Consequences

**The workaround the demo was carrying is gone.** The playground's Owner column was `TextColumn::make('owner_id')` with a `formatStateUsing()` closure reaching `$record->owner->name`, because the foreign key was the only sortable stand-in — so a reader sorting by "Owner" was sorted by an opaque id. It is `make('owner.name')` now, sortable and searchable, and the relation walk moved out of the closure and into the query.

**Two pins changed sides**, on the ADR-0045 precedent: the fixture that proved `owner.name` was refused for sort and for search now proves it works. The fixture is untouched, because it is what exposed the gap; only the expectation inverts, and both are renamed for what they now guarantee. The refusal they were really protecting — a head that is neither a relation nor a JSON cast — keeps its own pin.

**V3 is designed and not built.** ~~The verdicts above are complete and binding on the session that executes them; what remains is code.~~ **SUPERSEDED 2026-08-09: V3 SHIPPED.** See the V3 amendment below, which records the two decisions that session had to make, the three corrections it made to this record, and the one requirement it added.

## Amendment 2026-08-09: V3 executed

Bundle 3 is CLOSED. The design above executed unchanged in every part that was decided; what follows is what the executing session decided, corrected, and added.

### D1 (V3): the drag mechanism is the one already in the building

Elected at a one-round checkpoint. The option set this record anticipated (an external SortableJS dependency as a rule-2 exception, a hand-rolled pointer drag, or native HTML5 DnD) **did not survive contact with the code**: `sortablejs@1.15.7` is already a declared dependency of the renderer, externalized in its Vite config and driving four components through `@vueuse/integrations/useSortable`, and 1.15.7 is the very version Filament v5 bundles into `packages/support/dist/index.js`. There was therefore no rule-2 exception available to elect in any option, and the honest question was narrower than the one this record posed: reuse the mechanism the ADR-0025 column reorder already uses, or write a second one beside it.

Reuse was elected. The row drag is the column drag's shape one axis over: `useSortable` with `handle` and `draggable` scoped, Sortable's DOM move reverted so Vue's keyed render stays the single source of truth, and the resulting order applied to state. **The pointer, the keyboard and the buttons all end at one `step()`**, which is what stops three input paths acquiring three definitions of a move.

### D2 (V3): the glyph was decided by looking, and the strings are record-scoped

`GripVertical` from `@lucide/vue` is already the grip in the Builder, the KeyValue field, the Repeater and the table header, so no ADR-0024 registry addition was needed and the descope ladder's bottom rung was moot.

The announcement strings are **their own keys**, not the ADR-0025 column pair. Two things differ and both are load bearing for a screen reader: the column copy says "use arrow keys to move" about a left/right run where a row moves up and down, and `:label` there is a column heading where here it is a row identity. One key serving both surfaces could not be reworded for either without changing the other. The keys are declared in the renderer's `TableTranslations` type, so a typo is a build failure rather than a silent fall back to the English literal.

### D3 (V3), NEW: WCAG 2.2 SC 2.5.7, which D6 did not cover

D6 required a keyboard path and stopped there. Research done for the execution shows that is not enough, and the gap is normative rather than stylistic.

**There is no APG pattern to cite.** The WAI-ARIA Authoring Practices Guide has no drag-and-drop or reordering pattern at all, and `aria-grabbed` / `aria-dropeffect` were deprecated in ARIA 1.1 having never been implemented by any assistive technology, with no replacement in 1.2 or 1.3. The lift/move/drop/cancel model this renderer uses is **de facto convention** (dnd-kit, react-beautiful-dnd and its maintained fork, GitHub Primer all converge on it), and it is recorded as convention rather than dressed up as a standard. Worth noting against this record's own D1 framing: SortableJS itself ships no keyboard model whatsoever, so the mechanism decision buys nothing here either way.

**What IS normative is WCAG 2.2 SC 2.5.7 Dragging Movements, Level AA**: functionality that uses a dragging movement must be achievable by a single pointer without dragging. Its Understanding document states explicitly that meeting the keyboard criteria (2.1.1, 2.1.3) does **not** satisfy it, and suggests adjacent move-up / move-down controls as the compliant technique, which is also what the APG's only reordering example (`listbox-rearrangeable`) implements. A keyboard-only alternative leaves a touch user who cannot perform a drag gesture with no path at all.

Elected: **move up and move down buttons in the reorder cell**, sharing the keyboard path's `step()`. They satisfy 2.5.7, 2.1.1 and 2.1.3 together. Note that the project's axe gate cannot see this: 2.5.7 is not machine-testable, so it is a decision rather than something the suite would have caught.

### Three corrections to this record's own verified section

1. **D4's authorization claim was wrong about v5.** This record says that absent an explicit `authorizeReorder()` there is "no gate at all" because `$isReorderAuthorized` defaults true. True of the bare `Tables\Table` trait; **false in a panel Resource**, where `Filament\Panels\Resources\Resource::getTable()` wires `->authorizeReorder(static::canReorder(...))` automatically (`Resource.php:80`), as does `InteractsWithRelationshipTable.php:182`. D4's conclusion is unaffected, since Oriel still does not own the write, but the fact was not what the record said it was.

2. **Finding 22 understated itself.** The record says the reorder handle `<button>` "is wired to nothing", which is true. The sharper fact is that the real SortableJS handle is `x-sortable-handle` on the `<tr>` itself (`index.blade.php:2214`, and `1222` in the list layout), so the whole row is the drag surface and the visible button is decoration inside it, not a handle that merely lost its binding.

3. **The streak reaches twenty-four.** A new inert control, found while reading for D1: the Alpine directive reads `group: el.getAttribute('x-sortable-group')` (`packages/support/resources/js/sortable.js:14`), and **no Blade template in the repository ever emits that attribute** (`rg` across `packages` excluding `dist` returns only the read site). The cross-list drag capability it configures is unreachable in a vanilla install.

### What shipped, and what did not

The boundary is `validateReorder()` plus `applyReorder()`, and one thing D4 left unstated became a decision: the scope a claim is checked against is the **filtered** query, not the persistent one. That is what makes the sharpest divergence assertable, and it is what the mutation check targets.

An array-source table is a first-class citizen at the boundary and refused only at the write, on the ADR-0022 D2 precedent: `validateReorder()` serves `records()` through `matchingKeys()`'s array branch, and `applyReorder()` throws, because only the write needs a column. That is what let the wire fixture exist at all, since every fixture in this repository is `records()`-built.

**Not built, and now recorded on the parity row rather than implied:** `reorderRecordsTriggerAction()`, which customises the mode toggle that is renderer chrome here rather than an Action node; and v5's `BelongsToMany` branch, which reorders a PIVOT column keyed by the pivot key, where `applyReorder()`'s update would reach the related model's table instead. The row is `partial` for those two, not `full`. `beforeReordering()` / `afterReordering()` are recorded as structurally unnecessary rather than missing, on exactly D4's reasoning about `authorizeReorder()`: v5 needs hooks around a write it performs, and here the application's own handler is that surrounding code.

## Alternatives weighed

Recorded at each decision: a new `SortExpression::relation()` member versus resolving in the path layer, and a `relationPath()` declaration versus inference (D1); an author-set ceiling versus refusing `'all'` outright (D2); renaming the PHP surface only, versus re-filing the rider (D3); `1..N` versus permutation, and moved-key-plus-position versus the full list (D4); v5-literal pagination-off during reordering, and no mode at all (D5).

One more has no home above. **Refusing to reorder while a filter or search is active** would have made v5's `1..N` write correct and was the simpler path. It was rejected because filtering down to a subset in order to reorder it is a genuinely useful thing to do, v5 permits it, and the permutation write makes it correct without forbidding anything — the constraint would have been a workaround for a write algorithm rather than a real limit.

## Amendments to earlier records

### ADR-0038 (Query composition and path honesty), amendment 2026-08-09

P1's "a relation path stays refused" is superseded. The refusal was always conditional on the missing join strategy, which it named; `RelationPath` supplies it. What survives of P1 is the part that was about JSON: the cast inference stays exactly as narrow as it was, `jsonPath()` stays the declaration for a class cast, and summarizing any path stays refused. `jsonPath()` on a relation head still throws, but the message now says to drop the declaration rather than to go sort something else.

### ADR-0045 (Author-supplied ordering), amendment 2026-08-09

O1's vocabulary is unchanged and gains no member, which is the outcome the "closed until a second consumer asks" rule was written to protect. O2's "the composition seam is parameterized, not forked" survives, with one stated exception: a relation path is applied before `compile()` and therefore rides the plain member only, with the null-ordering and chain members refusing it for the binding reason recorded at D1.

### ADR-0051 (Filter forms and the search tail), amendment 2026-08-09

D3's leading-segment divergence is CLOSED, as recorded at D1. The term-splitting divergence stands. A second divergence is added in Oriel's favour, since it was found while re-reading v5 for this record: v5 decides whether a search target is relational by reading the COLUMN's name rather than the target's, so a dotted override on a non-dotted column compiles to a JSON arrow.

### ADR-0011 (Tables v1), amendment 2026-08-09

D1's URL dialect gains `'all'` as a legal `per_page` value, and D3's whitelist is what bounds it: the option must be declared before the request can select it. The `sortable()` whitelist is unchanged and now admits a relation path as a whitelisted column key.

### ADR-0033 (Editable columns), amendment 2026-08-09

The endpoint design is confirmed as the template for a second non-navigating mutation, with one narrowing recorded at D4: where the cell edit ports v5's `rules()` because the endpoint makes enforcement possible, the reorder deliberately does NOT port v5's `authorizeReorder()`/`reorderable(condition:)`, because v5 owns its write and Oriel does not, so the same call would be render-only theatre.

## References

- ADR-0038 P1, the refusal this lifts, and the reason it recorded for it.
- ADR-0045, the ordering vocabulary and the closed-seam rule D1 respects.
- ADR-0051 D3, the leading-segment divergence D1 closes.
- ADR-0053 D3, `defaultKeySort`, whose tiebreaker D5 keeps where v5 drops it.
- ADR-0033 and its CSRF amendment, the non-navigating mutation D4 inherits from.
- ADR-0022 D2 and ADR-0026 amendment 2, the selection questions D5 answers.
- ADR-0025, the accessible keyboard COLUMN reorder that makes D6's requirement a port rather than an invention.
- Filament v5.7.6 (`e220b31`) sources cited inline throughout.

## Amendment 2026-09-24: the default page-size list is v5's (ADR-0100 D7)

This record cited v5's default `[5, 10, 25, 50]` while Oriel's default stayed `[10, 25, 50]`, and no record elected the difference. The position-8 sitting elected v5's list and executed it in session ("Adopt and execute now"), a BREAKING wire change moving the 42 fixtures that carry the default. The starting size stays ten.

## Amended by ADR-0145 (2026-10-19)

The claim at :114 that the second parameter matches v5's positional meaning was false: `reorderable()` takes `($column, $condition, $direction)`, and the old positional direction form is refused with the named argument spelling.

## Amendment 2026-12-02: every hop is the relation's existence query (round 23)

Two defects in the D1 relation-path order, found by the code review (C4-01 and its note on hand-built correlated subqueries). First, the subquery joined each intermediate hop by its keys alone and kept the relation method's own wheres only on the last hop, and a self relation anywhere in the chain got no alias, so `parent.name` on a tree correlated each row to itself and ordered by nothing, and `parent.parent.name` failed with an ambiguous column. Second, a `HasOneThrough` after another hop passed the render-time check (only the last segment was asked) and then answered 500 on the first click, because the join had no arm for it.

The order is now one scalar subquery per hop, each nested in the one before it and built as Laravel's `has()` builds a hop: the relation's `getRelationExistenceQuery()` merged with its method's own constraints, the same shape d442dc25 gave the aggregate rule (C4-03). Every hop keeps its morph type, its own wheres, a through table's join, the related model's global scopes (a soft deleted intermediate reads as no value) and a self relation's alias. A `HasOneThrough` is now accepted at any position, so the refusal recorded in D1 ("accepted only as the last hop", for want of `throughParent`) is withdrawn: the existence query performs the through join itself. The outer query still gains no join, and the morph class still travels as a binding. Red tests that assert the rows: `RelationPathTest` "sorts through a self relation" (one and two hops), "keeps the where of a relation that is not the last hop", and "sorts through a HasOneThrough after another hop" (C4-01). The SQL pinned in `TableGroupingTest` now reads its correlation in Laravel's order. ADR-0058's sentence that a multi-hop path "joins its intermediates" is superseded in the same way: it nests them.

## Amendment (2027-01-01): the term-splitting divergence is closed

The ADR-0051 divergence this record says still stands, that Oriel splits on whitespace only, no longer does. A double-quoted phrase is one word, as in v5 (ADR-0051 amendment of 2027-01-01).
