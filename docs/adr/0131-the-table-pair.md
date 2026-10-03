# ADR-0131: The table pair, the select cell's tail and the column group

Status: accepted

Date: 2026-10-02

## Terms used in this record

- **The pair**: the last two medium rows on the gap map, `SelectColumn` (partial) and `ColumnGroup` (missing), both elected for 1.0 by ADR-0125.
- **The select cell**: an editable `SelectColumn`, a dropdown inside a table cell that commits each choice to an app-owned route.
- **The whitelist**: the set of values the server accepts for a cell, re-derived on every write from the same declaration that drew the options.
- **The options route**: the app-owned GET that serves a cell's choices, answered by `Table::editOptions()`.
- **The one derivation of on screen**: ADR-0126's rule that a column is drawn only if it survives the author's `hidden()`, the reader's column toggle and the viewport, decided once in the column manager.
- **A column group**: v5's `ColumnGroup`, a heading drawn over several adjacent columns in a second header row.
- **A mutant**: a deliberate one line breakage of committed code, made to prove a test can go red. A **survivor** is a mutant no test caught.

## Context

ADR-0033 gave an editable cell its per-cell write, ADR-0061 and ADR-0095 gave the select cell per-row options and a search, and ADR-0126 fixed how a column comes to be on screen. What the select cell lacked was a relationship source, disabled options and a handful of presentation setters. What the table lacked was any way to head several columns with one label. This record closes both rows and records what stays open.

Filament v5.9.0 (222ece3, re-confirmed on a fresh clone) was read for both: `SelectColumn.php` and `CanDisableOptions.php`, `ColumnGroup.php`, the groups row of `index.blade.php` and `HasColumnManager.php`.

The brief and the code disagreed in these places:

1. **The gap goes 10 to 9, not 10 to 8.** `SelectColumn` leaves the map as `settled`. `ColumnGroup` moves `missing` to `partial`, not out, because two v5 members stay open (below).
2. **A hidden column answers 422 on the cell write, not 404.** The write route is the application's own, so only the host can choose its status, and a column the author hid is dropped from the declared set that `validateEdit()` resolves against, so it is refused exactly like an undeclared one.
3. **The brief said v5 evaluates a SelectColumn option closure against the submitted state.** It does, and Oriel deliberately does not (ADR-0061); this record keeps that.

## Decisions

### Part A, the select cell

**D1. `disableOptionWhen()` is a shared concern with one consumer.** The closure receives the value, the label and the row, never the submitted state. A disabled option is flagged on its pair, drawn disabled in the listbox, the combobox and the native select, and removed from the accepted set in the same change, which is the obligation ADR-0061 recorded. A held value that is now disabled still shows; only writing it is refused. The concern lives in `Schema/Concerns` under v5's name so Select, Radio, CheckboxList and ToggleButtons can adopt it. That adoption is filed, S each.

**D2. A write is judged on the stored key and returns the declared value.** The review found that a relationship column evaluated the disable condition on the submitted string, so a condition on an integer key was bypassed by `'02'` or `'2 '`, and that a typed closure crashed every write because the client posts strings. `acceptedValue()` now resolves the related record first, judges its own key, and `validateEdit()` hands the rules, the hooks and the caller that canonical value. This applies to every select column, so a posted `"3"` for an integer option writes `3`, and JSON `true` or `1.0` no longer match option `1`.

**D3. The relationship family reads a BelongsTo through the shared query pieces.** `optionsRelationship()`, `getOptionLabelFromRecordUsing()`, `preloadOptions()` and `forceOptionsSearchCaseInsensitive()` reuse `Relation::noConstraints`, `GroupedScope` and the `LikeTerm` fold of ADR-0130 D5, not the form field's fill and save lifecycle, which a column has no use for. The whitelist is a key lookup in the same scoped query, grouped so an `orWhere` in the relation method or in `modifyQueryUsing()` cannot widen it. The options route stays the app-owned route calling `Table::editOptions()`; the shared resource route exists only on resource tables and would move authorization out of the app. Having that route inject the url for a relationship column is filed, S.

**D4. The small setters.** `rememberOptions()` memoises the source for display, and a write against a Closure source re-resolves for the row it writes, because the review showed a memo letting one row write another's options when a table instance serialises before it validates. `native()` keeps Oriel's default off where v5's is on, and is refused beside `optionsUrl()`, `position()`, `wrapOptionLabels(false)` and `optionsLimit()`, each of which it would leave inert. `position()` takes top or bottom. `wrapOptionLabels(false)` truncates to the trigger's width. `optionsLimit()` caps the offer and a relationship's search, never what a write may choose. Four message strings override the table's words. `searchableOptions([...columns])` is built for relationship search, which removes ADR-0095's ground for refusing the array form.

**D5. Refused, each with its ground.** `optionsSearchPrompt()` (opening a cell fetches the first page, so no state exists to show a prompt in), `getOptionsSearchResultsUsing()` (the options route is app-owned), `searchOptionLabels()` and `searchOptionValues()` (inert controls), `allowOptionsHtml()` (markup passthrough) and `transformOptionsForJsUsing()` (shapes v5's Alpine payload). All five were re-checked against v5.9.0. The row is `settled`.

**D6. A column the author disabled refuses a write.** v5 checks `isDisabled()` on the write; Oriel did not, so `validateEdit()` accepted a forged value for a `disabled()` column. `Editable::isDisabled()` now exists and `findEditableColumn()` returns null for such a column.

### Part B, the column group

**D7. One plain prop, flat leaves.** The leaf `columns` list is unchanged, so sort, search, summaries, export and the manager read what they always read. A table gains `columnGroups`, a list of `{label, columns, align?, wrapHeader?, hiddenFrom?, visibleFrom?, extraHeaderAttributes?}` naming the members the author did not hide, absent when none remain. No reserved protocol name was added and the schema did not change.

**D8. The group row is derived from the drawn columns.** A group's cell spans its members still on screen, an ungrouped column gets an empty cell, and a group with nothing drawn draws nothing. The group's own `hiddenFrom()` and `visibleFrom()` are an input to the single derivation, which now reads three sources of a viewport hide (the column's flags, an enclosing layout container's and an enclosing group's, the last two never both present). The inputs to the derivation remain three: author drop, reader toggle and viewport. v5 counts untoggled members and hides viewport-hidden ones with CSS, so its span can overcount; Oriel's counts what is drawn.

**D9. Accessibility, proven as axe computes it.** Group cells are `<th scope="colgroup">` over `<colgroup span>` elements, leaf headings carry `scope="col"` on every table, and the empty cells in the group row are data cells, which avoids `empty-table-header`. Axe's `getHeaders` resolves a grouped cell to its group and its leaf, an ungrouped cell to its leaf only. Chromium's accessibility tree and a real screen reader were not checked.

**D10. `extraHeaderAttributes()` is a sixth raw bag.** ADR-0085's rule applies unchanged: raw, the author's key wins, `class` concatenates. The surface list, the security audit's landing points and the extra attributes page were updated. The review confirmed the bag can override `scope` and `colspan` only when the author does so deliberately.

**D11. A reorder never splits a group.** A column cannot be dragged or stepped into a group, a member stops at its group's edge, and an ungrouped column steps past a whole group in one press. The review found that a hidden column beside a group froze its slot and refused every move; the manager now regroups, hidden members included, and refuses only when the drawn run would really split. A refused keyboard press re-announces the position with the existing string, so no fixture changed. A stored or saved order that splits a group falls back to declaration order and keeps the hidden set.

**D12. Refusals and carried work.** Refused at construction: a group beside layout columns (a layout table has no header row), an empty group, a member already in another group, and a partly `fixed()` group on a reorderable table. Carried, named: moving a whole group as one block (M) and v5's nested manager list with a group-level toggle (S-M). Both were closed by ADR-0132. Those two keep the row `partial`. Sticky columns do not exist in Oriel, so there was nothing to interact with.

## Adversarial review

Two reviews ran, one per row, each by a fresh Opus agent that was told to break the write path and the hiding and manager interplay.

Row 1 found two security breaks and one crash, all on the relationship path: the disable condition judged the posted string (D2), the relationship's own `orWhere` widened the whitelist (D3), and a typed closure crashed every real write (D2). It also found a lost label for a capped per-row list, a missing null record guard, an inert `native()` beside `optionsLimit()`, JSON booleans matching integer options, a remembered list readable across rows, and grouped option labels making a group name writable. All were fixed red first except one filed: re-selecting the held integer option still sends a no-op PATCH, because `orielCellEdit.ts` compares `"1" !== 1`.

Row 2 found one defect (a hidden column blocking a reorder, D11), a silent refused keypress, an over-broad fixed guard (now only on reorderable tables and ignoring hidden members) and a silent retag across groups (now refused). It also computed 144 width, action position and selection combinations and found the group row, leaf row and body row widths equal in every one.

## Filed

- `disableOptionWhen()` on Select, Radio, CheckboxList and ToggleButtons, S each.
- The resource options route injecting the url for a relationship select column, S.
- The no-op PATCH when the held integer option is re-selected, XS.
- Moving a whole column group as one block, M; the nested manager list with a group toggle, S-M.
- The live CSRF control and a disabled option on the dev site were not completed (see the session report).

## Divergences from v5

- `native()` defaults off; v5 defaults it on.
- The options closure never receives the submitted value.
- The listbox grows to its widest label unless `wrapOptionLabels(false)` pins it.
- The relationship source reads a BelongsTo only, and a label costs one query per row unless the relation is eager loaded.
- The group span counts drawn members, and the group row's empty cells are data cells.
- A group's label and columns are resolved when the table is built, where v5 reads them lazily.

## Verification

Core, renderer and playground suites, phpstan, pint, the renderer build with its three guards, the whole browser suite in both modes and the axe verifier at the final heads are in the session report. Mutants run by the session against committed work, each with the diff stat before and after: the disabled whitelist, the stored key check, the grouped scope, the relationship cap, the memo, the cell's disabled binding, side and wrap, and for the group the span, the drawn source, the regroup anchor and the manager's refusal. One survivor was found and killed with a new test (`optionValues()` ignoring a disabled option, and the regroup anchor). One survivor was recorded here as an argued equivalent, the key backstop in the related lookup, and ADR-0132 corrected that: SQLite compares text to an integer column by type affinity, so `'02'`, `'+2'`, `' 2'` and `'2.0'` find the row with id 2 whatever the grouped scope does, and the grouped scope is SQL structure on every driver. It was a coverage gap, and a test against an enabled key now fails without the backstop. A served proof of the group cell's border class went 1, 0, 1 across a mutated and a restored build of both the renderer and the playground.

## Consequences

The gap is 9 rows (3 missing, 6 partial). The parity board is 264 rows: 176 full, 6 partial, 3 missing, 25 rejected, 29 settled, 25 oriel-only. `ColumnGroup` is the one `partial` row in Tables: columns, and no medium rows remain on the map besides it; what is left are the four large rows and the four parked ones.
