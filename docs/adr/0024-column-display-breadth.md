# ADR-0024: Column display breadth

Status: accepted

Date: 2026-07-18

## Context

Oriel ships one column class, `TextColumn`, and every cell serializes to a scalar string. The Filament parity report records the gap plainly: value formatting exists (`date`, `dateTime`, `numeric` over a single `formatStateUsing` slot) but every display concern beside the value is missing. There is no badge, no color, no alignment, no truncation, no tooltip, and there is no `IconColumn` or `ImageColumn` at all. Those are pure display concerns that fit the serialize then render model exactly as `TextColumn` does, so closing the gap is additive work rather than an architectural fight.

Before touching code, the value formatting semantics were verified live against Filament v5.1.1 source rather than from memory, because a "separate value from decoration" refactor is only meaningful if we know what Filament actually does. The finding: `formatStateUsing` is a single closure slot, and `date`, `dateTime`, `time`, `since`, `isoDate`, `money`, and `numeric` are all sugar that write that same slot, so calling more than one is last write wins, not composition. Oriel already matches this exactly (ADR-0017 D4 built `date`/`dateTime`/`numeric` as wrappers over one `formatStateUsing` slot with last call wins). Decoration in Filament (`badge`, `color`, `icon`, `alignment`, `limit`, `words`, `wrap`) and the tooltip channel are architecturally separate from that value slot and compose on top of it. So the value side needs no change, and the only architectural commitment is to keep decoration off the value slot and on its own wire keys.

The decisions below were locked at a maintainer checkpoint under the ADR-0016 protocol v3. Round 1 settled housekeeping and CI governance (recorded in ADR-0023 and an ADR-0022 amendment). Round 2 settled the value and cell semantics (D1, D2, D3). Round 3 settled the display surface (D4 through D7). The maintainer's electing pattern favored the broader decoration set and the leaner, more axe safe image rendering.

## Scope

The v1 surface adds display breadth to the table's columns without adding any editable or interactive column. `TextColumn` gains `badge()`, `color()`, `alignment()`, `limit()`, `wrap()`, and `tooltip()`. Two new column classes land: `IconColumn`, which renders an icon per row (boolean mode by default, or an icon and color resolved from the row state), and `ImageColumn`, which renders an image per row with required alternative text. The renderer gains a curated icon name registry, per type cell renderers, and a tolerance fallback for an unknown column type. The wire gains a per column `type` discriminator (default `text`) and a structured cell shape used only where a scalar cannot carry the display, leaving every existing scalar cell and fixture byte identical. The playground demonstrates all of it on the users table.

Out of scope and recorded as deferred: `ColorColumn`; the editable columns (`ToggleColumn`, `SelectColumn`, `TextInputColumn`), which are a genuine architectural divergence that must be modeled as an action dispatch rather than reactive binding; per cell `url()` and `action()`; `toggleable()` user visibility; summarizers and aggregates; the layout columns (Stack, Split, Panel); an icon beside text on a `TextColumn` (`icon()` on text is held until after `IconColumn` proves the icon vocabulary); and `words()` truncation (only character `limit()` ships). These are named in the Deferred section with the parity report's achievability notes.

## Decision

### D1: Value formatting is confirmed, decoration is separated

Value formatting does not change. `formatStateUsing` stays the single per cell string transform, and `date`, `dateTime`, and `numeric` stay its sugar with last call wins, which is the verified Filament v5 semantics, so no existing code, test, or fixture moves on the value side. This record ratifies that model rather than reworking it, and it documents the verified precedence so a future contributor does not mistake the single slot for a bug.

The architectural commitment is that decoration never folds into the value slot. A badge, a color, an alignment, a truncation, a wrap, or a tooltip is carried on its own wire key, never encoded into the formatted string. This mirrors Filament, where the value formatter and the decoration methods are separate concerns that compose, and it is what lets the renderer style a cell without parsing its text. The split is additive because the current wire carries no decoration at all, so nothing that exists today is reshaped by drawing the line here.

### D2: Cell shape is column scoped, scalar by default

A plain `TextColumn` with no per record decoration serializes a scalar cell exactly as today, a string or a number or null, so every frozen fixture that carries a plain text table stays byte identical. Column wide static display config (the column `type`, `align`, `wrap`, `limit`, a static `badge` flag, a static `color`, a static `tooltip`) rides on the column definition in the `columns` array, not on each cell, because it is the same for every row and repeating it per row would bloat the wire.

A cell serializes as a structured object only when the column resolves a per record decoration for it or is a non text type. A `TextColumn` that declares a record aware (`Closure`) `color` or `tooltip` serializes each cell as `{ "value": <formatted>, "color"?: <name>, "tooltip"?: <text>, "badge"?: <bool> }`, with each decoration key omitted when it resolves to null under canonical minimisation. An `IconColumn` always serializes `{ "icon": <name>, "color"?: <name>, "label": <text> }`, and an `ImageColumn` always serializes `{ "value": <src>, "alt": <text> }`. The renderer discriminates on the runtime shape (an object is a structured cell, anything else is a scalar) and merges the column wide config with the per cell values, so a static color set on the column and a closure color resolved per row are read through the same effective lookup.

The ADR-0011 D3 and ADR-0017 D6 row key security boundary is unchanged and this is load bearing: the row remains a flat map of declared column keys plus the reserved `_key` and optional `_url`, and a structured cell lives inside a declared column's value, so it never adds a row level key and never widens the whitelist. The serializer still copies only declared column keys out of a record, so an undeclared attribute cannot ride a structured cell onto the wire. The protocol schema constrains the node envelope, not cell contents, so the structured cell is an application level shape validated by the serializer and the column classes, consistent with how the bulk body contract sits outside the schema.

### D3: Icon vocabulary is a curated lucide name registry

The wire carries lucide icon names as strings (for example `circle-check`, `circle-x`). The renderer resolves a name to a component through a curated map built from named single icon imports, `{ "circle-check": CircleCheck, ... }`, which is tree shakeable and extensible by the host, and an unknown name resolves to a development mode warning and renders nothing rather than throwing. This follows Lucide's own guidance, which explicitly labels the alternative, a namespace import resolved dynamically by name, as not recommended because it pulls the entire icon set into the bundle and its tree shaking is unreliable across bundlers. The curated map is the same explicit over dynamic philosophy the renderer already applies to its node type registry.

The divergence from Filament is recorded here and in the parity report. Filament's first party icon set is Heroicons, resolved through `FilamentIcon::resolve` with a `Heroicon::*` enum fallback, and Heroicons ships an outline and a solid variant baked into each enum name. Lucide ships a single stroke style, so the boolean defaults map to the nearest lucide names (`circle-check` for the true icon, `circle-x` for the false icon, verified against the installed `@lucide/vue` rather than assumed) and the outline and solid distinction does not carry over. A host that swaps the icon set registers its own names in the map.

### D4: TextColumn decorations

`TextColumn` gains `badge(bool|Closure $condition = true)`, `color(string|Closure|null $color)`, `alignment(string|Closure $alignment)` with the `alignStart()`, `alignCenter()`, and `alignEnd()` sugar, `limit(int|Closure|null $length)`, `wrap(bool|Closure $condition = true)`, and `tooltip(string|Closure|null $tooltip)`. Every closure is resolved once at serialization through the shared `EvaluatesClosures` trait with the ADR-0017 injection set, so it receives `state` (the raw cell value), `record` (the Eloquent model on the query path or the array on the records path), and `column` (the column instance). Method names follow Filament v5, verified against the `HasColor`, `HasIcon`, `CanFormatState`, `HasAlignment`, `CanWrap`, and `HasTooltip` concerns; Oriel keeps its established `column` injection key where Filament v5 has moved to `component`, for consistency with the existing `format()` injection.

`color()` reuses the shared ADR-0008 color vocabulary (`primary`, `danger`, `gray`, `success`, `warning`, `info`) through the renderer's `colorVariant` helpers, so a column color and an action color are the same names. `badge()` marks the column so the renderer wraps each cell value in the vendored `Badge`, and `color()` sets the badge or text color. `alignment()`, `wrap()`, and `limit()` are column wide presentation applied by the renderer to every cell: alignment maps to a text alignment class, wrap toggles multi line rendering, and limit truncates the displayed string to the character count with an ellipsis. Truncation is applied in the renderer rather than the serializer, a deliberate divergence from Filament's server side `Str::limit`, because truncation is a presentation concern and keeping the full value on the wire preserves it for the tooltip and keeps sorting on the underlying value honest. `tooltip()` renders through the native `title` attribute in v1, which is accessible and needs no new vendored primitive; a styled tooltip is deferred. An icon beside text is deferred so `IconColumn` can prove the icon vocabulary first, and `words()` truncation is deferred in favor of character `limit()`.

### D5: IconColumn and ImageColumn

`IconColumn::make(key)` renders an icon per row. `boolean(bool|Closure $condition = true)` is the default intent: a true state renders the true icon in the true color and a false state renders the false icon in the false color, matching Filament's defaults, so true resolves to `circle-check` in `success` and false to `circle-x` in `danger`, each overridable with `trueIcon()`, `falseIcon()`, `trueColor()`, and `falseColor()`. Outside boolean mode, `icon(string|Closure)` and `color(string|Closure)` resolve the icon and color from the row state. `size(string|Closure|null)` sets the rendered size. Because the icon carries meaning rather than decoration, every icon cell also carries a `label`, the accessible text the renderer exposes as the icon's name (defaulting to a yes or no reading in boolean mode), so a screen reader announces the state and the axe gate stays green.

`ImageColumn::make(key)` renders an image per row as a plain `<img>`, not a vendored component, because shadcn-vue has no generic image primitive (only the circular initials Avatar) and a bare `<img>` gives first class control of the `alt` attribute that the axe gate depends on. `circular(bool|Closure $condition = true)` toggles a rounded class and `size()` sets the dimensions, both column wide presentation. Alternative text is required by design, a deliberate divergence from Filament, which never emits `alt` and leaves accessibility to a manual `extraImgAttributes(['alt' => ...])`. Oriel defaults `alt` to the column label so it is never empty and the gate is safe out of the box, and `alt(string|Closure)` overrides it with per record text resolved through the same injection set. The `alt` value is always present on the image cell.

### D6: Renderer tolerance for an unknown type

Column definitions gain a `type` discriminator, one of `text`, `icon`, or `image`, defaulting to `text` and omitted from the wire when default so existing column definitions are byte identical. The renderer dispatches cell rendering on the column type. An unrecognized type falls back to text rendering and emits a development mode warning, extending the ADR-0002 tolerant runtime doctrine (a strict serializer, a tolerant renderer) from node types to column types. A forward compatible renderer therefore renders an older or unknown column as plain text rather than breaking the table.

### D7: Playground demo and fixtures

The playground users table is extended to exercise every new capability, chosen because extending the one table the browser suite already drives keeps the demonstration and the regression net in one place. The `role` column becomes a badge `TextColumn` with a color map (a closure mapping each role to a color name). A `subscribed` column becomes a boolean `IconColumn`. An `avatar` column becomes an `ImageColumn`. The `email` column gains a `limit()`. The image source is a deterministic inline data URI resolved by an accessor, never a network fetch, so the browser suite runs hermetically with no external dependency and no flake. The users table fixtures are extended in place as an approved additive touch (listed in the wire delta below) rather than adding a parallel fixture, keeping the demonstrated surface and its parity coverage on the one table.

## Consequences

The table gains the display breadth that separated Oriel from Filament on every column concern except editing and interaction, and it does so additively: the value formatting model is unchanged, scalar cells and their fixtures are untouched, and the structured cell appears only where a decoration or a non text type needs it. The renderer gains a reusable icon registry and a per type cell dispatch with a tolerance fallback, so a third column type later is a registry entry and a renderer branch. The row security boundary is unchanged, verified by the existing whitelist tests continuing to pass against the new structured cells.

The residue is the set of divergences from Filament, each recorded: truncation and tooltip are presentation concerns owned by the renderer rather than the serializer; the icon set is lucide rather than Heroicons, losing the outline and solid distinction; and alternative text is required rather than optional, which is stricter than Filament by design because the axe gate demands it. The parity report rows move from missing and partial to full and partial as shipped.

## Amendment (2026-07-25): a column header follows its column's alignment

D4 put `alignment()` on the body cells and stopped there, which was wrong and stayed invisible until the ADR-0034 footer landed underneath. An `alignEnd()` column then painted a right-aligned number in every row and a right-aligned total in the footer, under a header label still hanging off the left edge: the one element in the column pointing the other way. Presence assertions and axe both pass on that, which is the rule 3(c) defect class exactly.

Filament v5 aligns the header with the column, verified live in `packages/tables/resources/css/header-cell.css`: `fi-align-end` sets `text-end` on the header cell and `justify-end` on its sort button, `fi-align-center` sets `text-center` and `justify-center`, and the same pairs exist for every member of the alignment vocabulary. The renderer now does the same. The header cell takes the column's alignment classes, its content row switches from `inline-flex` to a full-width `flex` with `justify-end` or `justify-center` for a non-start alignment so the sort button's own justification decides where the label sits, and the sort button's `-ml-1` becomes `-mx-2`, cancelling its `px-2` on both sides so the label's text box lands on the cell's padding edge whichever direction the column is aligned. That last part also corrects a smaller pre-existing 4px inset on every start-aligned sortable header.

Nothing changes on the wire: `alignment()` already emitted `align`, and the parity row for it was already full, because the gap was in the renderer rather than the vocabulary. The regression net is two computed-geometry browser assertions on the projects table (rule 3(c)): for `budget`, the painted text boxes of the header, the body cell, and the summary cell share a right edge, and that edge is the cell's own padding edge; for `is_featured`, whose header label nearly fills its narrow column so a painted centre cannot discriminate, the header cell's resolved `text-align` must match its body cell's, with the painted centres confirming the label and the switch line up.

## Deferred

- `ColorColumn`, a color swatch cell, a small additive column deferred only for scope.
- The editable columns `ToggleColumn`, `SelectColumn`, and `TextInputColumn`, the one genuine architectural divergence: Filament relies on a live `wire:model`, and Oriel has no persistent instance, so an editable cell must be an explicit action dispatch carrying the record, column, and value, built on the existing action and effects machinery, not reactive two way binding.
- Per cell `url()` and `action()`, the same primitive as the action and effects channel applied at finer grain.
- `toggleable()` user column visibility, UI chrome plus a per user preference store comparable to the pagination and selection chrome.
- Summarizers and aggregates, which are orthogonal SQL in the query path and a collection pass in the records path.
- The layout columns Stack, Split, and Panel, pure composition nodes with children.
- An icon beside text on a `TextColumn`, held until the icon vocabulary is proven by `IconColumn`.
- `words()` truncation and a styled (non native) tooltip, held in favor of character `limit()` and the native `title` in v1.

## Rejected

- Folding decoration into the value formatting slot (D1): it would force the renderer to parse a cell's text to style it, and it diverges from Filament, which keeps the value formatter and decoration separate.
- A uniform structured cell for every column (D2): a single cell shape would simplify the renderer to one path, but it rewrites every existing scalar cell into an object, churning every frozen fixture for no parity gain. The column scoped shape keeps scalars scalar.
- Dynamic icon resolution by name from a namespace import (D3): Lucide documents it as not recommended because it bundles the whole icon set and tree shakes unreliably. The curated map is explicit and tree shakeable.
- A vendored Avatar for image cells (D5): the Avatar is a circular initials primitive that passes `alt` only by attribute fallthrough and pairs with a required fallback, two paths and weaker `alt` control, where a plain `<img>` is one path with first class `alt` for the gate.

## References

- ADR-0002 Wire protocol v1 (the strict serializer, tolerant renderer doctrine D6 extends to column types).
- ADR-0008 Actions v1 (the shared color vocabulary `color()` reuses).
- ADR-0011 Tables v1 (the D3 row key security boundary, the scalar column cell D2 preserves).
- ADR-0016 Internal architecture conventions (the concern trait grouping and construction time invariants the new columns follow).
- ADR-0017 Serialization time closures (the `EvaluatesClosures` injection set every decoration closure uses, and the confirmed single slot value model).
- Filament v5.1.1: `CanFormatState` (single `formatStateUsing` slot, last write wins), `HasColor` / `HasIcon` / `HasAlignment` / `CanWrap` / `HasTooltip` (the `TextColumn` decoration method names), `IconColumn` (`boolean()` defaults, `trueIcon`/`falseIcon`/`trueColor`/`falseColor`), `ImageColumn` (`circular()`, `imageSize()`, `extraImgAttributes` for the absent `alt`), verified live.

## Amendment (2026-07-26): the image alt falls back to the derived label, not the raw attribute name

D5 states that alternative text "defaults to the label so it is never empty". The shipped code did not do that. `HasImageDisplay::resolveAlt()` ended in `$this->label ?? $this->stateKey()`, falling back to the RAW attribute name whenever `label()` had never been called, and a comment justified it as "the RAW name, not the derived label, because that is what shipped and the fixtures record it". Both the unit test and one fixture pinned that behaviour, so the bug was recorded three times over and the prose once.

The prose is right and the code was wrong. `Column::getLabel()` (and the Entry equivalent) always derives a label from the state key, so there is no case where the label is unavailable and the raw name is the only thing left; the fallback now reads `$this->getLabel()`. An unlabelled `ImageColumn::make('avatar_url')` announces "Avatar url" instead of making a screen reader spell out `avatar_url`, which is the accessibility outcome D5 described in the first place. The fix lands in the shared concern, so `ImageEntry` takes it identically rather than needing its own correction.

Two records that pinned the old behaviour are corrected with it: the unit expectation in `tests/ColumnDisplayTest.php`, and `fixtures/nodes/infolist.json`, whose image entry cell moves from `"alt": "avatar"` to `"alt": "Avatar"`. That is a corrective value change to a frozen fixture rather than an additive touch, flagged and ratified at the ADR-0037 Round 1 checkpoint before it was made, and it is the only fixture this amendment touches; every other fixture stays byte-identical.

## Amendment (2026-07-26): the copyable-versus-clickable rule lives once, on the shared display concern

C1b's refusal (a copyable swatch may not also set `url()` or `action()`) and ADR-0033 L1's row-anchor exclusion (a copyable cell may not carry the row's anchor) were implemented as per-type overrides: `ColorColumn` and `ColorEntry` each overrode `guardExclusiveCellBehaviour()` to call a colour-specific guard, and `ColorColumn` additionally overrode `isRecordLinkEligible()` to subtract copyability. Three restatements of one idea, on two types, in two repositories of the rule.

They are one rule, and it is not about colour: a copyable element is INTERACTIVE, so it may neither pair with another click target nor nest inside an anchor. It now lives once in `HasDisplayInteraction`, the display concern both `Column` and `Entry` already use. That trait's `guardExclusiveCellBehaviour()` enforces both halves, consulting a single new predicate, `isCopyableDisplay()`, which returns false on the base so every display type answers the question and only copyable ones override it. `HasColorSwatchDisplay` opts in by answering that predicate and owns nothing else of the rule; `Column::isRecordLinkEligible()` consults the same predicate, so the `ColorColumn` override is gone. This follows the precedent already set by `HasColumns::hasCopyableColumn()`, which reads copyability off the serialized column rather than type-checking, "so a future copyable column type is covered without touching this".

The move is behaviour-preserving and the existing guard tests are the contract: they stayed green through it, including the refusal in both declaration orders and the shipped "already the cell's click target" wording. Two coverage gaps closed alongside. The predicate resolves the flag rather than asking whether a type COULD copy, so `copyable(false)` keeps both the row anchor and the right to set `url()`, which nothing pinned before. And the types that never had a guard (`TextColumn`, `ImageColumn`, `IconColumn`) now run the rule from the base and are provably untouched by it: each stays record-link eligible and each still accepts `url()`, which is the positive control that the consolidation stayed additive.

## Amended by ADR-0145 (2026-10-19)

D5's signatures now hold as written: `icon()`, `boolean(Closure|bool)` and `color()` in boolean mode work, and a null boolean state draws nothing instead of the false cross.
