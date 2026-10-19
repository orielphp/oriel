# ADR-0012: Table interaction v2

Status: accepted

Date: 2026-07-15

## Context

ADR-0011 shipped the v1 table: a table node, a text column, a sortable whitelist, a Laravel paginator, and empty and loading states, with the whole state carried in the URL as spatie/laravel-query-builder compatible parameters. It named the next record explicitly and deferred three interaction capabilities to it: search, filters, and row actions. This is that record. It extends the ADR-0011 vocabulary without breaking it, so every decision here is additive to the existing table node and subordinate to the security stance ADR-0011 D3 fixed.

The two commitments that shaped v1 shape v2 unchanged. Table state stays Inertia native and lives in the page URL, following the ADR-0005 precedent, so a searched and filtered view is still shareable, bookmarkable, and reload safe. The PHP builders stay closure free: props hold plain values only, so the closure driven filter and search surfaces that Filament and InertiaUI offer remain out of scope until a reactivity record exists, and v2 ships only the declarative subset that serializes as plain values.

The decisions were informed by live research of the current references rather than memory, because the reference APIs have moved. Filament v4 was checked directly: the column search method is `searchable()`, the select filter is `SelectFilter` registered through `filters()`, and per row actions are declared with `recordActions()`, which is the v4 rename of the v3 `actions()` method. The spatie/laravel-query-builder filter dialect, its allow list security model, and the fact that it does not own pagination were checked against the current package. The shadcn-vue popover registry item, its component set, and the dependencies it pulls were checked against the current registry for the filter UI.

D1 settles the load bearing question up front: the filter and search parameters are parsed by Oriel itself, hand rolled and spatie compatible, with no new runtime dependency. The rest of the record builds on that choice.

## Scope

v2 is again a deliberate vertical slice. It adds a global search derived from searchable columns, a single select filter with strict equality on a real column, and record actions that reuse the ADR-0008 action node through a table level placeholder. Each capability carries only the closure free, declarative subset, and each states plainly what it does not ship so the deferral is explicit rather than discovered.

| Capability | Filament v4 | Oriel v2 | later |
| --- | --- | --- | --- |
| Search | `searchable()` per column, global and individual, closure search | `searchable()` per column, one derived global search, partial match on searchable columns only | individual per column inputs, Scout and custom strategies, closure search |
| Filters | `Filter`, `SelectFilter`, `Ternary`, `Trashed`, `QueryBuilder`, closure queries | `SelectFilter` with strict equality on a real column, option value whitelist | ternary, date range, multi select, closure query filters, a query builder UI |
| Row actions | `recordActions()`, `recordUrl()`, groups, icons, sizes | `recordActions()` with a `{key}` placeholder, reusing the ADR-0008 action | `recordUrl()` whole row navigation, column value placeholders, action icons and sizes, bulk and toolbar actions |
| URL and state | Livewire bindings | `search`, `filter[key]`, plus the ADR-0011 `sort`, `page`, `per_page` | multi table namespacing |

The universal invariant that ties the new state to the old is named once here and enforced everywhere: any change to search, a filter, the sort, or the page size resets the page to 1. It is stated as a rule because it now has four triggers rather than one, and a narrowed result set must not strand the viewer on an out of range page.

## Decision

### D1: Parsing engine

The filter and search query parameters are parsed by Oriel itself, and the dialect is spatie/laravel-query-builder compatible so that a host may still hand the request to that package downstream. Oriel does not take the package as a runtime dependency. This continues exactly what ADR-0011 already does for sorting, where `resolveSort()` reads the `sort` parameter by hand, checks it against the sortable whitelist, and falls back to the default order rather than delegating to `allowedSorts()`.

The alternative, adopting spatie/laravel-query-builder as a core dependency, was the earlier direction and was set aside once two facts became concrete. First, the package throws. An undeclared filter raises `InvalidFilterQuery` as an HTTP 400, and its `exact()` filter applies whatever value the request carries with no check that the value is one of the declared options. ADR-0011 D3 requires the opposite posture, that an undeclared or disallowed input is ignored and the table falls back to a safe default, and D3 here extends that to a per option value whitelist, so the table would have to suppress the package's exceptions and layer its own value validation on top regardless. Second, the dependency does not fit the core package. Oriel core requires only `illuminate/contracts` across Laravel 11, 12, and 13, while the current query builder requires `illuminate/database` and `illuminate/http` and drops Laravel 11, so adopting it would both narrow the support matrix and pull the database and http components into a package that deliberately depends on contracts alone.

What the package would own, were it adopted, is filter parsing, the allowed filter list, and the exact and partial operators, and optionally the sort parsing. What it would not own, and what stays Oriel's under either choice, is pagination, the page size bounds, and the universal page reset rule, because the package states plainly that it provides nothing for pagination. Hand rolling keeps all of that in one place, matches the sort precedent, gives the ignore and fall back semantics D3 demands, and adds no dependency, so the parameter dialect stays spatie compatible while the parser stays ours.

### D2: Search

A column opts into search with `searchable(bool $condition = true)`, the Filament name, implemented exactly as `sortable()` is: a private flag, an `isSearchable()` accessor, and a `searchable` key emitted on the column only when true. The Filament signature also carries `isIndividual`, `isGlobal`, and a `query` closure; those are deferred, because individual per column inputs are a larger surface than v1 needs and a search closure violates the closure free boundary. The condition argument mirrors the existing `sortable(bool)` rather than Filament's richer signature.

Table level search is derived, not declared. The search input exists when at least one column is searchable, with no separate enabling switch, following Filament. The match is partial, a case insensitive `LIKE` on the term wrapped in wildcards, combined with OR across the searchable columns and only those columns. A column that is not searchable is never consulted, which makes search the search side of the D3 whitelist in the same way `sortable()` is the sort side.

The search term travels in a dedicated `search` query parameter, so a real URL is `/oriel-users?search=ada`. A dedicated parameter is preferred over folding search into the spatie `filter` namespace because a global search spans several columns at once, which is not the single column shape a spatie filter expresses. The client debounces input by roughly 400 milliseconds before it navigates, so typing does not fire a request per keystroke.

The page reset rule applies. Changing the search term returns the table to page 1, enforced on the client when it navigates and on the server when it serializes, so a search that narrows the result below the current page clamps rather than showing an empty page.

### D3: Filters

A filter is declared with `SelectFilter::make(string $name)`, a standalone final value object that serializes into a `filters` array through its own `toArray()`, the same shape `TextColumn` uses. The options are an ordered associative array, `->options([$value => $label])`, and the real column is `->attribute(?string $attribute)`, which defaults to the filter name and is the closure free equality target. The label is `->label(?string $label)` and defaults to a humanized form of the name, so `role` reads as Role, matching Filament's filter UI, and it is overridable. Filters are registered on the table with `->filters([...])`, the Filament name.

The semantics are strict equality on a real column and nothing more. A single selected value produces `where($attribute, $value)`. There is no `->query()` escape hatch, no `->multiple()`, and no relationship mode in v1; those are the closure driven and set membership surfaces deferred below.

Two whitelists guard the filter, both mirroring the sort whitelist and both owned by the serializer. The filter key whitelist honors a `filter[key]` parameter only when the key matches a declared filter name, and ignores any other key. The option value whitelist applies the value only when it is one of the declared option values, and ignores any other value, so a crafted `filter[role]=superuser` against options of admin and member is dropped rather than passed to the query. Ignoring rather than throwing is the deliberate contrast with the spatie exact filter noted in D1.

On the wire a filter is `{ name, label, options: [ { value, label } ], value }`, where `options` is an ordered array so the select renders in declared order, and `value` is the currently applied request value after validation, omitted when null. The parameter dialect is the spatie bracket form, so a real URL is `/oriel-users?filter[role]=admin`.

Ternary filters, date range filters, multi select filters, and any filter backed by a closure query are deferred to the reactivity record, which is where a closure driven surface belongs.

### D4: Row actions

Per row actions are declared on the table with `->recordActions([...])`. This is the current Filament v4 method name, verified against the v4 documentation, where the v3 `actions()` method was renamed to `recordActions()` and bulk actions moved to `toolbarActions()`. Each entry is an ordinary ADR-0008 `Action`, so the url, action, color, confirmation, and disabled vocabulary is reused with no new action concept.

The actions are defined once at the table level, not once per row. An action carries a `{key}` placeholder in its `url()` or `action()` string, and the renderer substitutes the placeholder for each row with that row's reserved `_key`, URL encoded. This is preferred over emitting a concrete action node per row, which would repeat the whole definition, its label, its confirmation modal, and its color, for every row, weighting the payload by the row count and introducing a per row action node the wire does not otherwise need. The table level form is one definition per action regardless of row count.

The placeholder vocabulary is `{key}` and only `{key}`. A `url()` or `action()` string that carries any other token, a `{name}` or a `{id}`, is rejected when the action is registered through `recordActions()`, so an unknown placeholder is a construction time error rather than a broken link at render. Column value placeholders are deferred, which is why the vocabulary is fixed to the single reserved key.

Both action kinds are supported unchanged. A `url()` action navigates, and an `action()` action posts to the application route, raises confirmation through the existing `requiresConfirmation()` modal, and surfaces its result through the ADR-0007 notification channel that the host toaster already renders, so v2 adds no confirmation or notification machinery. Whole row navigation, Filament's `recordUrl()`, is deferred, which keeps the wire delta to the record actions alone.

### D5: Wire shape

The table node gains three optional props and the row shape is unchanged. Each prop is canonically minimized, absent when the feature is unused, so a table with no searchable columns, no filters, and no record actions serializes to exactly the ADR-0011 node.

- `search`, `{ enabled, value }`, present when at least one column is searchable. `enabled` is true whenever the prop is present and is reserved for a future explicit disable, and `value` is the current search term, omitted when null.
- `filters`, an ordered array of filter objects, each `{ name, label, options: [ { value, label } ], value }` as D3 describes, present when at least one filter is declared.
- `recordActions`, an array of ADR-0008 action nodes carrying the `{key}` placeholder in their url or action string, present when at least one record action is declared.

This is additive within protocol version 1 with no schema bump, verified against `protocol/oriel-protocol.schema.json` rather than assumed. The schema validates the node envelope and treats `props` as an open object whose unknown members a renderer must ignore, and it describes no table or action specific props, so the per type shape is pinned by fixtures. The fixtures added keep the v1 references clean: `nodes/table.json` and its page fixture stay byte identical, which is itself the proof that the new props are optional and additive, and a new `nodes/table-interactive.json` and an interactive page fixture carry the populated search, filters, and record actions shape. Each new fixture trips the builder parity guard until its builder exists, which is the intended fail then pass signal.

### D6: Empty results state

The table now has two empty states rather than one. ADR-0011 D7 defined the true empty state, shown with the author's `emptyStateHeading` and `emptyStateDescription` when the table holds no records at all. D6 adds a distinct filtered empty state, shown when the table does hold records but an active search or filter matched none of them.

The renderer chooses the branch from the state it already has: rows empty with an active search term or an applied filter value is the filtered empty state, and rows empty with nothing active is the true empty state. The filtered empty state shows a built in default message in the Filament style, separate from the author's true empty heading, and offers a reset affordance. The reset clears the search term and every applied filter and returns to page 1, because either input can be the cause of no results, so one reset that clears both is the useful restore. A per table configurable filtered empty message is deferred to keep the wire minimal, so v2 carries no new prop for this state and the branch is computed entirely on the client.

### D7: Renderer state

All of the table's URL query state is consolidated into one internal composable, `useOrielTableState`, so the page reset rule lives in exactly one place rather than spread across call sites. In v1 the reads and writes were inline in the table adapter, a local navigate helper with separate sort, page, and page size handlers. Adding search and filters and the four trigger reset rule inline would scatter the rule, so the composable becomes the single home for the URL merge and navigation, the page reset on any of search, filter, sort, or page size, the roughly 400 millisecond search debounce, and the reset that D6 calls.

The composable owns table query state only. The action node's own navigation and confirmation stay in the action adapter, because firing a row action after key substitution is action execution rather than query state mutation, and folding it in would confuse the two. The composable is internal to the renderer and is not exported from the package barrel in v1, so its signature is free to change until a later record chooses to promote it.

## Alternatives considered

Adopting spatie/laravel-query-builder as a core dependency was the earlier direction and is recorded in D1. It was set aside because the package throws an HTTP 400 on an undeclared filter and applies an exact value with no option whitelist, both of which contradict the ADR-0011 D3 posture of ignore and fall back, and because it requires the database and http components and drops Laravel 11 support, which does not fit a core package that depends on contracts alone. The dialect stays compatible with the package so a host can still delegate downstream.

Folding search into the spatie `filter` namespace as a `filter[search]` parameter was weighed against a dedicated `search` parameter. The dedicated parameter was chosen because a global search spans several columns at once, which is not the single column shape a spatie filter expresses, and mixing a multi column search into the single column filter namespace would blur both.

Emitting a concrete action node per row was weighed against the table level placeholder. The placeholder was chosen because per row nodes repeat the entire action definition for every row and weight the payload by the row count, while the table level form is one definition per action and introduces no per row wire concept, at the cost of a client side substitution step that the renderer owns.

A per table configurable filtered empty message, with its own heading and description setters and wire props, was weighed against a built in default. The built in default was chosen to keep the wire minimal in v2, and configurable copy is recorded as a later addition rather than a gap.

Exporting the table state composable as public API was weighed against keeping it internal. It was kept internal in v1 so its signature is not yet a compatibility commitment, matching the brief, and a later record can promote it once its shape has settled.

## Consequences

A table view's full interactive state, the ADR-0011 sort, page, and page size plus the new search and filters, now lives in the URL, so a link reproduces a searched and filtered page exactly. The universal page reset rule keeps every narrowing action from stranding the viewer on an out of range page, and the server clamp makes the rule hold even for a hand edited URL.

The serializer still owns the security boundary, and v2 widens what that boundary asserts. Search touches only the columns marked searchable, a filter honors only a declared key and only a declared option value, and a substituted `{key}` is URL encoded, so the playground feature tests carry these as the load bearing behaviour rather than as edge cases, exactly as the sort whitelist is carried today.

No new runtime dependency is added. The filter and search parsing is hand rolled and spatie compatible, so the core package keeps its `illuminate/contracts` only footprint and its Laravel 11 through 13 support, and a host may still hand the request to spatie's query builder if it prefers.

The renderer vendors the shadcn-vue popover for the filter UI, which pulls `reka-ui` and `@vueuse/core`, both already externalized, gains the internal table state composable, and reuses the action adapter for row actions with a compact class override rather than a new size API. The action size and icon vocabulary stays deferred as ADR-0008 left it.

The wire stays additive within protocol version 1, so a renderer that predates these props ignores them under the ADR-0002 unknown prop rule rather than failing the tree, and the byte identical v1 table fixture proves the additivity.

## Deferred to later records

Individual per column search inputs, the `isGlobal` and `isIndividual` controls, Scout and custom search strategies, and closure driven search.

Ternary, date range, and multi select filters, filters backed by a closure query, and a query builder filter UI, all of which wait on the reactivity record for the closure surface.

Whole row navigation through `recordUrl()`, column value placeholders beyond the reserved `{key}`, action icons and button sizes, which ADR-0008 already deferred, and bulk and toolbar actions with row selection.

A per table configurable filtered empty message, and the empty state icon that ADR-0011 D7 carried forward.

Exporting the table state composable as public renderer API.

## Amendment 2026-07-16: Toolbar layout, active filter chips, and row action treatment

Status: accepted

This amendment records three renderer default changes to the v2 table. None of them adds an author facing API, and none of them changes the wire in a breaking way. They refine how the already serialized table state is presented, so they are recorded as a dated amendment to D5 through D7 rather than as a new record. The chip and clear all strings named here are node owned and localized, which is the seam this amendment shares with ADR-0014.

### A1: Toolbar layout

The toolbar now places the search input on the left and gathers the remaining controls into a right aligned group. In v2 as first shipped the search input and the filters trigger sat in one wrapping flex row with no alignment intent, so the filters button floated immediately after the search box. The search input takes the leading space, and the filters trigger, keeping its active count badge, moves into a group pinned to the trailing edge. That trailing group is the declared home for the column visibility and bulk action controls that this record deferred, so their later arrival is a placement already reserved rather than another layout change. The change is verified by role and label in the browser suite, not by pixel geometry.

The layout follows the references checked live for this amendment. Filament keeps the filter trigger and its count on the trailing edge of the table header, and the InertiaUI table demo places search on the left with filters, columns, and bulk actions grouped on the right. The active count badge stays on the trigger, matching Filament, where a filter that carries an indicator contributes to the count.

### A2: Active filter chips

When at least one filter is active the renderer shows a row of chips directly below the toolbar, one chip per active filter, and hides the row when none is active. Each chip reads as the filter label followed by the selected option label, for example Role: Admin, both taken from the filter object already on the wire, so no new wire prop is introduced for the chip itself. Each chip carries a remove control that clears just that filter and returns to page 1 through the existing setFilter path, and the chip row carries a clear all control that clears every filter at once. The search term is deliberately not a chip. It stays visible in the search input, because the input is its own persistent and editable surface, and folding it into a removable chip would duplicate that surface and blur the search and filter vocabularies.

This mirrors Filament's active filter indicators, verified live for this amendment. Filament renders active filters as indicators in a bar above the table, separate from the popover where filters are set, each individually removable, with a remove all filters action, while the trigger keeps a count. The popover remains the place to set a filter here too. The chips are a visibility and removal surface layered on top of the popover, not a replacement for it.

The clear all control on the chip row clears filters only and leaves the search term in place, which is the direct consequence of keeping search out of the chip vocabulary. The composable already carried a reset that clears the search and every filter together, which backs the filtered empty state reset from D6, and that reset is unchanged. A second and narrower operation is added for the chip row that clears the filters and leaves the search term, so the two affordances match their two contexts. The filtered empty state offers the broad reset because either input can be the cause of no results, while the chip row, which represents filters alone, clears filters alone. The universal page reset rule holds for both, and it must hold on a single chip removal as well, so removing one chip returns the table to page 1.

The chips reuse the vendored badge for their surface and add an accessible remove button whose label is translatable. The chip clear all label and the per chip remove label are node owned strings resolved on the server through the translations bag that ADR-0014 introduces, not renderer literals.

### A3: Row action treatment

Row actions rendered inside table cells default to a lighter treatment than a standalone action. In v2 as first shipped a row action rendered as the ordinary action button, a solid primary surface made compact through the class override that D4 introduced. It now defaults to a ghost surface for an uncolored action, so a row of actions reads as a set of quiet controls rather than a row of solid buttons, while an explicit color is still honored. A danger action keeps a destructive reading but a soft one, a destructive tint rather than a solid destructive fill, so a deactivate or delete action still signals its weight without dominating the row.

This stays within the D4 boundary that ruled out an action size and variant author API. The treatment is a renderer default applied through the existing class override on the action trigger, computed from the wire color the action already carries, and it changes no wire prop and adds no author facing setter. The vendored button variant vocabulary is untouched. An action that sets its own color receives that color, and only the default and the danger cases carry the new ghost and soft destructive defaults, because those are the two the playground demonstrates and the two a row action set most commonly uses. The playground View and Deactivate actions become the demonstration, View as the ghost default and Deactivate as the soft destructive.

## Amendment (2026-07-17, ADR-0020)

The A1 toolbar layout is superseded by ADR-0020, which inverts it to the Filament arrangement: search and an icon only filter trigger move into the trailing group, and the leading edge becomes the home for a bulk actions dropdown. The search and filter parsing and the row action treatment recorded here are unchanged; only the toolbar's arrangement moves.

## Amended by ADR-0145 (2026-10-19)

D3's refusal of `SelectFilter::query()` is lifted: `query(Closure)` replaces the equality, `whereIn` or `whereHas`, receives `query`, `data` and `state`, and runs only while the filter has a value that passed the whitelist.
