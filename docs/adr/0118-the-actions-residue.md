# ADR-0118: The actions residue

Status: accepted

Date: 2026-09-29

## Terms used in this record

- **A row modal**: the modal of a table row action, serialized once per table with the `{key}` placeholder where the row's key goes (ADR-0114).
- **An opener**: an action whose modal draws another action. **The row action** is the table's own, the root of the chain; the openers inside its modal are **intermediate openers**.
- **A pinned opener**: an intermediate opener holding its own `record()`.
- **The lineage**: what an action drawn in a row modal knows of the openers above it, taken as the row action registers, before any page binds a row: whether an opener draws it, the record the nearest pinned opener lends in place of the row, and whether anything above it is asked its visibility against the row.
- **Naming its row**: an action carrying `record: '{key}'`, filled with the row's key by the renderer, so every round trip it makes names the row; it is withheld until the page answers it (ADR-0102, ADR-0116).
- **The outer row**: for a table drawn inside a row modal, the row of the table around it.

## Context

The actions close-out (ADR-0116, ADR-0117) carried three members of `Nested action parent data` named, and filed five items from its reviews. This session built all eight as one bundle, the row's three first, since closing the row was its reason.

## Research decay: Filament v5, re-derived

v5.9.0 (`222ece3`) is still the latest stable tag by `git ls-remote` on 2026-09-29, read from a fresh clone; nothing below moved since the close-out read it.

- **The lend.** `prepareModalAction()` hands a nested action its parent's record unless it holds one, `->when(! $action->hasRecord(), fn ($action) => $action->record($this->getRecord()))` (`packages/actions/src/Concerns/CanOpenModal.php:464-476`), and `prepareModalActionGroup()` does the same for a group and its entries (`:478-501`). A parent's record is its own, else its parent's, else the table row the chain was mounted from.
- **Records before visibility.** `mountAction()` resolves the mounted action, record and all, before `isDisabled()` asks `isHidden()` (`InteractsWithActions.php:151-165`), so an intermediate opener's visibility always reads the record it was lent.
- **A confirmation's body.** `action-modal.blade.php` draws `getModalContent()` (`:65`) and `getModalContentFooter()` (`:79`) and the footer actions (`:16`) for every modal, a confirmation (`:alert`) included.
- **A grouped action's shortcut.** `toGroupedHtml()` (`packages/actions/src/Action.php:1087-1119`) passes the key bindings to the dropdown list item, which binds `x-mousetrap.global` and clicks itself (`packages/support/resources/views/components/dropdown/list/item.blade.php:65-67`); the panel stays in the DOM while closed.

## Decisions

No checkpoint: every member was sized and grounded by the records that filed it, and each one's shape follows v5 or refuses on a stated ground.

### Members 1 to 3: the nested row closed

**The lineage, at registration.** `Action::placeholderScope()` takes the opener that forwards it (and a group forwards its own opener to its entries), and each drawn action snapshots its lineage then, since the page later binds a row to the action it answers and a lazy walk would read that binding as a pin.

**Member 1, a pinned opener.** What a pinned opener's modal draws takes its record in place of the row, at every depth, and names no row; a `records()` table no longer refuses it, since it fetches nothing. On the page, an action's record is its own, else the nearest opener's own, else the row, v5's order.

**Member 2, an intermediate opener's visibility.** The page now fetches the row first, then lends every component after the row action the record its drawing lent it (`lendAlong()`), and only then asks visibility. An action under anything asked its visibility against the row, an opener, a layout, a group, or the action's own `visible()`, names its row on every round trip, so the page can ask that component again. What cannot be lent is not guessed at: the round trip never lends a record the drawing did not.

**Member 3, the outer row: the one protocol bit.** A table drawn in a row modal carries `record: '{key}'` on its own node when any of its row actions names its row. The outer row's existing substitution fills it, since that substitution already fills `record` on every node it walks, so the falsifier did not fire and the member stayed S-M. The table hands that key to each of its rows' actions that names its row as `outerRecord`, and the modal, its form's round trips, its answer's nested actions and the mount pass send it beside `record`. The page requires it for such a fetcher, finds it through the outer table's own query with the reader's search and filters, asks the outer row action's record visibility of it, and lends it to what that row's modal draws on the way to the inner table. One fixture added, pre-flagged: `nodes/action-modal-table-names-row.json`.

**Trust.** `outerRecord` is reader input, as `record` is. It rides the same CSRF-bearing POST, adds no route, and can only name a row the outer table's query reaches and its row action is visible for, which is what a real click can reach. A forged outer row for a finished task, a missing one and an unknown one each answered nothing live, beside the real one answered.

### Member 4: an orphan `savesForm()`

The orphan is an action carrying `savesForm()` with no form around it at all: the renderer finds no form to commit, and the form's coherence check counts only the triggers inside it. `Action::saveTriggerOutsideForms()` walks a page's roots as the page reaches actions, through layouts, groups, a table's actions and a value's own action (a column's, an entry's, a stat's), never into a form, which answers for its own, or into an action's modal, which already refuses one. The envelope and each region refuse it by name; a region drawn inside a form is exempt, and its placement is read only once an orphan is found.

### Member 5: a confirmation's body

The shared confirm dialog draws the confirmation's content, content footer and footer actions, v5's order, from a button, a group item, a bulk action and the bulk menu. A confirmation withheld until it names its row draws them off its mount pass's answer, filled with its row's key. The confirmation is a link in the parent chain, as a modal is, so what its body draws carries its key and sealed arguments.

### Member 6: a group item's shortcut

Each item of a group, submenus included, answers its binding as selecting it would, menu open or closed. A disabled item answers nothing, and no item answers while the group's request is on its way or its confirmation is open.

### Member 7: a withheld modal's static refusal

The refusal of a non-action in a modal's content asking for `$parentAction` reads closures only, so it runs before the withholding branch for every modal, a withheld form, a formless mounter and a confirmation alike. No discriminator was needed: it never read the record. The other refusals `prepareModalScope()` holds guard an unwired modal, and a withheld modal is always wired; a withheld modal's children still refuse what they refuse when they are drawn, which is withholding's premise rather than a gap.

### Member 8: a url read off the action

R3-3's widening refused by parameter type and caught closures that read only their record (R4-2), so it was reverted. The refusal now measures what it guards: the url the action seals against the url it draws with its arguments cleared, which is what its handler rebuilds. A difference, or a url that cannot be drawn without them, is refused, by whatever path the closure reached them: by name, off the action or `$component`, or through `use`. A closure that asks for `$arguments` but draws the same url seals, which the name-based refusal wrongly refused. The url closure runs once more per node, three times in all; the arguments are restored in a `finally`.

## What was built

**Core.** `Action::placeholderScope($scope, $opener, $pathAsksRecord)` with the lineage (`drawnInModal`, `openerRecord`, `asksLentRow`), `lentRecord()`, `asksRow()`, `answering()`, `namesItsRow()`, `argumentlessTarget()`, `saveTriggerOutsideForms()`; `Component::visibilityReadsRecord()`; `Table::drawnInRowModal()`, `namesOuterRow()`, `outerRowFetchers()`, `columnActions()`; `Page::REACTIVE_OUTER_RECORD_KEY`, `lendAlong()`, `outerRowAnswers()`, `rowLevel()`, `regionSitsInForm()`.

**Renderer.** `REACTIVE_OUTER_RECORD`; `substituteRowActionKey(action, key, outerKey)`; the table provides its outer row; `confirmationSlots()`; `OrielConfirmDialog` draws the three slots and provides a parent link; `useOrielHotkeysFor()`.

**Playground.** On a project's task table: "About the project" (pinned to the project) with "Count its tasks" typed to the project; "Follow up" inside the reminder preview, visible for an open task, with "Draft a follow-up"; "Compare projects" in the Edit modal, hidden for a finished task by a `visible()` reading the task it is lent, drawing a table of projects whose "Peek" names the outer task row (a row action first, it widened the task table's actions cell, which a geometry pin on the page measures, so it moved); the reminder's confirmation drawing its content. On the actions page: the grouped "Send test notification" bound to `mod+shift+e`, and the grouped reset drawing a content line and a footer action. Nothing is written by any of them.

## Adversarial review

Opus reviewers probed the build by execution in three rounds, told to refute it: two in the first, one on the record paths and one on the save, seal, confirmation and group paths, then one on each round's fixes. Every finding was confirmed by a probe and re-run red first here before it was fixed, filed or reverted.

**Round one, record paths: five findings.**

- **F1 (high, pre-existing, member 2's class).** An action whose own `visible()` reads the row it is lent was asked with no row: a typed closure took the round trip down, a nullable one answered for a row whose drawing hid it. It names its row now, as what it holds already did.
- **F2 (high, pre-existing).** A layout above a table inside a row modal, reading the outer row, took a non-fetcher's round trip down. A guard answering nothing for a component whose visibility reads a record it cannot be lent was built for it, narrowed in round two and reverted in round three (below); F2 is filed.
- **F3 (medium).** Two tables deep, a row action further out than the one the outer key names, hidden for every row, stopped nothing. Such a round trip answers nothing when that row action asks its record visibility; one asking nothing of its row answers, pinned beside it.
- **F4 (medium, introduced) and F5 (low, pre-existing).** A nested action's record visibility was asked on its round trip, of the row, though the drawing asks it only of the table's own row actions; an own-record action under a row-reading gate could never open. Record visibility is asked where the table draws it now.

**Round one, save and seal paths: two defects and seven smaller items.**

- **S-F1 (high, introduced by member 5).** What a confirmation's body drew carried no parent chain, so a nested handler read its parent as not open and never got its sealed arguments. The confirmation is a chain link now.
- **S-F2 (medium).** A column's, an entry's or a stat's orphan `savesForm()` action was still missed. The walk reaches them.
- **S-F3 (low, introduced).** A region drawn inside a form was refused. It is exempt.
- **S-F5 (low, introduced by member 6).** A second item's binding under an open confirmation swapped the item being confirmed. The group's bindings are silent while it is open.
- **S-F8 (nit, introduced by member 8).** A url that changes between calls was refused as reading the arguments. The message names both.
- **S-F9 (nit, recorded).** A closure memoising its first result passes the measurement; its seal still binds to the target, so the handler refuses it with a 422.
- **S-F4, S-F6, S-F7 (pre-existing), filed.** A table inside a form cannot be that form's only save trigger; a binding keeps firing behind an open modal and a second press stacks a duplicate; one binding on every row's action fires once per row. The last two predate member 6, which inherits them from the button.

**Round two, on round one's fixes: two introduced, three smaller.**

- **R2-1 (medium, introduced by round one).** The F2 guard treated a table's header, toolbar and empty-state actions as row actions, so what they draw answered nothing whenever its visibility read a record. It was narrowed to root at a table's own row actions; round three found the same failure one table deeper, and the guard was reverted. The R2-1 pin stays, since the shape answers again.
- **R2-2 (low to medium, introduced by round one).** The refusal two tables deep read a row group's aggregate record visibility, so a sibling asking its row blocked a chain through a row action asking nothing. It asks the action on the chain.
- **R2-5 (low, introduced by round one).** The confirmation's link was never registered as open, so a fill effect naming it logged the host's warning. It is registered while the dialog is open.
- **R2-3 (low, pre-existing), filed.** A row action's own `visible()` reading `$record` is asked with no record where the table draws it and against the row on its round trip, since the page binds the row first (ADR-0114's R2-2). A third change at that binding is the N2 precedent's line, so it is filed.
- **R2-4 (low, pre-existing), filed.** An orphan `savesForm()` in a `RepeatableEntry`'s item schema is not reached, since the item schema is not a child; and a cell's `savesForm()` inside a form's table or infolist is not counted by that form's coherence check, S-F4's twin.

**Round three, on round two's fixes: one finding, and the N2 precedent.**

- **R3-1 (low to medium, introduced by round one).** A table's header, toolbar or empty-state action drawn inside another table's row modal, under a layout reading the outer row, answered nothing, so its live fields froze: the F2 guard counted the layout as lent while the round trip named no row to lend it. The guard had been created in round one and narrowed in round two, so by the N2 precedent it got no third patch: it is reverted, its narrowing with it, and F2 is filed with R3-1. What held: a row-level group before the row action, an empty-state action, a pinned row action, a row action in a table inside a header action's modal, one action registered by two tables (refused at build), and on the renderer the confirmation's open link through unmount, a footer request in flight, two confirmations at once and the group's one dialog switching items.

## Found in passing

- **A confirmation opened alone fails the axe gate (pre-existing, filed).** Scanning a group item's confirmation open raised `aria-hidden-focus` on the page chrome; a row's Delete confirmation, untouched by this session, raises the same. The gate's focus-trap exception applies only while axe's modal-open heuristic fires, and it does not count a lone `alertdialog`. Member 5's body is scanned in both modes over the task Edit modal, where the heuristic fires.
- **A modifier adding modal content after registration gets no lineage (pre-existing, recorded).** `modifyUngroupedRecordActionsUsing()` runs after `placeholderScope()`, as it did for the placeholder rules.

## Mutation checks

Named in advance, run against committed work, each file restored from a byte backup and its hash checked against the original; all 28 killed, each by the targeted tests rather than a parse failure. One of them, "an unlendable visibility guessed", tested the F2 guard, which round three then reverted. Core: the opener's record ignored, the names-row gate dropped, no lend along the chain, the lineage never asking the row, the action's own visibility not counted, the table never naming the outer row, the outer row never required, record visibility asked of every nested action, an unlendable visibility guessed, the further row not refused, the orphan never found, cell actions not walked, the region's placement ignored, the parent-reader refusal skipped at build, the url drawn with the arguments, and the arguments not restored. Renderer: the substitution, the mount pass, the form round trip and the answer's substitution each dropping the outer row, the table providing none, the confirmation's content not drawn, its withheld answer ignored, its chain link missing, the button dropping its answer, the group's bindings never answering, answering under an open confirmation, and a disabled item answering. In the browser, with both bundles rebuilt, the substitution dropping the outer row turned the Peek pin red; served proof by `dist/index.js` hash, `bdfc372ccf0af544` fresh, `5fd95d06fb5d333e` mutant, `bdfc372ccf0af544` restored.

## Rule 6

Every new POST path was clicked live on `https://oriel-playground.test/` through agent-browser. "Count its tasks" sent its mount pass with no `record` (200) and answered against the project, "Wire protocol v2 has 14 tasks." "Draft a follow-up" sent its mount pass naming row 7 (200) and opened. The reminder's confirmation drew its content off its mount pass naming row 7 (200). "Peek" sent `record: "1"` beside `outerRecord: "7"` (200), clicked in both placements, first under a "Compare projects" row action and then inside the Edit modal; replayed with a valid CSRF token, the outer row 7 answered, and a finished task's row 5, no outer row and an unknown one each answered nothing; the same request with no token answered 419 off-browser. The grouped binding `mod+shift+e` posted the notification once (200) with its menu never opened, and the grouped reset's confirmation drew its content and footer action and was declined. The live task and project rows read the same before and after (`md5` over both tables).

## Amendment 2026-09-29: the nested-table defect fixed, the lone confirmation diagnosed, the filed five

The session after this record took its filed defect (F2 with R3-1) as its floor, with its own adversarial review, diagnosed the lone-confirmation axe finding before touching anything, and took the five filed small items on a ladder.

### Research decay

v5.9.0 (`222ece3`) is still the latest stable tag by `git ls-remote`, read from a fresh clone. v5 has no nested table inside one component: `EmbeddedTable::make()` returns a Livewire component (`packages/schemas/src/Components/EmbeddedTable.php:15-19`), which is handed the outer record as state (`packages/schemas/src/Components/Livewire.php:91-95`), so every action of an embedded table carries the outer row. v5's `x-mousetrap` directive, bundled from `@danharrin/alpine-mousetrap` into `packages/panels/dist/index.js`, answers a binding only when no `[aria-modal="true"]` element is visible or when the open one contains the bound element, and the button and grouped item bind it at `packages/support/resources/views/components/button/index.blade.php:112` and `dropdown/list/item.blade.php:65-67`.

### The defect, fixed at registration

**The cause.** The page lent the outer row only to an action naming its row (`Page::actionScope`, through `outerRowAnswers()`), and a row action of the inner table that fetched nothing named none, so a layout or opener above the inner table reading the outer row was asked with no record: a reader typed to the record failed the round trip with a `TypeError`.

**The fix.** An opener in a row's modal that asks the row flags the table it draws, and that table's row actions carry the flag as `asksOuterRow`, inherited by what their modals draw and forwarded by groups, including row actions pushed after the table was placed. The bit names the row only for an action that re-evaluates already (a live field, a hook, a state closure or a mount), so a static-form action stays drawn inline and unkeyed: naming it would have required a `key()` it does not have today, which is a shape that works and would have started throwing at build. The page also lends each segment between tables what the drawing pinned, with no row, which covers a pinned opener above a layout reading its pin. No wire bit is added and no fixture changes: the existing `record: '{key}'` newly appears on those row actions and on their table, and the renderer already fills `record` and `outerRecord` for it.

**The boundary, from the review.** The flag is set only one row modal deep and only for a table a query backs (a `tableInRowModal` bit tells a table's row actions that their table sits in a row modal, and they flag nothing below). Two row modals deep, and under a table fed by `records()`, the row actions keep their earlier behaviour, so a reader typed to the outer record still fails there. That remainder is filed.

**The cost, recorded.** A row action newly named this way is withheld until its mount pass answers, one round trip before its modal shows its form, as a nested action naming its row already is (R4-3).

### Adversarial review, two rounds

Opus reviewed the fix by execution, told to refute it, at the depths this seam had already failed at: one table and two, header, toolbar and empty-state actions, an opener, a layout and the action's own `visible()`, pinned openers, forged keys, registration order, and the page-side lend.

**Round one: two introduced findings, fixed.**

- **R4-1 (medium, introduced).** Two tables deep, with the outermost row action asking its record visibility and a layout over the innermost table reading the middle row, a live action named only by the new bit went through the outer-row lookup, whose refusal of a row further out answered nothing on every row, so its field froze. Fixed by the depth boundary above.
- **R4-2 (low to medium, introduced).** An inner table fed by `records()` drew a named row action into its fetchers, so the outer modal refused to open, with a message claiming fields that read `$record`. Fixed by the query boundary above.

**Round two: one finding, filed.**

- **R5-1 (low, a gap no worse than before).** A table whose `query()` is set after it is placed in the row modal reads as fed by nothing when it is flagged, so it never takes the flag and keeps the earlier behaviour. A third change to this fix is the N2 precedent's line, so it is filed.

**What held, by probe.** One inner table deep under a typed and a nullable layout, an intermediate opener and a group, for a live action, a hook, a mount, a confirmation, a group of row actions and actions nested in their modals: each named and answered for the real outer row, and nothing for a closed one or none. The inner table's header, toolbar and empty-state actions under a nullable reader still answer (the R2-1 and R3-1 shapes). Pinned openers, a layout reading the pin and one reading the outer row above it. Forged keys: a row the outer query excludes, a row the outer row action is hidden for, an unknown, an empty, an array and a missing outer key each answered nothing. `modifyUngroupedRecordActionsUsing()`, a reused action and one table in two row modals (refused at build, as before). A table in a header action's modal or a page-level modal is never flagged. The page-side lend lends only what the drawing lent. The full suite, the fixtures and the renderer's tests stayed green.

**Filed, not built.**

- ~~**Two tables deep, a layout over the middle table reading the outermost row.**~~ **CLOSED 2026-09-30 (the amendment below): it answers nothing.** This is the refused edge the row already names, and it fails with a `TypeError` rather than answering nothing, for a fetcher and a non-fetcher alike. Answering nothing would be a third change to the loop F3 and R2-2 already changed.
- **A header, toolbar or empty-state action of the inner table under a reader typed to the outer record** fails the same way (size M). v5 hands the embedded table the outer record, so every one of its actions carries it; Oriel would need a new wire bit for those actions, a renderer fill and a page branch.
- **The remainder above** (two row modals deep, or a `records()` table) and R5-1.

### The lone confirmation: an axe heuristic misfire, and the recorder's

**Diagnosed first, in Chromium, on the live site.** With a row's Delete confirmation open alone, Tab and Shift+Tab walks stayed inside it at every step, programmatic focus on four aria-hidden chrome nodes was reclaimed at once (after a tick and after 100ms), and a click on the chrome was covered; the positive control, the same focus with the dialog closed, landed on the chrome. The trap holds, so there was nothing for a repair of the vendored dialog to fix.

**The filed cause was wrong.** axe raises the same `focusable-modal-open` check over a lone `alertdialog` as over a `dialog` (30 chrome nodes against 26, the same check id). What did not count the lone confirmation was the page recorder: its `modalOpen` selector omitted `role="alertdialog"`, so the gate's focus-trap exception, which requires `modalOpen`, did not cover the scan. The selector counts it now, the exception's mechanism and falsifier are corrected, and `OrielLoneConfirmationTest` scans a lone confirmation and asserts the trap, with its positive control. No new exception was written.

### The filed five

- **S-F4, fixed.** A form's coherence check walked only children and slots, so a `savesForm()` action on a table inside the form, on an entry's own action or in a repeatable entry's item schema was refused as nothing triggering it. One walk now serves the count and the orphan check: a component's action-search children, a table's column actions, a value's own action and a repeatable entry's item template, which stays out of `actionSearchChildren()` because a reactive path cannot run through a per-item clone.
- **R2-4, fixed with it.** An orphan `savesForm()` in a repeatable entry's item schema is refused, and a cell's `savesForm()` inside a form counts as its trigger.
- **S-F6, fixed.** A binding answers only when no modal is open or the topmost open dialog or alert dialog contains its trigger, as v5's directive does; a click-through modal leaves the page live and a popover is not a modal. A press held back is not prevented, so the browser keeps the chord.
- **S-F7, carried, named.** One binding on every row's action fires once per row. No row is the honest one for a page-wide chord (v5's last-bound-wins picks one arbitrarily), so the fix is a build-time refusal of `keyBindings()` on a table's row actions, which turns an accepted shape into an error: a BREAKING option for the maintainer, not a build.
- **R2-3, carried, named.** A row action's own `visible()` reading `$record` is asked with no record where the table draws it. A refusal at the table's draw would leave the page's binding seam alone but turns an accepted, always-wrong shape into an error, and v5's per-row reading needs a wire change; both are the maintainer's election.

### Mutation checks

Named in advance and run against committed work, each file restored and its hash checked. Core, all killed by their targeted tests: a root ignoring the bit, the flag without `asksRow()`, the flag without the path's own ask, the pin exclusion dropped, no re-scope when the table is placed, a pushed row action not flagged, no lend of the segment between tables, the bit counted without a re-evaluation (the unkeyed static-form pin, whose failure is the build's own `has no key()`), `namesItsRow()` without the bit, nested actions not inheriting it, and for the boundary, the depth bit dropped, the query check dropped, the re-scope not passing the depth bit and nested actions not inheriting it (which survived until a nested middle shape was added). The save walk: column actions, the item template and value actions each dropped, and both checks reverted to their old walks. Renderer: the modal check dropped, containment ignored, the click-through filter and the popover filter each dropped. In the browser, with both bundles rebuilt, dropping the modal check turned the new shortcut pin red on the request it asserts, `dist/index.js` `5ba8f9fd` fresh, `b8756f97` mutant (one request to the notification route behind the modal), `5ba8f9fd` restored; and switching the outer-row flag off in core turned the new pitch pin red on its unanswered field. The recorder's `alertdialog` dropped turned the lone-confirmation scan red on the gate.

### Rule 6

Clicked live on `https://oriel-playground.test/` through agent-browser. In a project's task Edit modal, "Compare projects" and then "Draft a pitch" on a project row: typing in its live field and leaving it answered the derived field, each round trip naming the project as `record` and the task as `outerRecord` (200). The first click showed its field's Precognition validate posting to a placeholder url and answering 405, so the demo was given its own precognitive route, which answers 204. Replayed with a valid CSRF token as the renderer's partial reload, the real pair answered the action, and a finished task (whose opener is hidden), an unknown outer row, no outer row and an unknown row each answered nothing; the same request with no token answered 419 off-browser. On the actions page, with a modal open, the info notification's shortcut sent no request, and after Escape it sent one (200) and its toast appeared. The task and project tables read the same before and after (`md5` over both).

## Amendment 2026-09-30: the two verdicts executed, the citation corrected

The session after the amendment above took its two carried items (S-F7 and R2-3), each with its verdict already given, and the refused edge it had filed, before building item actions (ADR-0119).

### Research decay

v5.9.0 (`222ece3`) is still the latest stable tag by `git ls-remote`, read from a fresh clone.

**The citation, corrected.** The residue's R2-3 filing stood on `mountAction()`'s range as if it were where v5 draws a row action. It is not: `InteractsWithActions.php:151-165` is `mountAction()` resolving the mounted action and refusing a disabled one, which `isDisabled()` does by asking `isHidden()` (`packages/actions/src/Concerns/CanBeDisabled.php:18-30`), so it reads the record it is handed when a reader opens the action. The site that decides whether a row shows an action is `packages/tables/resources/views/index.blade.php:167-187`, `$reduceVisibleRecordActions`: for each record it takes `getClone()` of each row action, binds `record($record)`, asks `isHidden()` and keeps the survivors, cached by record key at `:189` onward. v5 asks a row action's visibility once per row, at draw time, and that is the reading R2-3 takes.

**S-F7's ground, cited at the sites that do it.** Every row action binds the one shared Mousetrap. The button emits `x-mousetrap.global.<combo>` per row (`packages/support/resources/views/components/button/index.blade.php:112`), and the directive, bundled into `packages/panels/dist/index.js`, binds it through the one `Mousetrap` instance's `bindGlobal` and unbinds by combo on cleanup. That instance's match collector splices out any earlier callback with the same combo (`_getMatches` in Mousetrap's source, minified in that bundle at `m.combo==p` beside `splice(d,1)`), so a second bind replaces the first and a row that leaves the page unbinds the survivors' combo. The residue's filing had this right; the record now names where it is done.

### S-F7: `keyBindings()` on a row action is refused at build (BREAKING)

The verdict was to refuse, and nothing vetoed it. Any row action carrying `keyBindings()`, however it got there (declared, set by `modifyUngroupedRecordActionsUsing()`, or chained after the table was placed) and at any depth inside a group, fails when the table serializes, naming the header or toolbar action and the action inside the row's modal as where the key belongs. The ground recorded is that v5's shape is defective, not that Oriel cannot express it. What breaks: a table that declared a row shortcut, which did not work as written (it fired the last row drawn). Migration: move the key to a header or toolbar action, or into the row's modal, where the action exists once while open. A header action's and a row action without a binding are pinned beside the refusals as positive controls. The Action trigger chrome cell and the actions page say so.

### R2-3: a row action's own visibility is asked per row

**The wire shape is the one that exists.** A row action already hides per row through the reserved `_hiddenActions` row key, holding the keys of the row actions that row hides (ADR-0080). R2-3 needed no new wire bit: an action or group whose own `visible()` or `hidden()` reads `$record` is now decided per row and rides that key, so the size held at S-M and nothing is pre-flagged in the fixtures (the key's shape is pinned by `nodes/table-soft-delete.json`).

**What changed.** A table marks every row action, and every entry of a group, as asked per row when it is registered. `Component::isVisible()` leaves a condition that reads the record out while no record is lent, and `recordConditionsHold($record)` asks exactly those conditions of a row. `hasRecordVisibility()` counts them, so the table's row walk (`withHiddenActions()`), the page's refusal of a row further out and the group's collapse (a group hides for a row when its own condition or every member says so) all see them. A record-reading condition on a row action that carries no `key()` is refused at registration by the same guard `visibleForRecord()` already meets ("a row names the actions it hides"), which turns a shape that could only fail (a typed reader raised a `TypeError` where the table drew it, a nullable one was asked with no record) into a build error.

**Its round trips name the row.** A row action asked per row answers `asksRow()`, so what it draws that re-evaluates names its row and the page asks the row action's visibility again against the row the request names, as it already does for an opener's. A static-form action makes no round trip and names nothing.

**Boundary, carried.** A group's member hidden for one row inside a group that stays visible is not hidden individually: the renderer matches `_hiddenActions` against the row actions and groups at the top level only, for `visibleForRecord()` today as for `visible()` now. Filed below.

### The refused edge answers nothing

A round trip that needs a row further out than the nearest outer one (a layout or an opener between two outer tables, reading the outermost row, above a table two row modals deep) failed with a `TypeError` for a fetcher and a non-fetcher alike. It now answers nothing, as F3 already did for a row action that asks its record visibility there. `Page::readsBeyondOuterRow()` walks the segments between the tables further out than the nearest table's outer one, after each segment's row action, and refuses a component that reads the record when no pinned opener before it lends one. A pinned outer row action is the positive control: it lends its record, the layout is asked, and the request answers.

### Filed

- **A group member hidden for one row (S, pre-existing since ADR-0080).** `_hiddenActions` names the top-level row actions and groups only, so `RestoreAction` inside a group beside `DeleteAction` draws on a live row, and a member with `visible($record)` does the same. v5 asks each member's visibility when it draws the group (`packages/actions/src/ActionGroup.php:475` and `:486`, over the group's `getActions()`). Fix direction: the row key carries member keys at any depth, the renderer filters recursively, member keys refused when not unique across the table.
- **A record-reading `visible()` on a row action's modal footer action stays asked against the lent row, not per row** (unchanged; ADR-0114 R2-2).

## Amendment (ADR-0120): a group member hidden for one row

The filing "a group member hidden for one row" is closed. A member that varies by record is named by its own key on the row's `_hiddenActions`, at any depth, and a group left with nothing is named alone. Keys are unique across a table's actions, groups and members, and a member that reads the record must carry one; both are checked when actions are pushed and again at serialization. The renderer filters the list recursively. One edge the adversarial review found stays filed: a member that reads nothing, inside a group that hides itself for a row, can be mounted for that row, because it names no row.
