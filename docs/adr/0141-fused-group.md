# ADR-0141: FusedGroup

Status: accepted. Builds the last elected `missing` row, v5's `FusedGroup`, and leaves it `partial` on the remainder named at the end. A node kind is added, `fused-group`, with plain props only: no reserved name was added and the protocol integer stays 1, with a changelog entry in `docs/26-the-wire-protocol.md`. Two fixtures were added from the server's actual output.

## Terms used in this record

- **A member**: a field inside the group. **Frameless**: drawn without its own label row, helper, hint, error or extra content positions.
- **The frame**: `OrielFieldFrame.vue`, the one place a field's label, error and ten positions are drawn.
- **The shown error**: the one message the group draws for all its members.

## Context

ADR-0106 refused FusedGroup for want of a consumer. The maintainer elected it as the last missing row. v5.9.0 (`222ece3`, re-confirmed at a fresh clone and unchanged) has it in `packages/schemas/src/Components/FusedGroup.php` (458 lines) with its styles in `packages/schemas/resources/css/components/fused-group.css` and its docs at `packages/forms/docs/01-overview.md:507-584`. It is a Component, not a Field: it owns label chrome, ten positions, a grid and an error walk, and its members are ordinary fields. **Two premises of the brief failed at the clone.** v5 does not restrict the members in PHP: the docs say four field kinds "can be fused together the best" and the class accepts anything. And its `helperText()` is accepted and never drawn: `toEmbeddedHtml()` renders the label, the content and the error inline and never reads the helper text when the default field wrapper is in use.

## Inventory (v5.9.0, 222ece3)

`FG` is `packages/schemas/src/Components/FusedGroup.php`. Every row was read at the clone.

| # | Member | v5 citation | Oriel seam | Size | State |
| --- | --- | --- | --- | --- | --- |
| 1 | `make(schema)`, members | FG:61-75 | `FusedGroup::make()`, `schema()` | S | built |
| 2 | `label()`, `hiddenLabel()` | FG:25, 331-332 | `HasLabel`, the frame | S | built |
| 3 | `inlineLabel()` | FG:306 | `HasInlineLabel`, `Component::cascadesInlineLabel()` | S | built, resolved on the group and not cascaded into frameless members |
| 4 | `columns()`, a member's `columnSpan()`, `gap(false)` | FG:77-82, overview:552-584 | `HasColumns` (default 1), `OrielGridContext` `fused` | M | built |
| 5 | one border, one focus ring, rules between members, rounding | fused-group.css | `.oriel-fused-group` rule, the group's classes | M | built |
| 6 | frameless members | FG:195-218 (plain field wrapper) | the frame's fused branch | M | built, members named by a hidden label |
| 7 | error walk: first failing member, first message | FG:226-262 | `OrielFusedGroup` over `errorsFor()` | M | built |
| 8 | nested rule errors (`{path}.*`) | FG:259-269 | `errorsFor()` already folds dotted keys | S | built, no code of its own |
| 9 | `showAllValidationMessages()` on a member | FG:239-257 | none: no such member setting here | S | parked behind a Field-wide `showAllValidationMessages()` that Oriel does not have; the group shows the first failing member's first message; reopens with that setting |
| 10 | group role, `aria-labelledby`, `aria-describedby`, `aria-invalid` | FG:289-299 | `OrielFusedGroup` | S | built |
| 11 | required mark from the members | FG:444-458 | `FusedGroup::resolveProps()` | S | built |
| 12 | the ten extra content positions | FG:87-177, 184-218 | `HasExtraContent`, `HasErrorMessageContent`, the frame | S | built |
| 13 | `extraFieldWrapperAttributes()` | FG:25, 336 | `FusedGroup::extraFieldWrapperAttributes()` | S | built |
| 14 | `relationship()` | FG:30 | `EntanglesStateWithSingularRelationship` | S | built |
| 15 | members limited to four kinds | overview:509-514 | `FusedGroup::schema()` | S | built stricter, see D2 |
| 16 | `helperText()` | FG:28 | refusal | S | refused, see D5 |
| 17 | `disabled()` cascading to the members | `CanBeDisabled::isDisabled()` through the container | none: no container cascades disabled | M | filed |
| 18 | actions as members | fused-group.css `.fi-sc-actions` | none | S-M | filed |
| 19 | custom field wrapper views, published view override | FG:36, 304-335 | none | XS | refused: Blade views |

## Decisions

**D1. The node is plain and the renderer derives the rest.** `fused-group` carries `label`, `hiddenLabel`, `columns`, `required`, `inlineLabel` and the raw `extraFieldWrapperAttributes`; the ten positions ride as slots; the members are the children. The group is required when any direct member is required, evaluated at serialization so a closure reading state works. Fixtures `fused-group.json` and `fused-group-chrome.json`.

**D2. Members are limited, and refused with grounds when the group is built.** A text input, select, date picker, date time picker, time picker or color picker. v5's docs name four and fold the time picker into the date time picker. A checkbox, textarea, repeater, layout or prime fails in `schema()` naming the member. Divergence: v5 accepts anything and renders it broken.

**D3. Every member needs a label, and the frame keeps it hidden.** The frame's fused branch draws a visually hidden `<label for>` for each member (the same `OrielFieldLabelRow` the framed draw uses, so a control named by `aria-labelledby` resolves too). v5 leaves a fused member to its placeholder, which names nothing to assistive technology (the doctrine's accessibility line). A member whose label resolves to nothing, a closure returning null or an empty string, is refused at serialization; the review found the first check read the raw prop.

**D4. One frame for the group, no frame for the members.** The group renders through the shared frame (label, hidden label, inline label, required mark, ten positions, wrapper bag), and its control slot holds a `role="group"` box labelled by the group's label and described by its message. The members find the fused context and draw only their hidden label and their control. The error: the first failing direct member in document order and its first message (v5's `$errors->first()`), shown once under the group. The failing member keeps its own `aria-invalid`; only the member that produced the shown message points `aria-describedby` at it (the review found every member pointed at it). Under the fusing, the group owns the border, the radius and the ring, the members' own boxes are taken off by one unlayered rule, and each grid item draws its leading and top rule with the grid pulled back a pixel under the group's clip, so an uneven last row leaves no bare track. The focused member draws an outline inside the group (the review found the removed ring left nothing to tell which button had focus), and the rule that strips the box is scoped to popover triggers so a select's create and edit buttons keep theirs.

**D5. `helperText()` and `disabled()` are refused.** v5's `helperText()` is drawn nowhere by the default wrapper; the refusal points at `belowContent()`. `disabled()` would have to cascade to the members and no container here cascades disabled (a `Section` has no `disabled()`), so it is the shared container gap, filed M, and the refusal says to disable the members.

## The review

An adversarial slice (Opus) read the server class, the frame, the group, the grid, the CSS and the demo, and drove the live page with keyboard focus. **Confirmed and fixed:** (1) the member label check read the raw prop, so a closure returning null or an empty string passed and left the member unnamed, now resolved and tested for both; (2) every member's `aria-describedby` pointed at the one shown message, so a valid sibling was described by another member's failure, now only the member that produced it; (3) the stripped box took the select trigger's focus ring with it and left no per control indicator (WCAG 2.4.7), now a 2px outline inside the group, pinned at the browser layer; (4) `[data-slot="button"]` also matched the select's create and edit buttons and the disabled tint, now scoped to popover triggers and the background rule removed, pinned by a source assertion only, since the demo draws no select with create. **Recorded:** a member's own `extraFieldWrapperAttributes` and its hint, helper text and positions are dropped by the frameless draw, documented in the page; time unit inputs carry no `aria-describedby` of their own, so the group's message reaches them through the group box only; a member's affix text sits flush with the group border (cosmetic, no affixed member in the demo). **Cleared with the line that clears each:** hidden members leave the wire server side, relationship renamed members agree between the group and `useOrielField` through one injected context, repeater items and wizard steps resolve names through the same item context, Precognition and retired verdicts and `zip.1` style keys all pass `errorsFor()`, the six allowed classes are final and the allowlist is a strict `in_array`, popover content is portaled and the combobox list is positioned `fixed` so the group's clip does not cut either, RTL uses `border-s` and `-ms-px`, the group label id resolves.

## Verification

Core, Pest unit layer: `FusedGroupTest` 0 to 19 (measured by junit per class), `ContainerRelationshipTest` +1 (a HasOne saved through the group), `BuilderParityTest` +4 and `ProtocolFixturesTest` +2 (the two fixtures, by fixture and by schema), `DocsSnippetsTest` +2 and `DocsGuardTest` +1 (the page). Renderer, vitest: `fused-group.test.ts` 14 plus two fixture rendering cases, mounting the real adapters with a form context. Playground Feature: `OrielFusedGroupTest` 5 (node shape, the failing member's own key, the positive control, one Precognition validate-only pass answering only `zip`, and the CSRF pair through the enforce rebinding, 419 without the token and a redirect with it). Playground Browser: `OrielFusedGroupTest` 17, geometry (one border painted by the group and none by any member, controls inside the box, stacked at 1280 and 390, side by side from md with a doubled span and an uneven last row, nothing overflowing at 390), accessible names computed the way axe computes them for the group and every member in both layouts, the one error under the group with the failing member invalid and described by it, the Precognition request asserted at the client (header names `zip`, body carries the value) with the error landing under the group, the keyboard outline, and axe in both modes at both widths, with an error showing in all four. Rule 6: no transport beyond the form POST; the Precognition pass is proven at both layers above.

Mutants, each run by the session after committing with the diff stat before and after and a trap restoring the file: core, the inline label stop (2 failed), a dropped control kind (1), the required derivation (2), the label refusal (1), the error positions trait (3), the node type (4), the container interface (1); renderer unit, last instead of first failing member (1), the group's `aria-invalid` (1), its `aria-labelledby` (3), the member's `aria-describedby` (1, twice), the hidden label class (2), a dropped first message slice (1, a survivor until a multi message test was written), a two column default (1, a survivor until a no breakpoint class assertion was written), the button scope (1, source assertion); browser layer, rebuilding both bundles each time, the stripping rule (1 failed), the group's `fused` flag (5), the frameless branch (4), the outline (1). One mutant of the grid item rules was stopped by the build's `check:classes` before the browser could run it, which is that guard doing its job.

## Remainder, sized

`disabled()` cascading to members (M, every container's gap). Actions as members (S-M). A per member `showAllValidationMessages()` (S, waits on the setting existing on fields). Both open items keep the row `partial`.

## Amendment: `helperText()` is built, and the refusal's ground was false

D5 refused `helperText()` because "v5 accepts it and its default wrapper draws nothing". That is false. v5's `helperText()` is `belowContent()` sugar (`packages/forms/src/Components/Concerns/HasHelperText.php:12-25`), `FusedGroup` uses the trait (`FusedGroup.php:28-35`) and draws the below content schema before the error list (`:347`, `:417`). The inventory's first-draft premise at the top of this record, and row 16, are superseded: `helperText()` is built as `belowContent()` with one text, and `disabled()` stays refused on its own ground (D5, second half) and the custom wrapper views of row 19 stay refused as Blade views, now named in the parity row. The mechanism and tests are in ADR-0142 D1. The renderer's CI sentence in the session report lineage that said `b91f7c9` had no push run was wrong: it has run `36961933131`, success.
