# Oriel vs Filament v5: Feature Parity and API Similarity

This document maps Oriel (a pre-1.0, single-maintainer server-driven-UI framework) against current stable Filament v5 (grounded against v5.1.1 and the live 5.x documentation as of 2026-07-17). Parity here is a design compass, not a 1:1 goal: Oriel deliberately trades Filament's Livewire and Blade panel-builder breadth for a decoupled architecture where PHP fluent builders serialize a canonical JSON node tree (wire protocol v1) that a separate Vue 3 renderer consumes over Inertia.js. The purpose of the comparison is to show where Oriel's API intentionally mirrors Filament, where it must diverge because of the SDUI plus Inertia plus Vue substrate, and whether each Filament-like capability is achievable in Oriel or genuinely blocked by that substrate.

## Methodology

Each domain was analyzed independently. Every Filament claim is grounded in Filament's live v5.x documentation (fetched via the context7 MCP against `/websites/filamentphp_5_x` and `/filamentphp/filament` at v5.1.1), not from memory. Where context7 lacked a detail, the official Filament v5 docs were consulted directly. Oriel's surface is drawn from its own inventory, ADRs, and protocol notes. The comparison is deliberately honest about gaps: Oriel's coverage is a thin, faithful slice of Filament in most domains, and the report does not inflate it. For each API the report also judges achievability (yes / partial / no) and names the blocker when one exists.

A recurring root cause explains most divergences. Filament runs on Livewire, which keeps a stateful PHP component instance alive across requests, wired reactively to the DOM by Alpine. Oriel has no persistent server-side component: PHP builds one JSON tree per request, Inertia ships it, and the Vue renderer owns all subsequent client state. Wherever a Filament API assumes that live, request-spanning component (`$get`/`$set`, `$livewire`, `->action(Closure)`, `fillForm()`, lifecycle hooks, live reactivity), Oriel either reshapes the API around stateless round-trips or cannot offer it at all.

## Scorecard

| Domain | Parity | Headline |
| --- | --- | --- |
| Schema / layout | Strong | Grid, Section, Fieldset, and columnSpan shipped (ADR-0028); Tabs, Flex, columnOrder/columnStart, persisted collapse, and Section footer/aside shipped (ADR-0032); only Wizard and container queries remain absent |
| Tables: columns | Strong | TextColumn decorations, IconColumn, ImageColumn shipped (ADR-0024); the column manager shipped (ADR-0025); editable columns (Toggle/Select/TextInput) and per-cell url()/action() shipped (ADR-0033); summarizers and ColorColumn shipped (ADR-0034); layout columns (Split/Stack/Grid/Panel) shipped in the ADR-0034 amendment, which takes this domain to ZERO missing rows. What remains is depth inside rows that already read `partial` (money(), since(), individual search, stacked images, relation-path sorting, and CheckboxColumn, whose capability ToggleColumn already covers) |
| Tables: query (filters, sort, search, pagination) | Partial | SelectFilter, sort, global search, pagination present; only one filter type, no QueryBuilder/session persistence |
| Tables: actions and selection | Strong | Close mirror of Filament naming and behaviour; bulk actions can now open a form modal (ADR-0026), closing the last divergence in this domain |
| Actions and modals | Strong | Common path is near drop-in; closures become POST endpoints, prefill becomes a GET round-trip |
| Forms: fields | Partial | Ten field types shipped (TextInput, Textarea, Select, Checkbox, Toggle, plus DatePicker, Radio, CheckboxList, TagsInput, KeyValue from ADR-0027), the Select now with multiple/searchable/async/relationship breadth (ADR-0031); no FileUpload, Repeater/Builder, RichEditor, ColorPicker, or field-level validation |
| Notifications | Partial | Flash/toast now covers persistent, icon, iconColor, a predictable id, and interactive actions (ADR-0035); no database or broadcast notifications |
| Pages and panels | Partial | Page primitive plus Resources (List/Create/Edit from one class, ADR-0029); no Panel, View/infolist, RelationManagers, navigation, widgets, tenancy, or global search |
| API idioms (make/configureUsing/closures) | Strong | Fluent conventions closely ported; `$get`/`$set`/`$livewire` architecturally blocked |

## Schema / layout

| Feature | Filament v5 | Oriel | Status |
| --- | --- | --- | --- |
| Base component fluent API (make/schema/visible/hidden/key) | make(), schema()/components(), visible(bool\|Closure), hidden(bool\|Closure), key() on `Filament\Schemas` base Component | make(), schema(array), visible()/hidden(), key(string) on a shared base Component | full |
| Named/extra slots (header, description, footer) | Typed setters per component (Section::heading()/description()) plus Blade slots | Generic `->slot(name, array)` on base Component, plus Section's typed heading()/description() and its footer()/aside() regions (ADR-0032) | full |
| Stack / vertical layout with gap | No direct Stack schema equivalent for forms; spacing via Tailwind classes | Stack node with gap(int) as first-class fluent method | oriel-only |
| Section (bordered group with heading/description) | Section::make($heading)->description()->schema()->collapsible()->collapsed()->columns() | Section::make($heading)->description()->columns()->collapsible()/collapsed()->schema(), superseding the retired Card (ADR-0028); collapse persistence deferred | full |
| Grid (responsive column grid) | Grid::make(['sm'=>2,'xl'=>4])->schema() | Grid::make(int\|array = 2)->columns()->schema(), bounded 1-12 x default/sm/md/lg/xl/2xl vocabulary (ADR-0028) | full |
| Fieldset (bordered labelled group with own columns) | Fieldset::make('Label')->columns()->schema() | Fieldset::make(?label)->columns()->schema(), a real fieldset/legend with Filament's two-column default (ADR-0028) | full |
| Split / Flex (flexbox layout) | Flex::make($schema)->from('md')->grow(bool); Split in Tables\Columns\Layout | Flex::make($schema)->from(breakpoint)->align()->verticalAlignment(), with grow(bool) on the base Component (ADR-0032); the table-columns Split/Stack layout remains absent | full |
| Tabs | Tabs::make()->tabs([Tab::make()->schema()->columns()]) | Tabs::make(?label)->tabs([...])->activeTab()/contained()/vertical()/scrollable()/persistTabInQueryString(), Tab with schema/columns/icon/iconPosition/badge/badgeColor/badgeIcon (ADR-0032); Oriel additionally MARKS every erroring tab, which v5 does not; deferBadge() and Tab::query() absent; DIVERGENCE (recorded 2026-07-25) scrollable(false) wraps the list onto a second line where v5 measures and collapses the overflow into an ellipsis "more" dropdown, the scrolling default being equivalent | full |
| Wizard | Wizard::make([Step::make()->description()->schema()->columns()]) | none (deferred: blocked on per-step validation without a Livewire round-trip) | missing |
| columnSpan / columnSpanFull / columnOrder / columnStart | Available on any component in a grid-context parent, supports responsive arrays and 'full' | columnSpan()/columnSpanFull() (ADR-0028) plus columnOrder()/columnStart() (ADR-0032) on the base Component, int \| breakpoint array \| 'full' \| keyword, bounded 1-12 and -1 to -12; Oriel maps to Tailwind literals where v5 emits CSS custom properties | full |
| Heading component | No standalone Heading node (Section heading() or a styled TextEntry) | Heading node: make(?content), content(), level(int) | oriel-only |
| Text / Badge display components | TextEntry / Placeholder; Badge via TextEntry::badge() modifier | Standalone Text and Badge nodes | partial |
| Collapsible layout state | Section::collapsible()/collapsed(bool\|Closure), persistCollapsed() stored in localStorage via Alpine $persist | collapsible()/collapsed()/persistCollapsed() (ADR-0028, ADR-0032), also localStorage, keyed off the node key or heading plus the page path; sanitized on load | full |
| Component key() plus assertion/targeting | key() feeds assertSchemaComponentExists/Visible/Hidden, Livewire targeting | key(string) exists; no documented assertion helpers | partial |

API similarity. Where Oriel has coverage, the shape is close to identical: `make()`, `schema()`, `visible()`, `hidden()`, and `key()` on a shared base Component mirror Filament's Schemas base component almost method for method. Oriel's generic `->slot(name, array)` is arguably a cleaner generalization of what Filament splits into ad hoc typed setters (`heading()`, `description()`) plus Blade slots, because every visual region the Vue renderer can draw must be pre-declared as a named JSON key at serialize time. The remaining divergence narrowed with ADR-0028: `columns()`, `columnSpan()`, and `columnSpanFull()` now ship on a bounded 1-12 vocabulary alongside Grid, Section, and Fieldset nodes, leaving `columnOrder()`, Flex/Split, Tabs, and Wizard as the open gaps.

Divergence rationale and achievability.

- Named-slot method vs typed setters. Filament's Blade layer absorbs ad hoc slot content at render time, so its fluent builder gets away with per-component typed methods. Oriel needs a generic `slot()` because the Vue renderer only draws pre-declared named regions. ADR-0028's Section took the typed-setter route (heading()/description() as plain string props), and no core component currently declares a named region; the generic `slot()` machinery stays for third-party nodes.
- Grid / columns() / columnSpan() / columnOrder() / columnStart() responsive system: SHIPPED (ADR-0028, extended by ADR-0032). The Vue renderer maps a breakpoint-keyed config through literal Tailwind class tables in dist (the host cannot mint classes from runtime JSON), so the vocabulary is bounded at construction: columns 1-12, spans 1-12 or 'full', orders and starts 1-12 or -1 to -12 plus first/last/auto, breakpoints default/sm/md/lg/xl/2xl. Filament emits CSS custom properties consumed by its own stylesheet instead; the mechanism differs, the authoring surface does not.
- Tabs: SHIPPED (ADR-0032). Active-tab state is pure client state, with an opt-in URL parameter for the navigational half. Oriel goes past v5 on one point: v5 auto-activates the first tab holding a validation error but places no marker on any trigger, so a second failing tab stays silent until the first is fixed; Oriel marks every erroring tab as well. Two v5 methods stay out: `deferBadge()` needs a non-navigating server callback Oriel does not define, and `Tab::query()` scopes a table's records rather than laying anything out.
- Wizard still absent. Its per-step validate-before-advance is the hard part: Filament calls server validation synchronously on the same Livewire instance, whereas every Oriel server validation is an Inertia visit. Achievable: partial. Blockers: it needs either client-side rule duplication or the same lightweight non-navigating validation callback `deferBadge()` would want.
- Flex: SHIPPED (ADR-0032), same bounded-vocabulary mechanism as Grid. Table-columns Split/Stack (`Filament\Tables\Columns\Layout`) is a different feature in a different domain and stays open; there is no `Schema\Components\Split` in v5 to match.
- Collapsible Section state: SHIPPED whole (ADR-0028 for the collapse, ADR-0032 for the persistence). v5 stores it in localStorage through Alpine's $persist, so Oriel's localStorage carve-out matches rather than diverges here, unlike the column manager's session-backed state (ADR-0025). Oriel derives the key from the node key or heading plus the page path and sanitizes on load; v5 derives it from an explicit id() else an auto schema key.

## Tables: columns

| Feature | Filament v5 | Oriel | Status |
| --- | --- | --- | --- |
| TextColumn (basic text) | make() with formatStateUsing, date/dateTime/since/time, money/numeric, limit, wrap, tooltip, badge, color, icon, url, action, alignment, weight | make(key) with date/dateTime/numeric formatting plus badge(), color(), alignment(), limit(), wrap(), and tooltip() decorations; no per-cell url/action, weight, or icon beside text | partial |
| IconColumn | IconColumn::make()->boolean(), color-by-state | IconColumn::make()->boolean() with overridable true/false icon and color, icon()/color() by state, size(), and a required accessible label | full |
| ImageColumn | ImageColumn::make()->circular()->size()->stacked() | ImageColumn::make()->circular()->size() as a plain img with required alt() (label default or per-record closure); no stacked() | partial |
| ColorColumn | ColorColumn::make() color swatch, copyable(); NO accessible name of any kind and NO border or ring | ColorColumn::make()->alt()->copyable()->copyMessage() (ADR-0034); always emits an accessible name (the colour value by default) and always draws a ring, both because v5's bare swatch is unnamed and invisible at #ffffff on light or #0a0a0a on dark; copyable() drops row-link eligibility and is refused alongside url()/action() | full |
| ToggleColumn (editable boolean) | inline switch, instant update | ToggleColumn::make()->updateStateUsing($endpoint)->disabled()->rules() (ADR-0033); instant commit as in v5 | full |
| CheckboxColumn (editable boolean) | inline checkbox input, instant update, saves directly (its own source comment notes it bypasses model policies) | No CheckboxColumn class. Oriel's ToggleColumn covers the identical capability, an editable boolean cell committing instantly through updateStateUsing(), and in v5 the two classes differ only in presentation: a checkbox input versus a switch. The capability is covered; the second presentation of it is not | partial |
| SelectColumn (editable select) | inline dropdown, instant update | SelectColumn::make()->options()->placeholder()->selectablePlaceholder()->updateStateUsing() (ADR-0033); static options only, searchable/async deferred | partial |
| TextInputColumn (editable text) | inline text input, commit on blur/Enter (x-model.lazy), no debounce | TextInputColumn::make()->type()->placeholder()->updateStateUsing()->rules() (ADR-0033); same blur/Enter commit, plus Escape-reverts; type() is a bounded set where v5 passes any string through | full |
| sortable() | ->sortable(), optional sortable(query: closure) | ->sortable(bool) on Column base | full |
| searchable() | global plus searchable(isIndividual: true) | ->searchable(bool) flag only | partial |
| label() | ->label(string), key-derived default (kebab, spaces, ucfirst) | ->label(string), same key-derived default applied at serialization, always on the wire | full |
| Dot-path / nested column keys | make('owner.name') for a relation and make('data->title') style JSON access | make('data.title') resolves a path for DISPLAY over a cast JSON attribute or a loaded relation (ADR-0035 amendment DB2); a JSON path is also sortable()/searchable(), compiling to the -> arrow form both SQLite and MySQL run natively, while a relation path is display only and refuses both rather than emitting a two-part column name; no path may be summarized | partial |
| formatStateUsing() | composable alongside separate badge/color/icon slots | single last-write-wins slot (verified v5 parity) with decoration kept in separate wire keys, never folded into the value | full |
| date()/dateTime()/since()/time() | all four plus *Tooltip() variants | date(fmt), dateTime(fmt) only | partial |
| numeric()/money() | numeric() and money() | numeric() only | partial |
| limit()/wrap() | truncate and multi-line wrap | limit() truncate (renderer side) and wrap() | full |
| tooltip() | hover tooltip | tooltip() through the native title attribute; a styled tooltip is deferred | partial |
| badge()/color() | pill wrapper and color prop | badge() pill and color() over the shared color vocabulary | full |
| url()/action() (clickable cell) | link or trigger an Action; BOTH may be set and url silently wins; a cell url nested inside a recordUrl row emits NESTED anchors | Column::url(string\|Closure, bool)/openUrlInNewTab() and Column::action(Action) (ADR-0033); url+action rejected at construction, and anchor precedence makes nested anchors unrepresentable | full |
| alignment() | alignStart/Center/End | alignment() with alignStart()/alignCenter()/alignEnd() | full |
| toggleable() (user visibility) | show/hide dropdown, persisted | toggleable()/toggledHiddenByDefault() with a manager dropdown and persistence (ADR-0025), persisted to the reader's localStorage rather than the server session | full |
| reorderableColumns() (column order) | table-level reorder flag | reorderableColumns() table flag with a per-column fixed() to pin a column to the start edge (ADR-0025), header drag plus an accessible keyboard reorder, persisted to the reader's localStorage; the table-level flag matches Filament exactly, fixed() is an Oriel extension Filament has no equivalent for | full |
| summarizers / aggregates | summarize(Sum/Average/Count/Range), Summarizer::using(), Table::summaries(page:, all:); a page row plus an all-records row; first column may not summarize; Range and using() each cost their own query | Column::summarize(Summarizer\|array) with the same four classes plus Summarizer::using(), and the same two rows and switch (ADR-0034); both rows derive from the ONE filteredQuery the rows do, so filters and search narrow them by construction; ONE combined aggregate select per row where v5 excludes Range from its combined select, so Range costs nothing extra here; also computes on the records() path, which v5 does not support at all | full |
| Layout columns (Split/Stack/Grid/Panel) | Split::make([])->from(breakpoint), Stack::make([])->alignment()/space(1\|2\|3), Grid::make($columns)->schema(), Panel::make([]), plus grow() and collapsible()/collapsed() on the shared base; ANY layout column sets hasColumnsLayout, which drops the whole <table> for a record list and leaves the column manager uninitialised; a Sort by/direction select pair replaces the header affordance; `View::make($blade)` is the fifth class | Split/Stack/Grid/Panel with the same methods (ADR-0034 L1/L2), the breakpoint and space tiers BOUNDED where v5 passes any string through to an undefined class name; the sort control ships; the manager is suppressed outright where v5 leaves a live trigger wired to state it never seeded; the row anchor DESCENDS to the first eligible text child instead of wrapping the tree in an anchor that then nests a second one; seven combinations refused at construction that v5 drops silently, including a duplicate column key. `View` is deliberately absent: a server-named Blade template has no wire representation | full |
| Data source (query vs static records) | records(fn) as alternative to Eloquent | query(Builder) XOR records(array), exclusive-or | full |

API similarity. The methods that do exist are near-identical to Filament: `Column::make(key)`, `->label()`, `->sortable()`, `->searchable()`, TextColumn's `->date()`/`->dateTime()`/`->numeric()`, and the ADR-0024 decorations `->badge()`/`->color()`/`->alignment()`/`->limit()`/`->wrap()`/`->tooltip()`. This confirms the maintainer is deliberately mirroring Filament naming where the capability is architecturally uncontested. The surface now spans TextColumn with value formatting and decoration, IconColumn, and ImageColumn; ColorColumn and the editable columns are the notable remaining gaps.

Divergence rationale and achievability.

- Icon and Image columns. Shipped in ADR-0024 as new Column subclasses emitting a `type` discriminator with matching Vue cell renderers, exactly the serialize-then-render model TextColumn uses. ColorColumn followed the same path in ADR-0034 and the prediction that it was pure additive work held exactly. What the prediction missed is that v5's swatch is both unnamed (no aria-label, no title, no sr-only text) and unringed, so Oriel had to add two things rather than port one; a #ffffff swatch on a light table and #0a0a0a on a dark one are invisible without a ring, and neither axe nor a presence assertion can see that.
- Editable columns (Toggle/Select/TextInput). SHIPPED (ADR-0033), and this entry's original prediction was half right. It was right that Oriel would land on a discrete request-per-edit model with an explicit `{key, column, value}` dispatch, since there is no persistent PHP instance to bind to. It was wrong twice over on the details. First, it assumed the existing action/effects machinery would carry it; in fact an inline edit needed the project's first NON-navigating mutation, because routing every edit through an Inertia visit would re-serialize the whole envelope per flip. Second, it credited Filament with a debounced `wire:model`; v5 actually uses a custom Alpine component with NO debounce at all, committing on the native change event, so Oriel's blur-and-Enter commit is fidelity rather than approximation. The remaining honest divergence is narrower than stated: Oriel refreshes only the edited cell and leaves the rest of the table until the next navigation, where a Livewire round trip re-renders the component. Achievable: shipped.
- Layout columns (Split/Stack/Grid/Panel). SHIPPED (ADR-0034 L1/L2 plus its as-built amendment), and this entry has now been wrong twice in different directions, which is worth keeping visible. It was first wrong to call them pure composition nodes: any layout component sets `hasColumnsLayout`, and a layout column is a second table rendering mode that switches the header, the column manager, and reordering off. Correcting that in ADR-0034 introduced three NEW errors, all found by reading 5.1.1 again before executing. v5 does not merely skip the `<thead>`: it leaves the `<table>` entirely, rendering `<div class="fi-ta-record" role="listitem">` with no cells at all. v5 does NOT lack a sort affordance in this mode; it renders a "Sort by" and direction select pair in its content header, entangled to the same `tableSort` state a header click writes. And the namespace holds five concrete classes, not three: `Grid`, `Panel`, and `View` beside `Split` and `Stack`, plus a `collapsible()`/`collapsed()` disclosure on the shared base that the ADR never mentioned. Four of the five shipped; `View::make($blade)` renders a host Blade file and has no honest wire representation, so it is refused rather than deferred. Oriel diverges in three places, each because v5 discards or malforms something: the breakpoint and space vocabularies are bounded where v5 interpolates any string into a class name nothing defines, the column manager is suppressed where v5 leaves a live trigger wired to state it never seeded, and the row anchor descends to the first eligible text child where v5 wraps the whole tree in an anchor and then nests a second one inside it.
- Summarizers/aggregates. SHIPPED (ADR-0034), and this entry was right that records() needed a second code path, though not about why it mattered: it is not optional, because every fixture in this repo is records()-built, so without it the fixture layer could not describe the feature at all. Two things the entry did not anticipate. The verified v5 scope is TWO rows (a page row plus an all-records row, switchable), not one. And the load-bearing design question turned out not to be the SQL but the invariant: both rows derive from the same filteredQuery the rows are paginated out of, so filters and search narrow them by construction rather than through parallel code. Oriel also folds Range into the single combined select, which v5 cannot, because a summarizer here may declare more than one aggregate expression.
- Per-cell url()/action(). SHIPPED (ADR-0033). It was indeed the same primitive at finer grain: a cell action embeds a whole Action node and reuses the confirm-hoisting and modal machinery unchanged. Oriel goes past v5 on two points, both because v5 discards or malforms something rather than refusing it: setting url() and action() together is rejected at construction where v5 silently drops the action, and anchor precedence moves the row link off a linked cell where v5 emits nested anchors.
- toggleable() visibility and reorderableColumns() ordering. The column manager, recorded in ADR-0025, is shipped. Reordering now matches Filament exactly: a table-level reorderableColumns() flag, with a per-column fixed() to pin a column to the start edge as an Oriel extension (Filament has no per-column pin). The earlier per-column reorderable() model was superseded this session (ADR-0025 table-level amendment). One divergence from Filament stands by design: the reader's order and visibility persist to their localStorage rather than the server session, because Oriel's wire is stateless. Achievable: yes, done. Blockers: none.
- formatStateUsing composability. Resolved in ADR-0024. Value formatting is confirmed as the single last-write-wins slot, verified against Filament v5 source rather than assumed, and decoration (badge, color, alignment, limit, wrap, tooltip) now rides its own wire keys and never folds into the value, so the value transform and the display are separate as they are in Filament.

## Tables: query (filters, sort, search, pagination)

| Feature | Filament v5 | Oriel | Status |
| --- | --- | --- | --- |
| Basic select filter | SelectFilter::make()->options(), optional multiple() | SelectFilter::make()->options()->attribute()->label()->multiple()->default(), whereIn over comma-joined URL values with a per-member whitelist | full |
| SelectFilter with relationship binding | relationship('author','name')->searchable()->preload() | relationship(name, titleAttribute, ?modifyQueryUsing), options preloaded at serialization and applied as whereHas; searchable() popover combobox (client-side) and optionsUrl() async options (applied as bound parameters without the membership whitelist); preload() satisfied by construction (options always preload) | full |
| Custom Filter with arbitrary query closure | Filter::make()->query(fn (Builder $q) => ...) | Filter::make()->query(Closure)->toggle()->default(), the request-time closure evaluated at render and bulk resolution alike with the v5 injections (query, data, state) | full |
| TernaryFilter (true/false/blank) | nullable()->trueLabel()->falseLabel()->placeholder() | nullable(), trueLabel/falseLabel/placeholder with localized defaults, queries(true:/false:/blank:) customization, '1'/'0'/absent URL vocabulary | full |
| QueryBuilder (composable constraint groups) | QueryBuilder::make()->constraints([...]) | none | missing |
| Filter form layout (columns/schema/placement) | filtersFormColumns(), filtersFormSchema(fn), above/below/dropdown | none, fixed layout | missing |
| Persist filters/search/sort/page in session | persistFiltersInSession() etc. | none (state lives in the URL query string by design) | missing |
| Deferred filter application (Apply button) | deferFilters() | deferred by default with a localized Apply button, deferFilters(false) opts into live, chip removal stays immediate (matches the v5 deferred default) | full |
| Column sortable() flag | ->sortable(), optional sortable(query: closure) | ->sortable() consumed by CanSortRecords for ?sort= | partial |
| Default sort | defaultSort('col', direction:'desc') or closure | defaultSort(column, dir) two-arg form | partial |
| Global search across searchable columns | any searchable() plus table-level searchable([...]) extra targets | auto-enabled once any column searchable(); ?search= across those columns, including a JSON dot-path column, which compiles to the -> arrow form (ADR-0035 amendment DB2); no table-level extra targets, and a relation path is not searchable | partial |
| Individual per-column search box | searchable(isIndividual: true) | none | missing |
| Pagination page-size options | paginated([10,25,50,'all'])->defaultPaginationPageOption(25) | perPageOptions([10,25,50])->defaultPerPage(10) via ?per_page= | partial |
| Pagination request contract | internal Livewire state, not a public query-string API | explicit {page,perPage,total,lastPage} shape via ?page=/?per_page= | oriel-only |
| Select-all-matching across pages | 'select all' switches to tracking deselected keys | matchingKeys(Request) plus filteredQuery(Request) endpoints | partial |

API similarity. Oriel covers the load-bearing portion with near-identical shapes: `SelectFilter::make()->options()->multiple()`, `TernaryFilter`, `Filter::query()`, `defaultSort(col, dir)`, and `searchable()`. Three of Filament's four filter families ship (ADR-0030); the remaining gap is the composable QueryBuilder, plus filter form layout and async relationship options. Oriel's most fundamental structural divergence here is correct and necessary: because there is no persistent Livewire component to hold live query state, table state must be fully encoded in the request, so `?sort=`, `?search=`, and `?per_page=` are the public wire contract, and select-all-matching is split into explicit `filteredQuery()` and `matchingKeys()` endpoints.

Divergence rationale and achievability.

- Custom Filter::query(closure). Shipped (ADR-0030): the closure is a request-time closure that runs when the application reconstructs the table, at render and at bulk mode=all resolution, so it never crosses the JSON boundary.
- TernaryFilter. Shipped (ADR-0030), including the nullable mapping and queries() customization.
- QueryBuilder. A large self-contained subsystem (recursive constraint tree, operator classes, nested AND/OR UI). Achievable: partial. Blockers: no hard blocker, but a multi-week feature (recursive JSON shape, a Vue editor tree, a PHP constraint library) disproportionate to current bandwidth.
- Session persistence. Filament serializes component properties into the session via Livewire's lifecycle. Oriel's state is the URL by design, which is the SDUI equivalent (shareable, bookmarkable). Achievable: partial. Blockers: true session persistence is possible as opt-in middleware but cuts against the 'URL is the state' principle.
- deferFilters(). Shipped (ADR-0030) as the default, matching v5's own deferred default; deferFilters(false) opts into live application.
- Relationship-aware filtering. Shipped (ADR-0030) as serialization-preloaded options applied as whereHas; searchable()/async option loading waits on the Select-breadth endpoint contract. Relationship-aware search remains open.

## Tables: actions and selection

| Feature | Filament v5 | Oriel | Status |
| --- | --- | --- | --- |
| Row-level actions (recordActions) | recordActions([Action\|ActionGroup]) | recordActions([]) with {key} placeholder in url()/action() | full |
| Toolbar/table-level actions | toolbarActions() and headerActions(), two slots | toolbarActions() only, one slot | partial |
| Bulk action plus simple action() callback | BulkAction::make()->action(fn(Collection $records)) | BulkAction::make()->action(), post-only | full |
| Bulk action with modal form (bulk-edit) | ->schema([...])->fillForm()->action(fn($data,$records)) | ->schema([...])->action(), form data merged with the selection envelope (ADR-0026); fillForm() prefill from the selection deferred | partial |
| Bulk action requiresConfirmation | ->requiresConfirmation() | supported | full |
| ActionGroup for row actions | ActionGroup::make([...]) inside recordActions() | supported | full |
| Grouped bulk actions (dropdown/sections) | BulkActionGroup::make([...]) or groupedBulkActions() | render as labelled menu sections | full |
| Selection enabled by presence of a bulk action | automatic | automatic, implicit from BulkAction presence | full |
| Force selection without any bulk action | selectable() plus accessSelectedRecords() | none | missing |
| Selection persists across pagination | internal key tracking | persists by design (ADR-0022) | full |
| Selection clears on search/filter change | not documented as automatic | clears by explicit design | oriel-only |
| Select-all-matching across all pages | switches to tracking deselected keys | {mode:'all', deselected:[]} | full |
| Prevent cross-page select-all | selectCurrentPageOnly() | none | missing |
| Per-row selectability predicate | checkIfRecordIsSelectableUsing(fn) | none | missing |
| Deselect records after completion | deselectRecordsAfterCompletion() | none | missing |
| Per-record authorization in bulk action | authorizeIndividualRecords('ability') | none (write it manually in action()) | missing |
| Chunked processing of large selections | chunkSelectedRecords(250) plus LazyCollection | none (use Eloquent chunk() manually) | missing |

API similarity. This domain is a close structural mirror. `recordActions()`, `toolbarActions()`, `ActionGroup`, `BulkAction`, and `requiresConfirmation()` match Filament v5 almost verbatim (all three action slots confirmed live in the v5.x docs). Notably, Oriel's select-all-matching wire format (a `mode` plus a deselected-keys list) independently converges on the same efficient design Filament uses internally, which flips from tracking selected keys to tracking deselected keys once 'select all' is clicked.

Divergence rationale and achievability.

- BulkAction form modal. Shipped in ADR-0026. schema() no longer throws: a BulkAction inherits the Action modal rules, so a schema'd bulk action opens the modal on its defaults with no round trip, and on submit the form data merges with the selection envelope in one body, guarded at construction so a field cannot shadow records, mode, or deselected. The one piece still deferred is fillForm() prefill from the selected records: Filament re-renders the schema against the live selection, which Oriel's stateless wire would resolve through a new selection-carrying GET, so for now the bulk form opens on its schema defaults. Achievable: yes, shipped; selection-aware prefill is a scoped follow-up. Blockers: none for the form modal itself.
- No headerActions() distinct slot. Filament renders two chrome regions; Oriel has one. Achievable: yes. Blockers: none, just a second named slot plus a second Vue render region.
- authorizeIndividualRecords / chunkSelectedRecords / selectCurrentPageOnly / checkIfRecordIsSelectableUsing / deselectRecordsAfterCompletion. All are convenience sugar over primitives Oriel already has (controller-side authorization, Eloquent chunk(), a client selection store, per-row serialized booleans, a clearSelection response flag). Achievable: yes for all. Blockers: none, additive.

## Actions and modals

| Feature | Filament v5 | Oriel | Status |
| --- | --- | --- | --- |
| Basic clickable action (label, url, action, color, disabled) | Action::make()->label()->url()/->action(Closure)->color()->disabled() | Action::make($label)->url() XOR ->action($endpoint)->color()->disabled()->method() | full |
| Confirmation modal (forbidden with url()) | ->requiresConfirmation() | ->requiresConfirmation(), same restriction | full |
| Modal heading/description/submit-cancel labels | modalHeading()/modalDescription()/modalSubmitActionLabel()/modalCancelActionLabel() | same four, folded into one 'modal' prop | full |
| Inline form fields inside the modal | ->schema([...]) backed by a persistent Livewire component | ->schema(array) requires ->action(POST endpoint), submitted as a fresh POST | partial |
| Modal width via shared tokens | ->modalWidth(Width::FiveExtraLarge) | ->modalWidth(Width enum), same token set | full |
| Slide-over dialog | ->slideOver() | none | missing |
| Arbitrary custom modal body | ->modalContent(view(...)) | none, schema()-driven forms only | missing |
| Extra modal footer actions | ->extraModalFooterActions([...]) | none | missing |
| Close ancestor modal on nested action | ->cancelParentActions() | not a fluent method (Effect::closeModal/closeAllModals exists to build it) | partial |
| Disable close-on-backdrop | ->closeModalByClickingAway(false) | none | missing |
| Group actions into a dropdown | ActionGroup::make([...]) with arbitrary nesting | ActionGroup with one level of nested group-as-section | partial |
| Prefill form before opening | ->fillForm([...]) / ->mountUsing() in-process | ->prefill(bool\|string\|Closure) triggers a real GET round-trip | partial |
| Keep-modal-open after submit | CreateAction::createAnother() only | ->keepOpen() generic on any action | oriel-only |
| Action lifecycle hooks | beforeFormFilled()/afterFormValidated()/before()/after() | none (the handler IS the action) | missing |
| Automatic success/failure notification | ->successNotification()/successNotificationTitle() | Effect::flashed() called explicitly | partial |
| Server-instructed client commands | Livewire dispatch plus Notification::send() | Effect channel (openModal/closeModal/closeAllModals/send) on the Inertia response | partial |
| Open link in a new tab | ->openUrlInNewTab | ->openUrlInNewTab | full |

API similarity. The common path reads as a near drop-in port: `Action::make()`, `requiresConfirmation()`, the four modal-text methods, `modalWidth()` against the identical Width token set, `url()`, `openUrlInNewTab`, `color()`, `disabled()`, and `ActionGroup` as a dropdown container. Two shapes diverge for one root reason. Filament's `Action::action(Closure)` runs against a live component sharing its state; Oriel's `action($endpoint)` is a POST URL to a stateless controller. Likewise `fillForm()`/`mountUsing()` run in-process, while Oriel's `prefill()` is an actual GET fetch. Oriel also separates action identity from label less than Filament: `Action::make($label)` appears to take the label directly, where Filament's `make($name)` is a stable programmatic name and `label()` overrides display.

Divergence rationale and achievability.

- action() as a closure vs a POST endpoint. Filament's closure closes over live component state. Oriel has none, so the handler must be an addressable stateless endpoint. Achievable: partial. Blockers: you can auto-register a route for ergonomics but never close over arbitrary in-request PHP state.
- fillForm()/mountUsing() vs prefill() GET round-trip. Removing the round-trip would mean embedding every possible prefill payload in the initial load (defeats lazy loading) or a persistent channel Oriel lacks. Achievable: partial. Blockers: the GET fetch is the correct SDUI-shaped answer, just slower.
- modalContent() arbitrary body. The Vue renderer only knows finite node types; arbitrary server HTML means v-html (styling/SSR/XSS problems) or a purpose-built sanitized-content node. Achievable: partial. Blockers: needs a security-reviewed escape-hatch node.
- Lifecycle hooks. Filament's hooks exist so multiple things can tap one shared component's mount/validate/save cycle. Oriel's `action()` already is the handler, so before/after are just earlier/later lines. Achievable: no. Blockers: the abstraction has no architectural need in a stateless-endpoint model.
- Effect channel vs Livewire dispatch. Oriel collapses Filament's several dispatch mechanisms into one typed envelope on the Inertia response. Achievable: yes (already built). Blockers: none; arguably cleaner than Filament's three dispatch variants.
- ActionGroup nesting depth, slideOver(), extraModalFooterActions(), cancelParentActions() as a method, closeModalByClickingAway(). All not-yet-built on top of existing primitives (the modal prop, the Effect channel, the action-group node). Achievable: yes. Blockers: none.

## Forms: fields

| Feature | Filament v5 | Oriel | Status |
| --- | --- | --- | --- |
| TextInput | type variants, prefix/suffix, prefixIcon/suffixIcon, mask(), maxLength/minLength | make(name), name(), helperText, disabled, required, live | partial |
| Textarea | rows(), cols(), autosize() | Textarea(rows) only | partial |
| Select (static options) | options(array\|Closure), default() | options(map\|list\|pairs), default() | full |
| Select searchable/async | searchable(), getSearchResultsUsing(), getOptionLabelUsing() | searchable() combobox with client-side filtering; optionsUrl() async contract (read-only ?search= GET returning {value,label} pairs, min-chars 1, searchDebounce() 1000ms default, optionsLimit() 50 default); getSearchResultsUsing()/getOptionLabelUsing()/getOptionLabelsUsing() on resource-owned schemas via the resource options route; searchable(['cols']) multi-column search, searchLabels()/searchValues(), allowHtml() deferred | partial |
| Select multiple() | multiple() array state | multiple() array state per the ADR-0027 compound contract, chips combobox (per-chip remove, Backspace, suggestion-only Enter), list default guarded | full |
| Select relationship() | relationship(name, titleAttribute, modifyQueryUsing) | relationship(name, titleAttribute, ?modifyQueryUsing) preloaded at serialization through Form::model()/table model context, optionsLimit() cap with the selectedOptions edit-value guarantee, auto async endpoint when searchable on a resource; preload() as a lazy/eager switch not shipped (preload is by construction) | partial |
| Select createOptionForm() | nested sub-form modal to create a related record | none | missing |
| Checkbox | inline(), accepted() | Checkbox (basic) | partial |
| Toggle | onIcon/offIcon, onColor/offColor | Toggle (basic) | partial |
| Radio | options(), descriptions(), boolean(), inline() | options(map\|list\|pairs\|Closure) via the shared normalizer, descriptions(), inline(), boolean() (Yes/No sugar emitting the integer options 1 and 0) | full |
| CheckboxList | options(), searchable(), bulkToggleable() | options() (same shapes as Radio), columns(); searchable() and bulkToggleable() deferred | partial |
| DatePicker | format(), minDate/maxDate, native() | native() flag (true renders a native `<input type=date>`, false a vendored calendar), minDate()/maxDate(), displayFormat() (calendar only, inert on native), captionLayout() opting the calendar caption into month and year dropdowns, a component-scoped color-scheme so the native picker chrome follows the app theme, and an always-present decorative calendar icon on the calendar trigger (an Oriel extension; Filament's icons are opt-in affixes); wire value always an ISO Y-m-d string regardless of rendering; format() storage-format deferred | partial |
| DateTimePicker/TimePicker | format(), minDate/maxDate, native() | none | missing |
| FileUpload | disk(), directory(), multiple(), image(), direct-to-S3 | none | missing |
| RichEditor | Tiptap WYSIWYG, toolbarButtons() | none | missing |
| MarkdownEditor | markdown WYSIWYG | none | missing |
| Repeater | addAction(), reorderable(), collapsible(), min/maxItems | none | missing |
| Builder | block-based repeater | none | missing |
| TagsInput | suggestions(), separator() | suggestions() rendered as a filtered listbox anchored to the input (arrow-key roving, free text preserved on a plain Enter or comma), plus the Oriel showSuggestionsWhenEmpty() extension; always an array-of-strings wire value; separator() string storage deferred | partial |
| KeyValue | editable key-value pairs | keyLabel()/valueLabel()/addActionLabel() with translated fallbacks, reorderable(), a client-side duplicate-key block; editableKeys(), addable(), and deletable() deferred | partial |
| ColorPicker | HEX/RGB/HSL with alpha | none | missing |
| Hidden | dehydrated value with no UI | none | missing |
| live()/reactive updates | live(onBlur) plus afterStateUpdated with $set/$get, full re-render | live() = Inertia Precognition on-blur validation only | partial |
| disabled() | disabled(bool\|Closure) | disabled(bool\|Closure) | partial |
| required() | also auto-derives a Laravel validation rule | UI-only asterisk; requirement enforced in FormRequest | partial |
| helperText() | helperText(string\|Closure) | helperText | full |
| default() | default(mixed\|Closure) | Select has default(); not confirmed on all fields | partial |
| rules()/validationAttribute() | attaches Laravel Rule objects to the field | none, validation lives in FormRequest | missing |
| dehydrated()/dehydrateStateUsing() | controls state at save time | none, handled controller-side | missing |
| visible()/hidden() | conditional via bool or Closure with $get | none | missing |
| columnSpan()/layout grouping | columnSpan(), columnSpanFull(), Grid/Section | columnSpan()/columnSpanFull() plus Grid/Section/Fieldset shipped (ADR-0028); columnOrder absent | partial |
| Form container | Schema bound to a Livewire $data, wire:submit | Form::make(action) with action/method/id/submitLabel/resetOnSuccess | partial |

API similarity. Oriel covers a genuinely minimal slice (TextInput, Textarea, Select with static options, Checkbox, Toggle, plus DatePicker, Radio, CheckboxList, TagsInput, and KeyValue shipped in ADR-0027), sharing Filament's exact static-factory fluent-builder convention (`::make(name)` then chained methods). Beyond that shape the two diverge sharply, for one root reason: Filament's fields are live objects inside a persistent Livewire component that can be interrogated and mutated across unlimited round-trips, so it layers cross-field reactivity (`afterStateUpdated`, `$get`/`$set`, `visible(Closure)`), validation ownership (`rules()`, `dehydrateStateUsing()`), and relationship-aware options (`relationship()`, `createOptionForm()`) directly onto the field. Oriel's fields are serialized once per visit and deliberately keep the Laravel FormRequest as the sole validation authority, so `live()` is consciously scoped to an on-blur Precognition check, not a general reactivity primitive.

Divergence rationale and achievability.

- live() semantics. Exact Filament semantics (PHP closures with server access at typing time) cannot be replicated without a persistent component. A declarative 'when X changes patch Y' rules engine evaluated client-side is architecturally consistent but unbuilt. Achievable: partial. Blockers: a live server object to consult, or a new Vue rules engine.
- Select relationship()/createOptionForm(). Async/searchable options are achievable (a searchable() flag serializing an endpoint, Vue firing debounced requests). createOptionForm() needs new modal-to-field wiring to merge a created record's id back into parent state. Achievable: partial. Blockers: none for async options; createOptionForm is a nontrivial net-new feature.
- Field-level rules()/dehydrateStateUsing(). A deliberate design choice, not a blocker: Oriel treats FormRequest as the single source of truth to avoid two sources of truth. Achievable: yes. Blockers: none architectural; full rules() parity is declined by design to avoid duplication.
- visible()/hidden() conditional fields. Static visible(bool) is trivial; dynamic visible(fn ($get)) needs a serializable expression the Vue side can evaluate (no PHP closures cross Inertia) or a per-keystroke round-trip. Achievable: partial. Blockers: the declarative-expression path is buildable, the round-trip path conflicts with low-chatter design.
- Advanced field types. DatePicker, Radio, CheckboxList, TagsInput, and KeyValue shipped in ADR-0027, each a new Vue leaf plus a PHP builder, the same serialize-then-render model TextColumn uses. ColorPicker is the one pure-display leaf left in the same shape. FileUpload needs binary-transport plumbing the JSON protocol does not carry. Repeater/Builder need a recursive, variable-length node representation with index-stable validation-error mapping. Achievable: yes, done for the five ADR-0027 leaves and the same for ColorPicker; partial-to-hard for FileUpload and Repeater. Blockers: none for leaves; new upload plumbing and a recursive node shape respectively.

## Notifications

| Feature | Filament v5 | Oriel | Status |
| --- | --- | --- | --- |
| Flash/toast (title, body, status, duration) | Notification::make()->title()->body()->success()/danger()/warning()/info()->duration()->send() | same fluent chain, flashed to oriel::notifications, shared via Inertia prop, rendered by vue-sonner | full |
| Persistent / non-dismissing | ->persistent() | persistent() riding the duration field as the same 'persistent' sentinel v5 uses, plus seconds() (ADR-0035 N1a) | full |
| Custom icon | ->icon('heroicon-o-...') | icon() resolved through the ADR-0024 curated lucide registry, unknown names tolerated; a status still implies its own icon as in v5 (ADR-0035 N1c) | partial |
| Icon color | ->iconColor() | iconColor(), defaulting to the status colour exactly as v5's getBaseIconColor() ?? getStatus(); with no icon() it resolves the status's own registered glyph, since the toaster's built-in glyph cannot be recoloured | full |
| Custom/predictable ID | Notification::make('greeting') | Notification::make(?string $id) as in v5; a repeat of an id UPDATES its toast in place (ADR-0035 N1b, labelled BREAKING) and an identical repeat is skipped; no close-by-id API back to PHP | partial |
| Notification actions (buttons) | ->actions([Action::make()->button()->url()/->markAsRead()]) | actions() embedding real Action nodes, capped at two, refusing a modal form; url/action/color/confirm all inherited from OrielAction, button()/link() added, the toast stamping v5's link default; dismisses on dispatch; markAsRead()/markAsUnread() skipped as meaningless without database notifications (ADR-0035 N3) | partial |
| Database notifications (unread, mark read) | sendToDatabase(), Panel::databaseNotifications() | sendToDatabase(recipients) taking a model, an array, or a collection, over Laravel's own notifications table, with a documented stored-payload contract (id dropped, duration forced to persistent, data->format stamped as v5 stamps its own); no Oriel migration, because Laravel owns that table; the reader is composed from shipped builders and documented in full as THE pattern rather than shipped as an API (ADR-0035 N5, built in the amendment) | partial |
| Notification bell in the app shell | Panel::databaseNotifications() renders a topbar bell with an unread badge and a 30s-polling Livewire modal | none, and rejected rather than deferred: a bell lives in the application shell, outside any envelope, and Oriel has never had a shell, panels, or navigation; the docs show the app-level pattern (a shared unread count plus a badge in the host's own layout) and the playground demos it | missing |
| Actions replayed from a stored notification | Action::markAsRead()/markAsUnread(), stored whole via Action::toArray() and rehydrated by fromDatabase() | refused at construction: sendToDatabase() throws on a notification carrying actions, because the documented reader is a Table, whose actions are declared on the table rather than read per row from a payload, so a stored action would be bytes nothing renders | missing |
| Real-time / broadcast (websockets) | broadcast(), Echo plus Pusher/Reverb; DatabaseNotificationsSent is a ShouldBroadcast event sendToDatabase() can dispatch per recipient | none, and out of scope for an architectural reason recorded in ADR-0035 N5: the client is hydrated per visit, so a pushed event needs a connection outliving the page lifecycle. Oriel's sendToDatabase() therefore omits v5's second isEventDispatched argument rather than shipping it inert; an application that wants broadcast writes to the same table through Laravel's own channel | missing |
| Global default configuration | not surfaced at Notification::make() level | configureUsing() macro for app-wide defaults | oriel-only |
| Delivery independent of request lifecycle | full Laravel Notification integration (via(), toMail(), queueable, Notifiable) | partial: sendToDatabase() goes through Laravel's own sender and Notifiable, so a stored notification outlives the request, and toDatabase() returns a real Illuminate notification an application can dispatch itself; mail, queueing, and any other channel stay Laravel's to write | partial |

API similarity. For basic flash/toast, Oriel is a near 1:1 mirror. `Notification::make()->title()->body()->success()/warning()/danger()/info()->duration()->send()` reads almost identically in both, and both use a session-flash transport under the hood (Filament for Livewire/Alpine to render, Oriel flashed to a named channel that the service provider shares as an Inertia prop for vue-sonner). The shapes diverge where Oriel exposes an explicit public `toArray()` wire contract (`{id, title, body?, status?, duration?}`) that Filament does not surface at this level, and where Filament integrates with Laravel's broader Notification ecosystem (channels, Notifiable) that Oriel has no counterpart for.

Divergence rationale and achievability.

- Notification actions: SHIPPED in ADR-0035 N3. The earlier assessment ("a flashed value has no slot to embed an action node") was wrong about the difficulty: the payload simply carries the node, and the renderer reuses OrielAction, so confirmation hoisting, colour, disabled state, and the Inertia dispatch all arrived unchanged. What remains unported is markAsRead()/markAsUnread(), which are meaningless without database notifications.
- Database notifications: SHIPPED in the ADR-0035 amendment, and the shape N5 decided held up exactly. The writer is a sendToDatabase() over Laravel's own notifications table with no Oriel migration, and the reader turned out to need nothing new beyond dot-path column keys: a Table over the scoped relation, a nullable ternary on read_at, mark-as-read as a bulk action, mark-all as a toolbar action, and the unread count as a page prop. It is documented as THE pattern rather than shipped as an API, mirroring the ADR-0029 finding that a Resource is protocol-invisible composition. What remains genuinely missing is the bell and the per-notification stored actions, both listed as their own rows above with the reasons they are refused rather than deferred. Achievable: yes, done. Blockers: none.
- Dot-path column keys: SHIPPED in the same amendment, as the one core feature the reader needed. Everything worth showing in a notification lives inside the JSON `data` column, and a column key was previously a flat attribute name. The display half is data_get; the query half compiles a path to the -> arrow form, which Laravel's grammar routes through json_extract on both SQLite and MySQL. The honest limit is that only a JSON path is queryable: a relation path displays fine and has no SQL translation without a join, so it refuses sortable()/searchable() instead of compiling into a two-part column name and failing at the driver. This also unblocks relationship columns and JSON columns generally.
- No broadcast/real-time. Filament assumes a long-lived Livewire component on an Echo channel, and its own database reader leans on that twice over: a 30-second wire:poll plus an optional Echo listener. Oriel's Vue app is hydrated fresh per visit, so a server-pushed event needs an independent, page-lifecycle-agnostic websocket client. The consequence for the shipped reader is stated rather than hidden: it shows what was there when the page rendered, and the app-level unread badge refreshes on every Inertia visit because it is an ordinary shared prop, which covers the common case without polling anything. Achievable: partial. Blockers: real ongoing architectural surface (connection/auth/reconnection across route changes) rather than a field addition.
- icon()/iconColor() and persistent(): SHIPPED in ADR-0035 N1. The assessment held up exactly: they were missing payload fields, and persistent() is the duration sentinel v5 uses.

## Pages and panels

| Feature | Filament v5 | Oriel | Status |
| --- | --- | --- | --- |
| Basic page definition | extends Pages\Page; content(Schema): Schema wraps form/infolist | abstract Page; content(): array, auto-wrapped in Stack::make()->gap(6) | partial |
| Page title convention | static $title / getTitle() humanized fallback | static $title / getTitle() falls back to Str::headline(class_basename) | full |
| Routing/binding | owned by Panel, pages auto-registered via getPages() | plain Route::get('/x', XPage::class) invokable controller; a Resource registers its six named routes via Resource::routes() from the app's routes file, with getUrl() for page links (ADR-0029) | partial |
| Custom Blade/view escape hatch | $view override to raw Blade | extraProps() adds Inertia data; no template escape hatch (no Blade layer) | partial |
| Resources (List/Create/Edit/View scaffolding) | abstract Resource with form()/table()/infolist()/getPages() | abstract Resource ($model, form(Form): Form, table(Table): Table, getPages(), getUrl(), v5 label/slug/title derivations, resolveRecord(), mutateFormDataBefore Fill/Create/Save + handleRecordCreation/Update hooks, Form::fill from the record); index-only "simple" resources by omitting getPages() entries, with the FormRequest guard and list defaults scoped to the declared pages, and getTable() as the shared-table accessor for bulk routes (ADR-0029 amendment); validation via app FormRequests ($storeRequest/$updateRequest, an Oriel extension); deferred: View page + infolist, RelationManagers, soft-delete resolution sugar, record-title attributes, scaffolding command (ADR-0029) | partial |
| RelationManagers | nested relation CRUD tables on a parent page | none | missing |
| Panel builder (multi-panel) | Panel::make()->id()->path()->resources()->pages()->widgets() | none | missing |
| Navigation/sidebar | $navigationLabel/$navigationIcon/$navigationSort plus NavigationBuilder | none | missing |
| Dashboard + Widgets | Dashboard page plus StatsOverview/Chart/Table widgets | none | missing |
| Multi-tenancy | Panel::tenant() plus FilamentUser/HasTenants | none | missing |
| Authorization / roles | FilamentUser::canAccessPanel() plus auto-detected Laravel Model Policies per Resource (and Action::authorize('ability') for individual actions) | none, standard Laravel middleware/policies | missing |
| Global search | cross-Resource command palette | none | missing |
| User menu / plugins | Panel::userMenuItems(), plugins([...]) | none | missing |

API similarity. Oriel and Filament agree at the atomic level (both define a page as a class exposing a `content()`-style method that declaratively composes children, and both fall back to a humanized class name for the title) and now at the Resource level: ADR-0029 mirrors the v5 anatomy ($model, form(), table(), getPages(), getUrl(), resolveRecord(), the mutate/handle hooks, the label/slug/title derivations) reshaped for the substrate, with routing owned by the app's routes file and validation by app FormRequests instead of a Panel. What Filament builds above that (the Panel builder, RelationManagers, navigation, Dashboard plus Widgets, global search, the user-menu and plugin ecosystem) remains absent. Oriel binds a page as a plain invokable controller on a normal Laravel route (`__invoke(Request)`), then calls `Inertia::render()` with the serialized node tree; there is no Panel that owns a URL namespace, auth guard, or app shell.

Divergence rationale and achievability.

- Panel builder / app shell. Filament's Panel gives Livewire and Blade a PHP-owned stateful shell (layout, sidebar, auth context) across full-page component swaps. Inertia's persistent Vue layout and client router already own that job on the frontend, so a faithful Panel port would duplicate responsibility across the PHP/Vue boundary. Achievable: partial. Blockers: a thin routing-sugar registry is fine; replicating Filament's full Panel grows a competing app-shell the SDUI split is designed to avoid.
- Resources plus RelationManagers. ADR-0029 shipped Resources as pure PHP composition: one abstract class serving List, Create, and Edit through three generic shipped page classes resolved from a route default, with a zero wire delta, confirming the no-SDUI-blocker reading. View/infolist stays its own future subsystem. RelationManagers still need a nested-table node type (additive). Achievable: yes (proven for the CRUD trio). Blockers: none specific to SDUI.
- Dashboard plus Widgets. A widget is a reusable component subtree; a WidgetPage plus stat/chart/table node types is additive. Achievable: yes. Blockers: none.
- Navigation/sidebar. Genuinely in tension with the split: sidebar chrome is persistent shell state that naturally lives in the Vue layout, not in PHP nodes re-sent per request. Achievable: partial. Blockers: adding a NavigationItem node re-introduces a PHP-owned global shell the minimalist Page design has avoided.
- Multi-tenancy. Filament's one-line ->tenant() requires a Panel that owns a URL namespace to retroactively scope every route. Oriel has plain routes, so tenancy is achievable per app with standard Laravel (route-model-binding, global scopes, middleware) but not with Filament's framework-owned ergonomics. Achievable: partial. Blockers: no Panel to own routing.
- Authorization. Filament v5 does not use a per-Resource authorize() builder; it auto-detects standard Laravel Model Policies (viewAny, view, create, update, delete, and so on) and scopes the fluent authorize('ability') to individual Actions. Oriel reaches the same outcome with those same policies plus route middleware on the developer's routes, so this is a naming and wiring difference, not a capability gap. Achievable: yes. Blockers: none.
- Global search. Needs a Resource-like registry of searchable models before it can enumerate anything. The Resource abstraction now exists (ADR-0029), so the upstream dependency is resolved; what remains is the registry and palette design. Achievable: partial. Blockers: none upstream any longer, unbuilt.

## API idioms (make / configureUsing / closures)

| Feature | Filament v5 | Oriel | Status |
| --- | --- | --- | --- |
| Fluent ::make() static factory | universal across Actions, Forms, Tables, Schemas, Widgets | Component::make(), same idiom | full |
| configureUsing() global per-type defaults | static configureUsing(Closure) per class in a provider boot() | Configurable trait: configureUsing(Closure)/flushConfiguration() | full |
| visible()/hidden() with Closures | visible(fn) / hidden(bool\|Closure) plus hiddenOn/visibleOn(Operation) | visible()/hidden() with Closures; Operation-enum sugar not confirmed | partial |
| Closure utility injection (reflection param resolution) | named/typed params ($get, $set, $record, $livewire, $state) resolved by reflection | EvaluatesClosures::evaluate(): named arg -> type -> container -> default -> null | partial |
| $get/$set live reactive field access | Get/Set objects backed by persistent Livewire state | none, no persistent server component to back it | missing |
| $livewire full component injection | injects the entire stateful component instance | none, architecturally blocked | missing |
| Serialization-time / build-time closure evaluation | implicit in Livewire's render cycle, possibly many times per page | ADR-0017: explicit serialization-time evaluation, once per build | full |
| Localization of chrome/labels | trans()/__() throughout | chrome() -> trans('oriel::...') with English fallback | full |
| Theming / design tokens | Tailwind theming, CSS custom properties, palette config | single-import CSS entry, palette (ADR-0010) | full |
| mountUsing / before-after lifecycle hooks | fire across a continuous Livewire lifecycle | only build-time and round-trip hook points exist | partial |
| Trait composition (HasLabel etc.) | trait-based mixins across component classes | HasLabel/HasPlaceholder traits explicitly composed | full |

API similarity. On the surface this is a close, deliberate port of Filament's most portable conventions: the `::make()` fluent factory, the `configureUsing()` global-default pattern, `visible()`/`hidden()` closures, and, most notably, Filament's reflection-based utility injection, which Oriel reproduces almost verbatim in `EvaluatesClosures::evaluate()` (named arg, then type match, then container, then declared default, then null). ADR-0017's explicit serialization-time evaluation is arguably a more disciplined version of what Filament does implicitly during Blade's render cycle.

Divergence rationale and achievability.

- $get/$set live reactive field access. Filament's Get/Set are backed by a persistent Livewire instance queried and mutated mid-request. Oriel could offer a build-time Get-like helper that reads already-serialized sibling values from the current tree, but a true $set that pushes into a rendered Vue tree without a round-trip is blocked. Achievable: partial. Blockers: no live server object per session; a real $set must go through a fresh Inertia request or a client-only Vue store, a different mechanism.
- $livewire full-component injection. Requires a durable, request-spanning server object (Livewire's core mechanism). Achievable: no. Blockers: Oriel is stateless-per-request on the PHP side by design; providing this would mean adopting Livewire itself.
- Operation-enum sugar (hiddenOn/visibleOn) and continuous-lifecycle hooks. Convenience wrappers, not blockers. Oriel could add an Operation enum plus hiddenOn()/visibleOn() over the existing evaluate() machinery, and it already supports build-time and post-round-trip hook points. Achievable: yes for the sugar. Blockers: none; only mid-stream in-page lifecycle hooks are impossible because no continuous page load exists server-side.

## Intentional divergences and why

The following are deliberate architectural choices, not backlog gaps. They follow from Oriel being SDUI plus Inertia plus Vue rather than Livewire plus Blade, and in several cases Oriel's answer is arguably cleaner than Filament's.

- State lives in the URL, not a session-bound component. Because there is no persistent Livewire instance, table state is fully encoded in `?sort=`, `?search=`, and `?per_page=`, which are the public wire contract. This yields shareable, bookmarkable links for free and is the SDUI equivalent of Filament's session persistence. The trade-off (a bare URL resets to defaults) is accepted by design.
- `action()` is a POST endpoint, not a closure. With no live component to close over, running server code on click means pointing at an addressable stateless handler. The handler is the single point of control, so `before`/`after` lifecycle hooks are just sequential code rather than framework hooks.
- `prefill()` is an explicit GET round-trip, not in-process `fillForm()`. Getting server data into a modal before it opens requires a network fetch when the trigger lives in a separately rendered Vue tree. Embedding all prefill payloads up front would defeat lazy loading.
- The Effect channel unifies Filament's several dispatch mechanisms. `openModal`/`closeModal`/`closeAllModals`/`flashed`/`send` ride along as one typed envelope on the Inertia response, replacing Livewire's dispatch, dispatchSelf, dispatchTo, and Notification::send() with a single primitive.
- Validation lives in the FormRequest, not on the field. Keeping the field builder purely presentational avoids two competing sources of truth. `required()` and `live()` are documented as UI-only affordances with the FormRequest as the authority.
- Serialization-time closure evaluation (ADR-0017). Closures are evaluated exactly once per PHP build into the JSON tree, a deliberate, documented contract rather than Blade's implicit, potentially-repeated render-time evaluation.
- No PHP-side Panel or navigation shell. The persistent app shell (layout, router, sidebar state) is owned by the Vue layer via Inertia's persistent layouts, so mirroring Filament's Panel would duplicate responsibility across the boundary.
- `slot()` as a generic named-region primitive. Rather than per-component typed setters plus Blade slots, Oriel exposes one generic `slot(name, array)` because every drawable region must be a pre-declared JSON key.
- Oriel ahead of Filament in two small places: `keepOpen()` generalizes Filament's CreateAction-only 'create another' to any action, and `Notification::make()` applies a global `configureUsing()` default hook Filament does not document at that level.

## Achievable Filament-like APIs (roadmap candidates)

These have no SDUI/Inertia blocker. They are additive PHP and Vue work, gated by single-maintainer bandwidth.

| API | Domain | Achievability | Note |
| --- | --- | --- | --- |
| Flex node plus columnOrder/columnStart | schema-layout | yes | SHIPPED (ADR-0032). Grid/Fieldset/columnSpan shipped (ADR-0028); the rest rode the same literal class-table mechanism |
| Tabs node | schema-layout | yes | SHIPPED (ADR-0032). Pure client-side active-tab state, plus the hidden-tab error contract |
| Collapsible Section persistence | schema-layout | yes | SHIPPED (ADR-0032). Client-only collapse shipped (ADR-0028); cross-visit persistence rode the ADR-0025 localStorage carve-out |
| Typed slot convenience wrappers | schema-layout | yes | Section::heading()/description() shipped as string props (ADR-0028); footer/aside regions open |
| IconColumn, ImageColumn, ColorColumn | tables-columns | yes | New Column subclasses plus Vue components |
| Layout columns (Split/Stack/Grid/Panel) | tables-columns | yes | SHIPPED (ADR-0034 L1/L2). Not container nodes and not the same shape as existing children, which this line got wrong twice over: they are a second table RENDERING MODE that drops the table element entirely, and they are their own class hierarchy rather than Column subclasses |
| Summarizers/aggregates | tables-columns | yes | SQL in query() mode; collection path for records() |
| Per-cell url()/action() | tables-columns | yes | SHIPPED (ADR-0033). Reused the action machinery as predicted; adds a construction guard and anchor precedence that v5 lacks |
| Separate format vs badge/color/icon slots | tables-columns | yes | Refactor of the single formatStateUsing slot |
| Custom Filter::query(), TernaryFilter | tables-query | yes | Only name/value cross the JSON boundary |
| Sort composition over an ordered base query | tables-query | yes | FILED 2026-07-26, unbuilt. `serializeQuery()` APPENDS its `orderBy`, so a base query that already carries an `ORDER BY` (Laravel's own `notifications()` relation applies `->latest()`) silently demotes the reader's chosen sort to a tiebreaker: the column header flips, the arrow moves, and the rows do not. Every table in the playground works around it by hand with `->reorder()`. Would unblock handing Oriel any ordered relation or scope without the author having to know this, and the honest options are a documented contract (the table owns ordering, so it reorders) or an explicit `->preserveBaseOrder()` opt-out |
| `recordUrl()` placeholder substitution | tables-query | yes | SHIPPED (ADR-0017 amendment 2026-07-26). Both halves of the filed fix landed: the string form now substitutes `{key}` server side in `withRecordUrl()`, and `PlaceholderScope::Row` refuses any other placeholder at registration for a literal and at serialization for the string a closure resolves to. The encoding was matched to the renderer's `encodeURIComponent` rather than left as plain `rawurlencode`, so the two spellings agree on the five sub-delimiters too |
| `->jsonPath()` explicit opt-in for custom casts | tables-columns | yes | FILED 2026-07-26, unbuilt. Dot-path keys (ADR-0035 amendment DB2) decide JSON-vs-relation by INFERENCE from the head segment's cast, so a custom cast that happens to wrap JSON is not recognised and its path silently degrades to display-only, refusing `sortable()`/`searchable()`. An explicit `->jsonPath()` would let an author declare the intent the inference cannot see. Would unblock sorting and searching over any custom-cast JSON attribute, and it is additive: inference stays the default |
| deferFilters() Apply button | tables-query | yes | Client-side buffering |
| Relationship-aware filter/search | tables-query | yes | whereHas in filteredQuery() |
| headerActions() second slot | tables-actions | yes | Second named slot plus render region |
| selectCurrentPageOnly / checkIfRecordIsSelectableUsing / deselectRecordsAfterCompletion / authorizeIndividualRecords / chunkSelectedRecords | tables-actions | yes | Sugar over existing primitives |
| slideOver(), extraModalFooterActions(), cancelParentActions(), closeModalByClickingAway(), deeper ActionGroup nesting | actions-modals | yes | Built on the modal prop and Effect channel |
| Searchable/async Select options | forms-fields | yes | searchable() flag serializing an endpoint |
| Static visible()/hidden() on fields; ColorPicker leaf | forms-fields | yes | DatePicker, Radio, CheckboxList, TagsInput, and KeyValue shipped in ADR-0027; ColorPicker is the remaining leaf, the same new-Vue-leaf-plus-PHP-builder shape |
| Database notifications | notifications | yes | Writer over Laravel's notifications table plus the documented Table reader; fully decided in ADR-0035 N5, unbuilt |
| View page + infolist, RelationManagers, Dashboard + Widgets, authorization sugar | pages-panels | yes | List/Create/Edit shipped in ADR-0029 as pure PHP composition; View needs the infolist vocabulary, RelationManagers a nested-table node |
| Operation-enum sugar (hiddenOn/visibleOn) | api-idioms | yes | Over the existing evaluate() machinery |

## Technically constrained by SDUI

These either cannot be ported faithfully or require materially different mechanisms and trade-offs.

| API | Domain | Achievability | Constraint |
| --- | --- | --- | --- |
| Editable columns (Toggle/Select/TextInput) | tables-columns | partial | No wire:model two-way binding; must be a discrete request-per-edit action dispatch |
| Bulk action fillForm() prefill from the selection | tables-actions | partial | The form modal itself shipped (ADR-0026), opening on schema defaults; prefilling it from the selected records needs a new selection-carrying GET, deferred |
| Wizard per-step validate-before-advance | schema-layout | partial | No synchronous same-instance validation; either client-side rule duplication or an Inertia round-trip per step |
| QueryBuilder constraint trees | tables-query | partial | No blocker, but a large recursive PHP+Vue subsystem, out of proportion to current scope |
| Session-persisted filters/search/sort/page | tables-query | partial | Possible as opt-in middleware but cuts against the 'URL is the state' design |
| action() as a closure; fillForm()/mountUsing() in-process | actions-modals | partial | No live component to close over; becomes a POST endpoint and a GET prefill fetch |
| modalContent() arbitrary body | actions-modals | partial | Needs a security-reviewed sanitized-content node; the Vue renderer knows only finite node types |
| Action lifecycle hooks (before/after/beforeFormFilled) | actions-modals | no | No shared component lifecycle to tap; the handler already is the single control point |
| live() cross-field reactivity ($get/$set on fields, afterStateUpdated) | forms-fields | partial | Needs a client-side declarative rules engine (buildable) or a stateful server component (contradicts SDUI) |
| Select createOptionForm() | forms-fields | partial | Needs new modal-to-field wiring to merge a created record id back into parent state |
| FileUpload | forms-fields | partial | Needs binary-transport plumbing the JSON-node protocol does not carry |
| Repeater / Builder | forms-fields | partial | Needs a recursive, variable-length node shape with index-stable validation-error mapping |
| Notification actions (interactive buttons) | notifications | yes | SHIPPED in ADR-0035 N3: the payload carries real Action nodes and the renderer reuses OrielAction |
| Broadcast / real-time notifications | notifications | partial | Needs a persistent websocket client living outside the Inertia page lifecycle |
| Panel builder / navigation shell / multi-tenancy | pages-panels | partial | Re-introduces a PHP-owned app shell that Inertia's persistent Vue layout already owns |
| Global search | pages-panels | partial | Upstream dependency: needs a Resource-like registry of searchable models first |
| $get/$set live handles | api-idioms | partial | A build-time read helper is possible; a live $set requires a round-trip or a client store |
| $livewire full-component injection | api-idioms | no | Requires a durable request-spanning server object, i.e. adopting Livewire |

## Closing: the biggest gaps as roadmap

Three gaps dominate, and all three are roadmap items rather than architectural dead ends. First, most of the panel layer (Panels, RelationManagers, navigation, Dashboard/Widgets, global search) is absent; ADR-0029's Resources now cover the List/Create/Edit trio above the Page primitive, and everything else above that stays plain Laravel. Most of this is pure PHP composition over the Table/Form/Action builders Oriel already has, with only navigation and multi-tenancy touching the PHP/Vue ownership boundary in a way that warrants a deliberate design decision. Second, form field breadth has grown from five field types to ten (ADR-0027 added DatePicker, Radio, CheckboxList, TagsInput, and KeyValue), with ColorPicker the remaining straightforward Vue-leaf addition versus Filament's full catalogue, and FileUpload and Repeater the only entries that need genuinely new protocol plumbing. Third, column type breadth is similarly thin: only TextColumn exists, so Icon, Image, Color, editable, and layout columns are the obvious next wave, all additive except editable columns, which must take the request-per-edit shape rather than Filament's live binding. Read together, Oriel is best understood as an intentionally small, validated core that mirrors Filament's API where the substrate allows and reshapes it where SDUI forces a different mechanism, not as a stalled parity attempt.
