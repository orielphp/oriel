# ADR-0060: Field tuner breadth

Status: accepted (2026-08-11)

## Context

The depth election's bundle 7, and the one it described as having "the best rows-per-session ratio in the remainder": about seven `partial` rows in `Forms: fields`, each a tuner on a leaf field that already ships. The election's premise was that they all sit on the seam ADR-0049 ran, so a tuner lands once in a shared concern and every carrying surface acquires it together.

Filament was re-verified live at **v5.7.6** (`e220b31a3eb29e6e2ce2f19d86e94be10bdc5703`), confirmed current stable through the releases API. That is the same commit ADR-0058 and ADR-0059 cite, so nothing decayed since; every claim below was still re-read from source rather than inherited, and three of them came out differently from the record that motivated them.

## The cluster, reconciled

The seven rows this session read as bundle 7 are exactly the seven the election named: TextInput, Textarea, Checkbox, Toggle, CheckboxList, TagsInput, KeyValue. **This is the first bundle in the sequence whose scope reconciled with no correction at all**, which is worth recording precisely because the previous three did not.

Five differences between the rows and the election's phrasing are worth naming, and two of them changed what got built:

1. **`inline()` is an opt-OUT, not an opt-in.** v5 declares `protected bool | Closure $isInline = true` (`CanBeInline.php:9`) and neither Checkbox nor Toggle overrides it, so label-beside-control is already both frameworks' default — Oriel's checkbox adapter has rendered `orientation="horizontal"` since ADR-0006. What was missing was `inline(false)`.
2. **Toggle's icons and colours are not a field tuner.** They are shared with `ToggleColumn` in v5 and in Oriel. See D2.
3. **The Checkbox row names `accepted()`**, which the election does not. It is a bare Laravel validation rule, so it is an ADR-0005 refusal rather than a gap.
4. **KeyValue has a fourth lock**, `editableValues()`, which neither the row nor the election names. Shipped anyway: it is the exact sibling of `editableKeys()` on the same v5 trait.
5. **The TagsInput row named two v5 methods where the class carries six.** `splitKeys()`, `tagPrefix()`/`tagSuffix()`, `color()` and v5's tag `reorderable()` were invisible to the inventory. They are now recorded as unbuilt, which is why that row alone stays `partial`.

## Checkpoint verdicts

Two rounds, protocol v3. Every decision was elected as recommended.

### D1a — the mask

**Elected: (c), the HTML subset ships and the mask proper is refused with the seam named.**

The research came back with the mask reported INERT — no `@alpinejs/mask` dependency, no mask plugin registered, no occurrence in any built bundle — and **that finding was refuted on re-verification**, which is the standing rule about negative claims earning its keep in a single session. The refutation is that Filament does not ship the runtime because it does not have to: Livewire's own Alpine bundle registers `directive("mask")`, verified against `anchor`, `collapse`, `intersect`, `navigate`, `resize`, `sort` and `trap` in the same file. The first two positive controls tried were themselves broken (the `dist/` tree in a source checkout is not the built runtime), which is what a positive control is for.

So the mask is live, and it lives exactly where rule 10 says to look: a JS behaviour layer that Filament writes an attribute for (`TextInput.php:370`) and someone else executes. Oriel has no such layer.

**What decided it was not the seam but the value.** v5's own documentation states the consequence: "Alpine.js will send the entire masked value to the server, so you may need to strip certain characters from the state before validating" (`packages/forms/docs/02-text-input.md:306`). `mask()` and `stripCharacters()` are unlinked — nothing inside `mask()` reaches the other — so a masked field submits its DISPLAY string and the author is expected to remember a second, separate call to clean it. Porting that means importing a value contract this project would then have to defend on every field that used it.

Option (a), a bounded mask vocabulary Oriel implements, was refused on the same ground plus a second: v5's dynamic half is `RawJs`, and executable source on a JSON wire is the script-injection channel ADR-0059 already refused for `Chart::options()`.

What ships instead is the part of that row that was never a behaviour layer: `maxLength()`, `minLength()`, `inputMode()`, `step()` and `inputType()`. Each is a plain HTML attribute the browser already honours, and none changes the submitted value's shape.

### D1b — `separator()`

**Elected: (b), refused, and the array stays canonical.**

ADR-0027 D7 deferred this. It is now refused, with a reason rather than a deferral. In v5 the join and split are pure PHP — `implode()` in `dehydrateStateUsing` (`TagsInput.php:67-73`), explode in `hydrateTags()` (`:80-92`), with the Alpine layer only ever seeing an array — but they happen inside Livewire's dehydration cycle. **Oriel has no dehydration step at all**: `OrielForm` posts `form.data` verbatim, so the array the field holds is exactly what the controller receives.

Shipping `separator()` would therefore mean inventing a client-side transformation layer for one option, and every future field-level transform would then ride it. The application's own FormRequest is one `implode()` away, and the docs say so.

This is the same shape as D1a: the tuner is cheap in v5 because v5 owns a stage Oriel does not have.

### D2 — the shared placement

**Elected: follow v5's own trait boundaries exactly.**

The election calls this bundle "field tuner breadth", and two of its seven rows are not field tuners:

- **`HasToggleAppearance`** serves `Toggle` AND `ToggleColumn`. v5 splits it across `HasToggleIcons` and `HasToggleColors` and uses both on both classes; `ToggleColumn.php:45-47` reads `getOffIcon()`/`getOnIcon()` exactly as `Toggle.php:44-46` does. Oriel ships both surfaces, so filing it under the form field alone would have been the per-surface fork ADR-0049 exists to prevent. The two v5 traits are one concern here, because they have identical consumers and are always configured together; ADR-0016's grouping rule follows the capability, not the upstream file count.
- **`HasAffixes`** is wider still: six v5 declarations spanning `TextInput`, `TagsInput`, `Select`, `DateTimePicker` (and so `DatePicker` and `TimePicker`), `ColorPicker`, and `TextEntry` — an infolist entry rather than a field. It is filed in the parity document as a TextInput tuner, which is a third of the truth. It lives under `Schema/Concerns/` rather than the fields' own concern directory precisely because one consumer is not a field.

`CanBeLengthConstrained` cost nothing to place correctly: v5 uses it on `TextInput`, `Textarea`, `MarkdownEditor` and `RichEditor`, and all four Oriel equivalents already extend `TextField`, so the concern lands once on the base and the consumer set matches without anyone enumerating it.

Two concerns emit through a props method (`toggleAppearanceProps()`, `affixProps()`) rather than the `prop()` helper, because their consumers assemble differently: a Component resolves a props bag while a Column hand-builds its array in `toArray()`. That is the shape `displayPresentationProps()` already uses, and it is what lets one concern serve both without either surface knowing about the other.

**The enforcement is reflective**, following `TextColumnEntryParityTest`: the tests derive each shared API from the concern and assert every consumer exposes all of it, so a tuner added to one surface fails without anyone remembering to extend a fixture. Each reach assertion ships beside a **negative control** — the affix surface must be absent from the textarea and the boolean fields — because a concern simply dumped on the base class would satisfy the reach test and nothing else.

### D3 — the reactive interplay

**Elected: serialization-time closures only; no tuner contributes to the reactive marker.**

Every tuner accepts a Closure, resolved at serialization through the ADR-0017 path exactly as `Stat`'s closures are (ADR-0059 D5). None is handed form state, so adding `prefixIcon()` to a field can never make a static form start advertising the ADR-0048 re-evaluation endpoint.

Two of the four concerns get this structurally rather than by discipline: `HasAffixes` and `HasToggleAppearance` store their closures in their own properties rather than in `$this->props`, and `Component::needsReactivity()` scans `$this->props`, so they are invisible to the marker by construction.

**The test that pins this failed on its own positive control first**, and the failure is the useful part. `Form::needsReactivity()` asks only about the form's OWN props; the form-level entry point is `needsReactiveEvaluation()`. Asserting `false` against the wrong method would have passed vacuously and pinned nothing, which is precisely what the positive control exists to catch.

### D4 — the rule-10 table, and the ADR-0056 correction

**Elected: length ships as HTML attributes, and ADR-0056 is corrected in a dated amendment.**

ADR-0056 refused the length family on `MarkdownEditor`, citing ADR-0005: "no Oriel field carries validation rules on the wire". The premise is right and the conclusion read it too widely. `DatePicker::minDate()`/`maxDate()` have shipped since ADR-0027 D4 as precisely this shape — an author-set bound that becomes an HTML `min`/`max` attribute while the FormRequest stays the authority — so the rule being cited already had an exception in the codebase before the refusal was written.

**This is the fourth time a claim about Oriel's own code, taken from a record's summary rather than from the code, has been found false**, after the bundle 2, 5 and 6 sizings. Unlike those three it is not a sizing error, which makes it the more useful instance: the pattern is not "the roadmap mis-estimates", it is "a record's prose outlives the code it describes".

v5's `length($n)` **is** refused, and consistently: it registers `size:`/`digits:` and writes no attribute at all, so it is a validation rule wearing a tuner's name and there is nothing of it this wire can carry.

### D4b — `autosize()` turned out to be a behaviour RESHAPE, found during execution

**Not a checkpoint decision, because it was not visible until the adapter was written.** The vendored shadcn-vue `ui/textarea/Textarea.vue` carries `field-sizing-content` in its own base class string, and has since the day it was vendored. So **every Oriel textarea has been autosizing all along**, inherited from a vendored default nobody chose, while `rows()` read like a fixed height and the docs implied one.

That makes `autosize()` an opt-in over a default that has to be actively restored rather than simply left alone: the untuned adapter now pins `field-sizing-fixed`, and every existing textarea in the workspace stops growing.

It is shipped that way rather than the other way round, on ADR-0049 D8(b)'s precedent. v5's `Textarea` does not autosize unless asked, so the inherited always-on behaviour was **neither of v5's two states**, and there was no "keep Oriel's default" option that was also a defensible design. Aligning to v5 makes the setter mean what its name says in both frameworks.

**This is the FIFTH claim about Oriel's own code to fail on inspection**, and the second in this record after the ADR-0056 correction. The others were bundle sizings read off summaries; these two were behaviours read off a component's own surface without reading the vendored base underneath it. `tailwind-merge` registers `field-sizing` as one conflict group, so `cn()` evicts the vendored default rather than stacking against it, which is why the restore works at all.

**MIGRATION NOTE, for the 1.0 breaking sweep (added 2026-08-12, ADR-0061 Part 0c).** This record described the reshape and its reasoning but never wrote down what a consumer has to DO about it, which is the line a breaking-changes sweep collects. Stated here so the sweep reads it from the record rather than re-deriving it from the prose above: **a textarea that relied on the inherited always-growing behaviour keeps the height `rows()` gives it from ADR-0060 onward, and restoring growth is one call, `->autosize()`.** Nothing warns, because nothing can: the old behaviour was a vendored class string rather than a declared state, so there is no deprecated setter to fire on and no serialized prop whose absence means "was relying on this". The user-facing half already shipped with the feature (`docs/05-forms/03-textarea.md`), so this note adds the sweep's own entry, not new guidance.

Measured rather than inherited, 2026-08-12: the workspace holds **three** textareas (`OrielFormPage.php:71`, `ProjectResource.php:536`, `ProjectResource.php:545`), of which **one** opted back in, so **two** changed behaviour under the reshape. The session brief carrying this item forward said "one consumer today", which is the count of `autosize()` CALL SITES rather than the count of affected fields; the affected count is the one a migration note needs.

### D5 — demos and fixtures

**Elected: extend the two existing pages; six fixtures pre-flagged by name.**

Every cluster field already had a demo home across the contact form and the profile form, so no new route was needed. Six additive fixtures: `text-input-affixes`, `textarea-autosize`, `checkbox-inline`, `toggle-icons`, `checkbox-list-searchable`, `key-value-locked`. `contact-form.json` and `profile-form.json` stay byte-frozen, per ADR-0027 D10's additive posture.

### D6 — the mutation seam

**Elected: `bulkToggleable()` scoped to the filtered subset, asserted at the submitted value.**

With masks and `separator()` both refused, the most behaviour-bearing tuner left is CheckboxList's select-all, and it is behaviour-bearing in exactly rule 9's shape. v5's `toggleAllCheckboxes()` iterates `visibleCheckboxListOptions`, not every option, and skips a disabled box. So select-all under an active search selects exactly what the reader can see, and leaves an already-selected option that the filter has hidden alone.

An implementation that took every option instead looks identical until someone searches first, and then submits values the reader never saw. Presence assertions, axe, and a "the checkbox is checked" assertion all pass on it. The submitted array does not.

## Where Oriel goes past v5

- **A locked KeyValue key is `readonly`, not `disabled`.** v5 disables it, which removes it from the tab order, so a keyboard reader traversing a locked map would skip every key and hear a column of values with nothing naming them. `readonly` refuses the edit just as firmly and keeps the key focusable and announced.
- **The toggle colour vocabulary is bounded.** v5 hands any string to `ColorManager::getComponentClasses()`, which emits a bare `fi-color-<name>` and no custom properties at all when the name is unregistered (`ColorManager.php:131-136`), so an unregistered colour is a silent visual no-op. Here an unknown name warns in development and falls back.
- **Both CheckboxList affordances are refused at construction on a list with no options.** v5 draws a search box that filters nothing and a select-all that selects nothing.
- **Autosize needs no JavaScript.** v5 uses a `ResizeObserver` plus `scrollHeight` arithmetic; the CSS `field-sizing` property does the same job with no observer and no layout read, and degrades to the `rows()` height rather than to something broken.

## Inert or broken v5 controls, not reproduced

Three, each verified with a positive control. The streak stood at twenty-five after ADR-0059 reported the widgets package clean.

1. **`Toggle::hasOnIcon()` / `hasOffIcon()`** (`HasToggleIcons.php:39-47`). A repository-wide search finds no consumer for either — their own declarations are the only hits — while `getOnIcon()` has four call sites across the field and the column.
2. **`Textarea::cols()`.** v5 writes a real `cols` attribute (`Textarea.php:92`), and its own shipped stylesheet applies `w-full` to every textarea inside `.fi-fo-textarea` unconditionally (`textarea.css:5`), so the attribute can never affect the rendered width. This is the subtler category: the attribute reaches the DOM, and its declared purpose is what is dead.
3. **Five `CanBeSearchable` members `CheckboxList` inherits and never reads**: `getNoOptionsMessage`, `getSearchingMessage`, `shouldSearchLabels`, `shouldSearchValues`, `getSearchableOptionFields` — against the consumed `getSearchPrompt()` (`CheckboxList.php:531`) and `getNoSearchResultsMessage()` (`:635`) as positive controls. Same shape as ADR-0049 D7's finding that v5's `DatePicker` carries five dead time methods.

## Consequences

- The dashboard moves from 123 full / 31 partial to **129 full / 25 partial** over an unchanged 194 rows: no row was added, so the movement is a pure status shift. Six of the seven cluster rows reach `full`.
- `Forms: fields` stops being the domain dominated by `partial`, which is what the closing summary had named as the first thing standing between here and 1.0.
- Four new shared concerns exist, two of which cross the field boundary. The reflective tests that guard them cover tuners nobody has written yet, which is the durable output rather than any individual tuner.
- **`TagsInput` alone stays `partial`**, and its row now names four v5 methods the inventory had never recorded, so the residue is visible rather than implied.

## Rejected

- **`mask()` and `RawJs` dynamic masks** (D1a), with the seam named.
- **`separator()`** (D1b), reversing ADR-0027 D7's deferral into a refusal with a reason.
- **v5's `length()`**, `accepted()`, `declined()`, and the `email()`/`numeric()`/`url()`/`tel()`/`password()` sugar: every one is a validation rule under ADR-0005, and `numeric()` also changes the submitted value's PHP type.
- **`Textarea::cols()`**, inert in v5's own theme.
- **`inlinePrefix()`/`inlineSuffix()`**: they choose between two of v5's own CSS compositions, and Oriel draws one, so the setter would be a flag with one live state. Reaching v5's inline rendering would mean vendoring shadcn-vue's `input-group` and threading it through eight surfaces, which is its own decision rather than a rider on this one.
- **`prefixAction()`/`suffixAction()`**: a real button in the affix slot is an Action, with its own dispatch, authorization and modal surface, which Oriel already models as an Action node rather than as chrome on a field.

## References

Filament v5.7.6, verified from source on 2026-08-11:

- `packages/forms/src/Components/Concerns/HasAffixes.php`, and the six classes that use it.
- `packages/forms/src/Components/Concerns/CanBeInline.php:9` (`$isInline = true`).
- `packages/forms/src/Components/Concerns/HasToggleIcons.php:29-47`, `HasToggleColors.php`, `Toggle.php:43-46`, `tables/src/Columns/ToggleColumn.php:45-47`.
- `packages/forms/src/Components/TextInput.php:370` (`x-mask`), `packages/forms/docs/02-text-input.md:306` (the submitted value).
- `packages/forms/src/Components/TagsInput.php:67-92`, `:124` (`separator()` defaulting to `,`).
- `packages/forms/src/Components/Concerns/CanBeSearchable.php:89,94`; `CheckboxList.php:531,635`; `resources/js/components/checkbox-list.js` (`toggleAllCheckboxes`, `updateVisibleCheckboxListOptions`).
- `packages/forms/src/Components/Textarea.php:92`, `packages/forms/resources/css/components/textarea.css:5`.
- `packages/support/src/Colors/ColorManager.php:104-136`.
- Livewire's bundled Alpine (`vendor/livewire/livewire/dist/livewire.min.js`), which registers `directive("mask")`.

Builds on ADR-0002 (canonical minimisation), ADR-0005 (the FormRequest as validation authority), ADR-0016 (concern grouping), ADR-0017 (serialization-time closures), ADR-0024 (the curated icon registry), ADR-0027 (the field contract, and the D6/D7/D8 deferrals this closes or converts), ADR-0048 (the reactive marker), ADR-0049 (the shared-concern seam and its reflective enforcement), and ADR-0056 (corrected here).

## Amended by ADR-0145 (2026-10-19)

`accepted()` and `declined()` ship on Checkbox and Toggle as v5's `rule('accepted', $condition)`, so the refusal at :19 no longer stands.

## Amendment (2026-11-29): a field's own action, re-examined, built

The maintainer sent the refusals back for re-examination: ADR-0060 refused `prefixAction()`/`suffixAction()` because "a real button in the affix slot is an Action, with its own dispatch, authorization and modal surface, which Oriel already models as an Action node rather than as chrome on a field", and ADR-0081 refused `hintActions()` because "the `after-label` slot already takes an Action node". v5 at 5.9.0: `forms/src/Components/Concerns/HasAffixes.php` (`prefixAction()`, `prefixActions()`, `suffixAction()`, `suffixActions()`), `forms/src/Components/Concerns/HasHint.php` (`hintAction()`, `hintActions()`, pushed into `afterLabel()` by `setUpHint()`), `support/resources/views/components/input/wrapper.blade.php` (prefix actions first, suffix actions last), `actions/src/Action.php` injecting `component`/`schemaComponent` as the field and `state`/`schemaComponentState` as its state, and `schemas/src/Components/Utilities/Set.php`, which writes any component by its path `withHidden: true` and never asks whether it is disabled. Both grounds were true of what Oriel could draw, not of what an author could do: an affix had no place for a node, and an after-label Action could not write the form. ADR-0159 has since made a state writing closure run on the form's reactive pass, so the remaining gap is the place and the injection. Verdict: BUILT.

`HasAffixes::prefixAction()`, `prefixActions()`, `suffixAction()`, `suffixActions()` put Action nodes in the field's `prefix-actions` and `suffix-actions` slots, drawn by the renderer's `OrielAffixes` outermost on each side, on every surface the concern serves. `HasHint::hintAction()`, `hintActions()` add to the `after-label` slot (a `Hidden` field refuses them, as it refuses the hint). `Form::callStateWriter()` hands an action found in a field's slot the field as `component` and `schemaComponent` and its posted state as `state` and `schemaComponentState`. A disabled or hidden target is written, as v5's `Set` writes it; the action of a hidden field runs nothing, as any hidden action. Divergences: the methods take an `Action`, not v5's `Closure` returning one; `$isInline` stays refused (ADR-0060).

Tests: core `tests/FieldAffixActionsTest.php` (the slots and keys, a suffix action copying its field's `$state`, a prefix action through `$get`, a hint action through `$component`, a disabled and a hidden target written, a hidden field's action not run, the Hidden refusal); renderer `tests/state-writing-actions.test.ts` (the row order and the three clicks' reactive bodies). Owed browser proof: the written value drawn in the target field after a real click, and an axe scan of a field with affix actions in light and dark.

## Amendment (2026-11-30): an affix or hint action given as a closure

v5 types `prefixAction()`, `suffixAction()` and `hintAction()` as `Action | Closure` and their plural forms as `array<Action | Closure>` (`forms/src/Components/Concerns/HasAffixes.php:69-110`, `HasHint.php:127-145`), evaluating each closure with the field's injections when the actions are read (`cachePrefixActions()` at `:180-195` wraps the result with `Arr::wrap()`, so a closure may return a list; `getHintActions()` at `:183-189` drops a null). Oriel now takes the same: `Component::appendSlotEntries()` keeps a slot's entries, actions and closures in declared order, and resolves the closures once with the component's evaluation bag when the slot is first read (serialization, an action walk, the reactive pass's state writer walk), a list flattened and a null left out; anything else is refused by name. A closure asking for `$get` or `$set` makes its form reactive, as any state reading closure does. A walk that runs before the form's state is known leaves such a closure for a later read, and a new reactive context resolves the slot again, so each repeater item resolves with its own state; an action resolved after the form pushed its context receives the field's. Tests: `tests/FieldAffixActionsTest.php` (a closure reading `$get`, a list with a null, an action and a closure in order, a hint closure returning two actions, per repeater item state, a closure-made action run on the reactive pass, a non-action refused).

**Amendment (2026-11-30): a slot closure resolves once.** The verifier found that the reset in `Component::applyReactiveContext()` (a new reactive context emptying every resolved slot, so it resolves again) had no test that turned red without it: a repeater item is a clone made before its slot resolves, and a walk before the form's state is known already leaves a state reading closure for later. With the page form's component actions now routed (ADR-0170 amendment of 2026-11-30) the reset was harmful: the call walk resolved an affix closure, gave the action it returned the page's call url, and the form's own context then resolved the closure again into a new action without one. The reset is removed, so a slot closure resolves once per component, and the call walk lends a page form's record and operation before it walks the form, so the one resolution sees them. Tests: `tests/FieldAffixActionsTest.php` stays green without the reset; `tests/ActionCallFormTest.php` (a suffix closure returning an action only once the form's record is known, drawn with its call url and run) was red before the change, with the reset in place.

## Amendment (2026-11-30): affixes inside the border, hint actions as links, an empty swatch

The round 15 visual review found three accidental differences from v5, none recorded as chosen, now aligned in the renderer. BREAKING for a host that styled the old drawing. (1) v5's non-inline affix composition puts the border on the input wrapper and the prefix and suffix, their actions included, inside it, each divided from the input by a rule (`support/resources/css/components/input/wrapper.css`, `.fi-input-wrp-prefix:not(.fi-inline)` with `border-e`); Oriel drew the affixes beside a bordered input. `OrielAffixes` now draws the box and strips the vendored Input's own border wherever that Input is the control (text, date, time, date time and colour fields). The select and tags input keep their own bordered anchor, so their affixes still sit beside it, a gap left open. (2) v5's `Field::configureChildSchema()` gives an action in any of the field wrapper's positions, a hint action among them, `defaultSize(Size::Small)` and `defaultView(Action::LINK_VIEW)` (`forms/src/Components/Field.php:246-262`); Oriel drew it as a solid button. The field frame now defaults such an action to a small link and an action group to small, and an explicit `button()`, `iconButton()` or `size()` still wins. (3) v5 draws an empty colour preview as a clear ring (`.fi-fo-color-picker-preview.fi-empty`); Oriel's native swatch painted black. The swatch is now marked `data-empty` and its well paints clear. Tests: renderer `tests/field-chrome-review.test.ts`, red on the previous drawing. The paint of all three is owed to the playground browser suite.

## Amendment (2026-11-30): the select and tags input inside the border too

The gap the previous amendment left open is closed, as v5 draws every affixed control inside one wrapper (`support/resources/css/components/input/wrapper.css`). The select's trigger and the select's and tags input's combobox anchors mark themselves `data-affix-control` (`fixed` for the trigger of a set height, `grow` for an anchor that wraps chips), and `OrielAffixes` draws the border, the dividers, the focus ring and the invalid border on the box for them, strips their own border, ring and radius, and holds each at its plain height less the box's 1px border. No vendored file is edited. BREAKING for a host that styled the old drawing, where the affixes sat beside the control's own border. Tests: renderer `tests/field-chrome-review.test.ts`, red on the previous drawing. The computed geometry and paint are owed to the playground browser suite. Corrected on 2026-11-30 by the integrator's browser test (playground `tests/Browser/OrielDocsGalleryTest.php`): a growing anchor keeps its own `py-1.5`, since the box's border takes the place of the border the anchor loses; taking 1px off its padding as well drew an affixed tags input 2px shorter than a plain one (renderer 244d8ea). The fixed trigger keeps its `h-8` less 2px.
