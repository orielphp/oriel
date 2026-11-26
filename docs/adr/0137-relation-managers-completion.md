# ADR-0137: RelationManagers completion, the first slice

Status: accepted. Builds the first three members of the inventory taken against Filament v5.9.0 (222ece3, unchanged since the last election). The row stays `partial` and its remainder is named and sized below. HasManyThrough and HasOneThrough stay refused.

## Inventory

Thirty two v5 members were read at the clone and each placed against the seam Oriel owns. Covered already: header actions and their record scope, the table's own filters, search, sort and pagination under `queryStringIdentifier`, attach, detach, associate and dissociate with pivots, the picker, the parent scoped 404 boundary, the policy default on every mutation, and a manager as a deferred region by composition (a `Region` and `DeferredRegion::whenVisible`, though the playground draws a plain region, so the deferred path is unproven on a manager). Saved views and the responsive table work inside a manager because it is an ordinary Table, but no test pins either on a manager. Five names in the brief are not v5 members (`defaultCurrentActiveTab`, `hasInverseRelationship`, `getPivotTable`, `shouldBeLazy`, `defaultTableRecordsCountMultiplier`); the real ones are `getDefaultActiveTab`, `getInverseRelationship` and `isLazy`.

## Decisions

**D1. The owner record, additive (M, built).** `getOwnerRecord()` is readable in `table()` and `form()`. `getTable($parent)` and `relationshipForm()` build the manager through `forOwner()`, which sets an instance property, so there is no static state and two owners in one request do not leak. `relationshipForm()` takes an optional second argument, so no signature broke. The modal build path has only a URL and passes a lazy closure that resolves the owner through `Resource::resolveRecord`, running a query only if `form()` reads the owner. Unset, the accessor throws a `LogicException`. Deviation: the static `mutateFormDataBeforeCreate` and `mutateFormDataBeforeSave` and `handleRecordUpdate` stay ownerless, because a signature change breaks existing overrides; `handleRecordCreation($parent, ...)` already receives the owner. Filed S, needs a decision.

**D2. Restore and force delete, single and bulk (M, built).** Four routes: `{child}/restore`, `{child}/force`, `bulk-restore`, `bulk-force-delete`. Each asks the owner's `update` first, resolves the child through the owner's relation with the soft delete scope dropped, then asks `restore`, `forceDelete`, `restoreAny` or `forceDeleteAny`. v5 asks all four itself. The bulk pair is the manager's own (the Resource has only the single routes) and reports through `BulkProcessingReport`. Factories `restoreAction`, `forceDeleteAction`, `restoreBulkAction` and `forceDeleteBulkAction` build on the presets.

**D3. Pivot split on create (S, built).** Run first, the failure was a 500 `PDOException` on an unguarded model and a silent drop on a `$fillable` one. The create write now peels the declared pivot columns off, creates the child through `handleRecordCreation` and writes the pivot row through the overridable `handlePivotCreation`, in one transaction. A manager with no declared pivot columns takes the old path unchanged. It is not v5's single `save($record, $pivotData)` so an author's `handleRecordCreation` override still runs.

**D4. The review's findings, fixed.** The adversarial slice ran every manager write path at the owner boundary and found no escape of the owner scope. It found four defects in D2, reproduced at the core and the playground under the real CSRF check, each fixed red first: a live child was permanently deleted by its force-delete routes (single and bulk, and the same in `EditRecord`), the four routes were bound for every manager so a policy without force methods let a permanent delete through (they now bind only for a model using `SoftDeletes`, and `getUrl()` for them elsewhere throws), a model with a domain `restore()` method and no trait was called by the single restore, and restoring a live row flashed success. A live row now answers 404 on the single routes and counts as a failure in a bulk report. Recorded, not changed: associate takes any related row the picker query sees and moves it from its owner without asking that owner (v5 parity, documented loudly in `docs/18-relation-managers.md`, scope with `modifyPickerQuery()`), bulk delete on a BelongsToMany deletes the related model as v5 does, and a 403 versus 404 on the owner reveals only owners already inside the resource's query.

## Remainder, sized

Nested managers and a relation records page (L, with nested resources), a replicate route (S-M), the owner on the static hooks (S), a view and viewAny gate and button side authorization (S and M, the button half is Resource wide), a manager title and table model labels (S), a shared read only switch (S), a manager tab component with badge tooltip and deferred badge (M), `$relatedResource` (M), attach and attach another (S), preset query tabs (M), the modal table picker in the attach form (M, waits on its multiple mode), a case folding picker search (S), and one pin each for saved views, the responsive table and a deferred region on a manager (S). No wire change: `git diff --stat fixtures protocol` is empty, the protocol integer and the 40 reserved names did not move.

## Verification

Proof layers: core `RelationManagerOwnerTest`, `RelationManagerSoftDeleteTest` and `RelationManagerCreatePivotTest`, and the playground Feature and Browser files for the owned projects page and the project label create. Each write route has its rule 6 matrix at the playground Feature layer through the enforce CSRF rebinding (419 without the token and success with it, 404 for another owner's record and for a missing one, 422 for a malformed bulk selection, and the ability refused with an allowed control). Mutants were run by the session after committing and none survived once the missing tests were written. The demo is code only (`OwnedProjectsRelationManager` and `/oriel-owned-projects/{user}`), with no migration.

## Amendment: the inventory, committed, and three corrections

**The inventory.** The first record said thirty two v5 members were read and listed none. Rebuilt at the v5.9.0 clone (222ece3) it has 32 rows, the number the table below lists. The record's covered, remainder and shipped lists split a few members the count had merged (the view gate and the viewAny gate are one pair; the deferred region is one of the three pins). Every v5 name below was checked by search at the file. `P` is `packages/panels/src/Resources`, `A` is `packages/actions/src`, `RM` is `P/RelationManagers/RelationManager.php` and `IRT` is `P/Concerns/InteractsWithRelationshipTable.php`.

| # | Member | v5 citation | Oriel seam | Size | State |
| --- | --- | --- | --- | --- | --- |
| 1 | header actions and record scope | IRT:108 | `getTable()` | M | built |
| 2 | table filters, search and sort | IRT:108 (the ordinary Table) | `getTable()` | S | built |
| 3 | pagination under a query string identifier | IRT:113 | `getQueryStringIdentifier()` | S | built |
| 4 | attach with pivot columns | A/AttachAction.php:115 | `attachAction()`, `handleAttach()` | M | built |
| 5 | detach, single and bulk | A/DetachAction.php:45 | `detachAction()`, `detachBulkAction()` | M | built |
| 6 | associate | A/AssociateAction.php:96 | `associateAction()`, `handleAssociate()` | M | built |
| 7 | dissociate, single and bulk | A/DissociateAction.php | `dissociateAction()`, `dissociateBulkAction()` | M | built |
| 8 | record picker | A/AttachAction.php:216 | `recordSelect()`, `attachableOptions()` | M | built |
| 9 | parent scoped 404 boundary | RM:70, IRT:58 | `resolveRecord()`, `resolveRecords()` | M | built |
| 10 | policy default on every mutation | RM:346, IRT:374 | `authorizeMutation()` | M | built |
| 11 | deferred region by composition | RM:323, support CanBeLazy.php:13 | a Region and `DeferredRegion::whenVisible` | S | pin only |
| 12 | saved views on a manager | the ordinary Table | composition | S | pin only |
| 13 | responsive table on a manager | the ordinary Table | composition | S | pin only |
| 14 | owner record | RM:215 | `forOwner()`, `getOwnerRecord()` | M | built |
| 15 | restore and force delete family | IRT:244, 249, 264, 269; RM:361-365 | the four soft delete routes | M | built |
| 16 | pivot split on create | A/CreateAction.php:71-77, 97 | `handlePivotCreation()` | S | built |
| 17 | nested managers | P/Pages/ManageRelatedRecords.php:161 | none | L | filed |
| 18 | relation records page | P/Pages/ManageRelatedRecords.php:86, 166 | none | L | filed |
| 19 | replicate | IRT:259; RM:363; A/ReplicateAction.php | none | S-M | filed |
| 20 | owner on the static hooks | RM:215 | the static mutate hooks | S | filed |
| 21 | viewAny gate | IRT:274, 364; RM:287 | none | S | filed |
| 22 | view gate | IRT:279, 369; RM:352 | none | S | filed |
| 23 | button side authorization | RM:346-371 | none (Resource wide) | M | filed |
| 24 | manager title | RM:202, IRT:399 | `getRecordLabel()` only | S | filed |
| 25 | table model labels | RM:250-274, IRT:185-186 | none | S | filed |
| 26 | shared read only switch | RM:220, 341; Panel HasComponents.php:117, 701 | none | S | filed |
| 27 | tab component, badge, tooltip, deferred badge | RM:157, 182, 187, 192, 197 | none | M | filed |
| 28 | `$relatedResource` | IRT:29, 33, 184-188 | none | M | filed |
| 29 | attach and attach another | A/AttachAction.php:32, 77, 152 | none | S | filed |
| 30 | preset query tabs | IRT:18, 111; P/Concerns/HasTabs.php:31, 46, 67 | none | M | filed |
| 31 | modal table picker in the attach form | A/AttachAction.php:52, 218, 362 | none | M | filed |
| 32 | case folding picker search | A/AttachAction.php:248 | `modifyPickerQuery()` | S | filed |

Rows 2, 12 and 13 name no RelationManager member: they are the ordinary Table, which is why they are pins. Real members this inventory did not list: `getDefaultActiveTab` (P/Concerns/HasTabs.php:46), `getInverseRelationship` (tables HasQuery.php:149), `getInverseRelationshipName` (RM:282), `isLazy` (CanBeLazy.php:13) and `canViewForRecord` (RM:287).

**Correction 1: the citations.** The authorization getters sit at IRT:194 to 236 (`getAssociateAuthorizationResponse` 194, `getAttachAuthorizationResponse` 199, the detach pair 219 and 224, the dissociate pair 229 and 234) and their `can*` wrappers at IRT:284 to 324. The owner scoping is the relationship itself (IRT:58-60 and 111, with the owner a locked property at RM:70), and the pivot split is `A/CreateAction.php:71-77` with the save at :97 and :103.

**Correction 2: v5's six getters have no callers.** `RelationManager::getDefaultActionAuthorizationResponse()` (RM:346) says at :348 to 352 that associate, attach, detach, dissociate and their bulk forms only check `isReadOnly()`, and its arm at RM:358 returns `isReadOnly() ? deny : null`. The getters at IRT:194 to 236 are never reached from it. Oriel's six abilities are therefore stricter than v5 by construction, not by a gap in a port.

**Correction 3: the ability sentence.** Oriel asks 16 abilities, listed in the three tables of `docs/18-relation-managers.md`: 10 on the write routes, 4 on the soft delete routes and 2 on the reads. A single detach asks `detach` with the child and the bulk route asks `detachAny`; a single dissociate asks `dissociate` and the bulk route `dissociateAny`.

## Amended by ADR-0145 (2026-10-19)

`RelationManager::routes(except:)` accepts `store` and `update`, `RelationManager::deleteAction()` exists, and `$recordLabel` is deprecated in favour of `$modelLabel`.

## Amended by ADR-0147 (2026-10-20)

Row 23, button side authorization, filed here, is built by ADR-0147 D28: every relation manager factory and the resource's own row factories are left out for a reader whose write the route would refuse, asking the owner's `update` first and then `authorizeMutation()` for the ability. ADR-0147 D27 also adds the create, edit and bulk delete factories over the manager's `form()`.


## Amendment (2026-11-26): ADR-0157

Row 30, preset query tabs: a manager's `table()` can now call `tabs()`, its state namespaced by the manager's query string identifier, and every manager route that rebuilds the table narrows by the active tab. v5's `RelationManager::getTabs()` entry point and a lazy badge on a manager's table are not built.
