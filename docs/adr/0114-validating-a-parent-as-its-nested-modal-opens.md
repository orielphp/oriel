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

## Divergences from v5

- `mountUsing()` runs only for a nested action with a form, never at a root action, and it does not own the fill, so it takes no `$schema`.
- A declined open answers its errors on the answer (`mountErrors`) rather than in the page's error bag: there is no redirect, and errors an earlier visit left in the bag can never read as a decline.
- A message under a key naming no parent field has nowhere to be painted, as in v5, where it sits in the error bag unread; the renderer warns in development.
