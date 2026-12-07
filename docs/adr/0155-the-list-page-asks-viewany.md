# ADR-0155: The resource list page asks `viewAny`

Date: 2026-11-25
Status: accepted (2026-11-25). Elected by the maintainer as ADR-0154's Q10 (b), against that record's recommendation, and built in ADR-0154's stage 1 (the amendment at the end). BREAKING.

## Context

ADR-0154 gates a resource's sidebar item on the model's `viewAny` policy (its D7), the same gate global search asks (ADR-0146 D9, `src/Resources/Concerns/HasGlobalSearch.php:66`). The resource's own list page does not ask it. Its GET runs `Page::__invoke`, which asks only `Page::canAccess()` (`src/Page.php:236-238`), true by default (`src/Page.php:231-234`), and builds the table (`src/Resources/Pages/ListRecords.php:35-39`). So a reader the policy refuses sees no sidebar item and no search result, yet opens the list by URL.

Filament v5 asks it. Every resource page asks `$resource::canAccess()` on mount and on every later request (`packages/panels/src/Resources/Pages/Concerns/CanAuthorizeResourceAccess.php:9-25`, used by `packages/panels/src/Resources/Pages/Page.php:44`), and a resource's `canAccess()` is `canViewAny()` (`packages/panels/src/Resources/Resource/Concerns/HasAuthorization.php:35-38`). Read at Filament's `5.x` branch, commit 6ae6e466, on 2026-11-25.

## Decision

A resource's list page asks the model's `viewAny` policy on its GET and answers 403 when the policy refuses, before anything builds. It asks through `PolicyCheck`, the same check search and the write routes use (`src/Resources/PolicyCheck.php:23-34`): with no policy, or a policy with no `viewAny` method, only a refusing `Gate::before()` callback refuses, as v5 does. A nested resource's list asks it after the parent boundary, which already answers 404 or 403 first (`src/Resources/Resource.php:311-328`).

Scope is the list page's `viewAny` only. Which of the list page's other endpoints ask it too (its re-evaluation twin, the columns, export, import and options routes, `src/Resources/Resource.php:744-767`) is not settled here and was put to the maintainer with the stage 0 report (ADR-0154, S2). Nothing else changes.

## What breaks, and the migration

An application whose model policy declares `viewAny` and refuses it to a reader who opens the list today now answers that reader 403 on the list. An application with no policy, or a policy without `viewAny`, sees no change. The playground declares no `viewAny` policy.

Migration: grant `viewAny` where the list should stay open.

Release notes line, for the build to add under "Security and authorization" in `docs/releases/1.0.md`: "A resource's list page asks the model's `viewAny` policy on its GET, as v5's does, and answers 403 when it refuses (ADR-0155). This is breaking: an application whose policy refuses `viewAny` to a reader who can open the list today grants it where the list should stay open."

## What the other resource pages ask today, reported and not changed

Each line compares the GET that draws the page. A nested resource's page also passes the parent boundary first (`view` or `update` on every ancestor, `src/Resources/Resource.php:325-328`), on both sides of the comparison.

| Page | Oriel today on its GET | v5 on mount |
| --- | --- | --- |
| Create | Nothing beyond `canAccess()`; the store POST asks `create` (`src/Resources/Pages/CreateRecord.php:56`) | `viewAny`, then `create` (`packages/panels/src/Resources/Pages/CreateRecord.php:80-83`) |
| Edit | Nothing beyond `canAccess()`; the update PUT asks `update` (`src/Resources/Pages/EditRecord.php:69`) | `viewAny`, then `update` on the record (`packages/panels/src/Resources/Pages/EditRecord.php:107-110`) |
| View | Nothing beyond `canAccess()` (`src/Resources/Pages/ViewRecord.php:29-38`) | `viewAny`, then `view` on the record (`packages/panels/src/Resources/Pages/ViewRecord.php:84-87`) |

So after this record a reader `viewAny` refuses can still open a create, edit or view page by URL, while v5 refuses all three; and a reader `update` refuses can open the edit form (the save still answers 403). Each is its own decision, not taken here.

## Consequences

- The sidebar item and the list page answer the same gate, so a listed resource opens and an unlisted one, refused by policy, does not.
- One `viewAny` per list GET, the same cost search already pays per resource.
- ADR-0124 (handlers ask the policy) and ADR-0146 D9 (search asks `viewAny`) are unchanged; this extends the same check to the list page's read.

## Amendment (2026-11-25): built

`ListRecords::__invoke()` asks `PolicyCheck::authorize('viewAny', …)` for the resource's model before it hands over to `Page::__invoke()`, so a refusal is a 403 before the table builds, after `resource()` has entered the parent boundary. It asks on every request to the list page's URI except the re-evaluation POST, which stays unasked until S2 is answered; a HEAD is asked as a GET is. The proof is `tests/ListPageViewAnyTest.php`: a refusing `viewAny` and a refusing `Gate::before()` answer 403 (both red before the change), beside an allowing policy, no policy and a policy without `viewAny`, which answer 200. The release notes carry the line drafted above, and the resources authorization page says the list asks `viewAny`.

## Amendment (2026-11-25): every route the list page owns (ADR-0154 S2)

The maintainer answered ADR-0154's S2 on 2026-11-25: a reader `viewAny` refuses reads and writes no rows of the resource through any route the list page owns. The Decision's scope sentence, which left those routes unsettled, is answered by this amendment; relation managers and the create, edit and view pages stay out of scope, and are reported below unchanged. This widens the breaking change.

### The routes, enumerated from the registration

`Resource::routes()` (`src/Resources/Resource.php:780-805`) registers these for the list page. Each is a route with the `resource` default; `tests/ListPageViewAnyTest.php` pins the list against the route table, so a route added later fails that test until it is placed.

| Method | Uri under the resource prefix | Handler | What it does |
| --- | --- | --- | --- |
| GET, HEAD | `/` | `ListRecords::__invoke` | draws the page and its table rows |
| POST | `/_oriel/reactive` | `ListRecords::__invoke` | re-evaluates the page and answers it whole, rows included, for a modal's state |
| POST | `/_oriel/columns/{orielTable}/{orielRegion?}` | `Page::persistColumns` | saves a table's column state through `persistColumnsUsing()` |
| GET, HEAD | `/options/{field}/{record?}` | `SelectOptionsController` | an async select's or a relationship filter's search; with `action` and `row` it resolves one row through the table's query for a row action's select |
| POST | `/options/{field}/{record?}` | `CreateOptionController` | a resource form select's create option submit, which writes a related record |
| POST | `/export/{action}` | `ListRecords::export` | starts an export of the rows the table draws |
| POST | `/import/{action}` | `ListRecords::import` | starts an import that creates or updates rows (not on a nested resource) |
| POST | `/import/{action}/upload` | `ListRecords::importUpload` | receives the import file and answers its headers (not on a nested resource) |
| GET, HEAD | `/import/{action}/example` | `ListRecords::importExample` | streams the importer's example file, no rows (not on a nested resource) |

Before this amendment only the first was asked: a refused reader got the full rows from the re-evaluation POST, and every other route ran its handler. The new tests were red on all eight before the change (21 failures: eight routes under a refusing policy, eight under a refusing `Gate::before()`, the rows test, and four nested routes).

### Built

One seam: `AuthorizeResourceAccess` (`src/Resources/AuthorizeResourceAccess.php`), route middleware on a group inside `Resource::routes()` that holds exactly the routes above. It enters the parent boundary first, so a nested list still answers a missing parent's 404 and a refused parent's 403 before its own `viewAny`, then asks `PolicyCheck::authorize('viewAny', …)` for the model, with the semantics the GET had: with no policy, or a policy with no `viewAny` method, only a refusing `Gate::before()` refuses. `ListRecords::__invoke()`'s own check, which skipped POST, is removed, so the gate is in one place. The middleware runs after the application's group middleware, so an unauthenticated reader still meets `auth` first. Proof: `tests/ListPageViewAnyTest.php`, each route answering 403 under a refusing policy and a refusing `Gate::before()`, beside an allowing policy, no policy and a policy without `viewAny`, under which each route answers for itself (200 for the page and its re-evaluation, the handler's own 404 for an unknown key elsewhere); the re-evaluation serves the rows when allowed and none when refused; four nested routes answer their parent's 404 before the 403.

The options routes are the resource's, not the list page's alone: their search also answers the create and edit forms' async selects, and the create option submit serves only those forms. A reader `viewAny` refuses now gets 403 from them on a create or edit page that itself still opens, since those GETs ask no policy (the table in the record above). v5 refuses that reader the create and edit pages whole, so a v5 reader never meets that half state. Raised with the build report, as whether to narrow the options routes to the table's answers.

### What v5 does, re-read at source

Read on 2026-11-25 at Filament's `5.x` branch, commit 6ae6e466. `CanAuthorizeResourceAccess` asks `static::getResource()::canAccess()` in `mountCanAuthorizeResourceAccess()` and again in `hydrateCanAuthorizeResourceAccess()` (`packages/panels/src/Resources/Pages/Concerns/CanAuthorizeResourceAccess.php:9-25`). Livewire runs mount on the first render and hydrate on every later request to the same component, and the page's table, its actions, its select searches, its column toggles and its export and import submits all run as such requests. So v5 asks `viewAny` on every request to the resource page component, not on every route: the export download route v5 registers outside any page (`packages/actions/routes/web.php`, `DownloadExport`) asks the `Export` model's `view` policy when one declares it, else that the reader created the export, and never `viewAny`. The record above and ADR-0154's stage 0 amendment say "on every later request"; read it as every later request to that page component. Oriel has no download route of that kind: the export submit is a list route and is now asked.

### Unchanged, reported

- Create, edit and view pages: their GETs and re-evaluation POSTs ask no policy; store, update, destroy, restore and force delete ask their own abilities, as the table in the record above says.
- Relation managers: their reads (the options route, the attach and associate pickers, an export submit, an import example) ask the related model's `viewAny` and answer 404 on refusal, the prefill read asks `viewAny` then `view`, and each write asks its own ability (`docs/resources/relation-managers.mdx`, the table under the policy section).

### What breaks, widened

An application whose model policy refuses `viewAny` to a reader now answers that reader 403 on every route above, not only the list GET: the re-evaluation that opens a row action's modal on the list, saved column state, the export and import actions, and the async selects and create option submits of the resource's forms. Migration is unchanged: grant `viewAny` where the list should stay open. The release notes line is widened to say so.

### Repaired after verification (2026-11-25)

An independent pass issued every route `Resource::routes()` registers for a resource with all four pages, a nested child and a relation manager, under a policy that refuses `viewAny` and allows every other ability, at 6a503482 and at this amendment. The list page's routes went from 200 (the re-evaluation, with the rows) or the handler's own answer to 403; every create, edit, view, relation manager and nested record route answered exactly what it answered before. Every mutation of the seam was killed: the check removed, the parent boundary asked after `viewAny`, and each of the nine list routes exempted in turn.

- The resources authorization page said a refused reader cannot "reach its rows any other way". That was too wide: the view and edit pages draw one record, and the list's `deleteAction()`, `restoreAction()` and `forceDeleteAction()` post to the edit page's destroy, restore and force delete routes, which ask `delete`, `restore` or `forceDelete` and not `viewAny`. The page now says the list's own routes, and names those three. Whether they ask `viewAny` too is put to the maintainer with the verification report, since they are registered with the edit page this amendment leaves unchanged.

## Amendment (2026-11-25): the whole resource, as v5

The maintainer answered on 2026-11-25, after the verification above: every route of a resource asks the model's `viewAny` first, as v5 does. With the gate on the list's routes only, a reader `viewAny` refuses could still delete a row (the list's row delete, restore and force delete post to the edit page's routes) and could open create and edit pages whose selects answered 403. The first amendment's scope sentence and its "Unchanged, reported" list are answered by this amendment for `viewAny`; whether the create, edit and view GETs also ask `create`, `update` or `view` stays open and is reported below. This widens the breaking change again.

### The routes, enumerated from the registration

Beyond the nine list routes in the first amendment, `Resource::routes()` (`src/Resources/Resource.php:749`) registers these, each carrying the `resource` default. A soft deleting resource registers the same set (restore and force delete are bound whatever the model, and refuse at runtime when it does not soft delete); a nested child registers the same set less the three import routes.

| Method | Uri under the resource prefix | Handler | What it asks after `viewAny` |
| --- | --- | --- | --- |
| GET, HEAD | `/create` | `CreateRecord::__invoke` | nothing |
| POST | `/create/_oriel/reactive` | `CreateRecord::__invoke` | nothing |
| POST | `/` | `CreateRecord::store` | `create` |
| GET, HEAD | `/{record}/edit` | `EditRecord::__invoke` | nothing |
| POST | `/{record}/edit/_oriel/reactive` | `EditRecord::__invoke` | nothing |
| PUT | `/{record}` | `EditRecord::update` | `update` |
| DELETE | `/{record}` | `EditRecord::destroy` | `delete` |
| PUT | `/{record}/restore` | `EditRecord::restore` | `restore` |
| DELETE | `/{record}/force` | `EditRecord::forceDestroy` | `forceDelete` |
| GET, HEAD | `/{record}` | `ViewRecord::__invoke` | nothing |
| POST | `/{record}/_oriel/reactive` | `ViewRecord::__invoke` | nothing |

A relation manager's `routes($resource)` (`src/Resources/RelationManagers/RelationManager.php:1046`) registers its routes under `{prefix}/{record}/{relation}`, each carrying the owner's `resource` default: store, show (the prefill read), update, destroy, bulk destroy, export, options, the three import routes (not under a nested owner), the four soft delete routes (only for a related model that soft deletes), and either attach, detach, bulk detach and the attach picker or associate, dissociate, bulk dissociate and the associate picker. Each asks after `viewAny` what `docs/resources/relation-managers.mdx` lists: the related model's abilities, with reads answering 404 on refusal.

`tests/ListPageViewAnyTest.php` pins every route registered with the `resource` default for a resource with all four pages, a soft deleting model and a `HasMany` manager whose related model soft deletes (38 routes), and for a nested child with all four pages (17 routes). A route added later fails that pin until it is placed in a dataset.

### Built

The middleware moved from the inner group to the outer prefix group of `Resource::routes()`, so it holds every route the method registers, and it is added to both prefix groups of `RelationManager::routes()` (the CRUD group and `relationshipRoutes()`). `AuthorizeResourceAccess` is unchanged: the owner's parent boundary first (a missing parent's 404, a refused parent's 403), then `PolicyCheck::authorize('viewAny', …)` for the resource's own model, once per request, with the same answers for `Gate::before()`, no policy and a policy without `viewAny`. On a relation manager route it asks the owner resource's model, then the manager's handler asks what it asked before. No handler asked `viewAny` of the resource's model, so no check became redundant; the handlers' `enterParentBoundary()` calls stay, as the first amendment kept them, and cost nothing on a second call because the parent is held per request.

Red first: under a policy that refuses `viewAny` and allows every other ability, the 29 record and manager routes of the plain resource answered what they answer when allowed (200 for the pages, re-evaluations and prefill read, 302 for the writes, the handler's 404 for an unknown export, import or options key), the delete really deleted, and 12 nested record routes did the same, 42 failures in all; after the change each answers 403 and nothing is deleted. Beside each, the allowing policy, no policy and a policy without `viewAny` answer as before (87 controls), and a nested child still answers a missing parent's 404 before its own 403. No other test in the suite relied on a refused reader reaching a page.

A divergence in order, recorded: the gate asks `viewAny` before the record is looked up, so a refused reader gets 403 for a record key that does not exist. v5's first render runs the page's own `mount()`, which resolves the record (404) and asks `update` or `view`, before the `mountCanAuthorizeResourceAccess()` hook, because v5's component runtime calls a component's own `mount` before its traits' mount hooks (that runtime's SupportLifecycleHooks.php, lines 34 and 35, at commit 214122a7 of its main branch). Oriel's order confirms nothing about the resource's records to a reader who may not list them.

### What each page asks, and what v5 asks (reported, not built)

Read on 2026-11-25 at Filament's `5.x` branch, commit 6ae6e466.

| Page | Oriel on its GET and re-evaluation after this amendment | v5 on mount, in order | v5 on every later request |
| --- | --- | --- | --- |
| Create | `viewAny` | `create` (`packages/panels/src/Resources/Pages/CreateRecord.php:71-83`), then `viewAny` (`Concerns/CanAuthorizeResourceAccess.php:9-13`) | `create` (`CreateRecord.php:85-89`) and `viewAny` (`CanAuthorizeResourceAccess.php:15-19`) |
| Edit | `viewAny` | the record resolved, `update` on it (`EditRecord.php:96-110`), then `viewAny` | `update` (`EditRecord.php:112-116`) and `viewAny` |
| View | `viewAny` | the record resolved, `view` on it (`ViewRecord.php:73-87`), then `viewAny` | `view` (`ViewRecord.php:89-93`) and `viewAny` |

So a reader `update` refuses still opens Oriel's edit form (the save answers 403), and a reader `view` refuses still opens the view page; v5 refuses both. That is the remaining decision from the original record's table, put to the maintainer with this build's report.

A nested page in v5 also asks every ancestor resource's `canAccess()`, that is each ancestor model's `viewAny`, after resolving the parent chain: `bootInteractsWithParentRecord()` on the first render and `hydrateInteractsWithParentRecord()` on every later request (`packages/panels/src/Resources/Pages/Concerns/InteractsWithParentRecord.php:28-46`, the loop at `:78-89`). Oriel's parent boundary asks `view` or `update` on each ancestor record (`Resource::authorizeAsParent()`, `src/Resources/Resource.php:327`) and not the ancestors' `viewAny`, so each resource asks its own model's `viewAny` only. Not added here; put to the maintainer with this build's report.

### What breaks, widened

An application whose model policy refuses `viewAny` to a reader now answers that reader 403 on every route of the resource: the create, edit and view pages and their re-evaluations, the store, update, destroy, restore and force delete routes, and every relation manager route registered for it, beside the list's routes. An application that lets a reader view or edit single records without `viewAny` loses that. Migration: grant `viewAny`, or serve that reader from a plain page. An application with no policy, or a policy without `viewAny`, sees no change. The playground declares no `viewAny` policy and no `Gate::before()`, so none of its pages or tests changes answer. The release notes line is widened to say so.

### Repaired after verification (2026-11-25)

An independent pass registered a plain resource, a soft deleting resource with trashed binding opted in, a nested child of it, and on the soft deleting resource a `HasMany` manager whose related model soft deletes and a `BelongsToMany` manager, then issued all 57 routes they register (114 requests, GET and HEAD apart) at fa52313c and at this amendment. Under a policy that refuses `viewAny` and allows every other ability, every request answers 403 at this amendment, for an existing record and a missing one alike, except the nested child's 22 requests under a missing parent, which answer the parent boundary's 404 first; 82 of them answered otherwise at fa52313c. Under a refusing `Gate::before()` every request answers 403. Under an allowing policy every request answers what it answered at fa52313c, existing and missing record alike, and each request asks `viewAny` once. The same holds on a compiled route collection, the path `route:cache` takes. The build is right; two findings were repaired.

- The pivot family was unpinned. The test registered only a `HasMany` manager, so exempting the attach, bulk detach, attach picker or detach route from the gate turned no test red. `tests/ListPageViewAnyTest.php` now registers a `BelongsToMany` manager on the resource (its CRUD writes left out, as `LvNotes` covers them), pins its ten routes (48 for the resource in all), and asks the four pivot routes under the refusing policy and the three controls; each of the four exemptions now turns one test red.
- The record did not say how the relation manager routes stand to v5. A v5 relation manager is its own component, and its later requests (a row action, a bulk action, the attach picker) do not hydrate the owner page, so they never ask the owner resource's `canAccess()`. They ask only `canViewForRecord()` on boot, which is the related resource's `canAccess()` when one is set, else the related model's `viewAny` (`packages/panels/src/Resources/RelationManagers/Concerns/CanAuthorizeAccess.php:11-22`, `packages/panels/src/Resources/RelationManagers/RelationManager.php:319-337`, at 6ae6e466). The owner's `viewAny` on every manager route is the maintainer's election and goes past v5: a reader `viewAny` refuses cannot open the owner page in v5 either, so the difference reaches only a request made without the page. Recorded as a divergence here and in the authorization parity row.

## Amendment (2026-11-25): the create, edit and view pages ask their own abilities

The maintainer decided on 2026-11-25, after the second amendment's report: the create, edit and view pages ask their relevant permissions, as v5's do, so a CRUD resource behaves as v5's. The second amendment's "What each page asks" table and its nested paragraph are answered here. This widens the breaking change again.

### What v5 does, re-read at source

Read on 2026-11-25 at Filament's `5.x` branch, commit 6ae6e466, under `packages/panels/src/Resources/`.

- Create: `mount()` calls `authorizeAccess()`, which is `static::getResource()::authorizeCreate()`, and `hydrate()` calls it again on every later request (`Pages/CreateRecord.php:71-83`, hydrate `:85-89`).
- Edit: `mount($record)` resolves the record, then `authorizeAccess()`, which is `authorizeEdit($this->getRecord())`, the `update` ability on that record; `hydrate()` asks it again (`Pages/EditRecord.php:96-110`, hydrate `:112-116`).
- View: the same with `authorizeView($this->getRecord())`, the `view` ability (`Pages/ViewRecord.php:73-87`, hydrate `:89-93`).
- Each `authorize*()` is `get*AuthorizationResponse()->authorize()` (`Resource/Concerns/HasAuthorization.php:252-265`), which throws Laravel's `AuthorizationException`, so a refusal is a plain 403, or the status a denying `Response` carries. There is no redirect and nothing subtler. The create, edit and view responses also honour a legacy `canCreate()`, `canEdit()` or `canView()` override that can only deny (`:72-101`); Oriel's equivalent hook for create and update is `authorizeMutation()`.
- A nested page resolves the whole parent chain, then asks every ancestor resource's `canAccess()`, that is each ancestor model's `viewAny`, on the first render (`Pages/Concerns/InteractsWithParentRecord.php:28-36`, `mountParentRecord()`) and on every later request (`:38-46`), in the loop at `:78-89`.

### Built

`Page::__invoke()` calls a protected `authorizeAccess()` (v5's name, empty on `Page` as on v5's `ListRecords`) once the request is in hand and before anything builds, so a page's GET, its HEAD and its re-evaluation POST each ask it once. `CreateRecord` asks `authorizeMutation('create')`, `EditRecord` resolves the record (404 first) and asks `authorizeMutation('update', $record)`, the hook the store and update routes ask, so an override there reaches the page as it reaches the save, and `ViewRecord` resolves the record and asks `PolicyCheck::authorize('view', $record)`. Each runs after the route middleware's `viewAny`, so the order recorded in the second amendment stands: `viewAny` first, then the record, then the page's ability. The write routes ask what they asked before. With no policy, or a policy without the method, a page stays open unless a `Gate::before()` callback refuses, as everywhere else.

A nested resource's create and edit pages ask the child's ability only, as v5's do; the nested writes still ask the parent's `update` first (`authorizeWrite()`), so a reader refused the parent's `update` opens the form and is refused on saving, which is unchanged from before and matches v5's pages. This is put to the maintainer below.

`Resource::getParentRecord()` asks `PolicyCheck::authorize('viewAny', …)` for the parent resource's model after that parent resolves, passes `assertWithinParent()` and `authorizeAsParent()`, once per request since the parent is held. The recursion resolves the outermost ancestor first, so every ancestor is asked, each after its own lookup, and a missing parent's 404 comes before its 403. It sits outside `authorizeAsParent()`, so an override there does not drop it, as an override cannot drop the route middleware's `viewAny`.

### Every link and redirect core builds to these pages

| Place | What it checked before | What v5 does | Now |
| --- | --- | --- | --- |
| List row link, the default record url (`ListRecords::content()`) | page registration only: view, else edit | the table's view, then edit, action that is not hidden for the row, each hidden on `canView()` or `canEdit()` (`Pages/ListRecords.php:178-215`) | `Resource::getRecordPageUrl()`: view when the reader may view the row, else edit when `canWrite('update')`, else no link. Fixed, red first |
| Global search result url (`HasGlobalSearch::getGlobalSearchResultUrl()`) | page registration only | none for a nested resource, view if `canView()`, else edit if `canEdit()`, else the list opening its view or edit modal for a resource without that page, else null (`Resource/Concerns/HasGlobalSearch.php:87-125`); Oriel has no url that opens a row's modal, so that arm stays null | the same helper. Fixed, red first |
| Record breadcrumb, own and ancestors (`InteractsWithHeader::recordBreadcrumb()`) | view if `PolicyCheck` view, else edit if `PolicyCheck` update | the same rule (`Pages/Page.php:273-278`) | the same helper, so the edit link asks the hook the edit page asks. Fixed for an `authorizeMutation()` override, red first |
| Redirect after create (`CreateRecord::getRedirectUrl()`) | always the edit page | view if `canView()`, else edit if `canEdit()`, else the list (`Pages/CreateRecord.php:344-368`; superseded by the fourth amendment: v5.9.0 `CreateRecord.php:331-355`, and core now follows it) | the edit page when `canWrite('update')` (ADR-0029 R3), else the helper, else the list. Fixed, red first; the order is put to the maintainer below |
| Redirect after save (`EditRecord::getRedirectUrl()`) | the list | stays on the edit page when it still may, else view, else the list (`Pages/EditRecord.php:408-433`; superseded by the fourth amendment: v5.9.0 `EditRecord.php:390-415`, and core now follows it) | unchanged: the list asks `viewAny`, which the save already passed |
| Redirects after destroy, restore and force delete | the list | the list | unchanged, for the same reason |
| List's New action (`ListRecords::getHeaderActions()`) | `canWrite('create')` | `CreateAction` hidden on `canCreate()` | unchanged: stricter than or equal to what the create page asks |
| View page's Edit action (`ViewRecord::getHeaderActions()`) | `canWrite('update', $record)` | `EditAction` hidden on `canEdit()` | unchanged, for the same reason |
| A relation manager's redirect after a write (`RelationManager::getRedirectUrl()`, the owner's edit page) | every write asks the owner's `authorizeWrite('update')` first | a manager redirects nowhere; it is a component on the page | unchanged: the reader just passed the check the edit page asks |
| Parent and resource index crumbs | none | the same crumbs | unchanged: the ancestor's `viewAny` is now asked on the child's route, so its index link opens |
| Navigation item | `viewAny` (ADR-0154 D7) | `canAccess()` | unchanged |
| Record navigation's neighbour links (`InteractsWithRecord::recordNavigation()`) | none: every neighbour links to the current page kind | none in v5's core | not built, put to the maintainer below; moot since the feature is withdrawn (ADR-0075's amendment) |
| Notifications | no core notification links to a resource page | | nothing to change |

`Resource::getRecordPageUrl(Model $record): ?string` is the one rule. Its edit arm asks `canWrite('update')`, which on a nested resource also asks the parent's `update`, so a record link skips the edit page of a nested record whose parent refuses `update` though the page would open: no link leads to a 403, and the divergence is recorded in the authorization parity row.

### Proof

`tests/ResourcePageAbilityTest.php`, red on 43 of its cases before the change. For each page kind and each request kind (GET, HEAD, re-evaluation POST), with `viewAny` allowed: a refusing policy answers 403, and a `Gate::before()` that refuses only the page's ability with no policy answers 403; beside them an allowing policy, no policy and a policy without the method answer 200. A policy that allows one record and refuses another opens the first and refuses the second, on the GET and the re-evaluation. The policy logs each ask, and each page request asks `viewAny` once and its own ability once, the record abilities with the page's record. The write routes keep their abilities. A nested route answers a missing parent's 404, then 403 when the parent resource's `viewAny` refuses, then its own answer when it allows, on the list, its re-evaluation, the create, edit and view pages and the store; a nested create or edit page opens when the parent's `update` is refused while its write answers 403. A pin classifies every page route of a resource by the ability it asks, so a page route added later fails it until placed. The links: list rows, a global search result, the redirect after create and an ancestor's record crumb, each under view allowed, view refused with update allowed, and both refused, the crumb under an `authorizeMutation()` override.

Mutations against the committed change, each reverted by reverse patch, each turned the file red: dropping the create, edit or view ask on the GET only, and on the re-evaluation only; asking `view` of the model class and `update` of another record; dropping the ancestor `viewAny`; and three link rules (view unchecked, edit asked of the policy alone, the create redirect unchecked).

### Behaviour changes in the suite

`tests/BreadcrumbsTest.php` read the view page as a reader `view` refuses to show the record crumb linking to edit, and to nothing when `update` is refused too. That reader now gets 403 on the view page, so the test reads the edit page, and the unlinked crumb is proven on an ancestor in the new test. No other core test relied on opening a page without its ability.

### What breaks, widened

An application whose model policy declares `create`, `update` or `view` and refuses it to a reader who opens that page today now answers that reader 403 on the page and its re-evaluation, and on a nested resource's routes when an ancestor's policy refuses `viewAny`. A list row, a search result or a breadcrumb that linked such a reader to the page now links to the page they may open, or to nothing, and the redirect after create goes to the view page or the list when the reader may not update the new record. Migration: grant `create`, `update` or `view`, or the ancestor's `viewAny`, where the page should stay open; a policy without the method already does. An application with no policy sees no change. The release notes line is widened to say so.

### Open, put to the maintainer

- The redirect after create keeps ADR-0029 R3's edit page first, where v5 tries the view page first. Recorded as a divergence in the authorization parity row until answered. Closed by the fourth amendment: both redirects follow v5.
- Record navigation links every neighbour to the current page kind without asking the neighbour's `view` or `update`. Asking it needs each neighbour's model and a choice between drawing a refused neighbour as an edge, which the wire already reads as the end of the set, and skipping to the next allowed record, which moves the position readout. Not built. Closed on 2026-11-25: record navigation is withdrawn (ADR-0075's amendment).
- A nested resource's create and edit pages do not ask the parent's `update`, as v5's do not, though the writes do.

### Independent verification (2026-11-25)

An independent pass registered a soft deleting resource with all four pages and a relation manager, a child nested under it and a grandchild nested under the child, each model under a policy that logs and refuses one named ability. It called every route the four registrations make (104 requests, the soft deleting resource's record routes with a live and a trashed key, each write rolled back) under fifteen refusals: none, `create`, `update` and `view` of each of the three resources and of the manager's model, and `viewAny` of the two ancestors, at 26924ed8 and at the amendment. With nothing refused every route answered the same at both. Under each page ability exactly that page's GET, HEAD and re-evaluation changed, from 200 to 403. Under an ancestor's `viewAny` every route of its nested descendants changed to 403, writes and the options, columns and export routes included, as v5's hydrate asks it on every later request, and the manager's routes did not change. Each rule was re-read at 6ae6e466 and matches the citations above.

Two findings, one fixed and one recorded.

- A form select's options GET and its create option POST did not ask the page's ability. In v5 a select's search and its create option action are later requests to the page component, so `hydrate()` asks `create` or `update` first; here a reader the create page refuses could still search its form's options and create a related option through it. `Resource::searchOptions()` now asks `authorizeMutation('create')`, or `authorizeMutation('update', $record)` with a record, when the field is a form select (a table select or filter keeps `viewAny` alone, as the list page does), and `CreateOptionController` asks the same after the record resolves. Red first in `tests/ResourcePageAbilityTest.php`, on the create form and the edit form, the search and the create option each.
- A refused outer ancestor answers before an inner parent is looked up. v5's `resolveParentRecord()` resolves the whole chain, then the loop asks every ancestor (`Pages/Concerns/InteractsWithParentRecord.php:94-150`, `:78-89`), so `/projects/1/tasks/9/subtasks` with the project's `viewAny` refused is a 404 in v5 and a 403 here. Oriel keeps its order, which the parent boundary already had for `authorizeAsParent()`: a refused ancestor confirms nothing below it. Recorded as a divergence here and in the authorization parity row.

Of the three open questions above, the first two are closed and the third stands.

### Remaining differences from v5, collected (2026-11-25)

Gathered after ADR-0154's stage 3 so a maintainer finds them in one place; each also stands in the authorization parity row (`docs/filament-parity.md:409`). Nothing here is decided or changed.

- A record link's edit arm asks `canWrite('update')`, which on a nested resource also asks the parent's `update`, so it skips an edit page that would open (recorded above).
- Record navigation links each neighbour to the current page kind and asks nothing (open above); v5's core has no record navigation to compare. Gone with the feature on 2026-11-25 (ADR-0075's amendment).
- A `viewAny` refusal answers with the status and message of the policy's denying response, since `PolicyCheck` throws through `Gate::inspect()->authorize()` and Laravel renders a status carrying `AuthorizationException` as that status, so a `denyAsNotFound()` is a 404. v5's resource pages call `abort_unless(static::getResource()::canAccess(), 403)` (`packages/panels/src/Resources/Pages/Concerns/CanAuthorizeResourceAccess.php:22-25` at 6ae6e466), a bare 403 whatever the policy says. Its create, edit and view abilities go through `authorize()` and keep the response's status, as Oriel's do. Not previously named as a difference; read from both sources, not run.
- A refused outer ancestor answers 403 before an inner parent is looked up, where v5 resolves the whole chain first and answers a missing inner parent 404 (recorded above).

## Amendment (2026-11-25): both redirects follow v5

The maintainer decided the first open question above and the first two collected differences: the redirect after create and the redirect after save now follow v5, as recorded in ADR-0029's amendment of this date with the v5.9.0 citations. After create: the view page when the reader may view the record, else the edit page when they may update it, else the list. After a save: the edit page while the reader may still update the record, else the view page, else the list. Both are taken out of the collected list above. The links table's two redirect rows describe the state before this amendment.

Red first in `tests/ResourcePageAbilityTest.php`, seven of fourteen cases: each branch of both rules on a resource with a view page, on one without it, and on a nested resource. The policy refuses `update` on a record named Locked, so a save can take the reader's update away. Mutations against the committed change, each reverted by reverse patch, each turned the file red: the edit redirect never staying, skipping the view page, sending a refused reader to the view page unchecked, and the create redirect trying the edit page first.


## Amendment (2026-11-26): ADR-0157

The list page gains one route, `GET /_oriel/tab-badges/{orielTable}/{orielRegion?}` to `Page::tabBadges`, which answers a table's lazy tab badges. It sits inside `AuthorizeResourceAccess` with the other list routes, so a reader `viewAny` refuses is refused the counts as the list. This settles the authorization of that endpoint only. `tests/ListPageViewAnyTest.php` places it and asserts the 403.

## Amendment (2026-12-03, round 37, decision D32): the gate takes its resource as a parameter

`AuthorizeResourceAccess` read the resource only from the route's `resource` default, so an application's own route beside a resource had to repeat `->middleware(AuthorizeResourceAccess::class)->defaults('resource', X::class)`, and a route group could not carry it (a group has no `defaults()`). The playground forgot the gate three times. The middleware now also takes the resource as its parameter, `AuthorizeResourceAccess::class.':'.X::class`, on a route or on a group; the default form keeps working, and the resource's own routes still use it. Chosen over a hook on `Resource` that registers the application's routes: v5 has no equivalent (its custom writes live in Livewire components), and the application keeps registering every route itself.

A parameter and a default that name different resources is a configuration error with no safe reading, so it throws a `LogicException` naming the route when the route is requested (decisions D8 and D9: refuse loudly). A parameter that is not a `Resource` class throws an `InvalidArgumentException` naming the route, and a route that carries the gate and names no resource throws a `LogicException`, where it was a fatal on null. The parameter is a string after the colon, so a class name's backslashes pass through `route:cache` (proved by writing the compiled routes out with `var_export` and loading them back). The gate still asks `viewAny` only: the docs page `resources/authorization-and-tenancy` says so and that a route without the gate is not covered by the resource's `canAccess()` or policy. Additive, no BREAKING. Tests: `tests/ResourceGateParameterTest.php`.

## Amendment (2026-12-04, round 38, decision D34): the write routes ask their page's canAccess()

Round 36 proved a gap. With `canAccess()` returning `false` on an `EditRecord` or a `CreateRecord` subclass, the page's GET and its reactive and call routes answered 403, but `store`, `update` and `destroy` answered 302 and changed the row. Only the routes that enter through `Page::enterEndpoint()` asked `canAccess()`; the write handlers never did. v5 asks on every request: `abort_unless(static::canAccess(), 403)` in `mountCanAuthorizeAccess()` and again in `hydrateCanAuthorizeAccess()` (`packages/panels/src/Pages/Concerns/CanAuthorizeAccess.php:7-15`, and `Resources/Pages/Concerns/CanAuthorizeResourceAccess.php`, read at v5.9.0), and Oriel's overview page and parity row said Oriel does. The maintainer decided "Ask canAccess" on 2026-12-04.

**Where it lives.** One place, `Page::middleware()`, which already carries the session write guard for every route bound to a page class. It now also asks `static::canAccess()` and answers `abort(403)`, the same response `enterEndpoint()` gives an Inertia and a JSON request, before any handler runs and so before a record is looked up. A route added later to a page class asks it without remembering to: `store`, `update`, `destroy`, `restore`, `forceDestroy`, and also the list page's `export`, `import`, `importUpload` and `importExample` routes, which had never asked `canAccess()` (the save without navigating posts to `store` or `update`). `enterEndpoint()` keeps its own ask for the endpoints it serves, so a host that disables middleware in a test still reads a refusal. `tests/PageWriteAccessTest.php` walks `Resource::routes()`, takes every route bound to a `Page` subclass, closes every page and fails on any route that does not answer 403, then asserts a red answer and an unchanged row per route.

**Relation manager writes.** A manager's routes name no page (the owner page is not in the route), so the controller cannot read the page that drew it. `RelationManager::isWritableOn()` already lists the pages that may host a write (the edit page, a related records page naming the manager, every page when `$writableOnAnyPage` is set); it now also requires that such a page allow its own `canAccess()`, and `writableParent()` asks it first, before the parent resolves. Any one hosting page that allows is enough, and a write is refused when none does. A view page is never a host unless the manager opts in, so a view page that allows access cannot lend a write the edit page refuses. Chosen over asking the page named in the request, because no request names one, and over asking every page, which would refuse a write a hosting page allows. **Order change:** the structural 403 of ADR-0037's amendment (no edit page and no related records page) now comes before the parent is looked up, where it came after; it depends on no row and confirms nothing about one. The read only switch keeps its place after the parent resolves, as `RelationManagerReadOnlyTest` pins.

**Confirmed 2026-12-07.** The maintainer was asked whether any one allowing page should suffice when several pages host one manager or all must allow, and chose "Any page allows (Recommended)" (decision D38). It stays as built, and it is also the rule of the create-option route below.

**BREAKING.** An application that overrides `canAccess()` on a resource page now has that page's writes refused as well as its reads, and a manager whose hosting pages all refuse access loses its writes. A page that does not override `canAccess()` answers as before.

## Amendment (2026-12-04, round 38 final audit): a select's create-option route asks the pages that draw its form

The D34 walk covered the routes bound to a page class. One write route a resource registers is bound to none: `POST {prefix}/options/{field}/{record?}` (`CreateOptionController`), which creates a related row for a select. With every page of the resource refusing `canAccess()` it still answered 302 and created the row, after only the related model's `create` policy. It names no page, so as for a manager's writes the controller asks the pages that draw the form: the edit page and the list page's modals when the route carries a record, the create page and the list page when it does not. Any declared host that allows is enough, the answer is 403 when none does, and the ask comes before the record is looked up. A resource declaring none of those pages asks nothing, as before. **BREAKING** only for an application whose create and edit pages all refuse `canAccess()` and relied on the option still being created.
