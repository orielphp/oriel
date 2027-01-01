# ADR-0069: Saved views, and the session-persistence re-judgment

Date: 2026-08-21

Status: Accepted

## Context

The sixth election's bundle 2, and the second of the consumer-first sequence. Three demands converged on one storage question, which is why they were clustered: the consumer audit's saved-configurations need (`docs/consumer-trial.md`, "From the audit") (saved views on every list, and named export layouts reused across four areas, neither with a parity row), the `rejected` *Persist filters/search/sort/page in session* row, and the demand for server-side persistence of column visibility and order, which is the losing side of a divergence ADR-0025 D4 decided.

**Filament v5 has nothing to port, and this was verified rather than assumed.** At v5.7.6 (`filamentphp/filament`, `e220b31a3eb29e6e2ce2f19d86e94be10bdc5703`, re-confirmed as current stable by `git ls-remote --tags`, with no newer v5 tag) there is no saved view, no preset and no saved filter set anywhere in the monorepo's package source or documentation. The negative was proved by command, not by reading a table of contents: `grep -rliE 'saved.?view|saved.?filter|filter.?preset|table.?preset'` over `packages/tables/docs` exits 1 empty, and the same sweep over the package sources for `savedview|savedfilter|filterpreset|TableView` exits 1 empty. Two ecosystem plugins fill the gap (`yarmat/filament-table-presets` and `archilex/filament-filter-sets`), which is ecosystem rather than core and is not a naming source under rule 1.

**Oriel had already deferred this, by name, in its own first table record.** ADR-0011's scope table carries a `Saved views` row whose Filament column is EMPTY and whose disposition is `deferred`, and its "Deferred to later records" list names saved views explicitly. The consumer audit's "there is no row for it" is correct about the parity inventory and was never a claim about the ADRs; recording both here keeps the provenance straight.

**What v5 does have is session persistence, and reading it honestly mattered for D5.** Five members: `persistFiltersInSession()`, `persistSearchInSession()`, `persistColumnSearchesInSession()`, `persistSortInSession()` and `persistColumnsInSession()`. The key is `"tables." . md5($this::class) . "_<suffix>"`, and the filters key alone also folds the current tenant into the namespace while the others do not. Four default to `false`; **`persistsColumnsInSession` defaults to `true`** (`packages/tables/src/Table/Concerns/HasColumnManager.php:39`), so v5 persists column visibility and order server side by default, and `$tableColumns` is never `#[Url]`-bound anywhere.

**And v5 never tells a reader when a persisted value stops applying.** Its filter application iterates the DECLARED filters and reads state by name, so a filter key that no longer exists is never even visited; a dead sort resolves `null` through `getSortableVisibleColumn()` and falls through to `defaultSort`; column state matches against the currently declared columns. Nothing errors, nothing resets, and the stale bytes stay parked in the session and the URL until the reader happens to overwrite them. There is no drift handler anywhere.

**The consumer settles the unification question rather than leaving it a hypothesis.** The consumer keeps saved views and export layouts in ONE table, with one model and one repository and a `type` column as the only discriminator, and a 2017 migration literally drops the export layouts table to merge a second implementation in. A single row stores `params` (the parsed filter query string) AND `columns` (the column list) together, and the consumer's server-side column persistence route writes THAT SAME ROW with no name on it. Applying a view is an anchor to a GET that redirects with `http_build_query($params)`, so apply-by-navigation is the consumer's own shape. Two further measurements shaped decisions here: the consumer has **no default-view flag at all** (verified by an explicit multi-pattern grep returning nothing), and its automatic "resume where you left off" is not session state either but a session key POINTING AT a durable row.

## Decisions

**D1 — a view is a stored, canonical, LOGICAL query string plus a label, owned by the application.**

`SavedView::make(string $key, string $label)->parameters(array)->columns(array, array)->shared()->default()`, handed to a table by `Table::savedViews([...])`. Oriel owns the wire, the picker, the capture and the boundary. The application owns the model, the migration, the routes and the Gate, which is the ADR-0033/0055/0067/0068 lineage unchanged: core validates and shapes, and the application's own controller writes.

**The parameters are LOGICAL keys**, meaning the spelling after `tableState()` has stripped any `queryStringIdentifier()` namespace. That is what makes a view portable: `tableState()` strips on read and the client's single `paramName()` writer adds on write, so a view stores exactly what sits between them and keeps working when a table's identifier changes. This is also the ADR-0037 answer: a namespaced table's view needs no different storage.

**Three families are never captured**, each for its own reason. `page`, because a view pointing at page 2 of a result set that has since changed is meaningless. `reordering`, because it is a transient mode rather than a view of the data. And `view` itself, because a view storing a view nests without end.

**THE AS-BUILT REFINEMENT, recorded because it changed the mechanism for the better.** D1 elected "applied by navigation", and it still is: the same `navigate()` call with the same `dropPrefixes`. What moved is WHERE the expansion happens. A view is applied by navigating to `?view=<key>` and the SERVER expands it, rather than the client writing the stored parameters onto the URL. Four things follow, and the first is the one that matters:

1. **It contains the one state family that throws.** Six families drop an unresolvable value silently; the QueryBuilder filter throws `InvalidRuleTree`, which is a real 422 `HttpExceptionInterface`, and `resolveFilters()` has no catch. Had the stored parameters gone onto the URL, a view holding a rule tree for a constraint the author has since removed would have 422'd the PAGE LOAD. A 422'd page is a broken page, not a degraded view.
2. A shared link tracks the view: `?view=q3-finalists` still means the view after the view is edited.
3. The stored parameters never reach the client at all, so nothing hands the renderer a parameter string to navigate on. That matters because the renderer has no URL scheme allow-list at any site today (the security audit's L1).
4. The default view becomes expressible in the same mechanism (D5).

**The expansion is SEEDING, not overriding.** A family present in the request wins for that family, so a reader who applies a view and then changes one filter keeps the view's sort and gets their own filter, and the picker reports the view as modified rather than pretending it is clean. The explicit-clear form (`filter[name]=`) is a present key, so clearing a filter a view sets works the way clearing anything else does (ADR-0051 D4a).

**Where the expansion hooks in is the property that keeps this honest.** It runs inside `tableState()`, the ONE place a table's request state is read (ADR-0037 T1), so render and resolution see the same expanded state and a bulk action riding `?view=<key>` resolves the same matching set the reader was looking at (ADR-0022), with no second code path.

**A records() table gets the picker and never an applied view.** `serializeRecords()` never reads the state (ADR-0011 D2), so no view is applied to its rows, and claiming one was would be a lie a reader could see.

**D2 — the drift contract: inherit the dialect, contain the one thrower, and surface the miss.**

This was elected on what the dialect ALREADY does, researched per key family before anything was designed, and the finding is that the reconciliation rule this bundle's falsifier called "a design decision rather than a port" had already been decided three times:

- ADR-0011 D3: a `sort` naming a column that is not `sortable()` is refused and the table falls back to its default order.
- ADR-0051 D1: a pre-ADR-0051 scalar filter parameter is dropped, recorded as **the BREAKING cost the maintainer elected**, in those words: "an old bookmark stops applying its filter rather than applying a wrong one".
- ADR-0025 (2026-07-19 amendment): the column manager sanitizes on load, and "a key that no longer matches a column is dropped".

Measured per family, seven of eight are uniform: `sort`, `group`, `column_search`, `per_page`, `page`, the reorder flag, and the plain, ternary and preloaded-select filters all treat a value that fails its whitelist as absent, fall back to a declared default, and echo only the RESOLVED value on the wire. **Two deviations matter and both are stated rather than smoothed over:**

- An async `SelectFilter` (`optionsUrl()`, the ADR-0031 D7 whitelist opt-out) holds no complete option list, so its stored value cannot be checked even in principle. A dead one narrows to nothing and CANNOT be surfaced. That is an honest limit of this contract, not an omission.
- The QueryBuilder filter THROWS. Contained at the expansion, per D1's refinement, and scoped twice over: the guard runs only when the request stated no filter of its own, and it drops only the key the seeding just added. So the ADR-0054 D2 boundary is completely unchanged for a tree a client sends directly, which has its own pin beside the containment's.

**What is new is only the SURFACING, and it goes past v5.** An applied view reports which of its stored families did not survive re-resolution, computed by comparing the stored parameters against a fresh capture of the state they expanded into. That is deliberately the SAME function the save path uses, so there is no second validator to drift, and it is why the comparison is exact rather than heuristic: both sides are canonical output of one capture with keys sorted. It catches partial drift a presence check would miss, such as a stored filter naming two options where one has since been retired. A family the request overrode is never reported, because the reader replaced it on purpose.

Refusing a drifted view whole was rejected: it punishes the reader for an author's rename, and it contradicts the posture the maintainer had already elected twice.

**D3 — YES: a view carries column visibility and order, as its own payload key.**

The unification hypothesis holds, and the consumer's own implementation is why: the consumer stores `params` and `columns` in one row, and its server-side column persistence writes that same row unnamed. v5 agrees on the direction, persisting column state server side by default.

The payload rides as its own key rather than being folded into the parameters, which keeps ADR-0025 D4 intact word for word: column state still never enters the URL, still never collides with the data-state parameters, and is still a personal chrome preference. Precedence is stated: **an applied view's column state wins for that navigation and writes through to localStorage**, so localStorage stays the zero-setup default and a view is the opt-in SERVER side. After an apply there is one answer to "what is my column layout", not two stores disagreeing on the next visit.

Column capture is **opt-in per view**, because a shared view carrying one reader's chrome is wrong. And the drift half of this shipped for free: the column manager's `hydrate()` already filters stored keys against the live column set, so `applyViewColumns()` reuses that reconciliation rather than rewriting it.

A weakness this also relieves, worth naming: the localStorage key is a hash of the page path, the wire id AND THE COLUMN KEY SET, so adding a column silently orphans a reader's stored preferences today. A view is stable against that.

**D4 — the generalised named-configuration primitive, elected AGAINST the recommendation.**

The recommendation was to file the export-layouts consumer with a shared-plumbing verdict and let saved views be the spine, on the reasoning that the layer the consumer actually shares between its two consumers (one table, one model, one repository) is the layer Oriel does not own at all. **The maintainer elected the generalised primitive**, and it is built as a real split rather than a token wrapper:

- `BaseSavedConfiguration` owns the identity, the label, the two scope flags and the serialization spine, with the PAYLOAD abstract.
- `HasSavedConfigurations` (a cross-builder concern) owns the collection and its guards, the `{url, method}` endpoint pair, and the fail-closed authorization boundary. Nothing in it knows what is being configured.
- `HasSavedViews` (a table concern) owns everything table-shaped: the capture, the expansion and the drift contract, none of which would mean anything to an export layout.

The split sits exactly where the consumer's own `type` discriminator sits, which is the best available evidence that the line is in the right place. **The risk is recorded in the class rather than hidden: only ONE subclass ships, so this abstraction is validated by a single consumer.** The filing for the second is narrow and checkable, that a second consumer needs a payload and a host concern and nothing else.

Two corrections to the audit's saved-configurations need came out of the same read. The consumer's column-drift rule is a PORT rather than an invention (its column settings reader drops deleted columns with a comment naming the intent), and its export layouts instead REFUSE at save time through a column validator, so the consumer runs both drift policies on different halves, which is exactly the split D1 plus D2 elected independently. The audit's "keyed per area" also understates the real key, which spans account, period, user, form and type as well as area.

**D5 — session persistence stays rejected, with its reason UPGRADED, and a default view ships in its place.**

`SavedView::default()` applies on arrival when the request carries no table state of its own. That is the zero-ceremony arrival state, and it is a better answer than a session copy for a reason the parity row now states: it is addressable, shareable and visible, where a session copy is none of the three.

The row's reason changes from the URL-is-state principle to a consumer-grounded one, and the upgrade is not rhetorical. **The consumer that asked for this does not implement its automatic half as session state either**: the consumer's active-settings service keeps a session key pointing at a durable row. What stays refused is the AUTOMATIC WRITE ON EVERY STATE CHANGE, which is the actual invisible second source of truth, and which would reintroduce the multi-tab and back-button races ADR-0022 flagged by name.

**D6 — the demo, and two mutation seams.** Four seeded views on the members table, none decoration: one carrying column state so D3 is visible, one default so D5 is demonstrated, one owned by a DIFFERENT reader and shared as the positive control the authorization refusal needs, and one drifted on purpose so D2 has something real to report. Both mutation seams were named in advance and both ran.

## Found by execution rather than by design

**The containment was in the wrong place, and a test caught it.** Catching `InvalidRuleTree` inside the capture left the RENDER path untouched, so a view holding a rule tree for a removed constraint seeded the state and then 422'd the page from `serializeQuery()`. The guard belongs where the view's contribution is made. This is the whole reason D1's refinement is load bearing rather than cosmetic.

**A capture stores the RESOLVED state, which means a refused parameter does not vanish from a view, it records the fallback.** A view saved from a URL carrying `sort=-secret_salary` stores the table's declared default sort, not nothing. That is the faithful reading of "the view I saved", and it is now pinned rather than discovered twice.

**`role` is not `sortable()` on the playground's members table**, so a first draft of the seed had TWO accidentally drifted views where only one was meant to drift. The demo's "Admins only" view is a role FILTER now, which is what its name always promised.

**The accessibility gate earned its keep on an OPEN state.** A plain `<button>` inside `role="menu"` fails axe's `aria-required-children` at the CRITICAL level. The closed-state scan could never have seen it, and the delete control is a `DropdownMenuItem` because of it. This is the ADR-0009 amendment's reason restated: exercise the states a reader actually reaches.

**The visual pass found what every test had passed on.** The vendored `DropdownMenuContent` sizes itself to its trigger, so at the trigger's width the view labels rendered as "Te…" and "U…". Presence assertions were all green. The replacement is the painted relation a reader experiences: no label's `scrollWidth` exceeds its `clientWidth`, and the menu is wider than the trigger it no longer inherits from. This is the standing lesson of this project paid for again.

**Mutation B's kill surface is core's own pin, and that is worth saying.** The demo's authorization closure returns an explicit `false` for a signed-out reader, which is the careful form, so relaxing the literal-true rule to refuse only `false` does not open the demo at all. The discipline is core's boundary and core's parametrised test is where it is proven; a demo written in the careless form would have demonstrated the boundary at the cost of showing bad practice.

## Corrections to earlier records

**ADR-0037's stated reason for its encoding divergence was wrong when written, not decayed.** `HasQueryStringIdentifier`'s docblock said v5's "sort, search, and filter state never reach the URL at all". They do: `Resources/Pages/ListRecords.php:33-55` re-declares `reordering`, `filters`, `grouping`, `search`, `sort` and `tab` with `#[Url(as: ...)]`, and `ManageRelatedRecords.php:54-76` does the same. Both were present at v5.5.1 and v5.6.7 as well as v5.7.6. **The conclusion survives intact and the real reason is now recorded**: `getIdentifiedTableQueryStringPropertyNameFor()` has exactly ONE consumer in the whole monorepo, `CanPaginateRecords.php:91`, so v5 really does namespace only the page key, and the reason it never needed more is that only the one page-level component gets URL binding at all (a `RelationManager` gets none).

**`HasFilters`' own docblock overstated its uniformity.** It said a filter value that fails its whitelist is "ignored rather than thrown", and that is false for one filter type: the QueryBuilder filter throws `InvalidRuleTree`. Corrected in place.

## Consequences

The table node gains one additively-minimised prop. No fixture shipped before this record changes a byte; one fixture was added. The protocol schema needed no change, because `props` is an open object whose contract already says renderers must ignore unknown props.

An application adopting this writes a table, a model and two routes, and never parses a query string. The boundary hands it canonical parameters, so what it stores is whitelisted by construction and drift can only ever arise from a LATER schema change.

`Table::savedViews()` reads its list from whatever the application passes, so an application that forgets to scope the query by reader will serve one reader another's views. That is the same shape of responsibility as every other app-owned read in the playground, and the demo's `visibleTo()` scope is the recipe.

## Filed, not built

- **The named export layout** (M for the mapper alone), the second cluster-C consumer. Its blocker is not this plumbing: it sits behind the L-sized `ImportAction`/`ExportAction` row, whose execution the fifth election's rejection sweep correctly calls ordinary Laravel, while its column MAPPER is a Repeater plus a Select per row that Oriel can already express. What it needs from here is a `BaseSavedConfiguration` subclass carrying an ordered column list and a host concern; the identity, label, scope flags, endpoint pair and authorization boundary are already shared.
- **Renaming a view in place.** The picker offers save and delete; an edit is a third endpoint and a second use of the name affordance, and no consumer measurement asked for it yet (the consumer allows a rename, including of other readers' shared views, which is the behaviour its own authorization asymmetry produces rather than a feature to copy).
- **A shared view's own authorization vocabulary.** `shared()` is descriptive here and the application's closure decides who may write. The consumer's two write sites disagree with each other about that, which is an argument for keeping the decision in the application rather than for inventing a scope enum.

## References

- ADR-0011 D1/D3 (the URL dialect and the security boundary this inherits, and the record that deferred saved views by name), ADR-0022 (the ride-along a view rides, and the render-equals-resolution property), ADR-0025 D4 (the localStorage divergence D3 completes; see its amendment below), ADR-0031 D7 (the async whitelist opt-out that bounds D2), ADR-0037 T1 (the single state read the expansion hooks into, and the correction above), ADR-0051 D1/D4a (the field-keyed filter dialect and the elected breaking drift cost), ADR-0054 D2 (the one boundary that throws), ADR-0068 D1/D3 (the write lineage, the endpoint idiom and the literal-true authorization discipline this reuses unchanged), ADR-0009 (the accessibility gate that caught the menu-child defect), the security audit's L1 and M2.

## Amended by ADR-0145 (2026-10-19)

A saved view whose authorization closure refuses its delete is marked `undeletable` on the wire, and the picker draws no delete control for it.


## Amended by ADR-0157 (2026-11-26)

`tab`, a table's list tab, joins `SavedView::CAPTURED_PARAMETERS` and `HasSavedViews::STATE_PARAMETERS`, and the renderer's owned parameters. A capture stores the resolved active tab on a table with tabs, applying a view drops the reader's `tab` and restores the view's, and a stored key no longer declared reports drift under the family `tab`, whose label travels only on a table with tabs.

## Amended 2026-12-21: session persistence reopened and built

The rejection of an automatic session write is withdrawn. Three decisions of the maintainer settle the open questions.

The session remembers only the last explicit state, and the URL stays the only source the server reads. A fresh arrival on a bare URL gets one redirect to the same URL carrying the remembered state, so render and resolution still see one state and bulk actions, select all matching and export re-derive from the address the reader sees. A table's own bare state visit, marked by its renderer with an `X-Oriel-Table` header, means the reader cleared the state and the session forgets it. On a bare arrival the order is a view named in the URL, then the session, then a default saved view. A family the URL carries wins over the remembered one, and the page and the tab are never remembered.

A table built in a second request (a deferred or lazy table, a region, a relation manager) cannot redirect. It persists, restores silently inside its own request, and the restored query rides every call URL the table builds, so bulk actions and export act on the rows drawn. The table tells the renderer what it restored through a `restoredQuery` prop and the renderer replaces the address in place, so the next visit, which is built from the address, keeps the restored state. A relation manager's key includes the owner record because the key is the page path.

The member list of the original row was stale. v5's `persistFiltersInSession()`, `persistSearchInSession()`, `persistColumnSearchesInSession()`, `persistSortInSession()`, `persistGroupInSession()`, `persistRecordsPerPageInSession()`, `persistColumnsInSession()` and `persistInSession()` all exist. Oriel ships all but the column manager's, whose state already lives in the reader's browser. Every flag is off by default. A `records()` table refuses the flag at serialization, and a modal table select strips it from the shared table class instead, because the class is usually the list's own.

The row moves from `rejected` to `settled`. The divergences from v5 are the redirect where v5 restores silently, and that the page is not stored. The key is `oriel.tables.{sha1(page path)}.{table id}`, not v5's class keyed md5.

## Amended 2026-12-21 (second): only a first fetch restores

The silent restore of the first amendment fired on every partial reload that was not the table's own, so a poll or a reload of a table already drawn took state another tab had stored and rewrote the address under the reader. v5 reads the session only at mount. Two moments restore now: a non partial arrival (the redirect) and the first fetch of a table built in a second request.

The renderer says which request is a first fetch with `X-Oriel-Mount`, sent by Inertia's own deferred load, a visible region's observer, a region retry and a deferred node's follow-up. Its value is a bare `1` for a region or the keys of the deferred nodes asked for. The server restores into a table only when the header names its key and the table defers, or when the table sits in a deferred region. A header that names nothing, a mount for another table, or none at all restores nothing, so doubt fails safe. A partial reload that is neither the table's own visit nor a mount skips the session entirely: it reads nothing, writes nothing and forgets nothing.

A prefetch (`Purpose: prefetch`) is not a visit and is skipped whole. An explicit value that resolves to what an empty request resolves to is not stored.

## Amendment (2027-01-01): v5 remembers the page size by default

The amendment of 2026-12-21 says every flag is off by default without saying that v5 differs. `persistsRecordsPerPageInSession` is `true` in v5 (`packages/tables/src/Table/Concerns/CanPaginateRecords.php`, read on the 5.x branch at v5.12.7). Oriel keeps it off, because restoring costs a redirect on a bare arrival, and an author asks for it with `persistRecordsPerPageInSession()`. The parity row and the page for Filament users now say so.
