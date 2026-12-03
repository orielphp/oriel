# ADR-0025: Column manager

Status: accepted

Date: 2026-07-18

## Context

Filament lets a user hide, show, and reorder a table's columns from a "column manager" dropdown, with the choice remembered across visits. Oriel had none of this: every declared column always rendered, in declaration order, for every user. The Filament parity report recorded the gap under table chrome. This is a per user view preference layered on top of the existing column definitions, so like the rest of ADR-0024's display breadth it fits the serialize then render model without an architectural fight: the column definitions gain opt in flags on the wire, and the renderer owns the dropdown, the drag interaction, and the persistence.

The names and behaviour were verified live against Filament v5.1.1 source before electing anything. Filament exposes `toggleable(bool | Closure $condition = true, bool | Closure $isToggledHiddenByDefault = false)` and `toggledHiddenByDefault()` on a column (`CanBeToggled`), a table level `reorderableColumns()` for drag reordering (distinct from the row level `reorderable()`), and a `HasColumnManager` concern that persists column state to the user's session by default. Oriel mirrors the toggle names exactly and diverges deliberately on reordering and persistence, recorded in the decisions below.

The decisions were taken at the protocol v3 checkpoint (Round 2, T1 to T4). This record captures the locked round.

## Decision

### D1: Toggle names mirror Filament exactly

`Column` gains `toggleable(bool|Closure $condition = true, bool|Closure $isToggledHiddenByDefault = false)` and `toggledHiddenByDefault(bool|Closure $condition = true)`, matching the verified v5 signatures. A column is fixed in the layout and always visible until it opts in. `toggleable()` also sets the hidden by default flag through its second argument, so `toggleable(isToggledHiddenByDefault: true)` is the one call idiom, and `toggledHiddenByDefault()` stays callable on its own after `toggleable()`.

### D2: Reordering is per column, drag on the header, not a table flag

Filament's `reorderableColumns()` is a single table level switch. Oriel diverges: reordering is expressed per column inside the existing `columns([...])` array through `reorderable(bool|Closure $condition = true)` and its inverse `fixed(bool $condition = true)`, with no separate table level method (the maintainer's steer). A column is `fixed` (immovable) by default and opts in with `reorderable()`; `fixed()` is the explicit default, and the way to pin a single column back when an app has flipped the default. The bare name `reorderable()` is free because Oriel has no row reordering feature to collide with, unlike Filament where the bare name means row reordering. The interaction is a drag handle that appears on the column header on hover, so dragging a column to a new position rewrites the order, rather than the up and down buttons the first sketch proposed.

### D3: A global default through the existing Configurable concern

Some applications prefer columns reorderable by default. Rather than a new surface, the `Column` family adopts the ADR-0013 `Configurable` concern, so `TextColumn::configureUsing(fn (TextColumn $column) => $column->reorderable())` flips the default for every column of a type, applied inside `make()` before the fluent chain, so a per column `fixed()` still overrides it. With no configuration registered the default is fixed, and `configure()` is a no op, so the wire and every fixture stay byte identical.

### D4: Persistence is per user localStorage, a carve out from URL is state

Oriel's rule is that table state (sort, search, filters, page) lives in the URL so a link reproduces a view. Column visibility and order are deliberately excluded: they are a personal chrome preference, not shareable view state, so putting them in the URL would bloat a shared link and collide with the query parameters that carry data state. They persist instead to `localStorage` under `oriel:columns:{tableId}`, accessed SSR safely (guarded for a missing `window`), with the reset action clearing the key. This diverges from Filament's server session persistence because Oriel's wire is stateless; the divergence is recorded. Browser tests get a clean storage context by default so a persisted state never leaks between scenarios.

### D5: Accessible reorder, so the axe gate stays green

A pointer only drag interaction has no keyboard path and fails the ADR-0009 axe gate at the serious level. The reorder affordance therefore ships with both a pointer drag (the header handle) and a keyboard path (arrow key movement on the focused header, announced through an aria live region), so the same capability is reachable without a mouse. This is why the first sketch's HTML5 drag was not simply adopted; the accessible keyboard path is a hard requirement, not an enhancement.

### D6: Wire shape and the manager gate

Each column definition carries `toggleable`, `toggledHiddenByDefault`, and `reorderable` as booleans, each omitted at its default (false), and `toggledHiddenByDefault` nests under `toggleable` since it is meaningless without it. The table emits the column manager chrome strings (`columnManager`, `columnManagerReset`, `toggleColumn`, `reorderColumn`, the arias interpolated client side with `:label`) through the ADR-0014 translation bag, and only when at least one column is toggleable or reorderable, so a table that opts into neither carries none of the chrome and the renderer shows no manager affordance. Selection checkbox and row action cells are outside the column set and are never toggleable or movable.

## Consequences

The core protocol, the builder API (D1 to D3), the wire flags and chrome (D6), and the `Configurable` default (D3) ship in this session with unit coverage and a byte checked, additively extended `table-interactive` fixture. The renderer (the dropdown, the drag and keyboard reorder, the localStorage persistence and reset, and applying visibility and order to header, cells, and the manager itself), the playground demo, and the browser suite are the remaining half and are recorded as the next step; the reorder half (D2, D5) is the descope candidate ahead of persistence if time forces a cut, in which case toggle only ships and reorder is deferred.

## Rejected

A table level `reorderableColumns()` flag mirroring Filament, rejected in favour of the per column D2 model at the maintainer's direction. A URL encoded column state, rejected per D4. Up and down buttons as the only reorder affordance, kept as the descope fallback but not the primary design per D5.

## References

Filament v5.1.1 verified live: `CanBeToggled` (`toggleable`, `toggledHiddenByDefault`), `HasColumnManager`, table `reorderableColumns()`. Builds on ADR-0011 and ADR-0012 (the table and its A1 toolbar right slot), ADR-0013 (`Configurable` timing), ADR-0014 (node owned chrome), ADR-0016 (the protocol v3 checkpoint this round ran under), and ADR-0024 (the column display breadth this extends).

## Amendment (2026-07-18): always-visible grips and the accepted reorder accessible-name verbosity

Two questions the renderer half left open are settled here and removed from the open-questions backlog.

Always-visible grips, promoted into the decision. D2's prose described the drag handle as appearing "on the column header on hover". The shipped renderer instead renders the grip unconditionally for every reorderable column (`v-if="column.reorderable"`, with only the button background responding to hover), and that behaviour is promoted from an implementation detail to the decision. A persistent grip is the touch discoverability affordance, since a hover-reveal control has no touch equivalent, and it is the keyboard focus target the D5 accessible path tabs to, so it must exist before any interaction. A hover-reveal grip is rejected on both counts, and the "on hover" wording in D2 is superseded by this amendment.

The reorder accessible name, accepted as v1. The reorder handle carries `aria-label="Reorder :label"` (the `reorderColumn` chrome string with `:label` interpolated to the column label), and the same column label also labels the adjacent sort or label control, so traversing a reorderable and sortable header voices the label twice ("Reorder Name", then "Name"). This verbosity is accepted for v1 rather than restructured (for example by making the grip label the whole header cell and dropping the redundant announcement), because the doubled name is unambiguous and correct while the restructure would couple the reorder control to the sort control's markup. Recorded as accepted, not deferred.

## Amendment (2026-07-18): hop-over semantics confirmed, and the focus-follows-grip contract

A stabilization pass elected the reorder semantics and announcement basis at a one round mini checkpoint, and fixed two renderer defects the shipped reorder carried. This amendment records the elected semantics and the new focus contract so a future session inherits them rather than re-deriving them.

Hop-over semantics, confirmed. When a fixed column sits between reorderable ones, a reorderable column keeps its own permutable slot and hops over the fixed column, which stays anchored at its declaration index. The alternative (collapsing every fixed column to the left edge) was rejected because it destroys the author's intended column interleaving for a mere reorder. This is the model the composable already shipped (the reorderable subsequence is permuted, then rewoven into the full order at the reorderable positions while every fixed key is left in place), and it is confirmed here, not changed. Its correctness in both directions and at the boundary adjacent to a fixed column is now locked by composable unit coverage.

Announcement basis, confirmed as the reorderable slots. The live region announces "Position X of Y" counting only the reorderable columns, not all columns. This basis cannot desync from what a keyboard user perceives: one arrow press always moves the grabbed column by exactly one reorderable slot, so the announced position advances by exactly one per press, whereas counting all columns would jump the number by two whenever the column hops a fixed neighbour. This too is the shipped behaviour, confirmed.

The focus-follows-grip contract, new. The keyboard reorder mutates the column order, so Vue re-renders the header and relocates the grabbed cell's node, which drops focus off its grip and strands a keyboard user mid-move (browser-verified: after an arrow step the active element fell to `<body>`). The contract added here is that after every key the reorder handler acts on (grab, arrow step, drop, and Escape cancel), focus is re-acquired on the acted column's grip on the next render tick, keyed by column key so focus rides the moved node. The re-acquisition is gated on the handler having acted (it `preventDefault`s exactly those keys, so `defaultPrevented` is the signal), which keeps a plain Tab away from the grip from being trapped. The composable stays DOM free by design, so this lives in the renderer component, not the composable.

Pointer-drag hardening, state-driven. The pointer path now scopes SortableJS `draggable` to `[data-oriel-reorderable]`, so a fixed column is neither a drag source nor a drop target and only the reorderable subsequence participates, matching the hop-over model rather than letting a drag drop a column into a fixed slot. On drop, Sortable's DOM mutation is reverted to the dragged cell's captured origin sibling (recorded at drag start) so Vue's keyed render stays the single source of truth, and the reorder is then driven through state. The revert no longer indexes `parent.children[oldIndex]`, which was off by the non-draggable selection and row-action header cells whenever the table carried them. The real-drag browser assertion stays skipped (Playwright drag against a custom pointer widget is unreliable, recorded 2026-07-18); the pointer path is covered by the composable's `applyReorderableOrder` unit tests and a manual drag pass.

## Amendment (2026-07-19): the table-level reorder model, superseding the per-column D2 and D5 design

This session reverses the per-column reorder model. Reordering is now a single table-level switch, matching Filament v5 exactly, and the per-column affordance is a fixed-block pin rather than a per-column opt-in. The decision was taken at a protocol v3 checkpoint as a labelled breaking option, with Filament v5's shape as the tiebreaker, and the maintainer elected to record it as this amendment rather than a new ADR. It supersedes D2, the reorder half of D5, the always-visible-grip amendment's `column.reorderable` wording, and the whole hop-over amendment, and it reverses the "Rejected" note that turned the table-level flag down.

The model. `Table::reorderableColumns(bool|Closure $condition = true)` opts the whole table into reordering, mirroring Filament v5's verified method of the same name. Every column is then reorderable unless it opts out with `fixed(bool|Closure $condition = true)`. The per-column `reorderable()` method is removed outright with no deprecation shim, since the package is pre 1.0 and the checkpoint approved the break. The fixed columns are lifted out of the reorderable set and pinned to the logical start edge (the leading side in the reading direction, recorded as the start in LTR with RTL deferred behind the same logical-start rationale), in declaration order among themselves, so the columns that stay reorderable form one contiguous run beside the pinned block. The selection checkbox and the row actions cell remain chrome the renderer pins outside the column set, unchanged.

Why the reversal. D2 chose the per-column model as a deliberate divergence from Filament at the maintainer's earlier steer, on the reasoning that the bare name `reorderable()` was free because Oriel has no row reordering. That reasoning still holds, but the checkpoint weighed it against Filament v5 parity and the interaction simplification a contiguous run buys, and the maintainer elected the Filament-exact table-level model. Filament has no per-column pin at all (there is no `fixed()` there, only the all-or-nothing table switch), so `fixed()` is an Oriel extension beyond Filament, kept because pinning a single column, an avatar or an id, is a real need the table-level switch alone cannot express.

The interaction, simplified. Because the reorderable columns are contiguous, the keyboard arrows move the grabbed column within that run and never step onto a fixed column, so the hop-over machinery is gone. There is no fixed column interleaved in the run to hop. The announcement still counts "position of total" over the reorderable run, and a hidden column (toggled off) is anchored like the fixed block, kept out of the interactive run and its total and rejoining at its slot when re-shown, so the run the header renders and the run the reorder math walks are always the same set. The always-visible grip and the focus-follows-grip contract from the earlier amendments are unchanged and carry forward.

The wire delta. The per-column `reorderable` key is removed. A pinned column now carries `fixed: true` (omitted at its reorderable default). The table node gains a `reorderableColumns: true` flag (omitted when the table is not reorderable). The `table-interactive` fixture pair is edited under the checkpoint-approved break: `name` and `email` drop their `reorderable` key, `avatar` gains `fixed: true`, and the table gains `reorderableColumns: true`. Every other fixture stays byte identical.

The i18n gate, split. The single `hasManageableColumn()` gate that emitted the manager and reorder chrome together is split. The column manager chrome (`columnManager`, `columnManagerReset`, `toggleColumn`) rides a toggleable column, and the reorder chrome (`reorderColumn` and the four grab-and-move announcements) rides the table-level `reorderableColumns` flag. A toggle-only table emits no reorder strings, and a reorder-only table emits no manager dropdown chrome.

Persistence, sanitized on load. The stored payload shape is unchanged (`{ order, hidden }` under `oriel:columns:<tableId>`), with no version bump, because sanitization on load absorbs any older shape. On hydrate the stored order is forced to satisfy the new invariant: every fixed column is moved back to the start edge in declaration order however it was stored, and a key that no longer matches a column is dropped. An order saved under the old per-column model, with a now-fixed column sitting mid list, is therefore corrected to the pinned layout without a migration step.

## Amendment (2026-08-21, ADR-0069): D4's server half, completed on demand

D4 kept column visibility and order out of the URL and persisted them to the reader's `localStorage`, recording the divergence from Filament's server session persistence as deliberate. That decision stands unchanged, and this amendment completes the half it left open rather than reversing it.

**What was verified before amending.** Filament v5 persists column state to the server session BY DEFAULT, not on request: `persistsColumnsInSession` is `true` at `packages/tables/src/Table/Concerns/HasColumnManager.php:39` (v5.7.6, `e220b31`), where its four sibling `persist*InSession` flags all default to `false`, and `$tableColumns` is never `#[Url]`-bound anywhere in the monorepo. So v5 has always been server-side here, and the divergence was real.

**What the demand was.** The consumer audit's saved-configurations need (`docs/consumer-trial.md`, "From the audit") named server-side persistence of column visibility and order as a near-miss, sized S as "an opt-in second backend": the consumer posts column state to a column-persistence route, keyed per area. Reading the consumer settled the shape rather than leaving it a guess. The consumer stores its column list and its filter parameters in ONE row of its saved-search table, and its column-persistence route writes that same row with no name on it, so a saved view and server-side column persistence are literally the same mechanism there, discriminated only by whether the row has a name.

**What ships.** A saved view (ADR-0069 D1) may carry `{order, hidden}` as its OWN payload key, never folded into the query string. Every reason recorded in D4 therefore still holds word for word: column state does not enter the URL, does not bloat a shared link, and does not collide with the parameters carrying data state. It remains a personal chrome preference; what changes is that a reader may now deliberately attach a copy of it to a named object.

**Precedence, stated so the two stores cannot disagree.** `localStorage` remains the zero-setup default and is what an untouched table uses. An applied view's column state WINS for that navigation and WRITES THROUGH to `localStorage`, so after an apply there is exactly one answer to "what is my column layout" rather than two stores drifting apart on the next visit. Carrying column state is opt-in per view, because a shared view carrying one reader's chrome is the wrong default.

**The reconciliation is this record's own, reused rather than rewritten.** `applyViewColumns()` runs the same sanitize-on-load walk `hydrate()` does, so a view naming a column that no longer exists drops that key exactly as a stale stored order does. The drift half of the new feature cost nothing because this record had already paid for it.

**One weakness of the localStorage half is relieved as a side effect, and is worth naming.** The storage key is a hash of the page path, the table's wire id AND its column key set, so adding a column to a table silently orphans every reader's stored preferences. A view is stable against that, because it is keyed by its own identity.

## Amendment (2026-10-26, ADR-0150 D3): the server half, opt in

D4 kept column visibility and order in the reader's `localStorage` and refused server persistence twice for want of a consumer. The trial consumer is one: its readers' column settings live on the server per area. ADR-0150 elected D3 A, and it is built.

**What ships.** `persistColumnsUsing(Closure $load, Closure $save)` on the table. `$load` answers the stored `{order, hidden}` or null; `$save` receives the new state as `$columns`; both receive `$viewer` and `$request`. Storage is the host's, a session included, which is how `persistColumnsInSession()` is served. The renderer posts each new state to a columns endpoint `Page::route()` and `Resource::routes()` register, and hydrates from the loaded state instead of `localStorage`, which it then neither reads nor writes.

**What stays.** `localStorage` remains the zero-setup default, and D4's reasons stand: column state never enters the URL. The bound is the one saved views use (`boundColumnState()`), so an unknown key is dropped and a hidden key the reader cannot toggle is dropped, on save and on load alike, and the sanitize-on-hydrate walk this record built reconciles the rest. A saved view carrying columns still wins for its navigation and writes through, now to the host when the table persists.

## Amendment (2026-12-02, round 27, code review R4-03): the stored key no longer names the columns

D4's `localStorage` key was a hash of the page path, the table's wire id and its column key set, so adding a column to a table silently orphaned every reader's stored order and hidden set (the weakness the 2026-08-21 amendment named). The key is now the hash of the page path and the table's wire id alone. A column that appears later is seated by the hydrate walk (a new column is shown unless the author hid it by default), and a stored key naming a removed column is dropped on load, as before. BREAKING once: every reader's preference stored under the old key is orphaned and the table falls back to its defaults, after which the new key holds across column changes.

## Amendment (2026-12-03, round 29, decision D19): one key per table, not per page address

The stored key was the hash of the page path and the table's wire id, so a relation manager's table on `/projects/1` and on `/projects/2` kept two separate choices. v5 keys the choice on the md5 of the Livewire component class alone (`tables/src/Concerns/HasColumnManager.php`: `getTableColumnsSessionKey()` returns `"tables.{md5($this::class)}_columns"`), with no record in it, so one choice holds for every record.

Core now sends the key: a new, additive member `columnManager.key` on the table node, a 12 character hash of the declaring class and the table's id (`md5(class|id)`), present on every table that draws a column manager (a toggleable column or `reorderableColumns()`), which is why `columnManager` now rides on such a table even at the manager's defaults. The declaring class is the relation manager for its table (set in `RelationManager::getTable()`) and the page for every other table (set where the page prepares its table endpoints). It is never a record key and never the address, and it sends no class name. The renderer stores under it where it keyed on the pathname. BREAKING once more: every reader's stored choice is orphaned and the table falls back to its defaults, after which the choice holds across records.

