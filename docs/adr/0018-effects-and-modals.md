# ADR-0018: Effects and modals

Status: accepted

Date: 2026-07-17

## Context

ADR-0008 closed its execution model with a deferred line: there is no dedicated effects payload in v1, no component or partial refresh directive, no modal chaining, and no client side effect language, and a dedicated effects payload is deferred. The index has carried that as the next planned record ever since. This record fulfils it, scoped to two joined capabilities: a general effects channel that lets the server drive client transitions beyond the flash and the redirect, and a modal action mode that lets an action collect input in a dialog before it mutates.

The forcing problem is the edit gesture. A row action that edits a record needs to present a form, validate it, mutate on submit, and return the user to a fresh page, all without leaving the table. ADR-0008 actions either navigate or post immediately, and ADR-0015 confirmation is a yes or no gate with no input. Neither can carry a form. The second forcing problem is that once a modal exists, the server needs a way to close it and to open the next one, which is a client side effect the flash and redirect cannot express.

Filament v5 is the naming and behaviour oracle, verified live against v5.6.8 (packages/actions/src/Concerns/CanOpenModal.php, HasSchema.php, CanBeMounted.php and the modals guide at filamentphp.com/docs/5.x/actions/modals). In Filament an action declares its modal form inline with `->schema([...])`, prefills it with `->fillForm(fn (Model $record) => [...])`, and handles the submission in `->action(function (array $data, Model $record) {...})`, so `schema()` and `action()` coexist on one action: the schema defines the form and the action is the submit handler that receives the submitted `$data`. Modal chrome is `modalHeading()`, `modalDescription()`, and `modalWidth(Width::...)`. Crucially, opening a modal is not a separate flag most of the time: an action opens a modal whenever it has a heading, a description, custom content, or a non empty schema, and a confirmation is just a modal whose description defaults to a confirmation sentence. Confirmation and a form are two configurations of one modal system, not two systems.

The reference renderer is Vue 3 on Inertia v3, verified against v3.0.0. Inertia v3 ships a real `useHttp` composable for non visit HTTP that returns JSON without touching the page lifecycle, which is the sanctioned primitive for a read only fetch. A useForm instance whose fields were populated from a fetched source still receives its validation errors the same way a static form does: on failure Laravel redirects back, a 303 the Inertia client follows, with the errors flashed to the session, Inertia's adapter shares them as the `errors` page prop, and the useForm instance that made the request maps them onto its own `errors` by field name, with no awareness of where the fields came from. This was confirmed by a de-risk spike before the renderer was built. The one rule is that the same useForm instance must both hold the data and perform the submit.

This record was decided at a single batched checkpoint under the protocol recorded in the ADR-0016 amendment of 2026-07-17. The eight decisions below are the locked sheet. One of them, D8, is a checkpoint approved breaking change to the ADR-0015 confirmation shape, taken because Filament's unified modal chrome is the superior design and the migration is cheapest now.

## Decision

### D1 Effects channel

The `oriel` Inertia prop is formalised as a merged bag with two keys, `notifications` and `effects`, assembled in the one share closure the provider already owns. An effect is a session flash backed, one shot object of the shape `{id, type, ...payload}`, delivered on exactly the next response like a notification and read back in send order. The client keeps its own seen id set, independent of the notification set, and processes each effect id exactly once so a partial reload or a re render never re fires it. An effect whose `type` the renderer does not recognise is warned about in development and otherwise ignored, extending the ADR-0002 tolerance doctrine from nodes to effects.

The server builder mirrors the Notification builder's fluent shape. `Effect::openModal($action)` reuses an already built `Action` as the modal to open, so a chained modal is authored with the same schema and chrome vocabulary as a clicked one; `Effect::closeModal()` closes the top modal, `Effect::closeModal($id)` closes a specific one, and `Effect::closeAllModals()` clears the stack. Each terminates in `->send()`, which appends to the `oriel::effects` session flash array, the same append not replace discipline notifications use so several effects in one request stack in order. Each effect is assigned a random id on serialization unless the author sets one, exactly as a notification is.

This resolves the namespace merge question parked since ADR-0007: the shared prop is a bag whose keys are added to the single share closure, never a second `Inertia::share('oriel', ...)` call, because sharing by that key replaces rather than deep merges.

### D2 Modal action mode

An action gains a modal form the Filament way, by declaring an inline schema. `Action::make('Edit')->schema([...])->action('/users/{key}')` opens a modal containing the schema's fields and submits them to the action route. `schema()` and `action()` coexist: the schema is the form, the action is the submit target, mirroring Filament exactly. This is not a third exclusive mode beside `url()` and `action()`; it is an additive modifier on an `action()` action. The exclusivity guard widens accordingly: a schema requires an action and forbids a url, since a form has nowhere to submit without an action and cannot also navigate. The `{key}` placeholder continues to apply to the `action` route in a record action, substituted per row on the client, and the guard that rejects any placeholder other than `key` now also walks the modal's field children.

The form's fields serialize as the action node's `children`, through the ordinary node pipeline, so field visibility and closures resolve exactly as they do anywhere else. The modal chrome, its heading, description, and width, serialises under a `modal` prop, described in D8. The submit method is the action's existing `method` prop.

There is no heading precedence to resolve, a question that rested on a false premise. Verified against Filament: the modal chrome heading and a heading on a schema component inside the modal body render in different places, the dialog title bar and an in body section header, and never compete for one slot. Oriel models them the same way. The chrome heading comes from `modalHeading()`, defaulting to the action's label when unset; a section inside the fetched or inline schema carries its own heading as body content.

### D3 Modal content and data

> The prefill fetch trigger is revised by the amendment of 2026-07-17 (modal lifecycle defaults) at the end of this record. Prefill is now explicit and opt in; the fetch mechanism this section describes is unchanged.

The modal's structure is always inline, built with PHP builders and serialised into the action node, never fetched as a schema protocol. Only per row data is fetched. A record action is serialised once as a template and reused for every row through `{key}` substitution, so the specific row's field values are not known when the table serialises. On open, the renderer fetches those values from the action route with a GET, using Inertia v3's `useHttp`, and seeds the form with them; the same route accepts the submit with the action's method. A controller therefore reuses one form builder for both verbs: GET returns the row's values, the mutating verb validates and mutates. When the form's fields are already present in the row the table loaded, the renderer may seed from that row client side and skip the fetch entirely, a data path with no server round trip at all.

This is the project's first sanctioned non visit HTTP call. Its containment is explicit: it is a read only GET that fetches field values, nothing more. Every mutation remains an Inertia visit. The fetched payload is version checked and shape tolerated like any envelope, and the fetch carries designed, localised loading and error states.

A generic endpoint that would let an author write only a `fillForm` closure and have Oriel resolve and run it server side on open, with no author route, is the eventual path to full Filament parity. It needs its own server side action resolution and security boundary, so it is deferred. Until then the author writes the prefill as a reusable builder method that a small route calls, which is the same closure Filament authors write, run in a route rather than magically on open.

### D4 Modal lifecycle and host

A host component, `OrielModalHost`, is mounted once by the host application beside `OrielRenderer`, exactly as `OrielToaster` is. It owns a modal stack, so a chain can push a second modal over the first, and it is the single owner of open modal state so a server `closeModal` effect can reach and close the right one. It has two entry points into that stack: a clicked action opens a modal locally through an imperative host API, and an `open-modal` effect opens one from the server. Both render the same dialog. The v1 stack supports depth for one chained step; deeper nesting is allowed by the structure but only exercised to depth two.

The dialog is the CLI vendored shadcn-vue `dialog`, vendored byte identical at the same reka-nova pin the other primitives use, and kept separate from the `alert-dialog` that ADR-0015 confirmation still uses. The vendored `DialogContent` ships a hardcoded English close label, so its built in close button is disabled and the host renders its own close control with a localised accessible name, keeping the vendored file untouched. The dialog is modal: focus is trapped, Escape and an outside click close it, and closing this way fires no effect, since a discarded fetch has no server consequence. Width is expressed with a `Width` enum carrying Filament's member names, serialised to a size token on `modal.width`, with a single sensible default when unset; the fuller width vocabulary is a nicety that may be descoped.

### D5 Form in modal success contract

> Superseded by the amendment of 2026-07-17 (modal lifecycle defaults) at the end of this record. Close on success is now the client default and the handler no longer sends a `closeModal` effect. The text below records the original shipped contract.

The submit handler validates, mutates, then sends a notification, sends a `closeModal` effect, and redirects back. The redirect back refreshes the page props, so the row behind the modal is fresh by construction, without any explicit refresh directive. A validation failure takes Laravel's ordinary path, a redirect back with the error bag and no effect, so the modal stays open and the errors rehydrate in the form: the modal's form is an ordinary `OrielForm` that owns its useForm instance and both holds the data and performs the submit, which is the single condition Inertia's error mapping requires.

A dedicated `refresh` effect is explicitly deferred with this reasoning. It would be redundant today because the redirect back already refreshes the props the modal sat over. It becomes worth revisiting only alongside partial reloads or a server page abstraction, where a targeted refresh could avoid a full prop reload.

### D6 Chains

A chain is expressed as an `open-modal` effect consumed after a visit resolves. A submit handler that finishes one step and wants to present the next sends `Effect::openModal($nextAction)` alongside or instead of `closeModal`, and the host opens the next modal once the redirect back completes and the flashed effect is read. Because the effect carries the next modal's schema and data inline, built server side with the record already in hand, a chained step needs no content fetch. The demo scope is one two step chain, which is enough to prove the mechanism and is the first thing to descope under pressure.

### D7 Localization and accessibility

The modal host's chrome strings live in a new `resources/lang/en/modals.php` group under the `oriel::` namespace, alongside the existing `actions.php` and `forms.php` groups: `close`, `loading`, `fetch_error`, and `fetch_retry`. These are host level strings, not attached to any one node, so they are resolved with `trans()` at share time and shared under the `oriel.modals` key of the bag, which `OrielModalHost` reads the same way `OrielToaster` reads its data. This follows ADR-0014's serialization time locale resolution; the strings are always present while the host is mounted, the same minimisation exception owned chrome already takes.

Accessibility is gated with the dialog open, in both colour modes, at the serious axe level. A true modal reka Dialog is expected to pass where the ADR-0015 dropdown menu had to be made non modal: the menu's `aria-hidden-focus` failure came from a non modal, non dialog role portal that could leave a focusable element under an aria hidden ancestor, whereas a modal Dialog ties its focus trap and its background aria hidden to one atomic open and close. This is expected, not assumed, so the dialog stays modal and the `:modal="false"` workaround is not pre applied; an axe test with the dialog open is the proof.

### D8 Unified modal chrome, a breaking change to confirmation

Filament uses `modalHeading()`, `modalDescription()`, and `modalWidth()` for any modal an action opens, because a confirmation is just a modal with a default description. Oriel until now wired those setters into a `confirm` object emitted only under `requiresConfirmation()`, which was correct when confirmation was the only modal but is wrong once a form modal exists: an author writing `->schema([...])->modalHeading('Edit user')` would expect the heading on the form modal, and under the old shape it would go nowhere.

The chrome is unified. A `modal` prop object carries `heading`, `description`, and `width`, plus `submitLabel` and `cancelLabel` for a confirmation's two buttons, and is emitted whenever an action opens any modal. The `confirm` prop narrows to a marker: its presence means the modal is a confirmation, rendered through the `alert-dialog` with its two labelled buttons, rather than a form. A form modal carries `modal` chrome and field children and no `confirm`; a confirmation carries `modal` chrome and `confirm` and no children.

This breaks the confirmation wire shape. Before, a confirming action serialised `confirm: {heading, description, submitLabel, cancelLabel}`. After, it serialises `modal: {heading, description, submitLabel, cancelLabel}` and `confirm: true`. The migration in this workspace touches the confirmation fixtures (`nodes/action-confirm.json`, `nodes/action-group.json`, `nodes/table-grouped-actions.json`, and the pages that embed them), the builder's chrome setters and its `resolveProps` default fill, the renderer's `OrielConfirmDialog` binding source (the dialog's own props are unchanged, only the prop the parent reads them from moves from `confirm` to `modal`), and the confirmation section of the actions guide. It is additive at the protocol schema level, since the props object admits new keys without a version bump, so no protocol version changes. The fixtures are rewritten as a matched pair with their builders, the intended fail then pass of the parity guard.

## Alternatives considered

A schema fetched from a URL, the original sketch, where the action carried a content URL and the client fetched the whole form envelope on open. It was set aside because the form structure is authored in PHP and there is no reason to invent a schema over HTTP protocol to move it: building the model inline keeps one authoring vocabulary, and only the per row data, which genuinely is not known at serialization, is fetched. A URL route that needs the same form still reuses the one builder.

A third exclusive action mode, `modalUrl()`, beside `url()` and `action()`. It was rejected once the Filament model was verified: Filament's `schema()` and `action()` coexist, the schema is the form and the action is its submit handler, so a modal form is an additive modifier on an action, not a rival to it. Modelling it as a third mode would have diverged from Filament for no gain.

Keeping the confirmation chrome additive, leaving `modalHeading()` bound to `confirm` and giving the form modal a separate chrome source. It was rejected under the breaking change policy: Filament's shape is the tiebreaker, a single modal chrome vocabulary is the superior design, and unifying now is cheaper than after more confirmation fixtures entrench the split. The additive path would have left two parallel chrome vocabularies and `modalHeading()` silently inert on a form modal.

A dedicated `refresh` effect shipped in v1. It was deferred because the redirect back already refreshes the props behind the modal, so a refresh directive would be redundant until partial reloads or a page abstraction exist.

The generic no route closure endpoint for prefill, option C at the checkpoint. It is the nicest developer experience and the eventual parity target, but it needs server side action resolution and a security boundary of its own, so it is deferred to a later record rather than rushed into this one.

## Consequences

An action can now carry a form, so the edit gesture lives in the table instead of a separate page, and the server can drive the client to open, close, and chain modals through a channel that reuses the notification delivery model. The effects channel is general: it is introduced for modals but its shape admits future effect types under the same tolerance and dedupe contract.

Confirmation's wire shape changes, a break confined to this workspace's own fixtures and one renderer binding, taken deliberately so the modal chrome vocabulary is unified from the first release that has more than one kind of modal. The renderer gains a mounted host beside the toaster, a second thing the host application wires once, and a second vendored overlay primitive.

The first non visit HTTP call enters the codebase, contained to a read only data fetch with every mutation still an Inertia visit, so the single mutation path the framework has relied on is unchanged.

## Deferred to later records

The generic prefill endpoint that resolves and runs a `fillForm` closure server side on open with no author route, the full Filament parity path for prefill.

A dedicated refresh effect for targeted prop refresh, revisited with partial reloads or a server page abstraction.

Modal footer action customisation beyond the form's own submit, Filament's `modalSubmitAction` and `extraModalFooterActions`, and slide over presentation, all of which port in name but are not needed for the edit gesture v1 serves.

Combining a form modal with a confirmation step, a form whose submit itself confirms, which Filament allows and v1 keeps mutually exclusive.

## Note (2026-08-18): the prefill url is a second authorization surface

A2's prefill sends a GET to the action's own url and reads the record out, while
the mutation sends its verb to the same url and writes it. The 2026-08-17 security
audit's finding M2 is that this collapses two authorization surfaces onto one
route, and that an author authorizing "the action" is making a decision about the
WRITE. Nothing in this design changes: sharing the url is what makes a per-row
prefill expressible from one serialized action template, and `prefill()` already
accepts a different url for an author who would rather split them.

What was missing was the warning. `docs/14-modals-and-effects.md` now states it
beside the snippet that teaches the shared-url shape, with the check on the BRANCH
rather than the route, and the playground's own demo has stopped merely admitting
the gap in a docblock and now guards the read (`UserPolicy::prefill()`), so the
demo teaches the guarded shape rather than the bare one.

## References

Filament v5 modal APIs verified live against `filamentphp/filament` at v5.6.8 and the modals guide at filamentphp.com/docs/5.x/actions/modals. Inertia v3 `useHttp` and error bag behaviour verified against inertiajs.com/docs/v3. Builds on ADR-0002 (node shape and tolerance), ADR-0007 (the notification channel and client seen id dedupe this extends), ADR-0008 (the deferred effects payload this fulfils), ADR-0014 (localization), ADR-0015 (confirmation and its hoisting, whose shape D8 supersedes), and ADR-0017 (closures and visibility). Decided under the checkpoint protocol recorded in the ADR-0016 amendment of 2026-07-17.

## Amendment 2026-07-17: modal lifecycle defaults (supersedes D5, revises D3)

The shipped record made two choices that read as safe but are backwards. Close was server driven, so every submit handler carried an explicit `Effect::closeModal()->send()`, the inverse of Filament v5, whose action pipeline closes the modal on the success path by default. Prefill was implied by any modal action, so a create modal that has no record to fetch still fired a read GET, papered over in the playground by returning an empty JSON object on `wantsJson()`. This amendment flips both defaults to match Filament and to delete the wart, verified live against Filament v5 and Inertia v3, and decided under checkpoint protocol v3 across two rounds: close on success and explicit prefill first, then naming, wire encoding, and lifecycle edges. Close on success and explicit prefill are breaking revisions of shipped behaviour, taken under the ADR-0016 breaking change policy with Filament's shape as the tiebreaker.

### A1 Close on success is the client default (supersedes D5)

On a successful submit the client closes the modal that submitted, scoped to that modal's own id, and the handler no longer sends a close effect. This matches Filament v5, whose `callMountedAction` pipeline falls through to `unmountAction()` on the non exception success path with nothing to configure (verified in `packages/actions/src/Concerns/InteractsWithActions.php` at v5.1.1). Filament offers no true keep open after a successful submit: its only lever is `halt()`, which throws before success runs, skipping `callAfter()`, the success notification, and the redirect, so it stops the action rather than keeping a completed one open. Oriel therefore takes default close as the behaviour and adds its own keep open extension in A3.

The mechanism is a modal context. `OrielModalHost` renders each `OrielModal`, and each modal provides a small context down the tree carrying its keep open flag and a close function scoped to itself. The `OrielForm` that owns the modal's schema injects that context and calls close in Inertia's `onSuccess`, unless keep open is set. A failure leaves the modal open: under Inertia v3 a validation failure is a 303 redirect back with errors flashed to the session, and the client decides success against error by inspecting `page.props.errors`, so a populated error bag fires `onError`, not `onSuccess` (verified against inertiajs.com/docs/v3). The error keeps open behaviour was emergent in the shipped renderer, a property of no code path closing on error rather than an asserted contract; the amendment pins it with a test.

`Effect::closeModal` and `Effect::closeAllModals` keep their place as the explicit tools for what the default cannot express: closing a modal other than the one that submitted, closing from a handler that did not originate in a modal, or clearing the whole stack. The API is unchanged. Because the default close is id scoped, a handler that still flashes a bare `closeModal` after the client has closed would be closing whatever is now on top, which is why the migration removes the calls that the default now covers.

Sub decisions recorded at the checkpoint: exactly one form per modal in v1; the client closes the submitting modal on success regardless of where the redirect lands, and a flashed `openModal` in the same response stacks on top, so a chain step nets one open modal.

This is the presentation agnostic handler property. Because the client closes the modal from its own context, one submit endpoint serves a page form and a modal form with no modal specific code in the handler. A handler validates, mutates, notifies, and redirects back, and it never learns whether its form was a page or a dialog.

### A2 Prefill is explicit and opt in (revises D3)

A modal action no longer implies a prefill fetch. An action declares it with `Action::prefill()`. Left unset, the modal opens instantly on its schema defaults with zero wire traffic and no fetch and no spinner. With the bare marker, `prefill()`, the client fetches the action's own URL with a content negotiated GET, the one route pattern D3 established for the edit gesture. With a string or a closure that returns a string, `prefill('/url')`, the client fetches that URL instead.

This deletes the create prefill wart. A create action has no record, declares no prefill, and fires no GET, so the empty JSON object the playground returned on `wantsJson()` to keep the always fetch behaviour happy is removed. Everything D3 says about the fetch itself, `useHttp`, content negotiation on one route, version and shape tolerance, and the loading and error and retry states, is unchanged; only the trigger moves from implicit to declared.

The auto detect alternative, inferring prefill from a `{key}` placeholder in the action URL, was rejected as magic that also fails for a page level singleton edit, which needs prefill but carries no `{key}`.

### A3 keepOpen, an Oriel extension (D3 naming)

Filament has no keep open after a successful submit, so its create another pattern is an extra footer submit action whose handler calls `halt()` to abort the close. Oriel adds a first class `keepOpen()` on the action. When set, the client does not close the modal on success, so a create another flow keeps the dialog open for the next entry. It is named for its behaviour under the `modalSubmitActionLabel` precedent, the convention for an Oriel modal control that has no direct Filament setter, and it is meaningful only on a form modal.

### A4 Naming and wire encoding (D3, D4)

The prefill verb is `prefill()`, not `fillForm()`. Filament's `fillForm()` takes inline data, sugar over `mountUsing()` that calls `$schema->fill($data)` with data the server already holds; Oriel's marker is a fetch instruction for data the server does not yet have when the table serialises, a different mechanism, so the Filament name would carry a false promise of inline data. `prefill()` also matches the existing `prefill` prop the renderer's `OrielForm` already exposes. The ADR-0016 Filament tiebreaker decides between otherwise equal designs, and these are not equal in mechanism.

Both keys ride inside the existing `modal` prop object: `modal.prefill` is `true` or a URL string, and `modal.keepOpen` is `true`. They are emitted only when set, so canonical minimisation keeps them absent by default, and both are guarded to schema mode: `prefill()` or `keepOpen()` on an action with no schema, on a confirmation, or on a url action throws at construction, the same fail then reshape discipline the other Action guards use. The protocol schema is untouched, since a props object admits new keys per ADR-0017 D6.

### A5 Lifecycle edges (supersedes the D5 edge cases)

Double close is idempotent. Closing a modal id that is not on the stack is a no op, which the stack's `filter` already guarantees and a test now pins, so a handler that still flashes `closeModal` after the client has closed causes no error. Escape and outside click are unchanged, a client only close that fires no effect. A close attempt during an in flight submit is blocked: while the form is processing, Escape and outside click are prevented, so a submit that then fails validation cannot lose the modal and the errors it is about to show. The loading state gates on prefill presence only, which was already true by construction: a modal with no prefill starts in the ready state and shows no spinner, and only a prefetching modal shows the loading, error, and retry states. The default close and a flashed `openModal` in the same response are ordered deterministically by the id scoping in A1: whichever runs first, the submitting modal leaves by its id and the next step arrives, so the stack settles to the next step either way. The chained modal autofocus gap the shipped renderer carried, where a modal that opened already in the ready state never focused its first field because the focus watch only fired on a state change, is closed at the same time by focusing on the first ready state including the initial one.

### Consequences of the amendment

Submit handlers shed their close boilerplate: in this workspace the two user handlers and the three chain steps drop their `closeModal` calls, and the create modal's empty prefill route is removed. The default is now Filament's default, and the two escape hatches, `Effect::closeModal` and `keepOpen()`, cover the cases the default does not. The abrupt unmount that a server driven close still performs, against the animated close a user driven close plays, is left as is; a unified close transition is a rendering concern this lifecycle record does not open. Migrating a consumer built on the shipped D5 contract means deleting the now redundant `closeModal` from handlers whose form lives in a modal, adding `prefill()` to any edit action that relied on the implicit fetch, and removing any empty prefill route added to satisfy a create modal.

### References for the amendment

Filament v5 close on success, `halt()`, `cancel()`, `fillForm()`, and `modalSubmitActionLabel()` verified against `filamentphp/filament` at v5.1.1 (`packages/actions/src/Concerns/InteractsWithActions.php`, `Action.php`, `CanBeMounted.php`, `CanOpenModal.php`) and the modals guide. Inertia v3 `onSuccess` and `onError` branching on `page.props.errors`, the 303 redirect back with flashed errors, and `useHttp` verified against inertiajs.com/docs/v3. Decided under checkpoint protocol v3 (ADR-0016 amendment of 2026-07-17).

## Amendment 2026-07-17: unified close transition (resolves the A5 deferral)

A5 left the close transition as a rendering concern this record did not open, on the reading that a user driven close already played the vendored dialog exit animation while only a server driven close unmounted abruptly. Building the page abstraction surfaced that the reading was too generous: no close animated. `requestClose` set the modal's local `open` to false and emitted its close in the same call, and the host removed the entry from the stack in the same reactive flush, so the `OrielModal` and its teleported dialog content unmounted before the `data-closed:animate-out` exit had any window to run. The reka primitive keeps its content mounted through the exit animation only while its own component instance survives, and here the instance was torn down by its parent in the same tick. A user dismissal, a successful submit, and a server `close-modal` or `close-all-modals` effect all reached this same abrupt unmount, the effect paths most directly of all, since they spliced the stack straight from the host without ever touching the modal's `open` state.

This amendment routes every close through one animated path: `open` goes false to start the vendored exit transition, and only once it has run does the modal emit its close for the host to remove it from the stack. The removal is deferred by a timer matched to the vendored `DialogContent` exit duration, the testable mechanism, since reka drives the visual animation off the same `open` state and the timer governs only when the finished modal leaves the stack. A repeat close for the same modal, a user click racing a flashed `close-modal`, is idempotent through a scheduled guard, and the pending timer is cleared if the modal unmounts for another reason first. The two server effects no longer splice the stack directly; they mark the target entry closing so its `OrielModal` runs the identical transition, which keeps the animated close and the id scoped settle from A1 intact. A programmatic hard clear with no transition stays available for a route change or a test teardown.

Nothing on the wire or the protocol moves: the closing marker is client side stack state, not a node prop, so the schema does not bump and no fixture changes. `Effect::closeModal` and `Effect::closeAllModals` are unchanged. The behaviour is pinned with a Vitest fake timers test that asserts a close does not leave the stack until the transition duration has elapsed, and that a doubled close removes the modal exactly once.

## Amended by ADR-0145 (2026-10-19)

The claim that the name `fillForm()` would carry a false promise of inline data no longer holds: `fillForm(array|Closure|null)` ships as a data only prefill beside `prefill()`, and refuses a closure that resolves to a url or a bool.

## Amendment (2026-11-30): the default modal width is v5's 4xl, BREAKING

The renderer drew an action's modal with no `modalWidth()` at `lg`, and a slide-over at `md`. v5's `getModalWidth()` (`actions/src/Concerns/CanOpenModal.php:662-673`) answers the action's own width, else `md` for a confirmation, else `4xl`, a slide-over included. No ADR recorded `lg` as chosen, so the renderer's default is aligned to `4xl` for a dialog and a slide-over (renderer `src/lib/modalWidth.ts`, test `tests/modal-width-default.test.ts`, red before the change). A confirmation is drawn in its own alert dialog and is not affected. BREAKING: every form and content modal without `modalWidth()` is now wider; pass `modalWidth('lg')` to keep the old width.

**Amendment (2026-11-30, a confirmation's width is v5's). BREAKING.** A confirmation was drawn in the vendored alert dialog at its `sm` width whatever `modalWidth()` said. v5's `getModalWidth()` (`actions/src/Concerns/CanOpenModal.php:662-673`) answers the action's own width, else `md` for a confirmation. No ADR chose `sm`, so the renderer's `OrielConfirmDialog` now draws the confirming node's `modal.width`, else `md` (renderer `src/lib/modalWidth.ts` `confirmationWidthClass()`, test `tests/confirmation-width.test.ts`, red before the change). A repeater or builder item's confirmation sends no width and draws at `md`. The wire is unchanged. Migration: pass `modalWidth('sm')` to keep the old width.

## Amendment (2026-12-02, round 24): the shared bag takes what it draws

An effect, a created option or an updated option sent while an answer was built was drawn on that answer and left in the session flash, so the next request drew it again, as a toast did until the shared bag began to pull it. The bag now takes the effects (`Effect::pull()`) and both option channels (`OptionResult::pull()`) out of the session as it draws them. One sent before a redirect still arrives once on the visit that follows. `flashed()` still reads without taking. Falsifier: `tests/FlashChannelsAcrossRequestsTest.php`, two requests in a row through the web group, read from the answers.

## Amendment (2026-12-02, round 25): the halt is taken too

The `halted` prop (the flash a halt leaves, `ActionLifecycle::HALTED_FLASH_KEY`) was read with `session()->get()`, so a halt whose answer was built in the same request was drawn on that answer and again on the next, which kept the next form modal open. `ActionLifecycle::pullHalted()` (was `halted()`, internal) takes it as the shared bag draws it. A halt sent before a redirect still arrives once. Falsifier: `tests/FlashChannelsAcrossRequestsTest.php` ("draws the halt of an answer on that answer only").

## Amendment (2026-12-09): a modal returns focus to the control that opened it

A modal opened through the host returned focus to the page body when it closed, whenever its opener was not the focused element as the dialog mounted. reka captures that element in `DialogContentImpl`'s `onMounted` and returns to it from `DialogContentModal`'s close handler (there is no `DialogTrigger` here). An action that opens after a mount pass (the core `ViewAction`, any `mountUsing()`) disables its button while the pass is in flight, which blurs it, and a row click fires its record action button with `click()`, which never focuses it, so both mounted with focus on the body. The stack entry now carries the opener (`OrielModalInstance.opener`, the 7th argument of `open()`), set by `OrielAction` and `OrielActionGroup` from their own trigger element, and `OrielModal`'s `closeAutoFocus` handler focuses it when it is still in the document, ahead of reka's own return. Escape, the Close button and a submit that leaves the page in place all go through that handler. A nested modal returns to the control inside its parent that opened it. `modalClickThrough()` still suppresses the return. No option and no wire change. v5 returns focus to the mounted action's trigger. Falsifier: `tests/Browser/OrielModalFocusReturnTest.php` in the playground (a row `ViewAction` button and a row click were red before, a plain action button was already green), and the renderer's `tests/modal-opener.test.ts`.
