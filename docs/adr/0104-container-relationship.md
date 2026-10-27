# ADR-0104: Container relationship()

Date: 2026-09-24
Status: accepted. Built whole, core through renderer, demo, docs, live verification, the adversarial review and the mutation check. The live click found two PRE-EXISTING renderer defects, both fixed at the root this session (Rule 6, below).

The build ADR-0100 D5 filed at M-L on the verdict **"Grant all three, app-called (Recommended)"**. A layout container binds to one record the form's record reaches through a HasOne, a MorphOne or a BelongsTo, and its fields are filled from that record and saved back to it, on ADR-0067's seam: core fills, validates and saves, and the application's controller calls it, which is why ADR-0005 does not bar it.

## Terms used in this record

- **A relation container**: a `Section`, `Fieldset`, `Grid` or `Flex` given `relationship()`.
- **The related record**: the one record the parent reaches through that relation.
- **The first-sibling rule**: v5's rule that when two containers bind the same relation, only the first in the tree writes, for both.
- **The inverted write**: v5's order for a new BelongsTo record, the related record saved first, the parent then associated to it and saved again.
- **The refuter**: the adversarial review slice, instructed to refute rather than confirm.

## Method

Filament v5 was re-confirmed at current stable by `git ls-remote` and a fresh clone: `v5.8.4`, `168ecaeb46e4bf1d7afbd295c9b63136f7d0de37`, unmoved since ADR-0103, so there is no tag window. The trait was derived whole by the research slice and every ground-bearing line re-read by hand at that clone. The demand measurement was repeated read-only on the consumer app, citing paths and shapes only.

## v5's trait, derived whole

`packages/schemas/src/Components/Concerns/EntanglesStateWithSingularRelationship.php` (369 lines at v5.8.4), used by exactly seven components: `Flex`, `Group`, `Grid`, `Section`, `FusedGroup`, `Fieldset` and `Form`.

- **`relationship($name, $condition = true, $relatedModel = null)`** (`:33-177`) sets the container's state path to the relation (`:38`), so its children nest under it, registers a hydration closure and a save closure, and marks the container `dehydrated(false)` (`:174`), so its state is never the parent's own.
- **Hydration** (`:40-75`, `fillFromRelationship()` `:179-196`) fills the children from `$record->attributesToArray()` (`:201-208`), once per relation: only the first container sharing the name reads (`:70-74`).
- **The save** (`:77-172`) collects every container sharing the relation, and only the first writes (`:108-110`), merging their state. A hidden container is skipped unless it asks to save when hidden (`:83-85`). A false condition deletes the existing record (`:114-118`), whatever the relation. An existing record is `fill()->save()`; a new one is created, and for a BelongsTo saved, associated and the parent saved again (`:161-164`), otherwise saved through the relation (`:166`). Unmoved from ADR-0100's citation.
- **The closed union** (`:230`) types the relation `BelongsTo|HasOne|MorphOne|null`. `MorphTo` extends `BelongsTo`, and v5's documentation covers it: it creates a MorphTo record only when `relatedModel` names the class, and otherwise updates only. Anything else reaches a TypeError rather than a message.
- **Three closure hooks**, `mutateRelationshipDataBeforeFillUsing()`, `BeforeCreateUsing()` and `BeforeSaveUsing()` (`:304-368`).

**Demand, re-measured.** The consumer app edits no sub-object through a singular relation from a form: of four relation-chained `updateOrCreate()` sites, one is singular, and it is written from a payment callback and a command handler, not from a form. ADR-0100 counted seven sites by a broader pattern; the substance agrees. The build rests on the 1.0 bar, faithfulness over a subset, as D5 did.

## Decisions

### D1. The containers granted, and the ones refused

`Section`, `Fieldset`, `Grid` and `Flex`, the four of v5's seven that are Oriel containers. `Group` and `FusedGroup` do not exist in Oriel (FusedGroup is its own `missing` row). **`Form::relationship()` is refused by name**: v5's `Form` is a schema nested inside another, and an Oriel form is the page's submit root, which HTML does not let nest, and owns no record; the application fills it from the related record and saves it in its controller.

### D2. The state path: v5's, on the field names, with nothing added to the wire

The fields inside take the relation as a prefix, `team` and `name` becoming `team.name`, renamed from the author's names whenever `relationship()` or `schema()` is called, so the order of the two does not matter and a second `relationship()` renames rather than stacks. That is the key the validation rules and the error messages use.

**Every field inside is the related record's, however deep in layout**, including a Section's `footer()`, `aside()` and `afterHeader()`, which are child schemas under the same state path in v5 too, so `slot()` renames as `schema()` does. An action inside keeps its modal fields: they post to the action's own endpoint, so the walk does not descend into an action. A field keeps the name its author gave it, and is always nested under the relation from that name, so a second `relationship()` renames rather than stacks and an author's dotted name is nested whatever it starts with, as v5's state path nests it.

**A relative `$get()` inside the container resolves against the relation, for every component.** A field already did through its own dotted name (ADR-0048's `statePathPrefix()`); an unnamed component, a text or a layout inside the container, read the form's root until the container gave it the relation's path. v5's `statePath` scopes every child, so this is fidelity rather than extension. Found by this build's own browser test: the demo's note asked for the member's name when it meant the team's.

**The wire carries nothing new.** Laravel's validator escapes a dot in a body key, so a flat `team.name` could never reach its own rule, which made nesting look like the renderer's job; the first shape added a `statePath` prop and nested in the renderer. A mutant removing that nesting survived the browser suite, and the reason is Inertia's: its form data already builds the body with `set(carry, key, get(this, key))` (`@inertiajs/vue3`, `useForm().data()`), so a dotted name was always posted nested. The prop told the renderer nothing, and both went. The one fixture added, `fixtures/nodes/section-relationship.json`, pins the naming alone.

### D3. The write direction: v5's inverted write, ported

A new BelongsTo record is saved first, the parent associated to it and saved again, as v5 does and for v5's reason: the parent was already saved by the caller without it, so the foreign key must be `nullable()`. HasOne and MorphOne records are saved through the relation. An existing record is `fill()->save()`, so the model's `$fillable` decides what is written. The related record is resolved from the parent on the server; no key rides the wire and there is no claim to validate, unlike ADR-0067's Repeater, which holds many rows and names each.

### D4. A false condition: delete the parent's own record, dissociate a shared one

**VERDICT, verbatim: "Dissociate BelongsTo (Recommended)"**, put in round 2 of this session's checkpoint. A HasOne or MorphOne record is the parent's own, so v5's delete stands. A BelongsTo or MorphTo record may be pointed at by other parents, a team by every member, so a false condition only clears the parent's foreign key and keeps the record. A recorded divergence from v5, which deletes it (`:114-118`).

### D5. Absent means untouched

A container the submit did not carry, because it was hidden and a hidden field is never posted (ADR-0048), writes nothing: no condition is asked and nothing is deleted. That is v5's hidden skip. `saveRelationshipsWhenHidden()` is not offered, because Oriel has no state for a hidden container to save.

### D6. The first-sibling rule, ported

Two containers binding one relation share its prefix, so their fields arrive as one object, and the record is saved once. The first container the reader could see decides, with its condition and its related model: v5 skips a hidden container before it chooses the first (`:83-85`, then `:108-110`). Which containers were visible is judged against the state the save is handed, the way a validation call judges it against the posted body, so the form that saved may not then be rendered (the ADR-0073 guard). The first shape took the first container in the tree, hidden or not, and the review showed a hidden container's false condition deleting a record the reader never saw.

### D7. The seam: app-called on a page, core-called on a resource page

The form gains `fillRelationships($parent)`, `saveRelationships($parent, $validated)` and `withoutRelationships($validated)`, and `relationshipState($parent)` for a prefill read. On an application's page the controller calls them, as ADR-0067's controller calls the Repeater's pair. A resource page owns its write (`EditRecord::update()`, `CreateRecord::store()`), so it fills the containers on edit and, on save, hands the record hooks the state without the relations' paths and saves the relations after the record, as v5's pages do. A relation manager owns its writes too (`RelationManagerController`), and v5's create and edit actions save the manager's `form()` schema, so core builds that `form()` to strip, save and prefill its containers; a manager whose modal draws a relation container its `form()` does not declare saves nothing through it.

### D8. Refusals, by name

A nested relation container, a Repeater or a Builder inside a relation container (their items are their own state with their own relation, ADR-0067), a relation that is not singular (a many relation is a Repeater's), a relation that does not exist on the parent, and a name that is a method every model has, each with a message where v5 reaches a TypeError. The last is refused at declaration, because filling and saving call the method before they can see what it returns: `relationship('delete')` deleted the parent in the review. The three `mutateRelationshipData*` hooks are not offered: they are the closure-travel seams ADR-0067 already filed, and the controller sits where that shaping belongs.

### D9. Only the fields the containers draw are written

v5 writes each container's own child state (`:123-127`), which holds only the fields it draws, so the save writes the drawn fields of the visible containers sharing a relation and nothing else in `$validated[relation]`. The first shape wrote the whole array, so an application rule such as `'team' => ['required']` let a posted `team.secret` reach the related record.

### D10. The container's selects resolve against the related model

v5 gives the child schema the related record's model (`getChildSchema()`, `:217-229`), so `Form::model()` hands a relation container's selects the related model, and a relationship select inside names a relation of the related record. A MorphTo that names no class cannot say which model that is, so its selects keep the form's.

## The boundary with ADR-0079

An object-valued leaf, a `KeyValue` or an application field holding an address as one object, is ONE field: one name, one value, stored in a column of the form's own record and saved with it, with no identity of its own. A relation container is a LAYOUT whose fields are separate fields, each with its own rules and messages, saved to a different record through a relation core resolves. The first is state shape; the second is a second record.

## Interplay, by name

- **The late-field seam (ADR-0103).** A relation container may defer inside a page form like any layout; its fields are named under the relation before it is withheld, and the pre-arrival hold and parking treat them as any other.
- **ADR-0102's closure scope.** No Oriel form closure receives `$record`, and a relation container's closures are no exception; v5 hands the related record to its children. That residue belongs to the record-aware closures entry the pool already carries.
- **The form-state repair (the ADR-0048 amendment, same session).** A reactive form posts only the fields it draws, and that filter compared the body's top-level keys with field names; Inertia's nested body therefore dropped every dotted field from a reactive form, a relation container's fields included. Found by this build's demo turning reactive, and fixed at the root in the renderer: the filter looks into an object that holds a drawn field. It was PRE-EXISTING for any dotted field name in a reactive form.

## Found and filed

- **A `live()` form whose route lacks `HandlePrecognitiveRequests` turns every blur validation into a real write (S, documented, unguarded).** A live field validates on blur through Precognition, which sends the form's body to its action; without the middleware the controller runs. `docs/05-forms/07-validation.md` states the requirement, and nothing enforces it. Found when this build's demo route omitted the middleware and a blur dissociated the member's team in a browser test.

## Wire posture

One fixture added, pre-flagged and written from the builders' output; no existing fixture and no byte of the protocol schema moved. No prop was added.

## Rule 6, live

Clicked on `https://oriel-playground.test/oriel-team-membership` as the first member (user 1, in team 1 "Platform"), write and restore, with both rows read before and after each run.

- **First run.** The rename to "Platform live" saved through a PUT carrying `X-XSRF-TOKEN` and the nested body `{"name":"Olive Owner","team":{"name":"Platform live"}}`, redirected to a 200 carrying "Membership saved", and the team row changed. **The rename back failed silently**: the second PUT posted `{"name":"Olive Owner"}` with no team, the page said the membership was saved, and the row kept "Platform live". Restored by hand (`name` and `updated_at`), and chased: finding 1.
- **Second run, on that fix.** Both saves landed, and the second redirect carried no notice, which led to finding 2.
- **Third run, on both fixes.** The rename and the rename back each carried the team and the token, each redirect carried "Membership saved", and six refused submits clicked straight from the field each drew the refusal. The team row was restored to its exact prior values (`name` "Platform", `updated_at` 2026-08-10 03:20:14), the member row was never written (nothing on it was dirty), and the team count stayed 3.

**Finding 1 (BLOCKER, PRE-EXISTING for any dotted field name): a second submit from the same page posted no dotted field.** After a successful submit, Inertia 3.6.1's `useForm` rebuilds its defaults from `data()` unless `onSuccess` sets them (`@inertiajs/vue3/dist/index.js:437`), and `data()` nests a dotted name, so the defaults' keys became `team` where the form holds `team.name`, and every later `data()` read `form.team`, which is undefined. Every Oriel form with a dotted field lost it from its second submit onwards; a relation container makes all of its fields dotted. Fixed in the renderer (`oriel-vue3` `09fa051`, `7239267`): the form sets its own defaults in `onSuccess`, keyed by the flat names it registered, after any reset so a reset still returns to the seeds. The save that does not navigate (ADR-0068) read the nested body by top-level key the same way, so a dotted field was never rolled back on a refusal nor its error retired; it reads what it sent per field now. Neither Pest layer could see it: the stub forms nest nothing, and no browser test saved twice. Pinned with Inertia's real `useForm` at the renderer layer and by a second-save browser test, each red first. The refuter found it independently (B1).

**Finding 2 (MAJOR, PRE-EXISTING since ADR-0048's page transport): a refusal or a success notice was lost when Save was clicked straight from a `live(onBlur)` field.** Leaving the field sends a re-evaluation, and the submit cancelled it in the browser only. The server still ran it, and Laravel saves the whole session when a request ends (the demo's driver is `database`), so a re-evaluation finishing after the submit overwrote the errors, or the notice, the submit had flashed for its redirect. Measured: 2 of 5 refusals lost on a direct click, 0 of 5 when the field was left first and its round trip had finished. Fixed in the renderer (`40e909e`): the submit supersedes the round trip in flight and waits for it, and a page form's submit takes the page's lane (the ADR-0048 amendment's D8, as amended). Pest's browser server answers one request at a time, so no browser test can reproduce the race; it is pinned at the renderer layer by the order of the requests (rule 9) and was re-measured live at 6 of 6.

The refusal reads "The selected team name is invalid.", lowercased as v5 lowercases a validation attribute. The browser test asserted "Team name" and passed only because Playwright's text match ignores case; corrected.

## The adversarial review

One refuter, instructed to refute and to confirm each claim with a probe it then deleted. **Verdict: refuted**, with 1 blocker, 4 major, 6 minor and 3 nits confirmed by execution. Every fixed finding was reproduced red first, and each fix is pinned by a mutation that restores the defect (Verification).

- **B1 (blocker): a second save dropped the relation's fields.** Rule 6's finding 1, found by both independently. Fixed.
- **M1 (major): a hidden first container decided for its relation**, so its false condition deleted a HasOne record the reader never saw. Fixed (D6).
- **M2 (major): the save wrote the whole validated relation array**, not the containers' fields. Fixed (D9).
- **M3 (major): a relationship select inside a relation container crashed resource edit and create pages**, resolved against the form's model. Fixed (D10).
- **M4 (major): a relation manager's store, update and prefill ignored a relation container**, and with an unguarded child tried to write a `profile` column. Fixed (D7).
- **m1: fields in a Section's footer, aside and afterHeader were neither named nor scoped.** Fixed (D2).
- **m2: the condition closure resolves only `$state`**; `$record` and `$get` fail at save time. Recorded: no Oriel form closure receives the record (ADR-0102 D6), and closure injection of `$record` is the ladder item this session carries whole to the next.
- **m3: an action's modal fields inside the container were renamed**, so its endpoint received `team[reason]`. Fixed (D2). The refuter's side note, that a form derives rules for an action's modal fields even outside any container, is filed.
- **m4: a relation name was called before it was checked**, so `relationship('delete')` deleted the parent. Fixed (D8).
- **m5: partial writes with no transaction**, and a HasOne created on an unsaved parent reaching a NOT NULL error. Recorded: v5 does the same with its database transactions off, its default, and the app-called seam leaves the transaction to the controller.
- **m6: a dotted field inside a container over a JSON column** is never filled, and a save replaces the whole column. The root-level `Form::fill()` limit it already was; filed.
- **n1: an author's dotted name starting with the relation's name was nested or not depending on call order.** Fixed (D2).
- **n2: a relative `$get` from a dotted field inside the container resolves beside that field**, ADR-0048's own rule carried in. Recorded.
- **n3: a disabled field's forged value reaches `validated()`.** PRE-EXISTING, and the relation save inherits it; filed.

Unconfirmed, and filed by reading: a field named with a numeric segment (`items.0.name`, outside a repeater) is nested by Inertia into an array, which the reactive filter does not look into, so a reactive form drops it. It was dropped before this build too.

The refuter's clean probes held: a crafted body naming `role`, `team_id`, `team[id]` or `team[created_at]` wrote only the drawn fields; a Precognition validate saved nothing; a flat `team.name` key or a string `team` wrote nothing; a Repeater holding a relation container is refused; a deferred relation Section in a reactive page form is withheld on the first paint, filled on its follow-up, and scopes `$get` to the team; an object-valued application field inside the container saves whole; and a form with no relation container is untouched by `withoutRelationships()`.

## Verification

Red first throughout. The core half: `tests/ContainerRelationshipTest.php`, 30 tests, among them one per review finding fixed. The renderer half: `tests/relationship-container.test.ts`, and `tests/dotted-field-resubmit.test.ts`, which runs Inertia's real `useForm` against a spy on core's router, because a stub form cannot nest a dotted name and so cannot fail on rule 6's finding 1. The browser half: `tests/Browser/OrielTeamMembershipTest.php`, 5 tests, the PUT's body asserted on each save (rule 9), the database read back on each.

Mutations, each on committed work, by line and literal, restored and checked. The build: the naming, the relative scope, the save's state, the inverted write, the dissociation and the reactive filter (M16 to M22) each went red. M19, the renderer's nesting of a dotted name, survived the browser suite, and the reason was Inertia's own nesting; the prop and the nesting went, and the reactive filter's dotted-field defect was found behind them. The review's fixes, twelve mutants: the visible-first choice, the drawn-field write, the hidden field inside, the related model, the relation manager's store, prefill and update, the slot rename, the slot walk, the action skip, the model-method refusal and the authored name (C1 to C11); every one red. Rule 6's finding 1, six renderer mutants (the flat defaults, the per-field rollback, the committed state, the retired errors, the revealed field's name, the flat comparison) and the flat defaults again at the browser layer, where the served literal counted 0 under the mutant and 1 restored.

Suites at the end are the amendment's (ADR-0048): core 3889 passed; renderer 1863 passed and 1 skipped; playground 560 feature tests; browser suite whole in both modes, 814 tests with 808 passed and 6 skipped each, axe verifier clean after each. The fixtures moved by one addition, `fixtures/nodes/section-relationship.json`; nothing else under `fixtures/` or `protocol/` changed.

## References

ADR-0005 (validation belongs to the application), ADR-0048 (reactive state, relative `$get`), ADR-0067 (the Repeater's relationship seam), ADR-0073 (validation composition), ADR-0079 (application-owned fields), ADR-0100 D5 (the verdict), ADR-0103 (the late-field seam).

## Amendment (2026-09-25): a modal drawing a relation field its route cannot save is refused

D7 recorded a consequence rather than a verdict: "a manager whose modal draws a relation container its `form()` does not declare saves nothing through it". The ADR-0104 session's open question 2 was answered "a loud refusal, an XS to S rider next session", on the ground that a silent no-op write tells the reader a save succeeded when it did not, which is the records() precedent (ADR-0102). It shipped at position 0b of the slider session (`oriel` `aabe057`).

**What is refused.** An action with a modal form whose url one of a relation manager's routes answers, and whose schema draws a relation field that route cannot save, throws while the modal builds, naming the fields, the manager and the route. What each route saves is exact: the store and update routes save the relation fields the manager's `form()` declares, and every other manager route (associate, attach, detach and the rest) saves none. So the refusal covers a container `form()` never declared, a field inside a declared container that `form()` does not draw (D9 writes only the fields `form()`'s containers draw), and any relation container on a modal posting to one of the other routes. A url no manager's route answers is the application's own, which saves through the app-called seam, and draws as before.

**How the route is known.** The action's url is matched against the router (`Route::getRoutes()->match()`), and a match carrying the `relationManager` default that `RelationManager::routes()` stamps is a manager's. The update url's `{key}` placeholder matches the `{child}` segment as it stands. Nothing is matched when the modal draws no relation field, so every other modal pays nothing.

**Built at the root.** `RelationManager::refuseRelationFieldsItCannotSave()`, called from `Action::resolveProps()` beside the deferred-container refusal. `Form::relationshipFieldNames()` and `CanEntangleWithSingularRelationships::fieldNames()` list what containers can draw under any state, and `RelationManager::relationshipForm()` is now the one place the manager's `form()` is built for its containers, which the controller's three call sites use too.

**Found by the slider session's adversarial review (its F3), and fixed** (`oriel` `1698f61`), PRE-EXISTING in D7 as well as reaching the refusal. The manager's `form()` was built for its containers with no operation, so a container shown only on create, or only on edit, was hidden when its route saved, and written nowhere while the store redirected as a success; the refusal, counting it as declared, let the modal through. v5's CreateAction and EditAction build their schema for create and edit. The store route now builds `form()` for create and the prefill and update routes for edit, and the refusal asks each route's own operation.

**The review's second pass (its F2) found that fix incomplete, and it is fixed** (`oriel` `c8e5c63`). The refusal still counted every relation field `form()` declares, so a container `form()` hides on create, drawn on a store modal, was accepted, and after F3's fix the store route no longer saved it: the save went silent where before F3 it had worked. The refusal now counts only the relation fields `form()` saves under the route's own operation (`Form::relationshipFieldNamesUnderOperation()`, which judges each container's visibility with the operation set and no state), so such a modal is refused, naming the field and the route. A red test first (a shared schema whose container is `hiddenOn('create')`), then its mutant, the refusal back on the operation-blind list (Q11), red.

**What remains, recorded rather than guessed at:** a container whose visibility closure READS STATE is counted as saved, because a modal building has no state to read, so one gated to the other operation behind such a closure is still accepted at build and then hidden by the route. The author has declared both that the container depends on state and that the modal draws it.

**Verification.** Red first (`tests/ContainerRelationshipTest.php`, four tests: a store modal with an undeclared container, an update modal with an undeclared field inside a declared container, an associate modal with a container, and the positive controls, the declared container and the application's own registered route). Mutations on committed work, by line: the action's call skipped (C1), the throw skipped (C2), every route treated as saving `form()` (C3), and every route treated as a manager's (C4); each red, restored and checked clean. For F3, a fifth test (a create-only container saved by store and left alone by update) went red first, and its mutant, the store route building `form()` with no operation (R7), went red.

## Amended by ADR-0146 (2026-10-20)

D7's seam covers the relationship Repeater now. A Repeater is no longer outside the form's walks (the review's D25): `fillRelationships()`, `relationshipState()`, `withoutRelationships()` and `saveRelationships()` fill, prefill, strip and save a visible, enabled, dehydrated relationship Repeater beside the containers, and the resource pages and `RelationManagerController` already called them, so the join reaches both. Every offered repeater's rows are claim checked from the validated rows before any container or field writes, and saved after them. One limit is open: on a resource page the parent record is saved before `saveRelationships()` runs, so a forged claim (an honest client never sends one) leaves the parent updated, or created on a create page, with a redirect back carrying the error, though no related row is written. A transaction around the page's write would close it. A relation manager modal that draws a relationship Repeater its `form()` does not declare is refused by `RelationManager::refuseRelationFieldsItCannotSave()`, which now counts repeaters as it counts containers; one its `form()` declares is saved.

## Amended by ADR-0147 (2026-10-20)

D8's line that the three `mutateRelationshipData*` hooks are not offered no longer holds. ADR-0147 D30 adds `mutateRelationshipDataBeforeFillUsing()`, `mutateRelationshipDataBeforeCreateUsing()` and `mutateRelationshipDataBeforeSaveUsing()` to the relation containers through the shared trait, with `$data` injected and the parent as `$record`; the hooks of every visible container sharing a relation run in order, as v5's do, and a hook returning anything but an array is refused. Resource pages have no author controller, which is why the hooks are needed here.
