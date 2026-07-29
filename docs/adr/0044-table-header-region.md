# ADR-0044: The table header region

Status: accepted

Date: 2026-07-29

## Context

The ADR-0040 audit read thirteen parity rows resting on one annotation, "convenience sugar over primitives Oriel already has". `headerActions()` was one of the nine it upheld, with a caveat that turned out to be the whole story: v5 does not render header actions into a second named slot beside the toolbar. It renders them inside `.fi-ta-header`, in the same box as the table's **heading and description**, and Oriel's `Table` had no header chrome whatsoever. `emptyStateHeading()` and `emptyStateDescription()` were the only strings it owned, and both draw inside the empty state, which is a different region with a different lifetime.

So the row was not a slot. It was blocked behind a region nobody had filed, and ADR-0041's Part 0 filed it. The parity row named the shape question to settle first: whether the region is table props, mirroring the empty-state pair, or an ADR-0039 named region, because the second answer makes the heading independently reloadable and the first does not.

This record settles that and ships the region, `headerActions()` with it.

Every claim about v5 below was re-verified against **v5.7.3** on 2026-07-29 rather than inherited (the "research decays" doctrine line). The local installs available were 5.5.1 and 5.6.7; the tag was cloned so the verification would be against current stable rather than against whatever happened to be on the machine.

## Decision

### H1a: the region is table props, not a region

`Table::heading()`, `Table::description()`, and `Table::headerActions()`, three ordinary props alongside the empty-state pair. Maintainer's verdict at the checkpoint, and it agrees with v5, which keeps the same three in a table concern (`Tables\Table\Concerns\HasHeader`) rather than anywhere page-shaped.

The ADR-0039 alternative bought one thing, an independently reloadable heading, and cost two: a second name to keep in sync per R1b, and a page-level addressing concept imposed on table-level state. Nothing has asked for the first. And the reload story is already answered by construction, which is the part that decided it: a region reload re-serializes the table's node, and the region props are inside that node, so a relation manager's heading comes back with its region for free and needed no channel of its own.

Both strings accept a closure under the ADR-0017 rules, resolved at serialization with an empty named bag: a header names the table, never a record. Each key is omitted when unset, so every table shipped before this record is byte identical.

### H1b: the two action slots are not interchangeable, and a BulkAction is refused here

`headerActions(array $actions, ?HeaderActionsPosition $position = null)` takes a plain `Action` or an `ActionGroup`, including a plain `Action` carrying `accessSelectedRecords()` (ADR-0040 S1). A `BulkAction` is refused at construction, at the top level and inside a group alike, with a message naming `toolbarActions()` and naming the selection-carrying alternative.

**Divergence from v5, recorded.** v5's `pushHeaderActions()` accepts `Action | BulkAction | ActionGroup` and rejects only what is none of those. Oriel is narrower, and the reason is a real difference in how the two frameworks reveal a bulk action. In Oriel a `bulk-action` node is REVEALED by a selection and absent without one (ADR-0019 D2), while the header region is chrome that never appears or disappears; honouring v5's permission would mean duplicating the reveal-on-selection machinery into a region that has no reveal. It is also a placement v5 allows without using: its own blade puts the `BulkActionGroup` detection in the toolbar.

The narrowing costs nothing an author needs, because ADR-0040 S1 already split the capability the other way. A header action that must see the selection is a plain `Action` with `accessSelectedRecords()`, which stays mounted at all times and is merely disabled while the selection is empty. That is v5's own split, since `accessSelectedRecords()` is declared on the base `Action`.

A header action carries the ADR-0019 D1 placeholder rule, the same one toolbar actions carry: it acts on the whole table, so a `{key}` in its url or action is a construction-time error.

### H1c: `headerActionsPosition()` ships whole

Both cases of v5's `HeaderActionsPosition`, `Adaptive` and `Bottom`. Elected at the checkpoint over the leaner recommendation of shipping only the default.

Its entire effect in v5 is one CSS class toggle, verified by reading every reference to the enum in the tree: `Adaptive` adds `sm:flex-row sm:items-center` to the header box and `sm:ms-auto` to the action row, so the actions sit beside the heading from `sm` up and stack under it below; `Bottom` omits the toggle and leaves the default `flex-col` in force at every width. Nothing else reads it.

`Adaptive` is omitted from the wire, being both v5's default and the behaviour a table with no position already renders. Only `Bottom` rides.

### H2: the region outlives the row model, and this is verified rather than assumed

Three interplays, all of which fall out of the region being chrome rather than rows, and all of which v5 agrees with:

- **Layout mode.** ADR-0034 L1's columns-layout mode drops the `<table>` element entirely. The header region renders identically, because it precedes the body and knows nothing about it. v5 reaches the same place: its header block precedes `fi-ta-content-ctn` and never consults `$hasContentLayout`.
- **An empty table.** The region renders above the empty state. v5's `$hasHeader` carries no record-count term at all, and its empty-state block is a sibling AFTER the content container rather than a wrapper around the header.
- **A region reload.** Carried by construction, per H1a.

The DOM order the renderer draws is v5's: heading, description, header actions, then the toolbar (search, filters, column manager, toolbar actions), then the selection banner, then the rows. Placement is asserted as painted geometry rather than presence, per rule 3(c): a region rendering below the table would satisfy every presence check and be the wrong feature.

## Renderer

One internal component, `table/OrielTableHeader.vue`, never registered and never exported (ADR-0016 internal decomposition).

Its `data-slot` is `table-header-region`, not `table-header`, and the rename was forced rather than chosen: the vendored shadcn `<TableHeader>` already emits `data-slot="table-header"` on the `<thead>`, so the first spelling collided with every table's own head. The collision was live and a test caught it.

## Consequences

The `headerActions()` parity row moves from `partial` to shipped, and the `Table header region` row that ADR-0041 filed as its blocker closes with it. Both were re-annotations before they were features, which is the ADR-0040 audit paying out a second time.

`Table` gains a fourth chrome concern. The empty-state strings stay where they are: they are the empty state's, not the header's, and merging them would conflate two regions with different lifetimes.

## Rejected

- **`Table::header(View|Htmlable|Closure)`**, v5's whole-region custom-view replacement. It takes a Blade view, and a Blade view cannot cross a JSON wire. The composable equivalent is a schema node, which the page already has above the table.
- **The region as an ADR-0039 named region**, per H1a.
- **A `BulkAction` in `headerActions()`**, per H1b.
- **`headerActionsPosition()` as Adaptive-only**, recommended at the checkpoint and elected against; both cases ship.

## References

Filament v5.7.3, verified from source on 2026-07-29:

- `packages/tables/src/Table/Concerns/HasHeader.php`: `heading()` (:31), `description()` (:17), `header()` (:24), and the three `evaluate()`-backed getters (:38-50).
- `packages/tables/src/Table/Concerns/HasHeaderActions.php`: `headerActions()` (:32) with its optional position argument, `pushHeaderActions()` (:65) and its `InvalidArgumentException` (:77), `headerActionsPosition()` (:22), `getHeaderActionsPosition()` (:86) defaulting to `Adaptive`.
- `packages/tables/src/Actions/HeaderActionsPosition.php`: exactly two cases.
- `packages/tables/resources/views/index.blade.php`: `$hasHeader` (:124, no record-count term), the `fi-ta-header-ctn` block (:265-), heading then description then `fi-ta-actions` (:270-), the toolbar as a sibling below it, and the empty-state block as a sibling after the content container.
- `packages/tables/resources/css/container.css`: the `fi-ta-header-adaptive-actions-position` toggle, which is the enum's only effect.

Builds on ADR-0040 (the audit that found this gap, and S1's selection-carrying plain action), ADR-0019 D1 (the toolbar slot and its placeholder rule), ADR-0034 L1 (layout mode), ADR-0039 (regions), and ADR-0017 D2 (serialization-time closures).
