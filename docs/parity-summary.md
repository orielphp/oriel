# Oriel vs Filament v5: the short version

A one screen view of [the parity inventory](filament-parity.md), for a reader who wants the shape of Oriel's coverage without scanning 246 rows.

This page is a VIEW, never the record. `docs/filament-parity.md` stays the source of truth: it holds the per row Filament and Oriel cells, the dates, the corrections and the reasons. Every count here is derived from that file by `ParityParser`, and `tests/ParitySummaryTest.php` fails if any number on this page disagrees with the rows it summarises, or if a domain is added there and not here. That guard exists because this inventory has already produced three rotted summaries, each true when written and never re derived: a headline calling global search absent, one claiming every v5 field type had a counterpart, and one saying the layout domain was down to container queries alone. The security audit produced a fourth in its own remediation ladder. Every one of them was a hand-written summary line about counts, which is exactly what this page is.

Written 2026-08-18 against 242 rows (the hidden()/visible() column row was filed the same day, after this page was first written), and re-derived 2026-08-19 against 243 after the sixth election's opening corrections split the bundled `Livewire::make()`/`View::make()` row in two and moved client-side JS expressions from `missing` to `rejected`, then against 245 the same day when ADR-0068 added the non-navigating form save and its authorization boundary as two `oriel-only` rows, and against 246 on 2026-08-21 when ADR-0069 added saved views as one `oriel-only` row (the session-persistence row stayed `rejected` with its REASON replaced rather than its status, so it moves no count). Re-derived again on 2026-08-24: ADR-0070 shipped the lazy half of the widget lazy-loading row as deferred regions, which moves that row from `missing` to `partial` and adds no row, so the total is unchanged at 246. Re-derived again on 2026-08-27 after ADR-0071's small chrome sweep, which moved six rows and added none, so the total is unchanged at 246: table striping with per-row classes, `pushColumns()`, notification placement and global search chrome each reach `full`, and pagination modes with extreme links and record action placement each move from `missing` to `partial` with the half that shipped named in the row. Re-derived once more on 2026-08-27 after ADR-0072 closed the sixth election, and this time NOTHING moved: that bundle corrected twelve rows and documented seven of them without changing a single status, which is the honest outcome for a bundle whose work was documentation, since documenting that an application can do a thing itself is the REASON a row is `rejected` rather than a change to it. The one count change it set out to make turned out to be already made: the author-declared `hidden()`/`visible()` column row it proposed to file had been filed on 2026-08-18, and the proposal was caught before it shipped a duplicate. Re-derived once more on 2026-08-27, by the seventh election, and again NOTHING moved: that session's product was seven re-derived SIZES rather than any status change, and a size lives in the roadmap and in the ADRs rather than in a row's status. Three of the seven moved, all on Oriel's side, and none of the three touches what a row claims Filament does. **Re-derived once more on 2026-08-27, after the cheap-truth run built four of ADR-0071's six filed members, and this time three rows DID move: the total is unchanged at 246.** Disabling pagination wholesale reaches `full` from `missing`, record action placement reaches `full` from `partial`, and bulk selection and processing limits moves from `missing` to `partial` on one of its four members. Record reordering stays `partial` on its one remaining residue. **Tables: actions and selection reaches ZERO `missing` rows with this**, the second domain to do so after Notifications, and the caution below applies to it exactly as it applied there. The poll's terminal stop shipped in the same session and moved nothing, because the row it belongs to was already `full`. **Re-derived once more on 2026-08-28, after ADR-0071's completion amendment shipped the editable-column lifecycle hooks and CLOSED bundle 4, and ONE row moved: the total is unchanged at 246.** Editable-column lifecycle hooks reaches `full` from `missing`, the row the 2026-08-17 depth-coverage sweep filed after finding it had no row at all, so every count in this document had been reading it as coverage. It is the only status change, and it is the last member of ADR-0071's filed list, so bundle 4 closes with every member built or explicitly refused. **Re-derived once more on 2026-09-03, after ADR-0073 made a form's fields a rules source its FormRequest composes, and THREE rows moved: the total is unchanged at 246.** `required()` and `rules()`/`validationAttribute()` reach `full` from `rejected`, and `dehydrated()`/`dehydrateStateUsing()` reaches `partial` from `rejected` with `dehydrateStateUsing()` named as the half that stays refused, so the totals go 138 to 140 `full`, 27 to 28 `partial` and 28 to 25 `rejected`. It is the largest single-bundle drop in the `rejected` count this document has recorded, and it is a drop by RESOLUTION rather than by reversal: the FormRequest is still the only thing that enforces. Both sides of this move were measured with the parser before and after the edit rather than reasoned from the row statuses, as every count on this page is measured with `dev/ParityParser.php` rather than read off the prose. **Re-derived once more on 2026-09-03, after ADR-0074 drew the form level notice for an error the renderer can place on no field, and ONE row was ADDED: the total goes 246 to 247 and `oriel-only` 18 to 19, with every other count unchanged.** It is a new row rather than a status change because v5 has no counterpart to move: every error v5 draws is drawn inside a field wrapper and `$errors->all()`/`$errors->any()` return zero hits across its packages, so a v5 form refused on a key it does not render is refused silently. The row is the fourth `oriel-only` capability to arrive from Oriel keeping a contract it wrote down rather than from reading Filament's table of contents, and the second to arrive as a SAFETY NET for a promise another record made: ADR-0073's derived exclusion keeps the contract structurally, and an application's own `FormRequest` is still free to override it. Both sides of this move were measured with the parser before and after the edit. Filament claims for it are grounded at v5.7.8 (monorepo `filamentphp/filament`, `c75e0a9`), re-confirmed current stable on 2026-09-03 rather than assumed; earlier claims on this page remain grounded at v5.7.6 (`e220b31`). **Re-derived once more on 2026-09-04, after ADR-0075 shipped record-to-record navigation inside a filtered set, and ONE row was ADDED: the total goes 247 to 248 and `oriel-only` 19 to 20, with every other count unchanged.** It is a new row rather than a status change for the same reason the last one was, and the reason was verified rather than assumed: v5 has no counterpart to move, because its record pages cannot see their table's set at all — `EditRecord` and `ViewRecord` use only `InteractsWithRecord`, and only `ListRecords`/`ManageRelatedRecords` carry the table state. This row is the second consumer-sourced `oriel-only` capability in two sessions, and unlike the last it goes past BOTH references at once: past v5, which has nothing, and past the consumer, which shows no position and wraps at its edges. Both sides of this move were measured with the parser before and after the edit. Filament claims for it are grounded at v5.7.8 (`c75e0a9`), re-confirmed current stable on 2026-09-04 rather than inherited from the previous session's confirmation. **Re-derived once more on 2026-09-04, after ADR-0076 shipped the three leaf fields the consumer asks for and v5 has no word for, and THREE rows were ADDED: the total goes 248 to 251 and `oriel-only` 20 to 23, with every other count unchanged.** They are new rows rather than status changes for the reason the last two were, and the reason was measured rather than assumed: `packages/forms/src` at v5.7.8 (`c75e0a9`) contains no country or currency identifier at all by a word-boundary sweep on method AND property names, against a positive control finding `Select.php` and `TextInput.php` in the same scope, and v5's whole phone story is `TextInput::tel()`, which sets an input type and one permissive regex. This is the second consecutive bundle whose rows are consumer-sourced rather than read off Filament's table of contents, and the first whose rows were invisible to every count in this document because the inventory is v5's own vocabulary. One of the three, the country field, adds NO node type: it is a factory returning a configured `Select`, which is the first builder in this codebase to emit an existing node type. Both sides of this move were measured with the parser before and after the edit. **Re-derived once more on 2026-09-07, by the ninth election, and NOTHING moved: the total is unchanged at 251.** That session's product was a triage, a sequence and ten in-election verdicts rather than any status change, and four rows gained records without gaining or changing a status: the responsive-table-layout row now carries the finding that `stackedOnMobile()` is one of its three members, so a verdict on the member alone could never have moved this count; the global-search-result-actions row carries the resolution elected for it and the falsifier that resolution inherits; and the country and phone rows carry the four wire measurements that closed the overlapping-country-rows question at no action. Both sides were measured with `dev/ParityParser.php` as always, and the pre-edit and post-edit counts are identical. The one number this session moved lives nowhere in this document: the rejection re-examination's "21 of 26 revisitable" is **18 of 25** today, reconciled rather than restated (26 binned on 2026-08-18, plus two from the sixth election's 2026-08-19 corrections, minus three moved out by ADR-0073), and it is a fact about `parity-reexamination.md` rather than about any count here.

**Re-derived once more on 2026-09-07, after ADR-0077 closed the `View` trio permanently and filed the mechanism its closure points at, and ONE row was ADDED: the total goes 251 to 252 and `oriel-only` 23 to 24, with every other count unchanged.** The three trio rows keep `rejected` and move no count, which is the honest outcome for a bundle whose product is a REFUSAL: what changed is that their reason stops being a deferred sizing ("the belt design IS the work, and it is unsized") and becomes a closure, argued from a threat model and four measurements rather than from a size. The new row is `Application-owned node types`, and it is a new row rather than a status change for the reason the last four `oriel-only` rows used, verified at v5.7.8 (`c75e0a9`) rather than inherited: v5 has no name-to-class registration seam for the View family at all, so there is no counterpart to move. It is the fifth consecutive bundle whose rows are consumer-sourced rather than read off Filament's table of contents, and it was invisible to every count in this document for a sharper reason than the others: the capability EXISTS and SHIPS, and was countable only as the reason another row is `rejected`. That is the 2026-08-17 coverage sweep's blind spot in its purest form. Both sides of this move were measured with `dev/ParityParser.php` before and after the edit, and the dashboard's own summary line reports 252 inventory rows with `achievable` and `constrained` unchanged at 39 and 18.

_252 rows: 140 full, 28 partial, 35 missing, 25 rejected, 24 oriel-only._

## How to read the numbers

`full` and `oriel-only` are coverage (164 rows, 65%). `partial` and `missing` are pre 1.0 work, because the bar the maintainer holds for 1.0 is feature completeness against Filament v5 rather than a defensible subset. `rejected` is different in kind: 25 decisions NOT to build, each stating its reason in its own row, and they are not 1.0 debt.

A `rejected` row is a decision, not a wall. Which of those decisions are revisitable, and which rest on a seam that is genuinely Filament's rather than Oriel's, is the subject of [the rejection re-examination](parity-reexamination.md).

One caution the counts cannot carry: a domain reporting zero `missing` is a claim about its ROWS, never about its capabilities, because the inventory can only count what someone wrote down. The 2026-08-17 coverage sweep added 46 rows for capabilities that had no row at all.

## Schema / layout

_22 rows: 8 full, 4 partial, 5 missing, 3 rejected, 2 oriel-only._

**Whole.** The base component API (make, schema, visible/hidden, key), Grid, Fieldset, Flex, Tabs, the columnSpan/columnOrder/columnStart family, collapsible state with persistence, and named slots. Stack and Heading are Oriel's own.

**Gap.** Section and Wizard are `partial` on named members rather than on structure (Section lacks the header icon family, `compact()`/`secondary()`/`divided()`, `contained()`, `afterHeader()` and section scoped header/footer actions; Wizard lacks `submitAction()`, `cancelAction()` and `hiddenHeader()`). Absent outright: Callout, the Icon/Image/UnorderedList primes, a generic EmptyState prime, FusedGroup, and container level `relationship()`.

**Refused.** Three rows since the 2026-08-19 corrections, where there was one. Embedding a live Livewire component and embedding an arbitrary Blade view are now separate rows rather than one bundled refusal, because only the Livewire half rests on a seam Oriel lacks; the Blade half is refused on the sanitization doctrine and is now CLOSED PERMANENTLY (ADR-0077, 2026-09-07). This sentence carried the re-examination's S sizing until 2026-09-07, which ADR-0072 had falsified on 2026-08-27 and which the Tables/columns section below already recorded as falsified — one document making two incompatible claims about one size, invisible to `ParitySummaryTest` because it checks counts and not prose. Client-side JS expressions moved here from `missing`, since ADR-0059 and ADR-0060 had already taken that decision twice and the row was counting a settled refusal as unbuilt work.

## Tables: columns

_40 rows: 25 full, 4 partial, 7 missing, 2 rejected, 2 oriel-only._

**Whole.** The widest domain in the document. TextColumn decorations, IconColumn, ImageColumn, ColorColumn, editable columns (Toggle/Select/TextInput) with ported `rules()` and both lifecycle hooks, per cell `url()`/`action()`, summarizers over one filtered query, the five layout column classes, and the column manager.

**Gap.** The four `partial` rows are presentation twins and sources rather than holes (CheckboxColumn's capability is covered by ToggleColumn). Absent: `verticalAlignment()`, ColumnGroup, relationship aggregate columns, width/headerTooltip/wrapHeader/disabledClick, responsive layout, column manager sub levers, and an author-declared `hidden()`/`visible()` condition on a column (filed 2026-08-18; the reader's column manager is a different flag in v5 too). Striping with per row classes and `pushColumns()` left this list on 2026-08-27 (ADR-0071), and editable column lifecycle hooks left it on 2026-08-28 (the ADR-0071 completion), which is what closed bundle 4.

**Refused.** Narrowing search to visible columns (a row whose stated premise the 2026-08-18 re-examination falsified: v5's search consults the AUTHOR's `hidden()` and not the reader's toggle either, so the two already agree on that axis; the status was left for the election that reads these counts, and ADR-0072 settled it as `rejected` with the corrected reason on 2026-08-27), and `Layout\View`, whose S sizing ADR-0072 also falsified: the shipped `html` belt permits four alignment classes and no `style`, so passing an author's Blade through it would strip the markup it exists to carry.

## Tables: query (filters, sort, search, pagination)

_32 rows: 17 full, 4 partial, 5 missing, 2 rejected, 4 oriel-only._

**Whole.** All four of v5's filter families including the QueryBuilder, deferred by default Apply, filter forms in all nine placements, sort with composite defaults and expression ordering, global search, per column search with term splitting, and pagination.

**Gap.** Grouping, filter form layout, record reordering and pagination modes are `partial`; the last of those joined them on 2026-08-27 when ADR-0071 shipped extreme pagination links and left `paginationMode(Simple|Cursor)` for a later bundle. Disabling pagination wholesale left this list on 2026-08-27 (ADR-0071 amendment) and is now `full`. Absent: async and live loading, search chrome and persistence, filter chrome and indicators, filter query seams, and custom constraint authoring.

**Refused.** Grouping inside columns layout mode, and persisting filters, search, sort and page in the session. That second refusal's REASON changed on 2026-08-21 (ADR-0069 D5) while its status did not: the demand is now served by a named saved view, which resolves to a URL and can be marked the reader's default, so what stays refused is only the automatic write on every state change.

**Past Filament.** Saved views. v5 core has no named, reusable table configuration at all, and its session persistence never tells a reader when a persisted value has stopped applying; Oriel's drift contract does.

## Tables: actions and selection

_20 rows: 16 full, 1 partial, 0 missing, 2 rejected, 1 oriel-only._

**Whole.** Row, bulk and header actions, selection with per row predicates and select all matching, bulk form modals, bulk prefill carrying the selection, and submenus. Selection reconciliation after a bulk action goes past v5 rather than matching it.

**Gap.** ZERO `missing` rows since 2026-08-27, when the ADR-0071 amendment built the position enum that had left record action placement `partial` and shipped `maxSelectableRecords()`, the first of the bulk-selection row's four members. The one remaining `partial` is that bulk-selection row, on `selectGroupsOnly()`, `fetchSelectedRecords(false)` and `reportBulkProcessingFailure()`. The zero is a claim about this domain's ROWS and not about its capabilities, exactly as it is for Notifications.

**Refused.** Per record authorization and chunked processing, both of which v5 performs inside an action pipeline Oriel does not run.

## Actions and modals

_25 rows: 14 full, 1 partial, 7 missing, 2 rejected, 1 oriel-only._

**Whole.** The common path is near drop in. Closures become POST endpoints and prefill a GET round trip; slideOver, modal content as schema, extra footer actions, `Action::steps()`, the effects channel, and prefill in both its literal and fetching modes.

**Gap.** The single `partial` is the structural one, the modal form's stateless POST transport. Absent: ReplicateAction, the soft delete family, Import/Export, trigger chrome, the modal chrome tail, ActionGroup dropdown chrome, and `Actions::make()` as a schema node.

**Refused.** Action lifecycle hooks, and automatic success or failure notifications.

## Forms: fields

_46 rows: 23 full, 10 partial, 6 missing, 1 rejected, 6 oriel-only._

**Whole.** Sixteen field types, Select breadth (multiple, searchable, async over one options URL contract, relationship, create and edit option), one date and time storage contract, Repeater and Builder including relationship persistence and item identity, reactive state through a Precognition round trip, and, since 2026-09-03, validation composition: the fields declare rules and the application's FormRequest composes them. Plus the domain's first two `oriel-only` rows, added 2026-08-19: a form can commit without a page visit, and that write carries a per-record authorization check Filament has no counterpart for on this surface.

**Gap.** The ten `partial` rows are depth inside fields that already ship, which makes this the domain where the counts most understate the work remaining. Three documented v5 field types have no counterpart at all: ToggleButtons, Slider and CodeEditor. Also absent: MorphToSelect, ModalTableSelect, and `extraAttributes()` passthrough.

**Refused.** One row since 2026-09-03: `FileUpload::deleteUploadedFileUsing()`. Field level validation left this list when ADR-0073 shipped it: `required()`, `rules()` and `validationAttribute()` are `full`, and `dehydrated()` is `partial` with `dehydrateStateUsing()` the refused half. The app's FormRequest is still the only thing that enforces, composing what the fields declare and overriding it per key.

## Notifications

_13 rows: 9 full, 0 partial, 0 missing, 3 rejected, 1 oriel-only._

**Whole.** Flash and toast covering persistence, icons, a predictable id that updates its toast in place, interactive actions, close by id from PHP, database notifications over Laravel's own table with a documented reader, and where on screen the toasts sit. Zero `partial` rows, and since 2026-08-27 zero `missing` ones: ADR-0071 closed placement, which was the last row keeping this domain from complete.

**Gap.** None on the rows. The caution above the domains applies here as it does everywhere: this is a claim about what someone wrote down.

**Refused.** The app shell bell, actions replayed from a stored payload, and broadcast over websockets.

## Infolists / entries

_17 rows: 10 full, 0 partial, 2 missing, 1 rejected, 4 oriel-only._

**Whole.** Seven entry types built over display concerns SHARED with table columns rather than duplicated, an explicit record container that works on any Page, server side code highlighting, and the no leak wire property. Zero `partial` rows.

**Gap.** The `inlineLabel()` cascade, and extra content injection.

**Refused.** ViewEntry.

## Pages and panels

_25 rows: 8 full, 4 partial, 3 missing, 7 rejected, 3 oriel-only._

**Whole.** The Page primitive, Resources building List/Create/View/Edit from one class, RelationManagers with pivot data and the associate family, global search as a manifest plus a controller, widgets as two node types over composition, and per region partial reloads, which since 2026-08-24 can also be deferred off the first paint on either of two triggers. Global search chrome reached `full` on 2026-08-27 when ADR-0071 added the field's shortcut hint.

**Gap.** Resources, the view page and RelationManagers are `partial`, and widget lazy loading joined them there rather than being closed outright: its lazy half shipped as deferred regions and its chart chrome half (`collapsible()`, the chart empty state, and custom Chart.js plugin registration) did not. Absent: nested resources, resource page widgets, and soft delete resource support.

**Refused.** The largest refusal cluster in the document, seven rows: the Panel builder, navigation, the user menu and plugins, multi tenancy, framework owned authorization, global search result actions, and the Blade page escape hatch.

## API idioms (make / configureUsing / closures)

_12 rows: 10 full, 0 partial, 0 missing, 2 rejected, 0 oriel-only._

**Whole.** Fluent conventions ported closely, `$get` and `$set` included since ADR-0048. Zero `partial` and zero `missing` rows, the only domain with both.

**Refused.** `$livewire` component injection, and `mountUsing` with the before/after lifecycle hooks.

## Where the work is

By count, the pre 1.0 work concentrates in three places: **Forms: fields** (16 rows of depth plus three absent field types), **Tables: columns** (14 rows, almost all chrome and levers), and **Tables: query** (10 rows). **Pages and panels** looks comparable at 8 rows but reads differently, because 7 of its 24 rows are refusals rather than backlog.

Two domains are closed on their own rows: **API idioms** carries no `partial` and no `missing`, and **Notifications** and **Infolists** carry no `partial`.
