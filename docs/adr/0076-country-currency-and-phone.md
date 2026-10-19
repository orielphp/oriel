# ADR-0076: The country, currency and phone fields

Date: 2026-09-04
Status: accepted

The eighth election's bundle 2, and consumer-audit cluster B (`../consumer-trial.md:181`). Three leaf fields a consumer builds and Filament v5 has no word for. Three new parity rows, two new node types, one new rule-2 exception, and zero protocol bytes.

This is the cluster the election chose for being *invisible to every count in the parity document*: the inventory is v5's own table of contents, so a capability v5 lacks entirely has no row to be missing from. Two of these three would never have been proposed by reading Filament.

## The consumer, re-verified at the consumer's current HEAD

Read read-only at `consumer-commit` (branch `feature/feature-agent-bot`; `git status --porcelain` empty at start and end). The audit's sizes hold at S/S/M, and the leaf contract holds for all three: every one emits a single scalar.

**Two field families are live, not one, and they are not old-versus-new.** `lib/components/Fields/` serves the entry form and is mounted three ways (`Fields/index.js:32,33,44`; `modules/entry-form/Fields/Field.vue:104`; and directly from Blade at `views/html/field/form/phone.blade.php:16`). `lib/Form/fields/normal/` is a newer engine mounted only by four organisations controllers. It has Country and Phone and no Currency at all, and that is structural rather than an omission: `FieldType::organisationsFields()` (`FieldType.php:113`) omits Currency, so the only resource that engine serves can never carry one.

**One correction to how the cluster was framed.** The election records that "each the consumer consumer reaches for a third-party library", naming `intl-tel-input` and `vue-currency-input`. That is true of currency and phone and **false of country**, which reaches for nothing: both families render the in-house `SelectField` from `private-components` (`CountryField.vue:21`, `Form/fields/normal/Country.vue:27`), with no flags, no dial codes and no search. Its options are server config (`config/countries.php`, alpha-2 keys) translated by `CountryComposer` and injected on a window global. So the country field's rule-2 question was answered by the consumer itself before it was asked.

**What each field's value actually is.** Country emits a bare ISO 3166-1 alpha-2 code (`CountryField.vue:39`, `Form/fields/normal/Country.vue:49`), proven to be the code rather than a label because the static variant uses it as the key into a code-to-name map (`Form/fields/static/Country.vue:18`). Currency emits one JavaScript Number, with the ISO 4217 code held beside the field as configuration in a `fields.currency` column. Phone emits `+<dialcode><national>` and it is **not canonical E.164**: spaces survive into the emitted value and are stripped only for one of its two submission paths, so the same number reaches its server in two shapes.

**The consumer does not use the phone library's validation.** Its dominant family validates with its own `/^\+[0-9 ]+$/` and would get `null` from `intl-tel-input` anyway, because only the other family loads `build/js/utils`. The real validation is server-side, `phone:INTERNATIONAL` from `propaganistas/laravel-phone`. That is worth stating plainly because it decides D1: what the consumer needs from a phone library on the CLIENT is a dial-code picker.

## Filament v5, verified at v5.7.8 from a fresh clone

Current stable re-confirmed by tag listing rather than assumption; `filamentphp/filament` at `c75e0a9`.

**Country and currency have no counterpart at all, on the input side.** `packages/forms/src` contains zero files matching `country`, `isoCode`, `alpha2`, `currency` or `e164`, by a word-boundary case-insensitive sweep on method AND property names — the form the `selectGroupsOnly` near-miss taught — against a positive control that finds `Select.php` and `TextInput.php` in the same scope. The 33 form components contain nothing of the kind, and v5's own docs show a plain `Select::make('country')` the reader fills in.

**The currency asymmetry is the sharpest finding.** v5 RENDERS money in three places over one shared implementation (`TextColumn::money()`, `TextEntry::money()`, the summarizer, all through `Number::currency()` and ext-intl) and CAPTURES it nowhere. Its documented workaround is `->mask(RawJs::make('$money($input)'))->stripCharacters(',')->numeric()`, and v5's own documentation states that Alpine "will send the entire masked value to the server", with `stripCharacters()` an unlinked second call the author must remember. v5 can draw money and cannot take it.

**`tel()` is two things and nothing else.** `TextInput.php:199-205` sets `$isTel` and registers one regex; `getType()` then returns `'tel'` (`:252-263`) and the default pattern is `/^[+]*[(]{0,1}[0-9]{1,4}[)]{0,1}[-\s\.\/0-9]*$/` (`:273`), which accepts any run of digits and punctuation and validates no country, no length and no plausibility. There is no picker, no dial code and no phone metadata anywhere in the monorepo. The model-form generator's entire handling of a `phone` column is `$componentData['tel'] = []`.

**A consequence worth recording: v5 parity on phone was already reached before this record started.** `inputType('tel')` is in `TextInput::TYPES` and a regex is what `rules()` has been for since ADR-0073, so `TextInput::make('phone')->inputType('tel')->rules([...])` already says everything `tel()` says. What this record adds is the half v5 has no word for.

**A decay correction, filed rather than acted on.** The TextInput parity row refuses v5's `email()`/`numeric()`/`url()`/`tel()`/`password()` sugar under ADR-0005, on the stated ground that "each also registers a rule ... so an attribute-only method under v5's name would silently do less than the name promises." That reason has **narrowed** since ADR-0073 made a field a rules source its FormRequest composes: a `tel()` on Oriel's TextInput could now set the input type AND carry the regex, doing everything v5's does. The refusal is not reversed here, because reversing it is a separate decision about five methods rather than a rider on three fields, but its basis is no longer what the row says it is. Filed below.

## D1: the rule-2 verdict, per field

Three verdicts, each answering the same three questions in order — what capability does the consumer use, is there a native platform alternative, and if a library is unavoidable does it clear the ADR-0056/0057/0059 bar.

**Country: NATIVE, and the question barely arises.** The consumer uses no library. v5 has no component. What was missing was never a control; it was the 249-entry list nobody wants to type.

**Currency: SHIPS WITH AN EXCEPTION, elected against the recommendation.** The measurement said native was enough: `Intl.NumberFormat.formatToParts()` yields the symbol, its position and the per-currency fraction digits (JPY 0, USD 2, BHD 3) with no table, and `resolvedOptions()` gives the precision directly. `vue-currency-input`'s formatting engine *is* `Intl.NumberFormat`; what it uniquely adds is **caret arithmetic** while typing, which `Intl` cannot do. The recommendation was to format on blur and ship nothing. The maintainer elected the library, and it clears the bar comfortably: **5,370 bytes gzipped** (measured with `gzip -9` over each published bundle, against chart.js at 70,523 and EasyMDE at 106,698 by the same method), zero runtime dependencies, zero advisories attributable to it, and genuinely headless — its whole dist exports `{CurrencyDisplay, ValueScaling, useCurrencyInput}` with no `createElement`, no `innerHTML`, no `classList` and no CSS. Provenance is its one weak point: six contributors and a single npm maintainer, which is the precedent EasyMDE already set. **ADR-0059's "lightest of the three exceptions" now names the second lightest.**

**Phone: NATIVE, elected after an exception was first chosen and then withdrawn.** There is no native phone API anywhere: `Intl` has fourteen members and none is phone-related, the web platform has zero `PhoneNumber` APIs, PHP's ext-intl has 187 functions and none matches, and `input type="tel"` is a keyboard hint whose value MDN states "is not automatically validated to a particular format". So a library was genuinely the only way to per-country validity. Both candidates were weighed:

- `intl-tel-input` (what the consumer vendors) **fails the interlock gate**, not the weight gate: 25 `createEl()` calls, 20 `appendChild`, 306 `.iti` CSS rules and four flag sprites. It owns its markup, which is the hand-rolled lookalike ADR-0003 exists to refuse, and the consumer pays for it visibly in a 302-line stylesheet of which 258 lines are the library's own sprite table copied out verbatim.
- `libphonenumber-js` **clears the bar** — headless, zero dependencies, 45,496 bytes gzipped — and was initially elected, then withdrawn by the maintainer mid-session in favour of the native picker.

The native verdict rests on the consumer's own architecture rather than on a preference. What `libphonenumber-js` buys is per-country validity; ADR-0005 and ADR-0073 put validity in the FormRequest, and the consumer's dominant field agrees by construction — it ignores the library's validator and lets `propaganistas/laravel-phone` decide on the server. So the client's remaining need is a dial-code picker, and a dial code is a 242-row table, not a library.

**Net: one new exception, not two.** The rule-2 exception count goes three to four.

## D2: the value contract, per field

Each field's contract names the string its state holds, which is the string the submitted body carries, which is the rule the application's FormRequest owes. That is ADR-0066's shape, unchanged, and Oriel converts nothing on the way in.

| Field | Wire value | The FormRequest owes |
| --- | --- | --- |
| Country | uppercase ISO 3166-1 alpha-2 (`"NZ"`) | `Rule::in(Countries::codes())` |
| Currency | decimal string, major units (`"1234.50"`) | `numeric`, `decimal:0,2` |
| Phone | canonical E.164 (`"+64211234567"`) | a regex, or a server-side phone package |

**Currency is a string and not a number**, because an amount that round-trips through an IEEE-754 double is one that can change on the way, which is the verbatim-storage lineage's whole reason. **Major units and not minor**, because that is what the reader typed and what `money()` already formats; an application storing cents converts in its own write exactly as ADR-0066 hands `date_format` to the FormRequest.

**Verbatim survives where nothing changed.** The library speaks numbers, so a stored `"1234.50"` becomes `1234.5` inside it, and writing that back would edit a value the reader never touched. The adapter therefore writes the model only when the NUMERIC value actually moves. An untouched field submits exactly the string it was given.

**Phone is canonical where the consumer is not**, and that is deliberate. Punctuation a reader types is dropped as they type rather than at submit, so the field's value and the request's value are the same string at every moment.

**One asymmetry, forced by ADR-0066 and found by a test.** `Phone::default()` refuses a non-E.164 literal at construction, because a default is authored code. `Phone::fillDefault()` accepts anything, because it takes whatever a record column or a failed submit's old input holds — and refusing that turns a 422 redirect into a 500, which is exactly what it did until a validation test posted the reader-spaced form and got an exception instead of an error bag.

## D3: the authoring surface, per field

**Country carries no node of its own.** `Country::make()` is a factory returning a configured `Select`, so the wire says `type: "select"` and the renderer moves zero bytes. This is the first builder in the codebase to emit an existing node type, and it is elected because a country field's only distinctive part is its option list: the combobox, the filter, the placeholder and the chips under `multiple()` are all `Select` already. It is a factory rather than a subclass because `Select` is `final` and stays that way.

**The factory sets the options and nothing else**, and that bound was earned rather than chosen. An earlier draft also called `->searchable()`, on the fair argument that 249 options behind no filter is a usability defect. It had to come out: `propUnless()` omits a prop equal to its wire default instead of unsetting one already stored (`Component.php:653-656`), so a pre-set `searchable` would have made the author's own `->searchable(false)` a **silent no-op** on a lever they can see on the returned type. A default that cannot be turned off is worse than one the docs ask for.

**Currency and phone are new node types**, `currency` and `phone`, on the ColorPicker template: a builder, a fixture, an adapter, a registry entry with its `fieldDefault`, a barrel export, docs and a parity row. Neither moves a byte of the protocol schema, which enumerates no node types.

**Accessibility.** The phone field has TWO controls and the label can only name one, so the picker carries its own composed accessible name — the same divergence the ColorPicker's swatch and the DatePicker's trigger take. The selected dial code is announced with the number input through a visually hidden element, so a reader who never opens the picker still knows what the value begins with. The picker is the platform's own `<select>` on the ADR-0049 precedent, which also sidesteps the standing open-listbox axe wall: an open reka `Select` puts `aria-hidden` on the page behind it, and every browser test that opens one loses its scan.

## D4: demos, fixtures and the mutation seam

The demo is the contact form, `OrielFormPage::contactForm()`, which already carried a hand-rolled `budget` with `->prefix('$')->suffix('USD')` and a comment calling it "the affix pair a currency field is the archetype for". It is **left in place beside the real field** rather than replaced by it, because the contrast is the demo: one is a number input wearing a currency costume and the one under it knows what a currency is.

`ContactFormRequest` composes all three rules through ADR-0073's `ComposesSchemaValidation`, which is this record dogfooding the previous one.

**The mutation seam is the currency field's canonical value**, named in advance: a mutant that posts the formatted display string instead of `"1234.50"`. It is the right seam because it is precisely the defect v5 ships and documents, and because the field displays one string and submits another, so only an assertion on the POSTED body can see it.

## What this cost, and one defect the browser layer caught that nothing else could

`useCurrencyInput` is a composable rather than a class, so it must run synchronously inside `setup()` and cannot be reached through an `await import()` the way EasyMDE and Chart.js are. The control is therefore a separate component loaded with `defineAsyncComponent`, which moves the laziness up one level and keeps the same bound: measured, the library lands in its own 13.7 KB chunk with **zero** occurrences in the main application bundle.

**And handing the composable's own `inputRef` to the template did not work — silently.** The control rendered, the field accepted input, the value submitted correctly, and the library was simply never attached. No presence assertion, no axe scan and no unit test would have shown it. It was caught by typing letters into the field in a browser test and watching them survive, and fixed by assigning the real `<input>` in `onMounted`. The general shape is rule 9's: what the client DOES is not what the DOM shows.

**A second defect, measured rather than seen.** The phone picker's width was left to its content, and the vendored `NativeSelect` wrapper is `w-fit`, so the select sizes to its widest option — which across the full 242-country list is "South Georgia & South Sandwich Islands (+500)". At 390px that measured **350px of picker against 22px of number input, with the row overflowing** (380 scroll against 326 client). An explicit width makes the row's geometry independent of which countries an author curated: 176px and 142px, no overflow, at every label length. That is rule 3(c) — computed geometry, never presence.

## Filed, not built

- **The `tel()`/`email()`/`url()`/`password()`/`numeric()` sugar refusal needs re-deciding (S to decide, XS to build the first four).** Its stated basis — that an attribute-only method would "silently do less than the name promises" because v5's also register rules — narrowed when ADR-0073 made a field a rules source. Four of the five could now match v5 exactly; `numeric()` stays different because it also installs a state cast that changes the submitted value's PHP type, which is a dehydration hook Oriel refuses on other grounds. This is a decision about five methods, not a rider on three fields.
- **A shared country vocabulary between a country field and a phone field on the same page (S).** Both send their own list, so a form carrying both sends ~249 and ~242 rows that overlap almost entirely. The consumer solves this by injecting one map on a window global for the whole page; Oriel's node-scoped wire has no equivalent, and giving it one is a protocol question rather than a field question.
- **Per-country phone validity (M), if a consumer asks.** The shape is known: `libphonenumber-js` clears the rule-2 bar and would be a fifth exception. It is not built because validity is the FormRequest's under ADR-0005 and ADR-0073, and because the measured consumer does not use it client-side either.

## Consequences

- Three new parity rows, all `oriel-only`: the dashboard total goes 248 to 251 and `oriel-only` 20 to 23, with every other count unchanged. Both sides measured with `dev/ParityParser.php` rather than reasoned from the rows.
- The standing-rule-2 exception count goes three to four. `vue-currency-input` is bounded the way its three predecessors are: pinned, an OPTIONAL peer dependency, externalised and reached only through a dynamic import, with every wire semantic in the adapter, and a major bump is an ADR rather than a dependency update.
- A consumer who never installs it still gets a working currency field. The fallback is the same vendored `Input` bound to the decimal string, losing the grouping and the caret arithmetic and nothing else — the value contract is identical on both paths, which is what makes it a degradation rather than a second behaviour.
- `Countries` is a new public support class, and the first package-owned data table of its size. It is data rather than a derivation because neither platform can produce ISO 3166-1: `Intl.supportedValuesOf('region')` throws where six other keys return arrays, and PHP's ICU yields CLDR territories.
- `ext-intl` stays undeclared and unrequired, which is a deliberate non-change. Oriel already leans on it through `money()` — `Number::currency()` calls `ensureIntlExtensionIsInstalled()` and throws without it — but that dependency reaches only authors who format money, and making a country picker the thing that hard-fails an install would widen it for everybody. The labels degrade to English instead; the codes never touch the extension.
- `findFirstNodeNamed()` joins `findFirstNodeOfType()` in the playground's test helpers, because "the first select on the page" stopped being a unique description the moment a country field could sit above another select.

## Relationships

Builds on ADR-0003 (rule 2, and the interlock test `intl-tel-input` fails), ADR-0005 (the validation authority, unchanged), ADR-0027 (the leaf contract all three meet), ADR-0029 (`fill`, whose tolerance this record had to discover), ADR-0031 (the Select surface `Country::make()` returns), ADR-0049 (the ColorPicker platform-control precedent the phone picker follows, and the leaf-field template), ADR-0056/0057/0059 (the exception bar, and its four gates), ADR-0066 (the storage-format doctrine D2 is an instance of), and ADR-0073 (the composition all three demos' rules ride, and the reason the `tel()` refusal's basis has narrowed).

## Amended by ADR-0145 (2026-10-19)

`Country::make()` sets `searchable()` (the ground at :75 is gone, and `searchable(false)` unsets it), and the phone and currency shapes at :55 are now derived under composition.
