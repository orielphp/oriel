# ADR-0164: The fields bundle

Date: 2026-11-27
Status: accepted and built (2026-11-27), with `stripCharacters()` left as a gap. Framework lane of the showcase rebuild (maintainer decision of 2026-11-26: feature parity with the Filament demo). One section per member, in the order built; each re-read against Filament `5.x` before it was built.

## Context

The demo's forms, tables and infolists use field members Oriel lacked: a number input's bounds, an input mask, a placeholder on a select and on a blank cell, long text set as prose, a checkbox list's responsive columns, a date column's range summary, and an entry whose state stands without a record.

## Member 1: TextInput minValue() and maxValue()

**Where v5 does the work.** `forms/src/Components/TextInput.php`: `minValue($value)` and `maxValue($value)` take a scalar or a closure, write the input's `min` and `max`, and register `min:{value}` and `max:{value}` rules when the value is filled. `step()` comes from `HasStep`, which Oriel already had.

**Decision.** `minValue()` and `maxValue()` on `TextInput` take `int|float|string|Closure|null`, cross the wire as `minValue` and `maxValue` (dropped when they resolve blank) and derive `min:` and `max:` under composition. The renderer binds them to the input's `min` and `max`. New fixture `nodes/text-input-bounds.json`.

**Divergences.** None. As in v5, `min:` compares the number only when a numeric rule is present (`numeric()`, `integer()`), and a length otherwise.

**Tests.** Red first: core `FieldsBundleTest` "sends the bounds as the input attributes and derives v5's min and max rules" (failed: no such method); renderer `fixture-rendering` "renders nodes/text-input-bounds.json" (failed: no `min`).

## Member 2: TextInput mask() with a plain pattern

**Where v5 does the work.** `TextInput::mask(string|RawJs|Closure|null)` writes `x-mask` (or `x-mask:dynamic` for `RawJs`) on the input and forces `type="text"`; Alpine's mask plugin formats as the reader types (`9` a digit, `a` a letter, `*` a letter or digit, other characters literals the mask writes, a single deleted character left alone). The state is the masked text; `stripCharacters()` (`schemas/src/Components/Concerns/CanStripCharactersFromState.php`, `StripCharactersStateCast`) removes characters on the server before validation and saving, only when the author asks.

**Decision.** `mask(string|Closure|null)` crosses the wire as `mask`; an empty pattern is refused. The renderer formats on input with Alpine's own two passes (strip to what the wildcards accept, build back through the pattern), ported into `lib/mask.ts`, since no installed package does it and a dependency for 50 lines is not warranted; it draws a masked input as `type="text"`. The field submits the masked text, as v5 does. This reverses the earlier refusal in the TextInput parity row, by the maintainer's decision of 2026-11-26. New fixture `nodes/text-input-mask.json`.

**Divergences.** `stripCharacters()` is not built: v5 strips in its state cast, which Oriel would need on every validation entry (the composing FormRequest, a modal's mount, an item action, a create option, a cell edit); listed as a gap. `RawJs` stays refused. Caret position after an inserted literal is the browser's, not Alpine's restored one.

**Tests.** Red first: core `FieldsBundleTest` "sends a plain pattern mask ..." (failed: no such method); renderer `tests/mask.test.ts` (failed: no `lib/mask`), and `fixture-rendering` for the new fixture.

## Member 3: Select placeholder() and the empty choice

**Where v5 does the work.** `forms/src/Components/Select.php` `setUp()` defaults the placeholder to `filament-forms::components.select.placeholder` ("Select an option") unless the field is disabled. `CanSelectPlaceholder` (`selectablePlaceholder()`, default true) decides whether the empty choice can be chosen again: a native select draws `<option value="">` with the placeholder, and the JavaScript select (`support/resources/js/utilities/select.js`) draws a clear button in single mode that selects `''`. The posted empty string reaches validation as `null` through Laravel's `ConvertEmptyStringsToNull`.

**Decision.** `placeholder()` already crossed the wire and the renderer already drew it in the listbox, the combobox and the chips combobox. Added: v5's default placeholder, read from a new shared chrome key `oriel.forms.selectPlaceholder` when a select sets none and is not disabled, and v5's clear button on a single select holding a value (named by `oriel.forms.selectClear`, "Clear selection" as v5 names it), which writes `''` to the field; `selectablePlaceholder(false)` crosses the wire as `selectablePlaceholder: false` and hides it. Both strings ride the shared bag rather than every select node, so no stored fixture changes. New fixture `nodes/select-placeholder.json`. Defaulted (closest to v5, no fixture change): the default placeholder and the clear button appear on every existing select.

**Divergences.** Oriel has no native select (`native()`), which v5 uses by default for a non-searchable single select: Oriel always draws the listbox. Option groups stay unsupported.

**Tests.** Red first: core `FieldsBundleTest` "sends selectablePlaceholder(false) only" and "shares v5's default placeholder and clear label once"; renderer `tests/select-placeholder.test.ts` (failed: empty trigger, no clear button).

## Member 4: TextColumn placeholder()

**Where v5 does the work.** `tables/src/Columns/Concerns/HasPlaceholder` (shared with entries): `placeholder()` is drawn in `fi-ta-placeholder` (muted gray) when the state is `blank()`; the state itself is unchanged, so sorting (SQL) and exporting (the exporter's own columns) never see it, and `0` or `false` are not blank. `TextEntry` already carried `placeholder()` in Oriel.

**Decision.** `TextColumn::placeholder(string|Closure|null)` crosses the wire on the column descriptor as `placeholder`; each cell keeps its blank value. The renderer draws it muted (`text-muted-foreground`, `data-slot="table-cell-placeholder"`) where the cell value is blank by the entries' existing `isBlank()` (null, empty string, empty list). New fixture `nodes/text-column-placeholder.json`.

**Divergences.** The placeholder is per column, not per record: a closure is evaluated once with the column. Only `TextColumn` carries it, where v5 has it on every column.

**Tests.** Red first: core `FieldsBundleTest` "sends the placeholder on the column and leaves each blank cell blank"; renderer `fixture-rendering` for the new fixture (failed: no placeholder drawn).

## Member 5: TextEntry prose()

**Where v5 does the work.** `infolists/src/Components/TextEntry.php`: `prose()` (and `isProse()`, also true for a `HasRichContent` attribute) adds `fi-prose` to the item, as `markdown()` does; `fi-prose` is the typographic treatment of long text.

**Decision.** `TextEntry::prose(bool|Closure)` sends `prose: true`. The renderer reuses `.oriel-prose`, the class the markdown and HTML read views already carry (sanitized markup with readable spacing), and wraps a prose entry's value in it, with every other display member as before. New fixture `nodes/text-entry-prose.json`.

**Divergences.** v5 turns prose on by itself for a `HasRichContent` attribute; Oriel has no such model contract.

**Tests.** Red first: core `FieldsBundleTest` "sends prose only when asked"; renderer `fixture-rendering` for the new fixture.

## Member 6: CheckboxList columns() per breakpoint

**Where v5 does the work.** `CheckboxList` takes `columns(array|int|Closure|null)` from the schemas `HasColumns` concern, the same as a layout's, and `gridDirection()`; its view draws the options as `fi-grid` with the breakpoint columns, flowing down each column (CSS columns) by default or across rows under `GridDirection::Row`.

**Decision.** `columns()` now also takes the per breakpoint array and normalizes it through `GridVocabulary::normalizeColumns()`, the code Grid's columns run, so the wire value is Grid's (the implicit `default: 1` dropped). The renderer draws a breakpoint object with Grid's own `gridColumnsClasses()` under `gridDirection('row')`, and with CSS column classes per breakpoint (`columns-N`, a table moved out of `OrielUnorderedList` into `gridClassTables.ts` and shared) while the options flow down. New fixture `nodes/checkbox-list-responsive.json`.

**Divergences.** A plain number keeps Oriel's meaning, that many columns at every width, where v5's bare integer is a count from `lg` up: changing it would redraw every existing checkbox list, so it is listed for the maintainer. (Aligned on 2026-11-27 by the maintainer's decision: ADR-0163 amendment 13.) CSS column flow draws up to four columns per breakpoint.

**Tests.** Red first: core `FieldsBundleTest` "takes the array form Grid takes" (failed: a TypeError on the array); renderer `fixture-rendering` for the new fixture and `tests/checkbox-list-columns.test.ts`.

## Member 7: the Range summarizer over dates

**Where v5 does the work.** `tables/src/Columns/Summarizers/Range.php`: `minimalDateTimeDifference()` sets a state formatter that reads both bounds with `CarbonImmutable::make()`, returns the two dates in the table's `getDefaultDateDisplayFormat()` (`M j, Y`) when they differ, else the two date times in `getDefaultDateTimeDisplayFormat()` (`M j, Y H:i:s`), or one when those are equal, each through `translatedFormat()`.

**Decision.** `Range::minimalDateTimeDifference()` does the same in `join()`, so both the query path and the `records()` path read alike. Oriel has no table level date display defaults (as the grouping parity row records for `Group::date()`), so v5's two default formats are the summarizer's constants. The summary still crosses as one string: no wire change and no fixture.

**Divergences.** v5's `minimalTextualDifference()`, `excludeNull()` and a summarizer's own `date()` and `formatStateUsing()` are not built here; a table level date display default does not exist to override the two formats.

**Tests.** Red first: core `FieldsBundleTest` "reads a date range as v5 does ..." (failed: no such method) and "summarizes a records() table's date column the same way".

## Member 8: an entry's state() without a record

**Where v5 does the work.** An entry's `getState()` takes `getConstantState()` (from `state()`) before it reads the record, and `default()` fills a blank state, so a schema with no model draws both; a state closure receives a null `$record`.

**Decision.** `Entry::resolveState()` resolves `state()` and `default()` through the shared `cellState()` with a null record when no record is lent, and its closure state (`$state` in other closures) follows. An entry with neither still refuses loudly, the wiring error that refusal names. No wire change and no fixture.

**Divergences.** None.

**Tests.** Red first: core `FieldsBundleTest` "draws state() and default() where no record is lent" (failed: the no record refusal), beside "still refuses an entry that reads an attribute with no record".

## Amendment 1 (2026-11-27): the clear button's place and twelve flowing columns

Adopting the bundle in the playground found two departures from v5. The select's clear button was drawn beside the control as an outline button, so every single select holding a value lost that button's width from its row; v5 draws a small cross inside the control before the chevron (`support/resources/css/components/input/select.css`, `.fi-select-input-value-remove-btn`, `absolute end-8`). The renderer now draws it inside the control, and the value keeps room for it. And CSS column flow drew at most four columns per breakpoint, so the demo's `columns(5)` from `lg` fell back to one column with no error; the renderer's table now runs to twelve per breakpoint, as Grid's does, for the checkbox list and the unordered list alike. Member 6's last divergence no longer holds. Tests: renderer `select-placeholder.test.ts` "draws the clear inside the control" and `form-field-wave.test.ts` "flows more than four columns per breakpoint", both red first; the playground's `OrielCreateOptionTest` measures a select against its field.
