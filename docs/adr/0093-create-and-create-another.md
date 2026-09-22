# ADR-0093: Create and create another, and the token that was minted once

Date: 2026-09-22
Status: accepted

The last member of `createOptionForm`'s residue, and the last of gap position 6's five carried work items. Built at S, down from the M on the row. The M came from one clause of this project's own correction being on the wrong side of a seam, and the build found a shipped defect no record names.

## D1. The clause that sized it wrong

The 2026-08-13 correction, repeated on the parity row and in the gap map, reads:

> A faithful port needs a per-submit close decision **threaded from the button through the modal into the form's success handler** — new machinery on a shipped seam.

**Its first two halves hold and were re-confirmed at the current code.** `keepOpen` is snapshotted as a plain non-reactive boolean into the modal context at provide time, so it cannot make one submit close while another stays. And `extraModalFooterActions()` renders ordinary Action nodes that dispatch their own urls, not a second submit for the form beneath them.

**Its third half is where the M came from, and it is wrong about location rather than about mechanism.** "Threaded from the button through the modal into the form's success handler" implies changing `OrielModalContext`, the provide in `OrielModal`, and the host's stack entry. In the shipped code the submit button and the `onSuccess` that owns the close branch are in the SAME COMPONENT, forty lines apart, inside one `<form>`. The decision is a local `ref`, set by a click handler before the native submit event fires and read by the success handler below it.

**Nothing crosses the modal but a label string**, on the route `submitLabel` already takes. `composables/orielModals.ts` is untouched, the provide is untouched, and the host's stack entry is untouched.

**And half the feature was already shipped.** v5's `$schema->fill()` after a create-another is Oriel's `resetOnSuccess`, already bound and already implemented; v5's append-under-multiple is `applyCreated`'s own branch, which matches it exactly.

## D2. The gate is v5's, and it is not arbitrary

v5 gates the affordance to `isMultiple()` (`forms/src/Components/Select.php:289` at v5.8.4). Keeping the gate is the port rather than a shortcut, and the reason is on Oriel's side as much as v5's: a multi-select APPENDS a created option to what is chosen, a single one REPLACES, so a second create on a single select would silently discard the first. Oriel's `applyCreated` already splits exactly that way.

There is no author setter, in either framework. The word is chrome and the affordance is the feature.

## D3. The defect the build found, which nothing named

**The correlation token was minted ONE PER MODAL OPEN**, which was correct until a modal could submit twice.

A token is consumed on arrival: added to a module-level `seen` set and deleted from the handler map. A second create inside one open re-sent the same token, so the arrival short-circuited on `seen.has(...)` — **before** even the dev warning about a token no select is waiting on. The second created option was not appended, not selected, and nothing was logged.

ADR-0046 S2 states the one-per-open design as what makes idempotence structural: *"A fresh token is minted per open, which is what makes that structural."* That is precisely the assumption this member breaks.

**The fix is small and the reason it is small is worth keeping.** `bodyFrom()` reads `props.submitExtras` at submit time, so re-minting into the same extras object the modal already holds is observed with no new reactive plumbing. Six lines, in `applyCreated`.

**The assertion for it is on the REQUEST, and it had to be** (rule 9). A DOM check passes on the broken path for the FIRST create and fails only mysteriously on the second. The browser layer asserts two POST bodies carrying two DIFFERENT tokens, and the renderer test asserts the token on the still-open modal has changed after an arrival. Both were verified against the DEFECT rather than the fix: restoring one-token-per-open turns each of them red.

## D4. `createOptionAction(Closure)`: refused, third time, same ground

Its whole purpose is handing the author the built `Action` object to mutate (`Select.php:182-187`, applied at `:300-304`). Oriel builds no such object for a field. ADR-0046 refused it, ADR-0053 and ADR-0061 refused it again, and the two chrome levers it reaches in v5 already ship here as Oriel-only names, so the refusal costs an author nothing they cannot otherwise reach.

With that, the row is built out to its refused edge and reaches `settled`.

## Rule 6, and the brief's premise for it does not survive contact with the transport

The session brief said this member "ships a WRITE (an inline create posts), so the CSRF live click is OWED for it". **The transport claim behind that is wrong.** The create-option submit is `form.submit()` on Inertia's own `useForm` — an ordinary visit, not the non-visit seam. `OrielForm.vue`'s import block carries no `@/lib/nonVisit`, against nine other callers as the positive control. Rule 6's archetype is a BESPOKE mutating transport that forgets the token (ADR-0033's cell edit read a meta tag that did not exist and 419'd on every real click); this is the framework's most-exercised write path, with Inertia's own XSRF handling. And create-another adds no write path at all: it re-fires the identical POST to the identical url with the identical body shape.

**The live pass was done anyway**, because the two-submit loop is worth clicking whatever the CSRF question. On `https://oriel-playground.test/oriel-projects/1/edit`, with a request probe armed: pressing "Create & create another" kept the modal open and cleared the box, pressing the ordinary submit closed it, **two POSTs went out carrying two DIFFERENT tokens**, and BOTH created labels ended up selected in the field. An earlier attempt with an empty name came back **422 with "The name field is required."** rather than 419, which is the positive control that the request reaches the server and is validated normally.

## Verification

- Wire: `fixtures/nodes/select-create-another.json`, an ADDITION. Its single-valued sibling `select-create-option.json` did NOT move, which is the multiple() gate proving itself as well as the additivity check.
- Renderer: the second submit appears only with the word, keeps the modal open where the ordinary submit closes it, resets whether or not `resetOnSuccess` was set, and **does not leak its decision into the next submit** — without that last case one create-another would turn the modal into a keepOpen modal for the rest of its life.
- The two token assertions above, each verified against the defect.
- Rule 6: stated in full above, with the live result.
