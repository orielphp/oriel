# ADR-0074: The notice for an error the renderer can place on no field

- Status: accepted
- Date: 2026-09-03
- Supersedes: nothing. Amends nothing. Discharges the "Filed, not built" line at the end of `0073-validation-composition.md` D8.

## Context

`docs/05-forms/07-validation.md` states a contract: "A form may never hide a validation failure. That is a contract, not a nicety: a user who submits a long form, sees it refuse to save, and finds no error anywhere on screen has no way forward."

Three mechanisms keep it. A field draws its own message. A compound field draws its children's, folded under its own name (ADR-0027 D2). A concealing container reveals and marks the region holding a failure (ADR-0032 T2), and a repeater whose row is gone says so in its own words (ADR-0043 amendment 2). ADR-0073 added a fourth, structural one: a field the server computes as hidden derives `exclude`, so no rule can fire on a field that is not drawn.

ADR-0073 D8 found the hole in that set, and found it in the way that matters most: **the browser layer stayed GREEN under a mutant that produced the state**. An error keyed to a field the schema does not render is drawn nowhere, and in the DOM that is indistinguishable from a 422 onto the visible fields alone. The record filed the fix at S and named the shape ("the renderer's existing removed-row notice").

The structural derivation is not absolute, which is why the hole is reachable rather than hypothetical. ADR-0005 makes the application's `FormRequest` the authority over any key it names itself, and ADR-0073 kept that: a request writing `'tax_reference' => ['required']` replaces whatever the schema derived for that key, including a derived `exclude`.

**And it was reachable on a shipped page, which this session found rather than assumed.** The playground's "A saved order" form POSTed to `oriel-reactive.store`, which binds `ReactiveAccountRequest`, whose composed rules come from the ACCOUNT form. Nothing on the saved-order form answers for `type`, and `type` is required there. Pressing "Save order" returned `422 {"type": ["The account type field is required."]}` and the page drew **nothing**: measured live at `http://oriel-playground.test/oriel-reactive`, zero `[role=alert]` elements and zero visible text matching required/invalid/error. That is the contract broken in the product, and it is what made the red-first evidence a live defect rather than a staged one.

## Decision

**D1: The form draws any error key no field on the page answers for.**

"Answers for" is the fold the form context already applies (`errorKeysFor`, ADR-0027 D2): a field's own name, or a dotted descendant of it. One rule draws both boundaries the notice needs. A key with a field is left to that field. A key under a COMPOUND field's name is left to the compound field, so `lines` answering for `lines.4.hours` is what keeps this notice off the removed-repeater-row case that already has its own wording.

**D2: The walk that collects placeable names STOPS AT A FIELD.**

`orielConcealedErrors.ts` already ships `collectFieldNames()`, the ADR-0032 T2 subtree walk, so this is its second consumer rather than a new mechanism. The sibling walk it needed differs by one line, and the difference was measured rather than assumed:

- A repeater's rows and its template carry QUALIFIED names on the wire (`items.0.title`, `items.*.title` — `fixtures/nodes/repeater.json`), so descending through a compound field could not mask a top-level key even if it happened. **The first draft of this record claimed it could, and that claim was false.**
- The case that IS real is a Select's create-option schema, which rides in a `create-option` slot and carries BARE names: `fixtures/nodes/select-create-option.json` emits a field called `name` under a select called `team_id`. Those keys belong to a different request and a different form (ADR-0046), so collecting them would make a top-level `name` failure look drawable while nothing on the page draws it.

Stopping at the field subsumes the explicit `createOption` guard the sibling walk needs, and it is load-bearing: a mutation that removes the `continue` reds exactly the test written for that case.

**D3: The notice is scoped to the form whose own submit was refused.**

Not a refinement, and found while building rather than by a report. Inertia's error bag belongs to the PAGE, and a form setting no `errorBag` reads the same object every other form on the page reads. Every key of a sibling form is therefore a key this form has no field for, so without a scope the notice would fire on the form the reader never touched — which is worse than the silence it replaces. The reactive demo page holds three forms, so this is the shipped shape and not a contrived one.

The truthful predicate is not "this bag holds a key I cannot draw" but "the answer to MY submit holds a key I cannot draw", and only the form that submitted knows which it is. Inertia's `onError` is where it is told. A fresh submit retires the previous verdict.

**D4: It carries the server's message verbatim and invents no field label.**

The label it would invent names the one thing the situation guarantees is off screen. The server's message is the only honest description of the failure available at that point, so the notice is a chrome sentence plus those messages and nothing else.

**D5: The chrome is one node-owned translatable string, emitted unconditionally.**

`oriel::forms.orphan_errors`, resolved through `chrome()` in `Form::resolveProps()` exactly as `src/Schema/Components/Wizard.php:206@4232591cd4` does. This is the record's ONLY wire movement, and it is unconditional for a reason rather than by convention: the form cannot know at serialization time whether the response it is about to send will carry an unplaceable key. Eight fixtures carrying a form node gained the member; the renderer keeps the English copy as a tolerance fallback (ADR-0014).

**D6: `role="alert"`, placed beside the submit.**

Announcement is not a placement question, so the placement is a sighted reader's question, and the answer for a long form is where the reader's attention already is: they pressed a button and nothing happened.

## Consequences

**This is one of the few places Oriel goes past parity rather than toward it,** and the claim is verified rather than inherited. At v5.7.8 (`filamentphp/filament`, `c75e0a9`) every error v5 draws is drawn inside a field wrapper: `packages/forms/src/Components/Field.php:488` emits the error list and `:500` the single-message form, and `field-wrapper.blade.php` is the only view in the monorepo that reads `$errors->`. `$errors->all()` and `$errors->any()` return ZERO hits across `packages/**`, against a positive control that `errors->` returns three files (all field level) and `data-validation-error` returns five sites. There is no error-summary component, view or class. **A v5 form refused on a key it does not render is refused silently too.**

It is a smoke alarm rather than a feature. Seeing it means an application's rules and its schema disagree about which fields exist, and the documentation says so, with the two shapes that produce it and the fix for each.

**The playground defect is fixed rather than left as the demo.** `savedOrderForm()` is extracted with its own route and its own `SavedOrderRequest`, so its rules come from its own schema; the general lesson is recorded there, that pointing two forms at one route points them at one set of derived rules. A deliberate demo replaces it: `orphanNoticeForm()` plus `OrphanNoticeRequest`, whose `ownRules()` override a derived `exclude` with a `required` on a conditionally hidden field. Both branches ship and each is the other's positive control — on the company branch the identical rule is drawn beside its own field and the notice stays away.

**What the browser layer can now see.** ADR-0073 D8's finding was that a DOM cannot detect this class of defect. That was about the ABSENCE. The PRESENCE of a notice is detectable, which is the whole point of building it, and the mutation check measures it: with the notice suppressed, five of the six browser tests go red. The sixth is the positive control, which asserts the notice is absent and correctly still passes.

## Verification

- **Red first, on a live defect.** The saved-order submit was measured before anything was built: `422` keyed `type`, zero `[role=alert]`, zero error text on the page, POST confirmed in the network log.
- **Mutations, three, each detected.** Notice never finds an orphan → 6 renderer tests red. Own-submit gate removed (D3) → exactly the sibling regression red. Walk descends into fields (D2) → exactly the create-option masking test red.
- **Browser mutation under rule 8**, with BOTH the renderer and the playground rebuilt: 5 of 6 red.
- **Keys at the raw response** (rule 9's reason), including 0c's regression with its positive control that the route still refuses what its own schema declares.
- **axe on the settled notice in both modes**, under `withoutMotion`.
- **Visual pass in both modes at 1280x900**, with the resolved background read before trusting either capture — which is what caught that the first "light" capture was dark, the root class being `dark`.
- **Rule 6 does not apply to the notice itself** (renderer-drawn state off an error bag already on the client), and the parts it does apply to are the submits, whose live behaviour is recorded above rather than inferred from Pest.

## Filed, not built

- **A dirty gate on the retirement of the notice.** The notice survives until the next submit or a success, which is correct for a verdict, but a reader who fixes the underlying cause elsewhere (choosing the other branch, say) keeps reading a notice about a state that no longer holds. The retire-on-edit discipline (ADR-0043 amendment 4) is the shape; whether an unplaceable key can be retired by an edit it has no field for is the question, and it has no cheap answer, since the edit that would answer it is by definition not to that field. **S to decide, XS to build once decided.**
- **The notice has no counterpart on a non-navigating save** (ADR-0068). A `saveUsing()` write answering 422 on a key no field answers for is in exactly the state this record closes for a submit, and it draws nothing. It is not shipped here because that surface's failure classification is ADR-0035 Part B's rather than the form's error bag, so the two would need reconciling first. **S, and its consumer is any application that adopts both records.**
