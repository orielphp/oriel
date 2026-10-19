# ADR-0079: Application-owned fields

- Status: accepted
- Date: 2026-09-13
- Supersedes: nothing. Extends ADR-0077 (the component hatch) and discharges its L-falsifier.

## Context

ADR-0077 opened a node type to an application and stopped at display. Its falsifier said so in as many words: *"M holds while an app-owned node is a DISPLAY node. It is L if an app-owned node must participate in form state, because a custom field needs a second contract end-to-end"* (`0077-the-view-trio-and-the-component-hatch.md:185`). It named five things that second contract owes: the `fieldDefault` and `ownsSubtreeState` registration story documented and tested at depth, a PHP-side field base carrying `name`, the ADR-0027 leaf contract, and the ADR-0073 rules-composition seam.

It filed the whole thing conditionally — *"if an app-owned node ever needs to participate in form state"* (`:142`). The eleventh election answered that condition YES on the live consumer's own source, which is what made this record electable rather than hypothetical.

### The demand evidence, re-derived by hand at the current consumer HEAD

the consumer's `resources/views/html/field/form/` holds 26 templates embedding **nine** distinct field-shaped custom elements. Measured at `consumer-commit`, read-only:

| Element | Names it posts | Shape |
| --- | --- | --- |
| `address-field` | seven bracketed parts (`AddressField.vue:103-111`, behind `v-if="hiddenFields"`, which `review-flow/task/fields/address.blade.php:19` turns on) | object-valued |
| `table-field` | one, value `JSON.stringify(getInput())` (`TableField.vue:70,154-156`) | leaf |
| `phone-field` | one (`PhoneField.vue:3`) | leaf |
| `inline-currency-field` | one (`InlineCurrencyField.vue:10`) | leaf |
| `file-upload-field-wrapper` | one, an opaque token (`FileUploadField.vue:29`) | leaf |
| `drop-down-list-field` | one, written by its blade (`drop-down-list.blade.php:24`) | leaf |
| `text-editor` | one, an HTML string (`ckeditor/CKEditor.vue:4-15`) | leaf |
| `localised-datepicker` | one; `hiddenFields` (default false, `:91-101`) would add two | leaf as used |
| `inline-field` | **zero** (`InlineField.vue:1-20`) | not a field |

**Two corrections to the election's own record, both on Oriel's side of the ledger.**

First, `inline-field` is not a field. It is a twenty-line scoped-slot state container that renders no input and owns no name; it exists to bridge a blade-authored hidden input to a nested Vue component in a classic multi-page app, a problem an SPA does not have. So the population is **eight**, not nine.

Second, **"Oriel has ported two" is false.** Mapped element by element against `src/Schema/Components/Fields/`: five are ported (`localised-datepicker` → the date family, `text-editor` → `RichEditor`, `phone-field` → `Phone`, `inline-currency-field` → `Currency`, `drop-down-list-field` → `Select`), one is partially ported (`file-upload-field-wrapper` — Oriel's `FileUpload` posts the same signed-token indirection but transports through one multipart POST to an app endpoint rather than a chunked signed direct-to-S3 upload), and **two are unported**: `table-field` and `address-field`. The election's undercount came from reading ADR-0076's cluster-B sizing (which was about field TYPES Oriel might add) as though it were an element-by-element port count; ADR-0076 shipped `Country`, `Currency` and `Phone` before the election ran.

**The number that decides this record: of the three unported-or-partial elements, two are leaves and one is object-valued. ZERO are item collections.** The strongest candidate for one is `table-field`, and it is not one: its grid posts a single JSON string under a single name.

### The hole this closes, verified five ways and re-verified here

`Field` is `abstract` and not final (`src/Schema/Components/Fields/Field.php:24`), so an application can extend it today. `Component::type()` is `abstract protected` (`src/Schema/Component.php:562`) and `toNodeGuarded()` emits its return with no validation at all (`:723`). The colon guard is `final` on the SIBLING branch only (`src/Schema/CustomComponent.php`, whose docblock says final *"so the guard cannot be bypassed"*). And the protocol makes the vendor namespace OPTIONAL (`protocol/oriel-protocol.schema.json:19-22`).

So an application field extending `Field` today could return `text-input` and replace the core one silently, and nothing anywhere would refuse it. Not a shipped defect, because nothing documented subclassing `Field` — but the hole is measurable, and documenting the practice without closing it would have shipped one.

The other half of the asymmetry is why the application has no choice about which branch to sit in. Every walk that makes a field a field gates on `instanceof Field` — **seventeen sites**, against two that gate on `Component`. A field on the `CustomComponent` branch would be guarded and invisible; a field on the `Field` branch is visible and unguarded.

### What was already discharged, and one claim that was not

`useOrielField()` is exported public API (`../oriel-vue3/src/index.ts:91`) and documented for an application (`docs/09-extending.md`). Both verified.

The third claim did not survive. The election's record cited `../oriel-vue3/tests/item-depth-defaults.test.ts:130-171` for *"useOrielField is depth-tested"*. That test mounts `RatingField = defineComponent({ setup: () => () => h("div") })` — a stub that never calls the composable. What it actually proves is that the registry's `fieldDefault` resolver is consulted at depth, which is real, is falsifier items 1 and 2, and is a different claim. The only behavioural test of `useOrielField` used a hand-rolled fake context, not a real `OrielForm`, and not at depth. That gap is closed here rather than recorded.

## Decisions

**D1 — the app-field BASE is `CustomField extends Field`, with the guards extracted to a shared trait.** Elected as recommended.

`CustomComponent`'s two refusals move to `Schema/Concerns/GuardsApplicationNode`: the mandatory vendor colon in the type, and the wire-value check on every prop. Both bases consume it. This is an extraction rather than a redesign — the rules, the messages and the reasoning are `CustomComponent`'s own, and the nineteen tests in `tests/ComponentHatchTest.php` are the regression net that says so, green throughout.

A subclass declares `nodeType()` and nothing else. `make(string $name)` is inherited and already refuses an empty name. `type()` is `final` on this branch for the reason it is final on the other: a subclass that could override it could opt out of the invariant.

The trait's `prop()` override covers more than it appears to. `propUnless()` and `propUnlessResolved()` both route through `prop()` (`Component.php:653-673`), so a field inheriting the Closure-aware setters gets the wire-value guard without declaring anything.

Two alternatives were put and refused. Guarding `Field` itself would be BREAKING for all 26 core fields, each of which declares `type()` and legitimately owns a bare name, and buys nothing an app-only base does not. Documenting "extend `Field`" ships the hole.

**Sub-question, defaulted per protocol v3: no one-off holder.** ADR-0077 ships `Custom` beside `CustomComponent` so a display type appearing once needs no class. There is no `CustomField` equivalent, deliberately: a field type that appears once still needs a registered Vue component, which is the expensive half, so the class is not the part worth avoiding. Recorded as a deliberate asymmetry.

**D2 — the rules seam and the savable set are INHERITED, and this record pins them rather than adding API.** Elected as recommended.

Measured rather than designed. `Form\Concerns\CanBeValidated::formFields()` (`:187-202`) collects `$component instanceof Field` and does not descend into it. `CanSaveWithoutNavigating::fieldNames()` (`:264-291`) gates the same way, with `declaredFieldNames()` returning every named field and `savableFieldNames()` dropping the disabled and the `dehydrated(false)`. An application field extending `Field` joins with zero new code, and each walk stops at it by the same line that stops at a core field.

**THERE ARE THREE WALKS RATHER THAN ONE, and this paragraph said "the walk" until the mutation check corrected it.** `getValidationRules()` does not go through `formFields()` at all: it calls `collectRules()` (`:344`), which gates on `instanceof Field` independently. Attributes and messages are a third walk, `collectAttributesAndMessages()` (`:460`), reached through `validationMeta()`. `formFields()` serves the untrusted-value and literal-default passes. The distinction is not academic — a mutant hiding an application field from `formFields()` left BOTH validation assertions green, because neither of them reads that walk, and only re-aiming at `collectRules()` and `collectAttributesAndMessages()` turned them red. Each of the three is now pinned by an assertion that a mutant at that specific site fails.

So the decision is what to do about a guarantee that already holds: pin it, so it cannot rot silently. `derivedShapeRules()` is already `protected` and is therefore already the extension point for a field deriving rules from its own props; it is named in the record rather than re-invented. The application's `FormRequest` still wins over the composition, unchanged from ADR-0073.

An explicit `contributesRules()` opt-in was refused: a second opt-in for something already automatic, and a divergence from v5.

**D3 — M-LEAF. The contract reaches the scalar leaf and the OBJECT-VALUED leaf. The item collection is filed.** Elected as recommended.

The question as filed was binary — leaf-first, or open `ownsSubtreeState` to applications. Measuring it found three shapes rather than two:

1. **Scalar leaf.** One name, one scalar.
2. **Object-valued leaf.** One name, a structured value. Already shipped and contract-complete: `KeyValue` is `default(array|Closure)` under one name, ADR-0027 settled array and object state up front, and errors arrive under both the parent key and its dotted children, aggregated by `errorsFor`/`errorKeysFor` (`../oriel-vue3/src/components/OrielForm.vue:736-763`). It is a leaf in `seedComponents()`.
3. **Item collection.** A variable-length indexed list. This is what `OwnsSubtreeState` means, and only `Repeater` and `Builder` are it.

**the consumer's address is shape 2, and the consumer's own server says so louder than its client does.** `Boundary/Fields/Components/Address.php:12-17` keys its rules as `['array', new AddressRule(...)]` on **one** name, and `AddressRule::validate()` receives the whole array and checks parts inside one rule (`:31-34`, seven `PART_CAPS` at `:13-22`, five `REQUIRED_PARTS` at `:24`). Seven bracketed inputs in the DOM, one field on the wire and one rule key on the server.

So the door D3 was framed around is not the one the demand knocks on. `OwnsSubtreeState`'s central member is `itemSchemaFor(string $index, mixed $row)`, which presupposes items; it is meaningless for a fixed seven-part address. Opening it would make three interface members public contract, would promote `ExpandsItemSchemas`'s `protected` clone-and-rename machinery to public API, and would make ADR-0067's identity-beside-index an application-facing contract — against zero measured consumer demand.

Filed, with the price stated, and with one part of it already done: `guardNoNestedSubtreeState()` asks the CAPABILITY rather than the class, so it would cover an application implementor for free the day the rest is built.

**D4 — the demo is the consumer's address, ported onto the profile page.** Elected as recommended.

`OrielProfilePage` is already the ADR-0027 compound-state page with live parent-and-child error paths, so the application field lands beside the core fields whose contract it is claiming to share. What is ported is the STATE SHAPE, not the vendor integration: the Google Places adapter is a lookup, and a second network seam in a demo about form binding would obscure it. Recorded as a boundary rather than an omission.

The `FormRequest` keys rules on **both** `address` and `address.postcode`, deliberately. One reports under the field's own key, the other under a dotted child key, and the field displays both through the same aggregation a core compound field uses. A demo carrying only one of the two would leave half the ADR-0027 D2 contract unproven.

## Filament v5, re-verified at v5.8.1 (`2a8d99a`) on a fresh clone

Re-confirmed as current stable for a third consecutive election, by tag listing rather than assumption.

v5's custom field is `extends Field` — concrete, with a `final __construct(string $name)`, and its one hard requirement is a `$view` (`support/src/Components/ViewComponent.php:93-104` throws a `LogicException` without one). `php artisan make:filament-form-field` scaffolds the class and the blade together, and that is the entire ceremony: **no registration, no namespace, and no collision guard of any kind.**

Validation is automatic because the schema walk gates on `instanceof Contracts\HasValidationRules`, which `Field` implements (`schemas/src/Concerns/CanBeValidated.php:26-30`). Dehydration is automatic because `$isSaved` defaults to `true` (`schemas/src/Components/Concerns/HasState.php:57`), with `dehydrated(false)`/`saved(false)` as the opt-outs.

**Rule 10 mapping.** The question is where v5 does the work and whether Oriel owns that seam. For membership in the validation and savable walks, both frameworks do the same thing at the same place: v5 gates on an interface every `Field` implements, Oriel gates on `instanceof Field`. Automatic for any subclass in both. Oriel owns the seam, and D2's "inherited, not added" is the parity answer rather than a shortcut.

**One deliberate divergence, and it is the doctrine's "parity is the floor" line.** v5's custom field carries no namespace and no collision guard, so registering a field named `text_input` in v5 is a live footgun. Oriel refuses it structurally. This is the same asymmetry ADR-0077 recorded for display nodes, applied to the branch that matters more: a colliding display node draws the wrong thing, a colliding field silently intercepts a value.

**Where v5 is genuinely ahead, recorded rather than smoothed.** v5's compound door IS open to applications: `HasChildComponents` sits on every `Component`, so `schema()` works on any `Field` subclass and `dehydrateState()` recurses into child schemas automatically — the same public path `Repeater` and `Builder` use. Oriel's equivalent is a three-member interface backed by private machinery, and D3 declines to open it on measured demand rather than on capability. That is a real gap, and it is what the filed item names.

## What shipped

**Core.** `Schema/Concerns/GuardsApplicationNode` (the extracted guards), `Schema/Components/Fields/CustomField` (the base), `fixtures/nodes/custom-field.json` with its parity builder, and the field half of `docs/09-extending.md`. `CustomComponent` keeps its behaviour byte for byte and loses its two guard bodies to the trait.

**Renderer.** No source change, which is the expected outcome and worth stating: the client half of this contract shipped with ADR-0077 and the registry already treats a host-registered field exactly as a core one. What shipped is the test that was claimed and missing — a host-registered namespaced field whose component actually calls `useOrielField()`, resolved through the registry, mounted inside a real `OrielForm`, nested inside a repeater item, asserted on read, write and error.

**Playground.** `App\Schema\AddressField extends CustomField`, `App\Rules\PostalAddress` (the whole-value rule, in the consumer's own shape), `PlaygroundAddressField.vue` calling `useOrielField()`, its registration as a registry ENTRY with a node-reading `fieldDefault`, and the field on the profile form with rules on both key shapes.

## Interplay

**The app field × the ADR-0073 composition.** Asserted in `tests/FieldAuthoringTest.php`: the field's own `getValidationRules()` assembles in v5's order, and those rules appear under the field's name in the form walk, reached through a `Section` so the walk's recursion is exercised rather than a direct child.

**The app field × the savable set.** `declaredFieldNames()` and `savableFieldNames()` both include it; `disabled()` removes it from the second and not the first, which is ADR-0068's own distinction.

**The app field × the repeater.** Asserted at depth in the renderer: an application field inside a repeater item reads from its absolute path, writes into the row rather than beside the array, and receives an item-keyed error. That last one only routes after a submit has taken the index snapshot (ADR-0067), which the test states rather than works around.

**The app field × the object-valued error contract.** The posted body carries one `address` key and no dotted siblings, asserted at the raw body rather than the DOM, because the two shapes render identically.

## Filed, not built

- **The item-collection shape for applications (L).** Opening `OwnsSubtreeState` — `subtreeSeed()`, `itemSchemaFor()`, `itemRules()` — plus the `ExpandsItemSchemas` machinery two of them lean on, plus ADR-0067's identity contract becoming application-facing. Zero of the live consumer's eight field-shaped elements need it. Revisit when one does, or when a second consumer asks.
- **`table-field` and the chunked upload transport.** The two genuinely unported consumer elements after this record. `table-field` is expressible as an object-valued or JSON-string leaf today and wants a sizing pass of its own; the upload gap is a transport question (chunked, signed, direct-to-storage) rather than a field-authoring one.
- **Whether `CustomField` should expose a `derivedShapeRules()` example.** It is already the `protected` hook and is named in this record, but no shipped application field uses it, so the docs teach `rules()` instead. If a consumer field wants prop-derived rules, the docs gain a worked example rather than the code gaining API.

## Amended by ADR-0145 (2026-10-19)

`CustomField::fillDefault()` keeps a structured value whole, so `Form::fill()` no longer drops an array.
