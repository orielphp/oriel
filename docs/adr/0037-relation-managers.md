# ADR-0037: Relation managers and table query string identity

Status: accepted

Date: 2026-07-26

## Context

ADR-0029 shipped Resources and listed RelationManagers as deferred, with a one-line reason: they "need a nested-table node". The parity report repeated that reading twice more. This record builds them, and the first thing it does is retire that reason. A Table has always been an ordinary node that nests inside a Section or a Tab; nothing about putting one on an Edit page needs new protocol.

What actually blocked relation managers was state. ADR-0011 D1 chose spatie/laravel-query-builder's bare query string keys (`sort`, `page`, `per_page`, later `search` and `filter[...]`) so a host could hand the table's request straight to that package, and it recorded the price in the same paragraph: "Two tables on one page would collide on the shared `sort` and `page` keys, so multi table URL namespacing is deferred; it is called out here so the deferral is explicit rather than discovered." A relation manager is, by definition, a second table on a page that already has one. The deferral came due.

So this record is two decisions that happen to arrive together: a table identity that namespaces query string state (T1, T2), and the relation manager that is its first consumer (R1 through R5). The state contract is the larger half, and it stands alone: it is worth having for any page with two tables, relation manager or not.

### Research decay: what Filament v5 actually does with table state

ADR-0011's scope table has a row reading "URL and state | Livewire `#[Url]`, queryStringIdentifier | spatie compatible: sort, page, per_page". That row implies v5 puts table state in the URL and namespaces it with `queryStringIdentifier()`. Re-verified against v5.x source, that is not what happens, and the correction reshapes T1.

`queryStringIdentifier()` is real: `Filament\Tables\Table\Concerns\HasQueryStringIdentifier`, a plain setter and getter. But it has exactly one consumer in the entire codebase. `InteractsWithTable::getIdentifiedTableQueryStringPropertyNameFor(string $property)` returns `$identifier . ucfirst($property)` when an identifier is set and the bare property otherwise, and the only caller is `CanPaginateRecords::getTablePaginationPageName()`, which feeds Livewire's `paginate(pageName: …)`. The identifier namespaces the page key. Nothing else.

v5's sort, search, and filter state are not in the URL at all. `tableSearch`, `tableSortColumn`, `tableSortDirection`, and `tableFilters` are plain public Livewire component properties with no `#[Url]` attribute; there is no `queryString()` override in the tables package. Their only persistence is opt-in to the **session**, through `persistSearchInSession()`, `persistSortInSession()`, `persistFiltersInSession()`, and `persistColumnSearchesInSession()`. A v5 table's sort is not shareable, not bookmarkable, and does not survive a link.

Relation managers do get automatic protection: `InteractsWithRelationshipTable::makeTable()` calls `->queryStringIdentifier(Str::lcfirst(class_basename(static::class)))` unconditionally, so two relation managers on one page paginate independently as `?postsRelationManagerPage=2&commentsRelationManagerPage=3`. A plain resource list table has no such default and must set the identifier by hand if it ever shares a page.

The consequence for this record is that Oriel is not catching up to v5 here, it is ahead of it, and has been since ADR-0011 D1. Oriel's table state is fully in the URL by doctrine, which is a deliberate divergence forced by the substrate (no warm component to hold state) and kept because bookmarkability is worth having. There is therefore a v5 NAME to inherit and no v5 ENCODING to inherit for four of the five parameter families. The parity row and ADR-0011's scope table are corrected in the amendments below.

## Decision

### T1: An opt-in query string identity, encoded as a nested bracket

A table may declare `queryStringIdentifier(?string $identifier)`. When it does, every query string parameter that table reads and writes nests under that identifier. When it does not, the table reads and writes the bare spatie keys exactly as before.

**Opt-in is what makes this additive, and the id is deliberately not the hook.** ADR-0011 D1 reserved the table's required `id` as "the hook that a namespacing scheme will use". Using it would have namespaced every table that already exists, changing every shipped URL and breaking every bookmark, for the benefit of pages that have only one table anyway. A separate opt-in identity leaves every existing table untouched, which is pinned from both directions: an unnamespaced table still reads bare keys, and it does not start reading a namespace merely because one appears on the URL.

The method name is v5's, per standing rule 1. The encoding is not, and the divergence is reasoned rather than careless. v5's `{identifier}{Ucfirst(property)}` scheme was built for one key. Extending it to five families would produce `tasksPerPage`, abandoning Oriel's snake_case `per_page`, and `tasksFilter[status]`, a camelCase and bracket hybrid, and would leave each family needing its own key derivation. The elected encoding is a nested bracket:

```
/oriel-projects/1/edit?tasks[sort]=-due_at&tasks[page]=2&tasks[filter][status]=open
```

Laravel parses that natively into a nested array, which is the property that matters: the whole namespace resolves in ONE read. `HasQueryStringIdentifier::tableState(Request $request)` returns either `$request->query()` or `$request->query($identifier, [])`, and every resolver below it reads the same array shape either way.

**One resolver, parameterized, not a second path.** The five reads previously took a `Request` and pulled a literal key off it. They now take the table's state bag: `resolveSort(array $state)`, `resolveSearchTerm(array $state)`, `resolveFilters(array $state)`, `resolvePerPage(array $state)`, and a new `resolvePage(array $state)` replacing an inline `$request->integer('page', 1)`. The namespaced and unnamespaced cases differ only in which array the bag came from, so there is no second implementation that can drift from the first. The public `filteredQuery(Request)` and `matchingKeys(Request)` keep their signatures and resolve the bag internally.

On the client the same property holds for the same reason: `navigate()` was already the single write point, so every mutator keeps passing logical names and one `paramName()` applies the identity. An already-bracketed key keeps its brackets outside the new one, so `filter[status]` becomes `tasks[filter][status]` and never the unparseable `tasks[filter[status]]`.

**Blast radius, each surface pinned.**

- Sort, search, filters, per page, page: through the shared bag, tested per family.
- The page-reset rule: namespaced with the rest. It lives as nine explicit `page: "1"` writes in the client mutators rather than as one rule, and each goes through `paramName()`. Had it not, paging state would leak across tables on the very interaction that resets it.
- `filteredQuery()` and `matchingKeys()`: namespaced for free, because they share the appliers.
- The ADR-0022 `mode=all` ride-along: correct with no client change. The client already appends the whole `window.location.search` to the bulk action URL, and the server re-reads it through the same concerns, so a nested bulk action now reads its OWN namespace out of that string. A foreign namespace on the URL is as inert as an undeclared filter key.
- The paginator's `pageName`: namespaced too. Oriel serializes pagination numbers rather than paginator URLs, so this reaches nothing today, but a host that does reach for those URLs gets a correct one.
- Cell edit: unchanged, and correctly so. Its endpoint URL is declared per column by the server and already carries the parent, so identity is structural rather than something the client must send.
- The column manager's stored preferences: **the auto-hash did NOT distinguish two tables, and this is a fix, not a verification.** The key hashed the pathname plus the joined column keys, so two tables on one page whose column key lists matched derived the same key and silently shared one set of visibility and order preferences. A relation manager beside its parent table makes that an everyday shape. The table's own wire id is now part of the hash input, which separates them always. The consequence is deliberate and one-time: the hash input changed, so preferences stored under the old key are not found and every table starts from its declared order once.

A malformed namespace (`?tasks=oops`, a string where an array is expected) reads as no state rather than throwing, because it is a client-supplied value and the ADR-0011 D3 boundary already drops what it cannot whitelist. An identifier that could not round-trip (empty, or containing a bracket) is refused at construction.

The ADR-0011 D3 security boundary is unchanged by namespacing. The sortable whitelist, the filter option whitelist, and the page bounds all still apply; they simply apply to values read from under the identity.

### T2: The parent form's unsaved state survives a nested table reload

**Verified first, not assumed.** `OrielForm.vue` builds its initial data once in setup and calls Inertia's `useForm(method, action, initialData)` once. No watch, watchEffect, or computed re-derives it, and Inertia's `useForm` does not resubscribe to its constructor arguments. `useOrielTableState.navigate()` hardcodes `preserveState: true` and has no `preserveState: false` branch. So a table state change on a page that also carries a form does NOT discard the form's unsaved edits today. **No pre-existing defect was found on this path**, and this decision ratifies working behaviour rather than repairing broken behaviour.

What it does not do is leave that behaviour accidental. It holds because of two facts in two different repositories: the form seeds once, and the form's node carries no `key`, so Vue patches the existing component instance rather than remounting it (core assigns `key` only when an author calls `key()` explicitly). `preserveState: true` is necessary but **not sufficient**: a form node that acquired a per-request key would remount and discard edits with `preserveState` still true. Nothing today fails when either fact changes.

The contract is therefore stated and pinned: **any nested table interaction leaves the parent form's unsaved edits intact.** The pin is a browser test that types a value into the parent form, paginates the relation table, and asserts the typed value is still in the input. It has to type rather than assert a flag, because the flag would keep passing through exactly the remount that loses the data.

### R1: A RelationManager class, not a documented pattern

ADR-0029 found that a Resource is protocol-invisible composition and asked whether the collapse earned a class. A relation manager clears that bar for a reason a Resource did not have: **it owns a security boundary.**

Every child record resolves through its parent's own relation. `resolveRecord(Model $parent, int|string $key)` is `getRelationship($parent)->findOrFail($key)`, so a child id belonging to a different parent raises `ModelNotFoundException` and renders the same 404 as a key that does not exist at all. The two cases are deliberately indistinguishable, because telling them apart would confirm the existence of another parent's record. `handleRecordCreation()` creates THROUGH the relation for the same reason, so a `project_id` in the submitted payload cannot reparent the record. That check is precisely what a hand-rolled pattern forgets, and forgetting it leaks another parent's rows. ADR-0022's plain-factory convention was the right call for sharing a table between a page and a bulk route because nothing was at stake in getting it wrong; here something is.

The anatomy follows v5: a static `$relationship`, an abstract `table(Table $table): Table`, and an optional `form(Form $form): Form` that returns the builder untouched by default, exactly as v5's is optional. What cannot follow v5 is the substrate: v5's RelationManager extends `Livewire\Component`, and there is no warm component here. What replaces it is a set of parent-scoped routes plus the T1 identity.

`getTable(Model $parent): Table` is THE accessor, following ADR-0029 M3: one place builds the child table, so a page render and a bulk route resolving select-all-matching cannot drift. The Table it returns is already scoped to the relation, already carries its identity, and cannot see a sibling parent's rows because the query IS the relation.

**Routes.** `RelationManager::routes(string $resource)` registers `/{resource-slug}/{record}/{relationship-slug}/{child}` from the application's own routes file, so the surrounding group owns the middleware exactly as `Resource::routes()` does:

| Method | Path | Name |
| --- | --- | --- |
| POST | `{slug}/{record}/{relation}` | `{slug}.{relation}.store` |
| POST | `{slug}/{record}/{relation}/bulk-destroy` | `{slug}.{relation}.bulkDestroy` |
| PUT | `{slug}/{record}/{relation}/{child}` | `{slug}.{relation}.update` |
| DELETE | `{slug}/{record}/{relation}/{child}` | `{slug}.{relation}.destroy` |

`child` joins `record` and `resource` as a reserved parameter name on these routes, rather than inventing a per-resource name. `bulk-destroy` registers before `{child}` so the literal segment is not swallowed, the ADR-0036 E4 ordering lesson applied a second time. Every route carries the manager class as a `relationManager` route default beside the `resource` default, which is what lets one generic `RelationManagerController` serve every manager, the same mechanism ADR-0029's shipped page classes use. Validation is app-supplied FormRequests via `$storeRequest` and `$updateRequest`, required at registration and failing fast there rather than at first submit, per ADR-0029 R3.

The identity is automatic: `getQueryStringIdentifier()` defaults to the camelCase relationship name, mirroring v5, which auto-assigns one to every relation manager. Ours derives from the relationship rather than the class basename because it is what an author reads in the URL, and it is already unique per parent.

### R2: HasMany and MorphMany, CRUD only, everything else refused at construction

v1 manages `HasMany` and `MorphMany`. Create and edit go through the existing ADR-0018 modal form machinery, delete through the ADR-0015 confirm, and bulk delete through the ADR-0019 envelope resolved by ADR-0022's `matchingKeys()` against the manager's own table.

Every other relationship type is **refused at construction**, naming both what it got and what is supported. v5 accepts any relationship name and lets an unsupported one die deep inside an action at click time: its `AttachAction::getTableRecordSelect()` merely `assert()`s the relation is a `BelongsToMany`, so calling `->attach()` on a `HasMany` surfaces as a `TypeError`. Refusing early with an actionable message is the "parity is the floor, not the ceiling" doctrine applied: same capability, better failure. This is a deliberate divergence and is recorded as one.

Attach and detach are deferred with reasoning rather than omitted. They are a different mutation shape (writing a pivot row, not a foreign key), they need a record picker over the unrelated set, and `HasMany` is the common case. `HasManyThrough`, which v5 lists as compatible, is refused too: it cannot be created through, so supporting it would introduce a second class of relation manager that legitimately has no create action, before any demo needs one.

### R3: Author-placed, and the nested-table node is retired

The relation's Table goes wherever the author puts it in `content()`. There is no auto-placement, no new placement concept, and no nested-table node type.

v5 auto-places: `EditRecord::content()` and `ViewRecord::content()` both default to `[$this->getFormContentComponent(), $this->getRelationManagersContentComponent()]`, wrapping multiple managers in `Tabs` bound to an `activeRelationManager` Livewire property that rides the URL as `?relation=posts`, with `hasCombinedRelationManagerTabsWithContent()` folding the form into that same tab strip. An author repositions only by overriding `content()` wholesale.

Oriel needs none of it. Tabs shipped in ADR-0032, Sections in ADR-0028, and `getTable()` returns an ordinary node, so an author writes `Section::make('Tasks')->schema([TasksRelationManager::getTable($record)])` and has already done what v5 requires a `content()` override to achieve. This is strictly more flexible than v5, at the cost that a manager an author declares but never places renders nothing.

A `Resource::getRelations()` convenience was weighed and elected out. Its only job in v5 is registration for auto-placement; with placement author-owned, `RelationManager::routes()` already registers, and a second declaration site would be ceremony.

### R4: Read-only on the View page

A relation manager renders read-only inside a view context, matching v5, where `isReadOnly()` returns true on a `ViewRecord` page by default (`Panel::readOnlyRelationManagersOnResourceViewPagesByDefault()` defaults to true) and denies every mutating action while leaving `ViewAction` alone.

It costs almost nothing here because it is a suppression rather than a mode: a Table with no record actions, no toolbar actions, and no bulk actions is already expressible, so the read-only view is the same `table()` with the action set left off. State namespacing is unaffected, because reading is exactly what stays allowed: the table still carries its identity and still paginates and sorts under its own parameters.

Per the suppression doctrine, the pin ships with a positive control: the assertion that the view page shows no row actions sits beside one that the edit page shows them, so "absent" cannot pass because the actions are merely broken.

### R5: One page fixture carrying two tables

The new fixture is `fixtures/pages/nested-tables.json`: one page, two tables, the parent declaring no identity and the nested one declaring `tasks`.

One artifact rather than two, because the claim under test is the relationship BETWEEN the tables and a node fixture cannot express it. It proves both halves at once: the nested table's node carries `queryStringIdentifier`, and the parent's does not, which is the additivity proof in wire form. Both tables are `records()`-based so the fixture serializes deterministically without a request (ADR-0011 D2); the request-reading half is unit-tested, where a crafted query string can actually be supplied.

It touches no frozen fixture, because the identity is opt-in and no existing table declares one.

## Breaking scan

Nothing breaks. The scan covered every surface the change reaches.

- **The wire** gains one optional table prop, `queryStringIdentifier`, omitted when unset. A table that does not declare one serializes byte-identically to before.
- **The URL dialect** is unchanged for every existing table. Both directions are pinned: a bare table writes bare keys and reads bare keys, and it ignores a namespace that appears beside it.
- **The resolvers** changed signature from `Request` to `array $state`, but all five are private to the table's own concerns. The public API (`filteredQuery`, `matchingKeys`) is untouched.
- **Fixtures**: one new file. One frozen fixture changed a single value, `fixtures/nodes/infolist.json`'s image alt, which belongs to the ADR-0024 correction landing in the same session and was flagged and ratified at this record's Round 1 checkpoint before it was made. Every other fixture is byte-identical.
- **The protocol schema** does not change; `props` is an open object.

The one behavioural change anywhere is the column manager's storage key, which is a bug fix with a stated one-time cost (preferences reset once), not a contract change.

## Consequences

A page can carry any number of tables, each with its own bookmarkable state, which was ADR-0011's last outstanding structural deferral. Relation managers are the first consumer but not the only one: any page with two tables benefits, and no relation manager is required to get it.

The security boundary is the class's reason to exist, and it is structural rather than remembered. There is no code path in the shipped controller that reaches a child model's own query, so there is no path that can touch another parent's record.

Oriel now diverges from v5 on table state in a way worth stating plainly: v5's sort, search, and filters are component state that at most persists to a session, and Oriel's are in the URL. A v5 user cannot link someone to a sorted, filtered relation table. An Oriel user can. That was already true before this record; what changes is that it is now true for more than one table per page.

The residue is honest and small. Two tables that both decline an identity still collide, by design, because that is the pre-ADR-0037 behaviour preserved deliberately; the fix is to give one an identity, and the column manager no longer collides for them either way. `only: ['envelope']` still refetches the whole page tree rather than one table's region, so a nested table's pagination re-serializes the parent table too; that is the ADR-0021 D5 scope, unchanged here, and per-region partial reloads remain their own future record.

## Deferred

- Attach, detach, associate, and dissociate, and the `BelongsToMany` / `MorphToMany` / `HasManyThrough` relationship types (R2), each refused at construction until they arrive.
- A relation manager nested inside another relation manager. Nothing forbids it structurally, but nothing tests it, so it is not claimed.
- `Resource::getRelations()` as a declaration site (R3), elected out rather than deferred; it is recorded here so the omission reads as a decision.
- Per-region partial reloads that would scope a nested table's visit to its own prop rather than the whole envelope (ADR-0021 D5's deferral, restated because relation managers make it more visible).
- Reordering child records within a relation, which v5 offers through `canReorder()`.

## Rejected

- **The table `id` as the namespace hook** (T1), which ADR-0011 D1 had penciled in. It would namespace every existing table, changing every shipped URL and breaking every bookmark, to benefit pages that have one table.
- **v5's `{identifier}{Ucfirst(property)}` encoding** (T1): built for one key, and extending it to five families abandons the snake_case dialect, produces a camelCase and bracket hybrid for filters, and needs per-family derivation instead of one array read.
- **Client-side-only nested table state** (T1): cheapest, and closest to what v5 actually does for sort and filters, but it breaks bookmarkability, contradicts ADR-0011 D1, and dies on a partial reload, since the server re-serializes the table from the request and would never see the client's state.
- **A dedicated JSON endpoint per nested table** (T1): contradicts ADR-0005 and ADR-0011 D1, which both chose Inertia visits over a bespoke transport.
- **A documented pattern with no class** (R1): ADR-0029 proved composition can be protocol-invisible, but the parent-scoping 404 would become each application's job to remember every time, and that is the failure that leaks rows.
- **Auto-placement below the form** (R3): matches v5's default and needs no author action, but it introduces a placement mechanism, a tab-strip identity question, and a rigidity that author placement does not have.
- **Making the T2 invariant explicit in the renderer** (T2), through a remount guard or a documented stable form key: new surface defending behaviour that already holds, which the ADR-0016 anti-ceremony rule forbids. The browser pin catches the regression instead.

## References

- ADR-0011 Tables v1 (D1's URL dialect and its explicit multi-table deferral, D3's security boundary). Amended below.
- ADR-0012 / ADR-0030 (the search and filter parameters and their whitelists).
- ADR-0018 (the modal form actions the create and edit rows use), ADR-0015 (the delete confirm).
- ADR-0019 / ADR-0022 (the bulk envelope, `filteredQuery()`/`matchingKeys()`, and the `mode=all` ride-along that now reads its own namespace).
- ADR-0021 D5 (`only: ['envelope']`, and the per-region deferral restated here).
- ADR-0029 (+ amendments) (Resources: `routes()`, `resolveRecord()`, `getTable()`, the FormRequest convention, and the reserved route parameter names this extends).
- ADR-0032 (Tabs) and ADR-0028 (Section), the containers author placement relies on.
- Filament v5.x, verified live 2026-07-26: `Table\Concerns\HasQueryStringIdentifier`, `InteractsWithTable::getIdentifiedTableQueryStringPropertyNameFor`, `CanPaginateRecords::getTablePaginationPageName`, `Resources\RelationManagers\RelationManager` (`$relationship`, `table()`, `form(Schema)`, `isReadOnly()`), `Resources\Concerns\InteractsWithRelationshipTable::makeTable`, `Resources\Pages\Concerns\HasRelationManagers`, `Resource::getRelations()`, and the managing-relationships documentation's relationship compatibility list.

## Amendment to ADR-0011 (2026-07-26): the scope table's URL and state row

ADR-0011's scope table records v5's URL and state as "Livewire `#[Url]`, queryStringIdentifier", and its "later" list carries "multi table URL namespacing". Both are corrected here.

The v5 column overstated what v5 does. Verified against v5.x source, v5 URL-encodes only the paginator page name, and only when a `queryStringIdentifier()` is set; sort, search, and filters are Livewire component properties with no URL binding, persisting at most to the session. Oriel's full-URL state model was a divergence from v5 from the day ADR-0011 was written, not a mirror of it, and it is a deliberate one: the substrate has no warm component, and bookmarkability is worth having.

The multi-table namespacing deferral is closed by T1 above. D1's sentence reserving the table `id` as the namespacing hook is superseded: namespacing is opt-in through a separate `queryStringIdentifier()`, precisely so that the `id`-based scheme D1 imagined does not break every URL that shipped in the meantime.

## Amendment (2026-07-26): the collision is guardable, and it is guarded

R3 and the Deferred list above both rest on a claim this amendment retracts: that two identity-less tables on one page cannot be caught, because the server never sees a page as a unit. That is false for every table that reaches a browser. `Page::content()` is assembled into ONE `Envelope`, and `Envelope::toArray()` is the point where the whole tree exists as data: `Component::toNodeGuarded()` has always recursed through children and named slots alike, so a walk over the produced nodes sees every table and can read each one's `queryStringIdentifier` presence off its props. The claim was not tested when it was written; a one-line walk over this record's own `fixtures/pages/nested-tables.json` disproves it.

So `Envelope::toArray()` now refuses to serialize a page carrying two or more tables with no query string identity, naming every one of them by its wire `id` and naming the fix. The reasoning for making it an error rather than a warning is that the failure it prevents is silent and looks like a renderer bug: sorting one table sorts the other, paging one pages the other, and nothing in the output says why.

Three properties of the guard, each pinned by a test:

- **It walks nodes, not builders**, which gets visibility for free. A `hidden()` table was already dropped during serialization, so it cannot collide with a rendered one: it is not on the wire to collide.
- **It reaches any depth**, through containers and named slots, because a relation table's natural home is a Section or a Tab.
- **One bare table beside an identified one stays legal**, which is the shipped ADR-0037 shape and the reason the identity is opt-in. Two identified tables are legal too.

The honest limit, stated rather than papered over: the check is envelope-level. Two tables split across two separate envelopes in one Inertia response, or a bare `$table->toNode()` a host wires up itself (still supported per ADR-0021), are outside it. There is no page-level seam below the envelope to hang a broader check on, and inventing one would mean the framework owning response assembly it deliberately does not own.

## Amended by ADR-0147 (2026-10-20)

Create and edit are no longer hand built. ADR-0147 D27 adds `createAction()`, `editAction()` and `deleteBulkAction()` on the manager, mirrored on the owner bound handle, and the create and edit modals are built from the manager's `form()` under the matching operation; the create factory carries v5's "Create & create another" second submit. A manager's table plus the actions the author places is still the anatomy for anything the factories do not cover. ADR-0147 D28 leaves every factory out for a reader whose write the route would refuse.

## Amended by ADR-0162 (2026-11-26)

R2's refusal of `HasManyThrough` is reversed by the maintainer's decision of 2026-11-26. Its ground, that nothing can be created through one, never read v5's `CreateAction`, whose through branch saves the record (`actions/src/CreateAction.php:87-93`). A through manager now creates, edits and deletes, with the framework checking that each write leaves the record reachable through the owner.

## Amended 2026-12-02 (round 26, decision D8): a manager writes only where the resource lets it

A resource with a view page and no edit page left its manager's write routes open: a POST and a DELETE wrote and then answered 500, because `getRedirectUrl()` asked for the edit page unconditionally. v5 refuses: `isReadOnly()` is true when the page class is a `ViewRecord`, read from the Livewire snapshot (`packages/panels/src/Resources/RelationManagers/RelationManager.php`). Oriel's routes name no page, and a manager may be drawn on any page, so the maintainer chose "refuse by default". `writableParent()` answers 403 after the parent resolves unless the resource declares an edit page (`EditRecord` or a subclass), or a `ManageRelatedRecords` page whose `getRelationManager()` is this manager, or the manager sets the new `$writableOnAnyPage`. `RelationManager::isWritableOn($resource)` answers it. `getRedirectUrl()` falls back to the page the write came from (a custom page only for an opted in manager), else the edit page, else the view page, else the index, and also stops throwing for a v5 own form related records page. **BREAKING** for a custom page that hosts a writable manager on a resource with no edit page: set the opt-in. Falsifier: `tests/RelationManagerWriteGateTest.php`. `tests/ImportTest.php` pinned the open routes on an index only resource and sets the opt-in.
