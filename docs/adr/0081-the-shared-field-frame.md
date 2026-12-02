# ADR-0081: The shared field frame

- Status: accepted
- Date: 2026-09-14
- Bundle: the eleventh election's fourth and last session-shaped item, taken together with the bounded position readout's checkpoint, which closes that election

## Context

The eleventh election filed this as "the shared field frame, one missing seam behind THREE rows (M, and it is the cheapest way to buy all three)". Both halves of that sentence are wrong, and following its own citations is what showed it.

**It was never three ROWS.** The three it names are FusedGroup's child-wrapper suppression, the FIELD half of extra content injection, and the field-authoring ADR's "PHP-side field base carrying `name`". The third was not a parity row when the cluster was written: it lived as a conditional clause inside `Application-owned node types` (`filament-parity.md:383`), and ADR-0079 both split a row out for it and closed it the same day, which its own cell records ("The FIELD half now has its own row"). So the cluster was **two rows and one pool item**, and one of the three was already gone before this session opened.

**And the frame does not buy FusedGroup's row.** The suppression the cluster names is real and it is exactly where the record said to look — `FusedGroup::configureChildSchema()` calls `$schema->fieldWrapperView('filament-forms::plain-field-wrapper')` (`schemas/src/Components/FusedGroup.php:198` at v5.8.1), so a fused group swaps its children's field wrapper for a bare one. That is only expressible because v5 has ONE named field wrapper to swap. Oriel had none, which is the seam, and the frame supplies it. But the row also needs the fused visual treatment and the error aggregation over children's state paths, neither of which a frame provides. So the frame is FusedGroup's **prerequisite**, not its delivery, and that row does not move.

**What v5's own factoring says, and it is the strongest evidence the seam is real.** `FusedGroup::toEmbeddedHtml()` carries a comment reading "Field wrapper rendering (inline, same as `Field::wrapEmbeddedHtml()` but with custom errors)" and then duplicates it. v5 hand-copied its own field frame because it needed one variation on it. A framework duplicating a block rather than parameterising it is a framework telling you that block is one thing.

### The demand, measured at the consumer rather than inherited

Read at the consumer's HEAD of the day, read-only. Its form field template directory holds 26 blade files, and the election's "21 of 26 carry a help icon" is numerically right and misleading as a gap: the other five are not labelled field templates at all (two are loop/dispatcher wrappers, one is a shared word-counter partial, and two are label-less pseudo-types). **All 21 of the 21 labelled field types carry it**, through one shared help icon macro in its first-party platform package, so the real figure is 21 of 21 rather than 21 of 26 with five gaps.

Three further facts steer the design rather than merely confirming the demand.

- The icon is a **sibling immediately after `<field-label>`**, inside the same `div.field-label` (verified by reading `text`, `address` and `checkbox` end to end). That is v5's `afterLabel` position exactly.
- It is a **hover tooltip** (`span.af-icons-help.trigger-tooltip` with `data-content`, wired by `TooltipAttacher`), and **always plain text**: all 24 call sites pass only the first argument, so the macro's `$html` branch renders `data-html='false'` every time. The HTML mode exists and is never exercised.
- the consumer uses three other positions, and only three: hint text **below the whole field** (universal except `content`, and explicitly HTML there), an error message **after the field** (18 of 21), and counters **after the field** (2 of 21). No above-label, no before-field, nothing else.

### Filament v5, verified at v5.8.1 (`2a8d99a`) on a fresh clone

Unmoved for a third consecutive election, confirmed by tag listing rather than assumed.

- `Field.php:47-65` declares **ten** position constants; `Entry.php:40-54` declares **eight**. The parity row's counts are exact. The two a Field adds are `ABOVE_ERROR_MESSAGE` and `BELOW_ERROR_MESSAGE`, and the asymmetry is structural: an entry displays a resolved value and has no error message for content to sit around.
- The hint family is `Concerns\HasHint` — `hint()`, `hintColor()`, `hintIcon()`, `hintIconTooltip()`, `hintAction()`, `hintActions()` — and **`setUpHint()` pushes its Text and Icon into the component's own `afterLabel()` slot**. So in v5 the hint is a PRESET OVER the extra-content mechanism rather than a sibling of it. That is the fact that decides D2.
- `helperText()` is a separate one-method trait whose whole body is `$this->belowContent(...)`. Oriel's existing `helperText` prop is therefore already one of the ten positions wearing a name.
- **`FusedGroup` does not use `HasHint` at all** (only `HasHelperText`), positive-controlled against the identical grep matching `Field.php:39` and `Entry.php:29`. So the cluster's "FusedGroup wants the same seam" is true of the POSITIONS and false of the hint family.

### One coverage hole, found while measuring

**The hint family has no parity row.** `hint()` appears in `filament-parity.md` exactly once, as an aside inside the `Hidden` row, against a positive control of two `helperText` hits. So every count in the inventory has been reading it as coverage, which is the same class the 2026-08-17 depth sweep found four times over — and it sits precisely where the only measured consumer demand is.

## Decisions

### D1: The ten positions are named slots, and the vocabulary is a trait pair

ADR-0002 already gives a component a named region carrying a node list, minimised away when empty. That IS v5's mechanism too, whose own setters are `childComponents()` calls under a position key. So nothing new is built: `HasExtraContent` (the eight shared) and `HasErrorMessageContent` (the two a field adds) are a vocabulary over a mechanism that shipped in v1.

The split into two traits is v5's asymmetry made structural rather than commented. `Field` uses both, `Entry` uses the first, and an entry has no `aboveErrorMessage()` to call — refused by absence rather than accepted and dropped, which is the treatment ADR-0049 D4 gave `Hidden::label()`.

Method names are v5's camelCase per standing rule 1; wire names are the kebab-case the protocol schema constrains a slot name to. Neither vocabulary leaks into the other, and that mapping is pinned.

### D2: The hint family is PROPS, and that is a deliberate divergence

v5 composes its hint as child components in `afterLabel`. Oriel carries `hint`, `hintIcon`, `hintIconTooltip` and `hintColor` as props on the field, drawn by the frame.

The reason is a missing node type rather than a preference. **Oriel has no `Icon` NODE.** The icon registry ships and the icon cell renderer ships, but an icon-as-a-schema-component does not, so v5's preset has nothing to compose. Manufacturing one so that a preset could build it would be adding a node type for a preset's benefit, and the board already carries `Icon` as its own sized prime.

Nothing is narrowed by this. The slot stays the general door: an author who wants an arbitrary node beside the label writes `afterLabel([...])` and gets it, including an `Action`. What the props buy is that the commonest case — the one all 21 consumer templates use — costs one method call rather than a node list.

Two members are refused rather than ported, both as redundancy:

- **`hintIconTooltip()`** — the tooltip is `hintIcon()`'s own second argument, which is v5's signature too. A separate setter would express nothing new and would add an ordering hazard, since a tooltip set before its icon has nothing to attach to.
- **`hintActions()`** — the `after-label` slot already takes an Action node. v5 needs the method because its hint IS a child list; here it would be a second way to say one thing.

**The tooltip is the icon's accessible name, not only its hover text.** This is a port rather than an improvement, and v5 gets it right for a reason worth keeping: `Icon::toEmbeddedHtml()` records in its own comment that an icon SVG carries a baked-in `aria-hidden="true"`, which removes it and every attribute on it from the accessibility tree, so v5 appends a visually hidden span carrying the tooltip text. The frame does the same. An icon with no tooltip is decorative and is hidden outright rather than announced as an unnamed graphic.

### D3: The frame is a shared component, and it closes an accessibility defect nothing was catching

Twenty-one adapters composed `<Field>/<FieldLabel>/<FieldDescription>/<FieldError>` in the same order over the same vendored primitives (re-measured today: 21 importers of `FieldLabel`, against the record's positive control of 7 for `OrielEntryFrame`, both exact). `useOrielField` owned the VALUE half of that shared job and always did. The chrome half had no owner, which is why ten positions would otherwise have cost twenty-one edits each.

**The defect the extraction surfaced is the part worth recording.** No field adapter associated its helper text or its error message with its control: `aria-describedby` appears eight times across the renderer and **not once on a field's input** — the eight are a KeyValue duplicate-row warning, Wizard and Tabs step errors, a Phone dial-code, and three prose comments — against a positive control of thirty-five `aria-invalid` sites. So a screen reader announced the control and its name and stopped, and the helper text and the validation message were reachable only by browsing.

**axe never saw it**, because a missing description association is not a violation rule, which is how it survived a suite that gates accessibility at serious level on every page in both modes and that was widened this month to read `incomplete` as well. The frame mints the ids and hands the control one `describedBy` through its scoped slot, so the association is made once instead of twenty-one times or never.

One structural divergence had to be absorbed rather than flattened: `OrielCheckbox` and `OrielToggle` paint the control BEFORE the label and group the chrome inside a `FieldContent`. That is the vendored primitives' own pattern, so `controlFirst` names it rather than special-casing it, and the chrome block is written once behind a fragment wrapper — duplicating it under a `v-if`/`v-else` would put the frame's whole point back into two places.

### D4: The entry half ships with the field half

Eight positions on `OrielEntryFrame`, which already existed with 7 importers, so it is one insertion point per position rather than an extraction.

The four label positions render inside the `<dt>` and the four content positions inside the `<dd>`. That is not a placement preference: HTML permits only `<dt>`, `<dd>` and grouping `<div>`s as children of a `<dl>`, so a node placed between them would be invalid markup. Both are flow-content containers, so any node is at home in either, and an entry declaring no extra content emits byte-identical DOM to what it emitted before.

## What shipped

Core: `HasExtraContent` (eight positions, shared by `Field` and `Entry`), `HasErrorMessageContent` (the two a field adds), `HasHint` (`hint`, `hintIcon`, `hintColor`), one fixture, and `docs/05-forms/27-field-chrome.md`.

Renderer: `components/fields/OrielFieldFrame.vue`, the twenty-one field adapters delegating to it, the eight positions on `OrielEntryFrame` with its seven adapters passing their slots, and `circle-question-mark` in the icon registry.

## Consequences

- There is now one field wrapper, so FusedGroup's child-wrapper suppression has something to swap. That row stays `missing` on the fusing and the error aggregation, with its prerequisite recorded as met.
- Every field's helper text and error message are announced to a screen reader. This is a behaviour change on twenty-one surfaces that no existing test asserted, in either direction.
- `helperText()` is now visibly one of the ten positions rather than a separate idea, which is what v5's own one-line trait says it is.

## Rejected

- **`hintIconTooltip()` and `hintActions()`** — redundant against a two-argument `hintIcon()` and an open `after-label` slot (D2).
- **An `Icon` node built to carry the hint** — a node type added for a preset's benefit (D2).
- **The two error-message positions on an entry** — correctly absent; an entry has no error message (D1).

## References

- ADR-0002 (the named-slot mechanism this is a vocabulary over), ADR-0036 E1/E5 (the entry frame and its no-leak property), ADR-0049 D4 (refusing an inert setter by absence), ADR-0016 (concern-trait placement and internal decomposition), ADR-0009 amendment 2026-09-09 (the axe gate that still could not see this).
- Filament v5.8.1 (`2a8d99a`): `forms/src/Components/Field.php`, `forms/src/Components/Concerns/HasHint.php`, `forms/src/Components/Concerns/HasHelperText.php`, `infolists/src/Components/Entry.php`, `schemas/src/Components/FusedGroup.php`, `schemas/src/Components/Icon.php`.
- the consumer at its HEAD of the day: its form field templates and its platform package's help icon macro.

## Amendment (2026-11-29): a field's own action, re-examined, built

The maintainer sent the refusals back for re-examination: ADR-0060 refused `prefixAction()`/`suffixAction()` because "a real button in the affix slot is an Action, with its own dispatch, authorization and modal surface, which Oriel already models as an Action node rather than as chrome on a field", and ADR-0081 refused `hintActions()` because "the `after-label` slot already takes an Action node". v5 at 5.9.0: `forms/src/Components/Concerns/HasAffixes.php` (`prefixAction()`, `prefixActions()`, `suffixAction()`, `suffixActions()`), `forms/src/Components/Concerns/HasHint.php` (`hintAction()`, `hintActions()`, pushed into `afterLabel()` by `setUpHint()`), `support/resources/views/components/input/wrapper.blade.php` (prefix actions first, suffix actions last), `actions/src/Action.php` injecting `component`/`schemaComponent` as the field and `state`/`schemaComponentState` as its state, and `schemas/src/Components/Utilities/Set.php`, which writes any component by its path `withHidden: true` and never asks whether it is disabled. Both grounds were true of what Oriel could draw, not of what an author could do: an affix had no place for a node, and an after-label Action could not write the form. ADR-0159 has since made a state writing closure run on the form's reactive pass, so the remaining gap is the place and the injection. Verdict: BUILT.

`HasAffixes::prefixAction()`, `prefixActions()`, `suffixAction()`, `suffixActions()` put Action nodes in the field's `prefix-actions` and `suffix-actions` slots, drawn by the renderer's `OrielAffixes` outermost on each side, on every surface the concern serves. `HasHint::hintAction()`, `hintActions()` add to the `after-label` slot (a `Hidden` field refuses them, as it refuses the hint). `Form::callStateWriter()` hands an action found in a field's slot the field as `component` and `schemaComponent` and its posted state as `state` and `schemaComponentState`. A disabled or hidden target is written, as v5's `Set` writes it; the action of a hidden field runs nothing, as any hidden action. Divergences: the methods take an `Action`, not v5's `Closure` returning one; `$isInline` stays refused (ADR-0060).

Tests: core `tests/FieldAffixActionsTest.php` (the slots and keys, a suffix action copying its field's `$state`, a prefix action through `$get`, a hint action through `$component`, a disabled and a hidden target written, a hidden field's action not run, the Hidden refusal); renderer `tests/state-writing-actions.test.ts` (the row order and the three clicks' reactive bodies). Owed browser proof: the written value drawn in the target field after a real click, and an axe scan of a field with affix actions in light and dark.

## Amendment (2026-12-02, code review R2-03)

A Repeater and a Builder draw through the field frame, as every other field does. Each had a hand built label, description and error, so its `hint()`, `hintIcon()`, `hintColor()`, hint actions, `extraFieldWrapperAttributes()` and the ten extra content positions were sent on the wire and never drawn, where v5's field wrapper draws them for every field. The frame now owns the label row, the helper text and the error of both. The change is visible to a reader: a repeater or builder that sets any of these now shows it, the label sits in the frame's label row beside the hint at its trailing edge, and the row is a pixel taller than the bare label was. `data-slot` and `data-oriel-repeater` or `data-oriel-builder` stay on the same root element, so no selector moves. BREAKING (rendering only, no wire or export change). Tests: renderer `tests/repeater-builder-frame.test.ts`, playground `OrielItemFlagsTest` 'paints a repeater's and a builder's hint at the trailing edge of the label row, in both modes'.
