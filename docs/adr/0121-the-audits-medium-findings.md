# ADR-0121: The audit's medium findings

Status: accepted

Date: 2026-09-30

## Terms used in this record

- **The options route**: the read only GET that answers an async select's search, on a resource (`{resource}/options/{field}`) and on a relation manager (its twin).
- **Answerable**: a select the options route may serve. It is not hidden or disabled itself, and nothing above it at any depth is hidden.
- **Without state**: decided by the server alone. A literal, or a closure that asks for no `$get` or `$set`. A condition that reads form state is the reader's own interface logic and is not consulted.
- **A per row visibility**: `visibleForRecord()` or `hiddenForRecord()` on an action, evaluated once per row by the table.
- **A mount**: the request a page answers when a modal opens, naming the action and, for a row action, the row.
- **The declaration seam**: the place that would know every action an application drew, so a route could ask whether one points at it.

## Context

The 2026-09-30 audit refresh filed four medium findings, M5 to M8, each sized S. This session built them under three maintainer elections and recorded one premise that failed at source.

## Decisions

**D1. The options route answers only for an answerable select (M5, a data leak).** The route found a select by name in the raw tree and never asked visibility, so a `visible(false)` select answered 200 with the related model's labels for `?search=`. `Form::findAsyncSelect()`, `Table::findAsyncSelect()` and `Table::findRowAsyncSelect()` now walk through `answerableSelectsIn()`, which skips any component hidden without state and any field disabled without state, at every depth and through slots (an action modal in a section's header). The relation manager twin uses the same methods, so it is covered by the same code. A row action's ancestors are asked against the row the request names (`ReactiveContext::recordOnly()` applied to the modal's children before the walk).

The design question the filing named was what an unaskable closure means. **Decision: it is not consulted, and it is not refused.** A visibility closure that reads `$get` reads the reader's own form state, which the reader controls, so it is interface logic and not authorization; the route has no state to ask it with. Refusing it at build (the brief's recommendation) would end every dependent searchable select, a common Filament pattern that a test here keeps as a positive control, for no security gain. The residue is stated in the docs: a closure that mixes `$get` with an authorization check is not a gate on this route, and the fix is a separate `hidden()` beside the `visible()`. A closure that reads `$record` is asked with the record the request holds, or none, exactly as the page asks it (the review, F2); a typed one with none held fails closed. The create page's search now runs under `Operation::Create` instead of `null`, so `visibleOn('create')` selects still answer.

*The refusal is available as a labelled BREAKING option* if the maintainer later wants hidden to mean hidden for state reading closures too: a build error at `prepareAsyncOptionUrls()` naming the select, cost being every conditional searchable select the app owns, escape being an explicit `optionsUrl()`.

**D2. `routes(except:)` (M6, verdict: opt-out).** The finding: mutation routes are bound whether or not the author declared an action for them. The recommended shape, a route that 404s when its action is undeclared, **failed at source**. A gate needs the declaration seam, and none exists: a relation manager's actions live on a table the application builds itself (the playground's `TasksRelationManager::editableTable()`, drawn by `EditProject`'s region closures), and a resource's may sit in a page body. A scan of the resource table and the pages' header actions was built (`Action::targets()`, `Table::declaresWrite()`) and passed the suite with five fixture edits, but it would 404 a legitimate action declared in a page body or an application table, so it was reverted and its patch kept. Registration time knowledge fails for the reason ADR-0108 recorded.

**Verdict, verbatim:** "Opt-out routes(except:) (Recommended)". `Resource::routes(except: [...])` takes `destroy`, `restore`, `forceDelete`; `RelationManager::routes(..., except: [...])` takes `destroy`, `bulkDestroy` and the attach or associate family. An application that draws no action for a route never binds it. The default binds everything, as before, so this is additive. An unknown name throws at registration; a name of the other relationship family is a no-op. Re-sized: the default posture (a bound route with no offered action) is unchanged and remains open until a declaration seam exists (signed action urls, which move the wire, or a page level declaration index), both L.

**D3. `Importer::modifyQuery()` (M7, verdict: hook).** The importer has no query hook (the exporter has `modifyQuery()`), and the import runs later in a queue job, so the table's own scope cannot be carried. **Verdict, verbatim:** "Add modifyQuery() hook (Recommended)". The default `resolveRecord()` searches through `static::modifyQuery($model::query())`, identity by default. A row whose key falls outside the returned scope is skipped. The default stays as loose as v5's until an importer declares a scope, stated in the importer docs and the class comment.

**D4. Per row visibility gates the mount (M8, verdict: widen).** `asksRow()` read `visible()` and `hidden()` only, so a forged mount for a row an action hid through `hiddenForRecord()` or `visibleForRecord()` was answered. **Verdict, verbatim:** "(b) Widen gate, keep refusal (Recommended)". `asksRow()` now also answers true for `hasRecordVisibility()`, and everything downstream keyed on it (the row named on the wire as `record: '{key}'`, the children withheld, the chain check) applies, as ADR-0120's F3 fix did for a group. Measured before building: the widen broke exactly four oriel tests and no playground test. Three pinned the old "modal drawn whole" shape, and each fixture gained a plain twin where that shape is the claim. The fourth serialized a manager table outside any Page, which already refuses a modal that reads the record with a loud message; that refusal is now its own test. A relation manager table drawn in a host Page is served by that Page's mount endpoint, so no manager endpoint was built.

What changed for an author: a row action with a form and a per row visibility draws its modal after a round trip, like any action naming its row. It already needed a `key()` (the builder refused a keyless one), so nothing new is required. No protocol vocabulary, schema or fixture changed: the wire key is the existing `record: '{key}'` placeholder.

## Consequences

- One data leak closed (M5), one hole closed (M8), one hook and one opt out added (M7, M6). Wire: none for M5, M6 and M7; M8 adds an existing placeholder to actions that hide per row.
- M6's default posture stays open and is filed at L with the seam it needs.

## Review

Two Opus reviewers ran read only against the committed fixes, by execution, each probe beside a positive control (about 75 route probes on the options route, and the route, mount and importer shapes for the rest). Confirmed and fixed, each red first and mutation checked:

- **Options F1 (medium).** Dropping `action=&row=` answered for the selects of an action hidden on every row, because the plain route holds no record. A row action with a per row visibility, or a group hidden per row, is now answerable only through its row (the plain route refuses it). This changed one existing expectation: the plain route no longer answers such an action's select, and the row path does.
- **Options F2 (medium).** The create route answered where the create page hides (`hidden(fn (?Model $record) => true)`), because record reading closures were skipped when no record is held. They are now asked with the record the request holds, or none, exactly as the page asks them; a typed `$record` with none held throws on the page and fails closed here (404).
- **Options F3 (medium).** A group hidden per row did not stop the row path. `Action::groupsAllow()` asks every group above the action.
- **Options F4 (low).** A disabled action's modal select answered. A disabled action serves nothing.
- **Options F5 (low).** `$model` was null on the route. The route's context now carries the model, on the resource and the manager.
- **Importer C1 (medium).** An `orWhere` in `modifyQuery()` escaped its scope once `whereKey()` was appended, selecting a different record than the row named: worse than before the fix. The hook now runs as a grouped scope (`GroupedScope`), as `Table::modifyQueryUsing()` does.
- **Except (low).** A `Stringable` in `except` passed validation and left the route bound; the check is strict now.

Clean: route methods, spoofing, literal segments swallowed by `{child}` or `{record}`, and route:cache serialization for `except`; the mount gate for nested, grouped, outer row, forged key and manager in a Page shapes; duplicate names, hidden tabs and steps, forged row paths and relation manager parents for the options route. Filed as information: the exporter applies `modifyQuery()` then `whereKey()` with the same ungrouped shape (`CanExportRecords`), which predates this session; `hiddenForRecord()` on an action nested inside a modal has no effect (documented); selects inside a Repeater or Builder item template are never reached by the options route and need an explicit `optionsUrl()`, as before.

## Amendments

None yet.

## Amended by ADR-0147 (2026-10-20)

D1's answerable rule binds the page options endpoint as well. ADR-0147 D38's walk reaches only components not hidden without state, and a hidden or unknown field answers 404, as on a resource.

## Amendment (2026-12-03, round 37, decision D31): the soft delete routes follow the model

D2 left every mutation route bound by default because a gate on "does the app draw an action" needs a declaration seam that does not exist. That reasoning covers a declared action. It does not cover the model, which core can read, and a relation manager already does: it binds `restore`, `forceDelete`, `bulkRestore` and `bulkForceDelete` only when its related model uses `SoftDeletes` (`SoftDeleteState::usesSoftDeletes()`). D2 is not reversed: `except` stays, the default still binds `destroy`, and no route is gated on what an application draws. `Resource::routes()` now asks the model the same question, so `{slug}.restore` and `{slug}.forceDelete` are bound only for a model that soft deletes.

The old comment that gating "would read the model's traits at registration" described a cost the manager already pays and `routes()` already pays (it reads the page classes and the form requests there). The question is answered when the routes file runs, so `route:cache` bakes the answer in, and a model class that cannot be loaded fails registration loudly, as the manager's does. On a model that does not soft delete a request to either url finds no route and answers 404, where the handler threw a `RuntimeException` and answered 500. The handler's own guard stays for a route that reaches it by hand or from a stale route cache. `Resource::restoreAction()` and `forceDeleteAction()` throw a `LogicException` naming the resource on such a model, as `RelationManager::getUrl()` does, instead of failing inside `route()` with a generic message. `routes(except: ['restore', 'forceDelete'])` still validates and is a no op there. BREAKING: the two route names disappear on a model without `SoftDeletes`, and an application that listed them in `except` for that reason can drop them. Tests: `tests/ResourceRecordBindingScopeTest.php`.
