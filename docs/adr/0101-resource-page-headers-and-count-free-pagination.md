# ADR-0101: Resource page headers and count-free pagination, built

Date: 2026-09-24
Status: accepted. ADR-0100 D1 and D4 BUILT; the same-region poll sibling CONFIRMED and FIXED; the form-bound deferral server half PRICED at M and left DECIDE.

The first verdict-execution bundle after the position-8 doctrine sitting ([ADR-0100](0100-the-page-header-doctrine-sitting.md)). Two builds carried their verdicts in, so nothing here was re-decided: D1, the resource page header hooks with the Create action moving to the header, and D4, v5's Simple and Cursor pagination modes with the cursor on the URL. Two riders rode with them: the poll sibling ADR-0100 filed as reasoned and not confirmed, and a read-only pricing of the server half of deferral inside a form.

## Terms used in this record

- **The envelope**: the single Inertia prop that carries a page's whole tree (`src/Page.php`).
- **A region**: a named sibling prop a page declares through `regions()`, which reloads on its own (ADR-0039, ADR-0070).
- **A state visit**: the `router.get` a table makes when a reader sorts, searches, filters or pages it (`../oriel-vue3/src/composables/orielTableState.ts`, `navigate()`).
- **A poll tick**: the `router.reload` a region's polling widget makes on a timer (`../oriel-vue3/src/composables/orielPoll.ts`).
- **The refuter**: the adversarial review slice, instructed to refute rather than confirm.

## Method

Filament v5 was re-confirmed at current stable by tag listing and a fresh clone: `v5.8.4`, `168ecaeb46e4bf1d7afbd295c9b63136f7d0de37`, unmoved, so there is no tag window. Every v5 citation below was read at that clone. Three read-only slices ran (the late-field pricing, the pagination code map, and the refuter on D1's envelope moves) and one of the five permitted was left unspent. Every claim a verdict rests on was then re-run by hand, negatives beside a positive control.

The session started from 98 unpushed commits (44 core, 20 renderer, 34 playground) with no push authorization, so the exception applied: the start suites ran first (core 3703 passed; renderer 1783 passed, 1 skipped; playground non-browser 556 passed), and the playground browser suite ran whole in both modes before the first UI change (772 tests, 766 passed, 6 skipped, the axe verifier at 7 exceptions over 357 scans in each mode). Origin CI at the session start: core green at `6914608` (`650864b2` since the privacy rewrite), renderer green at `94d5f1a`, and the playground's `tests` workflow red at `b50a1d4` (2026-09-18), the failure ADR-0100 could not reproduce locally.

## Premises corrected before building

1. **The brief said "Create keeps the table toolbar". ADR-0100 records the opposite**, verbatim "Moves to the header", against the recommendation that it stay, and so did the sitting's own report. The build follows the record.
2. **The brief cited `Table/Concerns/CanPaginateRecords.php:107-121` for "v5 keys the cursor on the page name and draws Simple and Cursor identically".** Those lines are the per-page default derivation D2 ported. The cursor ground is `tables/src/Concerns/CanPaginateRecords.php:37-49` and the identical drawing is `support/resources/views/components/pagination/index.blade.php:16` (`$isSimple = ! $paginator instanceof LengthAwarePaginator`).
3. **The refuter's held residues P5 and P6 were recorded in no document** in any repository, only in the previous session's transcript, and were verified at the clone rather than carried.
4. **The late-field slice priced the server half at S-M, and that price missed an obligation** (below), so it was raised to M.
5. **This session's own first reading of Laravel's cursor resolver was false** and was caught by its own mutation check (member 2, below).

## Member 1: ADR-0100 D1, the resource page header hooks (BUILT)

**Ground, unmoved at v5.8.4.** The header markup (`panels/resources/views/components/header/index.blade.php:16-86`), its layout (`panels/resources/css/components/header.css:2`: a column below `sm`, a row from it), the members (`BasePage.php:31-33,75-91`; `Concerns/InteractsWithHeaderActions.php:55-73`; `Pages/Page.php:288-317,356-359,443-465`) and their visibility and return types all match what ADR-0100 recorded.

**Built as the verdict's shape.** `InteractsWithHeader` (`src/Resources/Pages/InteractsWithHeader.php`) carries `getHeading()`, `getSubheading()`, `$heading`, `$subheading`, `getHeaderActions()`, `getHeaderWidgets()`/`getHeaderWidgetsColumns()` and `getFooterWidgets()`/`getFooterWidgetsColumns()` on the four generic pages only, composed from shipped nodes: no node, no prop, no protocol change, no base Page member. `ListRecords` returns Create, `ViewRecord` returns Edit, `CreateRecord` and `EditRecord` return nothing. `InteractsWithRecord` gives the view and edit pages v5's `getRecord()`, which is how a header widget reaches the record.

**Three shape details, each measured rather than chosen.**

- The header degrades to what it holds: a bare `Heading` with no actions and no subheading, a `Stack` under a subheading, and the `Flex` only when there are actions. That kept the create and edit envelopes byte-identical, so the two positional core pins (`tests/ResourceReactiveRouteTest.php:117,149`) did not move.
- The actions sit in their own `Flex` with `grow(false)`. Every child of a `Flex` grows by default, and without it the title and the actions split the row in half.
- The actions sit level with the heading's top, where v5 centres them against a subheading. `Flex` has no per-breakpoint cross-axis alignment, and `verticalAlignment('center')` would also centre them in the phone column. Measured: about 20px higher than v5 beside a heading and subheading, about 4px beside a heading alone.

**P5 and P6, resolved.** P5 (placement needs `from('sm')` plus a nested Stack) is in the code above and pinned by browser geometry at 1280 and 390 (`tests/Browser/OrielResourceHeaderTest.php`). P6 held at the clone: v5's generators write `CreateAction` into List and Manage, `ViewAction`/`DeleteAction`/`ForceDeleteAction`/`RestoreAction` into Edit, and `EditAction` into View (`panels/src/Commands/FileGenerators/Resources/Pages/Resource*PageClassGenerator.php`). The defaults are the actions Oriel's pages already shipped, relocated, which is ADR-0100's own item 3; v5's base pages carry none; Oriel has no Manage page to mirror.

**BREAKING, re-priced before the first edit and matching what shipped.** Two playground demos splice `parent::content()` at position 0 (`ViewProject.php`, `EditProject.php`), and position 0 stays the header row, so neither broke. Moved: one fixture (`fixtures/pages/view-record.json`, which also reconciles ADR-0100 correction 8), two core assertions (`tests/ResourceTest.php`), one playground assertion (`tests/Feature/OrielProjectsTest.php`) and one demo toolbar restatement (`ProjectResource`). `Table::defaultToolbarActions()` lost its only caller and was deleted (ADR-0029 amendment of this date).

**The docs visual ADR-0100 owed.** The `docs/15-pages.md` recipe had never been rendered. Rendered verbatim on `/oriel-dashboard` and measured in both modes, it split the row in half and painted its button at 648 to 758 of a 144 to 1136 row, mid-page. The corrected recipe paints it flush at 1026 to 1136 with the subheading 8px under the heading, v5's `mt-2`, and a browser test now pins the recipe on the dashboard.

**Residues, priced.** A widget over the list table's filtered set reads `getTable()->filteredQuery($this->request())`, and that refuses on TWO kinds of table because the method also serves bulk actions: one declaring `checkIfRecordIsSelectableUsing()`, and one with `maxSelectableRecords()` whose matching set exceeds the cap (the refuter found the second). A read-only sibling that skips both selection guards is **S, filed**. v5's `getPageTableRecords()` needs no spelling: it exists because v5's widgets and page table are separate Livewire components, and here both are built in the same request (the Panel's page-table bridge stays refused under ADR-0052). A heading given as `Htmlable` still has no spelling outside the ADR-0077 hatch.

### The adversarial review of the envelope moves

The refuter returned **refuted**, with one blocker. Every finding was re-run by hand before acting.

- **F1 (blocker, confirmed by execution): `getRecord()` served a stale record.** It cached the record on the page, and Laravel keeps one controller instance per route (`Routing/Route.php` `getController()`), so every later request on that route in the same application got the first record: every feature test, and Pest's in-process browser server, where 4 of 10 record-navigation browser tests showed the previous record's form. Fixed red-first: the cache is a `WeakMap` keyed by the request. The resolver was renamed `resolveRouteRecord()`, because a protected `record()` would fatal against a subclass's own private one (F9).
- **F2: the docs named one `filteredQuery()` refusal where there are two** (the selection cap). Corrected.
- **F3: rows, map and records not updated.** This record and its companions.
- **F4 (confirmed): a hidden header widget or action left a bare grid or an empty action group, each a gap.** Fixed red-first: bands and the action group decide from their visible members, as v5's do.
- **F5: the renderer's fixture test never checked the part of the view-record fixture that moved.** It now pins the header row, the Edit control and the `grow(false)` item.
- **F6: dropped v5 behaviours were undocumented** (the header wraps from `sm` in v5 and not here; eager widgets where v5's are lazy). Documented as deliberate.
- **F7 (confirmed): two playground assertions went vacuous**, because the new "Active in view" stat satisfied a page-wide `assertSee('Active')`. Scoped to their cell and listbox.
- **F8: two core test names described ADR-0029 R5's retired suppression rule.** Renamed.
- **F9: new members can fatal an existing subclass** that declares one of their names with narrower visibility. Documented, and the one collision-prone name renamed.

The refuter's clean probes held on re-run: the blast radius matched the count above; wrapping the header in a `Flex` changed nothing in the reactive or deferred walks; every `getRecord()` path runs through `__invoke`; P5 and P6 as stated.

## Member 2: ADR-0100 D4, pagination modes (BUILT)

**Ground, unmoved at v5.8.4.** `PaginationMode` has three cases (`tables/src/Enums/PaginationMode.php`). Simple is `simplePaginate(pageName:)` and Cursor is `cursorPaginate(cursorName:)` on the same page name (`tables/src/Concerns/CanPaginateRecords.php:37-49`). The pager draws both identically: Previous only off the first page and Next only when `hasMorePages()`, no overview and no numbered items (`support/resources/views/components/pagination/index.blade.php:16,28-62,102-122`).

**Built as the verdict's shape.** `paginationMode(PaginationMode|Closure|null)` and `getPaginationMode()` under v5's names (`src/Schema/Components/Table/Concerns/CanPaginateRecords.php`), a string-backed `Oriel\Oriel\Schema\Enums\PaginationMode`. The cursor rides the table's own page key as an opaque token. The renderer draws Previous and Next with no summary and no numbered items for a pagination block with no last page (`../oriel-vue3/src/components/table/OrielTablePagination.vue`), and the default mode is byte-identical (no existing fixture moved).

**The clamp, red first.** Before it, a hand-edited cursor that decodes but names no order column threw `UnexpectedValueException: Unable to find parameter [mode_items.id] in pagination item.` from `Pagination/Cursor.php:49` (`tests/TablePaginationModeTest.php`, "starts a hand-edited cursor at the first page instead of throwing"). It now starts at the first page, as the page clamp floors a bad page number. An undecodable token already did, because Laravel's `Cursor::fromEncoded()` returns null.

**Five things the build found, each measured.**

1. **A cursor cannot order by anything but a plain column.** Probed before shipping: a relation-path sort orders by a correlated subquery, and `cursorPaginate()` failed on it with `array_flip(): Can only flip string and integer values`, so a reader clicking that header would get a 500. A cursor table is now refused at build time when a sortable column, a default sort or a group is a relation or JSON path, or an expression rather than a plain reference. Simple mode, which pages by offset, has no such limit.
2. **v5 counts anyway on a selectable table.** "Select all matching" is sized by the matching total, and v5 runs the count in exactly that case (`tables/src/Concerns/HasBulkActions.php:226-230`). So a selectable table in either mode carries `total` without `lastPage`, which is how the pager still knows it is not the numbered one, and a table with no selection keeps the saving.
3. **v5 leaves a simple page past the end empty, with no pager to leave it by.** Oriel starts it at the first page, the one page known to exist. Recorded as a divergence under "parity is the floor".
4. **Grouping and summaries under a cursor.** The page summary is not drawn, as v5 draws it only for a `Paginator` (`tables/resources/views/components/summary/index.blade.php:30`). The trailing group summary peeks at the next page by cursor as v5 does (`tables/src/Concerns/CanSummarizeRecords.php:46-58`), and Oriel's own continued-group marker (ADR-0058) reads the row before a cursor page the same way.
5. **Two more refusals, where v5 goes inert:** extreme links beside either mode (they need a last page), and a mode on a `records()` table (one request-blind page).

**The cursor is always passed as a string, and the first reason given for it was wrong.** The first reading was that a null hands resolution to Laravel's resolver, "which reads the UNSCOPED key". The mutation check falsified it: the resolver looks the namespaced cursor name up as a literal key and never finds `tasks[page]`, so passing null on every call reds the namespaced test (a namespaced cursor table could not leave its first page), and passing null in the clamp's fallback reds the clamp test (the resolver reads the same bad token back). The docblock was corrected.

**Interplay, checked by name.** ADR-0099: a deferred cursor table's first response carries no pagination, and its follow-up, sent from the same URL, reads the cursor back off the page key (`tests/PageDeferLoadingTest.php`, "carries a cursor through a deferred table's follow-up"). ADR-0069 D1: saved views never capture page, so a view applied deep in a cursor starts at the first page like any other state change, and nothing was built for it.

**Wire posture.** Additions only, pre-flagged and generated from the server's actual output: `fixtures/nodes/table-pagination-simple.json` and `fixtures/nodes/table-pagination-cursor.json`, with parity builders over a real in-memory query.

## Rider 1: the same-region poll sibling (CONFIRMED BY EXECUTION, FIXED)

ADR-0100 filed it as reasoned: a tick sent before a state visit in its own region lands after it and puts the older rows back. Inertia 3.6.1 applies an async response whenever the component and pathname match (`@inertiajs/core` `shouldSetPage()`), so nothing upstream would drop it. Executed on `/oriel-defer-loading`, whose feed region polls every 5s: the tick was held in the browser, the feed paged to page 2, the tick released, and the feed showed page 1's rows under a page-2 address bar (`tests/Browser/OrielDeferLoadingTest.php`, red at the row assertion). The state visit was a page change rather than a sort because the polled table has no sortable column; both run through the same `navigate()` with the same `only`.

Fixed with the existing rule rather than new machinery: `supersedeOrielPolls(only)` cancels the region's tick in flight and holds new ticks until the visit finishes, the rule `supersede(only)` already applies to a deferred follow-up (ADR-0099 delta 5). One unit test had encoded the defect as the guard: its comment held that a later response "replaces the earlier one wholesale", which is exactly how stale rows got back. It was rewritten to the corrected contract.

## Rider 2: the form-bound deferral server half (PRICED, M, still DECIDE)

The client half exists, re-verified: `OrielForm` registers late fields through `form.defaults(seeds)` in a deep watch on its node (`../oriel-vue3/src/components/OrielForm.vue:987-1029`). The server half was priced with a reflection probe, re-run by hand:

| Obligation | Where | Today | Size |
| --- | --- | --- | --- |
| Lift the refusal and register form-nested containers | `src/Schema/Components/Form.php:287`, `src/Page.php:305`, the `$insideForm` skip at `src/Page.php:315-318` | Refused, and skipped even if it were not | S |
| Pre-arrival submit | `form.submit()` at `../oriel-vue3/src/components/OrielForm.vue:1313` sends no `X-Oriel-Loaded` | A submit before the section arrives posts none of its fields while the rules walk still demands them, so a `required` one fails on a field the reader never saw | S |
| Serialize the fields in form context on the follow-up | `content()` rebuilds the whole form per request | Works unchanged (probe) | XS |
| Validation, savable set, unique names, reactive seed | `src/Schema/Components/Form/Concerns/CanBeValidated.php:344@3ec1a46c74`, `src/Schema/Components/Form/Concerns/CanSaveWithoutNavigating.php:244-289@3ec1a46c74`, `src/Schema/Components/Form.php:345@3ec1a46c74` | All ungated on withholding, so they already see a withheld container's fields (probe; the negative "no withheld gate" checked against the positive control `src/Schema/Concerns/CanDeferLoading.php:74@3ec1a46c74`) | XS |

**M for layout containers inside a page form.** The map's own falsifier resolves in the cheap direction: there is no incremental patch path at all, so a follow-up cannot skip the reactive seed or the validation walk. Outside the price: Wizard step, Repeater item and Builder block deferral, because none of those types carries `CanDeferLoading` today (a separate, unsized capability), and modal and filter schemas, which stay refused. The question stands for the checkpoint that takes it.

## Consequences

- Parity: `View page` partial to full, `Resource-page widgets` missing to full, `Pagination modes and extreme links` partial to full (2026-09-24). The gap goes 26 to 23 (10 missing, 13 partial). Three rows leave the gap map, and the truncation ceiling holds at 16 because no truncated cell was touched.
- Filed, not built: the read-only widget query sibling (S). Carried unchanged: `records(Closure)` (M), container `relationship()` (M-L), the modal reactive scope (M), and the form-bound deferral DECIDE, now priced at M.
- Rule 6 does not bind anything here. Header actions ride the existing action machinery; cursor and page navigation are GETs; the poll supersede cancels a GET.

## Verification

Recorded in the session report: the three repos' green bars, the browser suite whole in both modes with the axe verifier after each, and every mutation check with its served literals.

**Amendment (2026-11-27, ADR-0163).** Each widget in a band is drawn as the placeholder of its own deferred region unless `lazyLoaded(false)`.
