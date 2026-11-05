# ADR-0068: Non-navigating writes outside a table

Accepted 2026-08-19. The sixth election's bundle 1, and the first bundle of the consumer-first sequence.

## Context

Oriel could commit without navigating in exactly two places, and both were about tables: ADR-0033's inline cell edit and ADR-0055's record reorder. The consumer audit's non-navigating-write need (`docs/consumer-trial.md`, "From the audit") is the only finding in that audit with FOUR independent consumers, and none of them is in a table: a settings toggle that saves on change, a long form's per-tab save, a background autosave, and a checkout's discount-code apply.

**The audit's own framing was corrected by measuring the consumers before designing anything**, and the correction changed the design. The audit describes the long form's per-tab save as "a named SUBSET of a form". It is not: its form store dispatches `save`, which posts the store's whole-form data getter, the whole record's values, with the current tab travelling as a HINT rather than as a scope. An approver's screen does the same thing on Next and Previous through a different stack (its autosaver serializes the entire form), and the checkout serializes the whole cart form (its cart controller). **Three of the four post their whole form.** Only the settings toggle is field-shaped (one settings controller, one field plus a companion).

Two other premises in the brief were wrong and are corrected here.

**Oriel had two non-navigating writes, not one.** The consumer audit says "Oriel has exactly one non-navigating mutation, ADR-0033's cell edit". The reorder is a second, and `lib/recordReorder.ts:5` says so in its own docblock: "Oriel's SECOND non-navigating mutating request, after the ADR-0033 cell edit whose shape it copies exactly." It has its own boundary twin, `validateReorder()`. That matters for sizing rather than for pride: the `validateEdit()`/`validateReorder()` boundary pattern was already proven TWICE, so this bundle is its third consumer and the trial consumer falsifier resolves toward M.

**ADR-0061 D4 is not the posted-state question.** The brief said D4 "now comes due: does a field-level write COMPETE with `Form`'s posted-state model". ADR-0061 D4 is the create-option submit-label and width setters (`0061-the-options-route-tail.md:82`), and it was resolved. The reconciliation question lives in the consumer audit's own falsifier and in the election record (`README.md:361`). No ADR ever owned it. It is answered below.

## Filament v5, verified at v5.7.6 (`filamentphp/filament`, `e220b31`)

Re-confirmed rather than inherited: `git ls-remote --tags` shows no tag past v5.7.6, and that tag resolves to `e220b31a3eb29e6e2ce2f19d86e94be10bdc5703`.

**v5 ships none of this.** Zero hits for `partiallySave`, `saveRelationshipsOnly`, `partialSave`, `saveStep`, `stepSave` across `packages/**/*.php`. Every `autosave` occurrence in the monorepo is inside the vendored EasyMDE editor's own localStorage draft feature, not a Filament write path. `Wizard`/`Step` carry validation hooks only (`Step::afterValidation()`, `packages/schemas/src/Components/Wizard/Step.php:60`); stepping never writes. `saveRelationships()` (`packages/schemas/src/Concerns/BelongsToModel.php:35`) is a whole-tree walk an author may invoke on a narrower child schema, so v5 supplies a primitive rather than a feature.

**Rule 10 mapping.** v5 does this work in a stateful Livewire component that spans requests, which Oriel deliberately does not have. So the write family is a DESIGN, not a port. Two adjacent things ARE ports and are treated as such:

- `live()`/`afterStateUpdated()` is the reactive round trip Oriel already shipped in ADR-0048. `live()`'s debounce is purely client-side, a Livewire `wire:model.live.debounce.<ms>` modifier (`packages/schemas/src/Concerns/HasStateBindingModifiers.php:83-124`); nothing debounces server side.
- The apply-button shape is `suffixAction()`/`prefixAction()`/`hintAction()` carrying an `Action` (`packages/forms/src/Components/Concerns/HasAffixes.php:69,90`), whose closure mutates siblings through `Set` (`packages/schemas/src/Components/Utilities/Set.php:16-39`).

**Authorization is where v5 is the model, and where it is the counter-example.** `Filament\Actions\Action` re-checks at the write entry point: `mountAction()` refuses a disabled action (`packages/actions/src/Concerns/InteractsWithActions.php:158`) and `callMountedAction()` refuses again (`:244`) and re-checks `isAuthorized()` outright (`:248-253`), reaching a real `Gate::check()` (`packages/actions/src/Concerns/CanBeAuthorized.php:104-128`). It is opt-in by v5's own words: "Actions do not have automatic policy-based authorization... You must explicitly use authorize(), visible(), or hidden()" (`CanBeAuthorized.php:16-19`).

The earlier session's claim that v5's table inline edit BYPASSES Policies is **confirmed, not refuted**. Its own source comment: "Inline editable columns... do not automatically check Laravel Model Policies before saving. Only the `disabled()` state is checked" (`packages/tables/src/Columns/Concerns/CanUpdateState.php:12-16`). `updateState()` calls `$record->save()` with no Gate call anywhere in the method (`:45-92`), and a table `Column` has no `authorize()` concept at all.

CSRF: v5 adds no per-write token. The panel emits `<meta name="csrf-token">` (`packages/panels/resources/views/components/layout/base.blade.php:22`) and Livewire's runtime attaches it to `/livewire/update`.

## Decisions

**D1 — the write's shape: FORM-LEVEL, sending the SAME body a submit sends.** `Form::saveUsing(string $url, string $method = 'post')` declares the endpoint, mirroring `Column::updateStateUsing()` and `Table::reorderUsing()` down to the `{url, method}` wire pair.

**This is the reconciliation, and it resolves as composition rather than competition — because it is literally the same body.** The renderer sends `form.data()` after the same `bodyFrom()` transform the submit applies, so the selection envelope (ADR-0026 D2), the opener's extras (ADR-0046) and the ADR-0048 rendered-field filter all apply to both transports unchanged. The consequences are the point: ONE `FormRequest` validates both, so the rules cannot be right on one path and wrong on the other; a field declares nothing new to be savable; and there is no second state model to keep in step, because there is no second state. A field-level contract was the alternative and was rejected on the measurement: it fits one of four consumers.

**D2 — the core-invoked mode, SCOPED to the write pipeline.** Core owns the boundary and invokes the author's closure at one named position, authorization, resolving the schema server side and never from a client-supplied name. `EvaluatesClosures::evaluate()` already did named and typed injection, so this wired an existing capability to a new trigger rather than building machinery. The general form — an endpoint resolving any `Action` by name and running its `->action()` closure, v5's `mountAction` shape — was rejected: it makes the client the chooser of which author code runs, turning every `Action` node into a write surface, and it would have consumed the bundle.

**The commit stays the application's.** `validateSave()` refuses or hands back exactly what may be written, and the app's controller writes it. That is the ADR-0055/0067 lineage unchanged, and it is what the cell edit and the reorder already do.

**D3 — per-record authorization, declared and fail-closed.** `Form::authorizeSaveUsing(Closure)` is evaluated server side inside the boundary before any attribute is touched. The closure receives `$viewer`, `$record`, `$request`.

Three properties, each chosen against a specific failure:

- **Anything other than a literal `true` refuses.** `fn (?User $viewer) => $viewer?->is($record->owner)` answers `null` for a signed-out reader, and `null` is the value an author returns by accident. A boundary refusing only `false` would have let it through. This is the security audit's M2 pattern made structural rather than advisory.
- **Omission is not a decision.** A form declaring `saveUsing()` must also declare `authorizeSaveUsing()` or `saveWithoutAuthorization()`, or it refuses to serialize. v5 defaults an unstated authorization to "allowed for everyone" and says so in a comment; the cost of that default is that a form which SHOULD have been guarded and simply was not looks identical to one that needed nothing. This is the loud-miss posture `chrome()` already takes toward a missing translation.
- **Authorization runs BEFORE the body is read**, so an unauthorized reader learns nothing about which keys the form would have accepted.

**D4 — two triggers ship; the debounced autosave files.** `Field::savesOnChange(bool $onBlur = false)`, echoing `live()`'s own signature because it answers the same question about the same event, and `Action::savesForm()`, a third click behaviour guarded exclusive with `url()` and `action()` because the endpoint belongs to the form. Together they cover three of the four consumer shapes. The debounced whole-form autosave is filed with its route named. `savesOnChange()` deliberately has NO debounce parameter: a debounce here would be half an autosave under a name that does not say so.

**D5 — the demo, on a new table, and the mutation seam is the authorization refusal.** `workspace_settings` with two rows under different owners (schema and data authorized separately, the ADR-0055 D6 precedent). The second row is not decoration: a refusal assertion needs a positive control, and the control has to be a record the acting reader does not own.

## The write contract, stated

| | |
| --- | --- |
| Where the state comes from | The form's own posted state, after the same transform a submit applies |
| What validates it | The application's `FormRequest`, the same one the submit uses (ADR-0005) |
| What bounds it | `validateSave()`, in two tiers: a key naming no field refuses the WHOLE write; a key naming a declared-but-disabled field is DROPPED |
| Who may write | `authorizeSaveUsing()`, server side, before any attribute is touched, refusing anything that is not literally `true` |
| What the server answers | `200 {state?, oriel?}`, `403 {message?, oriel?}`, `422 {message, errors, oriel?}` |
| What `state` does | Writes back over the NAMED fields only, on ADR-0048's `reactiveWrites` reasoning |
| How it composes | It IS the posted-state model, over a different transport |

**The two-tier bound was found by execution, not design.** The first version refused any key naming a non-writable field, and the demo's own disabled answer field broke it: a disabled field's value is part of form state and travels with every honest body, so refusing would have broken the ordinary case rather than catching an attack. Dropping is the safe half of the pair, and it is more than the submit path itself guarantees.

## The authorization boundary, stated in the words the docs use

**Oriel provides:** the hook, the position (before the write), the refusal (`403`), the structural fail-closed rule (not-`true` refuses), the requirement that a decision be stated at all, and the scope bound on which fields a body may name.

**The application owes:** the `Gate`, `Policy` or comparison inside the closure, and the write itself.

## Renderer consequences, including one that widened a shared seam

**A 403 is no longer silent.** ADR-0035 Part B classified 403 inside `fatal`, and `fatal` is deliberately silent because a 500 and a dead network are things the surface's own error state already shows. A refusal is the opposite: nothing else on the page says it, and a reader who flipped a toggle and watched it flip back has been told nothing. So `forbidden` is now its own `NonVisitFailureKind`, with its own message in the shared `oriel.errors` prop. **This is an amendment to ADR-0035 Part B**, and it improves the three existing consumers rather than only serving this one: a 403 from the cell edit, the reorder or the options fetch now speaks too.

**A refused change is put back.** Scoped by the same rule the success patch uses: only fields whose value still matches what was sent, so a keystroke that raced the response survives. A 422 keeps the reader's input, because there is something to fix and taking it away would take the correction with it. **This was found by the browser layer, not by design** — the first version left the toggle on while the record said off, which is a lie the reader then acts on.

**A save arriving mid-flight is COALESCED, not dropped.** `orielPoll`'s in-flight guard (`if (poll.inFlight) return`) is right for a poll, where a skipped tick costs nothing. Here a dropped save is a LOST UPDATE. So a call arriving mid-flight sets a flag and re-fires once, reading state at send time, so the re-fire carries the latest values. Last write wins, no write is lost.

**One seam moved, and it is strictly better than what it replaced.** Six adapters each carried `@blur="live && validate()"`, which put half of `live()`'s rule in six templates and left `savesOnChange(onBlur: true)` no way in at all: an adapter's blur handler was gated on `live`, so a field that saves on blur without being live saw no blur. There is now one `blurred(name)` on the form context; the adapter reports that its control was left and the FORM decides what that means. That is the same division `collectLiveModifiers` already drew for the change event, and it is why `savesOnChange()` reached every field type without a single adapter learning about saving. Three adapter tests moved with it, from asserting the decision to asserting the report; the behaviour they protected is pinned where the wire tree that carries `live` actually exists (`form.test.ts`, "runs live validation for a live field only, through the shared form").

## The mutation check (D5b)

Named in advance: **break the authorization gate so the boundary accepts a write the policy refuses**, staged so the database shows the unauthorized change. Rows-level red, asserted on the record rather than on a status code, because a 403 that still wrote would pass a status assertion.

## Rule 6: live verification

Both Pest layers sit inside Laravel's CSRF exemption, and the ADR-0033 cell edit shipped green while returning 419 on every real click. Every new mutating path was verified against Herd with the middleware really running.

- **Authorized path.** A real click on the toggle produced `PATCH http://oriel-playground.test/oriel-workspace-settings/1/save (XHR) 200`, carrying `X-XSRF-TOKEN` (read from the request record, not assumed), with the body `{"notifications_enabled":false,"visibility":"team","seat_limit":"25","saved_at":""}` — the whole form state, `saved_at` included and dropped by the boundary. The toast appeared and `Last saved` filled with `10:33:30`, the server's own value.
- **Refused path.** Acting as a non-owner, the same click produced `PATCH ... 403`. The request WAS made, so the refusal is server side rather than a client declining to ask. The toast said the reader is not allowed, the toggle rolled back to `aria-checked="false"`, and the record was unchanged at every column.
- The database was restored to its authorized seed state afterwards, confirmed by reading it.

## Consequences

- Oriel now has THREE non-visit writes sharing one shape, and the first that is not about a table.
- The `oriel.errors` shared prop gained a fourth member, so a host that has published translations should publish `oriel::notifications.forbidden`.
- `Field::isDisabled()` is new public surface, under v5's own name for the question, and the boundary is its first consumer.
- The playground gained a demo-only viewer switch (`ActingAsDemoUser`), gated by the same `local`/`testing` allowlist as `SlowSubmits` and pinned by a test that proves the refusal outside those two, with its own positive control.

## Filed, not built

- **The debounced whole-form autosave** (M). Two independent screens of one consumer application ask for it (the long form's 25s interval, the approver's screen's 15s debounce), both gated on dirtiness. The route is named rather than guessed: the timer discipline is `orielPoll`'s (ADR-0059 D2), whose four client stop conditions — hidden tab, unmount, in-flight, error backoff — are exactly what an autosave needs, with ONE correction this record already paid for, that the in-flight condition must coalesce here rather than drop. It also needs a dirty gate, which neither the cell edit nor this save has. **`beforeunload` is in scope rather than optional.** An autosave whose interval has not fired yet is holding the reader's last edit, so a tab closed inside that window loses it silently, which is the lost-update failure the coalescing correction above exists to prevent (a dropped autosave is a lost update where a dropped poll tick is not). Both screens register one. No Oriel surface ever has, so the handler and its removal on unmount are part of the work, not a follow-up to it (2026-08-21).
- **`OrielKeyValue`'s missing DOM revert** (S, a red-first candidate found while filing the refactoring conditions in Part 0b). It binds `Sortable.create()` in `onMounted` where its three siblings bind through `useSortable`, and of the three defects that pattern caused (ADR-0043 amendment D2) two do not apply here and one does: it applies the reorder through state without first reverting Sortable's own DOM mutation. Out of this bundle's scope. (Refuted 2026-11-05, ADR-0153: true of the `Sortable.create()` binding filed here, false after the 2026-09-04 `useSortable` swap, whose default `onUpdate` reverts.)

## References

- ADR-0033 (the first non-visit write, its endpoint shape, and the CSRF amendment this owes its live verification to), ADR-0055 D4 (the second), ADR-0035 Part B (the failure classification, amended here), ADR-0048 (the posted-state model this composes with, and the `reactiveWrites` patch rule), ADR-0005 (the FormRequest as sole validation authority), ADR-0059 D2 (the timer discipline the filed autosave inherits), the security audit's M1 and M2.
- the consumer audit's non-navigating-write need (the four consumers), `docs/parity-reexamination.md:118` (the POLICY CHOICE bin and its falsifier, which this arrival confirms).

## Amendment 2026-09-27 (ADR-0109 D0): the writable set reads one predicate

The second tier still drops a key naming a disabled field. It now reads `isDehydrated()` alone, which follows `disabled()` unless `dehydrated()` is called, so a disabled field that calls `dehydrated()` is writable here as it is on the submit, v5's own opt-in.


## Amended by ADR-0146 (2026-10-20)

"`validateSave()` refuses or hands back exactly what may be written" (line 42) and the two tier bound (line 62) now hold for a FormRequest in the strong sense (the review's D12). When the request is a `FormRequest`, the scoped state is intersected path by path with `$request->validated()` and the values handed back are the validated ones, so a field the request has no rule for is no longer written, where it used to be written raw. A row path already dropped as unwritable stays dropped. A plain `Request` keeps the raw behaviour. Migration: add a rule (`sometimes` or `nullable` at least) for each field the save should write.
