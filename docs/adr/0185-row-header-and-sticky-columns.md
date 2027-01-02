# ADR-0185: Row header and sticky columns

Date: 2027-01-01

Status: accepted. Additive.

## Context

A wide table of toggles or checkboxes has one column that says what each row is. Every body cell is a `td`, so a screen reader moving across such a row does not announce that name, and on a narrow screen the name scrolls out of view and leaves controls a sighted reader cannot tell apart. Filament v5 has no method for either (`packages/tables/src/Columns`, read on the 5.x branch at v5.12.7), so there is no name to follow.

## Decision

1. `Column::rowHeader(bool|Closure $condition = true)` marks the column whose cell names its row. The wire carries `rowHeader: true`, and the renderer draws that body cell as a `th` with `scope="row"`.
2. `Column::sticky(bool|Closure $condition = true)` keeps the column at the logical start edge while the table scrolls sideways. The wire carries `sticky: true`.
3. Both are omitted when false and sit on the base column, so every kind has them, and neither implies the other.
4. `sticky()` is not `fixed()`. `fixed()` is about the reader's column order (ADR-0025) and has no effect on scrolling, so changing its meaning would repaint existing tables.
5. A table of layout columns refuses both, as it refuses the other cell chrome, because it draws no table cell.

## Consequences

The protocol schema does not change, since a table's `props` is an open object. A renderer that does not know the two keys draws the column as before. New fixture: `fixtures/nodes/table-row-header.json`. The renderer's half (the cell element, its background while stuck, the geometry in both modes) ships in the renderer.

## Rejected

- Deriving the row header from the record title or the first column: it would change the markup of every existing table.
- Several sticky columns side by side: each offset depends on the painted width of the one before it. The docs ask for one.
