# ADR-0051: Filter forms, filter placement, and the search tail

Date: 2026-07-31

Status: Accepted

## Context

Item 4 of the third parity election (`docs/adr/README.md`) was part shipped on 2026-07-29 as ADR-0045, which closed author-supplied ordering. What it left behind was the rest of the table query tail: filter form layout, schema and placement, individual per-column search, and table-level extra search targets. This record closes them, and with them item 4 and the last elected execution work on that board.

It composes with more shipped machinery than it adds. ADR-0030 set the filter vocabulary, the deferred-by-default Apply and the explicit-clear dialect. ADR-0011 D1 and the ADR-0037 amendment set the query-string dialect and its opt-in namespacing. ADR-0038 made every applier RETURN its builder instead of mutating by reference. ADR-0022 made a select-all resolution ride the same query string a render reads. ADR-0028 and ADR-0032 built the layout vocabulary a filter form should reuse rather than fork. ADR-0044 built the header region the always-visible placements sit beside.

Two of those compositions carried a real risk. The filter form is where ADR-0030's BREAKING deferred-Apply election lives, and per-column search is a new query-string family that the ADR-0022 ride-along has to carry without being told about it.

## Filament v5.7.5 verified

Verified live against a tag-clone of `v5.7.5` at `0a93995`, confirmed as the current stable release from packagist. Every claim below was read from source in this session rather than inherited from an earlier record, per the research-decays doctrine. Paths are relative to the clone root.

**Filter forms.**

- A filter's schema accepts ANY `Filament\Schemas\Components\Component`, layout components included, not only fields. `HasSchema::schema()` (the deprecated `form()` forwards to it) types its argument as `array<Component | Action | ActionGroup>` and `getSchemaComponents()` returns that array verbatim, filtering nothing: `packages/tables/src/Filters/Concerns/HasSchema.php:22-29, 53-80`.
- Multi-field filter state is FIELD-KEYED under the filter's name, because each filter is wrapped as a `Group` whose state path IS the filter name: `Group::make()->schema($filter->getSchemaComponents())->statePath($filterName)`, at `packages/tables/src/Table/Concerns/HasFilters.php:206-221`.
- `Filter::query()` receives that field-keyed array as `data` AND `state`, the same array under both names, alongside `query`: `packages/tables/src/Filters/Concerns/InteractsWithTableQuery.php:19-40`.
- A filter's application is gated on `$data['isActive'] ?? true`, so a filter carrying a custom schema (which supplies no `isActive`) has its closure run on EVERY request, blank state included. The guarding is the author's job, which is what the v5 docs' own date-range idiom does. Same lines, `:19-40`.
- Filter-level `default()` is ORPHANED once a custom schema is supplied. `getSchemaComponents()` only consults `getFormField()` when no schema was set (`HasSchema.php:53-61`), and `default()` is read only inside those `getFormField()` implementations (`packages/tables/src/Filters/Filter.php:58-60`, `packages/tables/src/Filters/SelectFilter.php:362-364`). Nothing warns.
- Field names per class are not uniform: `isActive` for the base `Filter`, `value` for a ternary or single select, `values` (an array) for a `multiple()` select. `SelectFilter::apply(Builder $query, array $data = [])` reads exactly those keys at `packages/tables/src/Filters/SelectFilter.php:165`.
- Indicators are `Filament\Tables\Filters\Indicator` objects carrying `label`, `isRemovable` (default true), `removeField` and a colour; `getIndicators()` evaluates `indicateUsing` with `data`/`state` and wraps a plain string (`packages/tables/src/Filters/Concerns/HasIndicators.php:33-61`). Removal is rewritten into a `removeTableFilter(...)` click handler at `packages/tables/src/Table/Concerns/HasFilterIndicators.php:30-35`.
- There are THREE different reset semantics on one form, which is worth naming because it is a defect surface rather than a feature: the indicator X resets one filter (or one field) to `getResetState()`; "remove all" loops that same path over every filter and also clears the global and column searches; and the "Reset" link calls `$this->getTableFiltersForm()->fill()`, refilling every field to its own schema DEFAULT, which is a different answer than `getResetState()` gives. `packages/tables/src/Concerns/HasFilters.php:85-160`.

**Placement.**

- `FiltersLayout` declares TEN cases: `AboveContent`, `AboveContentCollapsible`, `BelowContent`, `BeforeContent`, `AfterContent`, `BeforeContentCollapsible`, `AfterContentCollapsible`, `Dropdown`, `Modal`, `Hidden` (`packages/tables/src/Enums/FiltersLayout.php:7-25`). The default is `Dropdown` (`packages/tables/src/Table/Concerns/HasFilters.php:329-332`).
- `Hidden` is INERT. A repo-wide grep for `FiltersLayout::Hidden` returns nothing outside the enum's own declaration, and the view computes its layout flags without it (`packages/tables/resources/views/index.blade.php:110-116`). A table configured with it renders no filter UI anywhere and no error either.
- Where each live case renders, from the view: `Dropdown` and `Modal` in the header toolbar behind the trigger (`index.blade.php:552-626`); `AboveContent` inline in the header block after the heading and header actions, before the toolbar (`:314-341`); `BelowContent` inside the content container after the pagination (`:2568-2576`); `BeforeContent` as a width-bounded sibling block before the table (`:241-262`); `AfterContent` as a sibling block after the whole container (`:2579-2600`). The three `*Collapsible` variants add their own inline toggle badge rather than a toolbar trigger.
- `filtersFormColumns()` defaults to `['sm' => 2, 'lg' => 3, 'xl' => 4, '2xl' => 5]` for `AboveContent`, `AboveContentCollapsible` and `BelowContent`, and to `1` for every other layout (`HasFilters.php:301-312`).
- `filtersFormWidth()` derives from the column count when unset and is read by the view for `Dropdown`, `Modal`, `BeforeContent` and `AfterContent` ONLY. The `AboveContent`, `AboveContentCollapsible` and `BelowContent` blocks never reference it, so it is a silent no-op for exactly the three layouts whose default column count makes it look most relevant (`HasFilters.php:319-327`; the blade blocks at `:314-341` and `:2568-2576`).
- `filtersFormMaxHeight()` is read at `index.blade.php:607` only, so it is inert for every layout except `Dropdown`, `Modal` included.
- `filtersTriggerAction()` is never rendered for `BelowContent`: that block reads no trigger (`:2568-2576`).
- Deferred Apply is the default (`hasDeferredFilters = true`, `HasFilters.php:44`). When deferred the form binds to `tableDeferredFilters`; when live it binds to `tableFilters` with `->live()` (`packages/tables/src/Concerns/HasFilters.php:38-51`). In an always-visible placement the pending-versus-applied distinction is real but has no dedicated affordance: the indicators, the badge count and the query all read the APPLIED state while the fields show the pending one, and the Apply button's presence is the only thing marking the difference (`packages/tables/resources/views/components/filters.blade.php:41-46`).

**Search.**

- `Column::searchable(bool|array|string|Closure $condition = true, ?Closure $query = null, bool $isIndividual = false, bool $isGlobal = true)`: `packages/tables/src/Columns/Concerns/CanBeSearchable.php:31-36`. An array or string sets the search TARGETS instead of the column's own name (`:37-46`).
- Individual per-column inputs render in their OWN `<tr>` inside `<tbody>`, one `<td>` per column, NOT inside the header cell. The header `<th>` and its sort control are untouched (`packages/tables/resources/views/index.blade.php:1945-1995`). The row renders even with zero records, so a search that matches nothing keeps its inputs (`:1932`).
- Composition, from the query code (`packages/tables/src/Concerns/CanSearchRecords.php:67-202`): each individual column search is its own top-level `where(...)` group, so individual searches AND each other AND the global term. Within one group the targets OR. `applySearchToTableQuery` applies the column searches and then the global term to the same builder, which is what makes it an AND.
- `shouldSplitSearchTerms` defaults TRUE (`packages/tables/src/Table/Concerns/CanSearchRecords.php:34`), so a multi-word term is split into words (`extractTableSearchWords`, `Concerns/CanSearchRecords.php:130-138`) and each word becomes its own AND group with the OR across targets inside it.
- `isGlobal: false` drops a column from the global pass only; it stays individually searchable (`Concerns/CanSearchRecords.php:159-161` versus `:91-95`, with the predicates at `CanBeSearchable.php:79-87`).
- Two independent visibility gates: the global input shows when any column is globally searchable OR an extra target exists (`Table/Concerns/CanSearchRecords.php:76-95`); the per-column row shows when any non-hidden column is individually searchable (`:97-112`). A column that is individual-only therefore conjures no global input.
- Table-level extra search targets DO exist: `$table->searchable(bool|array $condition = true)` stores attribute names or closures (`Table/Concerns/CanSearchRecords.php:55-68`) applied by `applyExtraSearchConstraints()` inside the same OR group the columns use, resolving a dot path as a relationship when the leading segments are real relations and as a JSON path otherwise (`:180-268`). `searchUsing(Closure)` replaces the entire global pass (`:282-300`, called from `Concerns/CanSearchRecords.php:148-152`).
- Both the global and the individual inputs are wired from ONE table-level debounce, defaulting to `500ms`, through the same blade component (`packages/tables/resources/views/components/search-field.blade.php:13`; default at `Table/Concerns/CanSearchRecords.php:155-158`; both call sites at `index.blade.php:542-543` and `:1977-1978`). There is no per-column debounce and no `deferColumnSearch()` — grepped for, not found.
- `searchPlaceholder()` is passed to the global field only (`index.blade.php:538, 544`); the per-column inputs always fall back to the generic placeholder.
- Every search field, global and per-column alike, carries the SAME generic sr-only label, `filament-tables::table.fields.search.label` (`search-field.blade.php:20-22`). A table with three individual inputs therefore presents three controls all named "Search".

**No filter or search state is URL-bound by the tables package.** `queryStringIdentifier()` namespaces the pagination page name and nothing else (`packages/tables/src/Table/Concerns/HasQueryStringIdentifier.php:11-21`, its only consumer at `packages/tables/src/Concerns/CanPaginateRecords.php:89-92`). URL binding is opted into per page: `ListRecords` re-declares the traits' properties with `#[Url]` for `tableFilters`, `tableSearch`, `tableSort`, `tableGrouping`, `isTableReordering` and `activeTab` (`packages/panels/src/Resources/Pages/ListRecords.php:33-55`, mirrored in `ManageRelatedRecords.php:54-75`). `tableColumnSearches`, `tableDeferredFilters` and `tableRecordsPerPage` are NOT `#[Url]` anywhere. So for per-column search there is no v5 URL shape to inherit at all, which is the same position ADR-0037 was in.

### Inert or broken v5 controls not reproduced

The streak was nine and three before this session. Five more, each verified above and each deliberately not built:

1. `FiltersLayout::Hidden`, a tenth enum case no code reads.
2. `filtersFormWidth()` on the three always-visible layouts, silently ignored.
3. `filtersFormMaxHeight()`, read for `Dropdown` only and silently ignored everywhere else, Modal included.
4. `filtersTriggerAction()` under `BelowContent`, built and never rendered.
5. Filter-level `default()` beside a custom schema, silently orphaned.

And two accessibility defects diverged from rather than mirrored.

The first is the shared generic "Search" label on every per-column input.

The second was found late, by the rule 3 visual review and five browser tests rather than by reading v5: v5 renders the per-column search row as the FIRST CHILD OF `<tbody>` (`index.blade.php:1932-1995`), which makes a row of chrome indistinguishable from a record. Every `tbody tr:first-child` selector silently starts pointing at the search inputs instead of the first record, and anything counting rows, assistive tech announcing "row 1 of N" included, counts one that holds no data. Oriel renders it in `<thead>`, where a per-column filter row conventionally sits, so "the first row of the body" keeps meaning the first record. The playground's own tests are the visible cost of getting this wrong; a downstream application's selectors are the invisible one, which is what made it worth diverging rather than documenting.

Amendment, 2026-08-01: **the omitted "Filters" heading on the collapsible variant is KEPT as a deliberate divergence.** v5 emits that heading from a shared partial (`components/filters.blade.php:14-16`) which every placement includes, so the collapsible layout gets a heading that simply restates the toggle sitting immediately above it. Oriel passes `heading` only where nothing else names the form, so `above-content-collapsible` omits it and its toggle button (labelled "Filters", carrying `aria-expanded`) is the single name for the region. The heading in v5 is a shared-partial artifact rather than a decision, which is why the divergence is recorded here and not treated as a gap.

The confirmation this amendment was written to make turned out to need correcting, so it is recorded as found rather than as assumed. It is NOT true that every always-visible placement carries an accessible region name: `above-content` and `below-content` render the "Filters" heading, but `before-content` and `after-content` (and their collapsible variants) pass no `heading` at all. That is not an unnamed region, because those blocks are plain `<div data-slot="table-filters-block">` elements with no landmark role for a name to be missing FROM; every control inside them carries its own accessible name (`role="group"` with `aria-label` per schema filter, and an `aria-label` on each leaf input), which is what the placement gallery's axe pass in both modes actually verifies. The honest statement is therefore that no placement leaves a NAMED region unnamed, not that every placement names one.

## Checkpoint verdicts

Two rounds, protocol v3. Round 1 batched D1, D2 and D3; Round 2 adapted with D4a, D4, D5 and D6. Every Round 2 decision took the recommendation; two of the three Round 1 decisions were elected AGAINST it, both toward greater v5 fidelity.

### D1 — one field-keyed dialect for every filter (elected: BREAKING, over the recommendation)

The recommendation was additive: schema filters would travel field-keyed as `filter[name][field]=value` while scalar filters kept `filter[status]=active` untouched, at the cost of one base class carrying two readings. The maintainer elected the BREAKING unification instead. Every filter's state is now field-keyed, and the two readings collapse into one.

What that costs, stated rather than discovered later: every shipped filter URL changes shape, and a pre-ADR-0051 bookmark stops applying its filter. The parameter is no longer an array, so the ADR-0011 D3 whitelist drops it and the filter falls back to its default rather than applying something wrong. That direction is the same one `tableState()` gives a malformed query string.

`BaseFilter::parseValue(string $raw)` is replaced by a final `parseState(array $raw)` delegating to a per-type `parseTypedState()`, or to the schema whitelist when the filter carries one. `BaseFilter::wireValue()` is new and is what keeps the client honest: every filter answers its applied value as the same field-keyed map, so the client's URL writer needs no per-type knowledge to write it back.

A filter's schema takes any schema component, so the ADR-0028/0032 layout vocabulary composes inside a filter form rather than a parallel mini-vocabulary existing for it. That is v5's rule too, and it is the whole reason the decision was worth asking: a filter form is a form.

Two refusals where v5 stays silent, both under the parity-is-the-floor doctrine:

- `schema()` on a filter whose application reads its own state keys, meaning every type but the query-closure `Filter`. v5 accepts `SelectFilter::make(...)->schema(...)` and then breaks, because `SelectFilter::apply()` reads `$data['value']`/`$data['values']` and a custom schema need not supply either.
- `default()` beside `schema()`, in either declaration order. v5 orphans it silently.

A schema filter's closure runs even when no field state survived, which IS v5's reading, and the author guards the blank case. Gating it instead would have been simpler and strictly less expressive.

### D2 — all nine live placements, and the width vocabulary (elected: over the recommendation)

The recommendation was five placements now (`Dropdown`, `Modal`, `AboveContent`, `AboveContentCollapsible`, `BelowContent`), with `BeforeContent`/`AfterContent` filed together with `filtersFormWidth()` as one unbuilt question, on the reasoning that a side block without a width vocabulary is a duplicate of an above/below block. The maintainer elected all nine plus the width vocabulary, which is the same reading every prior fidelity call in this project has taken.

`Hidden` is the tenth case and is not reproduced.

The width vocabulary REUSES Oriel's existing `Width` enum (ADR-0018 D4) rather than introducing a second one. That was a correction made during implementation: a separate filters-only width enum was written first, and its nine cases were a strict subset of `Width`'s twelve with identical wire values, which is precisely the second mechanism for one concept that this codebase refuses. The cases a filters form should not accept are refused at construction instead of being made inexpressible by a narrower type.

Pending-versus-applied in an always-visible placement follows v5: the chips row, the trigger badge and the query all read the APPLIED state while the fields hold the pending one, and the Apply button is the affordance marking the difference. Oriel gets that for free, because its chips row was already fed from applied state.

### D3 — per-column search, live, under `column_search[key]` (elected: recommendation)

v5's semantics, verified rather than assumed: individual searches AND each other and AND the global term, and a column's own targets OR within one group. Live, on the SAME debounce constant the global search already uses, so a table has one debounce rather than two — which is v5's posture as well, since it feeds both input families from one table-level value.

The key is `column_search[key]=term`: snake_case matching the shipped `per_page`, bracketed so `paramName()` namespaces it as `tasks[column_search][key]` with no second code path, and impossible to collide with the scalar `search` key the way `search[key]` would. It rides the ADR-0022 select-all query string with no change to that machinery, because the client carries the whole query string.

`deferColumnSearch()` does not exist in v5 and was not invented.

### D4a — Filament's own field names, and arrays for `multiple()` (elected: recommendation)

`isActive`, `value`, and `values` as a real bracketed array. The point is that a `Filter::query()` closure ported from v5 reads the same keys here; naming every type's field `value` would have been shorter and would have made a ported closure silently read null.

The ADR-0030 D4 comma convention retires with this, and its construction guard rejecting a comma inside an option value goes with it — that guard existed only to protect the separator.

Explicit-clear stays at the FILTER level (`filter[name]=`, present, empty and not an array) rather than moving onto a field, because an empty array has no URL form. The ADR-0030 D2 dialect is otherwise untouched.

### D4 — the whole search tail (elected: recommendation)

`Table::searchable([...])` in all three v5 forms, `searchUsing()` as a full override, and term splitting adopted for both global and per-column search with `splitSearchTerms(false)` to opt out.

The splitting half is a behaviour change to already-shipped global search rather than new surface: a two-word term starts narrowing where it used to match whole strings. It is v5's default and it is what a reader typing two words expects, so it ships as the default here too, with the divergence recorded and a test naming it.

### D5 — five interplay pins, placements sampled (elected: recommendation)

Per-column search plus the select-all except-mode ride-along asserted at the REQUEST level; a multi-field schema filter with deferred Apply pinned in the dropdown and in one always-visible placement; explicit-clear and the chips row against a multi-field filter; per-column search narrowing on its own column and not on a sibling matching elsewhere; and axe in both modes on every placement's settled state, with measured geometry on one representative of each geometric family.

Full axe coverage with sampled geometry, rather than a nine-way geometry matrix.

### D6 — a placement gallery page, and search on the users table (elected: recommendation)

The same schema filter (a from/to range over an ADR-0028 `Grid`, so the reuse is visible) rendered in each placement on one page, so the nine are comparable and checkable in one suite. Per-column search and an extra search target land on the existing users table, where the select-all ride-along already lives.

New fixtures, pre-flagged at the checkpoint: `fixtures/nodes/table-filter-schema.json`, `fixtures/nodes/table-filters-placement.json`, `fixtures/nodes/table-column-search.json`. No existing fixture changes by a byte, which was verified before the breaking change was written rather than hoped for: no frozen fixture pins an applied filter value, since every `value` in the filter fixtures is an option value inside `options[]`.

## Consequences

Item 4 of the third election closes, and with it that election's elected execution work.

**The protocol did not move, and this record nearly makes that claim look wrong.** The election's own line was that no bundle in it touches the protocol. `protocol/oriel-protocol.schema.json` mentions filters nowhere, and a table's `props` is an open object, so a BREAKING reshape of every filter's state passed through it without a schema change. The thing that actually broke was the DIALECT, which lives in ADR-0011 rather than ADR-0002. Worth stating plainly: "the protocol is unchanged" and "nothing breaks" are different claims, and only the first one is true here.

**No fixture changed by a byte, and that was verified before the breaking work started rather than hoped for afterwards.** Every `value` in the four filter-carrying fixtures is an option value inside `options[]`; not one pins an applied filter value. Three fixtures were added, all pre-flagged at the checkpoint, and each was GENERATED from its builder rather than hand-written, so a fixture cannot drift from the builder it is supposed to pin.

**A shipped behaviour was found broken by the breaking change, in a place nobody was looking.** `useOrielSelection` decided whether to drop the reader's selection by interpolating each filter's applied value into a signature string. With that value now an object, every filter stringified to the identical `[object Object]`, so the signature stopped changing and a selection SURVIVED a filter change that no longer described it. Nothing failed: the type checker was satisfied, and no test asserted it, because the pre-existing tests all changed a filter's value as a STRING. It was caught by an agent reporting an out-of-ownership call site rather than by any gate. The fix flattens the field map deterministically and folds in the per-column searches, and it ships with the regression test the defect never had. Per-column search then had to join that signature anyway, which v5 also does (`packages/tables/src/Concerns/CanSearchRecords.php:43-65`).

**Two vocabularies were nearly forked and both were caught.** A filters-only width enum was written whose nine cases were a strict subset of the shipped `Width` enum with identical wire values; it was deleted and `Width` reused, with the unusable ends refused at construction rather than made inexpressible. And the filter form's column count reuses `GridVocabulary`, which means it inherits that vocabulary's minimisation too: `['default' => 1, 'sm' => 2]` canonicalises to `['sm' => 2]`, which the tests assert rather than work around.

**A layout hook that could not have worked was caught by one agent reading another's.** The filter form body first accepted a `columns` prop and left the grid classing to whichever placement mounted it. That is unwireable: CSS Grid distributes only direct children, and the body's root is a single flex column wrapping everything, so an external grid wrapper would have put the whole form in one cell. The grid moved inside the body, around the per-filter children only, so the heading and the Apply row stay out of it.

**The comma convention's guard died with the convention.** `Table::filters()` refused an option value containing a comma, purely to protect the separator. With `values` a real array that refusal has nothing left to protect, so it is deleted rather than kept as a rule with no reason, and a test asserts a comma-bearing option value now works.

**Term splitting changes what an existing search returns.** A two-word global term now narrows by both words instead of matching the whole string. That is v5's default and what a reader typing two words expects, but it is a behaviour change on a shipped feature rather than new surface, and `splitSearchTerms(false)` is the way back.

**Five more inert v5 controls were not reproduced, taking the streak to fourteen.** They are listed above. The pattern in this batch is specific enough to name: four of the five are controls v5 COMPUTES and then never reads, which is a failure mode that a reader cannot distinguish from a bug in their own code. Refusing them at construction, with a message naming the layout, is the only version of that which tells the reader anything.

## Rejected

- The additive filter-form dialect, per D1: it was the recommendation, and the maintainer elected the breaking unification. Keeping scalar filters scalar would have left one base class carrying two readings of its own state forever.
- A uniform `value` field name for every filter type, per D4a: shorter URLs, and a `Filter::query()` closure ported from v5 would have silently read null where it expected `isActive`.
- Keeping the comma convention for `multiple()`, per D4a: it would have left `values` a string here and an array in v5, a divergence inside a decision made for fidelity.
- A filters-only width enum, per D2: a second vocabulary for one concept, with identical wire values to the one already shipped.
- `FiltersLayout::Hidden`, `filtersFormMaxHeight()`, a width on the three always-visible layouts, `filtersTriggerAction()` under `BelowContent`, and filter-level `default()` beside a schema: all inert or silently orphaned in v5, none reproduced.
- `schema()` on a `SelectFilter` or `TernaryFilter`: v5 accepts it and then breaks, because those types' `apply()` reads state keys a custom schema need not supply. Refused at construction with a message naming the alternative.
- Gating a schema filter's closure on having state, per D1: simpler, and strictly less expressive than v5's always-run reading, which is what makes "when the range is blank, use a default one" writable.
- `deferColumnSearch()` and a per-column debounce: neither exists in v5, and a table with two different liveness rules for two search surfaces would be worse than one.
- `filtersFormSchema(fn)`, v5's hook for reordering the whole filters form: not built, and filed rather than refused. It is the one filter-layout control this record leaves, and the parity row says so.

## References

Filament v5.7.5, verified live at tag-clone `0a93995`: `packages/tables/src/Filters/Concerns/HasSchema.php:22-29` and `:53-80`, `packages/tables/src/Filters/Concerns/InteractsWithTableQuery.php:19-40`, `packages/tables/src/Filters/Concerns/HasIndicators.php:33-61`, `packages/tables/src/Filters/Concerns/HasDefaultState.php:9-19`, `packages/tables/src/Filters/Filter.php:17-29` and `:58-60`, `packages/tables/src/Filters/SelectFilter.php:44-165` and `:362-364`, `packages/tables/src/Filters/TernaryFilter.php:25-41`, `packages/tables/src/Filters/Indicator.php`, `packages/tables/src/Enums/FiltersLayout.php:7-25`, `packages/tables/src/Table/Concerns/HasFilters.php:44`, `:206-221`, `:223-296`, `:301-332`, `packages/tables/src/Table/Concerns/HasFilterIndicators.php:30-35`, `packages/tables/src/Concerns/HasFilters.php:38-51` and `:85-160`, `packages/tables/src/Columns/Concerns/CanBeSearchable.php:25-46` and `:79-105`, `packages/tables/src/Columns/Concerns/InteractsWithTableQuery.php:58-134`, `packages/tables/src/Concerns/CanSearchRecords.php:24-65`, `:67-202`, `packages/tables/src/Table/Concerns/CanSearchRecords.php:17-135`, `:155-170`, `:180-300`, `packages/tables/src/Table/Concerns/HasQueryStringIdentifier.php:11-21`, `packages/tables/src/Concerns/CanPaginateRecords.php:89-92`, `packages/panels/src/Resources/Pages/ListRecords.php:33-55`, `packages/panels/src/Resources/Pages/ManageRelatedRecords.php:54-75`, `packages/tables/resources/views/index.blade.php:97-141`, `:241-262`, `:314-341`, `:532-626`, `:1932-1995`, `:2568-2600`, `packages/tables/resources/views/components/filters.blade.php:1-57`, `packages/tables/resources/views/components/search-field.blade.php:6-22`, `packages/support/src/Enums/Width.php`.

Breaks ADR-0030 D2's scalar filter parameter and ADR-0030 D4's comma convention, and retires the construction guard that protected the separator. Keeps ADR-0030 D2's explicit-clear dialect, D3's blank-branch participation, D5's deferred default and D7's presentation-only wire object. Extends the ADR-0011 D1 dialect with two families (`filter[name][field]` and `column_search[key]`) and rides ADR-0037 T1's `paramName()` namespacing unchanged for both. Composes through ADR-0038's returned-builder appliers. Reuses ADR-0018 D4's `Width` enum and ADR-0028/0032's layout vocabulary and `GridVocabulary`. Renders beside ADR-0044's header region. Corrects a latent defect in the ADR-0040 amendment's selection-clearing behaviour.

## Amendment (2027-01-01): a field default fills the filter form, and a quoted phrase is one word

**Field defaults.** The refusal of a filter-level `default()` beside a schema tells the author to put the value on the field, but a field's `default()` reached neither the query nor the form, so an author could only default inside the closure. The reader then saw an empty form over a narrowed table and could not clear it. v5 fills the filters form from the field defaults when the page opens without filter state, and from the state alone once there is some, so a field the state leaves out is blank. Oriel does the same: with no `filter[name]` in the URL the fields' defaults pass the schema whitelist and become the applied state, drawn in the form as `value` and marked `hasDefault: true`, and any `filter[name]` in the URL is the whole state. The client already writes `filter[name]=` to clear a filter marked `hasDefault`. No new wire key. An author whose closure replaces a blank range with a default should move that value onto the field.

**Quoted phrases.** D4 split a term on whitespace only. v5 splits with `str_getcsv`, in the table and in global search (`packages/tables/src/Concerns/CanSearchRecords.php` and `packages/panels/src/Resources/Resource/Concerns/HasGlobalSearch.php`, read on the 5.x branch at v5.12.7). `Table::searchWords()` now does the same for both. Two divergences: a backslash is an ordinary character, where v5 lets it hide a closing quote, and a term holding only empty quotes is searched as typed, where v5 drops it and matches every row.
