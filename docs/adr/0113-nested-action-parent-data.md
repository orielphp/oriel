# ADR-0113: Nested action parent data

Status: accepted

Date: 2026-09-27

## Terms used in this record

- **A nested action**: an action drawn inside another action's open modal, in its footer (`extraModalFooterActions()`), its content slots (`modalContent()`, `modalContentFooter()`) or its form.
- **Its parent**: the action whose modal it is drawn inside. **The chain**: every action whose modal encloses it, nearest first. A modal the reader opened beside it through a click-through modal is not in its chain.
- **Parent state**: what the reader has typed in a parent's modal form. It is unsaved and unvalidated.
- **The request path**: the nested action's own request, its modal's submit or its click, to the route the application owns.
- **The scope path**: the nested modal's re-evaluation, the ADR-0102 request a modal sends its page as the reader types, answered under the `actionScope` prop.
- **A mounted action**: `MountedAction`, the object a nested action reads a parent through: the parent as the page declares it, and the state its modal holds.

## Context

The parity row "Nested action parent data" was `missing`, carried twice and re-derived at ADR-0112: v5 reads a parent's data off the live Livewire action stack, and an Oriel nested action is its own request, so parent state would need a transport of its own. This session is that member. The brief sized it M. The checkpoint elected both transports and the write-back, so it grew to L; the editor content fakers carried behind it.

## Research decay: Filament v5, derived whole

v5.9.0 (`222ece3`) is the latest stable tag by `git ls-remote` on 2026-09-27, read from a fresh clone. Every capability below is new in the v5.8.4 to v5.9.0 window except `$parentAction`, `$mountedActions` and `getRawData()`, which predate it: `git diff v5.8.4 v5.9.0` adds `getValidatedData()`, `fillData()`, `mountedParentAction()`, `isActionMounted()` and the 612-line `tests/src/Actions/ParentActionDataTest.php`.

- **What the parent hands the nested action.** An action closure asking for `$parentAction` receives `$this->mountedParentAction ?? $this->getParentAction()`, the parent it was mounted from, else the one it was declared on; `$mountedActions` receives every open action, root first, the current one last (`packages/actions/src/Action.php:566-586`). `$data` and `$arguments` are the action's own.
- **Raw.** `getRawData()` reads `mountedActions[n].data` off the Livewire component, unvalidated, and returns `[]` for an action that is not mounted (`packages/actions/src/Concerns/HasData.php:102-109`, `getMountedDataNestingIndex()` at `:214-226`). The docs say it plainly: raw data "is not validated since the action has not been submitted yet" (`packages/actions/docs/02-modals.md:619`).
- **Validated.** `getValidatedData()` runs the parent's schema through `getState(shouldCallHooksBefore: false)`, so the parent's rules apply, `beforeStateDehydrated()` hooks, `mutateDataUsing()` and the form validated hooks do not, and an invalid parent throws a `ValidationException` (`HasData.php:130-157`; docs `02-modals.md:694-741`). With no modal of its own, the nested action's failure is reported by the parent's modal; with one, the docs say to call it from `mountUsing()` so the errors show before it opens.
- **Write back.** `fillData()` hydrates the parent's schema with the keys that name its fields and ignores the rest; the parent validates them at its own submit (`HasData.php:165-212`; docs `02-modals.md:743-773`).
- **When.** The injection resolves at every evaluation of a closure on the nested action, so `action()`, `mountUsing()` and a schema closure all see it.
- **Where the state lives.** One Livewire component holds every open modal's state (`packages/actions/src/Concerns/InteractsWithActions.php:804`, `statePath("mountedActions.{$n}.data")`), so a parent's state is in the same request as the nested action, by construction.

## Decisions

The checkpoint ran two rounds.

- **D1, the transport: "Both".** Elected against the recommendation (the request path alone). Parent state rides the nested action's own request AND the nested modal's re-evaluation.
- **D4, the reach: "Whole open chain".** Any action in the chain, not only the direct parent, as v5's `$mountedActions`.
- **D2, a parent's failed validation: "On the parent".** The errors are painted on the parent modal's own fields, and a nested modal whose submit failed stays open and says the form behind it needs attention.
- **D3, `fillData()`: "Build it now".** Elected against the recommendation (file it). A response effect fills the still-open parent modal.
- **D5, when the scope path carries the chain: "On open and on change".** A nested modal whose closures read a parent re-evaluates once as it opens, so a default drawn from the parent is right at first paint.

## The contract

### The request path

The renderer adds the chain to the nested action's request body under `_oriel_parents`: a list, nearest first, of `{key, state}` for every enclosing action that has a `key()`, `state` being that modal form's current values. A nested action dispatched by a GET (`url()`) carries nothing, because a query string is logged and a URL is shared.

The handler names the parent itself: `MountedAction::fromRequest($request, $parentAction)`, where `$parentAction` is the action built as the page builds it, as `ComposesSchemaValidation` names the form it validates. The posted chain supplies state and never a schema. It returns null when the request carries no state for that action, which is what a v5 root action is injected (`null`), and it refuses an action with no key, which no request can name.

- `getRawData()` is the posted state cut to the fields the declared parent's schema names. A key the parent does not declare never reaches the handler.
- `getValidatedData()` validates that state with the rules, messages and attributes the parent's schema composes (ADR-0073), as the parent's own submit would, with its not dehydrated fields replaced by their defaults, and casts numbers as `validated()` does. It throws a `ValidationException` keyed `_oriel_parents.{i}.{field}`, `i` being the parent's place in the chain, which the renderer paints on that parent's own fields, plus one message under `_oriel_parents` for the nested form to show. Its request level `ownRules()` are not applied, because v5's schema validation does not know of them either.
- `fillData(array $data)` sends an effect that fills the parent's open modal with the keys that name its fields. Nothing is written on the server; the parent validates what was filled at its own submit.

### The scope path

The nested modal's re-evaluation payload carries the same chain beside its own state. The page resolves the nested action by its key and region as ADR-0102 does, and resolves its parents from its OWN walk: the actions whose modal slots the nested action sits in on the page. The posted chain is matched to those actions by key, so a client can supply state and nothing else. The nested modal's closures are injected `$parentAction` (the nearest parent, or null at a root action) and `$mountedActions` (the chain, root first, the current action last, as v5), each a `MountedAction` over the posted state, raw only.

A nested modal whose closures ask for either is wired for re-evaluation even with no `live()` field, and its node says so (`readsParent`), so the renderer re-evaluates it once as it opens. A closure reading a parent that has no key is refused at build, because nothing could name it.

### What a nested action CAN see

- Through `MountedAction::fromRequest()` in its handler: the state of any action in its chain that has a key, raw (cut to that action's declared fields) or validated with that action's schema rules.
- Through `$parentAction` and `$mountedActions` in its modal's closures: the same chain's raw state, the parents resolved from the page's own schema.
- Write back, from its handler only, into a parent's open modal, through `fillData()`, into that parent's declared fields.

### What it CANNOT see

- A modal it is not drawn inside, including one opened beside it through a click-through modal; a page form; a table's selection.
- A parent with no `key()`, on either path.
- A key the parent does not declare, and the parent's request level `ownRules()`.
- The parent's record: a `MountedAction` carries no record, as no Oriel form closure's `$record` is the parent's.
- Arguments: Oriel actions carry none, so there is no `getArguments()`.
- Validated parent data inside the nested modal's closures: a reactive pass is not where a parent is judged, so `getValidatedData()` there is refused by name, and v5's "validate in `mountUsing()` so the errors show before the modal opens" is FILED below. The request path validates before any write.
- A write from a closure: the scope path's `$set` still reaches only the nested modal's own fields, and `fillData()` exists only on the request path.
- Anything on a GET dispatch.

### Trust

Parent state is the reader's own typed input, the same trust as any form body, so the two paths grant nothing by carrying it. What keeps it from becoming more than that: the server never takes a schema from the client (the handler names the parent, the page resolves the scope path's parents from its own walk); raw state is cut to declared fields; validated state passes the parent's own rules; the write back is a client fill the parent validates again at its own submit. Both paths are existing CSRF-bearing POSTs (the nested action's submit or click, the page's re-evaluation twin); neither adds a route. The request path does not judge the parent's visibility, because the handler's route is the application's own and authorizes as it authorizes any request; the scope path inherits ADR-0102's gate, which asks the nested action and every component around it, its parents included.
