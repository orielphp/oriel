# ADR-0029: Resources — List, Create, and Edit from one class

Status: accepted

Date: 2026-07-21

## Context

The parity report has carried "Resources (List/Create/Edit/View scaffolding): missing, hand-built per screen" since the pages section landed, with the honest note that a Resource is "pure PHP composition over existing Table/Form builders" with no SDUI blocker. ADR-0021 shipped the Page primitive and recorded its one structural gap: a page is an invokable controller with a fixed `__invoke(Request)` signature, so there is no built-in way for a page to bind an Eloquent record from a route parameter. This record closes that gap and builds the Resource layer above it.

The layer is renderer-invariant by design. A Resource emits only nodes that already exist (`table`, `form`, the fields, the layout containers, `heading`, `action`), so the wire delta is zero: no new node types, no new props, fixtures byte-identical, and the Vue renderer untouched. Everything below is PHP composition and routing.

Verified live against Filament v5 (tag `v5.1.1`, source and docs): `form(Schema $schema): Schema` and `table(Table $table): Table` static signatures with `protected static ?string $model`; `getPages()` returning `['index' => ListPosts::route('/'), ...]`; `getUrl(?string $name = null, array $parameters = [], ...)` building `filament.{panel}.resources.{slug}.{page}` route names; the page classes `ListRecords`, `CreateRecord`, `EditRecord` with hooks `mutateFormDataBeforeCreate(array): array`, `mutateFormDataBeforeSave(array): array`, `handleRecordCreation(array): Model` (defaulting to `::create($data)`), `handleRecordUpdate(Model, array): Model` (defaulting to `$record->update($data)`), and `mutateFormDataBeforeFill(array): array`; `resolveRecord($key)` on the `InteractsWithRecord` page concern delegating to the resource and throwing `ModelNotFoundException`; `getRedirectUrl()` defaults (create → view → edit → index chain; edit-save → view → index); `ListRecords` auto-setting the table record URL with view-over-edit precedence; label derivations (`getModelLabel()` from the model basename, `getPluralModelLabel()` via `Str::plural`, `getSlug()` as the kebab plural of the resource basename minus the `Resource` suffix); `DeleteAction` as danger + `requiresConfirmation()` by default; and the chrome literals `'New :label'`, `'Create :label'`, `'Edit :label'`, `'Create'`, `'Save changes'`, `'Created'`, `'Saved'`, `'Deleted'` from the v5.1.1 lang files. The Create and Delete actions in Filament are placed by its artisan scaffolder into generated page classes, not wired by the framework at runtime; only the record-URL default is framework behavior. That split informed R5.

Two Laravel facts were verified for R1/R2/R3: route caching serializes closures now, and the practical cache constraint is that registration must run when `route:cache` does, which calls from `routes/*.php` satisfy and provider-boot calls do not; and container resolution of a `FormRequest` subclass (`app(StoreProjectRequest::class)`) runs `authorize()` and validation through `FormRequestServiceProvider`'s `afterResolving` hook, throwing `ValidationException`/`UnauthorizedException` exactly as controller-method injection does. PHP legally lets an override append optional parameters (`__invoke(Request $r, ?Model $record = null)`), and Laravel reflects the concrete controller class, so real implicit binding on a widened `__invoke` was a genuine option; it lost to R2(a) because the concrete model type-hint cannot live in a generic base class, so every app would re-declare the signature per resource.

The checkpoint (protocol v3) ran as Round 1: R1 to R2, Round 2: R3 to R4, Round 3: R5 to R8. Every recommendation was elected. No sub-question was left open. The breaking-change scan found none: the layer is purely additive.

## Decision

### R1: Route registration — `Resource::routes()` plus `getUrl()`

A static `Resource::routes(?string $prefix = null)` registers the resource's routes through the plain `Route` facade, called from the application's own routes file so the surrounding group owns middleware, and so registration runs when `route:cache` does. The prefix defaults to the slug. Route names are `{slug}.{page}`: `index`, `create`, `store`, `edit`, `update`, `destroy` (there is no panel, so no `filament.{panel}.resources.` namespace). The paths are `GET {prefix}`, `GET {prefix}/create`, `POST {prefix}`, `GET {prefix}/{record}/edit`, `PUT {prefix}/{record}`, `DELETE {prefix}/{record}`.

Every registered route carries `->defaults('resource', static::class)`. Route defaults serialize into the route cache with the route definition, which is what makes generic page classes possible: the same three shipped page classes serve every resource, resolving which resource they act for from that default. The parameter names `record` and `resource` are reserved on resource routes and documented as such.

`getUrl(string $page = 'index', array $parameters = []): string` resolves through `route("{$slug}.{$page}", $parameters, absolute: false)`, relative like every URL the playground already feeds the wire. Filament's `?string $name = null` default resolves null to the list page; ours spells the same default as the literal `'index'` since there is no panel indirection to justify a null. An unknown page name throws `InvalidArgumentException` naming the known set.

### R2: Record binding — `resolveRecord()` behind the page, not a widened signature

The Edit page reads the raw route parameter with `$request->route('record')` (accessible regardless of the `__invoke` signature, since parameter substitution happens before method-argument resolution) and resolves it through the resource's static, v5-named `resolveRecord(int|string $key): Model`, whose default is `findOrFail` on the resource model's query. A missing record is therefore `ModelNotFoundException` → 404, the same observable behavior as implicit binding. An app overrides `resolveRecord()` on its Resource for a custom key column or query.

Soft-deletes (`withTrashed` resolution) and scoped/child bindings are deferred and recorded: both are `resolveRecord()` overrides an app can write today, and framework sugar for them waits for a real consumer.

### R3: The mutation contract — app FormRequests, v5 hooks, Filament-faithful redirects

`routes()` registers default `store`, `update`, and `destroy` handlers (destroy elected in). Validation is owned by app-supplied FormRequest classes per ADR-0005; Filament has no FormRequest concept, so the supplying surface is our-extension naming in the `keepOpen()` precedent: `protected static ?string $storeRequest = null` and `protected static ?string $updateRequest = null` on the Resource, named for the routes they guard. `routes()` throws at registration when a mutation route would ship without its request class — fail-fast at boot, not at first submit.

The handlers resolve the request class through the container (`app(static::getStoreRequest())`), which runs authorization and validation and throws `ValidationException` on failure, taking Laravel's standard redirect-back-with-the-error-bag path: the full-page form re-renders with errors keyed by field name, the existing ADR-0005 contract, nothing modal-specific. Around the validated data run the v5-named hooks, as overridable statics on the Resource (Filament puts them on its per-resource generated page classes; we have one class, so they live there):

- store: `mutateFormDataBeforeCreate(array $data): array` → `handleRecordCreation(array $data): Model` (default `::create($data)`) → `Notification` "Created" → redirect.
- update: `mutateFormDataBeforeSave(array $data): array` → `handleRecordUpdate(Model $record, array $data): Model` (default `$record->update($data)`) → "Saved" → redirect.
- destroy: `$record->delete()` → "Deleted" → redirect to index.

Redirects are Filament-faithful with the View page removed from the chain (R6): create redirects to the new record's edit page, update to the index. The success notification flashes through the ADR-0007 channel. Titles are the v5 literals `Created`, `Saved`, `Deleted` as `oriel::` chrome keys.

### R4: `Form::fill(array $state)` — eager, compound-aware state mapping

The one new core mechanism. `fill()` walks the form's built component tree immediately (eager, elected over serialization-time injection to keep the ADR-0016 serialization spine untouched) and writes each matching value onto the field whose `name` equals the state key, through a new protected `Field::fillDefault(mixed $value)` that routes into the field's own `default` path so canonical minimisation still applies (an empty string on a text field, an empty array on a tags field, serialize as no `default` at all, and the renderer's `fieldDefault` registry seeds the empty shape, the ADR-0027 D1 rule).

The mapping is compound-aware per the ADR-0027 shapes and deliberately tolerant, because record state is looser than author-supplied defaults:

- Scalar fields (text, textarea, date) cast scalars and `Stringable`s to string; a `DateTimeInterface` fills a date picker as `Y-m-d`.
- Boolean fields cast to bool.
- Select and radio accept scalars as-is (their always-stored `default` semantics).
- Tags and checkbox-list accept lists; key-value accepts associative arrays.
- A `null` value is skipped entirely (the field keeps no default, the renderer seeds empty).
- A value whose shape does not fit the field is ignored, as is a state key matching no field. Ignored, stated, and tested — never a throw, because `attributesToArray()` legitimately carries ids, timestamps, and columns the form does not show.

`fill()` overrides a field's existing `default`, including a closure default: on an edit screen the record's state wins. A closure default on a field the state does not mention still evaluates at serialization, unchanged (ADR-0017; `default` closures get an empty named bag and are not record-aware, which is exactly why fill exists). The documented constraint of the eager design: call `fill()` after the form's schema is complete. The Edit page does this by construction, filling after `form()` returns.

Traversal needs access to children across instances, so `Component` gains protected internal accessors (children, slots, and a prop read) usable within the component hierarchy; nothing public widens.

The Edit page's fill state is `$record->attributesToArray()` (model casts applied) passed through the v5-named overridable `mutateFormDataBeforeFill(array $data): array` on the Resource. Date columns should carry a `date:Y-m-d` cast (or the fill-side `DateTimeInterface` formatting covers an accessor returning Carbon).

### R5: List-page defaults — record URL and Create action, Delete opt-in

Two defaults, both suppressible, zero wire delta:

- When the resource's `table()` never called `recordUrl()`, the List page sets it to the edit page (`fn (Model $record) => static::getUrl('edit', ['record' => $record])`). This is the v5 framework behavior with view removed from its view-over-edit precedence. The `recordUrl()` setter gains an internal was-called flag, so an author suppresses the default with an explicit `->recordUrl(null)`. The auto-URL applies to the Eloquent `query()` path; a resource table built on the array `records()` path sets its own.
- When the table declares no toolbar actions at all, the List page appends one Create action: `Action::make('New {label}')->url(getUrl('create'))` with the v5 `'New :label'` literal as chrome. Declaring any toolbar action suppresses it (`toolbarActions()` gains the same was-called flag). This is our sugar, honestly labelled: Filament's CreateAction is placed by its scaffolder, and we have no scaffolder.

The Delete row action ships as a documented opt-in one-liner (`Action::make('Delete')->action(getUrl-shaped destroy URL)->danger()->requiresConfirmation()`, the existing ADR-0012/0015 machinery), not auto-added: destructive-by-default rows are a surprise, and Filament's framework layer does not auto-add it either.

### R6: View page and infolist — deferred whole

The infolist is its own subsystem with its own entry vocabulary. Resources ship List/Create/Edit; View and infolist defer to a future ADR, and the parity rows say so plainly rather than shipping a throwaway non-infolist read-only page.

### R7: Labels, slug, and titles — full v5 derivations

`$model` is required; `getModel()` throws when a Resource forgets it. Derivations mirror v5: `getModelLabel()` is the lowercased headline of the model basename (`Project` → `project`), `getPluralModelLabel()` is `Str::plural` of that, `getSlug()` is the kebab-cased plural of the resource class basename with the `Resource` suffix stripped (`ProjectResource` → `projects`). Each is overridable via `protected static ?string $modelLabel / $pluralModelLabel / $slug`.

Page titles derive from the labels: List is the title-cased plural, Create is `Create {label}`, Edit is `Edit {label}` (verb + singular; we skip Filament's record-title-attribute lookup for now, recorded). The existing static `$title` override path on a subclassed page still wins. Submit labels are the v5 literals: `Create` on the create form, `Save changes` on the edit form, both overridable by the author calling `submitLabel()` in `form()` — the page only fills the default when the author has not.

### R8: The demo — a new Projects resource

The playground gains a `ProjectResource` (name `TextInput`, status `Select`, due date `DatePicker` with `captionLayout()`, description `Textarea`, tags `TagsInput`), the form dressed in a two-column `Grid` with `Section`s (the ADR-0028 tie-in), backed by a migration, factory, seeder, `Store`/`UpdateProjectRequest` classes, `ProjectResource::routes('oriel-projects')` in `routes/web.php`, and a "Projects" nav item. Elected over migrating `/oriel-users`, which carries the bulk-action, select-all-matching, and column-manager browser suites — rewiring it through a Resource risks a large regression surface for no new coverage, and its modal-edit flow does not match this session's full-page Edit contract. The users migration is parked as a future session.

## Shape

New core surface (namespace `Oriel\Oriel\Resources`):

- `Resource` (abstract): `$model` (required), `$slug`, `$modelLabel`, `$pluralModelLabel`, `$storeRequest`, `$updateRequest`; abstract `form(Form $form): Form` and `table(Table $table): Table`; `routes()`, `getUrl()`, `getPages()`, `resolveRecord()`, the label/slug getters, and the mutation/fill hooks.
- `Pages\ListRecords`, `Pages\CreateRecord`, `Pages\EditRecord`: generic invokable pages extending `Page`, resolving their resource from the route default; `CreateRecord::store()` and `EditRecord::update()`/`destroy()` are the mutation handlers; `getRedirectUrl()` on the mutating pages holds the R3 defaults and is the override point for an app that subclasses a page and repoints `getPages()`.
- `Form::fill(array $state)` and the protected `Field::fillDefault(mixed $value)` family.
- Chrome keys under `oriel::resources.*` for the verified v5 literals.

The abstract signatures take a pre-configured builder (`form(Form $form)` receives the Form with its action, method, and submit-label default already applied; `table(Table $table)` receives `Table::make($slug)`), which is what lets one authored method serve both Create and Edit.

## Deferred

View page and infolist (R6, own ADR). RelationManagers (needs a nested-table node). Panels, navigation, global search (upstream of a Resource registry, now unblocked). Soft-delete and scoped record resolution (a documented `resolveRecord()` override today). Authorization sugar (standard Laravel middleware and policies on the app's route group, per the parity report's reading of v5 policy auto-detection). Record-title-attribute page titles. Per-page generated classes and any scaffolding command.

## Amendment (2026-07-24): index-only resources, the shared-table accessor, and the users migration

The parked users migration ran, stressing the Resource surface against a page whose editing is entirely modal (ADR-0018) and whose bulk endpoints share its table (ADR-0022). Three verdicts, checkpoint-elected:

**M1 — modal editing is an index-only resource, not new mutation API.** `getPages()` may omit `create` and `edit` (verified as Filament v5's idiom: a "simple" resource drops pages by omitting `getPages()` entries, and its actions modal instead of navigating). `routes()` registers only the routes whose page is present (`store` rides `create`; `update`/`destroy` ride `edit`), and the fail-fast FormRequest guard is scoped to the mutation routes actually bound, so an index-only resource requires neither `$storeRequest` nor `$updateRequest`. `index` stays required. The rejected alternatives: a `back()`-style redirect override on the Resource mutation handlers (new API with no proven demand, since the app's own routes already serve modal flows), and full-page Create/Edit for users (loses the modal, bulk-form, and keepOpen demos). Two latent defects fell out and are fixed with unit coverage: `ListRecords` built its create-action default eagerly through `getUrl('create')` (throwing for a suppressed page before the was-called deferral could apply), and its auto-edit `recordUrl` closure would throw per row at serialization for an edit-less resource; both now gate on the new `hasPage()`. `getUrl()` validates against the declared pages, so a suppressed page fails with the known-pages message rather than a `RouteNotFoundException`.

**M2 — the list defaults defer to explicit declarations, verified.** An explicit `recordUrl()` (users points rows at its non-resource show route) suppresses the auto-edit link, and any `toolbarActions()` call suppresses the auto-Create action, through the existing was-called flags; covered by a unit test driving the full ListRecords render.

**M3 — `getTable()` is THE shared-table accessor.** `Resource::getTable(): Table` returns `static::table(Table::make(static::getSlug()))`; bulk endpoints resolve select-all-matching through `YourResource::getTable()->filteredQuery($request)` and `ListRecords` renders through the same accessor, collapsing ADR-0022's app-owned factory convention into the resource for resource-backed tables (a thin app factory remains the pattern for tables without a resource).

The users demo (`UserResource`, index-only, `App\Resources\Pages\ListUsers` reshaping `content()` to keep the demo chrome) replaced `App\Tables\UsersTable` and `App\Pages\OrielUsersPage`; every modal, bulk, select-all, and column-manager behavior survived the migration with route-name targeting fixes only (`oriel-users` → `users.index`). An index-only resource still implements the abstract `form()`, returning the builder untouched; its real forms are the modal schemas on the table's actions. Documented as "Resources with modal editing" in `16-resources.md`.

## Amendment 2026-09-24: R5's toolbar Create is elected away (ADR-0100 D1)

The position-8 sitting elected that `ListRecords`' Create action moves from the table toolbar to the page header ("Moves to the header"), against the recommendation that it stay, which is v5's generated-page placement rather than v5's base class. BREAKING against R5 when the filed header-hooks build lands: the ListRecords demos and any fixture carrying the toolbar Create move with it.

## Amendment 2026-09-24 (later the same day): R5's toolbar Create moved, built (ADR-0100 D1 executed)

The entry above filed the move; this records it built. `ListRecords::getHeaderActions()` returns the `New {label}` Create action when the resource declares a create page, and the page's header row draws it beside the heading (`src/Resources/Pages/InteractsWithHeader.php`). The table toolbar no longer receives it, and R5's second rule, that declaring any toolbar action suppresses the Create action, is gone with it: the header and the toolbar are independent, which is v5's generated list page, where `getHeaderActions()` returns `CreateAction` whatever the table declares (`panels/src/Commands/FileGenerators/Resources/Pages/ResourceListRecordsPageClassGenerator.php:71-74`, v5.8.4). An author replaces or removes the action by overriding `getHeaderActions()`.

What moved, counted before the first edit and matching what shipped: one core assertion (`tests/ResourceTest.php`, the list page test, now reading the header), one playground assertion (`tests/Feature/OrielProjectsTest.php`, toolbar five entries to four), and one demo restatement (`ProjectResource` restated `New project` in its toolbar to survive the old suppression rule, and would now have shown it twice). No fixture carried the toolbar Create. `Table::defaultToolbarActions()` and its was-called flag lost their only caller and were deleted, with the one test line that called the method directly; the method was undocumented, and its sibling `defaultRecordUrl()` is unchanged because the auto record URL is still R5's.

## Amended by ADR-0145 (2026-10-19)

A resource's table defaults its source to the model query, `Resource::form()` is no longer abstract, `requestForm()` runs `authorForm()`, and `rowRouteUrl()` with the delete, restore and force delete presets replaces the `__KEY__` replacement.

## Amended by ADR-0154 (2026-11-25)

"Panels, navigation" under Deferred (`docs/adr/0029-resources.md:102`) is decided: navigation ships as data the renderer's `OrielShell` draws, fed by the resource registry global search already reads, each resource gated by `viewAny`; panels stay rejected. The four resource pages also derive v5's breadcrumb trail (resource, record, page crumb, with the nested parent chain first). The decision text above stays as written.

## Amendment (2026-11-25): R3's redirects follow v5 (ADR-0155)

The maintainer decided that both redirects match Filament v5, read at the v5.9.0 vendor copy. After create, v5 tries the view page when the resource has one and `canView()` allows the record, else the edit page when it has one and `canEdit()` allows it, else the list (`Resources/Pages/CreateRecord.php:331-355`, called from `create()` at `:170-172`). After a save, v5 stays on the edit page when the page's own `authorizeAccess()` still passes, by returning no url so `save()` does not redirect, else the view page when the resource has one and `canView()` allows the record, else the list (`Resources/Pages/EditRecord.php:390-415`, called from `save()` at `:201-203`). Both first honour a panel wide default page (`Filament::getResourceCreatePageRedirect()` and `getResourceEditPageRedirect()`); Oriel has no panel, so that arm is not built.

`CreateRecord::getRedirectUrl()` now returns `Resource::getRecordPageUrl($record)`, else the list, and `EditRecord::getRedirectUrl()` returns the edit page while `canWrite('update', $record)` allows the saved record, else the same helper, else the list. A redirect still never points at a page the reader may not open. Oriel answers every write with a redirect, so staying on the edit page is a redirect to it; the "Saved" notification flashes as before, which matches v5's saved notification. `EditRecord::getRedirectUrl()` takes the saved record, `getRedirectUrl(string $resource, Model $record): string`, as the create page's does. This is breaking for an application that relied on the old targets or overrode the edit page's one argument method. The R3 text above stays as written.

## Amendment (2026-11-28): the page hooks under v5's names

v5 puts the form lifecycle on the pages (`filament/src/Resources/Pages/CreateRecord.php` `create()` and `fillForm()`, `EditRecord.php` `save()` and `fillFormWithDataAndCallHooks()`), with hooks called by name through `Filament\Support\Concerns\CanCallHooks::callHook()` and `halt()` from `Filament\Pages\BasePage`. Oriel had the mutators and handlers as static methods on the Resource and no lifecycle hooks. Now `CreateRecord` and `EditRecord` use a `CanCallHooks` trait (`callHook()`, `halt(bool $shouldRollbackDatabaseTransaction = false)`) and run v5's order. Create: beforeValidate, the FormRequest and the relationship claim check, afterValidate, `mutateFormDataBeforeCreate()`, beforeCreate, `handleRecordCreation()`, the relationship saves, afterCreate, then `getCreatedNotification()` (v5's: none for a blank `getCreatedNotificationTitle()`). Edit: beforeValidate, validation, afterValidate, beforeSave, `mutateFormDataBeforeSave()`, `handleRecordUpdate()`, relationship saves, afterSave, `getSavedNotification()`. Drawing: beforeFill, `mutateFormDataBeforeFill()` (edit), afterFill. The page methods default to the Resource's statics, which stay, so an existing resource is unchanged. The transaction and halt handling are the action lifecycle's (`ActionLifecycle::run()`, ADR-0166): a halt commits what ran unless it rolls back, flashes `oriel.halted`, sends no notification and redirects back, where the page form keeps what the reader typed (Inertia's POST preserves state). The transaction now also wraps the FormRequest and the claim check, as v5's wraps `getState()`. Not built: the view page's fill hooks, because Oriel's view page draws its infolist from the record rather than filling a disabled form; `getRedirectUrl()` keeps Oriel's `(string $resource, Model $record)` signature. Tests: core `tests/ResourcePageHooksTest.php` (both orders, the fill order, a blank title, a validation failure stopping after beforeValidate, halt before and after the write with and without rollback, halt on a save).

## Amendment (2026-11-29): the created record on the Create page

v5's `CreateRecord` keeps the created record in `public ?Model $record` (`filament/src/Resources/Pages/CreateRecord.php:38,119`), which the demo's `CreateOrder::afterCreate()` reads to send its notification. Oriel's page held it in a local variable, so an `afterCreate()` hook could not reach the record it follows. The page now sets `$this->record` from `handleRecordCreation()` and the hooks after it read it, as in v5. Additive.

## Amendment (2026-11-29): the fill hooks run on the page's visit alone

v5 calls `beforeFill`, `mutateFormDataBeforeFill()` and `afterFill` from `fillForm()`, which only `mount()` calls (`filament/src/Resources/Pages/EditRecord.php` `mount()` and `fillFormWithDataAndCallHooks()`, `CreateRecord.php` `mount()` and `fillForm()`); a later Livewire request reuses the component's state and fills nothing. Oriel rebuilt the page's content on a form's re-evaluation and on a modal's scope request, and ran the three each time (the edit page counted three hook calls per request kind). Now `Page::isPageVisit()` is true on the page's own GET (a visit, or a partial reload of it) and false on the reactive POST and the endpoints. The create and edit pages run their fill hooks only on a visit; elsewhere the edit page fills the record's own attributes and the posted state then applies. `halt()` in a fill hook stops the rest of the fill and the page still draws (a halt in beforeFill leaves the form unfilled, one in afterFill after it), where v5 lets the Halt escape `mount()` as an error page; Oriel declines to answer a halt with a 500. The resource's options route never built the page, so a search ran no hook before or after. An accidental difference aligned: a mutator or hook that relied on running during a re-evaluation no longer does (BREAKING). Tests: core `tests/ResourcePageHooksTest.php` (counts per request kind, halt in either fill hook on both pages).

Recorded divergences, confirmed by the maintainer on 2026-11-30 ("Keep both"). First, the fill hooks also run on the redraw after a failed save and on an envelope partial reload. Both are real GET visits that fill the form from the record, so the fill mutator must run for the drawn form to match what a first visit draws; v5 has neither request (its failed save keeps the Livewire component's state, and it has no partial reload), so it never fills again. Second, a `halt()` in a fill hook draws the page, the fill stopped where the halt was raised, instead of v5's error page, since Oriel declines to answer a halt with a 500.

## Amendment (2026-11-29): the Edit page saves its relationships where v5 does, BREAKING

v5's `EditRecord::save()` passes an `afterValidate` closure to `getState()` (`filament/src/Resources/Pages/EditRecord.php`), and `getState()` (`schemas/src/Concerns/HasState.php`) runs that closure (`afterValidate`, then `beforeSave`) and then `saveRelationships()`, all before `mutateFormDataBeforeSave()` and `handleRecordUpdate()`. Oriel saved the relationships after the update. No decision chose that order, so it is aligned: the Edit page now saves its relationships after `beforeSave()` and before the mutator and the update, so the update and `afterSave()` see them saved; the Create page keeps v5's after-create order. BREAKING for a `mutateFormDataBeforeSave()` or `handleRecordUpdate()` that relied on running before the relationships were written. A claim a hook moves out of the relation is still refused when the hook runs before the save (`beforeSave()`, and the validation hooks). Tests: `tests/EditRecordRelationshipOrderTest.php`; `tests/ApiReviewFormsTest.php` moves its claim moving hook from the mutator to `beforeSave()`.

## Amendment (2026-11-30): ManageRecords and the list page's CreateAction

v5's simple resource is a list page doing everything in modals: `Resources/Pages/ManageRecords.php` is a `ListRecords` whose `hasResourceBreadcrumbs()` answers false, and the defaults come from the resource page: `Page::getDefaultActionModel()` (the resource's model), `getDefaultActionUrl()` (`Resources/Pages/Page.php:406-438`: a `CreateAction` opens the create page, an `EditAction` or `ViewAction` its record page, where the resource declares one and the action's model is the resource's), `ListRecords::getDefaultActionSchemaResolver()` (`ListRecords.php:91-98`: Create and Edit draw `form()`, View `infolist()`), and `getDefaultActionAuthorizationResponse()` (`:354-380`, `create` for `CreateAction`). Oriel builds the same: `Oriel\Oriel\Resources\Pages\ManageRecords` extends `ListRecords` with only its own `$breadcrumb`; `ListRecords` walks its header actions and its table's actions and gives a `CreateAction` the resource's model, the create page's url where there is one (dropping the preset's modal and its create another submit), else the resource's `form()`; an `EditAction` with no edit page and no modal of its own draws `form()`, a `ViewAction` with no view page draws `infolist()` when it has entries. They run on the page's call route (ADR-0170) and are asked the resource's abilities as every resource preset is. `CreateAction`'s own closure is now a preset default (`defaultAction()`), so a `url()` replaces it, as v5's url takes the click. Divergences: v5's list page draws no create action by default and Oriel's keeps its "New {label}" link to a declared create page; v5's View falls back to `form()` disabled when the resource has no infolist, Oriel's ViewAction draws nothing then. Tests: `tests/ManageRecordsTest.php` (4), red before the change (no such class).

## Amendment (2026-12-02, round 25): a record page's header presets link to the sibling page

v5's `getDefaultActionUrl()` (`Resources/Pages/Page.php:406-434`) gives an `EditAction` on any page but the edit page the edit page's url and a `ViewAction` on any page but the view page its view page's, for the record the action holds. Oriel applied that to a list's row actions only, so an edit page header could not write `ViewAction::make()` and a view page header hand built its Edit link. `Page::getDefaultActionUrl()` (v5's name) answers null by default; a resource page answers the sibling page's url for a bare `EditAction` or `ViewAction` in its header, one with no url, modal, closure or route of its own, holding a record of the resource's model, where the resource declares that page. The page's default authorization still asks `update` or `view` of the page's record, so a refused reader draws no link. Additive. Falsifier: `tests/RecordPageDefaultActionUrlTest.php`.

## Amendment (2026-12-02, round 26): the same default inside a header ActionGroup

Round 25 gave the default url to a lone header action only. A header `EditAction` or `ViewAction` inside an `ActionGroup`, at any depth, gets the same default through `ActionGroup::eachAction()`, with the same conditions. Falsifier: `tests/RecordPageDefaultActionUrlTest.php`.
