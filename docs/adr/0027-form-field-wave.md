# ADR-0027: Form field wave (DatePicker, Radio, CheckboxList, TagsInput, KeyValue)

Status: accepted

Date: 2026-07-18

## Context

ADR-0005 shipped the form node with three field types, ADR-0006 added the choice fields (select, toggle), and ADR-0017 widened a curated set of field props to accept closures. The Filament parity report still recorded five leaf form fields as missing: DatePicker, Radio, CheckboxList, TagsInput, and KeyValue. Each is a new Vue leaf plus a PHP builder, the "achievable" class the parity report names, as distinct from FileUpload (binary transport the JSON node protocol does not carry) and Repeater/Builder (a recursive, variable length node shape with index stable error mapping). This record adds the five leaves.

Three of the five carry compound state that the wire protocol and the renderer had not needed before: CheckboxList and TagsInput hold an array, KeyValue holds an object, and their validation errors arrive under both a parent key and dotted child keys. The state and error contract for compound fields is therefore settled once, up front, before any single field, because every array or object field depends on it. DatePicker and Radio stay scalar and reuse the existing seam.

The names and behaviour were verified live against Filament v5.1.1 (context7, `/filamentphp/filament/v5.1.1`) before electing anything. The decisions were taken at the protocol v3 checkpoint: Round 1 settled the cross cutting state (S1) and error (S2) contract, Round 2 settled the five fields (F1 to F5), and Round 3 settled the cross cutting delivery (i18n, fixtures, registry). This record captures the locked rounds.

## Decision

### D1: Compound field state contract (Round 1, S1)

Each field carries a default shape: DatePicker a date string in ISO `Y-m-d`, Radio a scalar (ADR-0006 value typing, string or int or float preserved as authored), CheckboxList an array of selected option values, TagsInput an array of strings, KeyValue an object (an associative map of string to string). The renderer's `FieldValue` type widens from `string | number | boolean` to also admit `string[]` and `Record<string, string>`, and each field type registers a `fieldDefault` resolver in the renderer registry (ADR-0011 moved those resolvers into the registry) that seeds the form state with the field's empty shape when the wire carries no `default`.

Canonical minimisation extends to compound defaults. An empty array or empty object `default` is never emitted (the renderer seeds the empty shape from the field type), the DatePicker date string is omitted when unset, and the Radio scalar default follows `Select::default` as a plain always stored prop. The wire therefore stays as small for a defaulted compound field as for a scalar one, and every new node fixture omits an empty container rather than carrying it. Reset returns each field to its default as a whole unit, which is Inertia's native `useForm` reset behaviour for an array or object value.

The FormRequest remains the sole validation authority (ADR-0005). Fields carry no validation rules on the wire. The `array`, `min`, `distinct`, `in`, and nested `settings.key` rules that a compound field needs are the application's job, declared in its FormRequest, exactly as `required` has always been a display hint rather than a wire rule.

### D2: Compound field error display (Round 1, S2)

Laravel emits both a parent key (`tags`, `settings`) when a rule targets the parent and dotted child keys (`tags.1`, `settings.apiKey`) when a wildcard or nested rule fails, and Inertia keeps them flat in `form.errors` with the dot path as the literal object key. The display contract is parent plus aggregated children under the one field: the renderer shows the field's own error, and it aggregates every `name.*` child error (a prefix match on the flat error map) under the same field. A distinct tag rejected by `tags.*` `distinct`, or a bad nested value rejected by `settings.apiKey`, therefore surfaces to the user rather than vanishing.

Per item inline highlighting, rendering each tag or row or child with its own error at its index, is deferred to a later record: it needs the index stable error routing that is the Repeater blocker class, and these v1 leaves do not otherwise need it. `live()` on a compound field validates the field on its natural commit event (a tag added or removed, a row changed) through the existing Precognition seam. Precognition scopes a validate-only request to the named key, so live validation covers the field's parent level rules (its array shape and item count) while its child level rules (per item constraints) apply on the full submit; this matches Laravel's precognition model and is recorded rather than worked around.

### D3: The options normaliser is extracted (Round 2, cross field)

ADR-0016 deferred unifying the options map normaliser until a third consumer appeared. Radio and CheckboxList are the second and third consumers of Select's type preserving normaliser, so the threshold is met and the normaliser is extracted into a shared `NormalizesOptions` concern under `Schema/Components/Fields/Concerns/`. Select is refactored onto it with its wire byte identical, and Radio and CheckboxList use it directly. The three shape dispatch (explicit value and label pairs, a scalar list, an associative map), the value typing that preserves string and int and float, and the explicit pairs escape hatch for numeric looking string keys all move intact. `SelectFilter` keeps its own wire frozen string cast normaliser, which diverges deliberately and stays separate.

### D4: DatePicker mirrors Filament's native flag (Round 2, F1)

`DatePicker::make(name)` gains `native(bool|Closure $condition = true)` defaulting to true, `minDate(string|Closure)`, `maxDate(string|Closure)`, and `displayFormat(string|Closure)`, matching the verified v5.1.1 surface. The wire value is always ISO `Y-m-d` regardless of rendering. The `native` flag is omitted from the wire at its true default and emitted as false when the calendar is elected. The renderer honours the flag exactly as Filament does: `native(true)` renders the browser's native `<input type="date">` (zero dependency, mobile native, keyboard typeable, browser localised, with `min` and `max` attributes from `minDate`/`maxDate`), and `native(false)` renders a vendored reka-ui Calendar inside the already vendored Popover.

`displayFormat()` applies to the calendar rendering only. The native input's display is browser owned and cannot be format controlled, a recorded divergence from Filament, and `displayFormat()` on a native DatePicker is inert. Timezone is out of scope: a date only value has no time of day or timezone component, so no timezone math is performed, and Filament's `timezone()` (documented only on DateTimePicker) has no v1 equivalent here. DateTimePicker and TimePicker are not in this wave.

### D5: Radio (Round 2, F2)

`Radio::make(name)` gains `options(array|Closure)` through the D3 shared normaliser, `descriptions(array|Closure)` (per option helper text keyed by option value), `inline(bool|Closure $condition = true)` (horizontal layout), and `boolean(string|Closure $trueLabel = 'Yes', string|Closure $falseLabel = 'No')` (the two option Yes/No sugar, with the localized defaults resolved through the translation pipeline). The wire value is a scalar, following the ADR-0006 value typing. `boolean()` emits the integer pair 1 and 0 rather than PHP booleans, because the vendored reka-ui `RadioGroup` accepts only string, number, and object option values, and Laravel's boolean rule accepts 1 and 0; the app pairs the field with a boolean rule. The renderer vendors the shadcn-vue `radio-group` primitive (reka-ui `RadioGroup`).

### D6: CheckboxList (Round 2, F3)

`CheckboxList::make(name)` gains `options(array|Closure)` through the D3 shared normaliser and `columns(int|Closure)` (a responsive grid of the options). The wire value is an array of selected option values. It is built on the already vendored `checkbox` primitive, so it vendors nothing new. `searchable()` and `bulkToggleable()` are deferred and recorded as designed not shipped: searchable needs an in widget filter box with its own chrome and i18n, and bulkToggleable needs a select all control with its own chrome, both beyond a v1 leaf. They are the CheckboxList upgrade path.

### D7: TagsInput (Round 2, F4)

`TagsInput::make(name)` gains `suggestions(array|Closure)` (autocomplete candidates). The shadcn-vue registry carries a `tags-input` item (reka-ui `TagsInput`), so it is vendored via the CLI per the rule 2 vendoring policy rather than hand rolled. The wire value is always an array of strings, the canonical shape. A tag is added on Enter and on a comma (comma also splits a pasted list), a per tag remove button carries a translatable aria interpolated with the tag label, and Backspace removes the last tag. Filament's `separator()`, which switches storage to a single delimited string, is deferred and recorded: it changes the wire type, and the array stays canonical for v1.

### D8: KeyValue (Round 2, F5)

`KeyValue::make(name)` gains `keyLabel(string|Closure)`, `valueLabel(string|Closure)`, `addActionLabel(string|Closure)`, and `reorderable(bool|Closure $condition = true)`, matching the verified v5.1.1 names. The wire value is an object, an associative map of string to string. There is no shadcn-vue or reka-ui key value or editable grid primitive, so the widget is hand rolled per the rule 2 no registry equivalent clause, composed from vendored inputs and following shadcn conventions. `reorderable()` reuses the already present sortablejs dependency (drag plus an accessible keyboard path mirroring ADR-0025 D5, so the axe gate stays green) and is off by default per Filament.

Duplicate keys are blocked client side. When a user enters a row whose key duplicates an existing row's key, the renderer blocks the commit and shows an inline message rather than letting the object silently take the last value. This was the maintainer's election over object last wins, chosen for immediate feedback; the builder and the wire stay neutral (an author provided default is a PHP associative array that cannot hold a duplicate key), so this is purely a renderer input rule. `editableKeys(false)`, `addable(false)`, and `deletable(false)` are deferred and recorded as the KeyValue upgrade path.

### D9: Internationalisation (Round 3, X1)

New chrome joins the ADR-0014 pipeline under the `oriel::forms` group. Author settable strings use the individual prop `??= chrome()` fallback that `Form::submitLabel` established, so they stay flat always present props: `key_value_add` (the add row button, behind `addActionLabel()`), `key_value_key` (the key column label, behind `keyLabel()`), and `key_value_value` (the value column label, behind `valueLabel()`). Pure renderer arias that need client side interpolation travel in the node's `translations` bag, as the ADR-0025 column manager chrome does, and are interpolated in the renderer with `:label` or `:key`: `tag_remove` ("Remove :label"), `key_value_remove` ("Remove row"), `key_value_reorder` ("Reorder row") with its drag and keyboard announcements, and `key_value_duplicate` ("Keys must be unique.") for the D8 block. The Radio `boolean()` Yes and No defaults resolve through the pipeline. Radio `descriptions()` and all option labels are author provided and carry no chrome. The vendored Calendar carries its own month navigation arias.

### D10: Fixtures and the playground demo (Round 3, X2)

Each field ships a node fixture (`fixtures/nodes/date-picker.json`, `radio.json`, `checkbox-list.json`, `tags-input.json`, `key-value.json`). A new page fixture `fixtures/pages/profile-form.json` exercises all five together, and the playground gains a second Oriel form page at `/oriel-profile` rather than extending the contact form. This keeps `fixtures/pages/contact-form.json` byte frozen (the additive posture), gives a clean all five showcase, and proves Page reuse by standing up a second form page on the ADR-0021 machinery. The profile form's FormRequest carries real array and nested rules (`tags` array with `tags.*` distinct, a `settings` array shape) so the D2 error paths are exercised against a real server, not a mock.

## Consequences

Five new field builders, the D3 extracted normaliser, the D9 chrome keys, the five node fixtures, and the profile form page fixture ship in the core this session with unit coverage, the fixtures byte checked, and the parity and coverage guards failing then passing as each builder lands. The renderer vendors two primitives (`calendar` and `tags-input`), hand rolls the KeyValue widget, widens `FieldValue` and the error aggregation, and adds five adapters plus their registry and barrel entries, with the compound state seeding and child key aggregation covered. The playground stands up the `/oriel-profile` page with a real array and nested FormRequest, feature tests asserting both a parent level and a child level error render path, and browser tests covering fill and submit, the aggregated child error, the tags and keyvalue keyboard models, the radio arrow navigation, server side date min and max, a live compound field, axe in both modes, and dark rendering.

One new runtime dependency is pulled: `@internationalized/date`, the reka-ui Calendar peer, added to the renderer's dependencies, externalised in the library build, and deduped in the playground. No other dependency is added; sortablejs and Popover were already present.

The parity report moves five rows from missing: DatePicker to full (native and calendar, min and max, native flag), Radio to full (options, descriptions, inline, boolean), CheckboxList to partial (searchable and bulkToggleable deferred), TagsInput to partial (the separator string storage deferred), and KeyValue to partial (editableKeys, addable, deletable deferred). The FileUpload, Repeater and Builder, and RichEditor rows keep their blocker annotations, which this wave does not touch.

No breaking change. Every addition is a new node type or a new prop, the Select refactor onto the extracted normaliser is wire byte identical, and the contact form fixture is untouched. The pre 1.0 additive default holds.

## Rejected

Emitting empty containers on the wire (the S1 alternative), rejected because it breaks canonical minimisation and bloats every fixture for a saving the renderer does not need, since it seeds the empty shape from the field type.

Parent only error display and full item level highlighting (the S2 alternatives), the first rejected because a distinct tag or bad nested value would never surface, the second deferred because index stable error routing is the Repeater blocker class these leaves do not need.

A native only or calendar only DatePicker, rejected in favour of mirroring Filament's `native()` flag exactly at the maintainer's direction, so both rendering paths ship.

A hand rolled TagsInput, rejected because the shadcn-vue registry carries `tags-input`, so rule 2 vendors it.

Object last wins for duplicate KeyValue keys, rejected in favour of the D8 client side block at the maintainer's direction.

Filament's TagsInput `separator()` string storage, CheckboxList `searchable()` and `bulkToggleable()`, and KeyValue `editableKeys()`, `addable()`, and `deletable()`, all deferred as recorded upgrade paths rather than shipped in v1.

## References

Filament v5.1.1 verified live (context7 `/filamentphp/filament/v5.1.1`): `DatePicker` (`native`, `format`, `displayFormat`, `minDate`, `maxDate`), `Radio` (`options`, `descriptions`, `inline`, `boolean`), `CheckboxList` (`options`, `columns`, `bulkToggleable`, `searchable`), `TagsInput` (`suggestions`, `separator`, `splitKeys`, `reorderable`), `KeyValue` (`keyLabel`, `valueLabel`, `addActionLabel`, `reorderable`, `addable`, `deletable`, `editableKeys`). shadcn-vue registry reality (`radio-group`, `calendar`, `tags-input` present; no `date-picker` or key value item). Laravel array and nested validation and Precognition dotted child validation, and Inertia v3 `useForm` flat dotted error keys. Builds on ADR-0002 (canonical minimisation), ADR-0005 (forms contract), ADR-0006 (choice field value typing), ADR-0013 (`Configurable`), ADR-0014 (node owned chrome), ADR-0016 (the normaliser extraction threshold and the protocol v3 checkpoint this ran under), ADR-0017 (serialization time closures on the standard props), and ADR-0025 (the accessible reorder pattern KeyValue reuses).

## Amendment (2026-07-18): field stabilization, KeyValue per-row duplicate scoping and DatePicker legibility

A stabilization pass fixed defects in the shipped DatePicker and KeyValue fields and hardened the renderer's reka-nova variant layer. It changes no wire shape and no fixture: the field builders and their canonical forms are untouched, and every fix landed red test first.

KeyValue duplicate scoping (D8). The D8 client side duplicate block was flipping the whole field invalid and surfacing the "keys must be unique" message at field level. It is now scoped to the offending row: only the duplicate key input carries the invalid treatment, described inline by the message through `aria-describedby`, while the field level error list and the group's invalid state are reserved for server errors. This is the client known duplicate case only. The server side per item error routing that S2 deferred (the index stable routing that is the Repeater blocker class) is unchanged and stays deferred; the two are deliberately distinct.

DatePicker polarity and dark legibility (D4). The `native()` polarity was verified correct in both directions (no call renders the native input, `native(false)` renders the calendar) and is now pinned by a test rather than prose alone. Two dark mode calendar defects were fixed. The calendar popover (role dialog) had no accessible name, because the trigger forced its own id over the one reka wired its `aria-labelledby` to; reka now owns the trigger id and the trigger is named through `aria-labelledby` against the field label, so the dialog resolves a name. The selected day fell dark on dark on hover in dark mode, since the vendored ghost cell's dark hover fill tied on specificity with the selected fill and won on source order; a scoped rule in `oriel.css` pins the selected day to the primary surface. The calendar is vendored byte identical, so that fix lives in the theming layer per ADR-0010's host owns contrast pattern.

Variant layer drift. The reka-nova variant layer in `oriel.css` was missing the `data-inset` and `data-placeholder` shorthand variants the vendored dropdown menu and select sources use, so those classes silently no-opped in a host that defines none of its own (the playground defines only `dark`). Both are harvested, and a drift guard test now fails when a vendored source starts using a shorthand data-* variant the layer has not defined.

TagsInput suggestion commit (D7). The `suggestions()` list was a native `datalist`, which fills the input on select rather than committing a tag and cannot be driven by the browser test harness. It is replaced with a quick-add row of suggestion chips beneath the field: clicking a chip (or focusing it and pressing enter) commits the tag directly, so no delimiter is typed, then clears the input and returns focus to it. The commit fires on the chip's pointerdown with its default prevented, so the input never blurs ahead of the click (the pointerdown-vs-blur ordering). A focus-gated absolute dropdown was tried first and rejected: its appear-on-focus overlay destabilised the input for the test harness's actionability checks, so the always-present in-flow chip row is the shipped affordance. Arrow-key roving across the suggestions (the full combobox pattern, which would vendor reka's Combobox) is recorded as a follow-up; the chips are reachable by tab and enter today.

## Amendment (2026-07-19): date picker caption navigation and native picker theming

This session extends the DatePicker with two additive changes and refines the tags follow-up. Both date changes were elected at a protocol v3 checkpoint.

Caption navigation. `captionLayout(month-and-year|month-only|year-only)` opts the vendored calendar's caption into month and year dropdown selectors, so a far-off date such as a 1990 birthday is reachable in three interactions (open, pick a year, pick a day) rather than many prev and next presses. It maps to the vendored calendar's existing `layout` prop, which was dormant because the adapter never passed it and no builder setter reached it. The maintainer elected a configurable builder setter over an always-on default, so the caption stays the plain heading until `captionLayout()` is called, which keeps existing non-native usage unchanged. It is inert on the native input, which owns its own picker. The vendored calendar's month and year selects shipped without an accessible name (a text-transparent select under a visible overlay), which trips axe's critical select-name rule the moment the dropdowns render, so a comment-marked vendored edit adds an `aria-label` to each, since the vendoring seam offers no other channel to name them. Those labels are static English for now, a recorded limitation, since the vendored calendar has no wire-driven label channel.

Native picker theming. The native `<input type="date">` now carries `scheme-light dark:scheme-dark`, a component-scoped CSS `color-scheme` so the operating system paints the input's own popup calendar and glyph to match the app theme with zero host CSS. `color-scheme` is scoped to the element it is set on, so this themes the native picker without touching anything else. The tokens are Tailwind v4 static utilities, so the literal class survives the dist scan the host Tailwind pipeline reads.

Tags suggestion follow-up, refined and deferred again. The arrow-roving combobox follow-up above was scoped this session and deferred once more. The reka Combobox and TagsInput composition is documented and viable (`ComboboxInput` as-child over `TagsInputInput`, a shared model, `ignore-filter` plus `useFilter`), which removes the earlier doubt about whether the pattern exists. Two design forks surfaced that a future checkpoint should resolve before building. The documented composition is suggestion-only (Enter is prevented), so preserving the current free-text entry needs custom conditional-Enter glue that changes the widget's behaviour. And the shadcn combobox wrappers are built for a standalone combobox (`ComboboxInput` wraps an `InputGroup`) and do not fit the tags composition, so the fitting path is raw reka primitives styled inline. The in-flow chip row ships unchanged until then.
