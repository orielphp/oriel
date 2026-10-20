# ADR-0124: The policy default

Status: accepted

Date: 2026-10-01

## Terms used in this record

- **A mutation handler**: a route Oriel registers itself that writes. A resource's `store`, `update`, `destroy`, `restore` and `forceDelete`, and a relation manager's `store`, `update`, `destroy`, `bulkDestroy`, `attach`, `detach`, `bulkDetach`, `associate`, `dissociate` and `bulkDissociate`, plus a manager's import submit and upload.
- **The policy default**: the check each of those handlers runs before it writes, asking the model's Laravel policy for an ability named for the action.
- **The scope belt**: resolving a row through the resource's scoped query, or a child through its parent's relation, so a row outside the scope answers 404.
- **An ability**: the name of a policy method, such as `delete` or `deleteAny`.
- **The owner**: the parent record a relation manager hangs from.

## Context

ADR-0121 D2 mitigated M6 (mutation routes exist whether or not the author declared the action) with `routes(except:)` and left the default open. ADR-0123 D3 filed the remaining half: none of these handlers authorized anything, and v5's resource actions check the model policy. A search for `Gate::` over `src/` found it only in the two download controllers, which are not mutation handlers. This record builds that default.

## Decision

**D1. Every mutation handler asks the policy, with v5's ability names, after the scope belt.** The check is `PolicyCheck::authorize($ability, $subject)`. When `Gate::getPolicyFor($subject)` returns a policy that declares the method, `Gate::inspect()` answers and a refusal is a 403. Otherwise nothing is asked beyond what v5 still asks there, a `Gate::before()` callback that refuses (read through the protected `callBeforeCallbacks()`, as v5 does with `invade()`, and pinned by a guard test).

| Handler | Ability | Subject | v5 source |
| --- | --- | --- | --- |
| resource `store` | `create` | the model class | `Resource/Concerns/HasAuthorization.php`, `getCreateAuthorizationResponse` |
| resource `update` | `update` | the record | `getEditAuthorizationResponse` |
| resource `destroy` | `delete` | the record | `getDeleteAuthorizationResponse` |
| resource `restore` | `restore` | the record | `getRestoreAuthorizationResponse` |
| resource `forceDelete` | `forceDelete` | the record | `getForceDeleteAuthorizationResponse` |
| manager `store` | `create` | the related class | `InteractsWithRelationshipTable.php`, `getCreateAuthorizationResponse` |
| manager `update` | `update` | the child | `getEditAuthorizationResponse` |
| manager `destroy` | `delete` | the child | `getDeleteAuthorizationResponse` |
| manager `bulkDestroy` | `deleteAny` | the related class | `getDeleteAnyAuthorizationResponse` |
| manager `attach`, `associate` | `attach`, `associate` | the related class | see D4 |
| manager `detach`, `dissociate` | `detach`, `dissociate` | the child | see D4 |
| manager `bulkDetach`, `bulkDissociate` | `detachAny`, `dissociateAny` | the related class | see D4 |

Page and relation manager reads, the reactive routes, the export routes and the import example are not asked. Export and import answer only for a visible, enabled action of that key (ADR-0106, ADR-0107). Inline editable cells, reorder, item actions and a row action posting to the application's own controller are not Oriel handlers; v5 does not check them either (`HasAuthorization.php` states that inline editable columns bypass these checks and that custom actions need manual authorization).

**D2. No policy, or a policy without the method, allows. This is the maintainer facing decision.** It matches v5's default (`get_authorization_response()` in `packages/panels/src/helpers.php`: with `checkPolicyExistence` left on, only a policy that has the method is asked, and strict mode is opt in). The alternative, refusing when no policy answers, would make every application without a policy answer 403 on every write. Taking v5's default means an application that never wrote a policy keeps working, and one that did starts being asked. The playground's `UserPolicy` declares only `prefill`, so it keeps working too.

**D3. Order: scope, then owner, then ability, then Precognition and validation, then the write.** The record or parent is resolved first (404 for a row outside the scope), the policy is asked second (403), and a denied `store` or `update` is refused before the form request validates, a Precognition request included. A scoped out row therefore never answers 403, and a 403 confirms nothing about a row the reader could not reach.

**D4. Six manager abilities are stricter than v5, on purpose.** v5.9.0's `RelationManager::getDefaultActionAuthorizationResponse()` states that associate, attach, detach, their bulk forms and dissociate "only check `isReadOnly()`" and consult no policy method. Oriel asks `attach`, `detach`, `detachAny`, `associate`, `dissociate` and `dissociateAny` when the related model's policy declares them, which a Laravel policy rarely does unless its author wants them honoured. A policy method written with a three argument Nova style signature would receive one argument and fail, which is a documented consequence of choosing these names. The parity row records the divergence.

**D5. The owner's `update` is asked before a manager writes.** v5 reaches a relation manager only from the owner's edit page, which requires the owner's update, and a view page's managers are read only by default. Oriel's manager routes have no such page in front of them, so each write handler and the import submit and upload ask `$resource::authorizeMutation('update', $parent)` first. A resource that opts out (D7) also opts its managers out of this check. The reviewer found the gap by execution: a project policy denying `update` and `view` still let `POST /{project}/members` create a member.

**D6. A detach or dissociate authorizes only a row the relation holds.** The child is resolved through the parent. A key the relation does not hold, or holds only behind a global scope, writes nothing and answers as it always did, a redirect with the notification, so a reader learns nothing about another parent's row. First built as a 404, which two playground tests (a detach of another project's pivot row) showed was a behaviour change, so it was reverted to the silent no-op. The reviewer then found that a scope hidden related row skipped the policy while the raw pivot delete still ran; the write now receives no key for such a row. This changes one case for an application with no policy: a pivot row whose related model is hidden by a global scope is no longer detached by the single detach route (the table never draws such a row).

**D7. The opt-out is overriding one hook.** `Resource::authorizeMutation(string $ability, ?Model $record = null)` and `RelationManager::authorizeMutation(Model $parent, string $ability, ?Model $record = null)` default to the policy check. An empty body opts out; any body answers differently. `routes(except:)` (ADR-0121 D2) still unbinds a route outright. v5's `skipAuthorization()` is a shared static on the resource trait; a per class method has no shared state.

**D8. Residues, stated.** The bulk routes ask the `Any` ability once and not `delete` per record, as v5 does unless a bulk action opts into `authorizeIndividualRecords()`: a policy that refuses `delete` for one record while allowing `deleteAny` does not stop that record in a bulk delete. The check asks Laravel's default guard through `Gate`; v5 asks its panel's guard, so an application whose user exists only on a named guard must call `Auth::shouldUse()` (the `auth:guard` middleware does). Per record authorization for bulk actions stays the rejected row in `docs/filament-parity.md`.

## Blast radius, priced at entry and measured

The default is BREAKING for an application whose policy declares a mutation ability that answers narrower than its route middleware: it answers 403 where it answered 200. Measured against the three repos with no policy registered or only `prefill`: oriel 5032 tests at the start and 5032 existing tests unchanged after (the suite grew by new tests only), the playground's 632 non browser tests, two of which pinned the first design's 404 for a foreign detach and drove D6. An application with a conventionally named policy (`ProjectPolicy::delete`) now enforces it on the routes it already exposed; that is the point of the change.

## Falsifiers and mutations

`tests/MutationAuthorizationTest.php` (132 tests): for each of the 15 handlers a denied 403 with nothing written, an allowed 200, no policy 200, a policy without the method 200, and the ability asked alone; a scoped out row 404 with a policy denying everything and with none; the record handed to a per record ability; the owner's update; `Gate::before()` in its three forms; guest and nullable user; Precognition; the two opt outs; the two import routes.

## Review

An Opus reviewer probed the route table by execution (by an agent, labelled as such). Findings: HIGH detach skipping the policy for a scope hidden row (fixed, D6), MEDIUM manager writes never checking the owner (fixed, D5), MEDIUM six abilities stricter than v5 (recorded, D4), LOW `Gate::before()` ignored without a policy (fixed, D1), LOW default guard (documented, D8), INFO bulk bypass equal to v5 (documented, D8). Clean: deny responses, `denyAsNotFound`, method override, Precognition order, naming convention policies, subjects, scope before policy leaking nothing.

## Amendment 2026-10-03: the soft-delete family on a manager

A relation manager gained four handlers, asking four more abilities. v5.9.0 asks all four itself (`RelationManager::getDefaultActionAuthorizationResponse()`, lines 364 to 368, through `InteractsWithRelationshipTable`'s `getForceDeleteAuthorizationResponse`, `getForceDeleteAnyAuthorizationResponse`, `getRestoreAuthorizationResponse` and `getRestoreAnyAuthorizationResponse`, lines 244 to 271), so unlike D4 these are not stricter than v5.

| Handler | Ability | Subject | v5 source |
| --- | --- | --- | --- |
| manager `restore` | `restore` | the child | `getRestoreAuthorizationResponse` |
| manager `forceDelete` | `forceDelete` | the child | `getForceDeleteAuthorizationResponse` |
| manager `bulkRestore` | `restoreAny` | the related class | `getRestoreAnyAuthorizationResponse` |
| manager `bulkForceDelete` | `forceDeleteAny` | the related class | `getForceDeleteAnyAuthorizationResponse` |

The order is the other manager writes' own: the owner resolves and its `update` is asked (D5, through `writableParent()`), then the child resolves through the owner's relation (a trashed child is reachable only once the manager returns `SoftDeletingScope` from `recordRouteBindingWithoutScopes()`, and only through its own owner, so another owner's is a 404), then the child's ability. D8 holds for the bulk pair: the `Any` ability is asked once and a policy that refuses `restore` for one child while allowing `restoreAny` does not stop that child in a bulk restore. A bulk write on a manager that allows duplicates is refused, as bulk delete is. The four routes bind only for a manager whose related model uses `SoftDeletes` (decided in `routes()`, as `relationshipRoutes()` decides its family), because a policy that denies `delete` and declares no `forceDelete` method asks nothing, so a route bound for every manager let a permanent delete through where none was drawn; `getUrl()` for them on any other manager throws a `LogicException` naming it. The single and bulk force delete and restore act on trashed rows only, a live child answering 404 exactly as an unresolvable key does (before the ability is asked) and counting as a failure in a bulk report, and the resource's own `restore` and `forceDestroy` handlers follow the same rule, both checking the trait rather than the method name.

## Amended by ADR-0146 (2026-10-20)

D1's policy default reaches global search. The review's D9 added `PolicyCheck::allows('viewAny', model)` to `canGloballySearch()`, so a read surface asks the policy as the write handlers do, with the same rule: allow when no policy or method exists, and honour a refusing `Gate::before()`. This is a read, so it uses `allows()` and not the mutation path, and no write handler changed.
