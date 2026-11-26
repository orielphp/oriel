# ADR-0162: The relation managers bundle

Date: 2026-11-26
Status: accepted and built in part (2026-11-26). Framework lane of the showcase rebuild (maintainer decision of 2026-11-26: feature parity with the Filament demo). One section per member, in the order built; choices nothing settled were defaulted to v5's shape and are listed under Defaulted.

## Context

The demo's Shop and HR resources use relation manager capabilities Oriel refused or lacked: a manager over a through relationship (a customer's payments reached through orders), write routes that honour what a row action draws, managers that load when they scroll into view, tabs on a manager's table, and the leftovers of ADR-0160 the visual reviews keep hitting. Each is a member below.

## Member 1: managers over HasManyThrough and HasOneThrough

**Where v5 does the work (re-read 2026-11-26 at 5.9.0 and `5.x`).** `CreateAction` (`actions/src/CreateAction.php:87-93`) creates a through relation's record with a plain `new`, `fill()`, `save()`: `if (! $relationship || $relationship instanceof HasOneOrManyThrough)`. `HasQuery::getRelationshipQuery()` (`tables/src/Table/Concerns/HasQuery.php:84-99`) selects `{related}.*` on a through relation, so the joined intermediate table cannot overwrite the record's key. `RelationManager::getDefaultActionAuthorizationResponse()` offers create, edit, delete and the bulk and soft delete family with no through branch; attach asserts `BelongsToMany` and associate needs an inverse `BelongsTo`, so neither works. Rows resolve through the relationship query (`HasRecords`), so edit and delete are owner scoped. The intermediate key's ownership is left to the form: the demo's `PaymentsRelationManager` draws `Select::make('order_id')->relationship('order', 'number', fn ($query, $livewire) => $query->whereBelongsTo($livewire->ownerRecord))`, and the Select's in-rule refuses a key outside that query.

**Decision.** The maintainer's decision of 2026-11-26 reverses the refusal of ADR-0037 R2 and the ADR-0047 amendment, whose ground ("cannot be created through", "read-only in practice") never read `CreateAction.php:87-93`. `getRelationship()` accepts `HasManyThrough` and `HasOneThrough` (`HasOneOrManyThrough`). The table selects the related table's columns. `handleRecordCreation()` saves a through record with `newInstance($data)->save()`. After the create or update write, inside its transaction, `RelationManager::assertReachableThroughOwner($parent, $child)` checks that the record is still reachable through the owner's relation, and otherwise throws a validation error on the relation's foreign key (the payment's `order_id`) with Laravel's `validation.in` message, v5's wording for the same refusal; the transaction rolls back, so nothing is kept. A forged key on edit, delete and the bulk routes resolves through the relation and answers 404 or is dropped, as for every manager. Bulk delete resolves the keys through the owner first, since a DELETE cannot carry the join. A through manager binds neither the attach nor the associate routes, and `attachAction()`, `associateAction()` and their families throw a message naming the through type. Restore and force delete resolve through the relation like every row route.

**Divergences.** The ownership check is the framework's, after the write, where v5 relies on the intermediate key's Select; so a hand written `$storeRequest` without the relationship rule cannot move a record to another owner. Import on a through manager is not proven (an importer writes with no owner scope).

**Tests.** Red first: `tests/ThroughRelationManagerTest.php` (all 7 failed with the construction refusal before the change; the bulk delete test failed with a 500 until the keys resolved through the owner). `RelationManagerTest` "refuses the relationship types a relation manager still does not manage" pinned the refusal and now asserts the through relation is accepted, with a dated note.

## Member 2: the write routes honour what a row draws

**Where v5 does the work.** `mountAction()` refuses an action that is hidden or disabled for its record (`InteractsWithActions`), and every write runs inside a mounted action, so a row whose action is drawn hidden or disabled cannot be written by any request.

**Decision.** The manager's row write routes (update, destroy, detach, dissociate, restore, force delete) build the manager's declared table and ask `Table::refusesRowWrite($url, $method, $record)`: when some row action sends to the route's url template with the request's method, at least one of them must be visible for the record, inside groups visible for it, and enabled for it, or the route answers 403 after the policy. A route no row action sends to is left to the policy, as before, so an application posting from its own control is unchanged.

**Divergences.** The resource's own row routes (`destroy`, `restore`, `forceDelete` on `EditRecord`) keep the policy alone: the same route serves the list row and a record page's header, so the check needs both tables of actions; listed as a gap. The bulk routes are not narrowed, since a bulk action draws no per record state.

**Tests.** Red first: `tests/RelationManagerDrawnWriteTest.php` (both failed with a 302 with the source change stashed).

## Member 3: lazy loaded managers

**Where v5 does the work (re-read 2026-11-26 at `5.x`).** `RelationManager` uses `CanBeLazyLoaded` (`support/src/Concerns/CanBeLazyLoaded.php`): `protected static ?bool $isLazyLoaded = null`, `isLazyLoaded()` falling back to the deprecated `$isLazy = true`, so a manager is lazy by default; `getDefaultProperties()` passes Livewire's `lazy`, which renders a loading placeholder and mounts the component when it intersects the viewport. 5.9.0 has only `$isLazy` and `isLazy()`.

**Where Oriel places a manager today.** The author draws `Manager::getTable($record)` into an edit page's content (`ViewRecord::relationTable()` on a view page), so the manager is a Table in the page's envelope, and the table's own `deferLoading()` (ADR-0099) is the seam: it paints the header, search and filters and fetches the rows on a follow-up naming its key.

**Decision.** `protected static ?bool $isLazyLoaded` and `isLazyLoaded()` under v5's 5.x names; a lazy manager's `getTable()` calls `deferLoading()` on its table unless `table()` declared deferral either way. Opt in: `isLazyLoaded()` answers false for null (defaulted, listed for the maintainer). No `$isLazy` or `isLazy()` alias, v5's deprecated names.

**Divergences.** Eager by default where v5 is lazy, because a table's deferral fires as the page mounts (`DeferTrigger::Load`) rather than on the viewport, so a default on would add a request to every edit page without v5's gain, and would change what every existing manager page paints first. No loading placeholder height (`$placeholderHeight`): the table draws its own skeleton rows.

**Tests.** Red first: `tests/RelationManagerLazyTest.php` (both failed before the change: no `isLazyLoaded()`, no `withheld`).

## Member 4: tabs on a manager's table

**Where v5 does the work.** A relation manager uses `Filament\Resources\Concerns\HasTabs`: `getTabs()` (empty by default) and `getDefaultActiveTab()` (the first key) draw tabs above its table, a tab's `query()` narrowing it; a lazy loaded badge is answered by the manager component itself after it draws. 5.x renames the badge setter `lazyLoadedBadge()` (`deferBadge()` deprecated), the name ADR-0157 took.

**Decision.** `RelationManager::getTabs()` and `getDefaultActiveTab()`, instance methods read with the owner, as `table()` is; `getTable()` hands them to the table's `tabs()` and `defaultTab()` before `table()` runs, so the tab is table state under the manager's query string identifier, read by every manager route that rebuilds the table. `routes()` binds `GET {owner}/{relation}/tab-badges` (`{slug}.{relation}.tabBadges`), behind the read gate the options route asks (the parent resolved, `viewAny`), answering the table's lazy badges; the table names it as its `tabBadgesUrl`. No wire change.

**Divergences.** None in behaviour. The tab badges route answers 404 for a table with no lazy badge.

**Tests.** Red first: `tests/RelationManagerTabsTest.php` (both failed before the change: no tabs, and the lazy badge refused for want of an endpoint).
