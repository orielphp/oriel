# ADR-0164: The fields bundle

Date: 2026-11-27
Status: accepted and built in part (2026-11-27). Framework lane of the showcase rebuild (maintainer decision of 2026-11-26: feature parity with the Filament demo). One section per member, in the order built; each re-read against Filament `5.x` before it was built.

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
