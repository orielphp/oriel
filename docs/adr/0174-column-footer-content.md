# ADR-0174: Footer content under a column

Date: 2026-12-09
Status: accepted and built (2026-12-09), on the maintainer's election of the same day: any column can declare content for the table's footer row, an Oriel only capability. Additive.

## Context

A table used as a matrix (features down the side, plans across the top, a checkbox column per plan) needs controls that act on a whole column: "Enable all" and "Disable all" under the column they change. The only footer a column has is the summary row, and that holds a computed value (a number or a string from a summarizer), so it cannot hold an action.

## Where v5 does the work (read in the v5 5.x source tree on GitHub, 2026-12-09)

- `packages/tables/src/Columns/Column.php` and its concerns declare no footer. The one footer related concern is `CanBeSummarized`, which takes `Summarizer` instances.
- A summarizer's output is a number or a string, shaped by `label()`, `prefix()` and `suffix()` (`Summarizers/Concerns/CanFormatState.php`, `HasLabel.php`). It is not a place for a component.
- `Table::contentFooter(View|Htmlable|Closure|null)` (`Table/Concerns/HasContent.php`) is a table level footer view, drawn once under the content. No column owns it.

So v5 has no counterpart, and nothing here can be done through its own seam: the capability is built on Oriel's.

## Decision

1. **`footer(array $components)` on the base `Column`**, so every column kind has it. It takes any schema component a table region takes: text, actions, a group of actions. A bulk action is refused with an `InvalidArgumentException`, as a region refuses it, because a selection reveals it and a footer is always drawn.
2. **Not a summarizer option.** A summary is an aggregate: it follows the search, the filters and the sort, is computed per page and per group, and repeats at the end of every group. Footer content is none of that. Search, filters, sorting, pagination and grouping never change it, and it is drawn once. Putting it on `Summarizer` would have promised a value that follows the filters and then ignored them.
3. **The wire.** The nodes ride the serialized column as `footer`, a list of nodes in the shape a region's slot holds. A column is not a component and has no slots (the select column's `createOption` form, ADR-0093, made the same choice), so the field is on the column object, which is what lets the renderer's hiding, toggling and reordering of columns carry the footer with the column. The field is omitted when the column has no footer or every node is hidden, so a table with no footer sends nothing new.
4. **Not `Table::footer()`.** `Table::footer()` is a table region (ADR-0150), sent as the named slot `footer` on the table node and drawn after the pagination as a block under the whole table. The column's `footer` is a member of one entry in the table's `columns` prop and is drawn as a cell of the table's last row. The two never share an object on the wire. The docs say which is which in one sentence.
5. **The walks.** The table's `slotComponents()` appends the footer nodes of the columns drawn this request, so every walk that reaches a region reaches a column footer: the page's call route lookup, the reactive action search, the nested key and validation walks, visibility, and the page's table lookups through `contentRegionComponents()`. A footer action is callable exactly as a region's is. It is not record scoped: no row key is substituted into its URL and the call route takes none. A hidden column leaves the wire, so its footer leaves the walks, and its action answers 404.
6. **Refused where it has no column to sit under.** A table that declares layout columns draws no header row and no cells, so a footer on one of its columns is an `InvalidArgumentException` at `columns()`, as a summarizer is.
7. **The renderer.** One row at the end of the table's one `<tfoot>`, after any summary rows. Each visible column gets one `<td>`: the column's nodes stacked vertically with a small gap and aligned by the column's `align` (start, center or end), so a centred column's content and its header text share a vertical centre line. A column with no footer draws an empty cell. Selection and record action columns draw an empty cell where the summary row draws theirs. Stacked on a phone the row is drawn as the summary row is, each cell under its own column label and empty cells hidden. With grouping the row is drawn once at the end. With the empty state, or while the body is a loading skeleton, there is no row. No column carrying a footer, or every such column hidden or toggled off, draws no row.
8. **Accessibility.** The row is in the table's `<tfoot>` and its cells are `<td>`. Nothing announces it as a summary: when the footer row is drawn, the footer group carries no `aria-label`. The `Summary` label the group carries for a summary alone would otherwise announce the controls as a summary. Actions keep their accessible names.

## Divergences

- Oriel only. The parity inventory row is `oriel-only`, with v5's nearest members named in its v5 cell.
- One footer row, no options: no position, no sticky row, no per group footer. A second row would be a second footer on the table and is not asked for.

## Tests

Core: `tests/TableColumnFooterTest.php` (the wire for a declared, an absent and a hidden column, a footer action reachable through the call route with no row key and a hidden column's footer a 404, summary rows unchanged by a footer, the layout and bulk refusals). Renderer: `tests/table-column-footer.test.ts`. Playground: `tests/Browser/OrielColumnFooterTest.php`, one test for the geometry of a centred column and for a footer action doing its work.

## Amendment (2026-12-09): a footer component is adopted by its table

A footer component had no container, so a field in one did not see a disabled section above the table, which a region component does. The table now adopts the footers of its declared columns, as `slot()` adopts a region, when it serializes and when a walk reads them (`HasColumns::adoptColumnFooters()`). It adopts on read because a column has no table, so `footer()` may run before or after `columns()`, and the table may reach its own container after both. Test: `tests/TableColumnFooterTest.php` "holds a footer component as a region holds one".
