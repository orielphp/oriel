# ADR-0111: The v5.9.0 catch-up sweep

Status: accepted

Date: 2026-09-27

## Context

The read-only inventory of the v5.8.4 to v5.9.0 window (`aa9075d`) opened five S-family members on the map: `filtersResetAction()` on filter chrome, the import and export testing helpers, `ImportColumn::enum()` on ImportAction/ExportAction, the Builder's block picker search, and ToggleButtons' `fullWidth()`, `size()` and `gridDirection()`. This session swept all five. Editor content fakers (S-M) and nested action parent data (M) did not enter: the sweep did not clear with room, because the Builder member re-sized S to M at entry and the adversarial review added five write-path fixes. Both are carried named.

Three conflicts with the brief, reported as found. The brief sized the ToggleButtons residue S where the map said XS; it re-derived to S. The map said the Builder's residue was search plus a deliberately deferred `defaultItems()`; v5's Builder has no `defaultItems()`, which v5 declares on the Repeater alone (`packages/forms/src/Components/Repeater.php:724`, the positive control for an empty search of `Builder.php`). And the brief called the ImportAction/ExportAction residue validation that "rides the import write path"; the playground's column changed rule but not what it accepts, so no live import was owed (below).

## Research decay: Filament v5, re-verified

v5.9.0 (`222ece3`) is the latest stable tag by `git ls-remote` on 2026-09-27, read from a fresh clone.

- **Filter reset.** `filtersResetAction(?Closure)` stores a closure that receives the reset `Action` (`packages/tables/src/Table/Concerns/HasFilters.php:73`); `getFiltersResetAction()` builds it and applies the closure (`:311-326`), and `resetTableFiltersForm()` now refuses a disabled or unauthorized reset (`packages/tables/src/Concerns/HasFilters.php:149-163`). v5's docs example sets an icon and a label.
- **Testing helpers.** `Importer::test()` and `Exporter::test()` (`packages/actions/src/Imports/Importer.php:63-70`, `Exports/Exporter.php:56-63`) return `TestableImport` and `TestableExport` (`packages/actions/src/Testing`). `TestableImport` runs the importer's `__invoke()` and borrows its error assertions from Livewire's `TestsValidation`. `ImportFake` and `ExportFake` extend v5's injectable dispatchers; no helper calls `Bus::fake()`.
- **Import enum.** `enum()` appends `nullable` and `Rule::enum()` to a single column (`ImportColumn.php:439-442`) or `Rule::enum()` to each item under `multiple()` (`:563-567`); an explicit `examples()` wins, a closure enum offers none, and otherwise the cases' values are the examples (`:616-634`). Nothing casts the cell into a case.
- **Block picker search.** `searchable()`, `searchPrompt()`, `noSearchResultsMessage()` and `searchDebounce()` (`packages/forms/src/Components/Builder.php:1230-1276`, default debounce 0), strings "Search blocks" and "No blocks match your search." (`packages/forms/resources/lang/en/components.php:107-112`). The Alpine filter matches the lowercased label as a substring (`packages/forms/resources/js/components/builder.js`); the box autofocuses on open and clears then, Enter does nothing, and a first Escape clears a search before the next closes. v5's dropdown carries no ARIA roles.
- **ToggleButtons.** `fullWidth()` and `size()` (`ToggleButtons.php:49-68, 317-326`), `gridDirection()` from the shared `HasGridDirection` trait with Column as the component's default (`:98`), skipped under `inline()` (`:117`) and never read under `grouped()`. Column is CSS multi-column (`packages/support/resources/css/components/grid.css`); `size()` passes an unknown string through as a class.

## Decisions

The checkpoint ran one round of two questions, both answered with the recommendation.

- **D1, the column flow: "Match v5: fill down".** BREAKING, visual only: every ToggleButtons with `columns(n)` reflows down its columns; `gridDirection('row')` keeps the old look. The wire carries only `row`, as CheckboxList's does, so the two option grids share one vocabulary and one default.
- **D2, the grid button's width: "Match v5: hug the label".** A grid button is as wide as its word, capped at its track so a long word still truncates, and `fullWidth()` fills in all three layouts. The alternative left `fullWidth()` inert in the grid.

## The members

**Filter reset (XS, as recorded).** `filtersResetAction()` hands the closure the reset's localized word and takes back the replacement, as `filtersApplyAction()` and `filtersRemoveAllAction()` do, and the word rides the translations block the reset already reads, in both positions and the modal footer. No wire key. v5's other levers (icon, colour, visibility) are Action variants on a control Oriel draws as text, the ground the two siblings already carry.

**Testing helpers (S, as recorded).** `TestableImport` and `TestableExport` mirror v5's. The assertions v5 borrows from Livewire are written out, since no component holds the validator; a message containing `:` matches whole, where Livewire cuts it. `ImportFake` and `ExportFake` dissolved into `Bus::fake()`: the import dispatches a batch and the export a chain through Laravel's bus, and both suites pin that. API only: no fixture, protocol or schema file changed.

**Import enum (XS, as recorded).** v5's shape: rules and examples only, the cell written as read for the model's cast to turn into a case. The examples default became null so `examples([])` can suppress the enum's values.

**Block picker search (S to M at entry).** The four setters and v5's strings; a lever without `searchable()` is refused as inert. The re-size is the primitive: the first build put the search box inside the picker's reka menu, and axe failed it at critical (`aria-required-children`) on every open picker, because a menu may own only menu items. Searchable, the picker is now a popover holding reka's `ListboxFilter` and a labelled listbox, the listbox-in-popup pattern, and the unsearchable picker is the menu it was. Focus stays in the filter, the arrow keys move the highlight, Enter adds the highlighted block, an empty result draws no listbox, and a highlight left on a filtered-out entry is dropped rather than named by `aria-activedescendant`. The filter is reka's own input, as OrielSelect's `ComboboxInput` is: through `as-child` on the vendored `Input`, the Input kept a value of its own that the filter's `value` overwrote on every render, so typing never reached the filter in a browser while every happy-dom test passed.

**ToggleButtons (XS to S).** `gridDirection()` in CheckboxList's form, `fullWidth()` as a flag, and `size()` over v5's five steps onto the vendored four, `xl` one step taller than `lg`, the icon shrinking at `xs` and `sm`.

## Adversarial review

One Opus slice probed the import and testing code by execution. It found no critical finding and eleven in all.

Fixed, red first, each with a mutant:

- **F1.** TestableImport read `Date` and `File` as rule objects, because both are facade aliases and it tested `class_exists()`. So `assertHasErrors(['due' => 'date'])` failed on the playground's own importer. A rule object is now a namespaced name or a `ValidationRule`.
- **F2.** An int-backed `enum()` accepted `1.5`, `01` and `+1` as its first case, because `Rule::enum()` casts loosely in a file without strict types, and wrote them as read. v5 shares it. It now wants the case's own digits.
- **F3.** A whitespace separator split the cell while `isMultiple()` called the column single, so its nested rules were skipped. This was pre-existing and a validation bypass. Any separator but an empty one now splits.
- **F4.** A `rules()` closure returning a rule string dropped every rule. This was pre-existing. It now splits as the validator does, and any other type is refused.
- **F5.** `example(null)` failed to suppress the enum's values, as v5's does.

Recorded, not fixed:

- F6: an `enum()` failure is `Enum::class`, not `enum`, as in Livewire; this is now documented.
- F7: wildcard keys match only bare in the assertions, as in Livewire.
- F8: a nested item's message names `roles.1`, not the column's label, as in v5.
- F9: the related-record cache outlives a row on one TestableImport, as in v5 and the chunk job.
- F10: the helpers are final, where v5 resolves them from the container.
- F11: enum examples pad the example file, as in v5.

## Divergences from v5

- The filter form's three buttons take a word only.
- The testing helpers are final classes built directly.
- An int-backed enum wants the case's digits.
- A space separates under `multiple()`.
- A ToggleButtons size outside the five is refused.
- A search lever without `searchable()` is refused.
- The searchable picker is a listbox, not a plain button list, and its no-results message lives in a region mounted before any search, where v5's is hidden.

## Found in passing

- v5's Repeater and Builder declare `addable()`, `deletable()`, `reorderableWithButtons()`, `reorderableWithDragAndDrop()` and `inset()`, and the Builder `blockIcons()`. No row had inventoried them and Oriel has none. The Repeater row moved `full` to `partial` and the Builder keeps `partial` on them, S together.
- The builder docs said no add-between affordance existed; corrected.
- A browser test left running by the previous session had hung for over an hour: `artisan test --filter=OrielRichMergeTags` and its Chromium. It did not touch this session's runs, which use an in-memory database, and it was left alone.

## Verification

- Core: 4,310 tests (4,270 at session start), PHPStan level 9 clean, Pint clean. Renderer: 1,982 passing and 1 skipped (1,970), typecheck, lint and all three build guards. Playground: 591 (591), Pint, Prettier, PHPStan, vue-tsc and ESLint clean.
- Browser suite, whole, both modes: 869 passing and 6 skipped of 875 (864 of 870 before the first UI change), and the axe verifier found its 7 documented exceptions all still matching over 411 scans in each mode.
- Mutation, against committed work, restored from backups and verified clean: every named mutant went red. Core: the reset left out of the label loop or given the wrong chrome key; six on the testing helpers (the imported check inverted, the row-failure catch narrowed, the validator not reset, the export's default filter dropped, the rule-name case swapped, the message fallback bypassed); five on `enum()` (`nullable` dropped, the multiple branch inverted, the examples sentinel, the backed-enum guard, the closure guard); five on the review fixes; the search guard, the search chrome gate, the direction and size canonical forms. Browser, each rebuilt through both bundles with the served chunk's content hash changed and restored to the base: the needle not lowercased, Escape never clearing, an empty listbox drawn, the stale highlight kept, no reset on open, the default flowing across, a grid button filling its track, no `xl` height, the joined bar not growing. The reset on open SURVIVED the browser layer on the first pass, because the Escape test's first Escape had already emptied the box; a close from the trigger now kills it at both layers.
- Rule 6: no member owes a live click. The filter reset, the ToggleButtons members and the picker's search change render or client-side filtering and make no new request; the testing helpers are API only. `enum()` rides the import write path, but the playground's column swapped an `in:` rule for `enum()` over the same three values, and the review confirmed the accepted set and the message are unchanged, so what lands is unchanged; the resource-route feature test pins the failed row.
- Visual, light and dark at 1280 and at 390: the four toggle layouts, and the picker open, filtered and empty. The pass caught the browser's own search cancel glyph, fixed.

## Filed, with sizes

- The Repeater and Builder flags above (S together, one pass for both).
- Editor content fakers (S-M) and nested action parent data (M), carried named, as the inventory sized them.

## Consequences

- Two fixtures added, both taken from the server's actual output: `nodes/builder-search.json` and `nodes/toggle-buttons-sizing.json`. No frozen fixture changed.
- `toggle-buttons` gains `fullWidth`, `size` and `gridDirection` (`row` only).
- `builder` gains `searchable`, `searchDebounce` (non-zero only), and `search_prompt` and `no_search_results` in its translations, only when searchable.
- `overriddenChrome()` moves from Select to Component for its second caller.
- ToggleButtons' two default renders changed, as D1 and D2 elected.
