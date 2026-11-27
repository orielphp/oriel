# ADR-0156: The enum as an options, label, colour, icon and description source

Date: 2026-11-26
Status: accepted (2026-11-26) and built. Decided by the maintainer as part of the showcase rebuild (every framework part the Filament demo needs is built in the framework); the shape below defaults the open points from the design reading, each marked.

## Context

The Filament demo drives its order status, its currency and several other choices from PHP enums: `Select::make('status')->options(OrderStatus::class)`, a `TextColumn::make('status')->badge()` that draws the case's label in the case's colour with its icon, a `SelectFilter` over the same enum. Oriel accepted only arrays and closures as options, drew a cast attribute as its raw backing value, and refused v5's enum fallbacks for ToggleButtons colour and icon by name in the parity board (the ToggleButtons row, "v5's enum-interface fallbacks for colour and icon"). No ADR refused it on a ground; the row did.

## Where v5 does the work (v5.9.0, re-verified this session)

- Four contracts in `support/src/Contracts/`: `HasLabel::getLabel()`, `HasColor::getColor()`, `HasIcon::getIcon()`, `HasDescription::getDescription()`, each returning a string or richer (an `Htmlable`, a shade array, a `BackedEnum` icon).
- Fields. `forms/src/Components/Concerns/HasOptions.php`: `options()` takes `array|Arrayable|string|Closure`, and a string naming an enum also calls `enum()`. `getOptions()` evaluates the options, falls back to `getEnum()`, and lists an enum as `$case->value ?? $case->name => $case->getLabel() ?? $case->name` (name only without `HasLabel`), so a pure enum is keyed by its case names. `HasColors`, `HasIcons` and `HasDescriptions` fill a blank map from `getEnum()` when the enum implements the matching contract; descriptions skip a case answering null. `HasEnum` is on `Field`, so Select, Radio, CheckboxList and ToggleButtons all carry `enum()`.
- State. `Field::getDefaultStateCasts()` installs `EnumStateCast` (Select: `EnumArrayStateCast` under `multiple()`), which hydrates the state to the case with `tryFrom()` and dehydrates it to `strval($case->value)`. The `in` rule comes from the option keys (`Select::getInValidationRuleValues()`).
- Display. `tables/src/Columns/Concerns/CanFormatState.php::formatState()` returns `getLabel()` for a `HasLabel` state with no formatter, and for a formatter's `HasLabel` result. `HasColor::getColor($state)` and `HasIcon::getIcon($state)` use the declared value when filled, nothing when it is `false`, else the RAW state's `getColor()`/`getIcon()`; a formatter does not change which case colours the cell. The infolist concerns repeat the same.
- Filters and columns. `tables/src/Filters/Concerns/HasOptions.php` lists an enum class exactly as the fields do, with no `enum()`. `SelectColumn` uses the forms `HasOptions` and `HasEnum`.

## Oriel's seam

Oriel owns every seam v5 uses: the options normaliser (`OptionList`, shared by the four fields through `NormalizesOptions`, by `SelectColumn` and, for search results, by `SelectFilter`), the field maps resolved in each field's `resolveProps()`, the one format slot (`CanFormatState::format()`, on every Column and Entry) and the per record decoration of the shared text display (`StylesDisplayText`, `HasTextIcon`, used once by TextColumn and TextEntry). Nothing here crosses into the renderer: an option list, the `colors`, `icons` and `descriptions` maps and the `{value, color, icon}` cell all exist on the wire today.

## Decision

1. Four contracts, `Oriel\Oriel\Support\Contracts\{HasLabel, HasColor, HasIcon, HasDescription}`, v5's names and method names, each returning `?string`. No dependency on Filament. (Defaulted, as the maintainer's brief recorded it.)
2. `OptionList::normalize()` and `values()` also take an enum class and list it as v5 does: keyed by the backing value, or the case name of a pure enum, labelled by `getLabel()` and else the name. `OptionList::enumLabels()`, `enumContractMap()` and `enumValue()` are the one reader every surface calls; a string that is not an enum throws `InvalidArgumentException` naming it when the surface serializes, so a docs snippet or a schema built before its enum is autoloadable fails at the same point as every other serialization refusal.
3. Select, Radio, CheckboxList and ToggleButtons take `options(class-string)` and `enum(class-string)`. `options()` with a class also calls `enum()`; `enum()` alone supplies the options when none are declared, and declared options win, as v5's `?? getEnum()`. A closure may return an enum class, as v5's evaluated options may. The class is resolved when the field serializes, as every other prop.
4. ToggleButtons `colors()` and `icons()`, Radio and CheckboxList `descriptions()`, when unset, are filled from the enum that implements the matching contract; a case answering null is left out of the map.
5. `SelectFilter::options()` and `SelectColumn::options()` take an enum class, listed the same way when the filter serializes or applies and when the column serializes or validates an edit.
6. Display: `format()` draws a `HasLabel` case, raw or returned by `formatStateUsing()`, as its label, and any other case as what it stores (the backing value, or a pure case's name), so no enum object reaches the wire. TextColumn and TextEntry draw the raw case's colour and icon when the author set none or a closure answered null, through the existing per record decoration. A `SelectColumn` cell carries the backing value, and so does a `TextInputColumn` cell, since it edits what is stored. An `IconColumn`'s icon, colour and tooltip closures receive the case, as in v5, and its accessible label is the case's label.
7. State: no cast. A field's state, `validated()`, `$get()` and the save are the backing value throughout; the derived `in` rule is the backing values, so a value that is not a case is refused; Eloquent's enum cast turns the scalar into the case on assignment. A resource edit page fills through `attributesToArray()`, which already yields the scalar, so a cast attribute reaches a field as its value with no new code. (Defaulted, the design's B2 (a).)
8. The options route (ADR-0031): an enum is a closed, declared set, so a `searchable()` enum Select embeds its options and filters them on the client, as any `options()` array does, and derives the `in` rule; no options route serves it, and a resource injects none. An author who wants server search over an enum gives `getSearchResultsUsing()` with their own filtering, as for any array. (Defaulted.)

## Divergences from v5

- The contracts return `?string`: no `Htmlable` label or description (markup on the wire is generated or sanitized), no colour shade array (the bounded vocabulary, as ToggleButtons already refuses), no `BackedEnum` or `Htmlable` icon (an icon is a registry name). An enum written for Filament ports by changing four `use` lines and returning registry names.
- No state cast: a closure's `$state` and `$get()` hold the backing value, where v5 hands them the case. A colour outside the vocabulary is not refused on the server, as `color('...')` is not today; the renderer warns.
- `enum()` takes a class string, not a closure; `color(false)` and `icon(false)` (v5's opt-out of the enum fallback) are not built.
- Not built here: the enum fallback on `IconColumn`/`IconEntry`, table `Group` titles from `HasLabel`, `SelectConstraint` and `SelectAction` over an enum. No demo use was found for them.

## What it amends

- ADR-0091 (ToggleButtons): the colour and icon maps fall back to the enum, reversing the parity row's refusal.
- ADR-0031 (Select breadth): an enum select is an embedded option set and never reaches the options route.
- Parity board: the ToggleButtons row drops the refusal; the Select, Radio, CheckboxList, SelectFilter, SelectColumn and TextColumn rows name the enum source.

ADR-0016's rule "no interface without at least two concrete implementers" is met by the application's enums, which are the implementers.

## Wire

Nothing new. An enum produces the option list, maps and cell decoration any array or closure could; a schema without an enum serializes byte identical (the fixture suite is unchanged).

## Tests

`tests/EnumOptionsTest.php`: the four fields over a labelled, a plain, an int-backed and a pure enum; the refusal of a string that is not an enum on fields, the filter and the column; `enum()` alone and declared options over it; a closure returning a class; the `in` rule refusing a value that is not a case, per item on CheckboxList, and across the int string boundary; ToggleButtons, Radio and CheckboxList maps from the enum, declared maps winning, no map without the contract; a searchable enum select on a resource request form with options and no `optionsUrl`; SelectFilter listing and applying; SelectColumn listing, drawing the cast case as its value and refusing a non case edit; TextColumn and TextEntry label, colour and icon, declared values winning, a null closure falling back, a formatter's returned case; and a Resource with an enum cast, filled with the scalar, saved back through the cast, a non case refused, the list cell drawn as label, colour and icon.

## Amendment (2026-11-27, group titles)

v5's `tables/src/Grouping/Group.php::resolveTitle()` reads the record's column value (or the title closure's answer) and draws a `HasLabel` case as its label; `getStringKey()` keys a `BackedEnum` by its value, which Oriel already did. Oriel titled the group from the key, so a status group read "Status: backlog". `Group::resolveTitle()` now draws a `HasLabel` value, read or answered, as its label, and anything else as before. Red first: `TableGroupingTest` "titles a group over an enum cast with the case label, keyed by the stored value, as v5 does". No fixture changes; this closes the Group half of "Not built here" above.
