# ADR-0120: The small tails

Status: accepted

Date: 2026-09-30

## Terms used in this record

- **A row key**: the reserved `_hiddenActions` entry a table row carries, a flat list of the keys of the row actions that row hides. A row action is serialized once for the whole table, so what varies by record is named on the row.
- **A member**: an action or a group inside an `ActionGroup`, at any depth.
- **An item action**: an action drawn in every item of a Repeater or a Builder (ADR-0119).
- **An answer**: the JSON an item action's route returns. Under `state` it holds the rows the list should take, which `MountedItem::fillState()` builds.
- **The held list**: the rows the request carried, which is the list as the reader's browser held it when the click left.
- **A withheld step**: a wizard step whose fields the page left out of a response. It keeps its label, description, icon and key, and carries the `withheld` wire prop of ADR-0099.
- **A scope**: a closure appended to a table's query with `modifyQueryUsing()`.
- **A grouped scope**: a scope whose wheres are wrapped as one AND group, so an `orWhere` in it cannot loosen the constraints around it (ADR-0109).

## Context

Five small items closed together. One pin (0b), two enforcement gaps that ADR-0119 and ADR-0118 had filed (a group member hidden for one row, an item action's answer against `addable(false)` and `deletable(false)`), and the two ladder rungs the brief named (wizard step deferral, priced at ADR-0103, and table query scopes, filed at ADR-0108).

Premises in the brief were claims and were checked at source before use.

- **"The row key likely carries member names."** It does. It is a flat list of strings, and the server already treats its entries as opaque unique keys. Nothing on the wire changes shape. The renderer, which filtered only the top level of the list, had to learn to recurse.
- **"Nothing covers the late-chained key binding."** True. Three shapes were pinned and one registration-time shape already was.
- **"Relationship repeaters' save and `maxItems` hold."** They do, and ADR-0112 D2 said a plain repeater has no identity so its flags are controls. An answer differs: it has a held list to compare against, so an answer can be checked where a plain save cannot.
- **"If the price holds at entry."** Wizard step deferral held at S-M and cost close to S. Table query scopes held at M, and its filed falsifier (all paths already through one accessor, so S) did not fire: the query was read at seven sites.

## Research decay: Filament v5

v5.9.0 (`222ece3`) is still the latest stable tag by `git ls-remote` on 2026-09-30, read from a fresh clone. There is no tag window.

- **Group members.** `ActionGroup::isHidden()` is true only when every member is hidden (`packages/actions/src/ActionGroup.php:274-298`, through `isHiddenInGroup()` at `packages/actions/src/Concerns/CanBeHidden.php:61`), and the embedded view filters each entry by its own `isVisible()` as it draws the group (`ActionGroup.php:475`, `:486`, `:495`, `:507`). Each member is asked per row, at draw time.
- **Query scopes.** `modifyQueryUsing()` appends a closure (`packages/tables/src/Table/Concerns/HasQuery.php:36-38`). `applyQueryScopes()` evaluates each with `query` and `isResolvingRecord` and carries on with the closure's return or the builder it was given (`:59-69`). `getQuery()` applies them to a clone (`:71`). The callers: the records (`packages/tables/src/Concerns/HasRecords.php:29,74`), a single record resolved with `isResolvingRecord: true` (`:196-197`, `:216`), the bulk selection (`HasBulkActions.php:303-305`) and the reorder (`CanReorderRecords.php:53`).
- **Wizard step deferral.** `Schema::deferLoading()` (`packages/schemas/src/Schema.php:152-162`), loaded by `loadDeferredSchema()` (`packages/schemas/src/Concerns/InteractsWithSchemas.php:137-158`). The docs say the active step loads when it enters the viewport and a later step loads when the reader reaches it (`packages/schemas/docs/05-wizards.md:174-199`). v5's Next is a Livewire round trip over the live tree (`packages/schemas/src/Components/Wizard.php:96-110`), so an unloaded step still validates there.
- **The repeater and builder item surfaces**, which stay refused: `packages/forms/docs/12-repeater.md:256-271` and `13-builder.md:436-454`.

## Decisions

### 0b. The late-chain pin

`assertRecordActionsBindNoKeys()` runs at serialization, so a `keyBindings()` chained on an action after `recordActions()` is refused. A test now covers that shape bare, in a group and in a nested group. It discriminates: moving the assertion to registration time (the mutant) leaves the bare, group, nested and modifier tests green and turns the three new cases red.

### Member 1. A group member hidden for one row

**The row key carries member keys at any depth.** For each visible row action or group that varies by record, a row that hides it names its key. A group hidden for the row (its own condition, or every member gone) is named alone, and its members are not repeated. A group that stays names only the members it loses. The list stays flat, the wire keeps its shape, and no fixture moved.

**Keys are unique across a table's actions and members, and a member that varies by record must carry one.** The rule that already held for top-level actions now walks every depth. The check runs when actions are pushed, after the modifier has run, and again at serialization, because a condition or a key can be chained onto a member after `recordActions()`. Uniqueness is judged against every key in the table, so it is order independent: a member sharing a key with a later top-level action is refused as the reverse is.

**The renderer filters recursively.** `OrielTableRowActions.vue` drops a named key from a group's children at every depth, then hands the pruned nodes on. An unkeyed action is never hidden, as before.

**The server enforcement was already in place for a member that varies by record.** `Page.php` refuses to mount an action hidden for its row by asking every row level component on the chain, the member included. It is now pinned for a member of a group, of a nested group, and for a group the row hides around a member the row keeps.

### Member 2. An item action's answer against the flags

`MountedItem::fillState()` refuses, as a 422 naming the field, an answer that grows the list under `addable(false)` or shrinks it under `deletable(false)`. The flags evaluate with the record the handler lent and the operation it reads as (a create when no record is lent or the record was just saved), as they do at a relationship save.

**Identity.** A row's record key is its identity where it has one, and a key is counted as often as it appears. An answer grows the list when it holds more rows, more keyless rows, or a key more often than the held list did. It shrinks the list when it holds fewer of any. A row that gains or loses its key is therefore a removal beside an addition. Moving rows, editing them and swapping keyless rows for keyless rows change neither. Keys compare as strings.

**What this is and is not.** The held list is the one the request carried, so this holds a handler to what it was handed. It is not a check on what a reader posts, and a plain list's flags stay controls at the save, as ADR-0112 D2 says. It does not cover `maxItems()`, `minItems()`, `cloneable(false)` or `reorderable(false)`, and a handler that returns its own JSON without `fillState()` is not checked. The renderer sends `Accept: application/json`; a hand-rolled client that does not is answered with a redirect, because Laravel renders a validation failure that way.

`isAddable()` and `isDeletable()` on `HasItemChrome` became public, as they are in v5.

### Ladder 1. Wizard step deferral

`Step` takes `CanDeferLoading`, so `deferLoading()` on a step withholds its fields until the reader arrives. It needed nothing else on the server: `Wizard::steps()` already gives a step its label-derived key, the page pass walks every `DefersLoading` node, ADR-0103's hold covers the submit, and the form's parking record keeps a withheld step's values and errors.

**The refusal.** `Form::refuseDeferredItemAndStepContainers()` named any deferring container found inside a wizard, which would have caught the step itself. It now exempts a step only on the wizard surface. A layout deferring inside a step, deferred or not, is still refused, and so is a step deferring inside a repeater item or a builder block.

**The renderer.** `OrielWizard.vue` draws the withheld content placeholder in a withheld step's panel. A step that is not the current one is hidden and never reaches the viewport, so it loads when the reader arrives, which is v5's rule. Two things were priced and one was free:

- **Next waits.** Next validates only the fields the reader holds, so on a gated wizard it is disabled while the step being left is still withheld, and it validates that step's fields once they arrive. A step further ahead never holds it, and a wizard with no gate (`skippable()`, or outside a form) holds nothing.
- **The reveal is free.** A step arriving with an error already in the bag gains fields in its region, so `useConcealedErrors()` marks it and reveals it with no new code. A test pins it.
- **The submit needs nothing.** ADR-0103's hold waits for every withheld container, so the fields of a step the reader skipped past are part of what is sent.

One fixture added, pre-flagged and generated from the builder's own output: `nodes/wizard-step-withheld.json`.

### Ladder 2. Table query scopes

`Table::modifyQueryUsing(Closure)` appends a scope, given `query` and `isResolvingRecord`. Every read of the table's own query starts at one private accessor, `scopedQuery()`, which clones the query and runs the scopes in order. It is used by the rows and their count (and so the summaries and record navigation), the search and the filters, the selection and select all, a reorder, both export paths, and the lookup of one row for its modal (`isResolvingRecord` true). `getQuery()` returns the scoped clone, as v5's does, and reading it twice stacks nothing.

**The grouped scope is one helper.** ADR-0109 wrapped a relationship field's scope as one AND group. That code moved to `Schema/Support/GroupedScope::run()`, and the field and the table both call it. The field keeps its lazy global scope; the table applies the scope eagerly to its clone, which makes an ordering the scope adds the table's base ordering, so a resolved sort replaces it as it replaces any base order.

**Divergences from v5, all toward a closure that cannot do harm.** What a scope adds to the where clause is grouped (v5 applies it ungrouped, so its `orWhere` loosens the whole query). A scope returns the builder it was given or nothing, and a different builder is refused naming the closure (v5 carries on with whatever it returns). And a scope on a table with no query to narrow, `records()` as an array or a closure, is refused when the table is built (v5 ignores it).

## What was built

**Core.** `Table/Concerns/HasRecordActions.php` (the walk and the rerun), `Table.php` (`hiddenActionKeys()`, the seams), `Table/Concerns/HasQuery.php` (`modifyQueryUsing()`, `scopedQuery()`, `requireScopedQuery()`), `ResolvesSelection.php` and `CanReorderRecords.php` (their seams), `Schema/Support/GroupedScope.php`, `Fields/Concerns/InteractsWithRelationship.php` (delegating), `Actions/MountedItem.php` (`assertFlagsHold()`), `Concerns/HasItemChrome.php`, `Wizard/Step.php`, `Form.php`, two lang keys, and the fixture above.

**Renderer.** `table/OrielTableRowActions.vue` (`withoutHidden()`), `OrielWizard.vue` (the placeholder, `awaitingStep`).

**Playground.** The users table hides "Deactivate" on the workspace owner's row alone (its submenu then drops whole); `/oriel-item-actions` gains a fixed roster with Copy, Drop and First; `/oriel-wizard-deferral` (a wizard whose Billing step defers, with its request, controller and route); `/oriel-table-scope` (a table scoped to active projects).

## Adversarial review

An Opus reviewer was told to refute members 1 and 2 by execution, read only, probes kept out of the repositories. It found:

- **F1 (medium, introduced).** Keyed identity counted only for removals, so a list could gain a record, or lose an unsaved row, and still pass; a duplicated held key hid a removal. Fixed red first: keys are a multiset, and keyless rows count in both directions.
- **F2 (medium, a docs claim).** The check is not a trust boundary, because the held list is what the client posted. Stated in the ADR and the docs above.
- **F3 (medium, pre-existing since ADR-0118).** A member of a group that hides itself per row, where the member reads nothing, can be mounted for a row the group hides, because the member names no row and so the chain check is not reached. Not fixed: the member would have to name its row on the wire, which is a wire change, and what the mount answers is the member's own schema, the same for every row. Filed.
- **F4 to F7 (low).** A `null` row, or a scalar row in a plain repeater, passes `fillState()` (filed with the disabled and hidden field fills ADR-0119 already filed); keys compare as strings, so `5` against `'05'` is a false refusal (documented); the same action instance in two groups reports two actions sharing a key (accepted, it is true of the wire), two actions sharing a key that neither reads the record for are not refused (filed), and the presets now collide by design when `DeleteAction` is both inline and in a group (breaking for such a table, pre-1.0); a hand-rolled client without `Accept: application/json` gets a redirect (documented).

Clean: the whole grid of `addable` and `deletable` (false, closure, both, neither) against a plain, table, simple and builder list for grow, shrink, swap, reorder, duplicate and empty; keyed reorder and edit; a dotted field name; 5000 rows in about a tenth of a second; `_hiddenActions` for a keyed group, a button group with a submenu, a group whose only member hides, a group with its own condition, a flattened nested group, a statically hidden member beside a record member, `visibleForRecord`, the presets, and a table in a row modal; every renderer reader of the key goes through `OrielTableRowActions`.

One process note. The reviewer ran while this session's mutation checks were briefly editing `Table.php`. Its findings are all consistent with committed behaviour, and F1 and F3 were re-derived here from source and tests rather than taken from its output.

## Mutation checks

Named in advance, faithful, against committed work, each file restored from a byte backup with its hash checked, a pattern and a real line number each time.

**0b.** The assertion moved to registration time (removed from `resolveProps()`, added after the push): the three new cases red, the four existing ones green.

**Member 1, core (10).** The descent into a visible group; the `continue` after naming a hidden group; the static `isVisible()` skip; the `hasRecordVisibility()` short circuit; the duplicate count; the null-key refusal; the flatten's descent; the serialization rerun; the push-time call. All killed except the `hasRecordVisibility()` short circuit, which is a performance gate and output-equivalent (`isVisibleForRecord()` is true for an action that asks nothing per record), argued. The serialization rerun and the push-time call are redundant layers for an unkeyed member reached by the push; two pins, the late-chained member and the refusal at declaration, killed each alone. The server's row-level refusal in `Page.php` survived until a test put a member the row keeps inside a group the row hides.
**Member 1, renderer (3).** No recursion, the filter inverted, and the unkeyed guard removed. The first two killed; the third is a type guard, equivalent at run time (`includes(undefined)` is false).
**Member 2, core (18, five of them the multiset round).** The grow and shrink count comparisons, the keyless comparisons, the key multiset comparisons in each direction, the multiset counting itself, the two flag calls given no context, the two flags swapped, the create inference (no record, not existing, just saved), the key cast, and the call itself. Three survived the first round (the count comparison for keyed additions, the deletable context, the just-saved inference) and each became a test.
**Ladder 1, core (3).** The exemption removed, the surface check removed, the exemption widened to every surface: all killed. **Renderer (6)**: the placeholder off, the Next attribute, the early return, the gate condition, the withheld read, the current step index. The early return is a layer beside the disabled attribute; removed together, killed. The gate condition survived until a test put a skippable wizard on a withheld step.
**Ladder 2, core (12).** The scope loop, the same-instance check, the rows and search seam, the record flag, both export seams, the two selection seams, the reorder seam, the grouping, the no-query refusal, `getQuery()`. Killed except: the export fallback, which is unreachable (the search path returns null only when the accessor does, which the guard above already refused), and the export selection query, which is a layer beside the scoped selection keys; the two removed together turn the export test red.

**Served proofs, where the browser is the layer.** Each renderer mutant was built into the renderer and the playground, and the served bundle was fingerprinted from the manifest's own files against a fresh base (`c665c6df3248`): the member recursion turned the owner row test red under `41d8841d5158`, the placeholder turned all five wizard tests red under `c99536370a25`, and the Next attribute turned two red under `3a1c3f12445b`. Each restore returned the base fingerprint and green. A core mutant (`assertFlagsHold()` removed) turned the roster browser tests red through the symlink.

## Rule 6

Clicked live on `https://oriel-playground.test/`, through agent-browser, with the session's token.

- **Member 2.** On `/oriel-item-actions`, Copy on the roster answered 422 and Drop answered 422, each painting its message under the field with the list unchanged and the page not navigating; First answered 200 and moved Grace above Ada. The same Copy request posted off-browser with no token answered 419, the control that CSRF is on the route. Nothing is stored.
- **Ladder 1.** On `/oriel-wizard-deferral`, Next on the account step answered 204, the Billing step's follow-up answered 200, Next on Billing with no card answered 422 and painted the message and the step's marker, with a card answered 204, and the submit answered 200 with its toast. All carried the token.
- **Member 1 and ladder 2** are reads and touch no disabled middleware. The dev database holds no workspace owner row, and creating one is a database change this session may not make, so the owner row's menu was viewed through the Pest browser layer's screenshots (dark, with "Danger zone" gone and Edit and Send reminder kept; light, the other row's menu with it). The database was not changed: the item actions store nothing, the wizard's submit flashes a session notification, and the sqlite session file is what moved.

## Process notes

The lazy browser baseline ran once, in light mode, after the renderer source for member 1 was committed but before any bundle was rebuilt, so it served the base renderer against a core that already carried members 1 and 2: 943 tests, 937 passed, 6 skipped, the verifier holding seven documented exceptions over 439 scans. A dark baseline was not taken. The final pass runs both modes at the final heads.

## Divergences from v5

- A group member's visibility is asked per row on the server and named on the row, where v5 asks each member as it draws.
- Row action keys must be unique across a table's members, and a member that varies by record must carry one.
- An item action's answer is held to `addable()` and `deletable()` against the list the request carried.
- A withheld wizard step loads when the reader arrives, and Next on it waits for the fields, where v5 validates the live tree server side.
- A query scope is grouped, must return its own builder or nothing, and is refused on a table with no query.

## Filed, not built

- **A member of a group that hides itself per row can be mounted for a row the group hides** (S, F3, pre-existing since ADR-0118). It needs the member to name its row on the wire.
- **`fillState()` passes a `null` row, and a scalar row in a plain repeater becomes `null`** (XS), beside the filed hidden and not dehydrated field fills.
- **Two actions sharing a key that neither reads the record for are not refused** (XS), though `Page::reactiveModalActions` matches by key.
- **An item action answer against `maxItems()`, `minItems()`, `cloneable(false)` and `reorderable(false)`** (S each). A reorder is not told from an edit without an identity, and the counts are the submit's rules.
- **Repeater-item and Builder-block deferral** (L, one build), unchanged.

## Amendment (2026-09-30, the security audit refresh): F3 closed, and what its review found

The filing "a member of a group that hides itself per row can be mounted for a row the group hides" (F3) is closed.

**Cause.** `Page::actionScope()` fetches the row a request names only for an action that names its row on the wire, and a member that reads nothing did not. With no row, the walk that asks each group above the action, and the action, whether they are visible for that row was skipped, and the page answered the member's own modal. The filing said the fix was a wire change. It was not: the wire already carries the row an action names as the `record: '{key}'` placeholder the renderer substitutes per row (`substituteRowActionKey`), so no protocol vocabulary, schema or fixture changed.

**Fix.** `Action::asksRow()` and `namesItsRow()` now also answer true when a group around the action, at any depth, is hidden per row by a condition of its own (`ActionGroup::hidesPerRow()`, reached through a back reference the group sets when a table marks it asked per row). Everything downstream already keyed on those two answers, so the row is named, the children are withheld until the round trip returns, and the walk runs. An action drawn in an opener's modal now reads whether its opener asks a row when asked rather than when the table registered it, so a condition chained onto a group after `recordActions()` still counts (review F2).

**What changed for an author, stated because the review asked for it to be.** A member with a form, or a formless one that mounts, inside a group that hides per row now draws its modal after a round trip, like any action that names its row. And such a member must carry a `key()`: without one the page refuses to render, with the existing message that an action fetching its row's record needs a key. That is BREAKING for a table that had a keyless form member inside such a group, and the message names the fix. Pre-1.0 and loud, so it ships.

**Review (Opus, read-only, by execution, each probe beside a kept-row control, introduced against pre-existing decided by rerunning on a copy of the tree before the change).**

- Clean: groups three levels deep with the condition on the outermost, middle or innermost group; `hidden()` as well as `visible()`; a nested footer action and a formless mounter under a member; an inner table in a member's modal with `outerRecord` for the hidden outer row, omitted, or a kept row; forged row keys (omitted, empty, array, unreachable); a group hiding only through its members; header and page level groups; the same action in two groups (the page refuses to render it, so nothing reaches the back reference).
- **F1 (medium, introduced): the BREAKING change above.** Recorded, not reverted.
- **F2 (medium, pre-existing): a group's condition chained after the table registered it leaked nested footer actions**, because whether an opener asks a row was read once at registration. Fixed red first by reading it when asked. The same snapshot still decides `Table::drawnInRowModal` for a table drawn in a modal (filed, L18 in the audit).
- **F3 (low, pre-existing): a member pinned with `record()` ignored the group's condition.** Fixed red first in `namesItsRow()`.
- **F4 (medium, pre-existing, filed S): `visibleForRecord()` and `hiddenForRecord()` on an action do not gate the mount**, because `asksRow()` reads `visible()` and `hidden()` only. Widening it was tried and reverted: four existing tests expect such an action's modal drawn whole, and a relation manager row action with a form and `hiddenForRecord()` would refuse to render, since a manager's table has no page endpoint to fetch a row from. Filed as M8 in the audit; it needs a design for tables no page serves.
- Info: a row key of `1 OR 1=1` resolves to row 1 through a bound parameter on SQLite (not a bypass).

**Tests.** `tests/RowGroupKeylessMemberMountTest.php`: 9 tests (seven mount datasets including the nested, late chained and pinned shapes, a kept row control, and the wire pin). Mutations: removing the group clause of `asksRow()` turns 6 red; the review's shapes are the datasets for the other two. The playground demo `/oriel-row-groups` carries a Feature test (the row's wire and the mount, 2 tests) and a Browser test (axe in both modes, and the request the client makes names the row, 3 tests).

