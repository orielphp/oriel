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
