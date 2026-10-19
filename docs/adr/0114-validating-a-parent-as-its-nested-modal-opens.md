# ADR-0114: Validating a parent as its nested modal opens

Status: accepted

Date: 2026-09-28

## Terms used in this record

- **A nested action, its parent, the chain**: as ADR-0113 defines them. The chain is every action whose modal encloses the nested action, nearest first.
- **The open pass**: ADR-0113's re-evaluation a nested modal sends its page as it opens, so a default drawn from a parent is right.
- **The mount pass**: the request a nested action that declares `mountUsing()` sends its page when it is clicked, BEFORE its modal opens. The page runs the declaration and answers with either the modal to open or the errors that decline it.
- **Declining to open**: the nested modal never appears; the parent's own fields show the errors.

## Context

ADR-0113 closed the parity row "Nested action parent data" to `partial` and filed its residue at S-M: v5's documented pattern of validating the parent as the nested modal opens, so the errors show on the parent before the nested modal does. ADR-0113 kept `getValidatedData()` off the scope path ("a reactive pass is not where a parent is judged"), so the residue is also a widening of that contract, and its trust story is re-put below.

The checkpoint ran one round. It asked what the reader sees during the one round trip that checks the parent, with a loading state inside an already open modal recommended (S-M). The maintainer elected **"v5's exact feel"** against the recommendation: no modal at all until the check answers, the trigger busy meanwhile. That grows the member to M, because the renderer must post the modal form's first state before the form exists.

## Research decay: Filament v5, re-derived

v5.9.0 (`222ece3`) is still the latest stable tag by `git ls-remote` on 2026-09-28, read from a fresh clone.

- **`mountUsing()` is v5's mount seam.** `CanBeMounted::mountUsing()` stores a closure and `mount()` evaluates it with the schema; `fillForm()` is itself a `mountUsing()` that fills the schema, and the default fills it with its defaults (`packages/actions/src/Concerns/CanBeMounted.php:24-53`). Declaring one replaces the other.
- **A validation failure at mount declines the open.** `InteractsWithActions::mountAction()` pushes the action onto the stack, runs `$action->mount([...])` inside a try, and on a `ValidationException` unmounts the action (`cancelParentActions: false`) and rethrows, so the errors land in the component's error bag under the parent's state paths (`mountedActions.{n}.data.*`), which is where the parent's fields read them (`packages/actions/src/Concerns/InteractsWithActions.php:140-251`, the catch at `:212-215`). The modal is synced open only after the mount returns (`:243`). So the reader clicks, the trigger waits one round trip, and then either the modal opens or the parent shows its errors.
- **The docs name the pattern.** "When it does have a modal, call `getValidatedData()` from `mountUsing()` so that the errors are reported before the nested action's modal opens", with an example that calls `$schema->fill()` because `mountUsing()` replaces the default fill (`packages/actions/docs/02-modals.md:694-741`).
- **`getValidatedData()` is unchanged** since ADR-0113 derived it (`packages/actions/src/Concerns/HasData.php:130-157`).

## Decision

**D1, what the reader sees while the parent is checked: "v5's exact feel".** A nested action declaring `mountUsing()` does not open its modal on click. Its trigger is busy for one round trip, then the modal opens, or it does not and the parent shows the errors.

## The contract

### The declaration

`Action::mountUsing(Closure $callback)`, v5's name. It runs on the page, once per mount pass, before the modal opens. Its closure is handed `$parentAction` (the nearest parent) and `$mountedActions` (the chain, root first, the current action last), each a `MountedAction` as ADR-0113 injects them (by name, or by the `MountedAction` type), and `$record` (the action's record, else the record of the form it sits in). Here, and only here on the scope path, a parent's `getValidatedData()` is offered: it validates that parent's posted state with the parent's own schema rules, exactly as the request path does. What the closure returns is ignored.

Refused at build, by name:

- On an action that is not drawn inside another action's modal on a page. A root action's mount is its fill, and Oriel's fill is `prefill()`.
- On an action with no `schema()`. The mount pass is the modal form's re-evaluation; a nested action without a form validates its parent in its handler, which the request path already paints on the parent.
- Beside `prefill()`, since v5's `fillForm()` is a `mountUsing()` and one replaces the other.
- A closure asking for `$schema` or `$form`: the mount does not own the fill here (field defaults and `prefill()` do).
- A parent in the chain with no key, as ADR-0113 refuses one.

### The mount pass

The nested action's node carries `opensAfterMount: true`. Its click, from a button, a group item or a key binding, does not open the modal. It posts the ADR-0102 re-evaluation to the page: `_oriel_reactive` with the action's key and region (and a row's key where the modal reads its record), the chain under `parents`, the modal form's first-paint state under `state` (computed from the node exactly as the form will seed it), every field under `opening`, and `mounting: true`. The trigger is busy until the answer lands. A mount pass is never a GET.

### The answer

- The page resolves the action and its parents from its own walk and asks visibility of the action and everything around it (ADR-0102's gate), and then, because `mounting` is set, runs `mountUsing()` before the modal's pass.
- **A `ValidationException` from `mountUsing()` declines the open.** The answer is the action node carrying only `mountErrors`: each message under its key, the first message per key as Inertia shares errors. A key `_oriel_parents.{i}.{field}` (`i` the parent's place in the chain, nearest first: the request path's shape) is painted on that parent's own field. The nested modal never opens. The modal's pass does not run, so no field closure reads a parent that has just failed.
- **Otherwise the modal's pass runs** as ADR-0113's open pass does, writing parent-drawn defaults into the opening fields, and the renderer opens the modal drawn from that answer: a default drawn from the parent is right at first paint, and the opened form sends no second open pass.
- A null answer (an action the page cannot see) opens nothing, and a failed request opens nothing and frees the trigger.

### What `mountUsing()` CAN see

- The raw state of every action in its chain, and the validated state of any parent in it that has a key.
- Its record.

### What it CANNOT see or do

- Validated parent data inside the nested modal's field closures. ADR-0113's refusal stands: a closure on a field is not where a parent is judged, and admitting it there is the gap map's recorded falsifier for this member growing past its size.
- Write anything. It has no `$set`, and `fillData()` is refused on the mount and scope paths by name: the write back stays on the request path, where ADR-0113 put it.
- The nested modal's own typed state: the reader has typed nothing yet, so it sees the form's first-paint state.
- Anything on a GET.

### Trust, re-put for the widening

The widening is that the scope path now validates a parent. It stays ADR-0113's trust. The validation runs the parent's own server-side rules over state the client posted and answers only the messages those rules produce for that state, which is the reader's own input judged by rules the parent's submit already applies. The server takes no schema from the client: the page resolves the nested action and its parents from its own walk, and the posted chain supplies state only. The mount pass is the existing CSRF-bearing re-evaluation POST, on no new route, behind ADR-0102's visibility gate, which runs before `mountUsing()`. Any client able to open the page can send a mount pass at will, as it can any re-evaluation, so `mountUsing()` runs on every one and must not write; what it reads is what the nested action's handler could already read.

## Filed, with sizes

- **Checking a parent before a nested modal without a form opens (S).** The mount pass is the modal form's re-evaluation, so a nested action with a confirmation or content only is refused `mountUsing()` and validates its parent in its handler at the click. Building it means wiring a formless action for a mount pass and opening its confirmation on the answer, where `OrielAction.vue` opens it through reka's own trigger today.
- **The row's record for a mount in a row modal's content (S).** Only a row action's footer actions are handed the row's scope, so an action in its content mounts with a null `$record`; the docs say to put it in the footer. Handing content the scope needs the formless-content refusal (`refuseRecordItCannotFetch()`) to read the lent record first, which is what R1 broke.

- **The evaluator hands a class-typed parameter a held value before the container (pre-existing, S).** `EvaluatesClosures::evaluate()` matches a parameter's class against the named values, the record among them, before it asks the container, so a parameter typed with an interface the record also satisfies (`Authenticatable`, `Arrayable`) receives the record. It applies to every Oriel closure; found by this record's review.

## Divergences from v5

- `mountUsing()` runs only for a nested action with a form, never at a root action, and it does not own the fill, so it takes no `$schema`.
- A declined open answers its errors on the answer (`mountErrors`) rather than in the page's error bag: there is no redirect, and errors an earlier visit left in the bag can never read as a decline.
- A message under a key naming no parent field has nowhere to be painted, as in v5, where it sits in the error bag unread; the renderer warns in development.
- A returned mount clears the errors of the modals in the chain, where v5 resets the whole component's error bag.
- The mount pass is an ordinary visit, so it cancels a visit in flight, as ADR-0113's open pass already did; v5 queues its requests.

## What was built

**Core.** `Oriel\Oriel\Schema\Concerns\CanBeMounted` on `Action`: `mountUsing()`, and internally `hasMountUsing()`, `mountErrors()` (runs the closure over the chain, returns null to open or the messages that decline, never an empty set) and `declinedMountNode()`. A declaring action counts as needing re-evaluation and, when its closure asks for a parent, as reading its parents, so the page wires it and it carries `opensAfterMount` beside `readsParent`. `Page::REACTIVE_MOUNTING_KEY` (`mounting`, taken only as a literal `true`); on a mount pass `Page::actionScope()` runs `mountUsing()` after the visibility gate and the record binding and before the modal's pass, over `Page::mountedChain(..., mounting: true)`, whose parents are `MountedAction::forMount()` at their place in the chain nearest first. `MountedAction::fillData()` now refuses by name outside the handler, which ADR-0113's contract already said and its code did not enforce. The refusals listed in the contract are in `CanBeMounted::refuseMountItCannotRun()`, `CanReevaluateModal::prepareModalScope()` (no page wiring) and the page's wiring loop (no enclosing action). The review widened the parameter refusal into a check that mirrors the evaluator's own resolution order (`mountResolves()`): a parameter builds only if the mount's bag names it, a class type comes from the bag or the container, or it has a default or allows null; `$get`, `$set`, `$state`, a `Form` and a model under any name but `$record` are refused by name, and so is a non-nullable `$record` outside a table row. A row's nested action whose mount reads `$record` is withheld until its row is named, as a row modal reading its record is, and still carries `opensAfterMount`.

**Renderer.** The form's first-paint seed moved to `lib/formSeed.ts`, shared by the form and the new `composables/orielMount.ts`, which posts the mount pass from the trigger: the seed nested as the form's own body nests it, the chain, every field as opening, the region the modal will keep. `OrielAction` and `OrielActionGroup` send it for a node carrying `opensAfterMount`, the trigger busy meanwhile. `mountErrors` are routed through ADR-0113's `routeParentErrors()`; any other answer opens the modal through `useOrielModals().open(..., mounted)`, and `OrielModal` starts from that answer as from any re-evaluation answer, so its form skips its open pass. A returned mount clears each parent link's errors, which needed a `clearErrors` on the link.

**Playground.** "Request a review" on `/oriel-parent-data` validates the plan's title in `mountUsing()`; its subject is drawn from the title; its handler judges the parent again and writes nothing.

## Found in passing

- **An action group's form item fetched a prefill it never declared, pre-existing since ADR-0018.** `OrielActionGroup` handed the item's own action url to the modal as its prefill url unconditionally, where a button resolves it through `resolvePrefillUrl()` and fetches only on a declared `prefill()`. No test covered a form item in a group. Measured red first (the item's modal issued a GET to its POST route), fixed to the shared resolver, pinned beside a positive control that still fetches a declared prefill.
- **`fillData()` wrote from the scope path, pre-existing since ADR-0113.** Its contract said the write back existed only on the request path; the method never checked. It refuses by name now.
- **A row modal's own actions kept the row placeholder, pre-existing.** The key substitution walked a row action's children and never its slots, and a record modal's answer arrived with the table's template placeholder in its fields and slots, so an action nested in a row's modal (its footer, its content, or a field's slot) posted to a literal `{key}`. Found by the review below, confirmed at the unit layer, fixed in both places.

## Adversarial review

An Opus reviewer probed the build by execution, told to refute, each finding confirmed with a probe it then deleted; every finding was re-run by hand, red first, before it was fixed.

**Round one: four findings, one medium, and one pre-existing defect.**

- **F1 (medium, introduced).** A mount answer landing after the reader dismissed the parent opened the nested modal alone over nothing, and its submit posted the discarded parent's state. Reproduced in the browser and at the unit layer. The answer is dropped once the trigger has unmounted or any modal in its chain has begun closing, which needed an `isOpen()` on the parent link. The browser pin drives the click and the dismissal from inside the page 300ms apart, because a second driver call waits for the request in flight, which is what made the first version of the pin pass and fail at random against the fixed bundle.
- **F2 (low to medium, introduced).** A nested action whose only record reader was its `mountUsing()` was never handed the row's record, so the row's visibility for that record was not asked before the mount ran, and the row modal around it was withheld for a closure it never draws.
- **F3 (low, introduced).** Parameters were refused by name only, so `Set $set` or `Form $f` built and then failed on every click.
- **F4 (test gap).** Nothing pinned `$parentAction` as the nearest parent rather than the root; a mutant handing over the root survived.
- **F5 (nit).** The refusal for a modal no page draws named the wrong fix.
- **F6 (pre-existing).** The row placeholder, above.

**Round two, on the round-one fixes: one high, introduced by a fix.**

- **N1 (high, from F2's fix).** Counting the mount as the nested action's record reader withholds its fields until the row is named, and the withheld node lost `opensAfterMount`, so the real click opened the modal at once and no check ran. The unit layer stayed green because its record test posted `mounting: true` for a node the real client never sends it for, which is standing rule 9's trap. The withheld node carries the flag, and a renderer pin clicks exactly that node.
- **N2.** An action in a row modal's content slot was not given the row's scope, so its record stayed null; content actions now get it as footer actions do, placeholder validation included.
- **N3.** The parameter check missed unions, intersections and names nothing supplies (`$data`, `$arguments`, `$livewire`); it is an allowlist of what a mount hands over, by name or by type.
- **N4.** The answered fields of a row's record modal kept the placeholder while its slots were fixed; the whole answer is substituted.
- **N5.** The mount was left out of the drawn record readers by value, so one closure both drawn and mounted dropped out; it is left out by its property.

**Round three, on the round-two fixes: one medium, introduced by a fix, and N2 reverted.**

- **R1 (medium, from N2's fix).** Handing the row's scope to the modal's content made a formless content action that reads the lent record refuse at serialization, so the row modal itself stuck on its loading state in the browser, where before the action drew against the record its row modal lends it. The same construct in the footer was already refused. N2 is reverted rather than patched a third time: the content keeps what it had, and the record for a mount in a row modal's content is filed below. Its partial siblings from the same round (content actions inside a group or a layout, and a toolbar modal's content links now validated as placeholders) went with it.
- **R3.** The allowlist refused what the evaluator resolves (a default, a nullable builtin, a service the container builds) and allowed what it cannot (a `Model` under any name but `$record`, which the container builds fresh or fails on). It now mirrors the evaluator's own order: the bag by name, then a class type from the bag or the container, then a default or null.
- N1 was confirmed fixed end to end in the browser: a row's nested action declines on an invalid row modal, painting it, and opens on a valid one with the record reaching the mount.

**Round four, on the round-three fixes: two low findings and a test gap.** The revert was exact (`git diff 1538d6c a4886bd` on `Action.php` shows only the withheld flag), and `mountResolves()` agreed with the evaluator on every probe but these. A non-nullable `$record` on a mount outside a table row built and failed on every click with a `TypeError`; it is refused, naming the nullable type. The rule that a model goes by the name `$record` survived its mutant, since the abstract `Model` in its test was refused by the container check anyway; a concrete model pins it. A variadic whose type allows null is refused although the evaluator would pass it null: left refused, as the safe side of a nit. One finding is older than this record and applies to every Oriel closure, so it is filed rather than patched here: the evaluator matches a parameter's type against the values it already holds before asking the container, so in a row's modal `Authenticatable $user` resolves to the row's record when the record's model is a user.

**What held**, each with its probe: forged chain entries and a sibling root's key were ignored; repeater rows and dotted field names keyed their errors correctly and are never rendered as markup; `mounting: true` on an action without `mountUsing()` ran the ordinary pass; a hidden parent answered null with the mount unrun; positions held through action groups, content slots and three-deep chains; the CANNOT list held (a field's validated read and a field's `fillData()` both refused on a mount pass); a GET to the endpoint is 405; a key binding and a double click send one mount pass; another visit started mid-flight aborts the mount pass and frees the trigger.

## Amendment 2026-09-28: the two residues, built

Both residues this record filed at S were built the same day, together with the gap the N2 revert filed. The parity row stays `partial`, on three smaller members the review found (filed below), and its `getArguments()` member moved to a new row, `Action arguments`, since it rested on a v5 capability no row inventoried. The carried whole-run browser bar was claimed first; its one failure was a race in this record's own browser pin, not in the build (below).

### Research decay, re-verified

v5.9.0 (`222ece3`) is still the latest stable tag by `git ls-remote` on 2026-09-28, read from a fresh clone. The window has not moved since the record, so no per-path diff was owed.

- **v5 mounts every action before its modal opens, form or not.** `InteractsWithActions::mountAction()` runs `$action->mount([...])` for any mounted action (`packages/actions/src/Concerns/InteractsWithActions.php:196-199`), unmounts it on a `ValidationException` (`:212-216`), and syncs the modal open only after the mount returns (`:242`). Whether a modal opens at all is `shouldOpenModal()`, separate from whether it has a schema (`packages/actions/src/Concerns/CanOpenModal.php:700-712`); a bare `requiresConfirmation()` opens one through its default description (`:665-674`). An action with no modal is called straight after its mount (`InteractsWithActions.php:221-240`), so its mount has nothing to gate.
- **v5 hands a nested action its parent's record unless it holds one.** Footer, extra footer and registered modal actions all pass through `prepareModalAction()`, which records the parent and, `when(! $action->hasRecord())`, hands it the parent's record (`CanOpenModal.php:464-476`); groups get the same (`:478-500`). Footer and content are not treated differently. A table row action's own record is resolved once, at the root of the chain, from the row key through the table's query (`InteractsWithActions.php:715-722`), and every nested action resolves through its parent, never the table (`:598-640`).

### Member 1: a confirmation or content modal judges its parent too

The contract's first refusal ("on an action with no `schema()`") narrows to an action with no modal at all: a nested action whose modal is a confirmation or content only may declare `mountUsing()`, and it runs the same mount pass with no form to seed (`state` empty, `opening` empty). The page wires it for the pass alone (`needsReactiveEvaluation()` answers its mount, `reactive()` accepts it), answers the declined errors or the node to open, and tells it nothing about reading its parents, since only a form sends an open pass. In the renderer the confirmation became controlled: the trigger's own toggle, its key binding and a mount pass's answer all open it through one gate, so none can skip the check, and a group item asks the same shared question a button does (`opensModal()` in `composables/orielModals.ts`). Two fixtures pin the new shapes, pre-flagged additions: `nodes/action-confirm-opens-after-mount.json` and `nodes/action-modal-content-opens-after-mount.json`. The playground's "Share the plan" on `/oriel-parent-data` asks for a confirmation and checks the plan's title first.

Still refused, by name: `mountUsing()` on a nested action that opens no modal, which validates its parent in its handler, as v5's docs say of an action with no modal of its own (`packages/actions/docs/02-modals.md:694-731`).

### Member 2: the row's record for every action a row modal draws

N2 handed a row modal's content its row by widening the forwarding of the placeholder scope, and R1 broke on it. This is the record's path designed from v5's rule rather than a third patch on that shape. The row action owns the row, and every action its modal draws, in the footer, the content or the content footer, through layouts and groups, takes its record in v5's order:

1. its own record, set by the author or bound by the page;
2. the record its opener lends it, for drawing;
3. the row fetched by key on its own round trip.

What changed against N2, point by point:

- **Lineage.** The scope is forwarded to every action the modal's slots draw, found exactly as the page's own walk finds them (`Action::slotActions()`: through layouts and groups, never into a form or a table), where N2 forwarded to direct actions only. Content links therefore obey their opener's placeholder rules, as footer links always have; the new refusals are links nothing could substitute.
- **Refusal reads the lent record first.** A modal with no form is refused only when nothing lends it a record (`refuseRecordItCannotFetch()`), which is what R1 needed; the root case, a row's own formless modal reading the record, is still refused.
- **Census crossing.** A formless nested action draws what its opener lends it, so what its modal draws counts toward the row modal around it (`modalDrawsRecord()`), and that modal is withheld and lends the row, where it used to draw a null record silently. A nested action with a form fetches its own row, so it counts only by its own closures.
- **A formless confirmation names its row.** A formless action has nothing to withhold, so it is never withheld; a confirmation whose mount reads the row carries `record: '{key}'` so its mount pass names it. A content modal with no form in the same position is refused by name (below).
- **An own record wins at the page**, as v5's `hasRecord()` keeps it, and a `records()` table refuses any nested action that would fetch its row, at every group level.
- **Outside a table row, the opener lends its record on the round trip too.** A nested action with no record of its own takes the nearest opener's on its own pass, stopping at a table, which the page's drawing already did; every record page's header action is such an opener.

The playground's "Schedule a reminder", a confirmation in the task Edit modal's content on `/oriel-projects/{id}/edit`, reads the row's task in `mountUsing()`: no saved due date declines onto the modal's own Due date field, a due date asks and posts to the row's own url. It writes nothing.

### The carried bar

Playwright's browser cache had vanished at 11:16-11:34 on 2026-09-28 and did not recur; it was restored at the maintainer's word (Chromium 149, revision 1228). The whole browser suite at the session-start heads ran 901 tests, 894 passed and 6 skipped in both modes, with the verifier holding its 7 exceptions over 421 scans. The one failure was this record's own pin "opens the review modal only once the page mounted it", in both modes and alone: the click returns as the mount answer paints, inside one 40ms sampler tick, so the recording was read before any sample saw the open modal. The pin now waits on the recording itself, bounded, and asserts an open sample exists before reading it.

### Found in passing

- **A confirming action's key binding skipped its confirmation** (pre-existing since ADR-0015). The binding called the click handler, which had no confirmation branch, so the shortcut fired the action unconfirmed. It goes through the confirmation's gate now.
- **A group item opened a modal only for field children** (pre-existing). A row's form withheld until its row is named, and a content modal, fired their action as a visit instead of opening. The item asks the button's question now.
- **A bare action in a modal's content stretched full width** (the visual review). The demo lays it out in a `Flex`, as v5's `Actions::make()` does.

### Adversarial review

An Opus reviewer probed both members by execution, told to refute, every finding confirmed by a probe it then deleted, and each re-run red first here before it was fixed.

**Round one: nine findings, two medium.**

- **F1 (medium, introduced).** A formless mounter whose content drew the lent record answered its own mount pass with a 500: the pass serializes the action alone, with nothing lent, and the refusal fired after the mount ran. It named its row there, until round two found that a content modal naming its row cannot reach the renderer unambiguously, and it is refused by name now (R2-1).
- **F2 (low, introduced).** A formless content modal whose content was all hidden for its row arrived in the shape of a withheld form and opened with a submit. The fix judged the modal by its answer, and round two found that guess broke a withheld form, so it was reverted with the first (R2-1).
- **F3 (low, introduced).** The `records()` refusal missed a fetcher in a submenu.
- **F4 (low, introduced).** An own-record action was refused in a `records()` table though it fetches nothing; an unkeyed fetcher was told it reads state; a column's record-reading action was told to serve its table from a Page, which never answers a column's action.
- **F5 (nit, introduced).** A formless nested action drawing its own record withheld the row modal around it.
- **F6 (medium, pre-existing since this record's mount).** A nested action under an opener holding a record that is not a row, every record page's header action included, mounted with a null `$record`, against this record's contract and v5's `prepareModalAction()`. The page hands it the nearest opener's record, stopping at a table.
- **F7 (pre-existing).** A table inside a row modal asked the outer row action about its own row's record, a `TypeError` on a typed closure. Record visibility is asked only of the actions after the nearest table.
- **F8 (low, pre-existing since ADR-0015).** A group item's confirmation, hoisted out of the menu with no trigger of its own, dropped focus on the page body when it closed. It returns to the group's trigger.
- **F9 (nit, demo).** The reminder judged the saved due date under a message asking for a date; it asks for a saved one.

**Round two, on the round-one fixes: eight findings, one introduced by a fix at a seam already patched twice.**

- **R2-1 (from F2).** A row's form whose fields are all hidden for its row opened with no submit. The wire cannot tell a withheld form from a formless content modal naming its row, both a record and no fields, and each renderer guess broke the other case. By the N2 precedent the seam got no third patch: both guesses were reverted, restoring the modal host's pre-session reading, and core refuses the one shape that reading cannot serve (filed).
- **R2-2 (pre-existing).** An action's own visibility was asked before its record was bound, so a nested `visible()` reading the record answered null on its own round trip. It is asked once the record is bound.
- **R2-4.** A formless mounter no longer counts toward the row modal around it.
- **R2-5 (pre-existing).** A confirmed action's trigger is disabled while its visit is in flight, so focus fell to the page body; a shared helper returns it once the visit frees the trigger, only if focus was lost meanwhile. Where the visit re-renders the page and replaces the trigger, there is nothing to return to.
- **R2-6 (from F7).** A fetcher of a table inside another table row's modal answered past a hidden outer row; it was refused by name, and round three reverted that (below).
- **R2-7, R2-8 (nits).** A non-nullable mount `$record` under a record-holding opener builds; an unkeyed mounter is told it mounts.
- **R2-3 (low, pre-existing):** filed.

**Round three, on the round-two fixes: six findings.**

- **R3-1 (from R2-6).** The nested-table refusal ran on every render, so it took whole pages down, including where no outer row action asks anything of its row. It would have been a third patch at the seam F7 opened, so R2-6 was reverted rather than narrowed, and what it guarded is filed. F7's scoping, which replaced a `TypeError`, stays.
- **R3-3, R3-6.** Two refusals gave advice that could not work; both are reworded.
- **R3-4 (medium, pre-existing).** A `savesForm()` action that requires confirmation dispatched through the visit path, which sends nothing for an action with no url, so the confirmation closed and nothing saved. The click and the confirmation share one act now.
- **R3-5 (nit).** A statically hidden fetcher runs its table query before answering null. v5 does the same, resolving the mounted action's record before `isDisabled()` asks `isHidden()` (`InteractsWithActions.php:151-165`, `CanBeDisabled.php:18-26`), so it is recorded rather than changed.
- **R3-2 (pre-existing):** filed.

**Round four, on the round-three changes: the revert exact, and one finding.** `git diff 6c588e4 9dfb7f6` on the two files shows only R2-6's hunks gone and the two messages reworded, and the shared act held on every path probed (a click, a key binding, a confirmed save with focus returning after it, `dispatched` once per act).

- **R4-1 (low, pre-existing).** A `savesForm()` item in an action group went through the visit path and never saved, plain or confirmed, R3-4's twin. The group takes the form's save through one act now. It was fixed red first and mutation-checked after the last round, so no review round has probed that fix.

**What held**, each with its probe: lent records through a Section, Tabs and a Grid, an action group, and two formless levels deep; a row hidden for its record, a row outside the table's query, an unknown key and an array key all answered null with no mount run; orphaned answers on the new confirmation path, from a button and from a group item, opened nothing once the parent was dismissed mid-flight; a button's mounted confirmation returns focus to its trigger; a key binding sends one mount pass and opens on the answer; the group's trigger is busy while an item mounts; a confirmation's answer never routes through the modal host.

### Filed, with sizes

- **A content modal with no form, in a table row's modal, naming its row on its mount pass (S).** Refused by name. It arrives as a record and no fields, the shape of a withheld form, and the renderer's two guesses at telling them apart each broke the other case. The fix is a wire discriminator on one of the two shapes, a fixture addition.
- **An opener holding its own record inside a row modal (S, R2-3).** A nested action under it fetches the row rather than taking that record, as v5's `prepareModalAction()` would, and in a `records()` table it is refused as a fetcher though it needs none. Handing it the opener's record needs the lineage at serialization, not only at the page.
- **An intermediate opener whose `visible()` reads the lent record (S, R3-2).** It is asked before any record is bound, so everything nested under it answers null on its own round trip. Lending it a record means lending exactly the one it was drawn with, and a wrong lend would answer an action its drawing hid.
- **The outer row for a table inside a row modal (S-M).** A fetcher of such a table names only its own row, so an outer row action hidden for every row does not stop its round trip; the rows it reaches are the inner table's own. Naming the outer row needs a second key on the wire.

### Rule 6

The mount pass is a CSRF-bearing POST, which neither Pest layer can prove, so both demos were clicked live on `https://oriel-playground.test/` through agent-browser. "Share the plan": an empty title declined (the mount pass 200, no confirmation, the error on Title); a titled plan asked, and the confirmed share posted the chain (200) with the parent still open. "Schedule a reminder": a task with no due date declined (the row fetched, then the mount pass naming the row, both 200); a dated one asked and posted to its row's own url (200), one request each by resource timing. Nothing persisted: the live database's task rows were read before and after and did not change; the only writes were Laravel's session and cache rows.

## Amendment 2026-09-28 (second): R4-1's review round

R4-1's fix, a `savesForm()` item in an action group saving through the form (and R3-4's twin for a confirmed button), shipped red first and mutation-checked with no review round, so this session gave it one before anything built on it: an Opus reviewer told to refute it by execution, on forged confirms, group nesting and the save-and-formless cross. The two fixes held on every path probed. Six findings, one introduced and one widened by R4-1.

- **F1 (medium, pre-existing since ADR-0068).** A form counted a save trigger inside an action's modal as its own, a `savesForm()` action or a `savesOnChange()` field, because the count walked every descendant, into modal schemas, footers and content. Every modal renders in the modal host outside the form around its opener, so the trigger saved nothing while the form's coherence check passed on it: five shapes the reviewer built (content, form modal footer and schema, a group in content, a confirmation footer) all sent zero requests. The count now stops at an action's modal and at a nested form, which counts its own, and an action refuses a save trigger in its modal by name.
- **F3 (low, widened by R4-1).** The group's focus return waited on the form's saves as well as its own visits, so a confirmed item that started nothing (a url opened in a new tab) left the return pending, and any later autosave pulled focus onto the trigger. A save never disables the trigger and so never takes focus from it; the return waits on the group's own visits again, which reverts R4-1's widening rather than patching it.
- **F4 (nit, introduced by R4-1).** The group showed no busy state while an item's save was in flight. Its spinner and `aria-busy` read the save now, on both triggers; `disabled` stays on the visit, for F3's reason.
- **F2 (low, pre-existing), filed.** A `savesForm()` action with no form around it at all draws a live button that does nothing; the button's comment claimed core refused one, and says what core refuses now.
- **F5 (low, pre-existing), filed.** A confirmation draws neither its modal content nor its footer actions, though core serializes both.
- **F6 (low, pre-existing since ADR-0015), filed.** A key binding on an action group item does nothing, since the group registers no bindings.

Two suspicions needed Chromium and were run live: a real double-click on a confirmation's submit sends one request, from a button and from a group item (with a single confirm as the counter's positive control), and under an open confirmation the pointer lands on its overlay and Tab stays inside it, so no second group item can be chosen. Mutations, each killed and restored from a backup: the focus return waiting on the save, both triggers' busy chrome reading the visit alone (the icon trigger's survived the first pins; pinned), the count's nested-form boundary, and the modal refusal.

## Amendment 2026-09-29: the carried members and the filed items, built

The three members this record carried on `Nested action parent data` shipped with the actions residue, and the row is `settled` (ADR-0118): an opener holding its own record lends it in place of the row, through a lineage taken at registration; every component is asked its visibility against the record it was drawn with, the page fetching the row first and lending it along the chain, and what it holds names the row to be asked again; a table in a row's modal names the outer row, whose row action's record visibility is asked before the inner row is answered. The second amendment's three filed items shipped with it: F2, an orphan `savesForm()` refused by name; F5, a confirmation drawing its content, content footer and footer actions; F6, a group item's key bindings bound. The residue's review found record visibility asked here of nested actions the drawing never asks it of, and it is asked of the table's own row actions alone now.

## Amended by ADR-0145 (2026-10-19)

A `mountUsing()` closure with a declared return type other than void, never or null is refused at the call.
