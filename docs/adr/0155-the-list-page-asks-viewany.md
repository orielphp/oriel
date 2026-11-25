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
