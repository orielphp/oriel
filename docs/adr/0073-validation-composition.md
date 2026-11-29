# ADR-0073: Validation composition

Status: accepted (2026-09-03)

The seventh election's item 4, and the record its BREAKING checkpoint owed. Fork (c), the full bundle including `required()` and a schema-derived exclusion, was elected on 2026-08-27 against the recommendation (fork (b), the narrowed bundle) and against ADR-0048 D2's locked election. The election recorded that the reversal "carries its own BREAKING checkpoint before any of it is built", and this record is that checkpoint executed: three questions put to the maintainer with measured prices, a second round of four sub-questions, and the verdicts recorded whole before a line of code.

## Context

Oriel refused field-level rules twice, and both refusals had a reason that is now dead or narrowed. ADR-0005 deferred `rules()` because "honouring rules declared on a field needs a server side form definition and an endpoint that can resolve and enforce them", and refused required-as-rule by name because "a wire `required` that pretended to validate would split the source of truth". ADR-0041's Precognition seam and ADR-0033 D2b's ported `rules()` on editable columns dissolved the first reason (the parity row for `required()` said so on 2026-08-07). The second reason is the one this record has to answer, and it answers it by keeping the FormRequest the only authority while making the schema a SOURCE the FormRequest composes.

ADR-0048 D2 then elected, for the conditional case specifically, that "the FormRequest scopes conditional rules" by hand with `Rule::excludeIf`, "over shipping a schema-derived exclusion helper", and closed with "Deriving the rules from the schema is filed, not built." Its reason was the contract at `docs/05-forms/07-validation.md`: "a form may never hide a validation failure", which a `required` on a reactively hidden field breaks by returning a 422 keyed to a field with nothing on screen to draw it. The price D2 accepted was writing every condition twice, once in the schema and once in the rules.

The seventh election re-derived this bundle from M to L "because the re-exam's M priced a walk that is already written while silently assuming the fork it did not price": the wildcard-versus-concrete-key fork. That fork, and the coupling D2 was written to close, are what the checkpoint priced.

## Filament v5, verified at v5.7.8 (`filamentphp/filament`, fresh clone `c75e0a9`)

Current stable moved from v5.7.6 (the tag every record since ADR-0068 cites) to v5.7.8 between sessions, so the bump was diffed before anything else. Four readers and four adversarial verifiers over the validation surface; 89 verdicts, 70 confirmed outright, the rest corrected on a detail and none refuted on substance.

| Fact | Source |
| --- | --- |
| The field trait is `Filament\Forms\Components\Concerns\CanBeValidated` (`packages/forms/src/Components/Concerns/CanBeValidated.php`); there is no `packages/schemas/src/Components/Concerns/CanBeValidated.php`, which earlier records path it as | `find packages -name CanBeValidated.php` (three: forms field, schemas container, tables column) |
| `getValidationRules()` slot 0 is the literal `'required'` or `'nullable'`; then length rules, the `in` rule from the option list, `regex`, then declared rules in order. A Closure in a rule slot is a RESOLVER: evaluated with injection, its return is the rule | `CanBeValidated.php:849-887`, `:764-767`, `:861-884` |
| `nullable()` is `required(fn () => ! condition)`: one flag, last call wins | `:334-341`, `:368-373` |
| A hidden component contributes NO rules at all, decided per component at collection time (`isNeitherDehydratedNorValidated()` → `isHiddenAndNotDehydratedWhenHidden()`); a hidden CONTAINER prunes its subtree by `continue`-ing before the child recursion; `dehydratedWhenHidden()` reverses the skip | `packages/schemas/src/Concerns/CanBeValidated.php:75-101`; `Components/Concerns/HasState.php:801-821` |
| A DISABLED field is still validated, `required` included | `CanBeDisabled.php:16-28`; `filament/tests/src/Forms/ValidationTest.php:82-122` |
| Visibility at validation: `HasState::getState()` wraps validate-plus-dehydrate in `withVisibilityCache()`; about 7N `isHidden()` consultations per validate, each closure run once per component per scope. The live-validation path `InteractsWithSchemas::getRules()` collects rules with NO scope, so v5 re-runs visibility closures on every keystroke's validate | `HasState.php:450-453`; `CanBeHidden.php:143-186`; `InteractsWithSchemas.php:411-423` |
| `$get` at validation reads the Livewire component's hydrated `$data` (the posted snapshot), `withHidden: true`; a hidden field's VALUE is stripped AFTER validation, never before | `Get.php:23-49`; `HasState.php:490` |
| Repeater items get ONE CHILD SCHEMA PER ITEM, keyed by a server-minted UUID, so rules and error-bag keys are CONCRETE (`data.items.<uuid>.title`); a Builder ALSO registers a wildcard `{path}.*.type => ['required']` beside them | `Repeater.php:185-195`; `Builder.php:1242`; `tests` assert `repeater.0.bar`, `items.item-1.primary` |
| The validation ATTRIBUTE of a repeater child is its label, `Str::lcfirst`, with NO row or index; Filament's own messages interpolate only `:attribute` | `CanBeValidated.php:769-782`; `packages/forms/resources/lang/en/validation.php:5-11` |
| v5 has no FormRequest for a resource form and no Precognition anywhere | `rg -n FormRequest packages/*/src` (four hits, two empty auth requests); `rg -in precognition packages/ tests/ docs/` (zero) |
| The 5.7.6→5.7.8 bump changes nothing server-side on this surface: `CanBeConcealed` was deleted and native `required`/`min`/`max` attributes are now always emitted inside collapsed containers, behind a `<fieldset disabled>` wrapper and a document-level `invalid` listener; every file the above claims rest on is byte-unchanged | `git diff --stat v5.7.6 v5.7.8`; `Component.php:162-208`; `packages/schemas/resources/js/index.js:44-95` |

Two corrections to premises the checkpoint was HANDED. The election framed fork 2 as "v5's errors name the row; wildcards cannot". Both halves are wrong: Laravel expands a wildcard rule against the data at validator construction (`ValidationRuleParser::explodeWildcardRules`, `:159-189`), so a wildcard rule already yields the concrete key `line_items.1.description` (which `07-validation.md:117` has documented since ADR-0043); and v5's MESSAGES never name the row, only its KEYS do. What a wildcard cannot carry is a rule that DIFFERS from row to row, and that is the real fork.

## The prices, measured before the questions were put

`tests/Feature/OrielValidationCompositionSpikeTest.php` in the playground, in the ADR-0048 D1 spike's mould: in-process under PHP 8.5.8, medians of 60 after 5 warm-ups, on the two real forms that matter (the reactive account form with its per-row condition, and `ProjectResource`'s form, the largest, with three repeaters and a builder). Every row includes the form build (24 µs and 66 µs respectively).

```
                                     reactive 2 rows   6 rows   50 rows   ProjectResource (6+5+8 rows, 6 blocks)
(W) wildcard rules walk                   35 µs        33 µs     37 µs      103 µs   (12 / 12 / 12 / 22 keys)
(X) concrete expansion, per row           43 µs        67 µs    316 µs      183 µs   (16 / 32 / 208 / 68 keys)  ≈ 5.7 µs per row
(E) exclusion pass (state + ctx + isVisible) 62 µs     91 µs    406 µs      233 µs   (16 / 32 / 208 / 75 evaluations)
(F) full re-evaluation + serialize       120 µs       180 µs    793 µs        —
(V) Laravel validating the same payload  242 µs       458 µs   2877 µs     1501 µs   (the FormRequest's existing rules)
```

Measured again on the SHIPPED seam after the build (`Form::getValidationRules()` itself, the reactive repeater now carrying `maxItems(6)` and `required()` on its per-row `hours`): the composed pass costs 93 / 124 / 125 µs on the reactive form at 2 / 6 / 50 rows (flat past the cap, 16 µs of it the form build) and 331 µs on the largest form (86 µs build), against 319 / 704 / 878 / 2110 µs for Laravel validating the composed rules. The per-row work moved out of the rules call and into the validator, where it belongs, which is why (V) rose from the pre-composition figures while (E) stayed flat.

The number that decides question 3 is the ratio: the exclusion pass is 8 to 15% of what Laravel already spends validating the same body, and 40 to 55% of the full re-evaluation ADR-0048 D1 measured. (E) found exactly the hidden keys it should (`full_name`, and `lines.<odd>.hours` on the fixed-price rows) and none on `ProjectResource`, so the harness carries its own positive control.

Laravel's semantics for the key fork were proven by execution rather than read: under `Rule::forEach` with `['exclude']` returned for a hidden row field, the error bag was `["company_name","lines.0.hours"]`, the message read "The hours worked field is required." with the attribute resolved from the WILDCARD key `lines.*.hours` through `Validator::getPrimaryAttribute()` (`:773`), and `validated()` dropped both `full_name` and `lines.1.hours`. Custom messages keyed `lines.*.hours.required` resolve the same way.

## Decision

Locked at a maintainer checkpoint under protocol v3. Round 1: the three questions the election named. Round 2: the four sub-questions Round 1 left open. Seven verdicts; six took the recommendation and one went against it (D6).

### D1: ADR-0048 D2 is AMENDED, and its invariant is what survives

Elected over a supersession (D2 kept whole as history and restated in this record), and over narrowing back to fork (b) or stopping, both of which the checkpoint offered as legitimate.

D2 has two halves and they fare differently. Its ELECTION ("over shipping a schema-derived exclusion helper", "filed, not built") is superseded here. Its INVARIANT, "the server never trusts the client", stands unchanged and is load-bearing in this design: the derived exclusion is evaluated on the server from the POSTED VALUES the condition itself reads, through the same `FormState`/`Get` machinery a reactive round trip uses (ADR-0048 D1), never from any claim the browser makes about what was visible. The supersession shape was rejected because it would have filed that invariant under a superseded heading while the new design depends on it, which is the drift the research-decays doctrine exists to prevent. The amendment is dated in ADR-0048 itself.

ADR-0005's authority line does not move. The FormRequest remains the single validation authority. What changes is that the schema becomes a rules SOURCE the FormRequest composes, and where the two disagree the FormRequest wins (D6). ADR-0033 D2b's asymmetry, "a table column may declare its rules, a form field may not", is closed in the direction that record left open: both declare, and the difference is that a column enforces its own because it has no FormRequest, while a field's are composed because its form has one.

### D2: A hidden field derives `exclude`, per component, from the posted values

`Form::getValidationRules(Request)` seeds and pushes the request's body as the form's state (ADR-0048's `pushState`, ungated: a form needs no `reactive()` endpoint to be VALIDATED against its own state, because validation is not serialization) and walks the schema. A field that is hidden, a field beneath a hidden container, and a field the author marked `dehydrated(false)` all derive the same thing, `['exclude']`: the key is dropped from `validated()` and none of its rules run. Everything else derives the field's assembled list.

This is exactly the contract D2 protected, kept by construction instead of by hand: a derived `required` can never land on a field with nothing on screen, because the field that is not on screen has no `required` to fire. It is also v5's semantics, reached one layer down: v5 skips a hidden component's rules outright at collection; Oriel emits `exclude` so a posted key for it is dropped too, which is D2's "nothing is trusted to the client" applied to a value rather than to a rule.

`dehydratedWhenHidden()` is REFUSED, confirming ADR-0048's deferral: under mechanism A a hidden field is structurally absent from the wire, so the browser never posts it, and validating an absent key is the 422-onto-nothing this record exists to prevent.

### D3: Wildcard-keyed rules whose per-row members compile through Laravel's per-element seam

Elected over Oriel-expanded concrete keys (`lines.0.hours`, `lines.1.hours`, the most literal port of v5's per-item child schemas) and over wildcards only (the cheapest, with `required()` refused at construction on an item field whose `visible()` reads row state).

The author-facing key stays `lines.*` (and `lines.*.hours` for attributes and messages), which is the key a FormRequest can NAME and override at authoring time; a concrete row key exists only at submit time, so under the concrete option the FormRequest-wins rule (D6) would have been unusable for exactly the fields that motivated fork (c). Laravel does the expansion through its `CompilableRules` contract, the seam `Rule::forEach` itself uses: `ValidationRuleParser::explodeWildcardRules()` calls Oriel back once per submitted row with the row and its concrete path, Oriel clones the item schema bound to that row (`OwnsSubtreeState::itemSchemaFor()`, the same clone-and-bind serialization already runs), evaluates each item field's visibility in that row's context (a per-row `$get('kind')` resolves relative to the row, ADR-0048 D4), and returns rules keyed relative to the row. The validator prefixes them, so the error bag names the row as v5's does. A simple repeater returns element-level rules; a Builder adds its discriminator, `type => ['required', Rule::in(<declared block names>)]`, which is STRICTER than v5's bare `required` on purpose: a block of an undeclared type would otherwise pass with its data unvalidated, and refusing a value the author did not declare is the ADR-0033 D2 posture.

**The compiler is Oriel's, not `Rule::forEach`, and the review is why.** The checkpoint elected `Rule::forEach` and priced it at about 7 µs per row from a fifty-row measurement. The adversarial review measured further out and found Laravel's `NestedRules::compile()` re-parses the WHOLE flattened body for every row (`Rule::compile()`, an `Arr::undot` over all of it), so the cost is quadratic in the row count: 2000 forged rows against a repeater capped at three cost 4.05 s of CPU and 54 MB, against 65 ms for the same rules written by hand, and the 50-row (V) figure had already tripled. `Oriel\Oriel\Schema\Support\ItemRules` implements the same `CompilableRules` contract, parses only the row's own slice (so a nested wildcard inside the row still expands), and adds `array` to every keyed row so a forged scalar is a 422 rather than a row that compiles to nothing and vanishes from `validated()`. A row past the owner's `maxItems()` compiles to nothing, and the trust scan below stops at the same cap. Measured after: 2000 rows, capped at three, 13.7 ms to derive and 10.0 ms to validate; uncapped, 264 ms, linear in the rows. The verdict's shape (wildcard key, per-row compile by Laravel's expansion, concrete error keys) is unchanged; what moved is which class does the per-row parse. The recorded divergence is the one ADR-0043 already made for the wire: v5 keys items by UUID and Oriel by index.

### D4: Composing requests pay, on every `rules()` call, and nobody else does

Elected over running derived rules on precognitive requests WITHOUT the exclusion (rejected on the contract: a `live()` `required()` field that is hidden could 422 mid-typing on a key with nothing on screen, which is the same failure on the live path), and over refusing `required()` on any field whose condition reads state (which is fork (b) by another name).

`FormRequest::createDefaultValidator()` runs the WHOLE `rules()` and then filters it for a precognitive request (`FormRequest.php:170-183`), so a composing request pays the exclusion pass on every submit AND every Precognition validate-only request. v5 pays the same on its own live path, where `getRules()` collects every schema's rules un-scoped per keystroke. A form whose FormRequest does not compose pays nothing and behaves byte-for-byte as before; within a composing request a field with no closure condition costs a boolean read. The measured figure, 38 to 170 µs on the real forms and 380 µs at fifty rows, is the checkpoint's price made real, and the cost bearer is named where it is paid: `Form/Concerns/CanBeValidated.php`.

### D5: `dehydrated(false)` excludes and is not savable; `dehydrateStateUsing()` is refused

Elected over filing `dehydrated()` as the ladder's first rung. `dehydrated(false)` derives `['exclude']` (the key is dropped from `validated()`, its own rules are skipped, and a sibling rule such as `confirmed` still reads the posted value) and removes the field from `validateSave()`'s writable set (ADR-0068), beside the disabled fields already dropped there.

DIVERGENCE, recorded: v5 keeps validating a non-dehydrated field unless `validatedWhenNotDehydrated(false)` is also called. Laravel has no rule for "validate, then drop from `validated()`", so Oriel has one lever rather than two, and the one case that matters in practice (a confirmation field) works identically, because the `confirmed` rule sits on the sibling. `dehydrateStateUsing()` is refused: Oriel has no dehydration step (`OrielForm` posts `form.data` verbatim, ADR-0060), and save-time shaping belongs to the controller that owns the write, which the parity row already said.

### D6: A shipped FormRequest trait, and the request wins per key by a plain spread

Round 2's names took the recommendation: v5's three, `getValidationRules(Request)`, `getValidationAttributes(Request)`, `getValidationMessages(Request)`, each taking the Request because the posted state is what the exclusion evaluates. The disagreement rule took the recommendation: `[...$form->getValidationRules($this), ...$own]`, so a key the request declares REPLACES the derived entry for that key, including a derived `exclude`. There is no merge logic to learn; the request's last word is visible in its own code; and it wins even when it is wrong, which the docs say in those words.

**The entry point went AGAINST the recommendation.** The sheet recommended the docs pattern with no new abstraction (a Resource already exposes `form(Form)` statically; a Page extracts its form into a static factory both the page and the request call). The maintainer elected a shipped trait: `Oriel\Oriel\Http\Concerns\ComposesSchemaValidation`, with an abstract `schema(): Form`, `rules()`/`attributes()`/`messages()` that compose, and `ownRules()`/`ownAttributes()`/`ownMessages()` as the request's overrides. The form is built once per request and consumed. `Oriel\Oriel\Http\SchemaFormRequest` is the same trait with the base class already chosen; it exists for the author with no other parent to keep, and it is also the consumer PHPStan analyses the trait through (an unused trait is not analysed at level 9, and the no-suppression rule forbids ignoring that). The playground shows both paths. A request that declares `rules()` itself silently bypasses composition, which is PHP's method precedence and is documented rather than guarded, since a guard would need to read the class's own method table for no gain.

### D7: v5's assembly order, and the open-set exception found while building

`Field::getValidationRules()` assembles v5's list in v5's order: `required` or `nullable`; the SHAPE rules an item owner carries (`array`, `min:N`/`max:N` from `minItems()`/`maxItems()`); the LENGTH rules a length-constrained field carries (`min:N`/`max:N` from `minLength()`/`maxLength()`, which ADR-0060 documented as the browser's own attributes and which now also reach the server, as v5's do); the `in` rule a choice field derives from its declared option list (`Rule::in`, on the key for a single-valued `Select` or `Radio`, under `{name}.*` for a multi-valued `Select` or a `CheckboxList`); then the author's rules in declaration order, each Closure a resolver evaluated through the ordinary bag so it may read `$get`. `nestedRecursiveRule()`/`nestedRecursiveRules()` carry the author's per-value rules under `{name}.*`, v5's names.

The exception was found by reading the playground rather than by design, before it shipped: a `Select` whose static list sits beside an `optionsUrl()`, a `relationship()`, or a `getSearchResultsUsing()` has an OPEN option set (ADR-0031 E2, the static list shows when the search is empty), so an `in` over that list would refuse honest input from the endpoint. Such a select derives no whitelist, and the FormRequest's `exists`/`in` carries that case, as `StoreProjectRequest`'s `stack.*` does.

### D8: The demo, the tests, and the mutation seam

The demo is the ADR-0048 reactive account form, whose per-row `hours` field now carries `required()`: a required field hidden on some rows and shown on others is THE case this record exists for, and the demo stages it beside the visible branch as its positive control. `ReactiveAccountRequest` drops its hand-written `Rule::excludeIf` trio and composes; `ContactFormRequest` composes through the trait with the rules only the request can know (`date_format`, a regex); `StoreProjectRequest` composes through the base class and deliberately OVERRIDES a derived key, so all three shapes of the contract are on one site.

Rule 9 is met at the raw response: the feature tests assert the 422's KEYS (`company_name`, `lines.0.hours`, `lines.2.hours`) and the ABSENCE of `full_name` and `lines.1.hours` beside those positive controls; the Precognition path asserts a 204 for a fixed-price row and a 422 for an hours row on the same key. Core pins the same at the raw error bag through Laravel's `Validator`, and the wire posture with a fixture-shaped assertion: a field carrying every new setter serializes to `{name, required}` and nothing else.

The mutation seam, named at the checkpoint: break the exclusion so hidden fields' derived rules are validated (one line in `Form/Concerns/CanBeValidated.php`, `$hidden ||` removed). Run against committed work: eight named core tests went red (the hidden branch, the hidden container, the raw error bag, the trust line, the dropped row field, the composed request, the per-row compile, the precognitive path) and four playground feature tests went red at the raw 422 keys (`full_name` and `lines.1.hours` appeared), which is the surface the whole design exists to prevent; the same field on its visible branch is the positive control, where the same rule fires. Restored with `git checkout`, both layers green again.

**The browser layer stayed green under the mutant, and that is a finding, not a pass.** An error keyed to a field that is not on the page is drawn NOWHERE: the renderer's orphan handling covers a repeater row that was removed (the "Row 2 was removed after it failed validation" notice), not a key that matches no rendered field, so a 422 onto nothing looks, in the DOM, exactly like a 422 onto the visible fields alone. The DOM cannot detect this class of defect; the raw response can, which is rule 9's reason restated. The browser tests remain the positive-path net (the message drawn under the row that shows the field, in both modes, under axe). Filed, not built: a form-level notice for an error the renderer could place on no field, so the contract's violation is at least visible when an application's own `FormRequest` overrides a derived `exclude` with a `required` (S; the renderer's existing removed-row notice is the shape). **BUILT 2026-09-03 as ADR-0074, and the S held.** Two things that filing did not know. The state was reachable on a SHIPPED page rather than only under this mutant: the playground's saved-order form POSTed to this record's own route, so its composed rules came from a different schema and "Save order" was refused with a `type` key it has no field for, drawing nothing. And the notice needed a scope this filing did not anticipate, because Inertia's error bag is the PAGE's: without one it would have fired on whichever sibling form the reader had not touched. The finding above stands exactly as written — a DOM cannot detect the ABSENCE — and what changed is that the PRESENCE of a notice is detectable, which the ADR-0074 browser mutation measures at five of six red.

## What the adversarial review moved, before anything shipped to the playground

Four readers and four verifiers read v5; a fifth agent read Oriel's own commit against it, and every finding below was reproduced by execution before it was fixed and is pinned by a test in `tests/ValidationCompositionTest.php`.

- **The walk read `$request->all()` while Laravel validates `validationData()`.** A request overriding `validationData()` (route parameters, normalised payloads) would have had its exclusion decided on one dataset and its rules run on another; a repro made a required field vanish from `validated()` without a 422. The walk now reads `validationData()` when the request is a `FormRequest`.
- **The per-request memo keyed on `spl_object_id()`, which PHP recycles.** A form outliving a request (a singleton, an Octane worker, a queue loop) answered the second request from the first body. The memo holds a `WeakReference` to the request object.
- **A multi-valued field derived no `array`**, so a forged scalar under a `CheckboxList` or a multiple `Select` satisfied `nullable`, matched no `{name}.*` rule and reached `validated()` untouched, while the docblocks promised the opposite. v5 has the same gap (it derives `array` only from `minItems()`/`maxItems()`, which its multiple `Select` and `CheckboxList` never carry), so closing it is a recorded divergence rather than a port.
- **`Rule::forEach` is quadratic in submitted rows** (D3 above).
- **A disabled or `dehydrated(false)` field's posted value could decide a sibling's visibility.** ADR-0068 already refused to WRITE such a value; the walk now refuses to let it DECIDE, replacing it with the field's literal default (read before the state push fills posted values into defaults, and off the unbound item template for row fields) before any condition runs. The same cap as the compile bounds the row scan.
- **A form that answered a validation call could be serialized**, painting the reader's posted values as the author's defaults. `resolveProps()` refuses a consumed form.
- **Two fields sharing a name collapsed silently to the last one's rules.** Refused at validation and at serialization. The guard found something real on its first run: `seedComponents()`, the ADR-0065 seed walk, descends into a Field's own slots, so a `Select`'s `createOptionForm()` fields (`name`, `email`, posted to the option route and never with this form) had been counted as the parent form's fields. The form-level scans now stop at a Field; the rules walk already did.
- **`nestedRecursiveRules()` on a repeater or builder was silently overwritten** by the per-row compile; refused at construction with the field-level alternative named.
- **Two builder blocks sharing a field name under different labels** collide in the wildcard-keyed attribute map (v5's UUID keys cannot collide); refused at construction, a shared label allowed.
- **`Radio::boolean()` derived `in:"1","0"`**, which refuses the JSON `false` its own recommended `boolean` rule accepts; `boolean()` opts out of the whitelist.
- **The request trait's spread renumbered a numeric field name** (`2024`) to `0`; `array_replace` keeps it with the same last-wins semantics.
- **A composing request that declares its own `rules()`** bypassed composition silently; caught on the first composed call by the method's declaring FILE (a trait method reports the using class as its declaring class, so the class is not the tell).
- **`validated()` widens** to every named field the schema declares, which a request that mass-assigns it must know; documented on the trait with the two levers that narrow it back.

Two claims the review tried to break and could not: no input reintroduced a 422 on a field with nothing on screen short of the documented `ownRules()` override, and nothing in the walk reads a client-supplied visibility flag. One limit it named is recorded rather than fixed: a state-reading condition on a NAMELESS container inside an item (a `Section` with `visible(fn (Get $get) => ...)`) resolves `$get` against the root (the ADR-0048 D4 limit) and so hides, and now also excludes, its whole subtree in every row; the rendering and the rules agree, which is the contract, and the field is where such a condition belongs.

## Two pre-existing defects the demo surfaced

Building the demo's failure path found two defects nothing had exercised, because every existing test submitted a VALID reactive form.

**A failed submit on a reactive page answered 405.** `ValidationException` redirects to `UrlGenerator::previous()`, which prefers the Referer, and every `live()` round trip is an Inertia visit to the page's POST-only `_oriel/reactive` endpoint, which becomes the browser's location. ADR-0048's controller had already dodged this on the SUCCESS path by naming the route instead of `back()`; the failure path never had. The playground's `FormRequest` names its `$redirectRoute`, and the renderer's reactive visit now keeps the page's URL (`preserveUrl`), which is the root cause and closes the class.

**After a failed submit the reactive form repainted in its default shape**, so the fields the 422 named were not on the page: the redirect landed on a fresh render whose conditions resolved against empty state, collapsing the very branch the errors belonged to. That is this record's contract broken on the client after being kept on the server. The demo page seeds its form from the body Laravel already flashes (`session()->getOldInput()`, a no-op on an ordinary visit), so each condition re-resolves against the values the rules were scoped by, and the feature test pins that the refused envelope contains `company_name` and `lines.0.hours` and still not `full_name` or `lines.1.hours`.

## Live verification (standing rule 6)

Derived rules run inside the application's FormRequest on the existing submit path; nothing CSRF-new is introduced, and the exclusion ADDS server evaluation to that path (inside `rules()`), so it was verified by hand against Herd with CSRF active, on `http://oriel-playground.test/oriel-reactive`, after the renderer and playground bundles were rebuilt (exit 0, mtimes moved, `preserveUrl` present in the built assets):

- Choosing "Company" made the live round trip and the location stayed `/oriel-reactive` (the ADR-0048 amendment's fix, observed live rather than in the harness that cannot see CSRF); `Company name` appeared required, `Billing period` disabled, `Full name` absent.
- Charging the one order line by the hour revealed its required `Hours` field. Submitting with `Company name` and `Hours` empty returned to `/oriel-reactive` with no 405, and drew exactly two messages: "The company name field is required." under the company field and "The hours field is required." on the row that shows the field. The company branch was still on the page and the individual branch still was not, so every message had a field to land on.
- Both modes were checked by toggling the header control and reading the resolved body background (`rgb(10, 10, 10)` dark, `rgb(255, 255, 255)` light), with the same two messages drawn in each.

## Consequences

- A field declares its rules once, in v5's vocabulary, and its FormRequest composes them. The condition-written-twice price ADR-0048 D2 accepted is gone for every composing request.
- ADR-0005's authority line is intact and now has a second half stated: the schema is a source, the request composes and wins.
- A FormRequest that does not compose behaves exactly as before. Nothing serializes; every frozen fixture is byte-identical.
- `required()` accepts a Closure, so a form that adds a state-reading `required(fn (Get $get) => ...)` becomes reactive on the wire by the same rule that already governs `disabled(Closure)` and `visible(Closure)`; that is the existing ADR-0048 marker doing its job, not a new one.
- `maxLength()`/`minLength()` now also reach the server on a composing request, which is the v5 behaviour ADR-0060's "browser attributes only" note was written against; the note is corrected in the docs.
- The trust class the 2026-08-17 security audit named for reactive closures (M1) now also reaches author closures through the FormRequest path: `visible()`, `required()` and rule resolvers read posted values there too. Oriel persists nothing from them; the author's closure scopes any query it runs. Recorded in `docs/security-audit.md` as a dated note, not a new finding.
- Three parity rows move: `required()` and `rules()/validationAttribute()` from `rejected` to `full`, `dehydrated()/dehydrateStateUsing()` from `rejected` to `partial`. The dashboard total is unchanged at 246.

## Divergences from Filament v5, recorded

- `dehydrated(false)` excludes the key rather than validating and then dropping it (D5).
- Item keys are indexes, not UUIDs (ADR-0043's wire decision, now visible in the error bag as v5's UUIDs are in its).
- A Builder's block type must name a declared block; v5 requires only that it be present (D3).
- A select with an open option set derives no `in` rule; v5 always whitelists its resolved option list because it has no async endpoint of the same shape (D7).
- The exclusion is an emitted `exclude` rule rather than a skipped registration, so a posted key for a hidden field is dropped from `validated()` as well as left unvalidated (D2).
- `dehydratedWhenHidden()`, `dehydrateStateUsing()`, `validatedWhenNotDehydrated()`, `regex()` as a rule slot, and `unique()`/`exists()`/`distinct()` as field helpers are not ported. The first two are refused above; the rest are ordinary Laravel rules an author passes to `rules()`, and porting sugar over them would add Oriel surface for no capability.

## Refused

- **Running the exclusion only on the submit path** (D4's rejected option), on the contract.
- **Oriel-expanded concrete keys** (D3's rejected option), because they make the FormRequest-wins rule unusable for item fields.
- **Wildcards only, with `required()` refused under a per-row condition** (D3's third option), because it closes the hole by refusing the case rather than solving it.
- **A merge helper** (Round 2b's alternative), because `required` versus `nullable` collisions and duplicated rules would need conflict rules and the author could never remove a derived rule.
- **A construction guard against a request declaring its own `rules()`** beside the trait (D6), as indirection over a documented PHP precedence rule.

## Amendment 2026-09-08 (the ninth election's verdict 3): four of v5's five sugar methods ship, because this record built the seam they needed

`TextInput::email()`, `url()`, `tel()` and `password()` ship on `src/Schema/Components/Fields/TextInput.php:108-154`. This lands on ADR-0073 rather than on ADR-0060 (which shipped `inputType()` and the other tuners) or ADR-0076 (the `Phone` field) because it is this record's composition, not either of theirs, that made the four buildable: each is one `inputType()` call plus the rule v5 pairs with it, contributed through `rule()` and composed by the FormRequest, which keeps sole enforcement authority (ADR-0005's authority line, unmoved).

The refusal this lifts was recorded on `inputType()` itself, in ADR-0060's Refused section (`docs/adr/0060-field-tuner-breadth.md:140`) and restated in the method's own docblock, and its reasoning was right when written. Every one of the five also registers a validation rule, ADR-0005 gave the FormRequest sole authority over rules, so an attribute-only method under v5's name would have silently done less than the name promises. ADR-0073 removed that premise by making a field a rules SOURCE the request composes rather than a second place a rule is enforced, so the old paragraph is kept in the docblock (`src/Schema/Components/Fields/TextInput.php:65-77@620a24e777`) rather than deleted, as a record of what changed and why.

v5's pairings were re-read at v5.8.0 (`filamentphp/filament`, fresh clone `7de38ea`) rather than inherited from the election's v5.7.8 reading, and no drift was found. `email()` is `inputType('email')` plus `rule('email')`, v5's own pairing at `TextInput.php:79-86`. `url()` is `inputType('url')` plus `rule('url')`, `TextInput.php:222-229`. `tel()` is `inputType('tel')` plus a REGEX rather than a named rule, because Laravel has no `tel` rule and v5 does not invent one (`TextInput.php:199-206`, the pattern at `:273`). `password()` is `inputType('password')` and nothing else: v5's own method registers no rule (`TextInput.php:150-155`, the body is an assignment and a return), so this one is pure attribute sugar upstream too and Oriel's version matches it exactly (`src/Schema/Components/Fields/TextInput.php:150-153@620a24e777`).

The tel pattern is copied byte for byte and held as the `TEL_PATTERN` constant (`src/Schema/Components/Fields/TextInput.php:54@620a24e777`), so the one place it can drift from upstream is visible rather than buried inside a method body. Byte for byte identity against the v5.8.0 source was checked by direct comparison, not by re-deriving the pattern.

`numeric()` is excluded BY NAME and structurally rather than on policy: v5's installs a `NumberStateCast` that changes the submitted value's PHP type, and Oriel has no field-level state-cast mechanism at all (`src/Schema/Components/Fields/TextInput.php:79-83@620a24e777`, the docblock on `inputType()`). `tests/FieldTunerBreadthTest.php:262-271` asserts the absence by name beside the four that are present, reflecting `get_class_methods(TextInput::class)`, so the suppression cannot pass on a lookup that is merely broken.

A declined sugar writes NOTHING rather than writing `'text'`, which is the `Section::collapsed(false)` idiom, so `inputType('number')->email(false)` is still a number input (`tests/FieldTunerBreadthTest.php:238-245`). A Closure condition is stored on both halves through the shared `inputTypeSugar()` (`src/Schema/Components/Fields/TextInput.php:165-172@620a24e777`), and `tests/FieldTunerBreadthTest.php:247-260` asserts they resolve together: either half surviving alone would validate a field that does not claim to be an email, or claim to be one it does not validate.

NO FIXTURE MOVED, and that was predicted rather than discovered: a rule contribution is not a wire prop, which this record's D8 already established, and `inputType()` itself had already shipped under ADR-0060, so the four add no new wire shape at all.

The playground demonstrates the point by SUBTRACTION, which is the shape to expect as the schema learns to declare more. `app/Http/Requests/ContactFormRequest.php` used to carry an `'email'` key restating `required` and `max:120` to reach the format rule, under a comment reading "An address FORMAT is Laravel's rule, not a declaration a text input can carry" (oriel-playground `74adbb1`). The whole key is gone, `app/Pages/OrielFormPage.php` now says `->email()` where it said `->inputType('email')`, and the request's own comment records what moved and why (`ContactFormRequest.php:19-23`).

The mutation check: dropping the paired rule from `TextInput::email()` turns the playground's malformed-address submission green on the session-error path (`../oriel-playground/tests/Feature/OrielFormTest.php:292-299`), and it ALSO reddens the pre-existing precognitive test at `../oriel-playground/tests/Feature/OrielFormTest.php:176-190`, which independently confirms the composed rule reaches the live Precognition path and not only the session-error path.

## References

Filament v5 verified live at **v5.7.8**, every path in the table above. Laravel verified as installed: `ValidationRuleParser::explodeWildcardRules` (`:159-189`), `NestedRules::compile` (`:35-40`), `Rule::compile` (`:356-375`), `Validator::getPrimaryAttribute` (`:773`), `Validator::addFailure`/`excludeAttribute` (`:1000-1035`), `FormRequest::createDefaultValidator` (`:170-183`).

Builds on ADR-0005 (the authority line, kept), ADR-0033 D2b (the ported column `rules()`, whose asymmetry this closes), ADR-0041 (the Precognition seam the composed rules ride), ADR-0043 (item paths and index identity), ADR-0048 (D1's state machinery, reused ungated; D2, amended; D4's relative paths, which make a per-row condition answerable), ADR-0060 (the length tuners), ADR-0068 (`validateSave()`'s writable set), and ADR-0016 (checkpoint protocol v3 and the anti-ceremony rule the trait was weighed against).

## Amendment 2026-09-27 (ADR-0109 D0): a disabled field is excluded

The research table above records that v5 still validates a disabled field, and that stays true of v5. Oriel's composition no longer does: `dehydrated()` follows `disabled()` unless it is called, as v5's `disabled()` makes a field unsaved, so a disabled field derives `exclude`, leaves `validated()` and skips its own rules. `disabled()->dehydrated()` opts it back in, validated and written. The divergence is the one this record already takes for `dehydrated(false)`: Laravel has no rule for validating a value and then dropping it, and a disabled field's posted value is the browser's.

## Amended by ADR-0145 (2026-10-19)

Composition derives the remaining contract rules (Block `maxItems()`, `date_format` and the date bounds, `array` on tags and key value, `boolean`, `SignedUpload` and file counts, the phone, currency and colour shapes, slider handle spacing). The claim at :122 that v5's multiple Select and CheckboxList never carry `minItems()` or `maxItems()` was false: v5 has both, and Oriel now has them too.

## Amended by ADR-0146 (2026-10-20)

D6's guard on a composing request that declares its own `rules()` (line 131) covers `attributes()` and `messages()` too (the review's D13). A composing request that declares either now throws a `LogicException` naming `ownAttributes()` or `ownMessages()`, which compose with the schema's own, instead of bypassing the composed ones silently.

## Amended by ADR-0158 (2026-11-26)

The divergence list's claim that `distinct()` is "an ordinary Laravel rule an author passes to `rules()`" is false on an item field: D3 compiles each row against its own slice, so `rules(['distinct'])` on `items.*.product_id` lands on a concrete key and sees one value, always passing (as it does in v5). `Field::distinct()` is now ported as v5's closure rule reading the sibling items from the form state; `unique()` and `exists()` stay unported on the original ground. The FormRequest spelling `'items.*.product_id' => 'distinct'` still works.

## Amendment (2026-11-29): `unique()` re-examined, built

The maintainer sent the refusal back for re-examination. The refusal is the divergence list's: `unique()`/`exists()`/`distinct()` "are ordinary Laravel rules an author passes to `rules()`, and porting sugar over them would add Oriel surface for no capability". Tested against v5 5.9.0 (`forms/src/Components/Concerns/CanBeValidated.php`, `unique()` at line 563): the method is not a bare `Rule::unique()`. It defaults the table to the schema's `$model`, the column to the field's name, ignores the form's record unless `ignoreRecord` is false (`$shouldUniqueValidationIgnoreRecordByDefault = true`), and leaves the rule out when there is no table or model. Writing that by hand in `rules()` needs `$record` and the model class in the bag, and on a create page the bag had no model, since a composing request's form carries none. Oriel has gained the record on every write path (resource pages, modal forms through the call route, relation managers), so the record-ignoring default is a behaviour an author loses by writing the string, not sugar. The ground does not hold. Verdict: BUILT.

`Field::unique(string|Closure|null $table = null, string|Closure|null $column = null, Model|Closure|null $ignorable = null, ?bool $ignoreRecord = null, ?Closure $modifyRuleUsing = null)`, `uniqueValidationIgnoresRecordByDefault()` and `shouldUniqueValidationIgnoreRecordByDefault()`, as v5's. `Form::shareRequestContext()` gains an optional model, which the create page (the resource's model) and a relation manager's store (the related model) pass, so `$model` resolves on a create request. A model class is resolved to its connection and table by Oriel, since Laravel resolves only a namespaced one. The column is the last segment of the field's state path (v5's `getName()`). `exists()` and `scopedUnique()` are not built in this pass; they stay `rules()` entries.

Tests: `tests/FieldUniqueTest.php` (create and edit pages, a row action's modal form and a page modal through the call route, a relation manager's store and update, and the five arguments).
