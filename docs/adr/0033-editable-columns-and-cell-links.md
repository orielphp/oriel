# ADR-0033: Editable columns, per-cell links, and per-cell actions

Status: accepted

Date: 2026-07-25

## Context

The parity report has carried three editable-column rows (`ToggleColumn`, `SelectColumn`, `TextInputColumn`) and a per-cell `url()`/`action()` row as missing since it was written. It also singled the editable columns out as "the one genuine architectural divergence", predicting they could only ever be "a discrete request-per-edit model built on the existing action/effects machinery, not true reactive two-way binding". That prediction is half right, and this record says which half.

Everything below was verified live against `filamentphp/filament` at tag `v5.1.1`, reading the actual PHP, Blade, and Alpine sources rather than the prose docs. Four findings contradicted assumptions this session started with, and each one changed a decision:

- **v5 DOES ship per-column `->rules()`.** `Filament\Tables\Columns\Concerns\CanBeValidated` provides `rules(array | Closure)`, `validationMessages(array)`, and `validationAttribute()`, shared by all four editable columns. Not porting it therefore needs a real argument, not the assumption that v5 lacks it too. See D2b.
- **v5's failed-edit UX is not a toast, and it does not revert.** `HasColumns::updateTableColumnState()` catches `ValidationException` and `return ['error' => $exception->getMessage()]`; the Alpine component assigns that to `this.error`, which drives an `x-tooltip` on the input and an `fi-invalid` class. No notification is dispatched, and `this.state` keeps the rejected input. See D3.
- **v5 emits nested anchors.** With `recordUrl()` set, `packages/tables/resources/views/index.blade.php` wraps the entire row in one `<a class="fi-ta-record-content">`; `Column::renderInLayout()` then wraps a `url()`-bearing column in its own inner `<a>`. Both reach the DOM. HTML5 forbids it, and browsers parse-repair it inconsistently. v5's `generate_href_html(..., hasNestedClickEventHandler: true)` patches the click handling around the nesting rather than preventing it. See L1.
- **v5 lets a column set both `url()` and `action()`, then silently drops the action.** `Column::renderInLayout()`'s wrapper `match (true)` checks `$url` first, and the `wire:click` binding is only computed when the tag resolved to `button`. No guard, no exception. See L2.

Two smaller verified facts: `TextInputColumn` binds its input with Alpine's `x-model.lazy`, so a commit fires on the native change event (blur or Enter) and never per keystroke, and there is **no debounce anywhere** in v5's editable-column path (the one debounce in that file is `optionsSearchDebounce()`, which governs the select's options search box). And there is a fourth editable column, `CheckboxColumn`, deferred here.

Decisions were locked at a maintainer checkpoint under protocol v3, three rounds as announced: Round 1 the edit-dispatch contract (D1–D3, plus D2b which the `rules()` finding reopened), Round 2 the three columns and two dispatch questions D1's verdict created (D4, D5, C1, C2), Round 3 cell links, cell actions, and delivery (L1–L3). **Three Round 1 verdicts went against the recommendation on the sheet**, and they are marked below; the resulting design is more coherent than the recommended one, because the three picks reinforce each other.

## Decisions

### D1: Dispatch mechanism — a non-navigating fetch

**Verdict: option (b), against the recommendation.** The sheet recommended keeping mutations as Inertia visits and deferring the non-navigating primitive to its own record. The maintainer elected to build it here.

An inline edit posts on its own and does not navigate. `lib/cellEdit.ts` sends the request, the handler validates and persists, and the response carries just the one re-serialized cell (D4). No envelope is re-serialized and no page transition occurs.

The recommendation's case was that a visit reuses machinery that already exists: `orielTableState.ts` already resolves `only: ['envelope']` from the `orielEnvelopePropKey` injection with `preserveState` and `preserveScroll`, so a visit-based edit would have been nearly free to build. Its honest cost was one full envelope serialization per committed edit, meaning a reader flipping six switches re-runs the table's query six times.

The verdict's case is that the cost is the point. An editable column exists so a reader can change many values quickly; a design whose per-edit price is a full table re-query is at odds with the feature's purpose. Building the primitive here also means it arrives with a real consumer rather than as speculative infrastructure.

What it costs, recorded rather than hidden: **this is the project's first mutating request that is not an Inertia visit**, and it therefore needs its own answers to things a visit got for free — CSRF (read from the meta tag, since Inertia's axios handling is bypassed), notification delivery (D4), and staleness (D5).

The two consumers named as further demand for the primitive, `Wizard` and `Tab::deferBadge()`, both still want it for the same reason (a visit resets client state), and both remain deferred.

### D2: Payload and the security doctrine

**Verdict: the recommendation.** The request body is `{key, column, value}`. `{key}` URL substitution stays available alongside it, reusing `PlaceholderScope::Row`, so an author may address the record RESTfully or not; the body carries the key either way.

The security doctrine, which the demo pins by test:

- **A column emits an endpoint only when the author declared one.** `updateStateUsing()` is the sole way to make a column writable. A `ToggleColumn` with no endpoint is a toggle that renders inert: an editable TYPE is never a grant of write access.
- **The server validates the column name against its own whitelist, never the client's.** `Table::validateEdit()` resolves the name through `findEditableColumn()`, which walks the table's declared columns. An undeclared name and a declared-but-read-only name are refused identically, because to a caller both mean the same thing.
- **A SelectColumn value must be one the column declared.** Checked against the builder's option list before any rule runs, so a forged value cannot slip through a permissive rule set. Clearing is allowed only when the placeholder is selectable, which is how `selectablePlaceholder(false)` expresses "this may never be emptied".
- **The record key's existence is checked**, in the demo by route model binding.
- **The application authorizes.** The package deliberately routes nothing; the handler is app-owned, because who may write is not a framework decision.

`updateStateUsing(string $url, string $method = 'post')` carries Filament's method name with Oriel's stateless meaning. v5's takes a Closure that runs against a live Livewire component; with no such component, Oriel's equivalent of "how this state gets updated" is an addressable endpoint. This is the identical transform the parity report already records for `Action::action()`, applied one level down.

**Defaulted sub-question** (left open by the verdict, defaulted per protocol v3): the endpoint is declared **per column** rather than once per table. Per-column keeps authorization granular and matches the doctrine's first clause most literally; a table-level default can be added additively later without breaking anything.

### D2b: Validation authority — `rules()` is ported

**Verdict: option (b), against the recommendation.** The sheet recommended keeping ADR-0005's FormRequest as the sole authority and recording the omission as a deliberate divergence.

ADR-0005 deferred schema-declared rules with a specific stated blocker: "honouring rules declared on a field needs a server side form definition and an endpoint that can resolve and enforce them, which is a larger surface than v1 takes on." **An editable column has exactly that endpoint.** The blocker does not apply here, which is what reopened the question once v5's `rules()` was confirmed to exist.

So `rules()`, `validationMessages()`, and `validationAttribute()` ship on editable columns, matching v5's names. They **never serialize**: the wire carries no rules, and `Table::validateEdit()` resolves and enforces them server side, reporting through a standard `ValidationException` so the error bag reaches the client keyed by the column name with no mapping layer — the same idiom ADR-0005 established for form fields.

The invariant that survives intact, and the one that matters: **the client is never the validation authority.** What D2b amends is only where a table's rules may be *declared*, not where they are *enforced*.

The inconsistency this creates is real and is recorded rather than argued away: a table column may declare its rules, a form field may not. The asymmetry is grounded (a column owns an endpoint; a field does not, it belongs to a form whose FormRequest already owns validation), but an author moving between the two surfaces will notice it. Whether forms ever follow is left to a future record.

### D3: Failure and pending UX — optimistic with rollback

**Verdict: option (b), against the recommendation.** The sheet recommended await-with-pending, on the grounds that it needs no rollback logic and keeps the server as the single truth.

The cell updates the instant the reader acts. The request goes out; on success the server's re-serialized cell replaces the optimistic value, and on failure the cell returns to the value it held before that commit while a toast explains why.

This diverges from v5 in **both** directions, and neither divergence is accidental:

- v5 shows no toast; it hangs the error off an `x-tooltip` beside the field. Oriel cannot copy that, because per-cell error display depends on the per-item error-routing ADR that remains deferred (the ADR-0027 D2 / Repeater blocker class). That link is restated here rather than quietly dropped.
- v5 does not revert; the rejected input stays in the field. Having already chosen not to show the error beside the field, leaving a rejected value sitting in the cell as though it had been accepted would be the worse of the two lies.

The complexity the recommendation warned about is real and is paid for by the **sequence guard** (D5), without which optimistic updates are unsafe.

Cell-level error display stays DEFERRED to the per-item error-routing record. When it lands, the tooltip half of v5's behaviour becomes available and this decision should be revisited.

### D4: The response contract and the notification channel

**Verdict: the recommendation.** Success answers `200 {cell, oriel?}`, where `cell` is the column's own `serializeCell()` output. Failure answers `422 {message, errors, oriel?}`, the standard Laravel bag.

Returning the re-serialized cell rather than a bare `{ok: true}` is what keeps a decorated column honest. A per-record decoration is produced by a closure that runs on the server; the client cannot derive it. The demo makes this concrete: the projects `status` column carries a per-record `tooltip()` closure, and after an edit the response carries the recomputed tooltip alongside the new value, instead of the cell keeping stale decoration until the next navigation.

The `oriel` bag solves a problem D1(b) created. ADR-0007 delivers a notification through Laravel's session flash, shared as the Inertia prop `oriel.notifications`. That works because every mutation before this record was a visit. A non-navigating fetch produces no Inertia response, so a flashed notification would sit in the session and surface later on an unrelated page — worse than not sending it. The endpoint therefore returns its bag inline, and `lib/inlineBag.ts` holds it while `OrielToaster` and `OrielModalHost` each concatenate it onto the shared prop they already read. **One delivery path survives**: the same computed, the same ADR-0007 seen-id dedupe, the same ADR-0018 unknown-effect tolerance, whichever transport carried the payload.

### D5: Concurrency and staleness

**Verdict: the recommendation.** A per-cell monotonic counter; a response older than the latest in-flight commit for that cell is discarded. Two fast edits settle on the second, never on whichever response happened to land last. A re-serialization arriving mid-flight is likewise ignored, so a partial reload cannot yank a cell out from under a request the reader is waiting on.

The rest of the table going stale after an edit is **accepted and documented**. A column derived from the edited value, or an `updated_at`, will not refresh until the next real navigation. Avoiding exactly that refresh is what D1(b) was chosen for, so paying for it with an opt-in refresh would have undone the decision. An author who needs the whole row to move should use a row action, which is an ordinary visit.

### C1: ToggleColumn and accessible naming

**Verdict: the recommendation.** `ToggleColumn::make($key)` over the vendored `Switch`, boolean state, `disabled()` including a closure form. A change commits immediately, as it does in v5, since there is nothing to blur out of.

Each control is named `"{column label}, {row identity}"` through the localized `tables.edit_cell` template (`:label for :record`), where the row identity is the text of the column that carries the row link — the same cell already chosen as the most human-meaningful in the row. A table of fifteen switches all announced as "Featured" is unusable, and `aria-labelledby` pointing at a header plus an identity cell was weighed and rejected: it needs stable generated ids on both, and concatenation order across screen readers is less predictable than an explicit string.

### C2: SelectColumn and TextInputColumn

**Verdict: the recommendation.**

`SelectColumn` takes static options only, through the shared ADR-0006 encoding. The ADR-0031 searchable/async machinery is **deferred**: keeping the option list fully known at serialization is what lets the D2 whitelist be a plain server-side list with no endpoint able to widen the set mid-edit. `placeholder()` and `selectablePlaceholder()` follow v5.

`TextInputColumn` commits on **blur and on Enter**, with **no debounce**, matching the verified `x-model.lazy` behaviour rather than a guess. **Escape reverts an uncommitted edit**, which is a renderer-side addition: v5 offers no way out of a cell, and a cell that traps a half-typed value is a worse experience than one that does not.

`type()` is a **bounded vocabulary** (`text`, `number`, `email`, `url`), diverging from v5's pass-through string. v5 forwards whatever it is given straight into the HTML type attribute; Oriel keeps the closed set it has styled and axe-tested, consistent with `Alignment` and `columnSpan`. It keeps v5's method name per standing rule 1, coexisting with the inherited `$type` property hook because PHP holds methods and properties in separate namespaces — two different things with one name because Filament named them both.

### C3: Interplay

Verified rather than decided, and each covered by a test:

- **Row navigation.** The ADR-0017 D5 guard already excluded `input, select, button` from triggering row navigation, so it needed no extension. A browser test pins it, and the mutation check confirms the pin bites.
- **Column manager.** An editable column is an ordinary manager citizen: toggleable, reorderable, and its hiding moves the row anchor for free, because eligibility is computed from the visible column list.
- **Selection and row actions.** Editable cells coexist with both; the selection checkbox cell stops propagation independently.
- **Row geometry.** A cell containing a control is a layout change, so per rule 3(c) the test asserts computed row height rather than presence.

### L1: Anchor precedence

**Verdict: the recommendation.** An explicit cell `url()` wins for its own column, and the table's `recordUrl()` row anchor moves to the next eligible column. When none remains, **no row anchor renders at all** and the guarded row click still navigates.

Eligibility is exactly one rule: **nothing interactive may sit inside the row's `<a>`.** Three ways a column can be interactive, all disqualifying — its own `url()` (an `<a>` inside an `<a>`), its own `action()` (a `<button>` inside an `<a>`), and an editable type (a control inside an `<a>`).

What is deliberately **not** disqualifying is being a non-text display column. An `<img>` or an icon inside an anchor is valid HTML, and ADR-0017 D5's amendment already settled that such a column carries the link when a table declares no text column. Only interactivity nests illegally. (An earlier pass of this record over-corrected here and briefly dropped that fallback; the unit test that covered it caught the regression, which is the fallback earning its test.)

This is a deliberate improvement over v5, which emits both anchors. Two mechanisms make the nesting **unrepresentable** rather than merely avoided: the eligibility predicate filters candidates, and a single `wrapperFor()` computed in `OrielTable` chooses exactly one of `cell-link`, `cell-action`, `row-link`, or `none` per cell. Because that decision exists in one place, no combination of wire props can produce two wrappers. A unit matrix asserts it across every interactive column shape, and a fixture-rendering test walks the real DOM asserting no anchor contains another anchor or a button.

A Closure-valued `url()` emits no column-level url, so the column additionally carries a `urlPerRecord: true` marker. Without it the renderer, which resolves precedence client-side because the column manager can move the anchor, could not tell the column had claimed its own link.

### L2: Cell actions

**Verdict: option (b), against the recommendation.** The sheet recommended a `url` + `method` pair mirroring `Action::action()`. The maintainer elected a **full nested Action node**.

The verdict is the better call, and the reason is reuse. A full Action node means a cell action inherits ADR-0015 confirmation hoisting and ADR-0018 modal opening with no cell-sized reimplementation of either; the renderer wraps `OrielAction` through a new optional slot rather than forking its dispatch. A cell action genuinely IS the row-action primitive at finer grain, which is what the parity report predicted.

The cell renders a **real `<button>`** styled as a link. Focus, Enter and Space activation, the disabled state, and the announced role all come from the platform; a div with a click handler would need every one rebuilt and would still be invisible to assistive technology as a control.

A column may not set both `url()` and `action()`. This is rejected at construction, in either declaration order — diverging from v5, which permits the combination and then silently discards the action. Discarding something the author explicitly wrote is the failure mode this project criticises elsewhere; it should not ship it here.

**Defaulted sub-question**: the action's `label` is not rendered in the cell (the cell's own value is, matching what v5 renders) and becomes the trigger's **accessible name**, because a cell's text — a date, a count, a status word — is frequently not a usable name for a control.

**L2b, dispatch path.** A cell action fires an ordinary **Inertia visit**, not the new fetch. It is a general mutation whose handler may well need to redirect, flash, and re-serialize; the non-navigating primitive stays scoped to inline edits, which is the only case that justified introducing it.

### L3: Fixtures, demo, and scan

Two fixtures rather than one, because the two features are independent and a focused fixture fails more legibly: `nodes/table-editable.json` (all three editable types, plus a disabled one and an endpoint-less one that pins the D2 posture on the wire) and `nodes/table-cell-links.json` (a static cell url, a per-record one, a cell action, and a row anchor that has hopped past the linked column).

The demo is the **projects** table, deliberately not users, so the users column-manager, reorder, and bulk suites are not churned. A migration adds `is_featured` (the toggle), `code` (the text input), and `archived_at` (so the cell action does something real rather than posting to an invented route); `status` becomes the select. `name` deliberately stays a plain `TextColumn` so it keeps carrying the row link, since an editable column cannot.

**BREAKING scan: none.** Every addition is a new column type, a new column method, or a new wire key, and every frozen fixture is byte-identical. `Component::isVisible()` widened from protected to public, which is a widening and breaks no caller.

## Consequences

Three editable column types, per-cell links, and per-cell actions close four parity rows. The parity report's "one genuine architectural divergence" claim is updated: its prediction of a request-per-edit model built on existing machinery was right about the request-per-edit part and wrong about the machinery, since a new non-navigating primitive was needed.

The project now has **two mutation paths**, and the boundary between them is a thing future records must respect: inline cell edits use the non-navigating fetch; everything else, cell actions included, stays an Inertia visit.

An `updated_at` or a derived column can now be visibly stale after an inline edit. This is D5's accepted trade and is documented in the guide.

ADR-0005's single-authority rule is amended for table columns only (D2b), leaving a real asymmetry with form fields that a future record may resolve in either direction.

## Deferred

- **Cell-level error display**, blocked on the per-item error-routing record. Revisit D3 when it lands.
- **`CheckboxColumn`**, v5's fourth editable column.
- **Searchable/async `SelectColumn`** options (the ADR-0031 contract at cell scale).
- **The non-navigating primitive's other consumers**, `Wizard` and `Tab::deferBadge()`.
- **A table-level default edit endpoint**, as an additive convenience over the per-column declaration.
- **Schema-declared rules for form fields**, the other side of the D2b asymmetry.

## Amendment (2026-07-25): the transport was wrong, and neither test layer could say so

The shipped `lib/cellEdit.ts` sent its CSRF token by reading a `meta[name="csrf-token"]` tag, with a code comment claiming that a host shipping no such tag "relies on the cookie, which Laravel's VerifyCsrfToken also accepts". **That claim is false.** `PreventRequestForgery::getTokenFromRequest()` reads `_token`, `X-CSRF-TOKEN`, or `X-XSRF-TOKEN`, and never the cookie. The playground ships no meta tag, so every inline edit went out with no token at all and came back 419. Reproduced live before anything was changed: `PATCH /oriel-projects/1/cell` → 419 `{"message":"CSRF token mismatch."}`, no token header on the request, no meta tag in the HTML, an `XSRF-TOKEN` cookie sitting unused in the browser.

**Corrected transport (T1a).** The request now goes through `http.getClient().request(...)`, Inertia's own HTTP client, the same one every visit uses. Its `XhrHttpClient` reads the `XSRF-TOKEN` cookie, URL-decodes it, and sends `X-XSRF-TOKEN`, plus `X-Requested-With`. The hand-rolled token read is deleted, not left as a fallback. This corrects D1's parenthetical above ("CSRF, read from the meta tag, since Inertia's axios handling is bypassed") twice over: the mechanism is not axios (v3's default client is a native-XHR one; axios is an optional adapter), and there was no reason to bypass it. D1's substance is unchanged — the edit still does not navigate — but the boundary is now narrower than "not an Inertia visit": **it is not an Inertia *visit*, while remaining an Inertia *request*.** A host that reconfigures the client (`http.setClient({ xsrfCookieName })`) reconfigures the cell edit with it, which the bespoke fetch could never have honoured.

**419 semantics (T2a).** An expired session is not a rejected value. The response shape gains `expired`, and the cell's failure callback takes a `{ message, spokenByServer, expired }` object. On a 419 the cell still rolls back (D3's semantics are untouched, and a value that never reached the application must not sit in the cell looking accepted), but instead of surfacing Laravel's "CSRF token mismatch." as though it were a validation message, the toast says the session expired and to reload. This adds one optional translation, `tables.edit_expired` → `editExpired`, emitted with the rest of the editable chrome, so `nodes/table-editable.json` gains one line. Additive; no protocol change. An automatic Inertia reload was considered and deferred: reloading under someone mid-edit is its own hazard, and the notification is the honest minimum.

**Why it shipped green — the testing-environment blind spot.** Laravel skips CSRF verification for the entire testing environment (`PreventRequestForgery::runningUnitTests()`), and Pest v4's browser server runs the Laravel kernel **in-process** on an Amp socket inside the CLI test process, so the browser suite is inside that exemption too. Both of this project's automated layers were therefore structurally incapable of seeing the defect: the ADR-0033 browser test that toggles a cell and asserts it persisted was passing against a CSRF check that never ran. This is the second recorded case of a whole class of defect being invisible to a passing suite (the first was presence-versus-geometry, ADR-0032's amendment), and it is now a standing rule in all three CLAUDE.mds: a feature depending on middleware the testing environment disables cannot be proven by either Pest layer and requires live verification, with the gap recorded beside the feature.

**Coverage as shipped (T3a).** Renderer-side, `tests/cellEdit.test.ts` stubs `XMLHttpRequest` rather than Inertia's client, so the real `XhrHttpClient` runs and the assertions read the header it actually set: a seeded cookie produces a URL-decoded `X-XSRF-TOKEN`, no cookie produces no header, a 419 produces the expired treatment, and the 422 path is unchanged. Server-side, two playground feature tests bind a `PreventRequestForgery` subclass whose `runningUnitTests()` returns false, re-enabling the real middleware for one request: without a token the edit is refused 419 and nothing is written; with the header the renderer sends (the encrypted, prefixed session token) it succeeds. Those prove the endpoint's requirement, not the client's compliance — only the live agent-browser run covers both at once, and it did: all three editable column types committed 200 in light and dark, and a deliberately corrupted `XSRF-TOKEN` cookie produced a 419, a rollback, and the expired toast.

**Non-visit HTTP audit (the ADR-0018 D3 containment claim, re-verified).** The renderer makes exactly three requests that are not `router` visits: the modal prefill (`OrielModal.vue`, GET), the async options fetch (`orielAsyncOptions.ts`, GET), and this cell edit (the only mutating one). Both GETs are CSRF-exempt by verb (`isReading()`), and all three now travel through the same Inertia client. No other mutating request bypasses that seam.

## Amendment (2026-07-26): the server-side proof now names the branch it proves

The two server-side tests above were a proof of the token path that did not say so, and the difference matters.

Laravel 13's `PreventRequestForgery::handle()` admits a request when **any** of `isReading()`, `runningUnitTests()`, `inExceptArray()`, `hasValidOrigin()`, or `tokensMatch()` returns true, in that order. `hasValidOrigin()` returns true for a `Sec-Fetch-Site: same-origin` header, which is precisely what a browser sends on the cell edit's own same-origin request. So in a real browser the token is very often not the thing that admits the call at all; the origin header is, and the token check is never reached.

Those tests reached `tokensMatch()` only because Laravel's test client sends no `Sec-Fetch-Site` header, so `hasValidOrigin()` fell through. That is an accident of the harness, not a property of the endpoint, and it meant a regression that broke token verification outright could still have shown green as long as the short-circuit stayed reachable in production.

Two further tests close it. Both send `Sec-Fetch-Site: cross-site`, which cannot satisfy `hasValidOrigin()` under this application's configuration (the framework defaults `$allowSameSite` and `$originOnly` to false, and the playground calls neither `allowSameSite()` nor `useOriginOnly()`), so the short-circuit is provably out of the way and `tokensMatch()` alone decides: a tokenless edit is refused 419 and writes nothing, and the same edit carrying the encrypted, prefixed `X-XSRF-TOKEN` the renderer really sends succeeds.

The limit that remains is the one the amendment above already recorded, unchanged: this proves the **endpoint's** requirement, not the renderer's compliance. Only live verification covers both halves at once. What is no longer true is that the branch being proven was left to chance.

## Amendment (2026-10-06): the proof targets the class each supported Laravel ships

The server-side CSRF proofs above rebind `PreventRequestForgery` so that `runningUnitTests()` answers false. That class exists only in Laravel 13. Laravel 12 ships `VerifyCsrfToken` and `ValidateCsrfToken` (an alias that extends it) in the same directory, its `web` group runs `ValidateCsrfToken` (`Configuration/Middleware.php:490`), and `runningUnitTests()` lives on `VerifyCsrfToken` with the same body. On Laravel 12 a rebinding of `PreventRequestForgery` therefore names a class that does not exist and is inert: the testing exemption stayed on, the forged write succeeded, and the nested relation manager's 419 test failed with "Expected response status code [419] but received 302" on the `P8.5 - L12.* - prefer-stable` leg of the first CI run at the pushed heads (run 37448716278), while the Laravel 13 leg, which would have caught nothing, was cancelled by fail-fast.

The core test now binds through one helper that picks the class by `class_exists(PreventRequestForgery::class)`, so each matrix leg re-enables the middleware its own `web` group runs. Proven red first on a Laravel 12.69.3 install (a worktree with `laravel/framework:12.*` and `orchestra/testbench:10.*`, 302 at the forged write), green after, green on Laravel 13.34.0, and mutated by removing the helper call on both (302 on both, 419 restored). The playground's four rebindings (`projectEnforceCsrf`, `selectCellsEnforceCsrf`, `columnGroupViewsEnforceCsrf`, `workspaceEnforceCsrf`) stay as they are: the playground requires Laravel 13 only, so the class they rebind is the one it runs. CLAUDE.md rule 6 now says the proof targets the class each supported Laravel ships.

## Known constraint

An **open** reka `Select` cannot pass axe. `SelectContentImpl` calls `useHideOthers(content)` unconditionally, with no prop gating it, so the rest of the page is `aria-hidden` while the listbox is open, and `aria-hidden-focus` fires whenever that region holds focusable elements. `DropdownMenu` exposes `modal={false}`, which is how ADR-0015 fixed the identical finding for the action-group menu; `Select` exposes no equivalent, and the vendored tree stays byte-identical per rule 2. This is **upstream and pre-existing** — it applies to the ADR-0006 form `Select` in exactly the same way — and only surfaced now because no earlier test had axe-scanned an open reka listbox. The closed and focused states are scanned in both modes; the open-select scan is a documented skip.

## Amendment (2026-09-08): the constraint above is RESOLVED, and it was a false positive

The section above has stood since 2026-08-09 as the home record of what later elections called the open-listbox axe wall. It was investigated as the ninth election's item 4 and it is closed here. The mechanism it describes is right in every particular; its verdict, that the scan cannot be had, is wrong.

**The mechanism, completed.** `useHideOthers()` does not write `aria-hidden` because it chose to. It delegates to the `aria-hidden` package, which exports three variants: `hideOthers()` writes `aria-hidden="true"` and nothing else, `inertOthers()` writes `inert`, and `suppressOthers()` picks `inertOthers()` wherever the browser supports `inert`. reka calls `hideOthers()`. That single import is the whole wall. Measured on `/oriel-form` at reka-ui 2.10.1 and axe-core 4.10.3: 22 elements are stamped with the package's own `data-aria-hidden="true"` marker, and `aria-hidden-focus` (serious) fails on 17 of them, being the host nav anchors, the global-search input, the appearance toggle and `<main>`. The check that fails is `focusable-not-tabbable`; `focusable-modal-open` and `focusable-disabled` both pass. It fails rather than going to needs-review because all three checks are gated on axe's `isModalOpen()`, whose fast path looks for `dialog, [role=dialog], [aria-modal=true]`, and a listbox is none of those.

**AND IT IS A FALSE POSITIVE, which nobody had checked.** `SelectContentImpl` calls `event.preventDefault()` on Tab unconditionally. Three real Tab presses and a Shift+Tab from inside an open listbox all leave focus inside it, against a positive control on the same page where the closed listbox lets Tab move focus from the trigger to the textarea normally. So no reader reaches the suppressed region by keyboard, and the region is `aria-hidden`, so no screen-reader rotor reaches it either. The first probe of this used a programmatic `.focus()` call, which DID appear to show focus escaping; that instrument was measuring the wrong thing, and it is recorded because the two probes disagree in the decision-relevant direction. A real key press is the only instrument that answers this question.

**THE SECOND OCCURRENCE WAS STALE, so the wall was one surface and not two.** The skip at `../oriel-playground/tests/Browser/OrielQueryBuilderTest.php` was filed on 2026-08-09 against the `multiple()` combobox and cited this record. It does not reproduce: on that exact click path `[data-aria-hidden="true"]` matches ZERO elements and the plain scan is already clean at critical and serious. The reason is an asymmetry in reka that no record had noticed — `ComboboxContentImpl` calls `useHideOthers(parentElement)` where `SelectContentImpl` calls `useHideOthers(content)`, and the whole Combobox tree contains no Tab handling at all. That test is therefore un-skipped with `assertNoAccessibilityIssues()` UNCHANGED, in both modes, and only the Select surface needed anything built. Two skips retire; one of them needed no tool.

**THE RESOLUTION ELECTED: exclude the artifact, keyed on the defect's own marker, with two positive controls.** Three resolutions were on file and all three were TESTED against the minimal repro rather than reasoned about. `assertOpenOverlayAccessible()` in `../oriel-playground/tests/Pest.php` runs every axe rule everywhere except the subtree reka suppressed, identified by `[data-aria-hidden="true"]`. Keying the exclusion on the marker rather than on the rule id is what makes it expire by itself: `suppressOthers()` stamps `data-inert-ed` instead, so the day upstream lands, the exclusion matches nothing, the whole page is scanned again, and no test needs editing. The two positive controls are what keep it from being a vacuous green — it asserts that the suppression is live at all, and it asserts with a REAL Tab press that focus does not leave the overlay, so the helper fails loudly if the premise it rests on ever stops holding. The exclusion was itself positive-controlled: with the region excluded, three violations planted inside the open listbox (`button-name`, `image-alt`, `aria-required-children`) are all still caught, so the widget under test is fully scanned.

**The other two resolutions, refused by name.** The comment-marked vendored edit was not merely dearer than filed, it was MIS-SPECIFIED: `useHideOthers` lives in `node_modules/reka-ui/dist/shared/`, an externalised runtime dependency, not in the `src/components/ui/**` tree that rule 2 governs, so there is no vendored file to comment-mark and executing it would mean a `patch-package` fork of a third-party dist, which is a new build dependency and a new supply-chain surface against ADR-0023 D5. The upstream contribution needs no draft from this project, because it already exists as reka-ui issue #2922 and PR #2923 (filed 2026-09-05, open, unmerged, no maintainer review), which is exactly the `hideOthers` to `suppressOthers` swap at three lines added and three removed. It is supported rather than waited on, and the reason is precedent rather than pessimism: radix-ui, the React upstream reka ports, closed the identical PR (#2003) unmerged although a maintainer endorsed the direction in its own thread, has had its non-modal-Select PR (#2253) open since 2023-07-05, and closed the sibling DropdownMenu report (#2459) as by design.

**A FOURTH resolution was found by the repro, tested, and refused on a measurement.** Oriel could apply `inert` itself from the `OrielSelect` adapter to exactly the set reka marked, with no vendored edit and no dependency patch. It works, and for the right reason: axe honours `inert` through `getTabbableElements` to `isFocusable` to `focusDisabled` to `isInert`, which recurses ancestors, so the suppressed subtree's tabbable set becomes empty. It is refused because `inert` also removes the background from hit testing — with it applied, `elementFromPoint` over a nav link returns `html` rather than the link, so a reader who clicks a nav link while the listbox is open gets dismissal and never the navigation they aimed at. That is a behaviour change past reka, past radix and past Filament v5, to satisfy a finding that is not real, and it carries a live lifecycle hazard besides: the trigger itself sits inside the suppressed region, so closing would have to un-inert before reka's unmount autofocus returns focus to it.

**One thing the wall was hiding, and it is not a defect.** Because `assertNoAccessibilityIssues()` reads only `violations` and discards `incomplete` outright, nobody had seen that an open listbox also produces two `aria-hidden-focus` INCOMPLETE entries, on reka's own `data-reka-focus-guard` sentinels, which are `aria-hidden` with `tabindex="0"`. They land in the needs-review bucket rather than the failure bucket precisely because axe's zero-size-and-`pointer-events:none` heuristic recognises a focus guard. That is the scanner working. What is worth recording is the blindness rather than the finding, and it is recorded in the playground's own axe discipline: this project's gate cannot see anything axe classifies as needs-review.

## Amendment (2026-09-25): an editable cell is excluded from row navigation whole, and a text input has a floor

**Clicking the searchable select cell's chevron opened the record.** The row's click handler skips a click whose target sits inside a link, button, form control, option or listbox. The combobox chevron is a decorative `svg` beside the input inside a plain `div`, so its click reached the handler and navigated; the listbox cell's chevron sits inside reka's trigger `<button>` and never did. v5 renders every editable column (`SelectColumn`, `TextInputColumn`, `ToggleColumn`, `CheckboxColumn`) with `disabledClick()`, so no part of its cell is a record link. Oriel now matches that at the shared guard: each editable cell carries `data-oriel-editable-cell` (the table's `td`, and in columns-layout mode both a row's direct child and a container's child, the third found by its own test) and `lib/rowNavigation.ts` skips anything inside one, so no decorative part of any editable control can navigate. The combobox anchor also opens the list on click, so the chevron expands it the way the listbox trigger's does. Red first: the browser test clicks the icon's own centre (asserted to hit the icon, not the input) and saw the view page; a second test dispatches a click on each editable cell's own `td` and asserts the table stays, with a display cell's `td` navigating as its positive control.

**The renderer's copy of the record-link predicate had drifted.** `lib/recordLink.ts` kept its own editable type list without `checkbox`, so a table whose only other columns were non-text could hang the row anchor on a checkbox column and nest a control inside the link. The server's `Column::isRecordLinkEligible()` already excluded every `Editable`. The renderer now reuses `isEditableCell()`, one list.

**A `TextInputColumn` input collapsed to its header's width.** The input carried `min-w-0` inside an auto-layout table, so the Code column painted at 35px and clipped its value. v5 floors both its text input and select cells at `min-w-48` (`packages/tables/resources/css/columns/text-input.css` and `select.css`, v5.8.4). The input now takes that 12rem floor, a renderer class with no wire change. The select cell keeps its content width; the floor was not asked for there and is recorded as the one difference. Geometry asserted in both modes: painted width at least 192px and no horizontal overflow on an eight-character value.

## Amended by ADR-0145 (2026-10-19)

The handler recipe no longer rebuilds the response by hand: `completeEdit()` returns the `{cell}` body.

## Amended by ADR-0147 (2026-10-20)

C1's reading of `disabled()` as column wide is corrected. v5 binds the record before it asks `isDisabled()` when it accepts a write, so a record aware condition is per row there. ADR-0147 D42 resolves a `disabled()` closure that asks for `$record` per row on all four editable columns: a locked row's cell carries `disabled: true`, the column's flag is not emitted, and `validateEdit()` refuses a write to that row with the column's own message. Any other condition stays column wide.

## Amendment (2026-12-02): core ships the answer, and the contract is written once

Core shipped the validation of a cell edit and of a reorder but not the answer, so every application wrote the response by hand (six handlers in the playground, no two alike: one omitted the failure toast) and the renderer decoded it in three places that disagreed on the 403 and on what to show for a 500. `Table::respondToEdit(Request $request, mixed $record, ?Closure $write = null, array $with = [])` and `Table::respondToReorder(Request $request, ?Closure $write = null, array $with = [])` now run the whole server side and answer in one shape. `$with` is a list of `Notification` and `Effect` objects carried in the answer's inline `oriel` bag. The write defaults to `forceFill()->save()` and `applyReorder()`; a closure replaces it and receives `$record`, `$state` and `$column` (edit) or `$keys` (reorder) by name. The after hook runs outside the guard, after the write, as `completeEdit()` documents.

The contract, for a cell edit, a reorder and any handler written by hand:

| Outcome | Status | Body | The renderer |
| --- | --- | --- | --- |
| Accepted | 200 | edit: `{cell, oriel?}`; reorder: `{oriel?}` (an empty object when there is no bag) | The cell is the settled value a later refusal rolls back to. The bag is delivered. |
| Rejected by validation | 422 | `{message, errors, oriel}`: Laravel's bag (keyed by the column, `column` for a column that may not be written, `keys` for a reorder) and a danger toast titled "Could not save" or "Could not save the new order" | The first error is the message. The bag is delivered. |
| Refused | 403 | `{message, oriel}`: a danger toast titled "Not saved" carrying the exception message | Always classified as forbidden, never folded into a crash. |
| Crashed | 500 and any other status | Whatever Laravel answers | A 500's `message` is never shown: with `APP_DEBUG` on it is the exception text. |

Only a 422 supplies a message to show beside the cell, and a `message` outside a 422 is never promoted to a toast; a toast comes from the `oriel` bag. The verbs are post, put and patch, as `updateStateUsing()` and `reorderUsing()` already refuse the rest. The answer is asserted by `tests/TableWriteResponseTest.php`, which reads the response of a real route for each outcome, an edit and a reorder, and never the session. The renderer's decoder and the playground's handlers move to this contract in the same round (the cell rolls back to its settled value, not to the value before the commit, when an earlier edit was accepted in between). Additive for core: `validateEdit()`, `completeEdit()`, `validateReorder()` and `applyReorder()` are unchanged.

A form saved without navigating (ADR-0068) now has the same counterpart, added in the same round: `Form::respondToSave(Request $request, mixed $record = null, ?Closure $write = null, array $with = [])` runs `validateSave()`, the write and the answer in the table above. A success is `{state?, oriel?}` (the `state` is the array the write closure returns, and the write defaults to `forceFill()->save()` on a model); a `ValidationException` from the write is the 422 with a "Could not save" toast; an `AuthorizationException` (the form's check, a key naming no field, the write) is the 403 with the "Not saved" toast. A FormRequest type-hinted on the route still answers its own 422 first, without the toast. The answer is asserted by `tests/FormWriteResponseTest.php`. Additive: `validateSave()` is unchanged.

## Amendment (2026-12-03, round 28): a refusal keeps the status it asks for, BREAKING

Decision D14 of the maintainer ("Keep the policy's status"). `respondToEdit()`, `respondToReorder()` and `Form::respondToSave()` answered 403 for every `AuthorizationException`, so a write closure that threw `Response::denyAsNotFound()->authorize()` or `denyWithStatus(409)->authorize()` lost its status. They now read it as Laravel's handler does (`Handler::prepareException()` turns an `AuthorizationException` that `hasStatus()` into an `HttpException` of `status()`, and one without into a 403). A refusal with no status of its own stays 403 with the "Not saved" toast, as in the table above. A refusal with its own status answers that status with the same `{message, oriel}` body and toast (a status below 400 is read as 403, so a danger toast never rides a success). A refusal that asks for 404 is thrown, not answered: `WriteResponse::forbidden()` throws the `ModelNotFoundException` for the record when `$record` is a model (the message a `findOrFail()` of a missing record gives) and a `NotFoundHttpException` otherwise (the answer of `abort(404)`), so the application's handler renders it as it renders a record that is not there, with no `oriel` bag and no toast, and the policy's message is never sent. A route that finds its record another way answers its own missing-record body, which core cannot reproduce. Falsifiers: `tests/TableWriteResponseTest.php` (an edit and a reorder, 404 compared with the answer for a record or route that is not there, and 409 with its toast) and `tests/FormWriteResponseTest.php` (a save). The renderer's decoder (`classifyStatus()`) is unchanged here: it classifies 403 as a refusal and every other status but 401, 419, 422 and 429 as `fatal`, so a 404 or 409 refusal reaches the surface as a failure, not as the refusal it is (open for the renderer, see the round 28 return). BREAKING for an application whose write closure threw a refusal with a status and tested for 403.

## Amendment (2027-01-01): a malformed edit is refused with a 422

v5 appends `nullable` to a column's rules, and so does Oriel, so a checkbox or toggle edit with a null, empty or missing value passed validation and was written as false. A list posted as the column name raised a 500, and a list posted to a text input with no rules reached the model. `validateEdit()` now refuses, whatever the author's rules say, a blank or a list for a `CheckboxColumn` or a `ToggleColumn`, and a list for a `TextInputColumn`. `respondToEdit()` refuses a request with no `value` key and reads a column name that is not a scalar as an undeclared column. A null still clears a text cell or an optional select. This is stricter than v5, whose own client is the only caller of its write. The renderer's controls never send any of these. Falsifiers: `tests/TableWriteResponseTest.php` and `tests/EditableColumnTest.php`.
