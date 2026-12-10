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

**There is no `Index` case, though a resource draws four pages** (the constant this paragraph first named, `Resource::PAGE_NAMES`, does not exist). A page name and an operation are different axes rather than one list seen twice: an operation belongs to a SCHEMA, and an index page's schema is a Table, whose columns never ask. A create modal on an index page reports `Create`, exactly as the dedicated create page does. v5 draws the line in the same place.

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

## Amendment (2026-09-24): a reactive form's state belongs to the form that posted it

The form-state repair, filed at ADR-0103 F8 and led red-first as the session's floor. Two shipped defects shared one root: the page treated reactive state as the page's rather than a form's.

### Terms used in this amendment

- **A rebuild the form did not send**: any response that rebuilds the envelope without this form's state, such as a table sort or page change beside the form, a poll, a deferred node's follow-up outside the form, or a same-page redirect.
- **The form scope**: the new optional page prop a page form's re-evaluation is answered under, holding that one form's node; the page form's counterpart of ADR-0102's action scope.
- **The hold**: a node renderer position drawing a node other than the one the tree holds there. Not ADR-0103's pre-arrival hold, which is named "the pre-arrival hold" below.
- **Diverged**: a form whose reader holds values the rebuilt node was not built from.
- **Owed**: a re-evaluation someone else cancelled, to be sent again at the next response.

### The defects, reproduced first

- **(a) A rebuild the form did not send reset the form to its defaults.** The rebuild serializes every form from its seed, so a field the reader's own choice had revealed disappeared while the control that revealed it still showed the choice, and what the reader had typed into it was replaced by its seed when it returned. Reproduced on `/oriel-defer-loading` by a table sort and by a deferred section outside the form arriving, each sampled every 40ms: the field was absent in the samples after the rebuild.
- **(b) A re-evaluation handed one form's state to every form.** `prepareReactiveForms()` passed the posted state to each reactive form it wired, so a second form was serialized against the first form's entries and lost the fields its own reader had revealed. Reproduced at the server (the contact form's default-revealed `email` vanished under the plan form's post, `tests/PageFormScopeTest.php`) and in the browser on `/oriel-reactive` (the billing form's "Company name" vanished when the assignment form re-evaluated).

### D7. A re-evaluation names its form, and only that form gets the state

The payload gains a member, `form` (`Page::REACTIVE_FORM_KEY`), naming the form by its `key()`, else its action, else the url of its save that does not navigate (ADR-0068), which is what names a save-only form. All three already ride the node, so the renderer names the form it posts from without a prop of its own. The page hands the posted state to the named form and to no other. A payload naming no form is nobody's, so it reaches none, and a payload naming an action stays a modal's (ADR-0102).

**A form's name is never its position.** Two reactive forms one name addresses, and one that nothing names, are refused loudly, on the maintainer's verdict **"Refuse them loudly (Recommended)"** (BREAKING for such a page, which the leak this amendment closes had already reached). The alternative was measured before it was put: numbering unnamed forms by position in document order let a list that gained an item above a reader's form send that reader's draft to another record, because a position shifts when the page's content changes shape between two requests (the review's second pass, below). Keeping such forms on the old page-wide transport was the other option, and it kept the leak for them.

The answer can be that form alone, under the optional `formScope` prop (`Page::FORM_SCOPE_PROP`), with the envelope unbuilt, which is ADR-0102's `actionScope()` mirrored rather than reused: the one form the payload names, in the scope it names (the content, or one declared region), built against its posted state, and only if the form and every component around it is visible. Unlike an action's, the answer runs the deferred pass, so a section withheld inside the form is filled when the loaded set names it, which is how the form's own follow-up (ADR-0103 D2) now arrives. A payload naming an unknown form, a hidden one, or an undeclared region answers null.

### D8. The renderer draws the answer at the form's own position

The form's children are drawn by the node renderer through a slot, so the form cannot swap them itself. Each node renderer position therefore offers a hold (`composables/orielNodeHold.ts`): the component drawn there may draw a node in place of the tree's own, and is asked, synchronously and before anything draws, whether to keep what it draws when the tree hands the position a new node. A page form takes its position's hold only when the position draws its own node, so a form a host mounts inside another component's position keeps the envelope transport.

A page form's re-evaluation and its deferred follow-ups post async, naming the form, asking for the form scope alone, and the answer is drawn at the form's position. Nothing else on the page is rebuilt: a table beside the form no longer runs its query on the reader's keystroke. Answers are drawn in the order they were asked, never older over newer. The form's submit supersedes a re-evaluation in flight, so its answer is not drawn, and waits for it to finish rather than cancelling it; a follow-up is never superseded, because the pre-arrival hold waits on one. A form holds its position only for its own node, by type and name, and a form that has left its position draws nothing there.

**The submit waits; it does not cancel (amended the same day, on ADR-0104's rule 6 measurement).** The first shape cancelled the re-evaluation, as the sync visit it replaced had been cancelled by the submit's own, and a cancel reaches only the browser. Laravel saves the whole session when a request ends, so a re-evaluation finishing on the server after the submit overwrote the errors or the notice the submit had flashed for its redirect: 2 of 5 refusals were lost when Save was clicked straight from a `live(onBlur)` field, and none of 6 after the change. A page form's submit therefore takes a slot in the page's lane (D10), so it leaves once the round trip in flight has finished and no form's round trip leaves beside it; a form off the lane (a modal's, one a host mounted) waits on its own round trips. A held submit supersedes again as it leaves, since it carries the latest values. Unmounting still cancels. PRE-EXISTING: the envelope transport's submit cancelled its sync re-evaluation the same way. Pest's browser server answers one request at a time, so the race is pinned at the renderer layer by the order of the requests.

**The answer is drawn as the page updates, not on success.** Inertia updates the page before `onSuccess`, and the pre-arrival hold reads that update: drawn on success, the hold read its section as still withheld after the follow-up had finished, took that for a failure and dropped the submit. Found by ADR-0103's own browser test going red, and pinned at the renderer layer once its test helper answered in Inertia's order.

### D9. A rebuild the form did not send never takes a revealed field away

When the tree hands the form a new node, the form asks whether the reader has diverged from it: a field the reader sees that the new node would not draw, or a field drawn now whose seed in the new node is not the reader's value. A field inside a container either node withholds is parked, not missing (ADR-0103 D4), and a field that appears is an arrival. A form still at its seed adopts the rebuild at once and asks nothing. A diverged form keeps drawing what it draws, so the revealed field never leaves, not even for the length of a round trip, and asks for itself once (`updated: null`), so whatever the server now draws for the reader's entries arrives. One extra request per rebuild for each diverged form, which is the size the filing priced ("one round trip per reactive form").

It cannot feed itself: the answer is drawn at the position and never touches the tree, and Inertia keeps a deep-equal prop's old object (`preserveEqualProps`), so a rebuild that changed nothing hands the position no new node at all. Measured in the browser: the envelope object survived a form-scope answer unchanged.

### D10. The page's forms round-trip one at a time, and a round trip someone else cancelled is owed

Inertia cancels every async request in flight when a visit targets another path (`@inertiajs/core`, the `isSamePage` check in `router.visit`), and the reactive endpoint, `{page}/_oriel/reactive`, is another path. So two forms' round trips in flight at once cancel each other, and the first shape, which re-sent a cancelled one at the next response, let two forms re-ask on each other's responses without end: over a thousand requests in three seconds on the reactive demo after one refused submit (the review's blocker).

**The page's deferred registry therefore carries one lane** for page forms' round trips (`roundTrip()`, `forget()`). One leaves at a time, and the next only a macrotask after the last has finished, when Inertia's `cancel()` can no longer reach it (it returns early for a finished request). A queued re-evaluation reads its state and its loaded set when it leaves, and a newer one for the same form and field replaces it. A visit Inertia never starts (an `onBefore` or an `inertia:before` listener prevented it) fires nothing, not even `onFinish`, so the lane moves on when `router.post` returns without having called `onStart`; the first lane waited for the rest of the page's life (the review's second pass). A form that unmounts takes its queued round trips with it.

A visit the lane does not carry (a modal's round trip, another form's submit) can still cancel a round trip in flight. A re-evaluation cancelled that way is owed, by field, and sent again through the lane at the next response, so its field's hook still runs and nothing can loop. This is the registry's own rule for a cancelled follow-up (ADR-0099), and the same Inertia rule is what ADR-0099 review finding 1 observed.

### Weighed and refused

- **Carry every reactive form's state on the page's own requests.** A table sort, a poll and a follow-up are GETs, which carry no body, and a header is bounded where a form's state is not.
- **Keep the drawn form and never ask again.** Stale: a default-built form never draws what the reader's choice reveals, so state-dependent content the server changed (the defer-loading form's featured count, shown only under "Featured only") would stay at its old value. This was the first shape; a mutant showed the browser suite reached only its unchanged branch, and the shortcut guarded against no loop, so it went.
- **Ask again after adopting the rebuild.** The revealed field would leave for the length of the round trip, which the 40ms samplers catch.
- **Keep the reactive endpoint from saving the session**, so an abandoned round trip could not overwrite anything. It needs the session (the page it rebuilds may read the user, and a POST needs its CSRF token), and Laravel offers no read-only session. Session blocking (`Route::block()`) is Laravel's remedy for concurrent requests, and it is the application's to choose for requests Oriel does not send.

### Interplay, by name

- **ADR-0102.** Mirrored, not reused: `actionScope` and `formScope` are sibling optional props; a payload naming an action is never a page form's; the modal's own transport is unchanged.
- **ADR-0103.** The pre-arrival hold survives: its follow-up is the form's scoped round trip, drawn before the update so the hold reads the arrival; a held submit survives a rebuild landing mid-hold (renderer-pinned); parking still covers a form that adopts a rebuild withholding its section. On the deferral demo the section is no longer fetched a second time after a refused submit, because the redirect's envelope is deep-equal to the first paint's and Inertia keeps the old object.
- **ADR-0099.** A deferred node outside the form still fills through its own follow-up; the form no longer fills it, since its answer holds the form alone. Finding 1's re-ask stands, with its cause now named: Inertia's other-path rule, not the reactive post leaving a sync path.
- **ADR-0070.** A form inside a region names the region in its payload rather than in its partial, and the page builds that region's form.

### Wire posture

The node wire is unchanged: no fixture and no byte of the protocol schema moved. The reactive endpoint's contract gains the payload member `form` and the optional prop `formScope`. A payload naming no form now hands its state to none, which breaks only a mixed pair of a renderer older than this amendment and a core newer than it; the renderer and the core ship together.

### Found beside it

- ADR-0103's parking commit (`5c5e647`) imported Vue's `reactive()` into a component with a `reactive` prop, which `vue/no-dupe-keys` refuses, although that record reported lint clean. Fixed with `shallowReactive()`.
- **A second submit posted no dotted field at all (PRE-EXISTING, found by ADR-0104's rule 6, fixed in the renderer).** After a successful submit, Inertia's `useForm` rebuilds its defaults from `data()`, which nests a dotted name, so the defaults lost `team.name` for a `team` the form holds nothing under. The form now sets its own defaults, by its flat names. The account is ADR-0104's.
- **Other requests can still overlap a submit (filed).** A Precognition validate is debounced, so one can leave after the submit, and a deferred node's fetch or a poll in flight when the reader submits is cancelled in the browser only. Each finishes on the server and saves the session the same way. Precognition's request is short and was not seen to lose anything in the measurement; the rest is Laravel's concurrency, answered by session blocking.
- **A reactive form never posted a dotted field (PRE-EXISTING, fixed at the root by ADR-0104's build).** Inertia's form data nests a dotted field name, and a reactive form's filter to the fields it draws compared the body's top-level keys with field names, so `meta.code` arrived as `meta` and was dropped. The filter now looks into an object that holds a drawn field.

### The adversarial review

One refuter attacked the repair in two passes, instructed to refute and to confirm every behavioural claim with a probe it then deleted. **Verdict both times: refuted.** Every finding below was reproduced by hand, red first, before it was fixed.

**First pass.**
- **F1 (blocker): two page forms started a request loop that never stopped.** The mechanism in D10. Reproduced in the browser on the reactive demo, 1,122 reactive requests in three seconds, and pinned there with a bound of three; fixed by the lane.
- **F2 (major): a keyless form grabbed a sibling's position.** The tree patches unkeyed children by index, so an unkeyed notice above a form handed the form's position the notice's node, the form held it, and a second form mounted below. Fixed: a form holds only its own node, by type and name.
- **F3 (minor): a rebuild during a hook's round trip dropped that hook's `$set`.** The lane queues the re-ask behind the hook's round trip instead of cancelling it, and owed round trips are kept by field.
- **F4 (minor): refusing a reactive form with no key and no action broke a save-only form on its first render.** Answered by naming a form by its save url; the positional keys first tried in its place were the second pass's blocker.
- **F5 (nit): an empty action named nothing,** so such a form never reacted. An empty action now names nothing and falls through to the rules above.
- **F6 (nit): the form scope answered for a form inside a withheld container.** It answers nothing until the loaded set names that container.

**Second pass, on the fixes.**
- **Blocker: positional names sent a draft to another record** (D7). Withdrawn for semantic names and the verdict's refusal.
- **Major: a prevented visit jammed the lane for the page's life** (D10). Fixed by the start check.
- **Major: an unmounted form's follow-up drew over the node that replaced it** (D8). Fixed.
- **Minor: an author key colliding with a positional one errored the page.** Gone with the positional keys.

The refuter's clean probes held on re-run: the scoped state reaches only the named form, and a modal payload wins over a form name. No header or payload narrows validation (`CanBeValidated` seeds from the submit body, never from `_oriel_reactive`), and `fillAbsent` runs only for the named form. A refused submit with nothing changed sends no round trip. A single diverged form sends exactly one. Five diverged keyed forms and a sort sent five. Children in Tabs, Grid, Flex, Section and Region keep their hold.

### Verification

Red first, each defect: (a) by the 40ms samplers on `/oriel-defer-loading` and by a sort and a deferred arrival beside the form, (b) at the server (`tests/PageFormScopeTest.php`) and on `/oriel-reactive`, and the submit's race live only, since Pest's browser server answers one request at a time. Rule 6 was clicked live under real CSRF for the scoped round trip and for the submit, and the race re-measured at 6 of 6 refusals drawn.

Mutations, each on committed work, by line and literal, restored and checked: the divergence check forced true (M3), the hold bypassed (M4), the answer drawn on success (M6), the lane bypassed (M9), the sibling check, the two withheld-form checks, the not-started release and the unmounted draw (M10 to M14), a save-only form's name removed (M15), and, for the submit's wait, the lane slot, the count's zero test, each transport's count, the second supersede and the not-started release (W1 to W7). Every one went red at some layer. Three survived a layer first and were chased: M3 and M6 at the browser, where the demo exercised only the unchanged branch and a new changed-branch test was added; M8, where the host test had no position above the form and was rewritten. M15's first attempt was degenerate (an empty line number rewrote the whole file) and was redone with a guarded grep; the degenerate result was discarded. Served proofs: each browser-layer mutant rebuilt both bundles, and the fix's literal counted 1, 0 under the mutant, and 1 restored, where a literal survives minification.

Suites at the end: core 3889 passed; renderer 1863 passed and 1 skipped, typecheck and lint clean; playground 560 feature tests, PHPStan, Pint, Prettier, vue-tsc and ESLint clean; browser suite whole in both modes, 814 tests with 808 passed and 6 skipped each, and the axe verifier clean after each (7 exceptions, all matching, over 375 scans).

## Amendment (2026-09-25): the submit waits for a Precognition validate too

The rider the ADR-0104 session's open question 1 was answered with ("Save waits for a pending Precognition validate: yes, an XS to S rider next session"), shipped at position 0b of the slider session (ADR-0105). It completes D8's guarantee that a refusal never vanishes, and its filing above ("Other requests can still overlap a submit") loses its Precognition clause.

**The defect.** A Precognition validate is a request that finishes on the server like any other, and Laravel saves the whole session when a request ends, so a validate landing after the submit could overwrite the errors or the notice the submit had flashed, exactly as the re-evaluation did before D8's wait. Two shapes reached it. A validate still in flight when Save was pressed was not waited for, because the wait counted round trips and a validate is not one. And the validator (`laravel-precognition` 2.0.0, `validator.js:199-224`) debounces with a leading AND a trailing call, 600ms here, so a second blur inside the window scheduled a validate that left after the submit had.

**The change** (`oriel-vue3` `d249de9`). The submit waits for the validate in flight to land, and drops the one still waiting out the debounce, as it leaves; resetting the validation timeout is the one public door to the validator's cancel (`form.setValidationTimeout()`, which calls `validator.cancel()` before it rebuilds the debounced function). A blur while the submit is in flight sends no validate, since the submit's own answer validates every field. The wait sits inside the lane slot D10 gives a page form's submit, so no other form's round trip leaves beside it either.

**Verification.** Red first at the renderer layer over Inertia's REAL `useForm` and `laravel-precognition`'s real validator, with only `fetch` and the visit answered (`tests/submit-waits-precognition.test.ts`, four tests, rule 9: the order of the requests). Mutations on committed work, by line: the wait removed (P1), the debounce drop removed (P2), the in-flight guard removed (P3); each red, restored from a file backup and checked clean. Live on the Yerd site (standing rule 6's measurement, since Pest's browser server answers one request at a time) on `/oriel-team-membership`: six runs of Save pressed straight from the `live(onBlur)` team name, three with the validate in flight and three with a second blur inside the debounce window. In all six the submit left after the validate had landed, no validate left after the submit, and the refusal "The selected team name is invalid." was drawn. The positive control ran the same six against a build carrying P1 and P2, both bundles rebuilt and the served literal (`setValidationTimeout(`) counted 2, 1 and 2 in the renderer's dist and 4, 3 and 4 in the playground's bundle, whose other three are Inertia's own: the second-blur shape sent a validate AFTER the submit on 3 of 3 runs, against 0 of 3 on the rider's build. The in-flight shape did not discriminate live, because on that page the blur also sends a re-evaluation of about the same length, which D8's wait already covers; P1 is pinned at the renderer layer, where it went red. The refusal was drawn on every run under the mutant too: a validate leaving after the submit is the hazard's precondition, and the overwrite itself needs the validate to finish between the submit's session save and the redirect's read, a window these runs did not hit. Staging that control went wrong once and was caught: the lookup for P2's line asked for a second occurrence that did not exist, came back empty, and the substitution ran against every line of `OrielForm.vue`. The file was restored from its backup and compared with HEAD, the run discarded, and every later lookup guarded to abort on an empty or non-numeric line number before the control was staged again.

**Found by the slider session's adversarial review (its F2), and fixed** (`oriel-vue3` `4f7b3f3`). While the submit waited for the validate, `form.processing` was still false, so the button stayed enabled and a second press added a second waiter, which sent a second submit when the validate landed. A submit already waiting now releases a further press at once (it reads the latest values as it leaves, and a lane slot's `done` is released rather than held), and the button and a modal's processing state say it is waiting. Red first, then its mutant (R2) red.

**The review's second pass found two more, and both are fixed** (`oriel-vue3` `17b93f8`). F8: the validator aborts a validate in flight when its debounced successor leaves with the same fingerprint, and the aborted request's own `finally` cleared `form.validating` while the successor was still in flight, so a submit pressed in that window left beside it. The wait therefore no longer reads `validating`: the form counts its own validates, up on each request's start and down on each one's finish, aborted or not, and waits for the count to reach zero. F9: a wizard's own submit said nothing while it waited, because the host's `processing` read `form.processing` alone; it now includes the wait and the pre-arrival hold of ADR-0103. And a submit still waiting when its form unmounts is dropped, where it would have posted from a page the reader had left. Each went red first over the real validator (`tests/submit-waits-precognition.test.ts` now holds eight tests), and each mutant went red: the wait back on `validating` (Q4), the wizard's `processing` without the wait (Q5), no drop on unmount (Q6). The live six runs were repeated on the final build, both bundles rebuilt: in all six the submit left after the validate had landed, no validate overlapped or followed it, and the refusal was drawn.

## Amended by ADR-0145 (2026-10-19)

The claim at :178 that v5 has no relative path vocabulary was false: `$get('../x')` climbs one container per `../` and `$get('/x')` is absolute, as v5's `resolveRelativeStatePath()` does, and `$set` shares the resolver.

## Amended by ADR-0146 (2026-10-20)

The render time route refusal for the reactive endpoint (`assertReactiveEndpointIsRouted()`) has a sibling. A `live()` field, like a gating wizard, validates through Precognition, and a page now refuses to render when the form or action that posts it targets a route that neither runs `HandlePrecognitiveRequests` nor excludes it (the review's D17). Both checks share one route matcher (`matchRoute()`, which matches without binding and tries fallback routes last). The same scope limits apply: `Page::envelope()` called directly, the `actionScope` and `formScope` partials and a hand built envelope are not walked, and a composing request still refuses a Precognition request at request time (ADR-0145 free win 15).

## Amendment (2026-10-26, the consumer trial's second session): the re-render is authorized as the read it is

The reactive endpoint re-renders the page's content, rows included, whatever the payload, and it is a POST. A host whose authorizer names the ability after the HTTP verb (the trial consumer's verb-mapped authorizer asks `create` of a POST) therefore authorized a read as a write in both directions: a reader allowed to create but not to view could read every row through it, and a reader allowed only to view was refused a re-evaluation. ADR-0149 filed it; the first trial session guarded the consumer's page by hand.

Decided and built (core `6eae07e`): v5's `Page::canAccess()`, static and `true` by default, is asked before a page builds on its GET and on both endpoints `Page::route()` registers (this reactive POST and the options GET), answering 403 when false, as v5 asks it on mount and on every Livewire request. A page that states its read ability once is held to it on every request that can render it. Proven red first in `tests/PageCanAccessTest.php` with a verb-based authorizer and a reader who may create but not view: 200 with the rows on the re-render before, 403 after; the default leaves the host's middleware to decide, asserted beside it.

What this refuses, with its replacement: the site plan's alternative (exposing the endpoint's nature, a route name or default a verb-based authorizer could key on) is not built. The endpoint stays a POST, and a host whose middleware refuses a view-only reader the POST exempts the endpoint by its route name's `.oriel-reactive` suffix and lets `canAccess()` decide. Documented on `pages/overview`.

## Amendment (2026-11-26): a write into an item field reaches the form

D1's `reactiveWrites` channel dropped a `$set` into a field inside a repeater or builder item. The renderer applied a written path only when it was a key of the answer's seed (`OrielForm.vue`, the watch on the form node), and a collection is one key holding its rows (`formSeed.ts`, `ownsSubtreeState`), so `items.1.unit_price` never matched and the server's answer was ignored; ADR-0158 had fixed only the server half. The renderer now reads a written item path off the owning collection's answered rows and writes it into the rows the form holds at the same place, leaving the reader's other cells alone (`rowsWithItemWrite()` in `lib/itemFields.ts`). It covers stacked and table repeaters, `simple()` rows, relationship rows, builder block data and rows added on the client, proven red first by `tests/item-reactive-writes.test.ts`. The same channel now carries an action's click (ADR-0159).

## Amendment (2026-11-28): a repeater's afterStateUpdated on add, delete, clone and reorder

v5 runs a repeater's `afterStateUpdated()` from its add, add between, clone, delete, move and reorder actions (`packages/forms/src/Components/Repeater.php`, `getAddAction()` at `:238` to `getReorderAction()` at `:541`, each calling `$component->callAfterStateUpdated()`), without `live()`: those actions are Livewire round trips. Oriel's items change in the browser, so a Repeater or Builder that declares `afterStateUpdated()` and is not `live()` serializes `liveItems: true` (additive, fixture `nodes/repeater-live-items.json`), and the renderer's item collection sends the form's reactive pass naming the field after each add, clone, delete, move and reorder; the pass runs the hook as for any named field, and a removal no longer sends a second, unnamed pass for its live children. Typing inside an item sends nothing for the repeater, as in v5. Tests: core `tests/RepeaterStateHookTest.php` (the hook runs once per named pass, twice for two, and writes the other field; never on an unnamed pass; `liveItems` only with the hook and without `live()`), renderer `tests/form-scope.test.ts` "a repeater's own round trip on add and delete" (mutation checked). The browser proof of the expense total following an added and a deleted line is owed to the playground.

## Amendment (2026-11-28): an item field's change runs its repeater's hooks (BREAKING)

The amendment above says typing inside an item sends nothing for the repeater, "as in v5". That holds for a field that is not `live()`, but a live item field's pass in v5 also runs its parent's hooks: `callAfterStateUpdated()` in `packages/schemas/src/Components/Concerns/HasState.php` runs the component's own hooks and then `$this->getContainer()->getParentComponent()?->callAfterStateUpdated()`, so the repeater's or builder's `afterStateUpdated()` runs after the item field's, with the whole new state. Oriel ran only the field's own. No ADR chose that, so it is aligned as an accidental difference: on a reactive pass naming a field inside a Repeater item or a Builder block, the form runs that field's hooks and then its Repeater's or Builder's, once (the per pass, per state dedupe of `FormState::shouldRun()`), with `$state` the repeater's whole state and its writes sent back as any hook's. A repeater cannot nest a repeater in v1, so the walk is one level. BREAKING: a repeater hook that assumed it ran only on add, delete, clone and reorder now also runs when a live field inside an item changes, as in v5. Not aligned: a `$set(..., shouldCallUpdatedHooks: true)` cascade into an item field still runs that field's hooks alone. Tests: core `tests/ChildHookReachesParentTest.php` (order, the repeater's whole state and its write, a builder block, the repeater's own pass unchanged, nothing on an unnamed pass).

## Amendment (2026-11-29): an opted in `$set` cascade bubbles

v5's `Set::__invoke()` with `$shouldCallUpdatedHooks` calls `callAfterStateUpdated()` on the target (`schemas/src/Components/Utilities/Set.php`), whose default `$shouldBubbleToParents = true` then runs the parent component's hooks (`schemas/src/Components/Concerns/HasState.php`). Oriel's `Set` ran the target's hooks only. Now a cascade into a repeater or builder item also runs the owner's hooks after the item field's, as the live update of an item field already did (the amendment above). An accidental difference aligned. Test: `tests/ReactivityTest.php` (the item field's hook, then the repeater's, and an unrelated field's not run).

## Amendment (2026-12-03): a forged negative item reads as no item

The reactive body's `call.item` was read two ways. The call route accepted a whole number from zero up and answered an item action called with any other as a missing item (404). The reactive endpoint accepted any whole number, so `{action, field, item: -1}` reached `FormState::calledItem()` as `-1`, which turned off the field filter of `Form::callStateWriter()` (it runs only when no item is called) and let the first action of that key on any field run, where an item of `null` runs the action of the named field only. The endpoint now reads the item as the call route does: below zero is no item. The renderer never sends one (an item action's position is an index of the field's rows, `OrielRepeater.vue` and `OrielBuilder.vue`), so only a forged request answers differently. BREAKING only for such a request. Tests: `tests/FormStateActionsTest.php` (a named field runs its own action beside a negative item and a field with none runs nothing). An empty form name was found to answer the same everywhere already (it names no form, so it reaches no state, as another form's name does, and the call route does not read it as the unnamed keyless form); the tests in `tests/StatelessFormCallTest.php` and `tests/FormStateActionsTest.php` pin it.

The reactive body is now narrowed once, by `Oriel\Oriel\Pages\ReactivePayload` (`@internal`, built only by `Page`), where four steps had each read `_oriel_reactive` by hand and disagreed (the item above, and the empty form name, which one step kept and another dropped; be6d7ca7 was a bug of the same shape). ADR-0016 refused a request state object for the table's query string because nothing needed one. This is one parse of one body with four consumers (the page form's and the modal's re-evaluation, the modal's scope and the action call route), so it passes that rule's second consumer test. Every other accept and refuse answer is kept as each step gave it: the call route still reads a state that is not an array, or a form name that is not a string, as no payload, where the re-evaluation reads the state as empty; a payload naming any action, even an empty one, is a modal's to the page form's scope, while the modal's own scope needs a non-empty one.

A second note on the same amendment (2026-12-03, TS-13). The page's own form scope read a body whose action name was empty or not a string as naming no action, so it handed that body's state to the form the body named, while the form scope answered the same body with nothing. A forged name now reaches no page form in either: `ReactivePayload::pageForm()` answers the named form only when the body names no action at all, and both consumers read it there, so the rule lives once. Through the default stack an empty string never arrives, because `ConvertEmptyStringsToNull` makes it null before the page reads it; it reaches the page only on an app that removed that middleware, so the empty case is pinned with the middleware off. The renderer never sends either: a modal's action name is its node's key, a string, and a page form's body carries none. Tests: `tests/ReactiveForgedActionNameTest.php` (the envelope's page form carries no posted state for an empty, an array, a number and a false name, the form scope answers nothing for each, and a body naming no action still hands its form its state).
