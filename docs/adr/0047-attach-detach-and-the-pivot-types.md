# ADR-0047: Attach, detach, and the pivot relationship types

Status: accepted

Date: 2026-07-30

## Context

ADR-0037 R2 shipped relation managers for `HasMany` and `MorphMany` and refused every other relationship type at construction. It deferred attach and detach with reasoning rather than omitting them: they are "a different mutation shape (writing a pivot row, not a foreign key), they need a record picker over the unrelated set, and `HasMany` is the common case."

That reasoning holds up, and this record closes it. It is the third election's item 7.

The refusal is the thing being lifted, so the interesting work is not the two actions. It is what a pivot row does to three assumptions the table has always been allowed to make: that a column key names an attribute on the query's own model, that one model is one row, and that a row's identity is the model's key.

### Research decay: what v5.7.4 actually does

Every v5 claim below was re-verified against **v5.7.4** (tagged 2026-07-29), which is current stable, not against the v5.6.7 the machine had locally. Where the two tags differ the difference is stated. ADR-0037's own v5 claims were re-verified too, and the one this record depends on (its reading of why the through relationships stay out) is corrected in the amendment at the end.

**AttachAction is one field plus a filter.** `packages/actions/src/AttachAction.php:311` builds `Select::make('recordId')`, and `setUp()` makes it the whole modal schema. Author pivot fields arrive by overriding `schema()` and re-including `$action->getRecordSelect()`; they sit flat as siblings and are named for the pivot columns, because the write is `$relationship->attach($record, Arr::only($data, $relationship->getPivotColumns()))` (`AttachAction.php:113-115`). It is `attach()`, not `syncWithoutDetaching()`. In multiple mode the resolved records are a collection and every attached row gets the SAME pivot data; there is no per-record pivot form.

**The picker's exclusion is an inverse-relationship `whereDoesntHave`.** `AttachAction.php:276-278`, gated on `! $table->allowsDuplicates()`, with a comment pointing at filament issue 8067 for the self-referencing case it had to special-case.

**`allowsDuplicates` lives on the Table, and it is a row-identity switch, not a toggle.** `tables/src/Table/Concerns/HasRecords.php:19`. Turning it on changes five things: the pivot column aliasing is skipped (`Table/Concerns/HasQuery.php:100`), the pivot hydration is skipped (`Concerns/HasRecords.php:88`), a single record resolves by `wherePivot()` rather than by the related key (`Concerns/HasRecords.php:219`), the table row key becomes the pivot's own key (`Concerns/HasRecords.php:257`, which in v5.7.4 reads through a new cached `Table::hasPivotRecordKeys()`), and `DetachAction` deletes the pivot row through the hydrated pivot model instead of calling `detach()` (`actions/src/DetachAction.php:47`).

**Pivot columns are `pivot.<column>`, and it works by accident rather than by design.** `pivot` is not a real Eloquent relation, so `HasCellState::getRelationship()` stops treating it as one and the value falls through to a generic `data_get($record, 'pivot.role')`. v5's own summarizer has to branch on both conventions, and its comment names them: "Handle both `pivot.amount_total` (explicit) and `quantity` (implicit) column names" (`tables/src/Concerns/CanSummarizeRecords.php:123-127`). The implicit form is what the duplicates mode produces, because that is the mode where the aliasing is off.

**EditAction can edit pivot fields, hardcoded.** No hook: `actions/src/EditAction.php:57-101` merges `Arr::only($pivot->attributesToArray(), $pivotColumns)` into the fill and, on save, splits the data with `Arr::only`/`Arr::except` and calls `$pivot->update()` before `$record->update()`.

**Two things are inert or broken in v5.7.4, and neither is reproduced.** `tableSelect()` silently discards `preloadRecordSelect()`, `recordSelectSearchColumns()`, `recordSelectOptionsQuery()` and `forceSearchCaseInsensitive()`: `getTableRecordSelect()` never reads those four properties, so the calls are accepted and never consulted. And v5.6.7's `AssociateAction` evaluated a raw `bool|Closure` property directly, so a dynamic `disableAssociateAnother()` never hid the footer button; v5.7.4 fixes it by calling the evaluator.

### The finding that reshaped D3 before the checkpoint answered it

Eloquent puts pivot handling on the RELATION, not on the builder. `BelongsToMany::get()` adds `shouldSelect()` and then calls the protected `hydratePivotRelation()`; `paginate()` does the same (`Relations/BelongsToMany.php:924, 994`). Oriel's `Table::query()` takes an `Illuminate\Database\Eloquent\Builder` (`src/Schema/Components/Table/Concerns/HasQuery.php:33@e969459e15`) and ADR-0037's `getTable()` handed it `getRelationship($parent)->getQuery()`.

So before this record, a `pivot.role` column on an Oriel table would have resolved to `null`, silently, for a reason nothing in the output would explain. Whatever attach and detach looked like, that had to be closed first.

## Decision

### D1: The mutation lives on the relation manager's own routes

`RelationManager::routes()` registers the pivot family and the foreign-key family, with handler hooks and a FormRequest seam beside them, mirroring the CRUD ownership ADR-0037 established.

The rule-10 question is where v5 does the work and whether Oriel owns that seam. v5's AttachAction does the work inside a warm Livewire component, learning its relationship, its table and its parent from that component. Oriel has no warm component, but unlike the ADR-0046 created-option case (where v5's persistence genuinely lived somewhere Oriel has nothing equivalent to), Oriel owns the relation-manager route seam outright. So the write is an ordinary parent-scoped route, and the ADR-0046 when-to-mint test is not even reached: attach and detach have no return value a field needs, so there is nothing to route back and no scoped result prop to mint.

**The routes register per relationship FAMILY, resolved at registration.**

| Method | Path | Name | Family |
| --- | --- | --- | --- |
| POST | `{slug}/{record}/{relation}/attach` | `.attach` | pivot |
| DELETE | `{slug}/{record}/{relation}/{child}/detach` | `.detach` | pivot |
| POST | `{slug}/{record}/{relation}/bulk-detach` | `.bulkDetach` | pivot |
| GET | `{slug}/{record}/{relation}/attachable` | `.attachable` | pivot |
| POST | `{slug}/{record}/{relation}/associate` | `.associate` | foreign key |
| DELETE | `{slug}/{record}/{relation}/{child}/dissociate` | `.dissociate` | foreign key |
| POST | `{slug}/{record}/{relation}/bulk-dissociate` | `.bulkDissociate` | foreign key |
| GET | `{slug}/{record}/{relation}/associatable` | `.associatable` | foreign key |

The family is resolved from the resource's own `$model`, instantiated but never persisted or queried, because a relationship method builds its `Relation` from the parent instance without touching the database. A `HasMany` manager therefore never binds an attach endpoint that could only fail, the picker route is named for what it actually lists, and an unsupported relationship is a boot-time error rather than a click-time one. That is the same fail-fast posture ADR-0029 R3 took for the FormRequests, applied to the relationship type.

**The typed-API change, named rather than slipped in.** `getRelationship()` returns `HasMany|MorphMany|BelongsToMany` where it returned `HasMany|MorphMany`. `MorphToMany` extends `BelongsToMany` in Eloquent, so the union covers it without naming it. This is additive in spirit and a signature change in fact: application code that narrowed on the old union now receives a wider type. Nothing breaks at runtime, and no existing manager's behaviour changes.

**`$attachRequest` is optional, and the asymmetry is reasoned.** `recordId` is core's OWN envelope field, so it is validated inline in the controller beside the bulk envelope's `mode`, which is the ADR-0019 precedent for core validating what core defined. The author's pivot fields are the author's to validate, so they ride a FormRequest exactly as ADR-0029 R3 requires. An attach with no pivot fields therefore needs no FormRequest at all. Passing pivot fields WITHOUT one is refused when the action is built, because the write filters on `getPivotColumns()` against `validated()` and unvalidated pivot data would otherwise vanish silently.

### D2: The picker rides the ADR-0031 optionsUrl contract

The record select is the shipped async `Select` on a parent-scoped options route answering the same bare `[{value,label}]` pairs `SelectOptionsController` already answers with. No new wire contract, no new field, no fork of the component ADR-0046 just taught to route created options.

**The exclusion is a subquery over the relation itself**, not v5's `whereDoesntHave` over an inverse relationship:

```php
$query->whereNotIn(
    $related->getQualifiedKeyName(),
    $relation->getQuery()->select(static::relatedKeyColumn($relation))->getQuery(),
);
```

Two properties come free from that shape. It is morph-safe, because a `MorphToMany` relation already constrains the morph type, which is precisely the constraint v5 has to add by hand in `TableSelect`'s Livewire component. And it needs no `$inverseRelationship`, because it never leaves the parent's own relation to ask the child about it, which retires an entire declaration v5 requires and guesses at when absent. It is also legal for a self-referencing relation (v5's issue 8067), because the inner `FROM` shadows the outer one.

**The rule-10 mapping, line by line.**

| v5 | Oriel | Why |
| --- | --- | --- |
| `AttachAction::make()` | `RelationManager::attachAction($resource, $parent, $pivotFields, $multiple)` | The v5 name as the method name. The FACTORY is on the manager because the manager is what knows the relationship, the route and the picker URL; v5's action learns all three from a component that has no counterpart here. Same trade ADR-0037 made for `queryStringIdentifier`. |
| `->schema(fn ($action) => [$action->getRecordSelect(), ...])` | `attachAction(..., $pivotFields)`, with `recordSelect()` public for full control | Same capability, and the record select cannot be dropped by accident. Overriding `schema()` in v5 without re-including it produces an attach modal that cannot attach. |
| `->multiple()` | `attachAction(..., multiple: true)` | One field name in both, `recordId`, with the write branching on whether the value is a list. |
| `->recordSelectSearchColumns([...])` | `$recordTitleAttribute` plus `modifyPickerQuery()` on the manager | The AUTHORING SITE moves one seam over, deliberately. v5's closure runs inside an action on a warm component; Oriel's picker search runs on the options ROUTE, which the manager owns, so that is the only place an author can reach the query at all. |
| `->recordSelectOptionsQuery(fn ($query))` | `modifyPickerQuery(Builder $query, string $search)` | As above. |
| `->preloadRecordSelect()` | not built | The picker is always search-driven. Filed, and it is the one rung of the descope ladder that was taken. |
| `->attachAnother()` | not built | It rides v5's `Halt` mechanism inside a live component: attach, clear the select, and DON'T unmount. Oriel's modal lifecycle already has the shipped equivalent surface (`keepOpen()`, ADR-0018 amendment), so this is a demo away rather than a mechanism away, and it is filed rather than guessed at. |
| `recordTitleAttribute` inference | `$recordTitleAttribute`, required | Oriel has no record-title concept to fall back on. Refusing with a message beats v5's behaviour when its own fallback is absent, which is a picker whose search silently matches nothing (`AttachAction::getOptions()` guards on `filled($titleAttribute)`). |

### D3: One pivot naming convention, hydrated from public API

`getTable()` adds the aliased pivot selects and an `afterQuery()` callback that builds the pivot model itself, from `newExistingPivot()`, `getPivotAccessor()` and `setRelation()`. `afterQuery` is applied inside Eloquent's `get()` and therefore inside `paginate()`, so this reaches the paginated rows the table serializes.

The consequence is that a `pivot.role` column resolves through the EXISTING dot-path resolver with no Table change, no new wire prop, and v5's exact authoring convention. Filament reaches the same end by `invade()`-ing two protected Laravel methods; that is not needed.

**Two divergences from v5, and the second follows from the first.**

Oriel aliases and hydrates in BOTH modes. v5 skips the aliasing when duplicates are allowed, which leaves pivot columns bare and collides the pivot's `id` with the related model's `id` inside `select "pivot".*, "related".*` — while `getTableRecordKey()` reads that very attribute for the row's identity. And because v5's aliasing is conditional, its column naming is conditional too: `pivot.role` when deduplicated, bare `role` when not. Oriel has one convention, always, and its row key reads the hydrated pivot rather than a colliding attribute.

Pivot casts come out right for free, rather than through v5's alias-level `withCasts()`: the values land on a real `Pivot` instance, so the pivot class's own casts apply when a column reads them.

**Pivot columns are display-only in this record.** `sortable()` and `searchable()` on a `pivot.*` key stay refused, because ADR-0038's path resolver only compiles a path whose head is JSON-backed and a pivot head is neither that nor a relation with a join strategy. This is parity rather than a gap: v5 cannot sort one either, since its own sort applies `orderBy` to the column name and `pivot.role` is not a column. Filed as future work, where the answer is cheap (the pivot table name is known, so `pivot.role` could compile to the qualified pivot column) but is not free of the question of what a filter over it should mean.

**Pivot editing ships, through the routes that already exist.** The `show` route merges the pivot's attributes flat beside the record's own, and `update` splits them back apart with the same `Arr::only`/`Arr::except` shape v5 hardcodes in `EditAction`, writing the pivot row and the related record separately. The field names are flat and equal to the pivot column names, exactly as v5's are; `pivot.` is the table-column convention and never appears in a form.

### D4: allowDuplicates, ported with the row-identity half it requires

The flag is `$allowsDuplicates` on the relation manager, and turning it on makes a row a PIVOT row.

**The flag's location is a rule-10 call, not a naming slip.** v5's live property is on the Table, and v5's Table owns the relationship, so it can answer the question. Oriel's Table owns a `Builder` and cannot. The relation manager is the seam that knows, so the flag sits there and configures the table's row identity from there. v5 carries a deprecated `$allowsDuplicates` on its own RelationManager for the same structural reason.

**What the Table gained is one seam, not a mode.** `Table::recordKey($attributePath, $queryColumn, $queryAlias)` moves the reserved `_key` off the model key. Five sites derived a row key from `$model->getKey()` (the row serializer, both branches of `matchingKeys()`, and both branches of the selection reconciler) and they now share three helpers, so the namespaced and un-namespaced cases cannot drift — the same "one resolver, parameterized" discipline ADR-0037 T1 used for the query string bag.

**Why the half-measure was not on the table.** Without the identity half, two rows share a `_key`. The renderer uses `row._key` as both its Vue `:key` and its selection identity (`OrielTable.vue`), so ticking one checkbox would tick the other and Vue would patch the wrong row. Shipping the picker and write halves alone would therefore have produced a table that looks right and selects wrong, which is exactly the class of failure the guards in this codebase exist to refuse.

**The consequences, all deliberate.** The pivot table needs its own primary key, and the aliased select adds it automatically. A row action's `{key}` is a pivot key, so detach removes the row that was clicked. `matchingKeys()` returns pivot keys, so select-all-matching speaks the same identity the rows do. `lazyById()` pages by the pivot key rather than the repeating model key, because a repeating cursor drops rows. And bulk DELETE is refused on such a manager with a message naming bulk detach, because its keys are pivot keys and deleting related records by them would delete the wrong records; refusing loudly beats resolving cleverly when the operation is a bulk delete.

**A detach under duplicates deletes by pivot key through a parent-scoped resolution.** `newPivotStatement()` is not parent-scoped, so deleting straight off it would let a crafted pivot key reach another parent's row — the R1 boundary, restated for a pivot row. The rows are resolved through the parent's own relation first and then deleted by the keys that survived. v5 instead deletes through the hydrated pivot MODEL, which removes exactly one row when the author registered a pivot class with an incrementing key and removes every duplicate when they did not.

### D5: The associate family ships too

`associateAction()`, `dissociateAction()` and `dissociateBulkAction()` for `HasMany` and `MorphMany`, built like the attach family and riding the same picker contract. (This reverses the recommendation, at the maintainer's election: the recommendation was to file it out as a different mutation shape on relationship types already served by create.)

The write is `saveMany()` rather than v5's `$inverseRelationship->associate()` plus `save()`, which sets the foreign key AND the morph type from the relation itself. So the `MorphMany` case needs no branch, and the `$inverseRelationship` declaration v5 requires is not needed anywhere in this record. Dissociate nulls the foreign key over records resolved THROUGH the parent's relation, keeping v5's split between a per-model save (which fires the events an application may listen for) and one scoped `UPDATE` for the bulk path.

### D6/D7: The demos

The playground had no `BelongsToMany` at all. It gains `Project↔User` collaborators with a `role` pivot, placed as a second relation manager beside Tasks on the existing Edit page, which exercises ADR-0037 T1's two-managers-on-one-page identity for free. It also gains a `MorphToMany` demo (`Project↔Tag` through `taggables`, with a `note` pivot), at the maintainer's election over the recommended builder-plus-unit coverage; a tag attached to a Task rather than a Project is seeded deliberately, because the project's picker must still offer it, which is the morph-type property in demo form.

### Two holes on the write, closed because Oriel cannot absorb them

An unknown key is dropped rather than written. v5 resolves the submitted id with `->first()` and passes the result straight to `attach()`, so a fabricated id reaches Eloquent as `null`.

An already-attached key is skipped when duplicates are disallowed. v5's exclusion lives only in the picker QUERY, and a request can be crafted past it, so v5 would insert the duplicate pivot row. In Oriel that row breaks an invariant rather than merely looking wrong: two rows, one `_key`. The picker's exclusion and the write's guard are therefore the same rule enforced twice, which is the ADR-0011 D3 posture that the client's set is never trusted.

## Breaking scan

Nothing breaks.

- **The wire** gains no new node type and no new prop. An attach action is the shipped modal-form action (ADR-0018 D2) whose schema is the record select plus the author's pivot fields; detach is an ordinary confirm action; bulk detach is an ordinary bulk-action node. The new fixture pins that composition, following the ADR-0046 `select-create-option` precedent.
- **Fixtures**: one new file, `fixtures/nodes/attach-action.json`, pre-flagged at the Round 2 checkpoint. Every other fixture is byte-identical, verified by `git diff` over `fixtures/`.
- **The protocol schema** does not change.
- **Existing relation managers** are untouched: the routes they bind, the FormRequests they require, and the row keys their tables serialize are all unchanged, because every new route is registered per family and `recordKey()` is only called under the duplicates regime.
- **`getRelationship()`'s return type** widens, which is the one typed-API change and is named as such in D1.
- **Four ADR-0037 tests were superseded rather than adjusted to pass.** Two pinned the pivot refusal, one pinned the exact route set, and one used `attach` as its example of an unknown action name. What the refusal tests were really pinning (that the message names what it got and what is supported) still holds for what is still refused, and they now pin it there.

## Consequences

A relation manager covers the four relationship types applications actually reach for, and the two verb families they need. The refusal that remains is one family (`HasManyThrough`, `HasOneThrough`) with a reason that survived re-verification.

The Table gained one seam and lost an assumption. `_key` is no longer necessarily the model's key, which is a small widening with a real consequence: any future feature that keys a row by something else (a composite key, a synthetic row) now has somewhere to say so, and the five derivation sites cannot disagree about it.

Oriel is ahead of v5 in four places here, and each is recorded above rather than implied: one pivot column-naming convention instead of two, a morph-safe picker exclusion that needs no inverse-relationship declaration, a duplicates-mode detach that does not depend on the author registering a pivot class, and two client-trust holes on the write closed.

The honest residue: pivot columns cannot be sorted or searched (parity, with a cheap path filed), `preloadRecordSelect()` and `attachAnother()` are not built, and the duplicates regime is proven at the unit and Feature layers rather than as a browser demo, because no playground relationship makes attaching the same record twice natural enough to demo without contrivance.

## Deferred

- Sorting and searching a `pivot.*` column. The mechanism is cheap (the pivot table is known, so the path could compile to the qualified pivot column); what is not decided is what a filter over a pivot column should mean when the same related record can appear twice.
- `preloadRecordSelect()`, the one descope-ladder rung taken.
- `attachAnother()`, which is a demo away rather than a mechanism away now that `keepOpen()` exists.
- `HasManyThrough` and `HasOneThrough`, still refused, with the reasoning re-verified (see the amendment).
- Reordering child records within a relation, and a relation manager nested inside another, both carried from ADR-0037.
- A duplicates-regime browser demo, filed with the reason above.

## Rejected

- **App-authored attach URLs** (D1), on the `createOptionUrl` model. Cheapest, and it discards the parent-scoping boundary that is R1's whole reason to exist, since every application would re-remember to scope the pivot write.
- **A documented recipe with no builder surface** (D1): ships nothing to maintain and leaves the pivot write path unowned and untested, and cannot express the construction-time refusals.
- **A dedicated attach-picker component** (D2), which would allow v5's `tableSelect()` mini-table picker. It forks the Select ADR-0046 just extended, and v5's own `tableSelect()` path is exactly where its four inert controls live.
- **Widening `Table::query()` to accept a `Relation`** (D3), which would have let Laravel's own `BelongsToMany::paginate()` do the select and the hydration. Nothing to reimplement, but it widens the typed query pipeline (search, order, filters, summaries, `filteredQuery`) under level 9 generics for a class that is not a `Builder` subclass, which is the widest blast radius of the three options for the narrowest gain.
- **Flat `pivot_role` column keys** (D3): simplest possible, and it abandons v5's `pivot.role` convention for a dialect of Oriel's own, which standing rule 1 makes the tiebreaker against.
- **Half-porting `allowDuplicates`** (D4), meaning the picker and write halves without the row identity. Not viable rather than merely worse: see D4.
- **`AttachAction` as a named `Action` subclass** (D1). Oriel has exactly one `Action` subclass (`BulkAction`, which exists because it serializes a different node type), and a subclass here would serialize an `action` node identically to the factory's output while needing the relationship context injected after construction, since `Action::make()`'s signature cannot be widened. The factory on the manager carries the same v5 name with no new class.

## References

- ADR-0037 (relation managers, the R2 refusal this lifts, the T1 identity, the R1 security boundary). Amended below.
- ADR-0031 (the `optionsUrl` contract the picker rides, and D5's selected-options edit-value guarantee).
- ADR-0046 (the scoped-result-prop family and its when-to-mint test, which this record's actions do not reach).
- ADR-0018 + amendments (the modal lifecycle the attach modal reuses), ADR-0015 (the confirm detach uses), ADR-0019 / ADR-0022 (the bulk envelope and `matchingKeys()`), ADR-0044 (the header region an attach action sits in).
- ADR-0011 D1/D3 (the URL dialect and the client-trust boundary), ADR-0038 (the dot-path resolver a `pivot.*` column reaches through), ADR-0029 (the resource routes and the FormRequest convention).
- Filament v5.7.4, verified live 2026-07-30: `packages/actions/src/AttachAction.php`, `DetachAction.php`, `DetachBulkAction.php`, `AssociateAction.php`, `DissociateAction.php`, `DissociateBulkAction.php`, `EditAction.php`; `packages/tables/src/Table/Concerns/HasRecords.php`, `Table/Concerns/HasQuery.php`, `Concerns/HasRecords.php`, `Concerns/HasBulkActions.php`, `Concerns/CanSummarizeRecords.php`; `packages/support/src/Concerns/HasCellState.php`; `packages/panels/src/Resources/RelationManagers/RelationManager.php` (note the `packages/filament` → `packages/panels` directory rename between v5.6.7 and v5.7.4, namespaces unchanged); `packages/forms/src/Components/TableSelect/Livewire/TableSelectLivewireComponent.php`; and `Illuminate\Database\Eloquent\Relations\BelongsToMany` for where pivot hydration actually lives.

## Amendment to ADR-0037 (2026-07-30): why the through relationships stay refused

ADR-0037 R2 refused `HasManyThrough` on the reading that "v5 lists it as compatible" and that supporting it "would introduce a second class of relation manager that legitimately has no create action."

Re-verified at v5.7.4, the conclusion survives and the evidence is better than the record claimed. v5 does list it as compatible, and what that compatibility amounts to is one special case in `getRelationshipQuery()`: a `HasOneOrManyThrough` gets a bare `select("{related_table}.*")` and nothing else (`packages/tables/src/Table/Concerns/HasQuery.php:92`). It is offered neither attach (which asserts `BelongsToMany`) nor associate (which needs an inverse `BelongsTo` the through chain does not give it). A v5 relation manager over a through relationship is read-only in practice, which is the same conclusion ADR-0037 reached from the other direction.

The refusal MESSAGE changes, because the old one named a v1 that has moved on. It now names the four types a relation manager manages and says why the through relationships are out, rather than saying that "attach/detach for the pivot relationships is not shipped."

## Amendment to ADR-0011 (2026-07-30): `_key` is not necessarily the model key

ADR-0011 established the reserved `_key` on every row and every subsequent record has read it as the model's key, because until now it always was. D4 above makes that the DEFAULT rather than the definition: a table may declare `recordKey()`, and the pivot-duplicates regime does.

The ADR-0011 D3 security boundary is unchanged by that. The reserved set is still exactly `{_key, _url, _selectable}`, the whitelist still applies, and a row key is still server-derived rather than client-supplied. What changes is only which server-side value it is derived from, and every route that resolves a row key back to a record resolves it through the parent's own relation, so the boundary is enforced at the same place it always was.

## Amended by ADR-0162 (2026-11-26)

The amendment above called a v5 manager over a through relationship read only in practice. It is not: v5's `CreateAction` saves a through record with a plain save (`actions/src/CreateAction.php:87-93`), and edit and delete are authorized with no through branch. What holds is that neither attach nor associate applies, and ADR-0162 keeps both refused on a through manager.

## Amendment (2026-12-03, round 29, decision D17): the pickers ask what the write they feed asks

The attach and associate pickers (`GET attachable`, `GET associatable`, one `pickable()` handler) answered anyone who could view the parent, so a reader who may not attach listed every unattached related record's title. In v5 the options are reachable only through the mounted attach action: `AttachAction` and `AssociateAction` set them as the record select's `getSearchResultsUsing()` closure (`actions/src/AttachAction.php:316`, `AssociateAction.php:294`), inside the action's modal schema, and `mountAction()` returns early for an action that is disabled, which counts hidden or unauthorized (`CanBeDisabled`, `InteractsWithActions`).

The picker route now refuses with 403 unless the write it feeds would be accepted: the parent is the writable one (`writableParent()`, so a read only manager, a resource with no edit page and the owner's `update` refuse), the related model's policy allows `attach` (a pivot manager) or `associate` (a foreign key manager) through `authorizeMutation()`, and the table does not draw the attach or associate action hidden, disabled or refused by its own `authorize()` (the same `refusesUnauthorizedWrite()` check the write routes ask). The related model's `viewAny` is no longer asked of a picker, because the write it feeds never asked it either.

BREAKING for a reader or an author who relied on the open read: a picker answers 403 where it answered the list. Nothing changes for a reader who may attach or associate and sees the action drawn.

