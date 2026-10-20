# ADR-0041: Wizard and multi-step actions

Status: accepted

Date: 2026-07-27

## Context

Bundle 4 of the second election was named "the non-navigating validation primitive", and the roadmap called it the keystone: a new node type plus a non-visit endpoint contract, unblocking four consumers that all name "a lightweight non-navigating validation callback Oriel does not define" as their blocker.

ADR-0040 established the question that predicts correctly, now recorded as standing rule 10: ask where v5 does the work and whether Oriel owns that seam, not whether the method could be named. Applied here, that question has an uncomfortable target. Laravel's validator owns validation. Precognition is a shipped seam for validating without executing. Oriel already uses it, for `live()` fields (ADR-0005) and for compound-field parent-level scoping (ADR-0027 S2). So the first deliverable of this session was not a feature but a verdict on whether the primitive the bundle is named after needs to exist at all, and on whether the four named consumers share one need.

Both verdicts ship regardless of what else did. Every claim about Laravel and Filament below was verified against the installed packages on this date rather than inherited.

## The audit

### P1: no new primitive, and no new endpoint

Verdict: **(a)**. A Wizard composes from shipped parts. One `OrielForm` holds every step's fields, the steps partition them visually, "next" sends a Precognition validate-only request scoped to that step's fields, and the final submit posts everything exactly as today. The only new wire surface is the layout nodes.

The research that decides it, read from `laravel/framework` and `laravel-precognition` as installed:

- Detection is the request header `Precognition: true` (`Http/Concerns/CanBePrecognitive.php:53`). Scoping is `Precognition-Validate-Only`, which the client sends comma-joined (`laravel-precognition/dist/client.js:160`).
- Success is **204** with an empty body and `Precognition-Success: true` (`Foundation/Precognition.php:16-18`). Failure is **422** with `{message, errors}`.
- The controller body never runs. The middleware rebinds the route dispatchers, and those resolve the route's parameters (which is what runs a `FormRequest`) and then `abort(204)` unconditionally (`Foundation/Routing/PrecognitionControllerDispatcher.php:19-26`).
- Scoping filters **rules, not errors**, before validation runs: `FormRequest::createDefaultValidator()` calls `$validator->setRules($this->filterPrecognitiveRules(...))` (`Foundation/Http/FormRequest.php:181-185`), and `setRules()` resets the rule array and re-adds only the filtered subset. An unscoped rule is never registered, so it never executes: no `unique` query, no rule closure. `$request->validate()` gets the same treatment through a macro (`Foundation/Providers/FoundationServiceProvider.php:150-159`), so a wizard does not force a `FormRequest` class on an author who does not want one.
- The validator sees the **whole payload**: `validationData()` returns `$this->all()` unconditionally (`FormRequest.php:195-198`).

The load-bearing finding is how a validate-only key is matched (`CanBePrecognitive.php:35-46`):

```php
$regex = '/^'.str_replace('\*', '[^.]+', preg_quote($pattern, '/')).'$/';
```

Per **rule key**, anchored, with dots escaped and `*` standing for exactly one segment. So `invites` matches the rule key `invites` and never `invites.*`; `items.*.name` matches `items.0.name`. That single line is also the explanation for a behaviour Oriel already shipped without knowing why: ADR-0027 S2's compound fields validate parent-level rules because a parent name cannot match a child rule key. Research that decays got re-derived and explained a decision that keeps.

Cross-step rules therefore work, with one asymmetry that is inherent rather than fixable. A rule on a later field referencing an earlier one resolves correctly under scoping, because the earlier field's VALUE is in the payload even though its rule is not in scope. A rule on an earlier field referencing a later one is evaluated while the later field is still empty. The contract is stated in the docs rather than worked around: put a cross-step rule on the later field.

On the final submit no Precognition header is sent, so every rule runs. An earlier step that became invalid after the reader passed it fails there, which is what the reveal contract in W2 exists for.

Option (b), an Oriel-owned validate-only endpoint, was recommended against because nothing could be named that Precognition cannot do here; it would buy a second authority over validation that ADR-0005 deliberately refused. Option (c), shipping rules to the client, is the same refusal in a different shape.

### P2: three needs, not one

The roadmap claimed this bundle unblocks Wizard, `Tab::deferBadge()`, bulk `fillForm()`, and `createOptionForm()`. Verified against v5.6.7, that framing is wrong in the same way the sugar annotation was wrong: it was produced by matching a phrase ("non-navigating callback") rather than by asking where the work happens.

- **Wizard** is validation. It belongs here.
- **`Tab::deferBadge()`** is a non-navigating value FETCH. `Tabs::getDeferredTabBadges()` is an `#[ExposedLivewireMethod] #[Renderless]` method that computes badge values server side, and the Alpine component calls it from `init()` immediately after mount (`schemas/resources/views/components/tabs.blade.php:88-97`). There is no `rules()` or `validate()` anywhere near it. Oriel's analogue is the ADR-0031 async options GET, not this.
- **Bulk `fillForm()`** needs a selection-carrying GET. Oriel's prefill is a GET round trip (ADR-0018 D3) and a GET cannot carry the `{records, mode, deselected}` envelope in a body. That is a transport problem, and it is ADR-0026 D3's deferral unchanged.
- **`createOptionForm()`** needs modal-in-modal, which the stack already supports, plus a channel that merges a created id back into the PARENT form's field state. Oriel's effects channel carries effects, not return values into an opener. Third need, and the only one of the four with no obvious existing shape.

The roadmap rows are re-annotated accordingly. An inflated unblocks-list distorts sizing exactly the way the sugar annotation did, and three of these four would have been sized as free riders on a bundle that does nothing for them.

## Scope

Shipped: the `Wizard` and `Step` nodes with the elected surface, the step gate's client half over Precognition, `Action::steps()` with its guards, a page demo, a multi-step modal demo, and the conversion of the playground's effects chain. Plus two ADR-0040 corrections made while researching this one, recorded in that ADR's amendment: `filteredQuery()` now refuses a table with a selectability predicate, and `deselectAllRecordsWhenFiltered(false)` ships.

Not shipped, by verdict: any new validation endpoint (P1), and the `deferBadge` / bulk `fillForm` / `createOptionForm` consumers, which are three separate needs (P2).

## Decision

### W1: the surface, and the progress affordance

`Wizard::make(array $steps = [])` mirrors v5's own signature, which takes the steps (unlike v5's `Tabs::make()`, which takes a label, and which Oriel mirrors separately). `steps()` sets them, `Step::make(string $label)` requires its label, and `description()`, `icon()`, `completedIcon()`, and `columns()` decorate it. Step identity is the ADR-0002 node key derived from the label, exactly as `Tab`'s is and for the same two reasons: the renderer needs a stable value to activate by and to persist, and a positional index would break the moment a `visible()` condition removed a step.

All four optional behaviours were elected: `persistStepInQueryString()`, `startOnStep()`, `skippable()`, and the `nextAction()` / `previousAction()` customisers.

`skippable()` is ported with v5's real behaviour stated rather than its name taken at face value. `Wizard::nextStep()` wraps its ENTIRE validation block in `if (! $this->isSkippable())` (`schemas/src/Components/Wizard.php:92`), so a skippable wizard validates nothing on advance. It removes the gate; it is not a navigation shortcut. The docs say so.

The footer customisers take v5's closure shape (the callback receives the default Action and returns it modified) and DIVERGE in what is read back off it. In v5 the returned object is a real Action that Livewire dispatches. Here the control is a client gesture that issues a validate-only request and moves a local index, so it has no `url()` and no `action()` to carry. Only `label` and `color` reach the wire, and an Action carrying anything else is refused **by name** rather than silently trimmed, which is the inert-control line the project doctrine draws.

**The progress affordance is not a tablist**, and the ARIA reality decided that rather than taste. v5 renders `<ol role="list">` with an `aria-label`, each step a `<button>` carrying `aria-current="step"` when active and `disabled` when unreachable (`schemas/resources/views/components/wizard.blade.php:52-75`). Oriel mirrors that, and refuses one part of it: v5 also puts `role="tabpanel"` on each step's panel while nothing anywhere carries `role="tab"` and no tablist exists (`wizard/step.blade.php:26-32`). An orphan tabpanel is an invalid ARIA relationship rather than a pattern, so a panel here is a group named by its own step button. Recorded divergence, alongside the DatePicker trigger's accessible name and the labelled select-all checkbox.

A real tablist was rejected outright: APG tabs are freely navigable, and a gated wizard's forward markers are disabled, so roving arrow-key focus would advertise navigation the widget refuses.

Reuse is explicit. The ADR-0032 T2 `useConcealedErrors` composable is used verbatim, the T3 replaceState persistence and its "only a step the wire declares" URL guard are lifted unchanged, and `collectFieldNames()` serves both the error match and the gate's field list. What is new is the gate, the ordering, and the progress list.

### W2: one form, every step rendered, and what "next" sends

All steps' fields live in ONE form and are all present in the DOM, concealed rather than mounted per step. This is the ADR-0032 T1 decision applied for the same reason with more force: unmounting drops each field adapter's local state on every move, and it would leave a revealed erroring step with no rendered error at all, which is precisely the failure the reveal contract exists to prevent. `display: none` also removes a concealed step's fields from the tab order, so the reader cannot land inside a step they cannot see.

**A step's "next" sends both `name` and `name.*` for every field it owns.** Names alone would be the same scope a `live()` blur already sends, which is tidier, and it would let a compound field's child rule slip past the gate and fail at the final submit instead — a failure the gate should have caught, which the reveal contract would then have to clean up after. The asymmetry with the blur scope is deliberate and recorded here rather than quietly aligned: a blur checks one field for the reader's benefit, a gate certifies a step.

Advance is blocked on that step's own validation only. Nothing earlier is re-checked (it was gated on the way through) and nothing later is checked (its rules are not in scope, so they are not registered).

**Three outcomes, deliberately distinct.** `onPrecognitionSuccess` advances. `onValidationError` stays put, with the errors the client has already merged scoped to this step's patterns (`omitByPattern` in `validator.js:246,261`, which is why a step-one failure never clears step-two errors). Anything else is a transport failure: the precognition client's status-handler map covers 401, 403, 404, 409, 422, and 423 only (`client.js:213-220`), so a 419, a 429, or a dropped connection reaches neither handler. Those are detected through `onFinish`, which runs in a `finally` and therefore always fires and always after whichever handler ran; reaching it with neither having fired means the check could not be made. The reader is told and left able to retry. **A network failure must not read as an invalid step**, which is the ADR-0035 Part B classification applied to a new call site.

**The reveal contract**, extended from ADR-0032 T2. Marking is enough for tabs, where every tab is one click away. In a forced-order wizard a step you are not on is not on screen, so revealing NAVIGATES: the wizard moves the reader to the earliest step carrying an error, and marks every erroring step besides. Revealing forward is unreachable by construction, since the submit exists only on the last step and every earlier step was gated to get there.

### W3: a Wizard outside a Form is legal

Recommended for refusal at construction, on the argument that a wizard without validation is Tabs. **Elected the other way at the checkpoint**, and the election is more coherent than the recommendation was: `skippable(true)` produces exactly the same object, so refusing a gate-free wizard while shipping a flag that removes the gate would have been contradictory. v5 has no guard here either, though that was reported as an absence rather than an endorsement (no test, no doc, and an infolist wizard there would advance on every click because entries carry no rules).

Where there is no enclosing form there is nothing to validate, so every step advances freely, and the docs present it as a read-only progress display.

### S1: `Action::steps()`, and who owns the footer

`steps()` mirrors v5's `Actions\Concerns\HasWizard::steps()`, which sets a wizard flag and calls `schema($steps)`. Oriel goes one layer further: the steps become a single `Wizard` node and THAT becomes the schema, so `steps()` inherits every form-modal guard already on the class rather than restating any of them. It requires the `action()` it submits to, refuses `url()`, and refuses `requiresConfirmation()`, all for free.

Refused, in both declaration orders: `steps()` beside `schema()` (the steps ARE the body, so one would silently discard the other), and a second `steps()` call. **Also refused: `extraModalFooterActions()` beside `steps()`.** v5 does not refuse this pairing, it silently drops it — `CanOpenModal::getModalFooterActions()` returns `[]` whenever `isWizard()` (`actions/src/Concerns/CanOpenModal.php:358-360`) — and reproducing the drop would ship a call that compiles, serializes, and does nothing. Legal and unaffected: `modalContent()` and `modalContentFooter()` (they ride the modal-content SLOTS, so they cannot collide with the wizard in `children`), `slideOver()`, `prefill()` (one fetch fills every step), `keepOpen()`, and `steps()` on a `BulkAction`.

**The footer is wired by inference, and the core's own refusals are what make the inference provable.** Because `schema()` and `steps()` refuse each other, a stepped action serializes exactly one wizard node as its whole body. The renderer's rule therefore lives in ONE place, `OrielForm`: when a form's only child is a wizard, the form hands the wizard its submit and draws none of its own. A modal inherits that without knowing wizards exist, because a modal body IS an `OrielForm`. A wizard sitting beside other content gets no such ownership and draws only Back and Next, leaving the form's submit where it was.

### S2: the chain converted, and the escape hatch kept

The playground's fixed three-step effects chain (four routes, seven controller methods) becomes one `Action::steps()` and one route. One effects-chain demo survives, and its claim is now true rather than asserted: it used to be a fixed-depth chain, which a wizard can express, so it demonstrated the mechanism without demonstrating the capability. Its second step is now COMPUTED from what the first submitted, so a solo setup never sees the member step at all.

That is the genuine Oriel-only capability the parity doc claims and now has a demo behind: a wizard's steps, in Oriel and in v5 alike, are declared before the reader answers anything. Losing it would have removed a real capability from the report to save a demo.

Churn: the chain's browser pin was rewritten around the computed branch (one branch there, the other in the wizard suite, so both halves are covered), and two Feature blocks were re-pinned. The action-node count on the actions page went UP by one, which is worth saying because "converted a chain" sounds like a removal: what the conversion removed was four routes and three controller methods, not a node.

### S3: fixtures and the additive scan

Three fixtures, none touched: a wizard inside a form (the gated case, carrying the decoration set and a compound field so the `name.*` half of the scoping has something to bite on), a bare wizard outside a form (the W3 case, whose legality was decided at a checkpoint rather than derived, so it earns its own frozen artifact), and an action with steps.

The change is additive and it is PROVEN rather than asserted: no pre-existing fixture is touched, and new node types cannot alter a tree that does not contain them. The only pre-existing serialization touched at all is the ADR-0040 amendment's `keepSelectionWhenFiltered`, which rides only when an author asks for it.

## Consequences

The bundle named "the non-navigating validation primitive" shipped no primitive and no endpoint, and that is the finding rather than a shortfall. The seam already existed, in a package Laravel ships and Oriel already depended on; what was missing was a layout node and a client gate.

`OrielFormContext` grows one method, `validateOnly(patterns, outcome)`. It is the second thing a field adapter's context can do beyond read and write, and its three-way outcome is the shape any future scoped check should reuse rather than re-invent.

A new `check` icon joins the curated registry, because `completedIcon('check')` is the commonest thing an author will write and it would otherwise warn.

One documented hazard turned out to be worth a guard, and the evidence arrived within the hour. ADR-0040 S2 left `filteredQuery()` answering on a table with a selectability predicate, with the danger written at the point of use. Making it throw immediately caught the playground's own bulk role change resolving a `mode=all` selection that way, so it could have updated the workspace owner the table renders no checkbox for. The docs were written, the docs were read, and the wrong call shipped anyway. A doc note is not a boundary on a write path.

## Rejected

- A new non-navigating validation endpoint (P1 option b): nothing was found that Precognition cannot do here, and it would create a second authority over validation.
- Client-side rule duplication (P1 option c): ADR-0005 made the FormRequest the single authority.
- A `role="tablist"` stepper: wrong semantics for a widget whose forward controls are disabled.
- v5's orphan `role="tabpanel"` on a step panel: an invalid ARIA relationship, not a pattern.
- Reproducing v5's silent drop of `extraModalFooterActions()` under a wizard.
- `Step::beforeValidation()` / `afterValidation()`: Livewire lifecycle callbacks that run inside `Wizard::nextStep()` on a server holding the component instance. Oriel's gate is a stateless round trip to a FormRequest, so there is no request in which such a closure could run. Not unbuilt, not ours.
- Duplicating v5's `startOnStep()` and `skippableSteps()` onto the Action: they belong to the wizard, and the wizard is reachable through `schema()`. One spelling per capability.

## Deferred

- `Wizard::contained()`, v5's bordered-surface flag. Not offered at the checkpoint and not elected; a Section already provides the surface a page wizard usually wants.
- The three P2 consumers, each re-annotated with its own blocker: `deferBadge` (a value fetch), bulk `fillForm()` (a selection-carrying GET), `createOptionForm()` (modal-in-modal plus a created-id channel into the parent form's state).
- A known property inherited rather than introduced: an unhandled status on a validate-only request rejects a floating promise, because `validate()` returns the form rather than the promise. That is already true of every `live()` blur and is not made worse here; the gate detects the case through `onFinish` regardless.

## References

Laravel and Inertia, verified from the installed packages on 2026-07-27:

- `Illuminate/Http/Concerns/CanBePrecognitive.php`: `filterPrecognitiveRules()` (15), `shouldValidatePrecognitiveAttribute()` (35), `isAttemptingPrecognition()` (53).
- `Illuminate/Foundation/Http/FormRequest.php`: `createDefaultValidator()` (170-188, the `setRules` call at 181), `validationData()` (195).
- `Illuminate/Foundation/Precognition.php:16-18` (the 204 with `Precognition-Success`); `Illuminate/Foundation/Http/Middleware/HandlePrecognitiveRequests.php:50,64-70`; `Illuminate/Foundation/Routing/PrecognitionControllerDispatcher.php:19-26`.
- `Illuminate/Foundation/Providers/FoundationServiceProvider.php:150-159` (the `Request::validate()` macro's precognition branch).
- `laravel-precognition/dist/client.js`: `request()` (93), the two headers (157-162), `resolveStatusHandler()` (213-220). `dist/validator.js`: the debounce (199, `leading: true`), `resolveConfig()` (232-242), `omitByPattern` (62,246,261).
- `@inertiajs/vue3` 3.6.1: `types/useForm.d.ts:41` (`validate(config)`), `:35-49` (the precognition surface), `:60-61` (the overloads that return a precognitive form).

Filament v5.6.7, verified from source on 2026-07-27:

- `schemas/src/Components/Wizard.php`: `make()` (60), `nextStep()` (89-119, the skippable wrap at 92, the single-step slice at 93-100, `validate()` at 108), `nextAction()` (179), `previousAction()` (208), `steps()` (223), `startOnStep()` (230), `skippable()` (251), `persistStepInQueryString()` (258), `getStartStep()` (275).
- `schemas/src/Components/Wizard/Step.php`: `make()` (39), `afterValidation()` (59), `beforeValidation()` (76), `description()` (83), `icon()` (90), `completedIcon()` (97).
- `schemas/resources/js/components/wizard.js`: `requestNextStep()` (44-48), `isStepAccessible()` (149-154), `updateQueryString()` (156-164). `schemas/resources/js/index.js:44-73` (the `expand` walk). `schemas/resources/views/components/wizard.blade.php:52-75`; `wizard/step.blade.php:9-32`.
- `actions/src/Concerns/HasWizard.php:21-64`; `actions/src/Concerns/HasSchema.php:61-78` (the wizard wrap) and `:98-101` (`hasFormWrapper()`); `actions/src/Concerns/CanOpenModal.php:358-360` (the empty footer).
- `schemas/src/Components/Tabs/Tab.php:140-150` (`deferBadge()`); `schemas/src/Components/Tabs.php` (`getDeferredTabBadges()`); `schemas/resources/views/components/tabs.blade.php:88-97` (the mount-time fetch).
- `schemas/resources/lang/en/components.php:9-15` (the Next and Back translation keys).

Builds on ADR-0002 (node keys, children discipline), ADR-0005 (the FormRequest as the single authority, `live()` as Precognition), ADR-0017 (record-aware closures), ADR-0018 and its amendments (the modal lifecycle, `keepOpen`, the effects chain), ADR-0027 S2 (compound-field parent-level scoping, now explained), ADR-0031 (the async options GET, which is what `deferBadge` actually needs), ADR-0032 T1/T2/T3 (the concealed-error contract, the persistence machinery, and the render-and-conceal decision), ADR-0035 Part B (the non-visit failure classification), and ADR-0040 (the modal breadth, and the audit whose question this record applied to itself).

## Amended by ADR-0146 (2026-10-20)

The step gate relies on `HandlePrecognitiveRequests` on the route and this record kept no guard for its absence. A page now checks it when it renders (the review's D17): a gating wizard, meaning one without `skippable()`, whose form or action posts to a route that neither runs the middleware nor excludes it with `withoutMiddleware()` makes the page throw a `LogicException` naming the wizard, the url and the fix. A skippable wizard validates nothing on Next and is exempt.
