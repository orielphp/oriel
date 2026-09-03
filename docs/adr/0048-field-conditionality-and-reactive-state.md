# ADR-0048: Field conditionality and reactive state

Status: accepted (2026-07-31)

## Context

This is the record ADR-0002, ADR-0011, ADR-0012, ADR-0013 and ADR-0017 have each deferred to by name. ADR-0017 stated the deferral most precisely, and it is worth quoting because it also states this record's scope: "Genuine wire side reactivity (a filter query that re-runs without a full page load, a condition that flips without a server round trip, partial re-renders) is not this record and remains deferred to whatever future record eventually claims that name." This claims it.

It is item 1 of the third parity election, and the only bundle in that election carrying an unmade decision. The election recorded that the mechanism would be elected INSIDE the session, on evidence, with the ADR-0041 precedent as the reason that is safe: an audit that dissolves its own premise still ships.

Two of the election's own annotations were treated as hypotheses and both moved.

## Two corrections to this repository's record, found before building

**`visible()/hidden()` under fields was filed `missing`, with an Oriel cell reading "none". That is false.** `Component::visible(bool|Closure)` and `hidden(bool|Closure)` have shipped since ADR-0017 D3, and `Field extends Component`, so every field has had them. The same document says so twice elsewhere: the API-idioms row files the same methods `partial`, and the roadmap's own leaf table lists "Static visible()/hidden() on fields" as shipped. The election preamble noticed the two rows never cross-reference each other and read the split as "the same method at two different times"; the sharper statement is that one cell was simply wrong. What was missing is the REACTIVE form: a condition that reads other fields and is recomputed. Both rows are corrected and cross-referenced here.

**The falsified-annotation list says "a v5 debounce that does not exist".** At v5.7.4 `live(debounce:)` and `debounce()` both exist and work (`packages/schemas/src/Concerns/HasStateBindingModifiers.php`). The falsification was real but belonged to ADR-0033's *editable columns*, where v5's `TextInputColumn` genuinely has no debounce; generalising it to `live()` was the error. Corrected in the roadmap.

## Filament v5 verified at v5.7.4 (current stable, 2026-07-29)

Re-verified rather than inherited, per the research-decay doctrine. The v4/v5 layout was confirmed: form components live in `packages/schemas`, and `packages/filament` is now `packages/panels`.

| Fact | Source |
| --- | --- |
| `Get::__invoke(string\|Component $path = '', bool $isAbsolute = false)`; `Set::__invoke($path, $state, bool $isAbsolute = false, bool $shouldCallUpdatedHooks = false)` | `packages/schemas/src/Components/Utilities/{Get,Set}.php` |
| `$get`/`$set` resolve by parameter NAME and by TYPE; `$operation` resolves to a **string** | `packages/schemas/src/Components/Component.php` (`resolveDefaultClosureDependencyForEvaluationByName/ByType`) |
| `visible()`/`hidden()` evaluate FRESH on every render. The only cache is a per-render-pass memo enabled around one HTML pass (`Component::withVisibilityCache()`), cleared after it | `packages/schemas/src/Components/Concerns/CanBeHidden.php`; `Schema::toEmbeddedHtml()` |
| `disabled()` has no cache at all, and additionally calls `$this->saved(fn => ! evaluate($condition))` | `packages/schemas/src/Components/Concerns/CanBeDisabled.php` |
| `live(bool $onBlur = false, int\|string\|null $debounce = null, bool\|Closure\|null $condition = true)`. `reactive()`, `lazy()`, `debounce(500)` are live aliases, none deprecated | `packages/schemas/src/Concerns/HasStateBindingModifiers.php` |
| Emitted bindings: `wire:model` / `.live` / `.live.blur` / `.live.debounce.<n>` | same file; `packages/forms/src/Components/TextInput.php:368` |
| **A reactive update re-renders the WHOLE Livewire component by default**, posting the entire component snapshot plus memo and an HMAC checksum. Per-field partial rendering is opt-in | `packages/forms/docs/01-overview.md`; `CanPartiallyRender.php`; `packages/support/src/Livewire/Partials/PartialsComponentHook.php` |
| **v5's `live()` does not drive validation.** `updatedInteractsWithSchemas()` calls only `callAfterStateUpdated()`; `validateOnly()` is never called on that path | `packages/schemas/src/Concerns/InteractsWithSchemas.php` |
| `afterStateUpdated` APPENDS (null clears); injects `old`/`oldRaw`; old state captured in Livewire's `updating` hook | `packages/schemas/src/Components/Concerns/HasState.php` |
| **A hidden field's value is stripped from the submitted data** (`Arr::forget`) **and its validation rules are skipped** | `Components/Concerns/HasState.php::isDehydrated()`/`isHiddenAndNotDehydratedWhenHidden()`; `Concerns/CanBeValidated.php::getValidationRules()` |
| `dehydratedWhenHidden()` is the escape hatch, and is undocumented (zero matches across the docs tree) | `Components/Concerns/HasState.php` |
| `default(mixed)` applies at hydration and is SKIPPED when `fill()` receives state, so a record's value is never overwritten | `Components/Concerns/HasState.php::hydrateDefaultState()`; `Concerns/HasState.php::fill()` |
| `Operation{Create,Edit,View}` exists, accepted by `visibleOn()`/`hiddenOn()`/`disabledOn()`. `requiredOn`, `dehydratedOn`, `onlyOn`, `exceptOn` verified ABSENT | `packages/support/src/Enums/Operation.php`; `CanBeHidden.php:40,124`; `CanBeDisabled.php:33` |
| `afterStateUpdatedJs()` exists: a real client-side hook, `eval()`'d from an Alpine `x-init` | `HasState.php:139`; `Component.php:198` |

## The measurement that decided D1

Taken before the checkpoint opened, on the largest form the playground has (`ProjectResource` edit: 10 top-level fields plus a Repeater and a Builder, **23 state keys**). One re-evaluation is exactly one `only: ['envelope']` Inertia partial, because rebuilding the form subtree with state in hand IS rebuilding the form. Queries and bytes use ADR-0039 R6's idiom (one `DB::listen` for the whole run, reset per measurement; bytes are `strlen` of a real response body).

```
(A) re-evaluation, only=[envelope]   : 3 queries,  8369 bytes in-process, 1.5 ms
(A) full page visit, +3 regions      : 9 queries, 15602 bytes,           13.0 ms
(A) request payload (state as JSON)  : 592 bytes
(A) LIVE over HTTP (Herd)            : 10182 bytes, 13-21 ms warm (median ~18), 51 ms cold
(B) one condition object as a prop   : 71 bytes; 4 conditions = 284 bytes (+3.4%), 0 requests
```

**The number that settled it is not any of these; it is the comparison.** v5's own default reactive update is a full-component re-render plus a full-component snapshot POST. An 18 ms envelope partial is strictly narrower than what the framework being matched already does, so the round trip could not be argued to be the expensive option.

Requests per interaction is 1 per trigger. A 16-character entry costs 16 round trips under a bare `live()`, 1 under `live(onBlur:)`, and 1 to 2 under `live(debounce: 500)`.

## Decision

Locked at a maintainer checkpoint under the ADR-0016 protocol v3, two rounds as announced. Round 1: D1, D2, D3. Round 2: D3's open sub-question, D4, D5, D6. The maintainer elected the fuller option at every decision, and overrode the recommendation once (D3).

### D1: A scoped state round trip, through the seam Oriel already speaks

Elected over a bounded client-evaluable condition object (B) and over a hybrid (C).

A `live()` field's change POSTs the form's current state; the server rebuilds the schema with that state in hand; the client patches the result in. The authoring surface is therefore v5-exact: arbitrary closures receiving `$get` and `$set`, with no vocabulary to learn and no expressiveness ceiling.

Four things decided it beyond the measurement.

**(B) cannot close the row the bundle exists to close.** `afterStateUpdated` with `$set` is arbitrary server logic. A serialized condition cannot express it at any size, so (B) alone would have left that row missing while appearing to ship the bundle.

**(A) adds almost no wire surface, and (B) would have added the most.** Under (A) the conditions never serialize, so a hidden field is simply ABSENT, which is exactly what ADR-0017 D3 already does with a falsy `visible()`. The whole record adds two props to one node type, `reactive` and `reactiveWrites`, and touches no other node. (B) needed a condition vocabulary on every field AND the renderer's first prop-driven render gate, of which there is no existing instance.

**(A) delivers v5's hidden-field semantics structurally rather than by agreement.** v5 strips a hidden field from the submitted data and skips its rules. Under (A) the field is not in the tree the browser received, so the browser has no such field and posts no such key. Nothing is trusted to the client. Under (B) the field is present and hidden, and its exclusion would have been the client's decision to make correctly.

**(A) is an ordinary Inertia visit, so it inherits ADR-0039 R3's verified guarantees** (dotted-key deep merge, `preserveState`, same-component patch rather than remount) and is not a member of the non-visit seam, needing no allowlist entry and no ADR of its own for a new transport.

**The ADR-0046 when-to-mint test, answered explicitly:** a re-evaluated subtree is NOT a scoped result prop. That test's own last clause decides it, "do not mint one for state that persists, which is neither." A schema subtree is the page's content and belongs to the `envelope` prop ADR-0039 already owns. The family stays at three instances.

#### The transport, and the collision that reshaped it

The first design POSTed to the page's own URL, registering one URI for two verbs so that middleware and authorization could not diverge. **It does not survive contact with a real application.** The playground registers `GET oriel-form` for the page and `POST oriel-form` for the submit; sharing a URI across verbs is ordinary Laravel and Oriel does not get to forbid it, so a re-evaluation posted there would have been handled by the form's own controller, which stores a record.

So the endpoint hangs off its own segment, `POST {page-uri}/_oriel/reactive`, pointing at the SAME Page class. This keeps ADR-0039's objection to a dedicated route answered on its own terms: what that record refused was an endpoint that "re-derives auth, middleware, and request-reading concerns the page already owns", and this re-derives none of them, because the page is the handler.

`Page::route($uri, $page, $name)` registers the pair and returns a `PageRoutes` registrar rather than a Route. That is a security decision, not an ergonomic one: returning one route would let `Page::route(...)->middleware('auth')` protect the page and leave the re-evaluation endpoint open, and that endpoint rebuilds the page's content, so it would have been a way to read a page you cannot visit. Every method on the registrar applies to both.

The request key is `_oriel_reactive`, carrying `{state, updated}`. Underscore-prefixed like the row-level `_key`/`_url` pair, so it cannot collide with an application field.

#### What the server does, and the three things that had to be built rather than assumed

`Form::resolveProps()` is where the context lands, because `toNodeGuarded()` resolves a component's own props before walking its children, making it the last moment early enough for a child's condition to see `$get` before its parent decides whether to place it. A form that declares neither reactivity nor an operation prepares nothing, which is what keeps every existing fixture byte-identical.

Four things were found by execution rather than design, and each is recorded because the design as written was wrong:

- **The reactive walk is not `subtreeComponents()`.** A Repeater keeps its declared item schema in `$itemSchema` rather than in children or slots (ADR-0043), because it is a template to clone per row. Widening `subtreeComponents()` would have changed the nesting guard, the Infolist walk, and the Entry refusals that depend on its current meaning, so reactivity got its own walk, `reactiveComponents()`, which adds the item template.
- **The posted state must FILL the fields before any condition runs.** Scalar fields survived without this by accident, because the client ignores a changed `default` (it would clobber a keystroke that raced the request), so a stale one was invisible. A Repeater builds its ROWS from its own item state, so with nothing filled it expanded blank default rows: the reader's second line vanished and a condition inside a row read null for a value plainly on screen. `fill()` is the route, because it already walks the tree, matches by name, and hands each field its slice through `fillDefault()`.
- **`$set`'s writes need their own channel.** A `$set` changes a field's serialized `default`, and the client deliberately does not follow a changed default. So the written paths travel as `reactiveWrites`, and the client overwrites exactly those and nothing else. Without it the hook ran, the value serialized, and the input stayed empty, which is what the first live check found.
- **Only a form that READS STATE is marked reactive, and getting this wrong twice is the most useful thing the session found.** A Page first marked every form, on the reasoning that the endpoint and the state are facts about the page rather than choices about the form. The full browser suite disagreed: a `live(onBlur: true)` field on a form with no conditions began doing a round trip on every blur, which buys nothing and changed the timing two shipped demos assert. Narrowing to "any closure prop" was still wrong and wrong more interestingly, because ADR-0017 D2's canonical closure is `options(fn () => config(...))`, which resolves identically on every pass; treating it as a reactive need made the contact form reactive and its live validation then raced an envelope patch it had no reason to trigger. The question actually asked is whether a closure declares `$get` or `$set`, by name or by type, which is the same pair D1's injection resolves. **This is the additivity guarantee doing real work rather than being asserted:** a form with no state-reading closure and no hook serializes exactly as it did before, and the two demos that caught it are the proof.

### D2: The FormRequest scopes conditional rules, and the server never trusts the client

> Amended 2026-09-03 (ADR-0073): the ELECTION below is superseded and the schema-derived exclusion is built; the INVARIANT (the server never trusts the client's visibility claim, and the FormRequest stays the authority) stands. See the dated amendment at the end of this record.

Elected over shipping a schema-derived exclusion helper.

Submission is answered structurally by D1: a hidden field is not on the wire, so it does not submit. The renderer also drops a field that vanished mid-session from the submitted body, but that is a courtesy rather than the authority.

Validation stays entirely with the application's `FormRequest`, and the documented pattern is `Rule::excludeIf` (verified: `Illuminate\Validation\Rule::excludeIf($callback)` taking `(\Closure(): bool)|bool`, `Rule.php:176`; `Validator::sometimes()` at `Validator.php:1329`). When it excludes, the key is dropped from the validated data and every remaining rule on it is skipped.

**Why this is a contract rather than tidiness.** `docs/05-forms/07-validation.md` states that "a form may never hide a validation failure. That is a contract, not a nicety." A `required` on a conditionally-absent field breaks precisely that: the 422 returns keyed to a field with nothing on screen to draw it on. Reactive visibility is the third concealment mechanism in the framework after tabs and collapsed sections, and unlike those two it cannot be answered by revealing the container, because there is no container and no field. Scoping the rule is the only answer that keeps the promise.

The condition is therefore written twice, once in the schema and once in the rules. That is the honest price of one validation authority, the same trade ADR-0005 made when it refused field-level `rules()`. Deriving the rules from the schema is filed, not built.

### D3: `live()` takes v5's signature and v5's trigger, both BREAKING

Elected over a non-breaking condition-first ordering, and the sub-question elected the fuller answer too, against the recommendation.

```php
public function live(bool $onBlur = false, int|string|null $debounce = null, bool|Closure $condition = true): static
```

Byte-identical to v5's. The first positional parameter used to be the condition and is now `$onBlur`, so `live(false)` has silently changed meaning from "not live" to "live, per keystroke". `live(condition: false)` is the new spelling.

**A correction to the evidence this was elected on.** The checkpoint was told there were zero positional call sites across the three repos. There is one, `tests/FieldsTest.php:51`, and the grep that reported zero silently matched nothing. The verdict is unaffected (a test assertion, not a public call site) but the figure was wrong and was presented as measured.

The TRIGGER follows v5 too: a bare `live()` fires per keystroke where Oriel's fired on blur. This also changes existing behaviour, and the three playground `live()` call sites plus the docs examples now say `live(onBlur: true)` where on-blur was the intent.

`onBlur` and `debounce` together are REFUSED at construction. v5 accepts both and tests `isLiveOnBlur` first, so the debounce it was handed can never apply; reproducing that would ship a parameter that is inert in a combination the author asked for explicitly, which is the line the doctrine draws.

**One flag, two jobs, and they are not the same two jobs v5 has.** v5's `live()` drives reactivity and does not validate. Oriel's drove validation and did not react. It now does both, which is v5-faithful for reactivity and Oriel-only for validation. Recorded as a divergence rather than presented as parity.

### D4: `afterStateUpdated` and `$set`, with v5's loop guard and dotted paths

`afterStateUpdated(?Closure)` appends; null clears. Injects `$state`, `$old`, `$get`, `$set`, `$operation`, `$component`. `$livewire` does not port, there being no persistent component to hand over. Nothing about a hook reaches the wire.

The loop guard is v5's, ported exactly: `$shouldCallUpdatedHooks` defaults to false, so `$set` does not fire the target's own hook, and that default IS the guard rather than a mechanism beside it. An opted-in cascade is bounded by v5's own second line, a dedupe on `spl_object_id($callback)` plus a hash of the state, so two hooks setting each other converge instead of exhausting the stack.

`$get`/`$set` accept any dotted state path, including a repeater item's.

**`$isAbsolute` IS ported, and dismissing it was this record's other real mistake.** It was first refused as an inert control, on the reasoning that every Oriel state path is already absolute. That is true of the STATE and beside the point for the CLOSURE: v5 resolves a path relative to the calling component's container, and that is the only spelling an author can write inside a repeater item, because the row index is not knowable when the schema is authored. Relative is now the default, so `$get('kind')` inside `lines.2.rate` means `lines.2.kind`, and `isAbsolute: true` reaches past the row. Building the demo is what falsified the original reading.

### D5: The Operation enum and its three helpers

`Oriel\Oriel\Schema\Enums\Operation{Create,Edit,View}`, backing values v5's exactly, plus `visibleOn()`, `hiddenOn()`, `disabledOn()` accepting a case, a string, or a list mixing both. `$operation` injects the STRING, as v5's does. `requiredOn`, `dehydratedOn`, `onlyOn` and `exceptOn` were verified absent at v5.7.4 and are not invented here.

**There is no `Index` case, though `Resource::PAGE_NAMES` has four members.** A page name and an operation are different axes rather than one list seen twice: an operation belongs to a SCHEMA, and an index page's schema is a Table, whose columns never ask. A create modal on an index page reports `Create`, exactly as the dedicated create page does. v5 draws the line in the same place.

`default()` needed nothing built, and the CONFIRMATION is the deliverable. v5 keeps `defaultState` separate from record state and skips it when `fill()` receives data. Oriel writes both into one `default` prop, `fill()` overwriting an author default (ADR-0029 R4). Structurally different, observably identical for every case either supports. `default()` closures receive `$get` on a reactive form, with one documented limit: the first render's seed is built from LITERAL defaults, so a closure default cannot read another closure default on the very first pass. In practice every edit-screen default is literal by then, because `fill()` has written the record.

### D6: The demo, and one fixture

`fixtures/nodes/form-reactive.json`, the complete list, pinning the `reactive` endpoint prop, all three `live()` modifier shapes, and a conditional field in its REVEALED state. Zero existing fixtures touched, proven by byte-check rather than argued. `reactiveWrites` cannot appear in a fixture because it only exists on a response that ran a hook, and the hidden branch cannot appear because it is by definition absent; both are pinned by unit tests, per the precedent `fixtures/README.md` already records for the region payload.

The demo is a new page, `oriel-reactive`, so no shipped demo's URL contract or browser test moves.

## Live verification (standing rule 6)

The re-evaluation POST rides the page's route inside the `web` group, so CSRF is in its path, and Laravel disables CSRF under testing with Pest's browser server running the kernel in-process. **Neither Pest layer can prove this works.** Verified by hand against Herd with CSRF active, on `http://oriel-playground.test/oriel-reactive`:

- Choosing "Company" revealed `Company name` (required) and `VAT number`, while `full_name` stayed absent. Each branch is the other's positive control.
- `Billing period` became `disabled` in the same round trip, which is the `disabled()` re-evaluation.
- Choosing "France" put `EUR` in the currency input, computed server-side from a map the client never receives.

The ADR-0033 precedent is why this is not optional: that cell edit shipped green while 419ing on every real click.

## Consequences

- The most-reached-for Filament capability Oriel lacked is available, with v5's own authoring surface.
- A page gains a second route. Applications registering pages by hand keep working; those wanting reactivity move to `Page::route()`.
- `live()` has changed meaning twice over, and both are BREAKING. The migration is one line in this repository.
- The wire gains two props on one node type and no new node type.
- Reactive visibility is the first LAYOUT-changing runtime state since collapse persistence, and the first thing that can remove a field from a live form, which is why the error bag needed the owner-death rule extended to plain fields.

## Deferred

- **A per-row conditional field does not RENDER.** The server half is complete and unit-pinned: a row's own `$get('kind')` resolves against that row, and the expanded item serializes with the field revealed. The renderer describes every row from the one blank template (`describeForRow`), which is what lets it add a row with no round trip, and one template cannot describe two row shapes. Fixing it means the collection preferring the server's expanded item node for rows that have one and falling back to the template only for client-added rows, which touches the adopt path and its ADR-0043 index-stable identity interplay. Sized as an M. Removed from the demo rather than shipped inert.
- Deriving conditional validation rules from the schema (D2's alternative).
- `dehydratedWhenHidden()`'s equivalent. Nothing needs it while a hidden field is structurally absent.
- A relative-path VOCABULARY beyond `isAbsolute:`. v5 has none either.
- `afterStateUpdatedJs()`. v5's is `eval()` of a server-supplied string, which is a security posture this project has not taken.
- Per-field partial re-evaluation. v5's equivalent is opt-in and unused by its own fields; a whole-envelope partial is already narrower than v5's default.

## Amendment (2026-08-07): the endpoint was advertised on pages that never registered it

The 2026-08-07 depth audit found this record's transport half broken everywhere except the one place it was demonstrated.

D1's endpoint hangs off `{page-uri}/_oriel/reactive`, and `Page::route()` returns a REGISTRAR rather than a Route precisely so the page GET and the re-evaluation POST cannot be protected apart. That reasoning was sound and the mechanism worked. What nobody checked is that `Page::route()` is not the only way a page gets registered. `Resource::routes()` registers its page GETs with a bare `Route::get(...)`, and `RelationManager::routes()` registers plain controller endpoints, so neither ever produced a twin. Meanwhile `prepareReactiveForms()` derives the endpoint by string arithmetic on `$request->url()` and advertises it unconditionally, so the URL in the envelope was a CLAIM about the route table that nothing verified.

The result: every Resource create and edit form carrying any reactive trigger (`live()`, a `$get` condition, `afterStateUpdated`, re-evaluated `disabled()`) rendered correctly, advertised `/{slug}/create/_oriel/reactive`, and 404'd on the reader's first interaction. Proven rather than reasoned: the advertised URL was `/{slug}/create/_oriel/reactive`, the set of registered routes containing the reactive segment was empty, and the POST returned 404.

Two things kept it invisible. No playground Resource used a reactive field, so no demo exercised the combination; and no test did either, because the reactive tests all ran on pages registered through `Page::route()`, which is the path that works. That is the ADR-0053 D4 shape exactly: a shipped capability silently uncovered at one structural depth, found by asking where the shipped half is NOT exercised rather than by a report.

**The fix has two halves, elected together.** `Resource::routes()` now registers the re-evaluation POST beside the create and edit GETs, inside the same `Route::prefix()->group()`, so the group's middleware reaches both and D1's protect-together property holds by construction on this path too. Only create and edit get a twin, because `CreateRecord` and `EditRecord` are the only generic pages that build a `Form`; that narrowness is safe because of the second half. `prepareReactiveForms()` now REFUSES, once per page and only when a form actually needs the endpoint, when no POST route answers the URL it is about to advertise, naming the URL and how to register it. Matching is done with `Route::matches()` rather than `RouteCollection::match()`, which would `bind()` the matched route and mutate shared state during serialization.

The guard is the load-bearing half, and the reason is the defect's own shape: registering the twin fixes the registration path that exists, while the guard makes the next one impossible to ship silently. This is the ADR-0039 `guardRegionIdentity` pattern, where a derived name is enforced where it is derived rather than documented and hoped for.

**Scope correction to the audit's own framing, established while fixing it.** The defect was filed as reaching "every Resource and RelationManager page". It does not. A modal action's `schema()` is a bare component list rather than a `Form` node, so no action modal was ever affected, and a relation manager's write surfaces are all modals. The affected surface was exactly two routes per resource.

## Amendment (2026-08-14): the first-render seed can see subtree state

D1's seed was described here as "the fields' LITERAL defaults, which on an edit screen is the record itself, because fill() has already written each value through fillDefault() by then". That was true of ordinary fields and false of the two that own state below themselves, and the gap was filed with ADR-0064 before being fixed in ADR-0065 D4.

A `Repeater` or `Builder` carries no `default` prop at all: its values live in item state, so the seed collected `items => null` and a per-row `$get('kind')` read nothing on a FIRST render. The condition resolved correctly on any reactive round trip, where the posted state routes through `fill()`, which is exactly why this survived: an edit screen painted the wrong shape and then corrected itself, and every existing test read the corrected one.

A second defect sat in the same lines and was found while fixing the first. The walk was `reactiveComponents()`, which descends into an item template on purpose, and each template child was seeded under its BARE name. A repeater child called `kind` therefore wrote a top-level `kind` key, overwriting the seeded value of a real top-level field of that name and breaking a condition that had nothing to do with the repeater.

The seed now walks `seedComponents()`, which stops at an `OwnsSubtreeState` field and asks it for `subtreeSeed()` instead of descending. `OwnsSubtreeState` was a pure marker interface until this; it has one member now, and the reason it had to speak is recorded above. The paths it returns are flat and dotted, matching `FormState` and matching what a re-evaluation posts, so a closure resolves identically on the first render and the fifth round trip.

The limit this record states next to the original sentence is unchanged and remains correct: a Closure default contributes nothing to the seed, since evaluating it is what needs the seed.

Filament has no equivalent gap and the reason is structural rather than better engineering. Its `Get` reads the live component's own container, which `fill()` already wrote, so there is one state source and no separate seed to fall out of step with it. Oriel has a seed precisely because it has no live component.

## Amendment (2026-08-18): the trust class the author's closure inherits

Filed as M1 by `docs/security-audit.md` and remediated in documentation here and in `docs/05-forms/16-reactivity.md`. No code changes, and none is proposed: the finding is that a trust boundary this record already reasons about on two axes was never stated on a third.

What this record already guards is intact and was re-verified rather than inherited. D1 returns a `PageRoutes` registrar from `Page::route()` instead of a single `Route` precisely so a page's middleware reaches its re-evaluation endpoint, because that endpoint rebuilds the page's content and would otherwise have been a way to read a page you cannot visit. Confirmed at `src/Routing/PageRoutes.php:37-43`, where `middleware()` applies to both routes, as does every other registrar method. D2 separately keeps validation off the client's visibility claim.

What neither this record nor the guide said is that `_oriel_reactive[state]` is an arbitrary nested array the browser posts, and that it reaches the author's `Get` and `Set` closures unvalidated. Oriel does nothing with those values itself, persists nothing, and echoes back only what the closures produce, so the machinery leaks nothing on its own. The exposure needs author code: the guide's own sentence inviting "a lookup table, a database query, or a pricing calculation" inside a hook can be followed literally into a closure that resolves a posted identifier into an unscoped read, and the echo then returns data for a scope the reader does not own.

So the trust class is now named where an author will meet it. A reactive hook is an endpoint the author wrote, the posted state is reader controlled input in the way a request parameter is, and a hook that resolves it into a query scopes that query itself. This is medium severity and documentation shaped for the reason the audit gives: the precondition is author code, not Oriel's.

Filament has no counterpart to state because it has no counterpart to the seam. Livewire's property hydration is the trust boundary there, and its component is the thing being authorized; Oriel has a second route to the same content, which is why the boundary had to be reasoned about explicitly three times rather than once.

## Amendment (2026-09-03, ADR-0073): D2's election is reversed, and its invariant is what survives

The seventh election (`README.md`, "Parity roadmap, seventh election") elected fork (c) of validation composition, the full bundle including `required()` and a schema-derived exclusion, against the recommendation and against this record's D2. Per the checkpoint protocol that reversal was put to the maintainer as a labelled BREAKING checkpoint before anything was built, with the prices measured rather than estimated, and the verdict is recorded here, where the decision it moves lives, as well as in ADR-0073.

D2 has two halves and they fare differently. **Its election is superseded.** D2 was "elected over shipping a schema-derived exclusion helper", its documented pattern was `Rule::excludeIf` written by hand, and it closed with "Deriving the rules from the schema is filed, not built" (the same alternative listed under Deferred below). ADR-0073 builds that alternative: a field's `required()`, `rules()`, `validationAttribute()` and `validationMessages()` become a rules SOURCE the application's `FormRequest` composes, and a field a condition has hidden derives an `exclude` for its key. The condition is no longer written twice. **Its invariant stands, unchanged and now load-bearing in the new design.** "The server never trusts the client" is exactly how the derived exclusion works: it is evaluated on the server from the POSTED VALUES the condition itself reads, through the same `FormState`/`Get` machinery D1 built (`Form::pushState()`, which is `prepareReactiveContext()`'s body without its gate), never from any claim the browser makes about what was visible. And ADR-0005's authority line is not moved: the `FormRequest` remains the single validation authority, the schema supplies rules the request composes and may override key by key, and where the two disagree the `FormRequest` wins.

The contract this decision protected, `docs/05-forms/07-validation.md`'s "a form may never hide a validation failure", is the reason the exclusion is derived rather than optional: a derived `required` on a reactively hidden field would 422 onto nothing on screen, which is the failure D2 named. The price D2 called "honest", writing the condition twice, was paid until this amendment by the playground's one conditional form, `ReactiveAccountRequest`, where three keys carried a `Rule::excludeIf` mirroring a `visible()` closure in `OrielReactivePage`; the per-row `visible()` on `ProjectResource`'s `budget_lines.*.amount` escaped it only because that field is `nullable` rather than `required`.

Measured before electing, on the real playground forms, in-process under PHP 8.5.8 (medians; `tests/Feature/OrielValidationCompositionSpikeTest.php`): the exclusion pass costs 38 µs (the reactive form, 2 rows), 67 µs (6 rows), 380 µs (50 rows) and 167 µs on the largest form (three repeaters and a builder, 75 evaluations), against 242 / 458 / 2877 / 1501 µs Laravel already spends validating the same payloads, and against 120 / 180 / 793 µs for the full re-evaluation this record's D1 measured. It is paid on every `rules()` call of a `FormRequest` that composes, which includes every Precognition validate-only request, and by nobody else.

Two of this record's own lines move with it. The Deferred entry "Deriving conditional validation rules from the schema (D2's alternative)" is built. The Deferred entry "`dehydratedWhenHidden()`'s equivalent. Nothing needs it while a hidden field is structurally absent" is confirmed and hardened to a refusal: under composition a hidden field's key derives `exclude`, and validating an absent key would be the 422-onto-nothing this amendment exists to prevent.

## Amendment (2026-09-03, ADR-0073): the re-evaluation visit made the POST-only endpoint the browser's location

Found by ADR-0073's demo, which was the first thing to exercise a reactive form's FAILURE path (every earlier test submitted a valid reactive form). D1's round trip is an ordinary Inertia visit, and an ordinary visit updates the browser's location to the URL it visited: after the first `live()` change the location was `{page}/_oriel/reactive`, a route that answers only POST. Laravel's `ValidationException` redirects to `UrlGenerator::previous()`, which prefers the request's Referer over the session's stored URL, so a failed submit redirected the browser to GET a POST-only route and Inertia showed a 405 modal where the reader expected the messages. The success path had dodged the same trap since this record shipped, by naming its route instead of `back()`, and said why in a comment; the failure path never had a comment to read.

The root cause is the visit, so the fix is on the visit: the renderer's re-evaluation now passes `preserveUrl: true` (Inertia 3.6's own option), so the page's URL survives the round trip and `previous()` resolves to the page. The playground's `FormRequest` also names its `$redirectRoute`, which is the belt an application can wear on its own. A browser test pins the location after a live change; a feature test pins that a refused submit carrying the reactive endpoint as Referer lands on the page.

The second half of the same finding was the client's, and is recorded in ADR-0073: a redirect after a refused submit landed on a fresh render whose conditions resolved against empty state, so the branch the errors named was no longer on the page. The demo seeds its form from the flashed old input so each condition re-resolves against the values the rules were scoped by.

## Alternatives considered

- **(B) a bounded client-evaluable condition object**, in the ADR-0045 `SortExpression` mould. Rejected on evidence: it cannot express `afterStateUpdated`/`$set` at any size, it needs more wire surface than (A) rather than less, and it makes hidden-field exclusion a client decision. Its 0 ms per keystroke is real and was weighed against (A)'s measured 18 ms.
- **(C) the hybrid.** Rejected for owning two mechanisms and a rule about which applies where, to buy latency on a path (A) already serves inside the perceptual budget.
- **One URI, two verbs, for the transport.** Rejected on a real collision; see D1.
- **Returning a single Route from `Page::route()`.** Rejected as a security footgun; see D1.
- **A condition-first `live()` signature**, non-breaking and identical for every named-argument call. Presented as the recommendation and overridden in favour of literal v5 parity.
- **An ambient serialization context** in the mould of v5's `withVisibilityCache()` static. Rejected because an Oriel page can serialize a page form and a modal form in one request, so an ambient holder would let one form's state answer the other's `$get`. Pushing the context makes the owner explicit and that mistake unrepresentable.
- **A namespaced function for path resolution.** Rejected after it failed live: a `files` autoload entry only takes effect once every consumer regenerates its own autoloader, and this package is consumed through a path repository.

## References

Filament v5 verified live at **v5.7.4**; every path in the table above. Laravel verified as installed: `Illuminate\Validation\Rule::excludeIf` (`Rule.php:176`), `Validator::sometimes()` (`Validator.php:1329`), `useForm`'s `data()` keying off a deep-cloned defaults object (`@inertiajs/vue3` dist, `data()`/`defaults()`).

Builds on ADR-0017 (the closure machinery and the empty named bag this fills, and the D3 omission semantics a hidden field still uses), ADR-0039 (the partial-reload mechanism this rides, its errors-bag fix, and its rejection of a dedicated route), ADR-0041 (the Precognition seam `live()` validation already speaks, and the P2 sizing lesson), ADR-0042 (upload tokens, which is why full form state is JSON-clean), ADR-0043 (item paths, the template/expansion split, and the owner-death bag rule extended here), ADR-0045 (the bounded-object precedent candidate B mirrored), ADR-0046 (the when-to-mint test, answered in the negative), ADR-0029 (`fill()` and `fillDefault()`, reused as the state route), and ADR-0016 (conventions and checkpoint protocol v3).
