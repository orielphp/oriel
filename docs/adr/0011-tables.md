# ADR-0011: Tables v1

Status: accepted

Date: 2026-07-15

## Context

Tables were deferred from the very first protocol record. ADR-0002 excluded higher level vocabularies (forms, tables, actions, reactivity) and penciled a later record for table payloads; that number was reassigned as forms, choice fields, notifications, actions, and theming landed, and the ADR index has carried "Tables: a table payload vocabulary" as the next planned record since. This is that record. It defines the v1 table vocabulary: a table node, a text column, sorting, pagination, and empty and loading states, plus the URL state model that ties them together and the renderer side registry change that ships alongside.

The reference stack is Vue 3 on Inertia v3, and the same two commitments that shaped forms shape tables. Submission and state are Inertia native, following the ADR-0005 precedent that chose Inertia redirects and the URL over a dedicated JSON transport. The PHP builders are closure free: props hold plain values only, as the Component base states, so the closure driven surface that both Filament and InertiaUI lean on is out of scope until a reactivity record exists.

The decisions below were informed by a live feature inventory of three references, taken for capability triage rather than for code: Filament v4 Tables, the InertiaUI Table package, and the shadcn-vue reka-nova table and pagination registry items. The query string conventions were checked against spatie/laravel-query-builder v6 rather than assumed, because a stated goal is that a host may hand the table's request straight to that package.

## Scope

The v1 surface is deliberately a thin vertical slice: enough to exercise the full URL state round trip and the security boundary without pulling in the closure heavy surface. The triage below records what ships now, what is planned for v2, and what waits.

| Capability | Filament v4 | InertiaUI Table | Oriel v1 | v2 | later |
| --- | --- | --- | --- | --- | --- |
| Column types | Text, Icon, Image, Color, editable (Select/Toggle/TextInput/Checkbox), ColumnGroup | Text, Badge, Numeric, Date, DateTime, Boolean, Image, Action | TextColumn only | | icon, image, badge as type, editable |
| Column formatting | declarative (date, money, numeric, badge) plus closures | format, mapAs, variant | date, dateTime, numeric, closure free, at serialization | | closure formatting (reactivity) |
| Sorting | sortable, defaultSort, URL sort params | sortable, defaultSort, `-` desc | sortable whitelist, defaultSort | | multi column, custom strategies |
| Pagination | paginated by default, page param | defaultPerPage, page | full paginator, page and per_page, bounds enforced | | simple, cursor |
| Per page selection | paginated options selector | perPageOptions | selector in v1 | | 'all' option |
| Empty state | emptyStateHeading, Description, Icon, Actions | EmptyState title, message | emptyStateHeading, emptyStateDescription | icon, empty state action | custom view |
| Loading state | Livewire built in | isNavigating | skeleton shimmer plus aria-busy | | skeleton variants |
| Search | searchable, global and per column | search, searchable | | global and per column | Scout and custom strategies |
| Filters | Filter, Select, Ternary, Trashed, QueryBuilder | Text, Numeric, Set, Date, Boolean | | declarative filter vocabulary | query builder UI |
| Row actions | recordActions, recordUrl | Action, rowUrl | | row and record actions | |
| Bulk actions | toolbarActions, selection state | asBulkAction, select across pages | | | bulk actions and selection |
| Summaries | summarize (Count, Sum, Average, Range) | not offered | | | footer aggregates |
| Exports | ExportAction, queued | Export, CSV, XLSX, PDF | | | exports |
| Grouping | groups, defaultGroup | not offered | | | row grouping |
| Polling | poll | via Inertia usePoll | | | polling |
| Column visibility, reorder, sticky | toggleable, reorderableColumns | toggleable, makeSticky | | | all deferred |
| Saved views | | Views (Bookmarks) | | | deferred |
| URL and state | Livewire `#[Url]`, queryStringIdentifier | flat keys or `name[sort]` brackets | spatie compatible: sort, page, per_page | filter | multi table namespacing |

The v2 list, planned next and expected to arrive gradually, is search, filters, and row actions. The later list is bulk actions, summaries, exports, grouping, polling, column visibility and reordering and sticky columns, saved views, closure based formatting, multi table URL namespacing, and per prop partial reloads.

## Decision

### D1: Data flow and URL state

Table state is Inertia native and lives in the page URL query string, so a table view is shareable, bookmarkable, and survives a reload. This follows the ADR-0005 precedent directly: the same reason forms chose the Inertia redirect and error bag over a bespoke transport applies here, and a dedicated table endpoint in the style of a JSON table API is deferred for the same reason a Lattice style form API was.

The query string keys are the spatie/laravel-query-builder conventions rather than a bespoke scheme, so a host can pass the incoming request straight to `QueryBuilder::for($model)->allowedSorts(...)->allowedFilters(...)` and have it read the same parameters the table wrote. Sorting is a single `sort` parameter whose value is the column key, with a leading minus for descending and a comma separating multiple keys, so `sort=-created_at` is newest first. Pagination is the Laravel paginator `page` parameter, and the page size is `per_page`. Filters, when they arrive in v2, will use the spatie `filter[key]=value` shape. A real v1 URL is therefore `/oriel-users?sort=-created_at&page=2&per_page=25`.

The client changes state by navigating to the current path with the merged parameters, `router.get(currentUrl + mergedParams, { preserveState: true, preserveScroll: true })`, which refetches the page props and keeps the surrounding page from flashing. v1 does a full prop reload; scoping the reload to the table's own prop with an Inertia `only:` partial reload is deferred because it needs a server page abstraction to name the prop, and that abstraction is its own planned record.

A single spatie style namespace serves one table per page, which is the v1 target and what the playground demonstrates. Two tables on one page would collide on the shared `sort` and `page` keys, so multi table URL namespacing is deferred; it is called out here so the deferral is explicit rather than discovered. The table's `id` still travels on the wire, identifying the table to the client and reserving the hook that a namespacing scheme will use, but it does not prefix the URL keys in v1.

### D2: Server definition

A table is built with `Table::make(string $id)->columns([...])`, where the id is required and names the table. Columns are the column builders described in D4.

The table takes one of two data sources. `query(Builder $query)` is the dynamic source: at serialization the table reads the current request, applies the whitelisted sort and the pagination bounds to the builder, and serializes the resulting page of records. `records(array $records)` is the static source: it serializes the given rows as they are, on a single page, and it is what powers the fixtures and any table whose data is already in hand. The static source does not consult the request, which is what keeps a fixture deterministic and free of an HTTP context.

`defaultSort(string $column, string $direction = 'asc')` sets the initial order used when the request carries no `sort`. The direction is validated to `asc` or `desc` at build time, consistent with the other construction time guards.

The request is read at serialization time rather than captured at construction, so the mechanism is a resolution of the current request when `toNode()` runs. This keeps the builder a plain value object that a feature test drives with a real query string and a unit test drives with a crafted request, which is why testability is the deciding factor: the reality the security tests must assert is exactly what a request produces.

### D3: Security

This section is non negotiable and the rest of the record is subordinate to it. A server driven table serializes data to a client, so the boundary between what the author declared and what the model happens to hold must be enforced in the serializer, not trusted to the caller.

A row serializes only the declared column keys plus the reserved row key, never the whole model. An attribute the model carries but no column declares is absent from the wire. The row key is the model's key, carried under a reserved field so it cannot collide with a declared column, and it exists for client reconciliation, not for display.

Sorting is allowed only by a column that is explicitly marked `sortable()`, which is the whitelist. A `sort` parameter naming any other column, declared or not, is rejected and the table falls back to its default order rather than sorting by an unlisted attribute. This mirrors spatie's `allowedSorts`, which throws on a disallowed sort, and it is the single most important assertion the playground feature tests must carry. The direction is validated to `asc` or `desc`, and any other value falls back to ascending.

Page and page size are bounded. The page is clamped to the available range, and the page size is clamped to the declared per page options rather than taken as given, so a request cannot ask the server to serialize an unbounded number of rows.

### D4: Column vocabulary

v1 ships one column type, `TextColumn::make(string $key)`, following Filament naming where the make argument is the data key. `->label(string)` sets the header text, and when it is unset the renderer falls back to the key. `->sortable(bool $condition = true)` marks the column as a permitted sort target, which is both the header affordance and the D3 whitelist entry, and it is omitted from the wire when false.

Formatting is declarative and closure free, and it is applied server side at serialization, so the cell value that reaches the wire is already the display string. Three formatters ship: `date(string $format)` and `dateTime(string $format)` for the date family, and `numeric(?int $decimals = null, ?string $locale = null)` for numbers. Because formatting happens during serialization, the wire carries formatted strings and the renderer stays a plain display of text; sorting still orders by the underlying column, since the query sorts before the values are formatted.

The hard cap is TextColumn plus these formatters and nothing more. A badge column, an icon column, alignment, and any other column capability are out of v1. A value to color badge map was weighed as the one candidate extra and rejected for v1 to keep the slice minimal; it is a natural first addition to the shared vocabulary later. Closure based formatting, the `formatStateUsing` style that both references offer, is deferred to the reactivity record because it cannot be expressed as a plain serialized value.

### D5: Wire shape

The table is a node of type `table`. It stays inside the ADR-0002 node shape and adds no node level keys, so it is additive within protocol version 1 with no schema bump. This was verified against `protocol/oriel-protocol.schema.json` rather than assumed: `type` is validated by a kebab case pattern with no enumeration, and `props` is an open object with only a non empty floor, so a `table` type whose props nest `columns`, `rows`, and `pagination` validates as an ordinary core type with no change to the schema file.

The props are:

- `id`, the table identifier.
- `columns`, an array of column objects, each `{ key, label?, sortable? }`, with `label` omitted when unset and `sortable` omitted when false.
- `rows`, an array of row objects, each keyed by the declared column keys with the already formatted display value, plus a reserved `_key` field holding the row key. Only declared keys and `_key` appear, per D3.
- `sort`, the current sort as `{ column, direction }`, or omitted when the table is in an unsorted or default state that carries no explicit sort.
- `pagination`, `{ page, perPage, total, lastPage, perPageOptions }`, where `perPageOptions` is the list the per page selector offers.
- `emptyStateHeading` and `emptyStateDescription`, each omitted when unset.

The fixtures added are a records based node fixture, `nodes/table.json`, and a page fixture that places a table in an envelope, both additive with no schema change.

### D6: Registry field defaults

This decision is on the renderer and is carried from the forms work rather than the table work, but it lands here because tables are the next type to register and the current shape does not scale. Today `OrielForm.vue` holds a hardcoded `FIELD_DEFAULTS` map from field type to a default value resolver, so a host that registers a custom field type binds and validates correctly but contributes no initial value, a limit the extending guide has to document.

The registry becomes the home for that map. Registering a field type may declare its default value resolver alongside its component, and `OrielForm` consults the registry instead of a local map, so the built in field defaults become the pre registered defaults of the default registry and a host added field with a default works without a package change.

The API bundles the resolver into the registration call. `register(type, component, fieldDefault?)` accepts an optional resolver, and the registry constructors accept the same bundling in their component map, so an entry can be either a bare component or a component paired with a resolver. The lookup is `fieldDefault(type)`, which `OrielForm` calls while walking the form subtree. A bare component registration keeps working unchanged, so the change is additive to the existing barrel and registry surface.

### D7: Empty and loading states

The empty state uses Filament names. `emptyStateHeading(string)` and `emptyStateDescription(string)` set the text shown when the table has no rows, each omitted from the wire when unset, and the renderer supplies a sensible default heading when none is given. An empty state icon and an empty state action are v2.

The loading treatment covers the visible moment while a sort, a page, or a page size change is in flight. The renderer vendors the shadcn-vue skeleton component and renders shimmer placeholder rows over the table body during the reload, and it sets `aria-busy` on the table so the in flight state is announced. A plainer dim and disable treatment was weighed and set aside in favor of the skeleton, which reads as intentional rather than as a stalled page.

## Alternatives considered

A bespoke flat prefix for the URL keys, `id_sort` and `id_page` namespaced by the table id, was the starting proposal. It was set aside in favor of the spatie/laravel-query-builder conventions so a host can delegate sorting and future filtering to that package without a translation layer, at the cost of deferring multi table namespacing, which the flat prefix would have solved for free.

A parallel field defaults map on the registry, a second argument and a `registerFieldDefault` method kept separate from the component map, was weighed against bundling the resolver into the registration. Bundling was chosen so a type's component and its default travel together in one call, which reads better at the registration site even though it widens the component map value type.

A dim and disable loading treatment, lowering the opacity of the current rows and setting `aria-busy`, was the lighter option and needs no extra vendored component. The skeleton shimmer was chosen for polish, accepting one more vendored registry item.

A badge column in v1, a value to color map on the shared vocabulary, was the one extra column capability considered against the hard cap. It was rejected to keep v1 minimal, and it is recorded as the first natural addition rather than as a gap.

Dedicated table endpoints in the style of a JSON table API, and Inertia `only:` partial reloads that refetch just the table prop, were both weighed and deferred, the first for the same reasons ADR-0005 rejected a form API, the second because it needs a server page abstraction to name the prop it would scope to.

## Consequences

A page can now carry a sortable, paginated table whose entire state is in the URL, so a link to a sorted page reproduces that view. Because the query keys are spatie compatible, a host may either let the table apply the sort and pagination itself or hand the request to spatie's query builder, and the whitelist the table enforces is the same shape as that package's allowed sorts.

The serializer owns the security boundary. Only declared columns and the row key cross the wire, sorting is confined to the whitelist, and the page and page size are bounded, so the playground feature tests assert these as the load bearing behaviour rather than as edge cases.

The renderer gains a table adapter and vendors the shadcn-vue table, pagination, and skeleton registry items, and the pagination item carries a hard dependency on the already vendored button and an undeclared icon dependency that the renderer must add by hand. The registry change means a host can now register a custom field with its own default, closing the limit the extending guide documented.

The wire stays additive within protocol version 1, so a renderer that predates the table type renders the ADR-0002 unknown type fallback for it rather than failing the whole tree.

## Deferred to later records

Search and filters, the closure free declarative vocabulary for each, and row actions, all planned for v2 and expected to arrive gradually.

Bulk actions and row selection, column summaries and footer aggregates, exports, row grouping, and polling.

Column visibility, column reordering, and sticky columns and headers, and saved views.

Closure based cell formatting, which waits on the reactivity record.

Multi table URL namespacing, and per prop Inertia partial reloads, which wait on a server page abstraction.

## Amendment (2026-07-17, ADR-0020)

The pagination bar composition is superseded by ADR-0020, which aligns the table chrome to Filament: the footer gains a record summary on the leading edge, centers the per page selector, and keeps a numbered previous and next pager while dropping the First and Last jump controls. The URL state contract and the paginator behavior recorded here are unchanged; only the bar's composition moves.

## Amendment (2026-09-24): a static source keeps its pager, and the pager counts the page it draws

ADR-0102 filed a defect in the `records()` array path and ADR-0103 re-sized it: a table fed a fixed array serializes a pagination block (page 1, the default page size, the row count, a single last page), and the renderer computed the summary's range from the page size alone, so twelve rows under a page size of ten read "Showing 1 to 10 of 12" above all twelve. Two fix shapes were put to the maintainer: paginate the rows the table holds (M, amending D2 above, since a static source is request blind and single page), or draw no pager for a static array, as Filament v5 draws none for plain rows (a few lines of code, but 42 fixture files and 43 tables would move).

**VERDICT, verbatim: "I actually like how it currently is"**, which elected neither shape. The sub-question the verdict left open, whether the summary should keep its wording when the rows outnumber the page size, was restated once. **VERDICT, verbatim: "Truthful count (Recommended)"**.

**What changed.** Only the renderer's summary. With one page there is nothing past it, so the range ends at the total (`OrielTablePagination.vue`): the twelve rows read "Showing 1 to 12 of 12". A query-backed single page already held every row, so its text is the same either way. Measured before the vote rather than assumed: removing the static pager turns exactly 42 builder-parity fixtures red, and the two Simple and Cursor pagination fixtures are built from `query()`, so neither shape would have moved them.

**What did not change, recorded as the verdict's scope.** D2 stands: a static source is request blind and one page, and its pagination block keeps its shape, so no fixture and no byte of the protocol moved. The page-size control still draws on a static table and still changes nothing, because the static source never reads the request. That is part of what the maintainer kept, and it is a deliberate divergence from v5, which draws no pager for plain rows (`tables/resources/views/index.blade.php:153`, where the gate needs a paginator, and `tables/src/Concerns/HasRecords.php:113-114`, where an array becomes a plain collection, v5.8.4).

**Verification.** A renderer test and a browser test, both red before the change: a playground demo table fed six rows under a page size of five (the shelf on `/oriel-custom-data`) read "Showing 1 to 5 of 6". Mutation: the single-page branch removed, the renderer test and the browser test both went red, with the fix's code fragment counted in both built bundles 1, then 0 under the mutant, then 1 restored.

## Amendment (2026-12-02, round 23): a static source draws no search or filter control (the maintainer's D2, "Hide the controls")

**What was wrong.** D2 makes a `records()` array request blind, yet the table still drew its search box, its column search inputs and its filter controls. Typing into them changed no row. The code review (C2, conflict note) named a worse half, checked here first with a test: the renderer copies the address's query string onto a bulk request (`withPageQuery()`), and `selectedKeys()` resolved "Select all" and an explicit list through ADR-0022's in memory matcher, so a reader who typed a term the table never applied saw every row and then had the bulk action run on the subset matching it. Reproduced through the page's call route: a search, a column search or a filter in the bulk url made "Select all" act on one row of two, and an explicit selection of a row outside the term act on nothing.

**Decision.** By the doctrine "omit inert controls", a table fed a `records()` array sends no `search`, no column `searchable` or `individuallySearchable` flag and no `filters`, `liveFilters`, `filtersLayout`, `filtersFormColumns` or filter chrome, whatever the author declared. Its selection (both modes, `matchingKeys()`, `reconcileSelection()`) and the reorder scope check answer from existence and selectability alone, so neither changes with a search or filter in the request: ADR-0022's in memory matcher (the search and filter twins and their refusals of shapes they could not express in memory), the one reader of that state on this path, is deleted. A `records()` closure and a `query()` keep their controls, as they read the request. The page size control is unchanged, as amended on 2026-09-24. No protocol member changed. BREAKING for an author: a static table loses those controls; feed it a query or a closure to keep them.

**Fixtures.** Ten fixtures that show search or filter chrome are now built from a `records()` closure returning their rows as one page (`parityPage()` in `tests/BuilderParityTest.php`), with no byte moved; their two filters with a `query()` callback, which never runs and never reaches the wire, lost it. `nodes/table-filters.json` gains its role filter's default as an applied value and indicator, as a request aware table resolves it. Four fixtures whose search or filter was incidental and whose builders need a static source (summaries, a soft delete filter, a request blind saved view) dropped it: `nodes/table-saved-views.json`, `nodes/table-responsive.json`, `nodes/table-column-groups.json` (the search and the column flags) and `nodes/table-soft-delete.json` (its trashed filter).

**Falsifier.** `tests/TableRecordsArrayInertControlsTest.php`: "Select all" acts on both rows under a search, a column search and a filter in the bulk url; an explicit selection survives them; the page answer carries no control under a query string, with both rows; and the positive control, a `records()` closure table, keeps its search, filters and column flag. Tests that pinned the matcher were corrected (`TableSelectedKeysTest`, `TableSelectionReconciliationTest`, `TableResolutionTest`, `TableSearchTest`, `TableFilterTest`) or deleted with it (`SearchTailTest`, `ColumnPathTest`, `SelectFilterQueryTest`, `TableFiltersBreadthTest`).


**Rest of D2, recorded in round 25.** The strings of those controls went on being sent: `search`, the filter labels (`filters`, `filterAny`, `filtersApply`, `filtersReset`, `clearFilters`, `removeFilter` and an author's overrides) and the three `filteredEmpty*` strings. A `records()` array table now omits them too, so a reader receives nothing for a control it does not draw. The other two controls the maintainer listed were measured first and are inert too, but are not hidden: the Rows per page select (a static source never reads `perPage`) and the sortable headers (a static source never reads `sort`). Hiding the select turns about 45 tests and 40 fixtures red because every `records()` array fixture shares the pagination block, and hiding the sort affordance turns 8 fixtures red, each with a renderer rule to match, so both wait for the maintainer's choice. Four fixtures lost these strings (`table-saved-views`, `table-soft-delete`, `table-responsive`, `table-column-groups`); their builders need a static source (a summary or a `queries()` callback refuses a `records()` closure), so the fixtures changed rather than the builders. Falsifier: `tests/TableRecordsArrayInertControlsTest.php`, "sends no strings for the controls a records() array table does not draw", with its `records()` closure twin as the positive control.

## Amendment (2026-12-02, round 27): a static source sends no Rows per page select and no sortable header (the maintainer's D11, "Hide them too")

The round 25 amendment left two inert controls of a `records()` array for the maintainer: the "Rows per page" select (a static source never reads `perPage`) and the sortable headers (it never reads `sort`). He answered "Hide them too (Recommended)": the same rule as D2, a table sends no control it cannot honour. A `records()` closure and a `query()` keep all their controls, as they read the request.

**What a records() array now sends.** Its `pagination` block keeps `page`, `perPage`, `total` and `lastPage` (the summary's range and the pager of a source that has one) and drops `pageOptions`, which alone drew the select. Its `translations` drop `perPage` and `perPageAll`, and, in a columns layout, the sort strings (`sortBy`, `sortNone`, `sortDirection`, `sortAscending`, `sortDescending`, the last three still sent when a grouping direction control needs them). Its column nodes drop `sortable`, and the search flags dropped by the round 23 amendment now drop from the children of a layout container too, which that amendment missed. Its node drops `sort`: `defaultSort()` on a static source reported an active sort for rows that stay in the order given, so the header showed an arrow over an unsorted list. `defaultSort()` still validates its column. No other member moved, and nothing moved for a closure or a query.

**Fixtures.** 46 fixtures lost the keys above (every `records()` array fixture sharing the pagination block, and the ones with a sortable column), by removing them, with no other byte moved. The two fixtures whose subject is the select and the sort, `nodes/table.json` and `pages/table.json`, keep them: `membersTable()` in `tests/BuilderParityTest.php` is now fed by a `records()` closure returning one page, as the round 23 amendment fed its filter fixtures. Ten tests that asserted a select, a sortable column or a sort on an array moved to a closure source (`onePage()` in `tests/Pest.php`), or had their expected array corrected, and none lost an assertion. The renderer's rule: draw no select where `pagination.pageOptions` is absent, no sort button where a column has no `sortable`, and no active sort where `sort` is absent.

**Falsifier.** `tests/TableRecordsArrayInertControlsTest.php`: the array table's pagination, translations, columns (a layout's children included) and sort, with the closure table as the positive control. BREAKING for a renderer or a test reading those keys on a static table, recorded in `docs/releases/1.0.md`.
