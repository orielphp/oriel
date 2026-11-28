# ADR-0139: Nested resources

Status: accepted. Builds single level nesting, the first member of the v5.9.0 inventory below. The row moves from `missing` to `partial` on the remainder named at the end. Supersedes the refusal ADR-0106 recorded, whose premise held for relation managers alone. No wire change: `git diff --stat fixtures protocol` is empty, the protocol integer and the 40 reserved names did not move.

## Terms used in this record

- **The parent boundary**: what every nested route does before it reads anything of the child: resolve the parent, then ask whether the reader may reach it.
- **The inverse relationship**: the `BelongsTo` or `MorphTo` on the child that points at its parent. **The parent relationship** is the relationship on the parent that holds the children.
- **The scoped table**: the child resource's `getTable()` with the parent's constraint appended, the one query the list, the record lookup, record navigation (withdrawn, see ADR-0075's amendment), bulk selection, saved views and export all read.

## Context

ADR-0125 elected nested resources at L and ADR-0106 had refused them for want of demand, with a falsifier: if `recordRouteBindingQuery()` could scope by the parent segment alone, the lookup shrinks. It cannot: that hook is static and request blind, so the work is a parent aware table, which is also what makes the whole feature one seam.

## Inventory (v5.9.0, 222ece3)

Every name was read at the clone; `P` is `packages/panels/src/Resources`.

| Member | v5 citation | Oriel seam | Size | State |
| --- | --- | --- | --- | --- |
| `$parentResource`, `asParent()`, `ParentResourceRegistration` | P/Resource/Concerns/BelongsToParent.php:16-35, ParentResourceRegistration.php:16-110 | three statics on `Resource` | S | built |
| nested route registration, `{parent}/{child-slug}` prefix | P/Resource/Concerns/HasRoutes.php:62-70, 106-117 | `Resource::routes()`, `getRoutePrefix()` | M | built |
| child scoped to the parent (the 404 belt) | P/Pages/Concerns/InteractsWithRecord.php:28-48, BelongsToParent.php:46-67 | the scoped table, `assertWithinParent()` | M | built |
| parent resolved per request, 404 when unknown | P/Pages/Concerns/InteractsWithParentRecord.php:26-98 | `getParentRecord()` | M | built (single level) |
| parent authorization, `canView() \|\| canEdit()` | InteractsWithParentRecord.php:43-46, CanAuthorizeResourceAccess.php:19-24 | `authorizeAsParent()` | S | built |
| list scoped to the parent | P/Pages/ListRecords.php:118-124 | the scoped table | S | built |
| create associates the parent | P/Pages/CreateRecord.php:220-235 | `handleRecordCreation()` through the parent relationship | S | built |
| parent record in form and table closures | InteractsWithParentRecord.php:101-104 | `getParentRecord()` | S-M | accessor built; a named `$parent` injection filed (v5 has none) |
| `getUrl()` for nested | P/Resource/Concerns/CanGenerateUrls.php:31-66 | `routeUrl()`, `getUrl()` | S | built |
| index URL substituted by the parent's | CanGenerateUrls.php:83-121 | none | S | filed with the relation records page |
| record title naming the parent in the header | P/Pages/ManageRelatedRecords.php:337-347 | `InteractsWithHeader::getSubheading()` | XS | built, an Oriel side addition |
| `$relatedResource` on a manager | P/Concerns/InteractsWithRelationshipTable.php:33-38, 184-190 | none | M | filed |
| `$parentRecord` on page table widgets | P/Widgets/Concerns/InteractsWithPageTable.php:56, 87 | none | S | filed |
| nested under nested | InteractsWithParentRecord.php:58-93, CanGenerateUrls.php:32-39 | the prefix and chain are written | M | filed, untested |
| managers on a nested child | ManageRelatedRecords.php:46 | none | M | filed |
| relation records page | P/Pages/ManageRelatedRecords.php:44 | none | L | filed |
| global search result URL | P/Resource/Concerns/HasGlobalSearch.php:86-93 | `canGloballySearch()` false | XS | refused: v5 returns null for a nested child |
| navigation items, sub navigation, breadcrumbs | HasNavigation.php:46, 195-198, Pages/Page.php:178-232 | none | XS | refused: panel chrome (ADR-0052, ADR-0100) |
| `make:filament-resource --nested` | Commands/MakeResourceCommand.php:253 | none | XS | refused: scaffolding |

The index row, restated: v5 registers no child index route and substitutes the child's index URL with the parent's relation surface (CanGenerateUrls.php:83-121): the relation page, else the parent's view page with the relation, else its edit page, else the parent's index. Oriel registers the child's own index route, the scoped list, and the substitution needs the relation named in the parent's URL, which only the relation records page provides, so it is filed with that page.

Two premises of the brief failed at the clone and are corrected here: v5 emits no global search URL for a nested child (the child returns null), and v5 asks `view` or `update` on the parent for every nested page, not `update`. Record navigation, saved views, bulk selection and export need nothing of their own: they read the scoped table.

## Decisions

**D1. A resource names its parent and registers its own routes.** `$parentResource`, `$parentRelationship` (default: plural camel case of the model basename) and `$inverseRelationship` (default: camel case of the parent model's basename). The route parameter is the inverse name, singular snake case, v5's rule, so `record` stays the child's key. The default prefix is the parent's prefix, `{param}` and the child's slug; a resource registered under a custom path passes the prefix, which must contain the parameter. Registration refuses a reserved parameter name, an inverse that is not a `BelongsTo` or `MorphTo`, a parent relationship the model lacks, and a parent relationship that is not a `HasMany` or `MorphMany` on the inverse's foreign key, so a create cannot be steered to another parent.

**D2. The parent boundary comes first, in the order ADR-0124 D3 fixes.** Every page method asks for its resource through `InteractsWithResource::resource()`, which enters the boundary: the parent resolves through the parent resource's own scoped binding (404), then `authorizeAsParent()` asks `view` or `update` of it (403), v5's `canView() || canEdit()`. The ask sits in `getParentRecord()` on first resolution, so a route the application builds from `getTable()` is behind it too, and a parent that is itself nested authorizes its own parent as it resolves. Only then is the child resolved, through the scoped table, so a child under the wrong parent is a 404 indistinguishable from a missing one.

**D3. A write asks the parent's `update` first, outside the overridable hook.** The five write handlers call `authorizeWrite()`, which asks the parent resource's `authorizeMutation('update', $parent)` and then the child's `authorizeMutation()`. The review found the first design put the parent ask inside the child's hook, where an override for the child's own ability dropped it. The parent resource's hook is the opt out, as it is for managers (ADR-0124 D7).

**D4. Scoping is one appended query scope.** `getTable($parent = null)` appends `whereBelongsTo` or `whereMorphedTo` through `modifyQueryUsing()`, whose scopes are grouped, so an author's `orWhere` or soft delete override cannot widen it. A `records()` table is refused (no query to scope). `getTable()` outside a parent route throws unless given the parent, rather than reading unscoped; `routeUrl()`, `authorizeWrite()` and `handleRecordCreation()` fail the same way. `assertWithinParent()` compares the resolved record's inverse key with the parent's, so an overridden `resolveRecord()` that drops the scope still 404s.

**D5. Create goes through the parent, update drops the inverse keys.** `$parent->{relationship}()->create($data)` sets the foreign key after it fills the model. `handleRecordUpdate()` drops the inverse foreign key and the morph type, so a record is not moved through its own page.

**D6. Import is not offered.** The review's one high finding: the import and import upload handlers asked only the boundary, and an importer resolves rows by key and writes in a queued job with no parent, so a reader with `view` could update a child of another parent. A nested resource registers no import routes, and an `ImportAction` on one fails when its table serializes. Export is a read and stays.

**D7. The header names the parent, and global search leaves nested resources out.** `getSubheading()` defaults to the parent resource's record title, since Oriel draws no breadcrumb. `canGloballySearch()` is false for a nested resource, as v5 returns no result URL for one.

## The review

An adversarial slice (Opus) read every route `routes()` registers and every path that builds the child's table. Cleared: all handlers enter the boundary before reading or writing, the options route enters it itself, Precognition answers after the guard, the memo is per request object and per resource class, every missing parameter path throws, the scope survives author scopes. Fixed in this record: the import hole (D6), the parent ask inside the overridable hook (D3), the parent resolving without authorization (D2), the unscoped `resolveRecord()` override (D4), and the registration check on the parent relationship's key (D1). Filed, none reached by the shipped surface: a form relationship field on the inverse relation saves through `associate()` and would move a record (S, refuse it in a nested form; documented meanwhile); a relation manager mounted under a nested owner with the default prefix fails on every route because the owner needs the parent parameter (S, with the managers on a nested child); an application `Route::bind` on the parent parameter makes it a non-string and every route 404s (fails closed); and in a test, `request()` keeps the last route after a `get()`, so a `getTable()` call then scopes silently instead of throwing.

## Remainder, sized

A nested resource under a nested resource (M, the prefix and the authorize on resolve are written, nothing tests them). `$relatedResource` on a manager, so its rows link to these pages (M). Managers on a nested child (M). A whole page for one relation (L). `$parentRecord` for page table widgets (S). A named `$parent` closure injection (S-M, Oriel side). A refusal of a relationship field on the inverse in a nested form (S).

## Verification

Core `NestedResourceTest` (32): the route shape and names, the urls, the list scoped to the parent, a child under the wrong parent 404 on the edit page, update and destroy, a nonexistent parent 404 on seven routes, the positive controls, a forged foreign key on create and update, the policy matrix (view and update each refused alone and together, the child's `delete`, the owner first order, the parent boundary before the child's), the parent resource's opt out, a morph parent, the registration refusals, the explicit parent, no import routes, the parent ask surviving a child's hook override, authorization on a route built from `getTable()`, and an overridden `resolveRecord()`. Playground `OrielProjectWorkItemsTest` Feature (20) with the CSRF pair on store, update and destroy through the enforce CSRF rebinding, 422 on a missing title, record navigation staying inside the parent, and global search excluding the resource; Browser (7) with axe in light and dark on the list, create and edit. Mutants run by the session after committing, each failing tests: the boundary call (2), the scope (6), the update key drop (1), the parent update ask (1), the parent authorization (2 then 3), the record belt (1), the write ask (2), global search (1), the subheading (1), the import routes (1), the registration key check (1); the create belt survived because the parent's relation makes it unreachable and was removed. A served visual pass in agent-browser at 1280 and 390 in both modes found a raw ISO due date and a table overflowing a phone, both fixed in the demo.

## Amended by ADR-0146 (2026-10-20)

D1's rule that a resource registered under a custom path must restate the prefix (line 47) is replaced by the review's D23. A nested resource's default prefix is the parent's registered `{slug}.index` route, read relative to the route group being registered, so a child needs no restated prefix and none is doubled inside the parent's group. Until the parent registers, the derived prefix is used, so a parent under a custom path is registered before its children. The same default now applies to a relation manager's `routes()`. An explicit prefix still wins, and route names do not move.

## Amended by ADR-0154 (2026-11-25)

D7 (`docs/adr/0139-nested-resources.md:59`) grounds a nested child's `getSubheading()` default on "since Oriel draws no breadcrumb". That ground no longer holds: the resource pages now derive a trail that names every parent, and the default shell draws it. The default stays (ADR-0154 Q15 (a)), on the new ground that a host drawing its own chrome may show no trail, and the heading area still names whose records these are. The decision text above stays as written.

## Amendment 2026-11-28: sub navigation built

The refusal of sub navigation as panel chrome is lifted: record sub navigation and the related records page are built under v5's names (ADR-0167), at the maintainer's decision to build all three positions.
