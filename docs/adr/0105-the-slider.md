# ADR-0105: The slider

Status: accepted

Date: 2026-09-25

## Context

Position 5a of the 1.0 gap sequence, and the last of its three unshipped v5 field types but one. The 2026-09-19 slate (ADR-0085's two-question slate, recorded in `docs/gap-to-one.md`) answered the Slider row with the maintainer's verdict **"FAITHFULNESS IS THE BAR"**, re-sizing it M to L and taking a standing-rule-2 exception, noUiSlider. The slate called it the third, after EasyMDE (ADR-0056) and Tiptap (ADR-0057), and so did this session's brief; by the records it is the FIFTH, since chart.js (ADR-0059) and vue-currency-input (ADR-0076) had been the third and fourth. The records win, and every text this session wrote says fifth. It was elected against that session's recommendation of a reka-ui divergence, on the ground that seven unbuilt option clusters is the shape of a defensible subset and the 1.0 bar is feature completeness. The verdict was taken; this record builds it in the shape the two earlier exceptions set: the dependency bounded and wrapped, its CSS on Oriel's tokens, its keyboard and touch behaviour derived from v5's rendered output, and every option cluster dispositioned by name.

The same session led with two riders at its position 0b, each an answer to an open question of the ADR-0104 session. They are recorded on their own records, as amendments to ADR-0048 (the submit waits for a Precognition validate) and ADR-0104 (a relation manager modal drawing a relation field its route cannot save is refused).

## Research decay: Filament v5 and noUiSlider, re-verified

Current stable is **v5.8.4**, commit `168ecae`, confirmed by `git ls-remote` on 2026-09-25 and cloned fresh. It is the tag the 2026-09-19 count was taken at, so the count was re-derived rather than inherited, and it held.

- **The thirteen option clusters** are the keys `packages/forms/resources/js/components/slider.js:32-65` hands `noUiSlider.create()`: `behaviour`, `direction`, `connect`, `format`, `limit`, `margin`, `orientation`, `padding`, `pips`, `range` (with the non-linear points spread between `min` and `max`), `start`, `step` and `tooltips`.
- **The 21 author setters** are twenty on `packages/forms/src/Components/Slider.php` (`range`, `nonLinearPoints`, `minValue`, `maxValue`, `minDifference`, `maxDifference`, `rangePadding`, `fillTrack`, `vertical`, `rtl`, `behavior`, `tooltips`, `pips`, `pipsMode`, `pipsDensity`, `pipsFormatter`, `pipsValues`, `steppedPips`, `pipsFilter`, `decimalPlaces`) plus `step` from the `HasStep` concern. Three take `RawJs`: the tooltip formatter (`:235`, wrapped at `:408-430`), `pipsFormatter()` and `pipsFilter()`.
- **v5's `setUp()`** (`:83-140`) marks the field required and derives `numeric`, `min:` and `max:` on the PADDED bounds (`getMinValueWithPadding()`, `:305-335`), and `integer` for a step of exactly 1 or `multiple_of:` for any other, each moved to `{name}.*` through `nestedRecursiveRule()` when `isMultiple()`, which is `is_array($this->getRawState())` (`:594-597`). The default is `getMinValue()` (`:87`). `SliderStateCast` rounds the state to `decimalPlaces` on the server.
- **The rendered output.** `toEmbeddedHtml()` (`:518-581`) draws a `role="group"` labelled by `{id}-label`, the field wrapper drawing that label as a `div` because a slider has no single labelable element. The Alpine glue (`slider.js:67-78`) gives EVERY handle `aria-labelledby="{id}-label"`, and updates the state on noUiSlider's `change` event alone (`:84-86`), pushing it back with `set()` on a watch (`:88-90`).
- **v5 imports noUiSlider's own stylesheet** (`packages/forms/resources/js/index.js:7`) and lays `resources/css/components/slider.css` over it, a recolouring on the primary palette plus a 10rem vertical height (`h-40`). The geometry and `touch-action: none` are noUiSlider's.
- **noUiSlider 15.8.1** is the version v5 pins (`package.json:100`, `^15.8.1`, locked at 15.8.1) and the latest on npm: MIT, zero runtime dependencies, published 2024-06-21 with no release since, which is the one maintenance fact that differs from the two earlier exceptions and is recorded rather than weighed. Its shipped JavaScript carries eleven `http` strings, all of them URLs in comments, and no `fetch`, `XMLHttpRequest`, dynamic import, `eval` or `new Function`; the positive control is Filament's own `echo.js` in the same tree, where the same search finds Pusher's transport. In an isolated esbuild bundle with a two-handle, tooltip and pips configuration it weighs **28,184 bytes raw and 9,807 gzipped** against a 27-byte baseline, and its stylesheet 4,220 and 1,200.
- **Its input model, read from `src/nouislider.ts`.** Each handle is `role="slider"`, `tabindex="0"`, with `aria-orientation` and `aria-valuemin`/`max`/`now`/`text`, the text formatted by `ariaFormat`, which defaults to `format` (`:1321-1322`). Arrows move a step, Page Up and Page Down five, Home and End to the ends, the arrows turned for a right to left or vertical track (`:2288-2373`). `change` fires when a drag ends, on a tap and on a key press, and never for `set()` (`:2859-2866`). `disable()` puts `disabled` on the target and removes the handles' `tabindex`, and sets nothing an assistive technology reads (`:1518-1551`). Tooltips and pip labels carry no ARIA. Only eleven options can be updated in place (`:3001-3013`); orientation, direction, behaviour and the handle count need a rebuild. It cannot draw without its functional CSS: origins and connects are placed by transforms on absolutely positioned elements.

### What v5 gets wrong here, derived from source

Each of these was read at the clone rather than seen in a running panel, and each is stated with the lines it rests on.

1. **Every handle of a range announces the same name.** `slider.js:70-77` labels every `.noUi-handle` with the one `{id}-label`, so two handles differ only by their values.
2. **A padded slider refuses its own default.** The default is `getMinValue()` (`:87`), noUiSlider draws the handle at the padded minimum, and the state follows `change` only, which a first draw never fires; so an untouched submit posts the minimum, and the padded `min:` rule (`:93-97`) refuses it.
3. **The shape is read off the state.** `isMultiple()` is `is_array()` of the raw state, so the rules a submission is judged by depend on the shape the submission itself carries: a scalar posted for a range slider earns scalar rules.
4. **A disabled handle is still an ordinary slider to a screen reader.** Nothing in v5 adds `aria-disabled`, and noUiSlider's `disable()` only removes `tabindex`.
5. **v5's step and padded bounds refuse values its own slider produces.** Measured against noUiSlider 15.8.1 in a real instance, not read: it counts steps from the minimum (`range(5, 95)->step(10)` lands on 15, which `multiple_of:10` refuses), reaches an off-step maximum with End (`range(0, 95)->step(10)` lands on 95), and rounds a padded end to its NEAREST step even past the padding (padding 15 with a step of 10 lands on 90, which v5's `max:85` refuses). The source agrees: `checkHandlePosition()` clamps to the padding and `getStep()` then rounds, ties up, and returns exactly 100% untouched.

## Decisions

### D1: noUiSlider, bounded, behind one component

**The exception's bounds**, in ADR-0056's shape:

- **Pinned exactly at 15.8.1**, the version v5.8.4 ships and the latest there is, so any bump is a deliberate edit to three manifests, and a major one is an ADR.
- **An OPTIONAL peer dependency** of the renderer, and a devDependency for its own tests. The playground installs it explicitly, which is the design working.
- **Externalised and imported lazily.** `dist/index.js` carries one bare `import("nouislider")` and none of its source. Measured against the renderer built at the commit before the slider (`c34a1d1`), both with `vite build` and gzipped at level 9: **+8,120 bytes raw and +2,195 gzipped** for the whole feature, the two review passes' fixes to the form's submit wait included (the first build measured +6,436 and +1,682). In the playground's build noUiSlider lands in its own chunk (`nouislider-*.js`, 27.53 kB, 9.51 kB gzipped) that a page with no slider never loads.
- **The wrap contract.** `components/fields/OrielSliderControl.vue` is the one module that names noUiSlider, and a test in `tests/slider.test.ts` walks `src/` and fails on a second one. What that module uses is enumerated in its `NoUiSliderApi` interface: `create()`, and on the instance `on("change")`, `get()`, `set()`, `disable()`, `enable()` and `destroy()`. It speaks numbers; the adapter above it, `OrielSlider.vue`, owns the wire, the frame and the names.

**A host without it** gets a console error naming the install (`npm install nouislider@15.8.1`) instead of an unhandled rejection, the review's F10; the field keeps its label and draws no handle.

**What is imported:** the ESM module's default export, and nothing else. **What is refused:** its stylesheet (D6); `cssPrefix` and `cssClasses`, since a class there is one token and cannot carry the host's utilities; `handleAttributes` and `ariaFormat`, because the names are applied by the adapter after `create()` and must follow the field's props afterwards; `updateOptions()`, because a changed option rebuilds instead (D9); and the keyboard multipliers, left at noUiSlider's defaults as v5 leaves them.

The alternative, reka-ui's slider as a divergence, was the slate's recommendation and was not elected. Its measured grounds are on the gap map's closed row.

### D2: the wire carries data, never code

The three `RawJs` members are refused on the ground ADR-0059 refused `Chart::options()` as `RawJs` and ADR-0060 refused the dynamic mask: a prop that can carry executable source is a script injection channel. `pipsFormatter()` and `pipsFilter()` exist and throw by name, so a port from Filament fails where it is written; `tooltips()` takes a boolean or a list of booleans and throws on anything else, naming the same reason. What is left is v5's own behaviour without a formatter: a tooltip shows the value through the slider's format, rounded to `decimalPlaces()`, and a pip label shows its value rounded to a whole number, noUiSlider's default (`nouislider.ts` `pips()`, `String(Math.round(value))`). Nothing is filed, because v5 offers no declarative formatter for Oriel to port.

### D3: accessibility, past v5 where v5 falls short

- **A name per handle.** A slider of several handles carries the chrome template `forms.slider_handle` (`:position of :count`), and each handle is labelled by the field's label and a visually hidden span holding its position: "Nightly budget 1 of 2". A lone handle is labelled by the label alone. The template travels only when there are several handles.
- **The frame's description and state reach the control.** The field frame (ADR-0081) hands out its label id and its `describedBy`, and each handle carries both, and `aria-invalid` while the field or any of its values has an error (an error on `price.0` is the slider's too, the review's F11). The group is labelled by the same label, as v5's is.
- **A disabled handle says so**, with `aria-disabled`, beside noUiSlider's own removal of its `tabindex`.
- **Keyboard and touch are v5's**, which is to say noUiSlider's, and were taken from its source rather than its README: the arrows, Page Up and Page Down, Home and End, turned with the track, and `touch-action: none` on the track and everything in it, restated by D6 where v5 inherits it from the imported stylesheet.

### D4: the seed is where the handle is drawn

The renderer seeds the default, or v5's minimum when there is none, moved to where noUiSlider draws it: kept inside the padding, rounded to the nearest step counted from the minimum with ties up, kept on the track, and left at the maximum when End would reach it, which is `checkHandlePosition()` and `getStep()` step for step. v5's seed is finding 2, and the first build closed only its padding half: the review's F4 and F6 showed a padding or a default off the step, and a default or a record past an end, still drew one value while the state held another. Each is now tested against a real noUiSlider: the posted value equals the handle's `aria-valuenow`.

The seed is the renderer's prediction, and the second review pass (its F3) found where a prediction is not enough: a float tie the value arithmetic rounds the other way, and a rebuild that narrows the track under a value it had held. So after every build, the first and every rebuild, the state takes the value noUiSlider actually drew whenever the two differ, and the prediction only decides what the reader sees before the build. And a stepped value is rounded to its step's decimals as it is read: noUiSlider reads a value back from a percentage, so on a track the step does not divide (0 to 95 by 10) it hands over `20.000000000000004`, which v5 posts as it is.

### D5: the state and write path, hardened

- **The shape is the author's.** A slider has several handles when its default is a list, and the fill (a record, or the body a composed request pushes into the form before it reads the rules) takes only a value of the seeded shape: one number, or a list of exactly as many numbers. So a posted scalar cannot earn a range slider scalar rules, which is v5's finding 3. This was a defect in the first build, caught by the playground's own feature test posting a forged budget, and it is the one guard on the shape: an earlier copy of the declared default beside the seeded one guarded nothing, a mutation showed it, and it went.
- **A range derives `array`, `list` and `size:n`** on its key, so a list of another length or with keys is refused. v5 validates each value and not the count.
- **`decimalPlaces()` derives `decimal:0,n`.** v5 rounds a submitted value in its state cast; Oriel has no step between the FormRequest and the application's save, so a value carrying more places than the field rounds to is refused rather than stored unrounded. The renderer rounds what it sends, so the reader never meets the rule.
- **The bounds and the step follow where noUiSlider lands** (the review's F5, and finding 5). The bounds are the padded ends rounded to their nearest step, the maximum itself with no end padding; the step rule counts from the minimum and admits an off-step maximum where End reaches it. The first build rounded in value units; noUiSlider rounds in PERCENT of the track, and at a float tie the two disagree both ways (the second pass's F1: on 0 to 1 by 0.1 with a padding of 0.05 End lands on 1, which was refused, and on 0.1 to 0.7 by 0.2 with a padding of 0.1 the value 0.7 was accepted and cannot be landed on). `Slider::landing()` now mirrors `getDistance()`, `getAbsoluteDistance()`, `getStep()`, `limit()` and `fromStepping()` operation for operation, with JavaScript's half-up round, and keeps fifteen significant digits (twelve cut a 13-digit maximum short, the second pass's F7). Two tracks are bounded at their ends instead, because noUiSlider's own arithmetic there is not mirrored: unconstrained handles, which pad the first handle at the start and the last at the end only (F5), and a padded non-linear track, which rounds its padding to a section's own step (F6). Where v5's `integer` or `multiple_of:` agrees with the landing, which is a track of whole numbers (minimum, maximum, step and paddings) whose steps count from zero, the field keeps v5's rule and its message; anywhere else noUiSlider's percentages carry float noise that v5's rule misreads, and the field derives `OnTheTrack`, a rule object with a message of its own (`oriel::validation.slider_step`) and a tolerance of 1e-9 steps. A non-linear track steps per section, which the server cannot know, so it derives no step rule, where v5 derives one for the whole track that refuses a section's own steps.
- **The rest is v5's `setUp()`**, composed by ADR-0073 before the author's own rules: `required` and `numeric`. The minimum and maximum differences are not validated on the server, as v5 says of its own.

### D6: the stylesheet is restated, not imported

`styles/oriel.css` carries the rules noUiSlider cannot work without, its "Functional styling" block and the placement of pips and tooltips, restated from 15.8.1 and scoped to `.oriel-slider`, the adapter's root, so a host styling its own noUiSlider elsewhere is untouched. A hard `@import` of an optional package would break every build that never installed it, which is the stylesheet side effect this project's CLI and vendor sweep watches for; restating the rules removes the import altogether, and with it EasyMDE's problem of hardcoded colours to retarget in dark mode.

The geometry is the shadcn slider's (a 0.375rem track and a 1rem round thumb) so the field sits with the rest of the form, with v5's 10rem vertical track kept. The paint is the host's tokens: the fill `--primary`, the thumb `--background` edged in `--primary`, the focus ring `--ring`, tooltips `--popover`, pip labels `--muted-foreground`, an invalid thumb `--destructive`, and the empty track `--input`, moved from `--muted` in the visual review because on a white page the muted fill all but vanished and a rating at 0 gave the reader nothing to aim at. Measured on a canvas from the resolved colours: pip labels 4.80 light and 7.73 dark, tooltips 19.69 and 18.87, the thumb's edge and the fill 17.93 and 18.87, each against what is beneath it. The empty track reads 1.27 and 1.31 against the page, and that is a judgment rather than an oversight: the thumb and the fill carry the value and the state, at more than seventeen to one, and the track is their context, as it is in v5 (a five percent tint) and in the shadcn slider.

### D7: a combination noUiSlider would throw on is refused while the form builds

v5 hands its options straight through, so a combination noUiSlider refuses leaves an empty `div` and a console error. Each is refused at serialization instead, naming the field: a range with no room, a step that is not above zero (it derived `multiple_of:0`, refusing every value, the review's F9), a `fillTrack()` or `tooltips()` list of the wrong length, `Behavior::Fixed` without exactly two handles, a maximum difference on one handle, unconstrained handles held apart, a padding that is negative, of three numbers or wider than the range, pip values that do not suit the mode, and a non-linear point outside 0% to 100% exclusive. The first build also refused a maximum difference on a non-linear track, on a reading of noUiSlider's error message; noUiSlider accepts it, as the review showed by creating one (its F8), and the refusal went.

### D8: `rtl` has three states

Unset, a horizontal track follows the page's direction and a vertical one runs bottom to top, v5's default with the page's `dir` standing in for the panel layout direction Oriel does not have. `rtl(false)` is therefore a real value, the one that runs a vertical track top to bottom, and it travels as `false`. Vue coerces an absent boolean prop to `false`, which the first build hit: every slider read as told "left to right" and the third state was gone, caught by the direction test and fixed with a `withDefaults` of `undefined`.

### D9: the state follows `change`

As v5's does: a drag sends one value when it ends, not one per step, and a tap and a key press each send one. A reset or a server-side change is pushed back with `set()`, which fires no `change`, so nothing loops. A changed option rebuilds the slider from the current state, since noUiSlider cannot change its orientation, direction, behaviour or handle count in place, and only a changed option does: the first build compared an array made fresh on every run, over the adapter's whole props, so every re-render rebuilt noUiSlider and dropped the reader's focus to the page (the review's F1). A rebuild then takes the value it drew, as the first build does (D4).

## The thirteen clusters, one by one

| # | Cluster (`slider.js`) | v5 setters | Disposition |
| --- | --- | --- | --- |
| 1 | `behaviour` (:33) | `behavior()` | BUILT, as v5's joined keywords; `none` for `behavior(null)`; the Fixed and Unconstrained conflicts refused at build (D7) |
| 2 | `direction` (:34) | `rtl()` | BUILT, three states, the page's direction for the panel's (D8) |
| 3 | `connect` (:35) | `fillTrack()` | BUILT, its length checked against the handles |
| 4 | `format` (:36-42) | `decimalPlaces()` | BUILT, rounding what the renderer sends, with `decimal:0,n` derived (D5) |
| 5 | `limit` (:43) | `maxDifference()` | BUILT, not validated on the server, as v5 |
| 6 | `margin` (:44) | `minDifference()` | BUILT, not validated on the server, as v5 |
| 7 | `orientation` (:45) | `vertical()` | BUILT, a 10rem track |
| 8 | `padding` (:46) | `rangePadding()` | BUILT, the padded bounds in the rules and the padded seed (D4) |
| 9 | `pips` (:47-56) | `pips()`, `pipsMode()`, `pipsDensity()`, `pipsValues()`, `steppedPips()`, `pipsFormatter()`, `pipsFilter()` | BUILT, the density and the rest travelling only with a mode, as v5's object does; `pipsFormatter()` and `pipsFilter()` REFUSED (D2) |
| 10 | `range` (:57-61) | `range()`, `minValue()`, `maxValue()`, `nonLinearPoints()` | BUILT, the points checked at build |
| 11 | `start` (:62) | `default()` | BUILT, the shape fixed by it (D5) |
| 12 | `step` (:63) | `step()` | BUILT, `integer` or `multiple_of` |
| 13 | `tooltips` (:64) | `tooltips()` | BUILT, on every handle or per handle; its `RawJs` form REFUSED (D2) |

Thirteen built, none refused whole and none filed. Nineteen of the 21 setters shipped; two are refused by name and the third `RawJs` form by type. The parity row moves `missing` to `settled`, the status for a row built as far as Oriel intends with every remaining member refused on a stated ground.

## Interplay, by name

- **The field frame (ADR-0081).** The slider is a composite control, so the frame draws its label with no `for` and hands its id and its `describedBy` back through the control slot; the group and every handle use both. The hint, helper text and the ten extra-content positions come from the frame unchanged.
- **Validation composition (ADR-0073).** The derived rules come through `derivedShapeRules()` and `getNestedRecursiveValidationRules()`, before the author's `rule()` and `nestedRecursiveRule()`. `SchemaFormRequest` pushes the posted body into the form through each field's fill before it reads the rules, which is exactly why the shape guard sits in the fill (D5).
- **Reactive state (ADR-0048 as amended, D7 to D10).** A `live()` slider validates and re-evaluates when its value changes, through its form's scoped transport, and since the value changes on `change`, a drag is one round trip. A `live(onBlur: true)` slider does the same, on the change and not on leaving: a tap on the track moves the handle without focusing it, so no blur ever follows, and a blur-only slider would never validate what a tap chose (the second pass's F4). v5 does the same: an `$entangle` cannot carry `.blur`, so `HasStateBindingModifiers::applyStateBindingModifiers()` (`packages/schemas/src/Concerns/HasStateBindingModifiers.php:61-79`, with `getStateBindingModifiers()` at `:95-98`) turns a slider's `live(onBlur: true)` into a plain live entangle, re-read at the clone. This reverses the first build twice over: it validated on the change AND on leaving, which for an onBlur field sent one change's round trip twice (found by this session's own test, before the review), and the fix for that waited for the blur alone, which the tap never sends. Leaving the slider now adds nothing for a live one. No transport was added.
- **The late-field seam (ADR-0103).** A slider inside a withheld section is a leaf field with a number or a list, which the pre-arrival hold and parking already treat by name; nothing slider-specific was needed.
- **Relation containers (ADR-0104).** A slider inside a relation container is named under the relation like any field, and its fill keeps the declared shape against the related record's value.

## Wire posture

A new node type, `slider`, and two fixtures written from the builders' output and pre-flagged: `fixtures/nodes/slider.json` (the canonical node, carrying only the `required` v5's setup adds) and `fixtures/nodes/slider-range.json` (two handles and every option family the renderer reads). No existing fixture and no byte of the protocol schema moved. The wire names are the setters' own (`minValue`, `maxValue`, `step`, `decimalPlaces`, `rangePadding`, `fillTrack`, `vertical`, `rtl`, `behavior`, `tooltips`, `pipsMode`, `pipsDensity`, `pipsValues`, `steppedPips`, `nonLinearPoints`, `minDifference`, `maxDifference`, `default`), each omitted at its v5 default, and the chrome travels under `translations.handle`.

## Found beside it

- **`propUnless()` kept the first non-default call** (core, PRE-EXISTING). A setter called with its wire default after another value left the earlier value standing, so `->required()->required(false)` stayed required. A slider, required by its own setup as v5's is, made it reachable. The last call now wins for every setter on the idiom.
- **Three lazy adapters built after unmounting** (renderer, PRE-EXISTING). The chart, the markdown editor and the rich editor each built their instance after the library's import without checking they were still mounted, so a page left mid-load built on a detached element that the unmount hook, having already run, never destroyed. All three, and the slider's control, now check. A mutant dropping the slider's check survived at first, because the continuation failed on the detached element before building anything and Vue only warns about it; the test now fails on that warning too.
- **A chart fixture test passed only by order** (renderer tests). happy-dom has no 2D canvas context, so a chart whose import had landed logged into whichever test was running. The slider's fixture tests waited long enough for the import to land inside the dashboard's window; the fixture file now holds chart.js back, which is what those tests always assumed.
- **The CLI side-effect sweep caught `npm install` rewriting the renderer's whole lockfile**, 10,402 lines, by re-indenting it from two spaces to four. The content change was twelve lines; the indentation was restored so the diff says what changed.
- **This record's own first claim about pip labels was wrong**, in the refusal message: it said they round to `decimalPlaces()`. They round to a whole number, and the message was corrected in its own commit.

## Adversarial review

Two passes, each by a refuter asked to break the work rather than to confirm it, run before the final suites; every finding was re-run by hand before it was answered, and every fix went red first.

**The first pass, on the first build, confirmed twelve.** Eleven were fixed and one is filed.

| # | Finding | Answer |
| --- | --- | --- |
| F1 | Every re-render rebuilt noUiSlider and dropped the reader's focus (D9) | Fixed, `oriel-vue3` `c16c67c`; mutant R1 |
| F2 | A second press of Save while the submit waited on a validate sent a second submit | Fixed, `oriel-vue3` `4f7b3f3`; mutant R2; on ADR-0048's amendment |
| F3 | A relation manager's `form()` was built with no operation, so a container shown on create or on edit only was saved nowhere | Fixed, `oriel` `1698f61`; mutant R7; on ADR-0104's amendment |
| F4 | A padding off the step drew one value while the state held another (D4) | Fixed, `oriel-vue3` `c16c67c`, then `d33877f` when the seed was found to round inward where noUiSlider rounds to the nearest step; mutant R6 |
| F5 | v5's `multiple_of:` and padded `max:` refuse values noUiSlider produces (finding 5, D5) | Fixed, `oriel` `03f806d`; mutants R8 and R9 |
| F6 | A default off the step, or a default or record past an end, drew one value and posted another (D4) | Fixed, `oriel-vue3` `c16c67c` |
| F7 | A numeric string such as `"1e2"` passes `numeric` and reaches `validated()` as a string | FILED, below |
| F8 | A maximum difference on a non-linear track was refused, and noUiSlider accepts it (D7) | Fixed, `oriel` `03f806d` |
| F9 | A step of zero or less derived `multiple_of:0`, refusing every value (D7) | Fixed, `oriel` `03f806d`; mutant R10 |
| F10 | A host without noUiSlider met an unhandled rejection (D1) | Fixed, `oriel-vue3` `7ba2b6c`; mutant R3 |
| F11 | An error on one value (`price.0`) left the handles valid (D3) | Fixed, `oriel-vue3` `c16c67c`; mutant R4 |
| F12 | The texts called noUiSlider the third standing-rule-2 exception; the records make it the fifth | Fixed, `oriel` `03f806d` and `oriel-vue3` `7ba2b6c` |

**The second pass, on the fixes, confirmed nine,** all fixed. Five of them sat inside a first-pass fix, which is why the second pass was run.

| # | Finding | Answer |
| --- | --- | --- |
| F1 | The bounds rounded a padded end in value units where noUiSlider rounds in percent, so a float tie disagreed both ways (D5) | Fixed, `oriel` `99f3284`; mutant Q7 |
| F2 | The first pass's F3 fix made the refusal count a container `form()` hides under the route's operation, so a modal drawing it was accepted and its save was silent | Fixed, `oriel` `c8e5c63`; mutant Q11; on ADR-0104's amendment |
| F3 | A float tie, or a rebuild narrowing the track, left the state apart from the drawn value (D4) | Fixed, `oriel-vue3` `49383bb`; mutant Q2 |
| F4 | A `live(onBlur: true)` slider tapped on its track never validated, since a tap never focuses the handle | Fixed, `oriel-vue3` `49383bb`; mutants Q3 and Q3b |
| F5 | Unconstrained handles pad differently, and were bounded as though they did not (D5) | Fixed, `oriel` `99f3284`; mutant Q8 |
| F6 | A padded non-linear track rounds its padding to a section's step, which the bounds did not follow (D5) | Fixed, `oriel` `99f3284` and `aa6bfa4`; mutant Q9 |
| F7 | Bounds kept twelve significant digits, cutting a 13-digit maximum short (D5) | Fixed, `oriel` `99f3284`; mutant Q10 |
| F8 | The validator aborts a validate in flight when its debounced successor leaves, and the aborted request's own `finally` cleared `validating` while the successor flew, so the submit left beside it | Fixed, `oriel-vue3` `17b93f8`; mutant Q4; on ADR-0048's amendment |
| F9 | A wizard's own submit stayed enabled while it waited | Fixed, `oriel-vue3` `17b93f8`; mutant Q5; on ADR-0048's amendment |

Two more were reported as unconfirmed. The missing-peer message assumed the package was absent, where a failed chunk load reads the same; it was reworded (`49383bb`). And the rebuild watch does not see a page whose `dir` changes after the slider is drawn, since a horizontal track with `rtl` unset reads the page's direction when it builds; that is filed. Beside the review, a submit still waiting on a validate when its form unmounts is now dropped (`17b93f8`, mutant Q6), where it would have posted from a page the reader had left.

### Filed

- **A numeric string reaches the application as a string** (S, the first pass's F7). `"1e2"` passes `numeric`, `min:` and `max:`, and `validated()` hands it over as posted. The renderer never sends one; a hand-made request can, and a column cast to `integer` or `array` absorbs it. The generic answer is a numeric cast at the composed request, which every numeric field would share, and it is not the slider's to take alone.
- **A range slider's errors name the raw key** (XS, generic). An error on `budget.1` names its field `budget.1`, because the nested rules carry no attribute name. It is every `nestedRecursiveRule()` field's, not the slider's alone.
- **A page direction changed after the draw is not followed** (XS). Named above; a host switching `dir` at runtime without a navigation has the new direction only when an option next changes and the slider rebuilds.
- **A container gated to the other operation behind a visibility closure that reads state** is still accepted at build. Recorded on ADR-0104's amendment.

## Verification

Red first where a defect led: the shape guard, `propUnless()`, the lazy-load guard, the chart fixture test and every review finding went red before its fix. The core half is `tests/SliderTest.php` (59 tests: the wire, each refusal, the derived rules per shape, and the landable bounds as datasets measured against a real noUiSlider, the float ties, unconstrained and non-linear tracks among them), the fixtures in `tests/BuilderParityTest.php`, and the generic `propUnless()` test in `tests/FieldsTest.php`. The renderer half is `tests/slider.test.ts` (32 tests, over a real noUiSlider and Inertia's real `useForm`: the thirteen clusters' mapping, the posted body per key press, the drawn value adopted after a build and a rebuild, a clean value on an undivided track, the reset pushed back, the names, the description, the invalid and disabled states, both directions, both `live()` modes and the wrap contract), `tests/slider-missing-peer.test.ts` (1), the two fixture entries and `tests/lazy-unmount.test.ts` (8). The playground's are `tests/Feature/OrielSliderTest.php` (10 tests: the wire, a valid save, six forged bodies refused, the author's rule and message, a Precognition validate) and `tests/Browser/OrielSliderTest.php` (11 tests: names and axe in both modes, touch-action, the posted body per handle (rule 9), the refusal and axe in both modes, a tap and a drag, the disabled handle, the geometry (rule 3c), and the contrast in both modes).

Mutations, named before they were run, each on committed work, found by a literal pattern and changed at its real line number, restored from a file backup and checked clean.

- **On the first build.** Core: the shape read off the seeded default instead of the declared one (S1, SURVIVED, chased: the declared copy was dead weight and went), the fill taking a list of any length (S1a) and a range slider taking a scalar (S1b), no `size:n` (S2), no `decimal` rule (S3), unpadded bounds (S4), the tooltip guard off (S5): every one red but S1. Renderer: no emit on `change` (S6), no per-handle names (S7), an unpadded seed (S8), `rtl` coerced to `false` (S9), no `aria-disabled` (S10), no unmount check (S12, SURVIVED at first, chased into a tightened test, then red). Browser layer, with both builds rebuilt and the literal counted in each: S6 (the emit, `on("change", (e) => a("update:modelValue", db(e)))` in the renderer's dist and its backtick spelling in the playground's chunk) read 1, 0 under the mutant and 1 restored, and the rule 9 test went red; S11 (the restated `touch-action: none`) read 1, 0 and 1 in the playground's CSS, and the touch test went red.
- **On the first pass's fixes.** Renderer: the rebuild watch back on a fresh array (R1; its first form, `[optionsKey.value]`, was EQUIVALENT, since its getter re-runs only when the computed key itself changes, and is recorded as such; the faithful original, the whole props serialised, went red), the double-press guard off (R2), the missing-peer catch rethrowing (R3; its first staging found no line, changed nothing and passed, and was restaged), `aria-invalid` on the field's own error only (R4), the onBlur change validating (R5), the seed rounding inward (R6). Core: the store route's `form()` built with no operation (R7), v5's padded bounds (R8), `multiple_of:` everywhere (R9), the step's sign unchecked (R10). All red.
- **On the second pass's fixes.** Renderer: no rounding to the step's decimals (Q1), the drawn value not adopted (Q2), leaving the slider validating a live one (Q3), the onBlur slider waiting for the blur again (Q3b), the wait reading `form.validating` instead of the count (Q4), the wizard's processing without the wait (Q5), no drop on unmount (Q6). Core: the value-unit landing restored (Q7), unconstrained handles bounded as padded (Q8), a padded non-linear track bounded as linear (Q9, SURVIVED, chased: both tracks the test used stepped alike in every section, so the linear bounds agreed by accident; a track stepping by 5 past its 50% point, where End lands on 95 with an end padding of 7, went red), twelve significant digits (Q10), the refusal blind to the route's operation (Q11). All red after the chase.

The visual review ran on `https://oriel-playground.test/oriel-slider` in both modes, switched the way a reader does with the resolved background checked (`rgb(255, 255, 255)` and `rgb(10, 10, 10)`), at 1280 and 390 wide, at rest, focused, refused and disabled. It moved the empty track to `--input` and found the missing `aria-disabled` in the accessibility tree; nothing else changed. It was repeated at 1280 in both modes on the final build, after the second pass, and nothing had moved.

**Standing rule 6.** The slider rides its form's submit and a live slider its form's scoped re-evaluation, so it adds no CSRF-bearing path. The demo's submit was still clicked live under real CSRF on the final build: a `POST /oriel-slider` carrying `X-XSRF-TOKEN` and the untouched body `{"budget":[200,700],"rating":0,"distance":1,"temperature":26,"nights":3}` drew the author's refusal "Choose at least one star."; after four ArrowRight presses on the rating handle the same request carried `"rating":4` and was answered with the notice "Between 200 and 700 a night, at least 4 stars, within 1 km." The demo stores nothing, so there was nothing to restore.

## Amendment (2026-10-03): the pin is a caret range

"Pinned exactly at 15.8.1" gave "any bump is a deliberate edit" as its ground, which is a preference and not a breakage. The maintainer's 2026-10-03 verdict (ADR-0002 amendment) makes an exact pin need a named breakage, so the three manifests now say `^15.8.1`. The measurements in this record (the step counting, the padded end rounding) were taken on 15.8.1 and stay as the behaviour the slider's tests pin, so a 15.x release that moves one fails a test and is read then.
