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
