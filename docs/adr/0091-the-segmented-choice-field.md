# ADR-0091: The segmented choice field, and the primitive that shares its name

Date: 2026-09-22
Status: accepted

`ToggleButtons`, gap position 6's second carried member, absent from Oriel entirely with `Radio` as the positive control. Built at the S the gap read carried. Two of the record's claims about the cost were wrong, in opposite directions, and correcting both is what held the size.

## D1. The options vocabulary is not extended, and the gap read's cost is not the cost

`docs/gap-to-one.md:194` priced this member on one sentence: *"its real cost being that `NormalizesOptions` carries no per-option icon or colour at all"*.

**The statement is true. It is not the cost, because v5 does not put them in the options array either.** `ToggleButtons` pulls `Concerns\HasColors` and `Concerns\HasIcons` (`forms/src/Components/ToggleButtons.php:29,32` at v5.8.4) and reads them as PARALLEL MAPS keyed by option value: `$this->getColor($value)` beside `$this->getIcon($value)` (`:110-111`). That is exactly the shape `Radio::descriptions()` has carried here since ADR-0027.

**Measured rather than reasoned.** 30 fixture files carry an `options` array (positive control: 132 carry a `label`, so the search resolves files), and ZERO of them move. No test in `tests/` references `OptionList` or `withNormalizedOptions` by name (positive control: 58 test files reference `'label'`). `Select`, `Radio`, `CheckboxList`, `SelectColumn` and `SelectFilter` are all untouched.

So `colors()`, `icons()` and `tooltips()` are three plain props on the class. The shared normaliser and the ADR-0073 `in`-rule whitelist stay exactly as they were, and any future change that migrates the chrome INWARD now fails a test written for that purpose.

**`boolean()` is sugar over those three setters in v5 too** (`:242-260`), seeding the integer pair with a success/danger colour and a check/cross icon. Reproduced with the same three calls rather than as a special case, so an author can override any of them afterwards exactly as in v5. Both icon names were already in the renderer's registry, so the sugar warns about nothing out of the box.

## D2. It is NOT built on a toggle group, and no record priced the primitive at all

The obvious read of the name is that this vendors shadcn-vue's `toggle-group` under standing rule 2. It was vendored, measured, and **removed unused**.

**What v5 renders.** A native `<input type="radio">` or `<input type="checkbox">`, visually hidden but focusable, with a `<label for>` styled as a button (`ToggleButtons.php:130-141`); the container carries `role="radiogroup"` when single and `role="group"` when multiple (`:94`). The word "toggle" is in the field's name and nowhere in its implementation.

**What the primitive renders.** At the installed reka-ui 2.10.1, `ToggleGroupRoot` emits `role="group"` (`ToggleGroupRoot.js:96`) and its items are buttons carrying `aria-pressed` (`Toggle.js:71`).

**So both ways of using it are wrong, and the fork is real rather than stylistic.** Leaving the role at `group` announces a mutually exclusive choice as a row of independent toggles. Writing `role="radiogroup"` over children that are not radios is the invalid ARIA relationship this project refuses to reproduce — the same reasoning the wizard's step panel already rests on, one record earlier.

**Native inputs are also the thing ADR-0083 D3 found MISSING from both of Oriel's editable boolean controls.** reka's `SwitchRoot` and `CheckboxRoot` are ARIA-emulating buttons that emit a hidden native input only when given a `name`, which Oriel passes nowhere. This surface has real group semantics, real keyboard behaviour and real form participation by construction, without emulating any of them.

**Rule 2 is satisfied rather than bent.** The rule forbids hand-reimplementing a primitive the registry ships. Nothing here reimplements `toggle-group`: a `<label for>` over a hidden `<input>` is the browser's own control, which is what v5 uses, and reaching for the registry component because it shares a word would be exactly the ADR-0040 rule-10 error — asking whether the name fits rather than where the work is.

**The CLI's own side effects were reverted and are worth recording**, because a future vendoring will hit them. `npx shadcn-vue@latest add toggle-group` bumped `@lucide/vue`, `@vueuse/core` and `reka-ui` in `package.json`, and prepended a Google Fonts `@import` to `styles/tokens.css` — a remote stylesheet import into a file this package SHIPS. All three were reverted and the pinned versions restored.

## D3. What is refused, and why each refusal is a boundary rather than a gap

The S holds on an exclusion the gap read never named. Four v5 members are out, each on a ground that is about Oriel's shape rather than about effort.

- **`disableOptionWhen()`** — v5 shares it across four option fields through one concern. Oriel implements it on NONE. Building it here alone is the per-surface fork the concern traits exist to prevent, so it belongs to one change across Select, Radio, CheckboxList and this field together.
- **`gridDirection()`** — no Oriel precedent anywhere (only `columns()` exists), and it is doubly narrow in v5: read at one site, and skipped entirely under both `inline()` and `grouped()`.
- **`fixIndistinctState()`** and **`disableOptionsWhenSelectedInSiblingRepeaterItems()`** — both open by calling `distinct()`, which Oriel does not have. Blocked on a missing primitive rather than expensive in themselves.
- **`hasDynamicDisabledOptions()`** — INERT on this surface. Its only two readers are `SelectColumn.php:509` and `Select.php:1589`, neither on a ToggleButtons path, against the sibling `isOptionDisabled` live at `ToggleButtons.php:109` as the positive control.

Include all four and this is an honest M.

## Two deliberate divergences, both narrowing

**The colour vocabulary is bounded where v5's is open.** An unknown name draws the default surface and warns in the development build, which is the divergence `HasToggleAppearance` already records. v5's array-valued custom shade map is refused with it.

**`boolean()` with `multiple()` throws where v5 draws it.** The two values are mutually exclusive, so a multi-select over them offers a reader "both yes and no". `CheckboxList` already refuses its own illegal combination at construction; this is the same discipline.

## One v5 behaviour reproduced on purpose, because it looks like a bug

A disabled option that carries a tooltip keeps its control ENABLED and says it is disabled through `aria-disabled` alone (`ToggleButtons.php:118`). A disabled element cannot show a tooltip, so disabling it outright would hide the explanation for the disabling. Ported with its positive control in the test: an option with no tooltip IS disabled, so the exemption is the tooltip doing it rather than `disabled()` failing.

## What the colour means, which v5 leaves to its CSS

An UNSELECTED option draws as an outline button whatever colour it declares. A row where every button wears its own colour says nothing about which one is chosen; the colour is what SELECTION looks like. v5 reaches the same place through its own `fi-btn` colour states, so this is the same behaviour stated rather than a divergence.

## What the visual pass caught, and the assertion that first missed it

The joined bar shipped clipping every label it had room to show: "Team only" painted as "Team on..." with empty space beside it, and "Public" as "Publ...". No suite could see it. Presence passed, the track count passed, and axe passed, because the element and its geometry were both exactly where they should be.

**The cause is that truncation belongs to ONE of the three layouts.** `columns(n)` gives every button a track it did not choose, so a long word has to be cut rather than overflow its neighbour. An inline row wraps instead. A joined bar is `w-fit` and sized BY its content, so `truncate` there cuts a label down to a width that was derived from the label.

**The first fix and the first assertion were BOTH wrong, and the way they were wrong is already on this project's record.** The assertion read the BUTTON's scroll extent, and the button is not the element that overflows — the span inside it is. Worse, it carried a `+ 1` tolerance for sub-pixel noise, and the span was over by exactly one pixel, so the tolerance swallowed the whole defect. The measurement came back clean while the screenshot beside it showed the clipping. This is the geometry-assertion lesson a second time: a geometry check can be the WRONG geometry, and a tolerance can be the thing that hides the finding.

The shipped assertion measures the span, with no tolerance, and was verified against the defect rather than against the fix: restoring truncation everywhere turns it red with two clipped spans, which are exactly the two the screenshot showed.

## Verification

- Wire: `fixtures/nodes/toggle-buttons.json` and `fixtures/nodes/toggle-buttons-multiple.json`, both ADDITIONS with parity builders. No fixture was modified.
- The load-bearing renderer assertions are the two that are about semantics rather than paint: the container's role and the native input type BOTH move with `multiple()`, each the other's positive control.
- Rule 9: the browser layer asserts the checked inputs after a click rather than the painted state, because a control that paints a selection and posts the default passes a DOM-only check.
- Axe: both modes on the new surface, plus the open tooltip as its own target per the ADR-0009 non-default-state rule.

## Amendment 2026-09-27 (ADR-0111)

The `gridDirection()` refusal in D3 is withdrawn: its ground, no Oriel precedent, fell when CheckboxList shipped the method, and ToggleButtons now carries it in CheckboxList's form, only `row` on the wire. The checkpoint elected v5's defaults for two renders this record shipped: `columns(n)` now fills down each column, where it filled across, and a grid button is as wide as its word, capped at its track so a long word still truncates, where it filled the track. `fullWidth()` and `size()` shipped beside them.

A claim in "What the visual pass caught" was never true of the page: the joined bar's `w-fit` does not apply, because the field frame's `*:w-full` rule overrides it, so the bar's own box has always spanned the field. Nothing paints that box, and its buttons hug their words, so no reader saw it; the browser layer now measures the buttons against the field instead of the box.

## Amended by ADR-0147 (2026-10-20)

The refusal of `disableOptionWhen()` at line 40 is discharged on its own terms: ADR-0147 D40 builds it once, on the shared options concern, for Select, Radio, CheckboxList and ToggleButtons, reusing the `CanDisableOptions` concern SelectColumn already had. A disabled option is drawn off and subtracted from the derived `in:` whitelist.

## Amended by ADR-0156 (2026-11-26)

The parity board's refusal of v5's enum fallbacks for colour and icon is withdrawn. `options(Enum::class)` also records the enum, and an unset `colors()` or `icons()` map is filled from an enum implementing Oriel's `HasColor` or `HasIcon` contract, keyed by option value as the declared maps are; a case answering null is left out.

## Amended by ADR-0158 (2026-11-26)

The refusal at line 42 is withdrawn: `distinct()`, `fixIndistinctState()` and `disableOptionsWhenSelectedInSiblingRepeaterItems()` are built on all four option fields (the last two also need the reactivity scan fix ADR-0158 records), so ToggleButtons has both members.
