# ADR-0158: The repeater distinct family

Date: 2026-11-26
Status: accepted and built (2026-11-26). Framework lane of the showcase rebuild (maintainer decision of 2026-11-26: feature parity with the Filament demo). Choices nothing settled were defaulted to v5's shape and are listed under Defaulted.

## Context

The demo's order form repeats `items` (a relationship repeater in table mode), and each row picks a product with `Select::make('product_id')->options(...)->searchable()->distinct()->disableOptionsWhenSelectedInSiblingRepeaterItems()`: a product chosen in one row is drawn disabled in the others and refused on save. Oriel had none of the three v5 members, and ADR-0091 (line 42) and the ToggleButtons parity row refused two of them for want of `distinct()`. ADR-0073 (its divergence list) declined `distinct()` as sugar over "an ordinary Laravel rule an author passes to `rules()`".

That premise is false on an item field. ADR-0073 D3 compiles each row's rules against the row alone (`ItemRules::compile()` parses a one-row slice), so `rules(['distinct'])` on `items.*.product_id` lands on the concrete key `items.0.product_id`, `Validator::getPrimaryAttribute()` finds no wildcard, and `distinct` sees one value. It always passes (`tests/RepeaterDistinctTest.php`, "is vacuous"). The FormRequest spelling `'items.*.product_id' => 'distinct'` still works, because there Laravel expands the wildcard over the whole payload.

Three more defects surfaced on the way, each proven red before its fix:

- A disable condition that reads state never made a form reactive. `Field::needsReactivity()` counted `afterStateUpdated` and closures in `props`, and `disableOptionWhen()`'s conditions live in a private trait array, so a form whose only state reader was `disableOptionWhen(fn (Get $get, ...) => ...)` serialized non-reactive and its flags never refreshed.
- An item field's `afterStateUpdated` ran on the template field. `Form::fieldAt('items.1.product_id')` returned the unexpanded template field named `product_id`, so the hook saw `$state` as `null` and a relative `$set('qty', ...)` wrote the form root, not the row. The demo's order form uses exactly this hook (picking a product fills the row's unit price).
- A removal left every remaining row's server-computed state stale until the next pick, since the renderer removes an item with no round trip.

## Where v5 does the work (re-read 2026-11-26 at `5.x`)

- `distinct()` (`forms/src/Components/Concerns/CanBeValidated.php`) is a closure rule on the field. It passes on blank state and outside a repeater or builder item (`getParentRepeater()`, the nearest `Repeater` or `Builder`, `schemas/src/Components/Concerns/CanBeRepeated.php`). It reads the parent's raw state minus its own item key, plucks the field's path within the item (`after("{repeater}.")->after('.')`, so a builder block's `data.field`), and fails: for boolean state, when this and a sibling are both true (`distinct.only_one_must_be_selected`), or when none is true and the field is required (`distinct.must_be_selected`); for array state, on any intersection with a sibling's list; otherwise when a sibling holds an equal value (loose `contains`), with Laravel's `validation.distinct`. A `distinct` key in `validationMessages()` overrides the message. Server only.
- `disableOptionsWhenSelectedInSiblingRepeaterItems()` (`CanDisableOptionsWhenSelectedInSiblingRepeaterItems.php`, on Select, Radio, CheckboxList, ToggleButtons) calls `distinct()` and `live()`, then `disableOptionWhen($closure)` with the default `merge: false`, replacing earlier conditions. The closure plucks the same path from every item, flattens lists, unwraps backed enums, diffs out the field's own state, drops blanks, and disables an option a sibling holds. It runs at render, so each Livewire round trip recomputes the set on the server. Select's `in` rule refuses a disabled option, so enforcement is doubled.
- `fixIndistinctState()` (`CanFixIndistinctState.php`, on the four plus Checkbox and Toggle) calls `distinct($condition)` and `live(condition: $condition)`, then an `afterStateUpdated` that, for a filled state, sets each sibling holding the same value to `null` (`===`), a true boolean sibling to `false`, and removes the overlap from a list sibling.
- Nested repeaters: siblings are the nearest owner's items only. A Builder counts as an owner. Table mode changes nothing, since it is the same state.
- Select's search results and `getOptionsForJs()` carry `isDisabled` per option, and `hasDynamicOptions()` is true whenever a disable condition is a closure.

## Oriel's seam (rule 10)

v5 does all three in PHP: a validation closure, a render-time option flag, a state hook. Oriel owns every one of those seams: field rules compose into the FormRequest (ADR-0073), option flags are `disabled: true` on the pair (`CanDisableOptions`) re-serialized on each reactive round trip (ADR-0048 D1), and hooks write through `$set` into `reactiveWrites`. The disabled set is therefore computed on the server, the same closure on first paint and on each round trip, and the `in` whitelist subtracts exactly that set, so what is drawn disabled is what validation refuses. A renderer-side computation was rejected: it needs a new prop, a second TypeScript implementation of the rule the server must still repeat, and it would cover only this one case, not an author's own sibling-reading `disableOptionWhen()`.

## Decision

- `Field::distinct(bool|Closure $condition = true)`, v5's algorithm as one closure rule (it survives the per-row compile because it reads the form state, not the validator's row slice). Siblings come from `Field::siblingItemStates()`: the field's name `{owner}.{index}{tail}` (`items.2.product_id`, `content.0.data.product_id`, a simple repeater's `tags.1`, the template's `items.*.product_id`) gives the owner's rows through `$get`, and each sibling's value at the same tail. A boolean field (Checkbox, Toggle) takes the boolean branch by class, reading `true`, `1` and `"1"` as true, since Oriel posts booleans from more than one shape. Messages: `validationMessages()` keys `distinct`, `distinct.only_one_must_be_selected` and `distinct.must_be_selected`, else Laravel's `validation.distinct` and two new `oriel::validation.distinct.*` lines with v5's wording.
- `disableOptionsWhenSelectedInSiblingRepeaterItems()` on the four option fields (`NormalizesOptions`): `distinct()`, `live()`, and `disableOptionWhen()` replacing earlier conditions, as v5. The template's key is `*`, so a row added with no round trip already has every chosen value disabled.
- `fixIndistinctState(bool|Closure $condition = true)` (`Fields/Concerns/CanFixIndistinctState`) on the four and on `BooleanField` (Checkbox, Toggle), v5's three branches through `$set(..., isAbsolute: true)`.
- `NormalizesOptions::needsReactivity()` counts a disable condition that reads state (`$get`, `$set`, or a parent), as visibility conditions already count.
- `Form::fieldAt()` resolves an item path to a clone bound to that row (`OwnsSubtreeState::itemSchemaFor()` with the posted row), so an item field's hook sees its own state and resolves relative paths in its row. A Builder block's path (`content.0.data.text`) now resolves too.
- Renderer: removing an item from a repeater or builder that holds any `live` field asks the form for a re-evaluation with no updated path (`OrielFormContext.reevaluate()`, so no hook runs), and the answer re-serializes the remaining rows' options. Reorder needs none: the disabled set of a row depends on the other rows' values, which a reorder does not change, and each item keeps its nodes. An add needs none: the template already holds every row's pick.

## Wire

No change. `disabled: true` on an option pair, `live`, `reactive` and `reactiveWrites` all exist; no fixture moves and no builder is added.

## Divergences from v5

- The boolean branch is chosen by the field's class, not by `is_bool($rawState)`.
- Equality is PHP's loose `in_array`, as v5's `contains()` for scalars; v5 compares lists with `array_intersect` (string cast), Oriel loosely, so a nested array in forged state is a miss rather than a warning.
- `disableOptionsWhenSelectedInSiblingRepeaterItems()` on an open option set (relationship, `optionsUrl()`, `getSearchResultsUsing()`) is refused at serialization by the existing ADR-0091 guard, since the options route serves no form state and so cannot compute the set, and no whitelist would refuse it. v5 serves `isDisabled` in its search results. `distinct()` alone works on any select. See Gaps.
- A removal costs one round trip only when the field holds a live field; v5 makes one on every removal.
- Nested repeaters stay refused by `ExpandsItemSchemas::guardNoNestedSubtreeState()` (ADR-0043), so "siblings of the nearest owner" has only one level to mean.

## Defaulted

- `distinct()` outside an item is a no-op, as v5, rather than refused (the research recommended refusal; v5's shape is the tiebreaker, and a field reused in and out of a repeater stays legal).
- `rules(['distinct'])` on an item field stays vacuous, as it is in v5 (Livewire validates the concrete key there too). The docs point to `distinct()`; nothing refuses the string.
- The removal re-evaluation is gated on any `live` field in the owner, not on the distinct family alone, since any live row field may read its siblings.

## Gaps

- The disabled set on an async or relationship select inside an item: needs the options route to receive the item state (or `optionsUrlQueryUsing()` to carry the sibling values). Not built; the demo uses a static map.

## What it amends

- ADR-0073, divergence list ("`unique()`/`exists()`/`distinct()` as field helpers are not ported"): `distinct()` is ported here, and the claim that it is an ordinary rule is false on an item field (amendment note added there).
- ADR-0091, line 42: both refused members are built (amendment note added there).
- ADR-0048: the reactivity scan counts state-reading disable conditions, and an item field's hook runs on its row.
- `docs/filament-parity.md`: the ToggleButtons row's refusal is lifted, and the Repeater and `rules()` rows name the family.

## Tests

`tests/RepeaterDistinctTest.php` (Pest): the vacuous string rule; `distinct()` refusing a duplicate on every row that holds it with the row path and message, accepting distinct rows, a lone row and blank rows, a custom message, multiple selects, booleans (one true, required), a Builder, table mode, and outside a repeater; the sibling disabling on first paint (rows and template), after a pick, a removal and a reorder, a submitted sibling value refused, a value held by this row and a sibling, a multiple select, Radio, ToggleButtons, CheckboxList, and the open-set refusal; `fixIndistinctState()` for a scalar, a boolean and a list; the reactivity scan with its positive control; an item hook's state and relative `$set`. Renderer: `tests/repeater.test.ts`, a removal asks for one re-evaluation when a field is live and none otherwise.

## Owed (rule 3, on the playground's Orders form, built by the shop lane)

One browser flow on the reactive round trip channel: pick a product in row 1, assert row 2's option for it is drawn disabled (`aria-disabled` or `data-disabled` on the option in the open listbox) after the recorded reactive request settles; remove row 1 and assert the option is enabled again after the removal's request (rule 9: assert the request is sent, rule 12: wait on it). Plus the screenshot review of a disabled option in the searchable select, light and dark. Validation, flags and writes are proven in Pest and need no browser test.

## Amendment (2026-11-26, verification)

The verifier found one defect and fixed it red first. `Form::itemPath()` took a one-segment owner and required a remainder, so the field behind a simple repeater's row (`tags.1`) or an item of a repeater named with a dot (`meta.items.0.product_id`) was never found: `fixIndistinctState()`, like any `afterStateUpdated` there, silently did nothing and its writes were dropped, where v5 runs it in both. The index is now the first numeric segment and the remainder is optional; a written path that names a field exactly still writes that field. Tests added for what the first round did not cover: `fixIndistinctState()` in a simple and a dotted repeater, the disabled set across a Builder's blocks and a simple repeater's rows with their templates, distinct rows passing the whitelist on save, and a relationship repeater filled from its records (disabled set on first paint, duplicate refused on save with `_key` posted).

Two corrections to the record above. The boolean branch reads state through `FILTER_VALIDATE_BOOL`, so `"on"`, `"yes"` and `"true"` also count as true, not only `true`, `1` and `"1"`. `siblingItemStates()` takes the last numeric segment of the name as the index while `itemPath()` takes the first, so an item field whose own name holds a numeric segment (`dims.0`) resolves its siblings wrongly; Oriel names no such field in its docs, and the case is left untested.
