# ADR-0020: Filament table chrome alignment

Status: accepted

Date: 2026-07-17

## Context

The table grew its chrome across three records. ADR-0011 set the pagination bar (a per page selector and a pager), ADR-0012 A1 relaid the toolbar into a search input on the left and a right aligned group, and ADR-0019 placed the selection count, the clear control, and the bulk action buttons into that right group. Each record made a locally reasonable choice, but the three were never composed against a single reference, so the assembled table drifted from the layout a Filament user expects: the per page selector sat on the left of the footer with no record summary, the pager exposed First and Last jump buttons, search sat opposite the filters, and the selection affordances crowded the top right rather than announcing themselves above the rows.

This record aligns the whole table chrome to current stable Filament, verified live at v5, using the maintainer's own Filament application as the layout reference. It is deliberately cross cutting: it supersedes the pagination composition ADR-0011 left implicit, inverts the ADR-0012 A1 toolbar, and relocates the ADR-0019 selection cluster. Rather than fragment one coherent reshape across three dated amendments, it is recorded as a single new record that the four touched records point to, so the layout reads as one decision with one rationale.

Nothing on the mutation or state doctrine changes. The pagination state still lives in the URL (ADR-0011 D1), the selection is still the set of `_key` values that persists across pagination and clears on a search or filter change (ADR-0019 D2), and a bulk action still posts `{ records, mode }` as an Inertia visit (ADR-0019 D3). What changes is composition and one localization gap: this is a renderer and chrome record with an additive server side string surface, not a protocol change. The wire schema does not bump; the `translations` bag is an open object and gains keys additively (ADR-0014).

The decisions were locked at a maintainer checkpoint under the ADR-0016 protocol v3. Round 1 settled the scope (adopt the full Filament chrome, not just the footer), the pager style (numbered with previous and next, no First or Last jumps), the deferral of cross page select all, and the playground nav shape. Round 2 settled the wire posture (extend the additive fixture exception to cover the new pagination cluster and one bulk actions label) and this record as the home for the amendments. Where a verdict reversed a direction floated earlier in the session, the reversal is noted on the decision.

## Scope

The v1 surface is the composition of the table's pagination bar, toolbar, and selection affordances, plus the pagination control strings that ADR-0014 D6 left in English. Pagination gains a record summary and a centered per page selector and keeps a numbered pager. The toolbar inverts so search and the filter trigger sit at the trailing edge and the leading edge is the bulk actions home. The selection count and clear control move to a banner directly above the table header, and bulk actions collect behind one trigger. The pagination previous, next, and more pages strings become localizable, and a record summary template ships. Select all matching records across every page stays deferred (ADR-0019 D2). A dedicated column visibility control stays deferred (it does not exist yet); this record only reserves its Filament placement beside the filter trigger. Cross page select all wording and a real column selector are explicitly out.

## Decision

### D1: Pagination bar composition

The pagination bar carries three regions, matching Filament's footer left to right: a record summary on the leading edge, the per page selector centered, and the pager on the trailing edge. The summary reads `"Showing :first to :last of :total results"`, shipped as a wire template under `oriel::tables.pagination_summary` and interpolated on the client, following the ADR-0014 `remove_filter` and ADR-0019 D6 `:count` precedent: the server ships the template and the renderer fills the window it computes from the live page and per page, clamping the last index to the total so the final page never overreports. This supersedes the ADR-0011 composition, which placed the per page selector on the left and carried no summary.

The pager stays numbered. It renders a previous control, the numbered page links with an ellipsis where the run is long, and a next control, and it drops the First and Last jump buttons. Numbered pagination is the Filament default and the maintainer's reference, and it reverses an icon only, numberless direction floated earlier in the session (Round 1 verdict). Previous and next render icon only with a screen reader only accessible name (D5); the numbered links keep their visible digits.

### D2: Selection banner

The selection count and the clear control move out of the toolbar into a dedicated banner rendered directly above the table header, the count on the leading edge and the clear control on the trailing edge, and the banner appears only once a selection exists. This is Filament's placement, and it supersedes ADR-0019 D4, which put the count chip and the clear control into the ADR-0012 A1 right toolbar group. The count still reads the client interpolated `"{count} selected"` template (ADR-0019 D6, unchanged), now resolved inside the banner.

### D3: Bulk actions trigger

Bulk actions collect behind one trigger labelled from `oriel::tables.bulk_actions`, an ellipsis button pinned to the toolbar's leading edge that opens a menu of the bulk actions, surfacing only once a selection exists. This matches Filament, whose bulk actions live behind a single toolbar dropdown, and it amends ADR-0019 D4, which rendered a single bulk action as one button in the right group and several as an `action-group` there. Each menu item fires through the existing `useOrielAction` bulk path with the live selection keys, and a confirming item opens the hoisted ADR-0015 dialog with the `:count` interpolated description, so no execution or confirmation behavior changes, only the presentation and the placement. The `bulk-action` wire node (ADR-0019 D5) is unchanged.

### D4: Toolbar inversion

The toolbar inverts to the Filament arrangement. The leading edge is the bulk actions home (D3). The trailing group holds any always visible plain actions, then the search input, then the filter trigger, which becomes icon only: a funnel with its active filter count badge and its accessible name on `aria-label` and `title` rather than visible text. This supersedes ADR-0012 A1, which placed search on the leading edge and the filter trigger with its visible label in the trailing group. The Filament placement reserved for a future column visibility control is the trailing group beside the filter trigger; this record notes that home without building the control, which does not exist yet.

### D5: Pagination localization resolved

ADR-0014 D6 recorded five vendored pagination strings as a v1 localization limitation and reserved `oriel::tables.pagination_*` for a later record. This record ships them for the chrome that actually renders. `pagination_previous`, `pagination_next`, and `pagination_more` (the ellipsis announcement) are supplied to the vendored primitives as screen reader only slot content and translated names, without editing the vendored files (D7), and `pagination_summary` ships as the D1 record summary template. Because the D1 pager renders no First or Last jump buttons, `pagination_first` and `pagination_last` render nowhere, so they are not shipped and stay reserved under the same `pagination_*` pattern for a record that reintroduces those controls. The limitation is therefore resolved for all rendered pagination chrome, not partially waved away.

The pagination cluster and the record summary are emitted unconditionally in the `translations` bag, beside the per page label, because every table is paginated (ADR-0011 has no non paginated mode), so they are chrome a plain table always shows in the ADR-0014 D4 sense. The `bulk_actions` label rides the same `hasBulkAction()` gate as the rest of the selection chrome. No key pluralizes; the summary and the count are single templates, the same limitation ADR-0019 D6 recorded for the count.

### D6: Cross page select all stays deferred

Selecting all matching records across every page stays deferred to the server page abstraction, exactly as ADR-0019 D2 and D3 recorded, and the reserved `mode` envelope in the submission body is what keeps its arrival additive. Filament renders a "Select all N" and a "Deselect all" pair inside the same selection banner this record introduces, so the banner (D2) is built with room for that pair to land beside the count later without another layout change, the same forward reservation ADR-0012 A1 made for the bulk controls. v1 ships the count and the clear control only.

### D7: Wire posture and the vendored primitives

The string surface grows additively. `resources/lang/en/tables.php` gains `pagination_previous`, `pagination_next`, `pagination_more`, `pagination_summary`, and `bulk_actions`, and the seven table fixtures that enumerate a `translations` bag gain the same keys, in lockstep with the emitter, so the parity guard passes. No existing fixture value is modified and no fixture outside those seven changes, so the byte frozen fixtures stay byte identical and the parity, coverage, and schema guards fail then pass in the intended way. This is the additive fixture exception approved for the session, extended at the Round 2 checkpoint from the pagination cluster alone to also cover the `bulk_actions` label.

The numbered pager keeps the vendored reka-ui pagination primitives byte identical (ADR-0003). Icon only rendering and translated names come purely from call site slot content and a passed accessible name, which is API usage of the vendored slot surface, not an edit to the vendored files. The icon only filter trigger is the vendored button with a lucide funnel and a call site label. No vendored file changes.

## Consequences

A table now reads as a Filament user expects. The footer shows a record summary on the left, the per page selector in the middle, and a numbered previous and next pager on the right. The toolbar carries the bulk actions trigger on the left once a selection exists, and search and an icon only filter on the right. Selecting rows raises a banner directly above the table with the count and a clear control, and the bulk actions open from the single leading trigger. The pagination controls a screen reader announces are localized, so a non English locale no longer hears English previous, next, and more pages labels. The wire gains five owned strings and no new node type or prop, and the schema does not bump.

The reshape supersedes decisions in three records, so ADR-0011, ADR-0012, and ADR-0019 each carry a dated pointer to this record, and ADR-0014's pagination limitation is recorded as resolved for the rendered chrome. Cross page select all remains the notable gap, now with a banner built to host its control when the server page abstraction lands.

## Alternatives considered

An icon only, numberless pager (first, previous, next, last as icon buttons with no page numbers) was floated at the start of the session as the pagination direction. It was reversed at the checkpoint in favor of Filament's numbered pager with previous and next, on the maintainer's reference (D1), which also made the full `pagination_*` reservation partly moot: with no First or Last buttons, only previous, next, and the ellipsis render.

Landing only the pagination footer this session, and deferring the toolbar inversion and the selection banner to a follow up, was weighed as the smaller change. The maintainer elected the full Filament chrome in one pass so the table reaches a single coherent reference rather than a half migrated state (Round 1 verdict).

Recording the reshape as three dated amendments to ADR-0011, ADR-0012, and ADR-0019 was weighed against one new record. The amendments keep each decision's history local, but they fragment one cross cutting layout into three files with no single place that states the composition. A new superseding record was elected so the layout reads as one decision (Round 2 verdict).

## Rejected

- Building cross page select all now: it needs the deferred server page abstraction to resolve the selection against the filtered query, exactly as ADR-0019 D2 recorded, so the banner reserves its place instead.
- A generic `bulk_actions` chrome label avoided by reusing an author supplied group label: rejected because Filament's trigger reads "Bulk actions" as owned chrome regardless of which actions sit behind it, so the label is an owned string, resolved through the `oriel::` namespace like every other trigger label.
- Editing the vendored pagination primitives to inject translated labels directly: rejected on the ADR-0003 sourcing rule, since the slot surface already carries call site content and a passed accessible name, which is API usage rather than a vendored edit.
- A visible text filter trigger kept from ADR-0012 A1: rejected for the Filament icon only funnel with its count badge, with the label preserved as an accessible name so the icon only control stays reachable.

## Deferred to later records

- Select all matching records across every page and its "Select all N" and "Deselect all" banner controls, waiting on the server page abstraction, with the `mode` envelope and the banner layout reserved for it.
- A column visibility control, whose Filament home beside the filter trigger this record notes without building the control.
- Client side pluralization of the record summary and the selection count, both single templates, the same limitation ADR-0019 D6 recorded.
- Reintroducing First and Last jump pager controls, whose `pagination_first` and `pagination_last` strings stay reserved for the record that adds them.

## Amendment (2026-12-02, round 27, code review R3-10): no plain toolbar action while reordering

v5 draws no toolbar action while the table is reordering (`tables/resources/views/index.blade.php` guards its toolbar actions with `(! $isReordering)`). Oriel hid the bulk menu and the selection actions in the reorder mode but left the plain toolbar actions and their groups live, so a Create or Export button stayed clickable mid reorder. No ADR recorded the difference, so it is aligned as an accidental default: the renderer draws no plain toolbar action or toolbar group while the reorder mode is on, and they return when it ends. No wire member changes. BREAKING only for a reader who relied on pressing a toolbar action during a reorder.

## References

Filament v5 table chrome verified live against `filamentphp/filament` on the `5.x` line and against the maintainer's own Filament application as the layout reference: the footer's record summary, centered per page selector, and numbered previous and next pager; the selection banner above the table with the count and the select all and deselect all pair; the single leading bulk actions trigger; and the icon only filter and column controls on the trailing edge. Builds on and amends ADR-0011 (pagination composition and URL state), ADR-0012 A1 (the toolbar layout), ADR-0014 (the localization pipeline, the `remove_filter` template precedent, and the D6 pagination limitation now resolved for rendered chrome), and ADR-0019 (the selection model, the `bulk-action` node, and the count template), and rests on ADR-0002 (canonical form and tolerance), ADR-0003 (component sourcing keeping vendored files byte identical), ADR-0015 (confirm hoisting and `useOrielAction`), and ADR-0016 (the checkpoint protocol v3 and the renderer decomposition into internal child components).
