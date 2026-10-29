# ADR-0117: Action arguments

Status: accepted

Date: 2026-09-28

## Terms used in this record

- **Arguments**: v5's small map of values an action is handed when it is triggered, which every closure of that action reads as `$arguments`.
- **The handler**: the application route an action posts to. In v5 it is the action's `action()` closure; here it is a controller.
- **The seal**: the token this record puts on the wire in place of the plain values: the values as JSON and an HMAC binding them to the request the action makes.
- **A second submit**: v5's `makeModalSubmitAction()`, a footer button that submits its modal's form with arguments of its own, as create-another does.
- **The chain**: ADR-0113's list of the modals a nested action is drawn inside, nearest first.

## Context

The ADR-0114 amendment moved `getArguments()` off "Nested action parent data" onto a new DECIDE row, `Action arguments`, since it rested on a v5 capability no row inventoried. This session put it. The recommendation was to refuse on "ships under another name": the page builds every action node per instance on the server, so a value an author would pass as an argument is already in scope where the node is built, in its url and route, or in the row key, and `keepOpen()` covers v5's main documented use; a runtime channel would add reader-controlled input for zero measured demand (no playground workaround, no consumer ask, no Filament in the consumer).

## Research decay: Filament v5, derived whole

v5.9.0 (`222ece3`) is the latest stable tag by `git ls-remote` on 2026-09-28, read from a fresh clone.

- **`HasArguments`** (`packages/actions/src/Concerns/HasArguments.php:15-60`, unchanged since the amendment read it): `arguments(?array)` resets then merges, `null` unsets (`:15-27`); `mergeArguments()` spreads over what is held (`:32-40`); `getArguments()` answers `[]` when unset (`:45-48`); `resetArguments()` (`:50-55`); `hasArguments()` is true for an empty map (`:57-60`).
- **Where they come from.** From the browser: `mountAction($name, $arguments)` stores them on the mounted action (`InteractsWithActions.php:140-147`), a Blade view renders one action per record with `($this->deleteAction)(['post' => $post->id])` (`HasMountableArguments.php:15-26`, the docs at `filament/docs/12-components/02-action.md:124-160`), and `callMountedAction($arguments)` merges a submit's own over them (`InteractsWithActions.php:277-287`). A nested action's parents are resolved with their stored arguments (`:622-623`).
- **Where they go.** Every action closure resolves `$arguments` to `getArguments()` (`packages/actions/src/Action.php:569`).
- **The second submit.** `makeModalSubmitAction($name, ?array $arguments)` is `Action::make($name)->button()->callParent(...)->arguments($arguments)->color('gray')` (`packages/actions/src/Concerns/CanOpenModal.php:760-771`); `CreateAction` builds its create-another from it and, when `$arguments['another']` is set, resets the form and halts so the modal stays open (`CreateAction.php:111-125`, `:205-210`). `makeExtraModalAction()` is its deprecated alias.
- **Trust in v5.** The values arrive from the client through Livewire, so a reader can change them; the docs' own example deletes `Post::find($arguments['post'])` with nothing checking that the reader was offered that post.
- **Found while deriving it:** `extraItemActions()` on the Repeater and the Builder (`packages/forms/docs/12-repeater.md:984`, `13-builder.md:695`) addresses its item through `$arguments['item']`, and no Oriel parity row inventoried it.

## Decisions

The checkpoint ran two rounds.

- **Q1, action arguments: "Build v5's arguments".** Elected against the recommendation (refuse).
- **Q2, the uninventoried item actions: "New missing row (Recommended)".** A new row, `Repeater and Builder item actions`, `missing`, with a gap-map row; the Repeater and Builder rows stay `full`.
- **Round two, the trust posture: "Sealed by the server (Recommended)".** The node carries its arguments sealed; the renderer posts the seal back; the handler reads it through the action, and a changed or borrowed seal is refused.

## The contract

**On the page.** An action takes v5's five methods whole. Every closure the action evaluates, at serialization and on its re-evaluation and mount passes, is handed `$arguments` from its declaration, never from a posted value.

**On the wire.** An action that posts (an `action()` url whose method is not GET) and holds arguments carries `arguments`, the seal: `base64url(JSON) . "." . base64url(HMAC-SHA256)`, the MAC over the action's method and declared url and the JSON, under a key derived for this purpose alone from the application encrypter's own key (the current one seals; the previous ones also open). Every POST the action makes sends it back under `_oriel_arguments`: its click, its confirmed visit, a group item, a bulk action beside its selection, and its modal's submit. A GET or a HEAD, in any case, carries nothing, since a query string is logged; its closures still read the arguments. Values are a map of names to JSON values; an object (a model included) is refused by name, since nothing honest round-trips it.

**Why the request and not the key.** The first build sealed to `key()`, and the demo falsified it: v5's first use is one action rendered once per record for one handler, Oriel nodes need distinct keys among siblings, and a handler cannot know the key of the instance it was not told about. The method and the declared url are what the page and the handler both build alike, so any instance on a route opens in its one handler, and a seal from another route or verb is refused. A row action's declared url keeps its `{key}` placeholder on both sides.

**In the handler.** `$action->argumentsFromRequest($request)` builds nothing new: the handler builds the action as the page builds it (the same `action()` and `method()`), as it names a parent for `MountedAction::fromRequest()`, and gets the posted arguments back, `[]` when the request carries none, a `ValidationException` under `_oriel_arguments` when the seal was changed or issued for another route, and a refusal by name on an action that makes no POST. The previous application keys open a seal issued before a rotation.

**Parents.** Each parent's entry in the chain carries its own seal on the request path only. `MountedAction::getArguments()` opens it in the handler against the parent's own request; on the page it is the parent's declaration, since the page resolved the parent from its own schema. A parent that posts nothing and whose entry carries no seal reads none.

**The second submit.** `makeModalSubmitAction($name, ?array $arguments)` is v5's shape: a gray button labelled from its name, keyed by it, carrying `submitsModal`. Its seal is its parent's arguments with its own merged over them, sealed to the parent's request, since the parent's handler reads them. Its `keepOpen()` keeps the modal open and resets it after its own submit (`keepsModalOpen`). It is refused by name outside its parent's footer, on a parent with no `schema()`, and with a url, an `action()`, a `savesForm()`, a schema or a confirmation of its own. In the renderer it is the form's own submit through a context the form provides: its press's seal replaces the modal's for that submit only, dropped as soon as the body is built, and a press while a submit is on its way, or still queued behind a round trip, sends nothing.

## Trust

The seal adds no route and no request: it rides the action's own CSRF-bearing POST. It is tamper-evident, not secret: the values are readable, since the page already shows what they name. What it proves is narrow and stated so: that the server issued these arguments for an action on this route. It does not authorize the reader, and it is not bound to a session, so a reader shown one instance may replay its seal; the handler authorizes the request as it authorizes any other. The page's closures never read a posted value, so a reader influences no closure through arguments.

## Divergences from v5

- Sealed rather than posted in the clear: a reader cannot point an argument at a record the page never offered it.
- The handler reads them through the action (`argumentsFromRequest()`), since it is the application's controller rather than a closure the framework injects into.
- No view invocation: the page builds each instance with `arguments()`, which is the capability `mountAction($name, $arguments)` and `($this->action)([...])` serve.
- A GET carries none, and values are JSON only.
- A second submit declares `keepOpen()` to stay open: v5's handler halts to hold the modal, and here the handler cannot hold a client modal.
- `makeModalAction()` and the deprecated `makeExtraModalAction()` are not ported.

## What was built

**Core.** `Oriel\Oriel\Schema\Concerns\HasArguments` on `Action`; `Oriel\Oriel\Actions\SealedArguments` (internal); `Action::argumentProps()`, `modalSubmitProps()` and `requireArgumentsTarget()`; `CanOpenModal::makeModalSubmitAction()`; `MountedAction::getArguments()`, the chain entries carrying the seal; `$arguments` in the evaluation bag and in the mount's allowlist. Two fixtures added, pre-flagged: `nodes/action-arguments.json` and `nodes/action-modal-submit-action.json`, dumped from the builders under a fixed test key so the seal bytes are stable; both moved once within this session, before any push, when the binding moved from the key to the request.

**Renderer.** The seal posted on every POST the action makes and in each parent's entry on the request path, never on the page's re-evaluation; the second submit through `orielFormSubmitKey`.

**Playground.** An Arguments section on `/oriel-actions`: "Notify by email" and "Notify by text message", one action built per channel for one handler that names the channel back, and "New note" with "Save and add another", whose own arguments tell the handler which was pressed. Nothing is written.

## Mutation checks

Named in advance, run against committed work, each restored from a file backup. Core, all killed: the MAC dropping the target, the open skipping the MAC, closures losing `$arguments`, the parent winning the merge (it survived the first pins, which used disjoint keys; pinned), the handler reading the declaration, the page reading the posted seal, a GET receiving a seal, an unclaimed second submit, the target dropping the method, and a parent with no seal resolving a target (it survived; pinned). Renderer: the click, the bulk action, the modal submit and the request-path chain each dropping the seal, the page's re-evaluation carrying it, the press extras lingering and the second submit falling through to a visit, all killed. Two guards cover each other, the form's refusal of a press while a submit is on its way and the button's own busy state, so each alone is an equivalent mutant; removed together, the in-flight submit stayed open and the pin went red. In the browser, with both bundles rebuilt, dropping the click's seal left the handler with no channel and the pin red; served proof by `dist/index.js` hash, `5e7fe0faff7632b3` fresh, `93824350048da6a1` mutant, `5e7fe0faff7632b3` restored.

## Adversarial review

The Opus reviewer probed the build by execution, told to refute it, with the trust story hardest. What held: another route's or verb's seal refused, a rotated key opening, the page reading a parent's declaration and never a posted seal, a relation manager's urls carrying the parent, `_method` irrelevant since the target is the handler's own, nested lists, null and booleans round-tripping, a refused second submit followed by a plain one carrying the modal's own seal, and a GET modal sending no seal. Findings, all introduced by this record and fixed red first unless noted:

- **B-F1 (medium).** The seal decoded `app.key` itself, strictly, and a key the application parses loosely (a stray character) decoded to nothing, so a seal MACed under an empty key opened. The keys are the encrypter's own now, current and previous, as `FileAttachmentId` reads them.
- **B-F2 (low).** A seal a reader added to the entry of a parent that posts nothing raised a 500. It is refused as any unissued seal is.
- **B-F3 (low).** A plain submit queued behind the modal's round trip left the second submit enabled, and pressing it relabelled the queued submit. A submit pressed and not yet sent now counts as busy, and the press's seal is dropped as soon as the body is built, which also covers a visit an `onBefore` listener prevented.
- **B-F4 (low, design).** A reader can always strip the seal and read `[]`. Recorded in the docs: a missing argument is never "all".
- **Found by the whole browser run, introduced by the renderer build.** `OrielModal` merged the seal into a copy of the opener's submit extras, and a create-option opener re-mints its token in that object in place between two creates, so the second create re-sent the first token and was dropped. The extras reach the form untouched again, and the seal is a prop of its own.
- **R3-1 (medium, pre-existing since oriel-vue3 `0362538`, 2026-09-24, found in round three).** A submit queued behind the modal's round trip watched the round-trip count from an event handler, so nothing stopped it when the reader closed the modal, and it posted the closed modal's state. It is dropped on unmount, as a submit waiting on a validate already was.
- **R3-3 (nit, round three), REVERTED and filed.** The refusal of a url drawn from the arguments reads the parameter's name only, so a closure asking for the action itself or `$component` can still read them and seal a url no handler rebuilds. The widening that refused those was reverted in round four (below) rather than patched a third time.
- **Round four** found the round-three fixes holding: a withheld confirmation keeps its chrome, key bindings and mount, a keepOpen modal's reset still sends a queued submit, and every modal form's body is what it was (plain, GET, bulk, create-option, `carriesTableState`). **R4-2 (low, introduced by the R3-3 widening):** it refused closures asking for the action or `$component` that read only their record, with a message claiming they read the arguments. By the N2 precedent the seam got no third patch: the widening is reverted, byte for byte against `ce74940`, and what it guarded is filed.
- **Nits, fixed.** A GET or a HEAD in any case now posts nothing; a float round-trips as a float; an `action()` url drawn from `$arguments`, which no handler could rebuild, is refused by name. **Kept:** the url closure runs twice per node, once for the props and once for the target.

## Rule 6

Both handlers were clicked live on `https://oriel-playground.test/` through agent-browser. Each "Notify by" button posted its own seal and its own notification named its channel; a seal whose channel was changed to `fax`, posted with a valid CSRF token, answered 422 with the refusal message, and the untouched one answered 200. The note's "Save and add another" posted its seal, and the modal stayed open with its field cleared; "Save note" posted none and closed. Nothing persisted.

## Amendment 2026-09-29: R3-3 built by measurement

The filed url refusal (R3-3) shipped with the actions residue (ADR-0118, member 8). The name-based refusal is replaced rather than widened, since the widening's parameter-type reading was what R4-2 falsified: the page draws the url once with the declared arguments and once with them cleared, which is what the handler rebuilds, and refuses a difference or a url that cannot be drawn without them. A closure reaching the arguments by name, off the action or `$component`, or through `use` is refused; one reading only its record, or asking for `$arguments` and drawing the same url, seals. The url closure runs three times per node. The residue's review found a url that changes between calls refused under the arguments message, which now names both, and a closure memoising its first result passing the check, which its handler still refuses with a 422.

## Amended by ADR-0145 (2026-10-19)

The `head` verb is gone: `method()` takes get, post, put, patch or delete, lowercased, and is refused beside `url()`, so `argumentsTarget()` no longer handles `head`.
