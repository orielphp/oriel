# ADR-0102: The custom data source and the modal's reactive scope, built

Date: 2026-09-24
Status: accepted. ADR-0100 D3 and D6 BUILT; the gap map's last DECIDE row (deferral inside a form) DECIDED and FILED.

The second verdict-execution bundle after the position-8 doctrine sitting ([ADR-0100](0100-the-page-header-doctrine-sitting.md)). One question opened it, the only DECIDE row the gap map still carried, and two builds carried their verdicts in, so neither was re-decided here: D3, v5's `records(Closure)`, and D6, the page's re-evaluation endpoint reaching an action's modal. Both verdicts' grounds were re-derived at the clone before building, and where the ground had moved the move is recorded beside the verdict rather than inherited.

## Terms used in this record

- **The gap map**: `docs/gap-to-one.md`, every inventory row still `missing` or `partial` before 1.0, binned and sized.
- **A withheld section**: a container marked `deferLoading()` whose content the server leaves out of the first response and fills on a follow-up request (ADR-0099).
- **The late-field seam**: a form's ability to post fields that arrive after the page first loads, in such a follow-up.
- **A closure table**: a table fed by `records()` given a closure rather than an array.
- **A reactive modal**: an action's modal whose schema reads state (a `live()` field, an `afterStateUpdated()` hook, or a closure asking for `$get` or `$set`).
- **The action scope prop**: `actionScope`, the optional page prop a reactive modal's re-evaluation is answered under.
- **The refuter**: the adversarial review slice, instructed to refute rather than confirm.

## Method

Filament v5 was re-confirmed at current stable by tag listing and a fresh clone: `v5.8.4`, `168ecaeb46e4bf1d7afbd295c9b63136f7d0de37`, unmoved, so there is no tag window. Every v5 citation below was read at that clone. Four of the five permitted slices ran: two read-only research slices, one per member, and two refuters, one per member. The harness restarted each research slice once after it stalled; the restarts are the same slices, not further ones. Every claim a decision rests on was re-run by hand, negatives beside a positive control, and one research claim was refuted in that pass (below).

The session started from 111 unpushed commits (50 core, 22 renderer, 39 playground) with no push authorization, so the exception applied: the start suites ran first (core 3737 passed; renderer 1794 passed, 1 skipped; playground non-browser 556 passed), and the playground browser suite ran whole in both modes before the first UI change (785 tests, 779 passed, 6 skipped, the axe verifier at 7 exceptions over 363 scans in each mode). Origin CI at the session start: core green at `6914608` (`650864b2` since the privacy rewrite), renderer green at `94d5f1a`, and the playground's `tests` workflow red at `b50a1d4` (2026-09-18), the failure ADR-0100 and ADR-0101 could not reproduce locally.

## The opener: deferral inside a form (map item 8)

**The question, as put.** Should a form gain the late-field seam? The renderer half already exists (`../oriel-vue3/src/components/OrielForm.vue:987-1029` registers a field that appears after setup through `form.defaults()`), and ADR-0101 priced the server half at M: S to lift the refusal and the `$insideForm` skip (`src/Page.php:316`), S for a submit sent before the section arrives (`form.submit()` at `OrielForm.vue:1016` posts none of its fields while the rules walk still demands them), XS for the rest.

**A conflict between the brief and the record, resolved for the record.** The brief said building the M "completes the Deferred-schema-loading partial row". The record says it does not: ADR-0101's rider 2 prices layout containers in a page form only, and Wizard-step, Repeater-item and Builder-block deferral sit outside it, since none of those types carries `CanDeferLoading`. The question was put with that stated.

**Demand.** The consumer's three `defer` hits are all dashboard-card shaped and none is form-bound (ADR-0095:18), so the demand for this half is zero, measured.

**Options put.** Build the M (recommended); build the M and price the rest, so the whole row can close; park on zero demand.

**VERDICT, verbatim: "Build M + price the rest"**, against the recommendation to build the M alone.

**FILED, not built**, as the brief required of a BUILD verdict in a session already carrying two M builds. Two items: the M for layout containers in a page form, including the pre-arrival submit, and a read-only pricing rider for Wizard-step, Repeater-item and Builder-block deferral, whose size is what closes or keeps the row. The map row leaves DECIDE for BUILD, and the gap map now has no DECIDE row at all.

## Member 1: ADR-0100 D3, the custom data source (BUILT)

**Ground, re-derived at v5.8.4.** The setter is `records(?Closure $dataSource)` (`tables/src/Table/Concerns/HasRecords.php:40-45`). The closure is evaluated with eight injections (`tables/src/Concerns/HasRecords.php:102-111`), the citation the brief gave as `:102-144`, which spans the injections and the post-processing after them (`:113-146`). It may return an array, a `Collection`, a `Paginator` or a `CursorPaginator`; v5 re-keys the rows (`:124-135`) and applies nothing else, so a plain array renders every row with no page cut (`tables/docs/09-custom-data.md:293-326`).

**The eight, dispositioned. All eight transfer**, resolved by the query path's own resolvers and bounded by its own ADR-0011 D3 clamps (`src/Schema/Components/Table.php`, `resolveDataSource()`):

| Argument | v5's source | Oriel |
| --- | --- | --- |
| `columnSearches` | `getTableColumnSearches()` | `resolveColumnSearches()`: declared, individually searchable columns only |
| `filters` | `$this->tableFilters`, every declared filter's form state | the applied filters only, each in the field-keyed shape its URL carries (`isActive`, `value`, `values`, a schema filter's own field names), as `wireValue()` writes it |
| `page` | `getPage($pageName)` | `resolvePage()`, floored at 1 and capped (review F1); the opaque cursor under `paginationMode(Cursor)` |
| `recordsPerPage` | `$tableRecordsPerPage` | `resolvePageOption()`, a declared option or `'all'`; `null` under `paginated(false)` |
| `search` | `getTableSearch()` | `resolveSearchTerm()`, trimmed, `null` when blank |
| `sort` | `[sortColumn, sortDirection]` | the same pair of the two below |
| `sortColumn` | `getTableSortColumn()`, `null` until a click | `resolveSort()`: the reader's sortable click, else the declared default |
| `sortDirection` | `getTableSortDirection()` | as `sortColumn` |

Three shapes differ, each on purpose and each recorded in the docs. The sort pair carries the declared default because the header draws the declared primary as the active column (ADR-0038 O2) and the rows must agree with it. `filters` carries the applied set in its URL shape, so a ticked checkbox filter reads `'1'` where v5's Livewire state holds `true`; `$filters['x']['isActive'] ?? false` reads both. And `page` is the cursor on a cursor table, which is how the table knows to read its page key as a token rather than floor it; v5 injects no cursor argument at all and leaves a records table's cursor to Livewire's own page property. v5's `recordsPerPage` is null on an unpaginated table while its own injection closure is typed `int|string` (`tables/src/Concerns/InteractsWithTable.php:177-179`), so a v5 closure asking for it there fails; Oriel passes `null`.

**What the closure returns decides the pager**, as v5's view reads the record set's runtime type: a `LengthAwarePaginator` draws the numbered pager, a simple `Paginator` draws Previous and Next, a `CursorPaginator` draws the cursor pager, and plain rows draw no pager at all (review F4). The three shapes are the ones the query path already emits, so no wire vocabulary moved. The query path's bounds hold: a page past the end asks the closure once more for the last page (numbered) or the first (simple), and a hand-edited cursor the closure's own `Cursor::parameter()` cannot read starts at the first page. A pager that does not match a declared mode, a `CursorPaginator` returned to a table reading its page key as a number, a page returned under `paginated(false)`, and extreme links beside a pager with no last page are each refused, because the reader could not use the result.

**Row keys** follow v5's rule, a row's own scalar key or its key in what the closure returned, so a `forPage()` slice keeps its place across pages, and a later row sharing a key replaces the earlier (review F7 and F8). v5's reserved name is `__key` (`support/src/ArrayRecord.php:7`); Oriel's has been `_key` since ADR-0017 D5, and the divergence is stated rather than aliased.

**The refusals, LOUD, at build time and before the closure runs.** v5 lets each go quiet, and not always the way ADR-0100 D3 recorded:

- **Grouping.** v5 does not disable it. It still draws a group header per run of equal keys (`tables/resources/views/index.blade.php:1089`, the run comparison at `:1391-1396`) over rows whose order it never asked the closure for, because the grouping order is applied only on the query path (`tables/src/Concerns/CanGroupRecords.php:69-82`). The closure receives no grouping state, so a reader's choice could never order its rows.
- **Summaries.** They resolve over a null query to no values (`tables/src/Concerns/CanSummarizeRecords.php:69-88`).
- **Reorder.** v5 has no guard, and a persist dies on `getQuery()->whereIn()` against a null query (`tables/src/Concerns/CanReorderRecords.php:52-57`): a fatal, not an inert control.
- **Select-all-matching.** v5 forces every records table to the current page (`tables/src/Table/Concerns/HasBulkActions.php:131-134`), even beside a `resolveSelectedRecordsUsing()` whose documented `$isTrackingDeselectedKeys` would serve it (`tables/docs/09-custom-data.md:429`). Oriel refuses a selectable closure table that does not declare `selectCurrentPageOnly()`.
- **The query-shaped declarations**: `searchUsing()`, a column's `searchable()` closure, a column's `sortUsing`, a relationship aggregate, `jsonPath()`, a `Filter` with `query()`, a `TernaryFilter` with `queries()`, a `QueryBuilder` filter, and a `defaultSort()` beyond one plain column. Each is author code or a relation that only ever runs against an Eloquent builder, and the closure never builds one. The other side of the same rule: a plain `Filter` with no `query()`, which a query table refuses, is legal on a closure table, because v5's custom-data filters are exactly that (`tables/docs/09-custom-data.md:194-287`). The registration guard now waits for the source to be known and runs again at serialization for a `filters()` call made before it.

**`resolveSelectedRecordsUsing()`**, under v5's name and v5's six injections (`tables/src/Concerns/HasBulkActions.php:241-260`), resolves a selection across pages; the table still applies the selectability predicate and the cap to what it returns. Without one, `selectedKeys()` resolves against the page the reader is on, re-running the closure with the request's state, which is v5's `only()`/`except()` rule and is documented as such. `matchingKeys()`, `orderedKeys()` and `recordNeighbours()` refuse on a closure table, and `filteredQuery()` answers null.

**Interplay, by name.** A withheld closure table runs no closure on the first response and runs it on the follow-up (ADR-0099); a `records()` array still refuses `deferLoading()`, since its rows exist before the page serializes. A declared `paginationMode()` is what tells the table how to read the page key, where v5 leaves the mode inert on a records table. An inline edit needs nothing new: the application's handler resolves the row from the same source for every table (ADR-0033 D2), and `validateEdit()` checks the value against the column, per-row options included. A saved view's state reaches the closure, because a closure table, unlike a `records()` array, reads the request.

**ADR-0038 O1 is amended narrowly, as filed**, and the amendment of this date there states it built.

## Member 2: ADR-0100 D6, the page's endpoint reaching action modals (BUILT)

**Ground, re-derived at v5.8.4.** The brief's citation, `actions/src/Concerns/HasSchema.php:45-47`, is the schema's own evaluation and does not show the binding. The binding is `getMountedActionSchema()` (`actions/src/Concerns/InteractsWithActions.php:774-803`): the modal's schema is a fresh schema on the page's Livewire component, its state at `mountedActions.{n}.data`, its model the mounted action's record. A table row action gets that record from the key its mount context carries (`:700-716`, `getTableRecord()` and then `record()`). Inside, a closure is injected `$get`, `$set`, `$record`, `$livewire`, `$model`, `$operation` and `$state` by name (`schemas/src/Components/Component.php:82-95`), and `$get` resolves within the modal's own schema tree before falling back to a raw read off the Livewire component (`schemas/src/Components/Utilities/Get.php:23-49`), which is the one path by which a v5 modal can read a page property, and it is Livewire-shaped.

**THE RECORD SCOPE DISSOLVED ON CONTACT, and the decision is stated rather than inherited.** ADR-0100 D6 priced the member on "a row action's modal re-evaluates against its record, so the request carries the action's address and the record key". The first half is false at HEAD: no Oriel form closure receives a record. The reactive bag is `$get`, `$set` and `$operation` (`src/Schema/Support/ReactiveContext.php`, `namedBag()`), and ADR-0017 D2 recorded that curated props are not record aware. A row action's modal schema is serialized once for the whole table, record-blind, and its per-row values arrive through prefill (ADR-0018 D3). So a row action's schema re-serializes from the page's content without resolving any record, which is the map's own falsifier for the M firing: in substance this member is S-M. The difference went to a transport the sitting's price did not see (below).

**Oriel's carrier, decided: the action's key, and no record.** A reactive modal needs a `key()`, and the request names the action by it. Carrying a record key too would inject a `$record` into the modal's closures that no page form's closures receive, and on a row action that record could not reach the modal's first paint, which the table serializes record-blind for every row; a closure typed on a model would meet the container's empty instance there. That capability is general to every form, not particular to modals, so it is FOUND AND FILED below rather than built into one surface.

**What a modal's reactive closure CAN see**: the modal's own posted state through `$get` (relative to the calling field's container, or absolute), the modal's own fields through `$set`, `afterStateUpdated()` for the field that changed, and `$operation`, which is null in a modal, a divergence: v5 sets a modal schema's operation to the mounted action names joined by dots (`actions/src/Concerns/InteractsWithActions.php:797-802`), and Oriel's operation vocabulary holds the three page operations only. On a resource's view or edit page it can also read the page's record through `$this->getRecord()` captured in the closure, since the modal's request goes to that page's own route and the page resolves its record per request (ADR-0101 F1).

**What it CANNOT see**: a `$record` injection (no Oriel form closure receives one); the page form's state, which is never posted with it and never handed to it; another open modal's state, including a parent's in a chain, where v5 reaches one only through its Livewire property fallback; the table's selection or its other rows; and anything in the modal's `modalContent()` or `modalContentFooter()` slots, which draw beside the form and are never posted.

**The transport.** The page wires its endpoint onto every keyed action whose modal reads state, in its content, in its regions and inside a table's row, toolbar, header and empty-state actions (`src/Page.php`, `prepareReactiveForms()` and `reactiveModalActions()`). The modal's re-evaluation posts `_oriel_reactive` with the modal's `state`, the `updated` path, `action` (`Page::REACTIVE_ACTION_KEY`), the key, and `region` (`Page::REACTIVE_REGION_KEY`) when the action was opened from one, to the page's `_oriel/reactive` twin, and asks Inertia for the action scope prop alone. That prop is optional (`Inertia::optional()`), so it is absent from every ordinary response and its closure never runs, and it is a sibling of the envelope, so answering it builds the named scope's components and serializes the one action, never the envelope (`actionScope()`). A page form is never handed a modal's state, and a modal is never handed a page form's. The address is the scope plus the key: a key need only be unique within the page's content or within one region, as a deferred node's is, and the renderer stamps each opened modal with the region its opener sat in (`../oriel-vue3/src/composables/orielModals.ts`). Every resource page carries a twin (`src/Resources/Resource.php`), because the list's row actions and the view page's header actions are exactly where modals live.

**Why that scope, and not the envelope.** Asking for the envelope would rebuild every page form with none of its own state. Under `modalClickThrough()` (ADR-0083) the reader can see and use the page behind the modal, so a page form whose own state had revealed a branch would lose it the moment the modal reacted. The reverse direction holds too: a page form's re-evaluation rebuilds the envelope, and the open modal keeps the node it opened with, updated only by its own answers. Both directions are pinned in the browser (`tests/Browser/OrielReactiveModalTest.php`, "keeps each side's round trip out of the other under a click-through modal").

**One engine, and an action is its boundary.** The modal's fields are evaluated by the same pass a page form runs: the action lends them to a `Form` that runs it and is never serialized (`src/Schema/Concerns/CanReevaluateModal.php`, `Form::evaluateReactiveScope()`). The seed, the fill, the hook for the changed field and the written paths are ADR-0048 and ADR-0065's, unchanged. An action is the boundary of every reactive walk (`reactiveComponents()` answers the action alone), so neither a surrounding page form's pass nor an outer modal's reaches the fields of an action nested inside it; each action marks or wires its own.

**The renderer.** `OrielModal` hands the action's endpoint, key and region to the form it already synthesizes. An answer replaces the modal's fields and written values and nothing else: the node's own props stay, because a row action's url was filled with its row's key before the modal opened and the page answers with the table's template, `{key}` and all. A modal that opens holding values it did not render with, a fetched or a literal prefill, re-evaluates once as it mounts, so its conditions read those values rather than the literal defaults its first paint was built from, and it does the same after a reset for the next entry, which first drops the fields the previous entry revealed. A debounced re-evaluation still pending when the form closes or its submit starts is dropped.

**Only an action the reader can see answers.** The action and every component it sits inside are asked for their visibility, as a render would ask them; naming a hidden action's key is otherwise a way to read a schema the page would never have drawn. Visibility is asked only of the one action a request names, not during wiring, for the reason `prepareDeferredNodes()` records: a condition inside a form may read state that does not exist yet.

**The refusals, by name.** A reactive modal action with no key; two sharing a key in one scope, or across the content and a region; a reactive modal action inside a form, which the page could not rebuild with its surroundings' state; a live field in a modal opened by a server effect, whose action is not on the page, unchanged; and a live field in a content slot.

**Interplay, by name.** ADR-0068: the modal's submit sends the form's own body and nothing of the round trip, pinned in the renderer, in the browser and in the live check below. ADR-0083: above. ADR-0074: the orphan notice arrives through the modal's `OrielForm` as it always has, in the renderer's fallback wording, because an action node carries no `translations` bag; that was true before this record and is unchanged by it.

**Wire posture.** Additive: the `reactive` prop on a wired action node, `reactiveWrites` on an answer that ran a hook, and one fixture, `fixtures/nodes/action-modal-reactive.json`, generated from the builder's own output. No existing fixture moved.

**Rule 6, live.** The re-evaluation is a CSRF-bearing POST, and both Pest layers run inside Laravel's testing exemption, so it was clicked on `https://oriel-playground.test/oriel-reactive` against the real middleware: the estimate modal's re-evaluation, its submit, the refund modal's re-evaluation and its submit to `/oriel-reactive/refund/A-1002` each returned 200 with the `X-XSRF-TOKEN` header sent, the re-evaluation carrying the partial `actionScope` and the submit carrying no `_oriel_reactive` and no `action` key. Both routes change nothing, so nothing needed restoring.

## The adversarial review

Two refuters ran, one per member, each instructed to refute and to confirm every behavioural claim with a probe it then deleted. Both returned **survives with findings**, and every finding below was re-run by hand, red first, before it was fixed. The fixes are committed separately from the builds they correct.

**Member 1.**

- **F1 (major, older than this record): an address-bar page past `PHP_INT_MAX` answered with a 500 on every paginated table**, query or closure: the cast saturated and the offset a paginator computed from it overflowed into a float. The page is now capped at a billion before any paginator sees it, and the last-page clamp brings it down to a page that exists. Pinned for the numbered and simple query pagers and for the closure.
- **F2: the cursor clamp swallowed every `UnexpectedValueException` the closure threw**, so an API failing on page two read as a silent first page. Only Laravel's own cursor failure is caught now.
- **F3: the refusals held on the page but not in a handler**: `selectedKeys()` on a refused table ran the closure and answered, including a crafted all-mode envelope on a table that never offered select-all. A handler is held to the same refusals, before the closure runs.
- **F4: plain rows drew a pager block**, "Showing 1 to 5 of 12" above twelve rows beside a page-size select that did nothing. v5 draws a pager only for a paginator (`tables/resources/views/index.blade.php:153`), and a closure's plain rows now draw none. The `records()` array path carries the same block and is filed rather than changed, because its fixtures pin it.
- **F5 and F6: `resolveSelectedRecordsUsing()` returns were checked under the records() closure's name and pager wording, and the callback did nothing, in silence, on a source that never calls it.** Both are refused under its own name now.
- **F7 and F8: duplicate `_key` rows were drawn twice under one key, and a non-scalar `_key` keyed the render and the selection differently.** One keying rule serves both: a row's own scalar `_key`, otherwise its key in what the closure returned, a later duplicate replacing the earlier as v5's `mapWithKeys` does.
- **F9: a bulk handler ran the closure once per resolver call.** It runs once per request, cached against the request rather than the table, for the reason ADR-0101 F1 records.
- **F10 and F11** named three tests that pin behaviour older than the change they sit beside, and two documentation gaps (an async select filter's value arrives unchecked; an `'all'` option needs `int|string`). The tests stand as interplay pins, a page-scoped selection test was added, and both documentation gaps are closed.

**Member 2.**

- **F1 (major): a resource's list and view pages had no re-evaluation twin**, so a reactive row action or view header action was wired to an endpoint nothing answered and the page refused to render, while this record claimed the record-page reach. Every resource page carries a twin now.
- **F2 (major): a live field in an action nested inside a wired modal's schema shipped as a flag nothing answered**, because the modal's pass pushed its context onto the nested action's fields. The same species is older than this record: a page form's pass reached an action inside the form. An action is the boundary of the reactive walk now, and both cases refuse again.
- **F3 and F4: a key shared by the content and a region rendered and then failed as the reader typed, and every region factory, deferred ones included, ran on every modal keystroke**, both because the request named an action but not where it sat. The request names its region, only that scope is built, and a key is unique per scope.
- **F5: after "create another", the previous entry's revealed fields survived the reset.** A reset drops them and re-evaluates where prefilled values need it.
- **F6: a debounced re-evaluation fired after the modal closed, or interrupted its own submit's visit.** Pending timers are cleared on submit and on unmount; page forms shared the missing clear and are fixed by the same change.
- **F7: the renderer test for written values never exercised `reactiveWrites`**, because the field it checked was newly revealed. A test over a field already drawn now pins that path.
- **F8 and F9: the `$operation` claim hid a divergence, and the record-page claim held for edit only.** Both corrected above.

The refuters' clean probes held on re-run: one closure run per render and none for a withheld table or another region's partial; namespaced state reaching the closure; the visibility gate across hidden tabs, groups and sections; wizard, bulk and nested-footer modals re-evaluating; the envelope never built on a scope request; and every v5 citation above.

**Found in final verification, after the review.** The payload constants were first named `Page::REACTIVE_ACTION` and `Page::REACTIVE_REGION`, PUBLIC constants on a base class applications extend, and the playground's own `OrielDeferredPage` already declares a private `REACTIVE_REGION`: PHP refuses the narrower redeclaration with a fatal, so that page could not load. No core test declares such a subclass; the playground's non-browser suite did. They are `REACTIVE_ACTION_KEY` and `REACTIVE_REGION_KEY` now, and the hazard is the one ADR-0101 F9 named for methods, arriving through a constant.

## Found and filed

- **The `records()` array's pager block over rows it already holds (XS)**, the half of review finding F4 this record did not change: the block paints a row range the rows contradict once they outnumber the chosen page size.
- **Record-aware schema closures.** v5 injects `$record` into every schema closure (`schemas/src/Components/Component.php:82-95`), so a field on an edit page or in a row modal can read the record it belongs to. No Oriel form closure receives one. The page-form half is S (the page's own record into the form's reactive bag); the row-modal half is M, because the table serializes a row action's modal record-blind for every row, so the record could only reach its closures from the first re-evaluation on, and an open-time re-evaluation would be owed to make the first paint agree.

## Premises corrected

1. **The brief said building the late-field M completes the row.** ADR-0101 prices only layouts in a page form (above).
2. **The brief cited `HasRecords.php:102-144` for the eight arguments**: the injections are `:102-111` and the rest is post-processing.
3. **ADR-0100 D3 said v5 silently disables grouping.** It draws the headers anyway, over an order it never gave the closure. It also said reorder "has no guard at all"; that is true, and it means a fatal on persist rather than an inert control.
4. **The `Data source` row said v5 "expects a `LengthAwarePaginator` back".** v5 accepts four shapes and paginates none of them itself.
5. **ADR-0100 D6's record scope**: dissolved (above). The brief's v5 citation for the binding, `HasSchema.php:45-47`, is the schema's evaluation; the binding is `InteractsWithActions.php:774-803`.
6. **The member 2 research slice reported the brief's `modalClickThrough()` attribution to ADR-0083 as false.** It is true: ADR-0083 shipped it (`0083-the-decide-sitting.md:75-85`), and the slice's correction is recorded here as refuted.
7. **This record's own first draft claimed a record page's modal could read its record, and that regions were searched only when the content held no answer.** The first held on the edit page only and the second was never true of the code; the refuter caught both, and both are corrected above.

## Consequences

- Parity: `Data source (query vs static records)` partial to full and `Inline form fields inside the modal` partial to full (2026-09-24).
- The gap map loses those two rows and its last DECIDE; `Deferred schema loading (per-container)` is BUILD.
- Filed: the late-field M and the Wizard/Repeater/Builder deferral pricing rider (the opener's verdict), and record-aware schema closures.

## Verification

Recorded in the session report: the three repos' green bars, the browser suite whole in both modes with the axe verifier after each, and every mutation check with its served literals.

## Amended by ADR-0145 (2026-10-19)

The refusal at :66 is lifted: a closure source implies `selectCurrentPageOnly()`, which now rides the wire for such a table.
