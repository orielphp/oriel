# ADR-0146: API review, round two

Status: accepted. The second round of the 2026-10-19 public PHP API review is built: all eighteen decisions, D9 to D26, elected on 2026-10-20 as option A with two exceptions. D16 (a notification's title becomes nullable) and D20 (`sortable(array)` follows v5's reversed order) took option B, against the recommendation. Round three of the checkpoint (D27 to D42) stays open and is not part of this record.

## Terms used in this record

- **The checkpoint**: `docs/api-review.md`, the review's output. Section 2 holds the decisions in three rounds; this record covers round two.
- **Option A and option B**: the labelled options a decision offered. Each section says which was elected, and the two B verdicts are called out below because they went against the recommendation.
- **A closure widening**: a setter that took a scalar now takes `T|Closure`, resolved once at serialization (ADR-0145).
- **A composing request**: a FormRequest built from a page's schema, whose rules the schema derives (ADR-0073).
- **Inert configuration**: a call that changes nothing (ADR-0145 D4).
- **A deviation**: a place where a builder's report says the code differs from the checkpoint's wording. Each is listed under the entry it belongs to.
- **An open consequence**: a limit a built decision leaves, recorded here so a later session does not rediscover it.

## Context

Round one, ADR-0145, built the eight decisions later entries inherit: the closure sweep, v5's parameter names, `reorderable()` positions, inert configuration refused, refusals whose ground was gone, default flips, derived rules under composition and record conditions in a page header. Round two holds eighteen questions that inherit those verdicts and do not depend on each other. The maintainer elected them on 2026-10-20, option A for sixteen and option B for D16 and D20.

Five builders worked in parallel by area. Every entry was re-verified in the code before it was built, and none was skipped. Where the checkpoint's wording turned out to be wrong or too narrow, the builder reported the difference and the section below records it. The checkpoint's evidence lines also cited decision records whose claims about v5 or about the code have moved, so each record named here is amended in place with a dated note ("Amended by ADR-0146"), as the doctrine on decaying research requires, and ADR-0145 carries a correction note.

## The two B verdicts

- **D16, a notification with no title.** The maintainer chose v5's shape over the recommended refusal. A title is nullable, a body only notification is allowed, and an unset title is omitted from the toast and from the stored payload. The renderer draws an untitled toast's body in the title line with no empty line above it. A reader of stored rows must allow for `title` being absent. See D16.
- **D20, `sortable(array)`.** The maintainer chose v5's reversed order over the recommended written order. The array is applied in reverse relative to `ORDER BY`, so the primary attribute is written last, and ADR-0045's line that the reversal was a v5 defect not to be mirrored is superseded. The divergence kept is the scoping of an entry on a relationship column. See D20.

## Decisions

### D9. Global search asks the `viewAny` policy

Elected A, breaking for readers a policy refuses. `canGloballySearch()` now also requires `PolicyCheck::allows('viewAny', static::getModel())`, last in the chain, as v5's `canAccess()` does. With no policy, or a policy with no `viewAny` method, it asks only a refusing `Gate::before()`, the same as the write routes. This is the wiring ADR-0052:71 reserved for once a policy layer landed (ADR-0124 landed it). The stale "Oriel has no policy layer" comment on `getGlobalSearchResultUrl()` is fixed. The playground declares no `viewAny` policy, so its output is unchanged.

Migration: a resource whose model policy declares `viewAny` drops out of global search for every reader that ability refuses. To keep the old behaviour, override `canGloballySearch()` without the policy clause, or let `viewAny` allow. Amends ADR-0052 and ADR-0124 by note.

### D10. Reserved wire names at `make()`

Elected A: the row keys are refused on columns and `_oriel_*` on fields. Breaking only for apps that were already broken.

- **Columns (built).** `Table::RESERVED_ROW_KEYS` is the single source: `_key`, `_url`, `_selectable`, `_class`, `_hiddenActions` and `_label`, read off the row serializers and the renderer. `Column::__construct()` refuses a key in the list with an `InvalidArgumentException`, so every column type's `make()` is covered once; layout columns carry no data key and are unaffected. The message names the six keys and points at `label()`. A column keyed by one of them already overwrote the row's own value, because the serializers write `$row[$column->key]` after `_key` and the later steps write the rest. Deviation: the checkpoint cited `Table.php:1321`, and the row code sits at about `:1359` and `:2090`. The reserved names table in the wire protocol page already listed all six, and its count of 40 is unchanged and checked by `tests/ProtocolReservedNamesTest.php`.
- **Fields (built).** The guard is in `Field::name()`, which `make()` and every rename pass through. A name that starts with `_oriel_` throws `InvalidArgumentException` (so `_oriel_item.detail` is refused too), because its value would be read as one of Oriel's request keys. The check is the regex `/^_oriel_/` rather than a literal, so `ProtocolReservedNamesTest`'s scan of underscore literals does not take it for a new reserved name. Positive controls: `oriel_reactive`, `_orielish` and `meta._oriel_x` are accepted.

Migration: a field whose name starts with `_oriel_` now throws at `make()`; rename it. A column keyed `_key`, `_url`, `_selectable`, `_class`, `_hiddenActions` or `_label` now throws at `make()`. Rename the data key (a model attribute, or the key in the `records()` array) and set the header text with `label()`. Both were already broken: the value was read as a request key, or overwrote the row's own value. The wire protocol page says so in one sentence. Amends nothing earlier; the checkpoint names no record.

### D11. A required action key derives from a literal label

Elected A. Wherever a key is required and none was set, the key is `Str::slug(label)` when the label is a literal string, stamped on the component so the node carries it. A Closure label or no label derives nothing and is refused as before. Collisions still throw through the existing uniqueness checks, a derived key colliding with an explicit one included. Three sites: row actions and groups that vary by record (`HasRecordActions::assertRecordVisibilityIsAddressable()`), `requireReactiveScopeKey()` and `requireParentScopeKey()`, through a new `deriveKey()` on `CanReevaluateModal` and on `ActionGroup`. The refusal messages keep their old prefixes, and the row one now ends "Give the action a key() or a literal label to derive one from."

The checkpoint's risk holds: a translated label yields a key per locale. Not breaking for a running app, since an unkeyed action with a literal label used to be refused. Existing tests whose unkeyed literal label fixtures asserted the old refusal were edited with the coordinator's permission, each fixture now carrying a Closure label with the asserted substrings unchanged (`TableRowActionsTest`, `SoftDeleteTest`, `RowRecordVisibilityMountTest`, `MountedActionScopeTest`, `MountedActionTest`, `ActionModalReactiveTest`, `RecordInjectionTest`, `RowModalContentRecordTest`, `RowGroupMemberMountTest`). Amends ADR-0080 D1a, which said a varying row action "must carry a key".

### D12. `validateSave()` returns validated values

Elected A, breaking. When the request is a `FormRequest`, `validateSave()` intersects the scoped state path by path with `$request->validated()` and hands back the validated values, so a field the request has no rule for is no longer written, where it used to be written raw ("an unvalidated field is force filled today", the checkpoint's ground). A row path already dropped as unwritable stays dropped, which matters for a hand written request that rules a hidden row field. A plain `Request` keeps today's raw behaviour, as the proposal said ("when `$request` is a FormRequest"). A composing request rules every field already, and now also gets its casts (a `seat_limit` rule `integer` returns an int) and its `ownRules()` excludes.

Migration: add a rule for each field the save should write (`sometimes` or `nullable` at least), or the field stops being saved. Amends ADR-0068 (lines 42 and 62).

### D13. A composing request refuses its own `attributes()` and `messages()`

Elected A, breaking. The reflection guard that already refused a composing request's own `rules()` now loops over `rules()`, `attributes()` and `messages()`. The message names the method and the fix: `X declares its own attributes(), which bypasses the composed schema attributes silently. Put the request's own attributes in ownAttributes() instead.` No composing request in the package, its tests, the docs or the playground declared either. A positive control composes `ownAttributes()` and `ownMessages()` into a 422 message.

Migration: a composing request that declares `attributes()` or `messages()` now throws a `LogicException`. Rename them to the protected `ownAttributes()` and `ownMessages()`. Amends ADR-0073 D6 (line 131).

### D14. The form modal Cancel

Elected A: v5's worded Cancel in every form modal, removable. `OrielModal` draws it last in the footer, after the extra footer actions (v5's submit, extras, cancel order). It is `type="button"` and goes through the same guarded close as the X, so it does nothing while a submit is on the wire. `modalCancelActionLabel()` renames it and `modalCancelAction(false)` removes it; both already rode the wire and only reached a confirmation before.

- **The default word rides the shared host chrome bag** (`oriel.modals.cancel`, a new lang key `oriel::modals.cancel`, "Cancel"), so no action node and no fixture changed. `OrielModalHost` falls back to "Cancel". The key is added to the `modals` share in `OrielServiceProvider`.
- **Not drawn**: around a wizard, which keeps its own opt in first step cancel (ADR-0087 D2), and in a formless content modal. v5 draws a Cancel in the second case too; the entry is scoped to form modals.
- **Renderer**: `OrielModal.vue` (the button and an optional `cancel` in the chrome prop) and `OrielModalHost.vue`, with `modal-cancel.test.ts` (the host word, last after the extras, closing without submitting; the author label wins; none under `cancelAction: false` or around a wizard, beside the default as the positive control).

Migration: visible only. Every non wizard form modal gains a Cancel button, and `modalCancelAction(false)` removes it. A browser test that counts footer buttons or tabs through a modal may need updating. Amends ADR-0087 (D2, line 33).

### D15. `downloads()` on a toast

Elected A. On a toast, each download becomes a link action after the author's own, the same shape as the synchronous export toast: `Action::make(label)->url(url)->openUrlInNewTab()`. The toast payload no longer carries a `downloads` key. Actions plus downloads beyond `MAX_ACTIONS` (2) are refused with an `InvalidArgumentException` naming both counts. The database payload is unchanged: downloads are stored as data with no limit, and actions are still refused there. `toArray()` was split from a private `basePayload()` so the stored form builds from the base plus downloads.

Migration: a toast whose actions plus downloads exceed two now throws at `send()`. Before, the downloads were dropped silently.

### D16. A notification with no title (option B)

Elected B, against the recommendation (A was to refuse an untitled notification at `send()` and `sendToDatabase()`, as the docs required): the title becomes nullable, as in v5, and a body only notification is allowed. `title(?string)` defaults to null, and the wire omits `title` when unset, which is canonical minimisation (before, `''` was always sent). The stored payload omits it too. This supersedes the line in ADR-0007 and the notifications page that `title` is required, and the always present `id` and `title` of the wire shape.

- **Renderer.** `OrielToaster` takes `title?: string`. vue-sonner always renders its title line, so a toast with no title puts its body in that line and draws no description, and with actions the actions component draws no second body (a follow up on 2026-10-20: the first cut left an empty title line above the body). `inlineBag.ts` types `InlineNotification.title` as optional. `toaster.test.ts` pins an untitled toast beside a titled control.
- **Tests.** An untitled toast and stored payload, a titled one as the control, and `title(null)` clearing it.

Migration: the toast and the stored payload carry no `title` key when none is set. A reader of stored rows (`data->title`) must allow for it being absent; the docs' show page example reads `data['title'] ?? null`.

### D17. The render time Precognition middleware check

Elected A. Free win 15 stays and is the only check at request time. A page now also checks at render, so a form that gates a wizard, a `steps()` action or a `live()` form with no `HandlePrecognitiveRequests` on its route is found before a reader meets it.

- **What is walked.** The serialized envelope and each region's nodes, through children, slots and props (an action in a table's toolbar sits in props). A gating wizard (a `wizard` node without `skippable`) or a field with `live: true` takes the url and method of the nearest form or action that posts it. A table resets the inherited poster, because its filters do not validate.
- **What is checked.** For each distinct method and url, the page matches the route without binding (fallback routes last, as `RouteCollection::match` orders them) and looks for `HandlePrecognitiveRequests`, or a subclass, in three places: the route's resolved middleware (`Router::gatherRouteMiddleware()`, so aliases, groups and controller middleware count), the kernel's global stack, or the route's excluded middleware. When none holds, the page throws a `LogicException` naming the wizard, action or field, the method and url, and the fix: `->middleware(HandlePrecognitiveRequests::class)`, or `->withoutMiddleware(HandlePrecognitiveRequests::class)` when the controller answers Precognition itself. The same matcher now serves `assertReactiveEndpointIsRouted()`.
- **Decisions the checkpoint left open, settled here.** The marker for a self answering route is an explicit `withoutMiddleware(HandlePrecognitiveRequests::class)`, which is what every Oriel route that answers Precognition already does, so no hook into Resource or RelationManager was needed. Exempt: a GET poster (a GET cannot write), a url on another host, a url no route answers (a different failure), a skippable wizard, and a wizard or live field outside any form or action. A relative url resolves against the current request's host. The HTTP kernel is resolved before the router's middleware is gathered, because building the kernel is what gives the router its aliases (it matters outside a kernel dispatch, for example in `invokePage()` tests).
- **Prop shape.** The Inertia `envelope` prop closure returns `$envelope->toArray()` instead of the Envelope object, so the tree is serialized once and walked. The wire is identical, because Inertia called `toArray()` anyway.
- **Where it does not run**, as for the precedent: `Page::envelope()` called directly, the `actionScope` and `formScope` partials, and an envelope built by hand outside a Page.
- **Tests.** Five refusals (a gating wizard in a form, a `steps()` action, a `steps()` action in a table's toolbar, a live field on a PUT form, a live form inside a region), each beside a render that passes with the middleware supplied five ways (on the route, the `precognitive` alias, a group, the global stack, an exclusion), and the four exemptions. Mutation checks: dropping an exemption or a branch turns exactly the matching test red, and without the exclusion branch `ResourceReactiveRouteTest` goes red too, since real resource pages depend on that marker.

Migration (refuses at render): a Page with a `live()` field, a non skippable wizard or a `steps()` action whose form or action submits to one of your routes without `HandlePrecognitiveRequests` now throws when it renders. Add the middleware to the route (the alias, a group or the global stack also count), or `withoutMiddleware()` when the controller answers Precognition itself. The playground needs this too: seven of its routes that receive live or wizard Precognition lack the middleware and their pages refuse to render until each gets it (`oriel-reactive/estimate`, `oriel-reactive/refund/{order}`, `oriel-reactive/assign`, `oriel-form-deferral`, `oriel-deferred`, `oriel-defer-loading`, `oriel-row-groups/{project}/note`). Each is a real instance of the hazard: the estimate route sends a notification on every blur. Amends ADR-0041, ADR-0048 and ADR-0106 by note, and leaves ADR-0145 free win 15 as it is.

### D18. `Form::fill()` and `model()` before `schema()`

Elected A, additive. `fill()` on a form with no children holds the state, and later calls merge over it. A new `Form::schema()` override replays the held fill and re-applies `model()` through `resolveSelectsUsing()`. So the record beats a default, two fills merge, an unfilled default survives, and a model set first resolves its preload options, with the no model refusal as the positive control. The "needs model context" message no longer says "after the schema is complete". No migration. Amends ADR-0031:76.

### D19. `Text::badge()`

Elected A. `Text::make('Pending')->badge()->color('warning')->icon('circle-alert')` serializes as the existing `Badge > Text` node, so there is no wire change and no renderer change: the node equals what `Badge::make()->color('warning')->schema([Text::make('Pending')->icon('circle-alert')])` already emitted.

- **Where each prop lands.** `color()` and the placement props (`grow()`, `columnOrder()`, `columnSpan()`, `key()`) go on the badge, which is the node the parent sees, and so does `visible()` and `hidden()`. The label tuners stay on the inner text: content, weight, size, fontFamily, icon, iconPosition, iconSize, tooltip, copyable and copyMessage.
- **Mechanism.** `badge(bool|Closure $condition = true)` is read by `type()` and `resolveProps()`. `resolveProps()` rebuilds the text's one child from the resolved props on every serialization, so a flag that resolves differently on the next serialization leaves nothing behind (tested by flipping it twice). The inner text is built without `configure()`, so a global `Text::configureUsing()` does not run on the label. A text holding nothing to draw emits a childless badge, as `Badge::make()` does. A closure that asks for a `$record` nobody holds stays refused (`TypeError`).
- **Deliberate divergence, kept by the maintainer on 2026-10-20: the badge defaults to `primary`.** v5's `Text` carries `defaultColor('gray')`, so its badge is gray unless colored. Oriel's badge is sugar over the existing node and `Badge`, and `TextColumn::badge()` in the renderer, default `primary`, so `Text::badge()` does too. `color('gray')` gives v5's look.
- **Two smaller departures.** `weight()` and `fontFamily()` apply to the label inside the badge, where v5's badge branch ignores both. `copyable()` is a button inside the badge, where v5 makes the badge itself the button.

No migration: nothing existing changes. `Text::resolveProps()` now resets the text's own children on each serialization, so a `->schema()` call on a plain Text (which the renderer ignores) no longer reaches the wire. Amends nothing earlier.

### D20. `sortable(array)` follows v5, reversal included (option B)

Elected B, against the recommendation: the array is applied in v5's reversed order relative to `ORDER BY`, not in the order written. This supersedes ADR-0045, which called the reversal "a v5 defect and not mirrored" and recorded the list as unbuilt.

Re-verified against v5.9.0 (`tables/src/Columns/Concerns/CanBeSortable.php`, `InteractsWithTableQuery.php:136-162`): `sortable(bool|array|Closure $condition = true, ?Closure $query = null)` stores the array, and its one reader, `applySort()`, iterates `array_reverse(...)`, applies the clicked direction to every entry and lets `$query` replace the whole thing. The checkpoint's premise needed one correction: Oriel had no `sortable(array)` at all (a `TypeError`), so this adds the array form rather than changing one.

- **Built.** `Column::sortable(bool|array|Closure $condition = true, ?Closure $sortUsing = null)`. A list is held in written order in a new `protected(set)` `$sortColumns`, and `CanSortRecords::columnSortExpressions()` returns it reversed at the clicked direction, so `sortable(['grouping', 'name'])` emits `ORDER BY name, grouping, id` (pinned against the SQL, with the written order as the control). The list applies on a click and on a `defaultSort()` that names the column, as in v5. The wire is unchanged: `sortable: true` only, asserted equal to a plain `sortable()`. `sortUsing` still wins where declared.
- **Every reader of the single expression now reads the list**: `resolveOrder()`, `resolveThroughColumn()` and the cursor guard `firstOrderACursorCannotCarry()` (a relation path entry on a cursor table is refused by name, a plain list is carried). `assertPathColumnsAreQueryable()` checks each entry, so a bad path fails on the first request, and `HasQuery::firstQueryShapedDeclaration()` refuses a list on a `records(Closure)` table, the sibling of the `sortUsing` refusal.
- **Choices the checkpoint did not spell out**, each following the inert configuration rule (D4) where v5 is silent. A list beside `sortUsing:` throws (v5 lets `query:` win and the list is dead). An empty list, an empty entry and a repeated attribute throw (v5: a dead sort, a no op and a dead clause). Entries are attribute names or dot paths from the table's model, as `searchable(array)` targets are.
- **Divergence kept.** On a relationship column v5 resolves entries against the related model (`RelationshipOrderer::buildSubquery()`); here a relationship column lists `owner.first_name`, not `first_name`. Order and direction match v5 exactly, the scoping of an entry does not.
- **A dedupe fix inside `resolveOrder()`.** Declared and clicked members are now matched by the column key, not by the primary column of the resolved expression. A `sortUsing` expression naming another attribute than its key used to leave the declared member repeated (`ORDER BY grouping, grouping`), and with a list that mismatch would have been the normal case. One redundant clause fewer, no row order changes, pinned by a test.
- **The Closure half of D1's exclusion is closed here.** ADR-0145 D1 left `Column::sortable()` unwidened because "v5 reads a Closure in that first position as the sort query". That is false in v5.9.0: the Closure is the boolean condition (`isSortable()` evaluates it) and the query is the second parameter. So `sortable(Closure)` is built: the flag became a virtual property over a private `bool|Closure`, the `isToggleable` pattern, so every reader (the sort whitelist, `toArray()`, the path check, the cursor guard, the layout sort control gate) resolves the condition through `evaluate()` with no record, once per read. A closure asking `$record` is refused as the other column setters refuse it. `sortable(closure, sortUsing: ...)` is allowed, since the condition is unknown at the call, and `sortable(false, sortUsing:)` and `sortable([...], sortUsing:)` still throw.

Migration: none breaks, since `sortable(array)` did not exist. Code ported from v5 keeps v5's order, which means writing the primary attribute last: `sortable(['first_name', 'last_name'])` orders by `last_name`, then `first_name`. Do not combine a list with `sortUsing:`. The public `$sortable` property is now read only and virtual (it was already `protected(set)`). Amends ADR-0045 (lines 24 and 122) and corrects ADR-0145 D1.

### D21. The `configureUsing()` registry is scoped to the container

Elected A, shaped as v5's `ComponentManager` is (re-verified against v5.9.0, `support/src/SupportServiceProvider.php` and `Components/ComponentManager.php`): a singleton until the scoped binding has been resolved, and a clone of it per lifecycle after.

- **Built.** `ComponentConfiguration` keeps its static `register()`, `for()` and `flush()` API, so `Configurable` needed no change; each call goes through a private `current()`, which is the scoped clone once it has been resolved and `singletonIf(self::class)` before. `OrielServiceProvider::packageRegistered()` binds `scoped(SCOPED, fn ($app) => clone $app->make(ComponentConfiguration::class))` and resolves it in `booted()`. A registration in a service provider's `boot()` lands on the singleton before boot, so it keeps working (proven with a real Testbench application booted with a test provider). `flushConfiguration()` clears the registry in effect: the current lifecycle's clone after boot, the singleton before, so it strips boot defaults for the lifecycle and the next one gets them back.
- **Skipped on purpose.** v5's Octane `RequestReceived` listener. The container keeps `resolved[SCOPED]` past `forgetScopedInstances()`, and Octane's `FlushTemporaryContainerInstances` forgets the base app's scoped instances after every operation, so the next lookup clones afresh. Octane is installed nowhere locally, so this is reasoned from its documentation and checked through `forgetScopedInstances()`, which Octane and the queue worker call, not run live.
- **Ceiling, the same as v5's.** A registration made in a `booted()` callback that runs after Oriel's lands on the first clone and is lost after the first lifecycle of a long running worker.
- **Cost.** 5,000 `TextInput::make()` calls take about 16 ms with the container lookup.

Migration (behaviour change): register `configureUsing()` defaults in a service provider (`boot()` or `register()`). A call made while a request runs now lasts only for that request, under Octane and in queue workers too. A test suite no longer needs `flushConfiguration()` in `beforeEach()`, since each test's fresh application starts empty; keep the call only to strip a provider's defaults. Amends ADR-0013, which weighed this alternative and set it aside.

### D22. The manager query string identifier in kebab case

Elected A, breaking. `RelationManager::getQueryStringIdentifier()` returns `getSlug()`, which is a valid region name, so the override recipe for a multi word manager is gone. The test that hard coded the camel key was edited (`RelationManagerSoftDeleteTest`), and so were the playground's `OrielOwnedProjectsTest` Feature and Browser tests (`ownedProjects[` became `owned-projects[`), which were not run. No playground app or JS code hard codes a camel key, and its other managers are single word.

Migration: a multi word manager's URL state moves from `workItems[...]` to `work-items[...]`, so old bookmarked URLs no longer apply to it. An override that returns the kebab name is redundant and can be deleted. `docs/SITE-PLAN.md` no longer lists the camel case throw.

### D23. Child routes default to the parent's registered prefix

Elected A, breaking. A new `Resource::getRegisteredRoutePrefix()` reads the URI of the resource's registered `{slug}.index` route, taken relative to the route group being registered so a child inside the parent's `Route::prefix()` group is not prefixed twice. A nested resource's `getRoutePrefix()` uses the parent's registered prefix. Until the parent registers it falls back to the derived prefix, which is the old behaviour, so registration order matters only for a parent under a custom path.

- **Interpretation, kept by the coordinator: "child routes" includes relation managers.** `RelationManager::routes()` defaults to the resource's registered prefix too, so a manager registered after a custom pathed resource needs no restated prefix. An explicit prefix still wins everywhere.
- **Tests.** A child follows a custom parent prefix, a child registered first keeps the derived prefix, no doubled group prefix inside the parent's group, and a manager follows the registered prefix with an explicit prefix winning.

Migration: a nested child or manager that passes no prefix and is registered after a parent with a custom prefix moves from `{parent-slug}/...` to the parent's registered path. Pass an explicit prefix to keep the old path, and register the parent before its children. Route names do not move. The playground restates every prefix, so it is unchanged and could drop them. Amends ADR-0139 D1 (line 47).

### D24. The owner bound relation manager API

Elected A, with a deviation. The entry said a manager instance delegating to today's statics. PHP refuses an instance method with the same name as a static one, so `RelationManager::for(Model $owner, ?string $resource = null)` returns a new `final readonly class OwnedRelationManager`, its own handle, approved by the coordinator. Its methods mirror the statics minus the `($resource, $parent)` pair and delegate to them: `getOwnerRecord()`, `getTable(readOnly)`, `getUrl(action, exportAction, importAction)`, `getRedirectUrl()`, `redirectAfterMutation()`, `recordSelect(multiple)`, the attach, detach and detach bulk family, the associate, dissociate and dissociate bulk family, and delete, restore, force delete and the two bulk forms. The resource defaults to the existing `routedResource()` lookup; with no routes and no resource `for()` throws a `LogicException` naming the fix. `routes()` and `resolveParent()` are not mirrored, since neither takes an owner.

A sixteen row dataset proves each delegated method returns what its static returns (compared as `toNode()` or as a value), and a test covers an explicit resource and the refusal. Additive, no migration: the static form stays valid, and the docs' editable table and soft delete examples now use `static::for($parent, ...)`.

### D25. A relationship Repeater joins `fillRelationships()` and `saveRelationships()`

Elected A. A private walk, `relationshipRepeaters(offeredOnly)`, takes the visible, enabled repeaters dehydrated under visible containers, as `relationshipFields()` judges them, and joins four methods:

- `fillRelationships()` fills each from the relation through `fillFromRelationship()`, in `orderColumn()` order as v5 does, so every item carries its record. `relationshipState()` (the relation manager prefill read) gives rows only the item fields plus `__key`. `withoutRelationships()` strips the name, so a resource page no longer passes `tasks` to the record as an attribute.
- `saveRelationships()` claim checks every offered repeater's rows from `$validated[name]` before any container or field writes, then saves them after. A repeater that validation left out, or a hidden or disabled one, is left untouched.
- `Repeater::itemRules()` derives `__key => ['nullable', scalar check]` on a relationship repeater (Laravel has no `scalar` rule, so it is a closure with the existing `relationship_item_key` message), so a composing request's `validated()` keeps the key. `validateRelationship()` delegates to a new `@internal claimedRows()`, the same checks on rows already in hand.
- `EditRecord`, `CreateRecord` and `RelationManagerController` needed no change: they already call the three form methods, so the join reaches resource pages and a manager's store, update and prefill.

Tests: fill order with record keys, prefill rows, strip, save (update in place keeps ids, create, delete, a foreign record untouched), a forged claim refused with nothing written (a Section relationship container included) beside an honest positive control, hidden, disabled and absent left untouched beside an emptied positive control, a resource edit page, a resource PUT whose Beta row keeps its id (which proves the derived key rule) and a POST, and a non scalar `__key` answering 422 on `tasks.0.__key`. Mutation checks on fill, save, strip, the claim pre-check, the offered filter and the derived rule each went red.

Open consequences, recorded rather than closed:

- **The parent is saved before the claim check on a resource page.** A forged claim (an honest client never sends one) leaves the parent updated, or created on a create page, with a redirect back carrying the error. No related row is written. Wrapping the page's write in a transaction would close it. Not done, because the entry does not settle it.
- **A relation manager modal that draws a relationship Repeater its `form()` does not declare** was a gap and is closed by a coordinator follow-up: `Action` walks the modal for repeaters with `relationship()` and passes their names to `RelationManager::refuseRelationFieldsItCannotSave()` (a fifth parameter), which refuses one the manager's `form()` does not declare, judged through `Form::withoutRelationships()`. One the `form()` declares draws and saves. Tests: an undeclared repeater is refused with the message, a declared one draws.
- **Renderer.** A prefilled row now carries `__key` from `relationshipState()`, and `adopt()` in `orielItemCollection.ts` kept it inside the row, so a clone copied the key and the server refused the duplicate claim. `adopt()` now lifts the key onto the item as `applyAnswer()` already did (`splitRecordKey()`), the submitted body is unchanged, and `repeater.test.ts` pins it, red before and green after. The reactive path (the model watcher calls `adopt()` after every commit) is inferred from the code and not exercised by the stub form, and the browser suite was not run.

Migration (behaviour change), four lines:

- A controller that calls `Form::saveRelationships()` and also the repeater's `validateRelationship()` and `saveRelationship()` pair must drop the pair, or each new row is created twice.
- `fillRelationships()` now fills the repeater from the whole relation. A page that also calls a scoped `fillFromRelationship()` must call it after; scoping proper is D29.
- A hand written request that feeds `saveRelationships()` must rule `{name}.*.__key` (for example `['nullable', 'integer']`), or rows lose their keys and every save replaces the records.
- A resource that saved the repeater itself in `handleRecordUpdate()` or `handleRecordCreation()` must drop that code.

The playground's relationship repeater pages use the pair only, so nothing there changes. Amends ADR-0104 D7 and ADR-0067's "The seam, stated".

### D26. `Actions::make()`

Elected A. `Actions::make([...])` is a `Flex` whose children take only the width they need, so no new wire node: it serializes as the `flex` node with `grow: false` on each child, byte for byte what `Flex::make([...->grow(false)])` emits. No renderer change.

- **Shape.** `final class Actions extends Flex`, which lost `final` for it, so `alignment()`, `verticalAlignment()`, `sticky()`, `from()` and `deferLoading()` are Flex's and nothing is duplicated. `fullWidth(bool|Closure $condition = true)` leaves the children growing so they share the row, as v5's equal width grid does. An empty row throws `InvalidArgumentException`, as a Flex does.
- **Mechanism.** At serialization, `resolveProps()` gives each child that has no `grow` prop a `grow(Closure)` that reads the row's `fullWidth`. A closure rather than a value, so a `fullWidth()` called after the children, children replaced through `schema()` and a `fullWidth` closure that resolves differently next time all stay correct (each tested). A child's own `grow(false)` or `grow(Closure)` is kept, and a group of actions is covered.
- **Known limit.** A literal `grow(true)` on a child cannot be told from unset, because `CanGrow` goes through `propUnless()`, which unsets the prop at its default. The row writes `grow(false)` over it. The ways round it are `grow(fn () => true)`, `fullWidth()` or a plain Flex. A fix needs `CanGrow` to record an explicit call, and is not built.
- **Not ported, and why.** v5 hides an `Actions` row whose actions are all invisible. Here the empty row stays in the layout: porting it means overriding `isVisible()` against the per row and state visibility machinery (`askedPerRow()`, `visibilityReadsState()`, `isHiddenWithoutState()`), which the entry does not settle, so the docs say to give the row the same `visible()` condition. Also left out, not being elected: `label()` with `beforeLabel()`, `afterLabel()`, `aboveContent()` and `belowContent()`, the `actions()` setter and a Closure for the action list.
- **One departure from v5.** `alignment('end')` in v5 is `flex-row-reverse`, which reverses the order of the actions; here the order is kept (Flex's `justify-end`). This is Flex's existing behaviour, unchanged.

No migration: additive. `Flex` is no longer `final`. The `docs/schemas/flex.mdx` sticky example now uses `Actions`, because on a plain Flex the single Save child grew and `alignment('end')` did nothing. Amends ADR-0082:71, which refused `Actions::fullWidth()` as redundant, and ADR-0083:124, which recorded the row as closed. D31 (`Section::footerActions()`, round three) builds on this row.

## Migration lines

Every breaking item in one place. A line names what to change, and positional and additive callers are unaffected unless stated.

- A field name that starts with `_oriel_`, or a column key that is a table row name (`_key`, `_url`, `_selectable`, `_class`, `_hiddenActions`, `_label`), now throws at `make()`: rename it. (D10)
- `validateSave()` given a FormRequest writes only what the request validated: add a rule (`sometimes` or `nullable` at least) for each field the save should write. (D12)
- A composing request that declares `attributes()` or `messages()` now throws: rename them to `ownAttributes()` and `ownMessages()`. (D13)
- A Page whose `live()` field, non skippable wizard or `steps()` action posts to a route without `HandlePrecognitiveRequests` throws at render: add the middleware, or `withoutMiddleware()` when the controller answers Precognition itself. (D17)
- Register `configureUsing()` defaults in a service provider; a call made during a request now lasts for that request. (D21)
- A controller that calls both `Form::saveRelationships()` and the repeater's `validateRelationship()` and `saveRelationship()` pair drops the pair; a scoped `fillFromRelationship()` is called after `fillRelationships()`; a hand written request feeding `saveRelationships()` rules `{name}.*.__key`; a resource that saved the repeater itself drops that code. (D25)
- `sortable(array)` is new, and ported v5 code keeps v5's order: write the primary attribute last, and do not combine a list with `sortUsing:`. (D20)
- A resource whose model policy declares `viewAny` drops out of global search for every reader the ability refuses: override `canGloballySearch()` without the clause, or let `viewAny` allow. (D9)
- Every non wizard form modal gains a Cancel button; `modalCancelAction(false)` removes it. (D14)
- A toast whose actions plus downloads exceed two throws at `send()`. (D15)
- The toast and the stored payload carry no `title` when none is set: a reader of `data->title` allows for it being absent. (D16)
- A multi word relation manager's URL state key moves from `workItems[...]` to `work-items[...]`; delete an override that returned the kebab name. (D22)
- A nested child or manager with no explicit prefix, registered after a parent under a custom path, moves to the parent's registered path: pass an explicit prefix to keep the old one, and register the parent first. (D23)
- D11 and D24 are additive: an unkeyed action with a literal label now derives a key instead of being refused, and `static::for($owner)` is new.

## Consequences

- **Fixtures.** None changed. The Cancel word rides the shared host chrome bag, so no action node changed (D14), and the toast and stored payload omit an unset `title` where no fixture sets one (D16).
- **Wire.** No key was renamed. A toast and a stored notification now omit `title` when it is unset, and a toast no longer carries `downloads` (each becomes a link action, D15, D16). The shared `modals` chrome bag gains `cancel` (D14). A badged text, an actions row and a `sortable()` list serialize as nodes and props that already existed. The Inertia `envelope` prop now returns the serialized array (D17), which is the same wire.
- **Renderer.** `orielItemCollection.ts` lifts a prefilled row's `__key` onto its item, with a test in `repeater.test.ts` (D25). `OrielModal.vue` draws the Cancel and `OrielModalHost.vue` carries its word, with `modal-cancel.test.ts` (D14). `OrielToaster.vue` takes an optional title, `inlineBag.ts` types it, and `toaster.test.ts` gains a test (D16). No build and no playground browser suite was run by the builders.
- **Playground.** Seven routes received live or wizard Precognition without `HandlePrecognitiveRequests`, so D17 refused their pages until each got it: `oriel-reactive/estimate`, `oriel-reactive/refund/{order}`, `oriel-reactive/assign`, `oriel-form-deferral`, `oriel-deferred`, `oriel-defer-loading` and `oriel-row-groups/{project}/note` now carry the middleware. The playground's `OrielOwnedProjectsTest` Feature and Browser tests follow the kebab query string key (D22), and the browser tests follow D14's Cancel button.
- **Docs.** Pages changed across the site for each decision. `docs/resources/relation-managers/attaching.mdx` still shows the static form of the manager API that D24 wraps, which stays valid. Three pages still say that without the middleware a hand written request reaches the controller as an ordinary submission, which a Page now refuses at render: `docs/actions/multi-step-and-nested.mdx`, `docs/forms/validation.mdx` and `docs/forms/text-input.mdx`; `docs/schemas/wizard.mdx` was trimmed to one sentence.
- **Open consequences.** D25: the parent is saved before the claim check on a resource page. D11: a translated label yields a key per locale. D14: a formless content modal still draws no Cancel, where v5 does. D26: a literal `grow(true)` on an action cannot override the row, and the row does not hide itself when every action is hidden. D19: the badge defaults to `primary` where v5's is gray, kept on purpose. D21: the ceiling v5 shares for a registration made in a later `booted()` callback. D17: the check does not run for `Page::envelope()` called directly, the partials or a hand built envelope.
- **Records amended.** ADR-0007, ADR-0013, ADR-0031, ADR-0041, ADR-0045, ADR-0048, ADR-0052, ADR-0067, ADR-0068, ADR-0073, ADR-0080, ADR-0082, ADR-0083, ADR-0087, ADR-0104, ADR-0106, ADR-0124 and ADR-0139 carry a dated note, and ADR-0145 a correction.
- **Rows.** `docs/filament-parity.md` rows for Text and Badge, `sortable()` (two rows), the dot path column keys, the Repeater, the non navigating form save, `configureUsing()`, `Actions::make()`, Notifications (scorecard and the toast row), the modal labels, database notifications, RelationManagers, Authorization, Global search and Nested resources are updated, and `docs/parity-summary.md` and `docs/gap-to-one.md` carry the stale `Actions::make()` prose corrected. No status changed, so the 1.0 gap count is unchanged.
- **Not part of this record.** Round three of the checkpoint (D27 to D42) is open. D31, the `Section::footerActions()` sugar, builds on the `Actions` row of D26.

## Amendment (2026-10-20): D25's open consequence is closed

The resource page's create and update, and a relation manager's store and update, now run the record write and `saveRelationships()` in one transaction on the model's connection (the related model's for a manager), so a forged repeater claim rolls the parent back instead of leaving it saved. Red first: the edit page renamed the parent, the create page and the manager's store created one, under a forged `__key`; each now asserts the parent unchanged beside an honest positive control. The non navigating save is not wrapped: Oriel validates it (`validateSave()`) and the application's controller writes it, so Oriel owns no write there. ADR-0125 amendment 11 records the session.

The adversarial review of the change (2026-10-20) confirmed it for the database: a host already inside a transaction rolls back to the savepoint and keeps its outer transaction, the Precognition path returns before any transaction, and no other path pairs the record write with `saveRelationships()`. It found three things the wrap changes. The `mutateFormDataBefore*()` and `handleRecord*()` hooks now run inside the transaction, so work they do outside the database is not rolled back: the file upload page's claim in `mutateFormDataBeforeSave()` moved the new file and deleted the old one while a refused claim rolled the path back, leaving the record on a deleted file. The pages now say to defer such work to `DB::afterCommit()`. A model event fires for a write that is then rolled back, and a job queued on an external queue from a hook can now run before the commit. Filed (S): check the repeater claims before the hooks run, so a refused claim never reaches them. And v5's `databaseTransactions()` is opt in and off by default, so the always on wrap is recorded as a divergence on the Resources parity row. The create page takes its connection from a fresh model, so a host that sets a per instance connection inside `handleRecordCreation()` is not covered.
