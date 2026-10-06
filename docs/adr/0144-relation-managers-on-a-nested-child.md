# ADR-0144: Relation managers on a nested child

Status: accepted. A relation manager placed on the Edit or View page of a nested resource's child works on every route, under the child's own URL, with the whole parent chain asked on every read and write. This closes the defect ADR-0139 filed.

## Terms used in this record

- **The owner**: the record whose page hosts the manager. For a manager on a nested child, the owner is the child.
- **The chain**: the owner's parent, its grandparent and so on up the `$parentResource` links.
- **The boundary**: the check every nested route passes first, that each ancestor resolves (404) and the reader may view or update it (403), from ADR-0139.
- **Shadowing**: Laravel keeps two routes whose URIs differ only in parameter names and answers every request with the first registered.

## Context

A manager's routes registered under the owner resource's slug, `{slug}/{record}/{relation}`, and its owner resolved through `resolveRecord()`. For a nested owner that lookup needs the parent route parameter, which the manager's URL did not carry, so every route either did not match or answered 500. The entry defect was reproduced red first: a new matrix of 69 cases failed 67 on the first run, with the manager registered under the child's slug alone (404 on every nested URL), a probe on the one route that did register answering 500, and every drawn URL missing the parent segment.

## Decision

**D1. The prefix defaults to the owner's own route prefix.** For a non-nested owner that is the slug, as before. For a nested one it carries one parameter per ancestor, `projects/{project}/tasks/{record}/order-lines`. An explicit prefix is still honoured, and registration refuses one that omits an ancestor's parameter, since every route would answer 404.

**D2. The owner resolves under its chain.** The manager enters the boundary, resolves the owner through the scoped query and checks it sits under the parent the route names, in the order the nested pages use. A wrong parent or grandparent is a 404 on every manager route.

**D3. A write asks the chain.** The owner's update is asked through the resource's own write hook, which for a nested owner asks the parent's update first and then the owner's (ADR-0139 D3), then the related model's ability. The ancestors answer view or update on every request through the boundary. A nested resource's own writes ask the direct parent's update only, and a manager write matches them. DECISION: writes ask the direct parent's update only, never every ancestor's. The ground: a view-only grandparent must not block a legitimate grandchild write. The whole chain is still resolved and scoped on every request (a wrong ancestor is a 404, and each ancestor must answer view or update through the boundary), and v5 asks nothing of the ancestors on a write. Nothing is filed for this.

**D4. URLs carry the chain.** Every URL the manager draws fills the ancestor parameters from the owner's own relationships, inside a request or outside one, and the options URL, the redirect and each action go through one helper.

**D5. Shadowing is refused at registration.** A manager whose store route another owner already answers, and a resource whose store route a manager already answers, throw. Re-registering the same class is idempotent. This catches a manager and a nested resource on one relationship slug, a collision that existed for non-nested owners and which D1 made newly reachable for nested ones.

## Review

An adversarial slice (owner chain, Opus) probed every route including the pickers, the bulk routes with forged keys, Precognition, the body and query keys against the route's, the order of policy asks and any write before the chain resolved. No hole: a request never reads or writes a row of another owner, and a wrong parent asks only the first ancestor's view. It found four defects, all fixed here: the shadowing (D5), an explicit prefix that omits a parameter (D1), a trashed grandparent that made `ancestorParameters()` return nothing and a manager write commit and then answer 500 (it now falls back to the request's route), and a MorphTo parent whose owner key is null so every record route under it was 404 (it now keys the parent by its own key; a positive control, an edit page that opens, joined the negative one). Filed: a manager registered alone with an inverse named `child` or `record` fails on the first request rather than at registration (S, low, the owner's own `routes()` refuses it), and import routes stayed bound on a nested owner's manager, which ADR-0139 D6 removed from nested resources because an importer runs with no parent to scope it (closed by the import amendment below).

## Mutants

Run by the session against committed work: writes asking the owner only (7 failed), the shadow check off (1), the prefix check off (1), URLs without the parent parameter (2), the morph owner key (1). Two survived and are equivalent by design: removing the boundary and the within-parent check from the manager's owner resolution changes nothing while the scoped `resolveRecord()` enforces both, and each only fails once that scope is also removed (the builder's hand run: 51 failed). The trashed ancestor fallback survived for want of a trashed-binding fixture and is filed (S).

## Consequences

- Rows: RelationManagers and Nested resources each lose the nested child manager and stay `partial` on parked members. Page table widgets are refused as composition: `getParentRecord()` reads the parent in any closure and `Table::filteredQuery()` serves the query, so no member remains.
- Matrix, at the Feature layer (`tests/NestedRelationManagerTest.php`, 71 cases): wrong parent and wrong grandparent 404 on every registered route with a positive control per route, policy refusals with allowed controls, the related model's ability, the options route and both pickers scoped to the owner, URLs outside a request, and the CSRF pair through the enforcing middleware rebinding (419 without a token, success with one), which no Pest layer proves by itself (rule 6).
- Playground: the work item's Edit page carries a Labels manager (`WorkItemLabelsRelationManager`) over a nested child. Feature tests pin the wrong project (404) and the CSRF pair; browser tests attach and detach through the nested URL, asserting the request the client made, with axe in both modes on the page and with the attach modal open.
- Core tests, by junit per class against the session start commit: `NestedRelationManagerTest` 0 to 71.

## Amendment: a nested owner's manager has no import routes

The import routes of a manager on a nested owner are not registered, for ADR-0139 D6's ground: the importer resolves rows by key and writes in a queued job that does not carry the owner chain, so it could update a child of another owner. A manager on a non-nested owner keeps them. An `ImportAction` on a nested owner's manager fails when its table serializes, because its route does not exist, as on a nested resource. Export is a read and stays. Tests were written red first (`NestedRelationManagerTest`).
