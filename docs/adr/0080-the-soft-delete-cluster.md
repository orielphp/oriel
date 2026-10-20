# ADR-0080: The soft-delete cluster

- Status: accepted
- Date: 2026-09-14
- Bundle: the eleventh election's third session-shaped item, and the first taken after the elected sequence had to be read rather than inherited

## Context

The eleventh election named three remaining session-shaped items and ordered none of them, saying only "consumer-first". The record's ambiguity was put to the maintainer with the consumer evidence per item rather than resolved by assumption, and the soft-delete cluster was elected on that evidence.

**The evidence, measured at the consumer rather than inferred.** the consumer runs 38 model files on Laravel's `SoftDeletes` trait across roughly thirty modules; `routes/web.php` registers about twenty-six `undelete` named routes plus a `user/{slug}/restore` API family; and the routes are live UI rather than dead endpoints — `resources/views/category/index.blade.php:22` renders a trashed-state dropdown through `html()->trashedSelect(...)` and gates the delete button on `!trashed_filter_active()`, while `entry/participant/search/action-overflow.blade.php:68-69` renders an Undelete row gated on `trashed_filter_active()` (`app/Support/helpers.php:1783`). the consumer also carries its own `StateFilterMode` (All / Only / None) enum, which is Filament's `TrashedFilter` shape arrived at independently. The two competing items measured moderate (the shared field frame, whose only the consumer demand is a help icon beside a label, and whose third row had closed the previous day) and none (the bounded position readout, where the consumer has neighbour navigation and never a position number).

**Oriel had zero soft-delete machinery**, re-verified with a positive control: one docblock mention across `src/`, against `findOrFail` reaching four files.

### Corrections to the record, found by following its citations

- **The two "rider" capabilities are not their own parity rows.** `excludeWhenResolvingRecord()` is an item inside `Filter query seams` (missing, shared with `baseQuery()`), and `reportBulkProcessingFailure()` is an item inside `Bulk selection and processing limits` (partial, shared with two others). So "dissolves half the rejection re-offer's backlog" cannot move a row by itself, and this bundle's realistic dashboard reach was two rows rather than four.
- **`filament-parity.md:236` cross-references a row that does not exist.** Its closing sentence names "the `rejected` `reportBulkProcessingFailure()` re-offer row"; measured, the term appears exactly twice in the document and neither occurrence is a row of its own (positive control: 32 `| rejected |` cells, so the search reached rejected rows). That is the seventh rotted cross-reference this document family has produced.
- **`reportBulkProcessingFailure()` has 8 consumer sites, not 9.** The ninth occurrence in `packages/*/src` is the trait's own declaration at `actions/src/Concerns/InteractsWithSelectedRecords.php:139`. (Counted personally rather than inherited: 13 occurrences across `packages/` in total, the other four being prose in `tables/docs/04-actions.md`, so the record's figure was a SOURCE count and is right as one.) The eight are Delete, ForceDelete and Restore BulkAction (two each) plus Detach and Dissociate (one each), which does match the record's description of them.
- **`excludeWhenResolvingRecord()`'s "only consumer is `TrashedFilter.php:37`" HELD exactly** — two occurrences total, one declaration and one call.
- **The second `resolveRecord` seam is two methods but THREE query paths.** `RelationManager::resolveRecord()` (`src/Resources/RelationManagers/RelationManager.php:487`, and the record's path omitted the `Resources/` segment) branches to a pivot `firstOrFail()` and a relation `findOrFail()`. A scoping change applied to one and not the other would leave a trashed child resolvable through one route and 404ing through the other, depending on a relationship flag set elsewhere.

### Filament v5, re-verified at v5.8.1 (`2a8d99a`) on a fresh clone

The `Soft-delete action family` row said this was "naming and defaults rather than capability". **Reading the family whole falsified that.** Three of the five actions carry a per-record predicate: `RestoreAction.php:60-66` and `ForceDeleteAction.php:53-58` are `visible(fn (Model $record) => $record->trashed())`, and `DeleteAction.php:43-49` is `hidden(...)` on the same. Oriel filters `recordActions` by `isVisible()` and serializes them once onto the table node (`Table.php:322-330`), and `isVisible()` reads the reactive bag, which never contains a record. That is the rule-10 seam Oriel did not own, and it was the whole size of this bundle.

`RestoreBulkAction` gates on the trashed filter's state instead (`:124-132`), which needs no new mechanism: Oriel's author builds the schema per request and can read the filter state off it.

## Decisions

### D1: Per-record row-action visibility rides a fifth reserved row key

`_hiddenActions` joins `{_key, _url, _selectable, _class}`, carrying the keys of the actions a row hides. Minimised the way `_selectable` is: absent means nothing hidden, and a table whose actions ask no per-record question emits it nowhere. Unlike the other four its value is a list, because a row hides some actions and not others.

The ADR-0011 D3 reserved-key whitelist and its security pin widen with it, for the fifth time.

Two alternatives were weighed. A single `_trashed` boolean with the renderer hiding by convention was cheaper on the wire but put soft-delete semantics in the renderer and served only this feature. Shipping no per-record visibility at all was smallest and visibly below v5 — a Restore button on a live record.

`Action::visibleForRecord()` and `hiddenForRecord()` are the authoring surface, deliberately separate from `visible()`/`hidden()`, which decide whether a component serializes at all, once. Both are kept for the same reason the existing pair is: a preset reads better saying what it hides, which is exactly how v5's own family splits.

**The group case is decided on the server.** An `ActionGroup` whose every child is hidden for a row names itself in that row's list, so the renderer never has to reason about a trigger opening onto an empty menu. `ActionGroup::isVisible()` already collapsed an all-hidden group for the once-only case; this is its per-record twin.

### D1a: The identity is the existing `key()`, not a new `name()`

The maintainer first elected a new `name()` on `Action`, matching v5, which names every action. Then `Component::key(string)` was found to exist already (`src/Schema/Component.php:174-182`), validated non-empty "per the protocol schema", and already serialized to `node['key']` (`:725`). The choice was re-put rather than executed silently, and narrowed: the presets stamp the existing key, so there is no new public API, no new wire field and no protocol change. `key` gains a second job beyond Vue list reconciliation, which its docblock now says.

Two guards ship with it, both at `pushRecordActions()`, the single insertion path: an action that varies by record must carry a key, and two row actions cannot share one within a table. A key stays optional everywhere else.

### D2: Trashed resolution is fixed at the seam, and `excludeWhenResolvingRecord()` is refused as correctly absent

In v5 a filter narrows both the list and single-record resolution, which is the only reason the exclusion flag exists. **Oriel has no such coupling**: `Resource::resolveRecord()` was a bare `findOrFail` that never consults `getTable()`. So the flag would have nothing to exclude, and it is refused on the same grounds this election's own verdict 3 refused `HasSize::defaultSize` — correctly absent, recorded, closed.

Oriel has the same user-visible bug from a different cause, though: Laravel's `SoftDeletingScope` makes `findOrFail` 404 on a trashed record. So `recordRouteBindingQuery()` ships as a named seam — v5's `getRecordRouteBindingEloquentQuery()`, ported — with soft-delete support as an OPT-IN override, which is also v5's choice (`ResourceClassGenerator.php:357-368` generates it for `make:resource --soft-deletes` and leaves it off otherwise). Making it automatic would widen what every existing resource exposes by URL the day its model gained the trait.

**The override point is a SCOPE LIST rather than a query, and that departure from v5's shape was forced by a measurement.** It was a Builder-typed seam first; the relation branch of `RelationManager::resolveRecord()` is a `Relation` rather than a `Builder`, and reaching through it with `getQuery()` silently dropped the pivot-column selection `BelongsToMany::find()` adds, reddening two relation-manager tests on pivot attributes that had stopped arriving. A scope list has no such hazard, cannot be used to widen resolution past the parent, and expresses the whole of what v5's own generated override does.

**`TrashedFilter` is a FACTORY, not a subclass**, because `TernaryFilter` is `final` as every concrete filter is. ADR-0076 settled this pattern for the same collision with `Country`; this is its second instance and its first outside the field hierarchy.

v5's `baseQuery(withoutGlobalScopes([SoftDeletingScope::class]))` half is **absent, and that is measured rather than dropped**. That call is structural to v5: it applies filters inside a nested `$query->where(function (Builder $query) {...})` group (`tables/src/Concerns/HasFilters.php:188`), where a global-scope removal would land on the sub-builder. Oriel applies filters flat to the outer builder (`Table/Concerns/HasFilters.php:260-271`), and all three of Laravel's own macros already call `withoutGlobalScope($this)` (`SoftDeletingScope.php:129,144,163`), so a base-query seam would be redundant. The branches are written against typed primitives rather than those macros because the macros do not exist for static analysis and level 9 runs here at a zero baseline.

### D3: `reportBulkProcessingFailure()` is taken, and the rejected notification row reopens with it

Elected AGAINST the recommendation, which was to leave it. ADR-0072 recorded that this and the `rejected` `Automatic success/failure notification` row are one v5 mechanism to be weighed together or not at all, so they are taken together.

Oriel still does not send a bulk action's notification: the pipeline is the application's route, which is the standing rejection's reason and is unchanged. What ships is the arithmetic, as `BulkProcessingReport`, because `docs/06-actions.md` already taught it in prose — "the one line you write in its place should count both sides if you want the same honesty" — and prose is not a capability. `status()` derives Success, Partial or Failure, and the three-way split is worth stating precisely because v5's is not three-way in the same place: `Action::getStatus()` (`actions/src/Action.php:716-731` at v5.8.1) returns Success or Failure only, on `successfulSelectedRecordsCount === totalSelectedRecordsCount`, and it is v5's NOTIFICATION WORDING that distinguishes none-of-them from some-of-them (`restored_none` against `restored_partial`). Oriel puts that distinction in the status because a two-state answer cannot express the case the count exists to catch. `notify()` sends the matching notification with both counts in it. An empty selection is Success, matching v5's arithmetic at nought equals nought.

`reportFailure()` mutates rather than returning a new report, against the usual preference and deliberately: it is called once per failed record inside a loop, and a returning form would make a forgotten reassignment a silent undercount — the exact failure the class exists to prevent.

So the row moves to `partial` rather than `full`: Oriel supplies the arithmetic and the notification, the application invokes them.

### D4: Built whole

Sized M-L at filing; D1's new wire mechanism and D3's rejection reversal moved it to L, which was put to the maintainer with a named split boundary. Built whole.

## What shipped

Core: `TrashedFilter`, `RestoreAction`, `ForceDeleteAction`, `DeleteAction` and their three bulk twins, `BulkProcessingReport` and `BulkProcessingStatus`, `Action::visibleForRecord()`/`hiddenForRecord()`, `ActionGroup::isVisibleForRecord()`, the `_hiddenActions` row key with its two guards, `Resource::recordRouteBindingQuery()`/`recordRouteBindingWithoutScopes()` and the `RelationManager` twin, the `.restore` and `.forceDelete` routes with their handlers, and one fixture.

Renderer: `_hiddenActions` on both row types and the filter in `OrielTableRowActions`, threaded through both rendering paths.

Playground: `deleted_at` on `projects` (the one schema change, authorized), the family wired into `ProjectResource`, three bulk endpoints, and the `bulkUrl()` helper below.

## Two defects this bundle found in shipped code

**`Action::make()` never dispatched to a subclass override.** It called `self::instantiate()` where `Component::make()` calls `static::instantiate()`, so a subclass overriding `instantiate()` was silently skipped. No subclass overrode it before, so nothing was broken, but the presets could not have worked. Corrected to `static::`. `ActionGroup` keeps `self::` because it is `final`.

**A bulk action cannot tell the server which filter state its selection was made under.** `selectedKeys()` gates an explicit selection by existence, the search, the filters and the selectability predicate — the ADR-0022 posture working as designed, since you should not act on a row you could not see. The consequence for a soft-delete bulk action is sharp, because the rows it acts on are exactly the ones the default filter hides: a reader on `?filter[trashed][value]=0` selects two trashed projects, posts to a bare endpoint, and the server resolves nothing while reporting success on nought of nought. Found by this bundle's own tests going red. The demo carries the table state on the endpoint, which is ADR-0075 D2's answer applied one level over. **Whether toolbar actions should carry table state the way record urls do is FILED rather than answered**, because `Table::withTableStateOnUrl()` is private and serving record urls only, and changing that would touch every existing bulk action.

## Amendment, 2026-09-16: the filing was right about the outcome and wrong about the mechanism, and the workaround it shipped was itself the defect

Answered by the gap map's position 1. Three things are corrected here rather than only the fix being recorded, because two of them are claims this record made.

**A bulk action never "posts to a bare endpoint" from a browser, and it never did.** `fireOrielBulkAction()` has appended `window.location.search` to the action url on every bulk fire since ADR-0019, and the modal submit path does the same. The reason this bundle's own tests went red is that they are FEATURE tests: they build the request in PHP and post it directly, so they never run the client code that carries the state. The filing generalised from that to the browser and the generalisation was false. Every other bulk action in the playground — eight of them, on stateful tables, none using the helper below — has been carrying its table state correctly all along.

**What was live is the opposite defect, and this record's own workaround is half of it.** `ProjectResource::bulkUrl()` appended the query string SERVER-side, and the client then appended it again, by string splice rather than merge. The result was a second `?` in the middle of a value. With two or more state parameters PHP's last-wins parse overwrote the damage and the bug was invisible; with ONE it was not, and one is exactly the soft-delete case, because the trashed filter is a single parameter. So `filter[trashed][value]=0` reached the route as the string `0?filter[trashed][value]=0`, failed the dialect's whitelist, fell back to the default live-only reading, and resolved nought of the reader's selection while `BulkProcessingReport` reported success on nought of nought — the outcome this record predicted, reached by the road it did not describe. **Not one test in any of the three repos drove that combination**, so it shipped live and unobserved for two days.

**Fixed by merging rather than splicing, at one site.** `withPageQuery()` in `../oriel-vue3/src/lib/bulkActions.ts` replaces both splices and the prefill GET's own copy of the same loop. It is a URL concern rather than a payload one because it has to be: `rawTableState()` reads `$request->query()` and never `input()` (`HasQueryStringIdentifier.php:130,133`), so body-posted state would be invisible. An endpoint's own parameter wins over an inherited one of the same name, which makes the merge idempotent against an endpoint that already carries state. `bulkUrl()` is retired from the demo and the advice that produced it is retired from `docs/10-tables/13-soft-deletes.md`. No key was added to the bulk POST and no fixture moved.

**One more thing the fix's own test found, and it is worse than the footgun.** All three bulk twins declare their own verb — `RestoreBulkAction` `put`, both delete twins `delete` — and this bundle registered all three demo routes as `POST`. So every one of them had been dead since the day it shipped, and it failed silently rather than with a 405: the PUT fell through to the resource's `PUT /oriel-projects/{record}` route with `{record}` bound to the literal string `bulk-restore`, and the reader got a `ModelNotFoundException` out of the edit page. Nothing could see it, because the Feature tests post with the verb the ROUTE declares and the browser suite never clicked these three at all. The routes now match the verbs and sit above `ProjectResource::routes()` so the parameterised route cannot swallow them, and `tests/Feature/OrielToolbarActionRoutesTest.php` resolves every toolbar action's declared method and url through the router — asserting not merely that a route is reached, but that the action's own last path segment survives as a literal rather than being bound as a key, because the defect DID reach a route.

## Consequences

- The reserved row-key set is five, and the ADR-0011 D3 security pin widens with it.
- `key()` means identity as well as list reconciliation on a row action.
- The ADR-0040 S1 illustration moved off the playground's Projects table, which now declares bulk actions and so no longer emits `selectable` on its wire. The no-bulk-action case is illustrated by `app/Tables/QueryBuilderProjectsTable.php`, and the rule stays pinned both ways in `tests/TableSelectionTest.php:84,95`.
- `DocsSnippetsTest`'s skip list gained `private static `, closing a gap it had carried since it was written: a bare private method fragment parsed as a syntax error rather than as a skip.

## Rejected

- **`excludeWhenResolvingRecord()`** — correctly absent (D2).
- **A Builder-typed record-binding seam** — silently lossy on the relation branch (D2).
- **Automatic trashed resolution on a soft-deleting model** — would widen URL exposure without the author asking (D2).
- **A new `name()` on `Action`** — the protocol already has an identity slot (D1a).

## References

- ADR-0011 D3 (the row security whitelist), ADR-0040 S2 (`_selectable`, the precedent this key follows), ADR-0047 (the bulk-action and route-family shapes reused), ADR-0072 (the one-mechanism clustering D3 honours), ADR-0075 D2 (table state on a url), ADR-0076 (the factory-over-final-class pattern).
- Filament v5.8.1 (`2a8d99a`): `actions/src/{Restore,ForceDelete,Delete}Action.php`, `actions/src/RestoreBulkAction.php`, `tables/src/Filters/TrashedFilter.php`, `tables/src/Filters/Concerns/InteractsWithTableQuery.php`, `tables/src/Concerns/HasFilters.php`, `panels/src/Commands/FileGenerators/Resources/ResourceClassGenerator.php`.

## Amended by ADR-0145 (2026-10-19)

D1's refusal of `visibleForRecord()` and `hiddenForRecord()` in a page header is superseded: the soft delete presets use `hidden()` and `visible()` reading `$record`, and the two older names are deprecated aliases.

## Amended by ADR-0146 (2026-10-20)

D1a says a row action that varies by record "must carry a key". The review's D11 relaxed that: where a key is required and none was set, the key is derived as `Str::slug(label)` when the label is a literal string, and stamped on the node. A Closure label or no label still refuses, and a derived key that collides with another throws as an explicit one does. The same derivation serves the keys a reactive modal and a nested parent require. A translated label yields a key per locale.
