# ADR-0123: Stable action identity

Status: accepted

Date: 2026-10-01

## Terms used in this record

- **Action identity**: something about an action that stays the same wherever the application builds it, so a second request can name the action a first request drew.
- **The draw**: the request that serializes a page, where the server builds every action node.
- **The reactive path**: `POST {page}/_oriel/reactive`. The page rebuilds its `content()` as a fresh tree and finds the action by its `key()`, to re-evaluate its closures.
- **The handler**: the application's own route (a controller) that an action posts to. It builds its own action instance.
- **The prefill route**: the read an edit modal fills itself from (`RelationManagerController::show`).
- **The seal**: ADR-0117's token, the JSON of an action's arguments and an HMAC over its method and declared url, under a key derived from the application's encrypter key.
- **The upload token**: the encrypted descriptor an import upload returns, bound to something that the submit must present again.
- **The declared set**: the actions an author drew for a resource or a manager. Nothing in the server knows it today.
- **A membership test**: using a query only to say which keys qualify (ADR-0122 D1).

## Context

Three filed audit items looked like one missing seam: M6 (mutation routes exist whether or not the author declared the action), L8 (the prefill route returns every attribute because it cannot know which fields the modal draws) and L16 (the import upload token is bound to the importer, not the action). The brief priced a signed identity (A), a page level declaration index (B), instance stable actions (C) and whatever else the reading produced (D). Four read-only agents measured one slice each. The lead re-ran the three claims that decide the verdict. Filament v5.9.0 (`222ece3`) was confirmed by `git ls-remote` and read from a fresh clone, unchanged since 2026-09-27, so no per path diff and an empty tag window.

## The finding that reshapes the record: the three items do not share a cause

**L16's filed cause was wrong.** ADR-0122 D10 said the mapper reads the upload through an action instance that does not carry the same key or url. Measured, the draw instance, the reactive path instance, the handler instance and the submit instance carry the same importer, key (`import`) and url (`/oriel-projects/import/import`) on the playground's only import action. The earlier build broke the playground's browser import tests for another reason: the browser harness (`../oriel-playground/tests/Browser/OrielImportTest.php:53`, the line the fix below rewrote) minted its own upload token bound to `'oriel-import:'.ProjectImporter::class` alone, so any wider binding made every token the harness minted fail. Re-run by the lead with a positive control: with the binding re-applied and the harness unchanged, 4 of 6 browser import tests failed (the mapper never drew); changing only that one line to the real binding turned all 6 green. The one site that constructs an `ImportAction` in the playground is `ProjectResource.php:829`, and the documentation example builds it the same way, so no site where the instances disagree was found.

**M6 and L8 are not served by an identity.** M6 needs the handler to know the declared set. L8 needs the prefill route to know the fields the modal draws. Both need the server to find the application's own table, and for a relation manager that table comes from an application static method (the playground's `editableTable()`, which has no reference anywhere in `src/`). Whatever carries an identity on the wire, the route still has no table to look the action up in.

## Options, priced

The measurements marked (agent) were made by a read-only agent and not re-run by the lead. Those marked (lead) were re-run.

### A. Signed action identity (REJECTED)

**Mechanism.** Mint a seal, today minted only for an action that declares arguments, for every action that posts (an empty arguments seal is 47 bytes). The renderer already posts the seal back from its five fire sites. A middleware on the eleven M6 routes would require a seal that opens against the route's method and uri pattern. The prefill url would carry the drawing action's seal. The upload token would bind to the identity.

**Cost now (agent).** M to L: about 250 source lines, one middleware applied at two registration sites, a route pattern normaliser, at least 16 existing direct route calls in the two repos' tests needing a seal helper, and 38 of 197 fixture files moving (52 of the 77 action nodes in the fixtures post). The fixtures are the spec, so every one is a flagged edit.

**Cost forever (agent).** On the wire, a seal is 57 to 62 raw bytes per posting node, random bytes that gzip cannot shrink: +8.8 percent gzip on the playground's users list (13 nodes), +11.4 percent on projects, +8.1 percent on a project edit page. Row actions are templates, so it does not scale with row count. An APP_KEY rotation without `APP_PREVIOUS_KEYS` makes every open page's destroy and attach click fail until reload.

**Closes.** M6 in part: a route no page ever drew has no seal in circulation. It proves "the server issued this node to some reader", not "the author declared this action". The seal is deterministic, valid for every record id on the route pattern, and replayable by any reader who ever received it. It bites only if a missing seal is refused, which breaks every hand built and API request even for a declared action, and breaks an old renderer, which posts no seal from the upload, the prefill read or the reactive posts. Enforcement therefore has to be lenient until a renderer floor exists, which means no security until then. L8 in part: the seal would only disambiguate two prefill actions sharing one url (the playground has one), since the route must still rebuild the manager table to find the fields. L16: unneeded, the instances already agree.

**Breaks.** Hand built requests to the M6 routes; a url-less action cannot be sealed; ADR-0117's rule that a parent that posts nothing is never issued a seal changes.

**v5.** v5's identity is `mountedActions` on the Livewire component, rehydrated from its signed snapshot (`packages/actions/src/Concerns/InteractsWithActions.php:39`); a call runs only an action that resolves by name from it (`:277`, `:599-650`), and a nested action finds its parent as the resolver walks the list (`:620`). Oriel has no component state across requests, so the comparison shows what A would have to rebuild on the wire, not a shape to copy.

### B. A page level declaration index (REJECTED)

**Mechanism.** The route rebuilds the page and looks for an action that points at it.

**Cost now (agent).** Minimal (resource list table and page headers), S. Full (also relation manager tables), L, and it needs the author to name the page that hosts a manager.

**Measured (agent).** The dead scan ADR-0121 D2 reverted, re-applied in a scratch copy: 10 tests red in 4 files. In the playground the three managers' `getTable()` draws 0 actions while `editableTable()` draws the 2 row and 1 or 2 toolbar actions, so the minimal index would 404 8 of the 11 legitimate M6 actions (73 percent). Of 114 action sites in the playground app the minimal index reaches 24 and the full one 45. A per request rebuild adds 0.84 ms (a resource) to 8.2 ms (a manager) to each gated mutation, up to 6.5 times the handler.

**Closes.** M6 only for resource destroy, restore and force delete with the delete on the list table. L8 once the manager's host is known (13 attributes shrink to the 3 the Tasks modal draws). L16: nothing, the upload request and the submit are separate processes and an index holds no shared instance.

**Breaks.** Any manager hosted on an application page the route cannot name, a url given as a closure, an action declared in a page body. **Lifetime.** Per request only, since a static map dies under `route:cache` and under Octane.

**v5.** v5 knows the declared set because the Livewire component rebuilds its actions by name from the class (`InteractsWithActions.php:599-650`). Oriel's routes are not that class.

### C. Instance stable actions (L16 ONLY, in its reduced form, ELECTED below as the L16 fix)

**The honest statement.** PHP keeps nothing between requests and the page rebuilds `content()` on every request, so "the same instance" cannot exist. What exists, and is measured (agent, with the lead's browser run above), is the same identity (importer, key, url) across independently built instances.

**Cost now.** XS: one binding string, the harness line, two reinstated tests and one new one. **Cost forever.** None on the wire, nothing in the renderer, nothing in the fixtures. **Closes.** L16 only. Not M6 and not L8, since an import token's binding says nothing about a delete route or a prefill field list. **Breaks.** The playground's browser harness (fixed in the same commit) and an application that mints its own import tokens. A page whose handler declares the action url differently from the page now refuses the upload (documented). Tokens in flight at a deploy fail once.

**v5.** An upload and its action live in one Livewire component whose snapshot holds `mountedActions` (`InteractsWithActions.php:39`), so v5 needs no binding.

### D. Options the reading produced

- **D1, re-run the upload rules at submit (REJECTED as the L16 fix, kept as a named belt).** It closes L16 without any binding (the only per action difference is `fileRules()`), but it lets a sibling's token through and re-runs rules on a parked file at submit, S. The binding is stronger and costs less.
- **D2, a declared table hook (ELECTED for L8, filed).** A `RelationManager` method that both the page and the prefill route call, defaulting to `getTable()`. It gives the routes the declared table that M6's scan lacked and that L8 needs. M, because the playground's three managers move their `editableTable()` behind it.
- **D3, a default policy check on the mutation handlers (ELECTED, filed).** v5 authorizes resource actions against the model policy (`packages/panels/src/Resources/Pages/Page.php:355-374`, `getDeleteAuthorizationResponse` and its siblings) on top of requiring a mounted action. Oriel's `destroy`, `restore`, `forceDestroy` and the manager write handlers authorize nothing (lead: a search of `src/Resources/Pages/EditRecord.php`, `InteractsWithRecord.php` and `RelationManagerController.php` for `Gate::`, `authorize` and `can(` finds nothing, and the same search over `src/` finds `Gate::` in `DownloadExport.php` and `DownloadImportFailureCsv.php`, so the probe finds a check where one exists). A default check is BREAKING for an application whose policy answers narrower than its route middleware: it starts answering 403 where it answered 200. S.
- **D4, prefill cuts (L8).** D4a (cut to the keys the update request validates) blanks display only fields, rejected. D4b (an opt in modal form declaration) is S and leaves the default open. D4c (move prefill onto the page path and unbind `show`) breaks three playground prefill sites and any manager table serialized outside a page.
- **D5, build time uniqueness of action keys (filed, XS).** Two import actions on one table with the default key `import` collide silently, the last wins (`Table::importActions()`), which the L16 binding now also depends on.

## Decisions

The checkpoint ran one round of three questions. Verdicts, verbatim:

- **L16: "Bind importer+key+url, ship XS (Recommended)".**
- **M6: "Keep routes(except:), file policy default (Recommended)".**
- **L8: "Declared table hook, file at M (Recommended)".**

**D1. L16 (fixed, XS).** The upload token is bound to the importer, the action's key and its declared url again (`ImportAction::uploadBinding()`). The playground's browser harness mints the real binding. The two tests the earlier revert deleted are reinstated and a third pins the key half. Mutation, against committed work: dropping the url half turns one test red, dropping both halves turns two red, and dropping the key half survived the reinstated tests (they share one key) until a test minting under one key and submitting under another at one url was added, after which it turns red. ADR-0122 D10's stated cause is corrected by amendment.

**D2. M6 (posture kept, nothing built).** No option closes it: A proves issuance and not declaration and breaks API use, B would 404 73 percent of the playground's legitimate actions, C cannot reach it. `Resource::routes(except:)` and `RelationManager::routes(except:)` stay the control (ADR-0121 D2). Filed instead: a default policy check on the mutation handlers (D3 above), BREAKING, S.

**D3. L8 (filed at M).** A declared table hook on `RelationManager`, default `getTable()`. The prefill route calls it, finds the row action whose prefill targets the route and cuts to that modal's fields, with today's behaviour as the fallback. No identity is needed. Two prefill actions that share one url answer with the union of their fields.

## The riders

**I13 (fixed).** `getGlobalSearchEloquentQuery()` defaults to the model's own query limited to the keys the list table's scoped query selects (a membership test, with `isResolvingRecord` false, since a search is browsing and a lookup widening closure must not widen it). `Resource::listedRecordsQuery()` is the one seam record binding and search now share. A table fed by `records()` searches the model; a table query with a `limit()` or `offset()` is refused naming `getGlobalSearchEloquentQuery()`. v5 defaults the same method to `getEloquentQuery()` (`packages/panels/src/Resources/Resource/Concerns/HasGlobalSearch.php:257-259`), so this is equal to v5. Falsifier: `tests/ResourceRecordBindingScopeTest.php` (a scoped out record absent from search and 404 on open, a positive control, the limit refusal, the lookup widening that must not widen search).

**I12 (fixed in part, the remainder named).** `visibleForRecord()` and `hiddenForRecord()` are refused at build, naming `visible()` and `hidden()`, on a page header action, a page body action, a repeater or builder item action and a wizard's next or previous control (`Action::refuseRecordConditionsAt()`, groups searched at any depth). An action in a page body whose modal draws a table is exempt: a round trip from that table names the outer row, so the page does ask the conditions there (`RowModalContentRecordTest`, which the first version of this rider broke and which fixed the premise that every body action ignores them). A table's own header and toolbar actions are not covered and stay filed. Falsifier: `tests/RecordConditionsOutsideTableTest.php`.

## Consequences

- No wire change: no protocol, schema or fixture moved, no renderer code changed.
- Breaking, loud, at build: a record condition on the four surfaces above.
- Behaviour change: global search results now follow the list scope; a resource that relied on search reaching rows its list hides must override `getGlobalSearchEloquentQuery()`. The playground's `ProjectResource` already overrides it through `parent::`, and still works.
- Filed: the policy default (BREAKING S), the declared table hook (M, closes L8 and gives a manager its declared set), build time uniqueness of action keys (XS), table header and toolbar actions with record conditions (information).
- Refuted or not reproduced: a signed identity is not the seam; the L16 cause; the agents' side finding that a bulk route ignores caps declared on `editableTable()` was not confirmed (the playground's `editableTable()` declares no selection cap, and the controller reads `getTable($parent)`, so the only verified fact is that `editableTable()` is an application convention the core never calls).

## Review

The Opus refuter the brief asked for was declined by the maintainer at the tool prompt. The lead checked the recommendation's premises by execution instead: the L16 binding both ways in the browser (above), the policy gap by search with a positive control, the `editableTable()` convention by search, and v5's citations at a fresh clone. The page body exemption in I12 was found by the existing suite, not by a reviewer.

## Amendments

### 2026-12-02: actions in table(), as Filament (the maintainer's D5, round 23)

D2's declared table hook is removed. The full code review (P1-02, P1-03) proved that its default failed open: a manager that drew its actions in an application method and forgot the `getDeclaredTable()` override left the prefill read, the row refusal of the write routes and the lifecycle hooks reading a table with no actions, which reopened audit item L8 on three playground managers. The premise behind the hook, that a manager's `table()` cannot declare actions because their URLs need the owner, stopped holding once `table()` ran on an owner bound instance (`getOwnerRecord()`, ADR-0160). The maintainer chose "Actions in table(), as Filament".

**Decision.** A manager declares its write actions (header, row, bulk, toolbar) inside `table()`, as v5's do, through `static::for($this->getOwnerRecord())` or the statics. `getTable($parent)` is the one table: the page draws it and every server check reads it (the prefill read and its cut, the row refusal and the drawn action's hooks on every write route, the options searches, the call route and the mount pass, which walk the drawn page). `RelationManager::getDeclaredTable()` is deleted, so no override can be forgotten. A view page draws the manager through the existing read only mode, `getTable($parent, readOnly: true)` (`ViewRecord::relationTable()`), which hides every write the factories build and the reorder, as v5's `isReadOnly()` hides them (`packages/panels/src/Resources/RelationManagers/RelationManager.php`, `getDefaultActionAuthorizationResponse()`, lines 346 to 371 in v5.9.0). `isReadOnly()` now also answers true while `table()` runs for such a draw, so `table()` can leave out a write the factories do not build (an editable column, a hand built action), as v5's `$this->isReadOnly()` lets a manager's table. An action's `authorize('update')` stays the bare Gate, as in v5.

**What it does not change.** The write routes are shared by the edit and view pages and the request names no page, so they still refuse nothing because a view page drew the manager; they refuse what the table draws hidden or disabled for the row, and everything when the manager is read only everywhere (`$readOnly`, ADR-0138 D3). A hand built action is hidden on a view page only when `table()` leaves it out.

**BREAKING.** `getDeclaredTable()` is gone: an override of it is dead code, and with `#[Override]` a fatal error. Migrate by moving the actions of the method it returned (by convention `editableTable()`) into `table()`, deleting the override and that method, and drawing `getTable()` on the edit page and `relationTable()` on the view page. Falsifier: `tests/RelationManagerActionsInTableTest.php` (the method is gone; a manager declaring its actions in `table()` alone has its prefill cut to the modal's one field and refuses a write `table()` draws disabled for the row; the edit page's region carries create, edit, delete and bulk delete and the view page's none, with `isReadOnly()` false and true inside `table()`). `tests/RelationManagerPrefillCutTest.php` moved its four managers from the hook into `table()`.

### 2026-12-02 (round 24): a read only manager stays read only, whatever hidden() says

The first amendment of this day made a factory action hide itself with `hidden()` on a read only page. An author's own `->hidden(false)` on that action replaced it and drew the write on a view page. v5 keeps the refusal in the authorization channel: `RelationManager::getDefaultActionAuthorizationResponse()` answers `isReadOnly() ? Response::deny() : ...` for attach, detach, associate, dissociate, create, edit, delete, replicate, restore and their bulk forms (`packages/panels/src/Resources/RelationManagers/RelationManager.php`, 346 to 367), which `hidden()` and `visible()` do not touch. A factory action of a read only manager (`$readOnly`, or the view page's read only draw) now also carries `authorize(false)`, so a header or bulk action stays undrawn and a row action is refused for every row under the author's `hidden(false)` or `visible(true)`. Only an author's own `authorize()` replaces it, as in v5, where an explicit `authorize()` replaces the page default. The node itself still leaves the wire unless the author un-hides it, in which case no row draws it. This aligns an accidental difference from v5, the first amendment's `hidden()` only refusal. Falsifier: `tests/RelationManagerActionsInTableTest.php` ("keeps the view page read only whatever hidden() or visible() the author puts on a factory action").

### 2026-12-02 (round 25): the other two refusals join the authorization channel

The previous amendment moved only the read only refusal. The two other reasons a factory write is not drawn, the owner's `update` refused by the resource and the manager's own `authorizeMutation()` refusing an ability that names no row, were still `hidden()`, which an author's `->hidden(false)` replaced. `writeAction()` now gives every one of the three the same `hidden()` plus `authorize(false)`, so an author's `hidden()` or `visible()` combines with it and only their own `authorize()` replaces it, as in v5 where `getDefaultActionAuthorizationResponse()` is the default an explicit `authorize()` replaces. With `authorizationNotification()` and an `authorizationMessage()`, such an action is drawn and answers its call with the message as a danger toast, as v5 refuses at mount; without a message the refusal has none to show, so the action stays hidden, as for any denial that carries no message. A row ability (`rowAllows()`) moves with them from the visible and hidden slots into the same channel as a closure, asked per row, so a row the manager's check refuses stays refused under an author's `visible()` or `hidden()`. This aligns an accidental difference from v5. Falsifier: `tests/RelationManagerActionsInTableTest.php` ("keeps a refused owner update and a refused manager check in the authorization channel").

## Amended by ADR-0145 (2026-10-19)

I12's refusal of the record conditions in a page header is superseded: the presets read `$record` through `hidden()` and `visible()`, and the walker and the refusal are deleted.
