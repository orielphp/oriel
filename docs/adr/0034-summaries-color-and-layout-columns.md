# 0034 — Column summaries, ColorColumn, and layout columns

- Status: accepted
- Date: 2026-07-25
- Supersedes: nothing
- Amends: ADR-0020 (table chrome gains a footer region), ADR-0024 (a fourth column display type), ADR-0025 (the column manager acquires a disabling condition), ADR-0033 (anchor eligibility acquires a descent rule)

## Context

Three gaps remained in the Tables: columns parity table, all three marked `missing`: summarizers and aggregates, ColorColumn, and layout columns (Stack/Split/Panel). They are grouped here because two of them collide, and the collision is the substance of this record. A summary row aligns its values under the columns of a headed table. A layout column, in Filament v5, deletes the table head. Deciding them apart would have shipped two features that cannot coexist without noticing.

Everything below marked "verified" was read from the Filament v5.1.1 source tree and its docs on 2026-07-25, not recalled.

## The verified Filament v5 behaviour

Summaries. `packages/tables/docs/06-summaries.md:10`: "By default, there will be a single summary line for the current page of data, and an additional summary line for the totals for all data if multiple pages are available." Both lines, not one. `Concerns\CanSummarizeRecords::getAllTableSummaryQuery()` returns `getFilteredTableQuery()`; `getPageTableSummaryQuery()` returns `getFilteredSortedTableQuery()?->forPage(currentPage, perPage)`. The page line is gated in Blade on `$records instanceof Paginator && $records->hasPages()`. The author switch is `Table::summaries(bool|Closure $pageCondition = true, bool|Closure $allTableCondition = true)`.

The four built-ins are `Filament\Tables\Columns\Summarizers\{Sum, Average, Count, Range}`, all extending `Summarizer`, which uses `CanFormatState` — the same formatting trait columns use, so a summarizer formats independently of the column it sits under. `Sum` and `Average` both call `$this->numeric()` in `setUp()`. `Column::summarize(array|Summarizer $summarizers)` accepts one or many (`Arr::wrap`). `Summarizer::make()->using(fn (Builder $query): mixed)` is the custom escape hatch.

Query mechanics are a hybrid, not one query per summarizer: `getTableSummarySelectedState()` merges the `getSelectStatements()` of every summarizer that has no query modification into **one** `selectRaw` and executes it once, then injects the aliased results through `Summarizer::selectedState()`. `Range` never implements `getSelectStatements()`, so it always runs its own query; so does any `using()` summarizer.

Rendering: `<tfoot>`-style rows, one `<td>` per visible column, aligned by the column's own `Alignment`. Multiple summarizers on one column stack inside that one cell. A column without a summarizer gets an empty placeholder cell. And the load-bearing constraint, `06-summaries.md:37`: "The first column in a table may not use summarizers. That column is used to render the heading and subheading/s of the summary section." That heading cell takes a `colspan` across the leading run of summary-less columns.

Summaries assume a real query builder throughout (`getModel()`, `resolveConnection()`, `selectRaw`). `09-custom-data.md`, the page dedicated to array data sources, does not mention summaries at all.

ColorColumn. `Filament\Tables\Columns\ColorColumn`, rendered through `toEmbeddedHtml()` with no Blade view. CSS is the whole treatment: `.fi-ta-color-item { @apply size-6 rounded-md; }`. No border, no ring, and no accessible name of any kind — no `aria-label`, no `title`, no visually hidden text. `copyable()` writes `navigator.clipboard.writeText` and raises an Alpine tooltip; the docs state it "only works when SSL is enabled for the app".

Layout columns. `Filament\Tables\Columns\Layout\{Split, Stack}` extend `Layout\Component`, which extends `ViewComponent` — **not** `Column`. Both take `array<Column|Component>|Closure`. `Split` uses `HasFromBreakpoint` (`from(string)`, an unvalidated Tailwind breakpoint string; children stack below it and sit side by side from it). `CanGrow` supplies `grow(bool|Closure)`, defaulting to true. `Stack` uses `HasAlignment` and `HasSpace` (`space(1|2|3)` → `fi-gap-sm|md|lg`); `Split` has no alignment. They nest arbitrarily.

The consequence that decided L1: `Table\Concerns\HasColumns::pushColumns()` sets `hasColumnsLayout = true` on encountering any `Layout\Component`, and `index.blade.php` guards the entire `<thead>` block on `(! ($content || $hasColumnsLayout))`. There is no header row. Worse for us, `Table\Concerns\HasColumnManager::initTableColumnManager()` opens with `if ($this->getTable()->hasColumnsLayout()) { return; }` — the column manager, and with it column reordering, is never initialised. Layout columns are not additive containers in v5. They are a second rendering mode that switches other features off.

## Decisions

### S1 — Summary scope: exactly v5, both rows, with the switch

A summarized table emits two rows. "This page" covers the current pagination window of the filtered, sorted query. "Total" covers the whole filtered set. The page row is emitted only when more than one page exists, because on a single page the two rows are identical and the second is noise. `Table::summaries(bool|Closure $page = true, bool|Closure $all = true)` turns either off.

**The invariant, stated because it is the whole point.** Both rows derive from the same `filteredQuery()` the table renders from — the ADR-0022 D2 method, already shared between rendering and select-all-matching resolution. Search and filters therefore narrow the summaries *by construction*, not by a parallel code path that has to be kept in step. There is no way to apply a filter to the rows and not to the summary, because there is one applier. This is pinned by a test asserting a filtered table's summary differs from the same table unfiltered, and that pin is the mutation target in this ADR's honesty check.

**What a summary does not reflect**, stated plainly:

- An uncommitted cell edit. An ADR-0033 editable cell commits to the server and patches its own cell back; it does not re-serialize the table, so the footer keeps the value it was rendered with until the next navigation.
- A stale table generally, per ADR-0033 D5. The footer is as fresh as the envelope that carried it, no fresher.
- Anything a `records()` table's request could have narrowed. ADR-0011 D2 keeps the static source deterministic and request-blind, so its ROWS are unfiltered, and its summary therefore covers every declared row. That is the invariant holding, not an exception to it: filtering the footer where the rows are unfiltered would make the two disagree, which is precisely what the invariant forbids.

### S2a — One combined aggregate select

Every combinable summarizer contributes a SQL fragment and an alias; all fragments for one summary row merge into a single `selectRaw` executed once against a clone of that row's query. Cost is therefore **two aggregate queries per render** under S1 (one for the page window, one for the total), flat in the number of summarizers, plus one extra round-trip for each `using()` summarizer, which cannot be combined. The alternative — a round-trip per summarizer per row — would have made a four-summarizer table eight queries on every page load, and it was rejected for that.

The cost is real and per-render, and it is recorded here rather than buried: a table opts into two extra queries the moment any column declares a summarizer, and into three or more if it declares a custom one.

### S2b — `records()` mode ships

The collection path computes in memory over exactly the rows the table serializes. Note what that means and does NOT mean: because ADR-0011 D2 makes a static source request-blind, those rows are the full declared set, so the summary is unfiltered too. The ADR-0030 `supportsInMemory` matchers are therefore deliberately NOT applied here — running them would filter the footer while the rows above it stayed whole, breaking the S1 invariant in the name of honouring it. The invariant is "footer and rows come from one set", not "footer is filtered", and on this path the one set happens to be everything.

A `records()` table is also always a single page, so only the total row is ever emitted there. v5 supports array summaries not at all, so this is Oriel ahead rather than behind.

It is also not optional. Every table fixture in this repo is built with `records()` (`tests/BuilderParityTest.php`), so without this path there is no representable summaries fixture, and the fixture layer — the declared spec — would have been silent on the whole feature.

### S3a — A summarizer formats itself

`Sum::make()->money('usd')`, `Average::make()->numeric(2)`, independent of the column's own formatting. This is v5's shape and it is also the only correct one: `formatStateUsing`'s injection set is `state`, `record`, `column`, and a summary has no record. Reusing the column's slot would inject `null` into author closures that legitimately expect a model, and would make it impossible to format a `Count` differently from the text column it sits beneath.

`Sum` and `Average` default to `numeric()` as v5's do. `Count` and `Range` do not.

### S3b — `using()` ships

`Summarizer::make()->label('Median')->using($closure)` ships now rather than being deferred, so an author is never blocked on an aggregate the four built-ins cannot express.

It carries two costs, both accepted explicitly. First, a `using()` summarizer is by definition not combinable, so it leaves the S2a single select and runs its own round-trip, exactly as v5's does. Second, it needs **two closure contracts**, because the two data sources have nothing in common to hand it:

- `query()` mode: `fn (Builder $query): mixed`, matching v5.
- `records()` mode: `fn (Collection $records): mixed`, receiving the already-filtered rows as a Collection of arrays.

This is the only place in Oriel where one author-facing method takes a different closure signature per data source, and it is documented as such. A summarizer given only the wrong one for the active source fails loudly rather than silently returning null.

### S4a — A table-level summary block keyed by column

```json
"summaries": [
  { "heading": "This page", "values": { "budget": "20,400" } },
  { "heading": "Total", "values": { "budget": "143,900", "code": "18" } }
]
```

The wire reads as what it renders. The renderer resolves values by column key, so hiding or reordering a column moves its summary for free with no server involvement — the same property that made ADR-0025's manager work against the columns array. The rejected alternative, summary values hung on each column definition, would have mixed per-render data into the block that is otherwise pure configuration, and would have interleaved render output through the columns array in every parity fixture.

**Sub-decision, defaulted per the protocol.** A cell's value follows the ADR-0024 scalar-default rule: a column with exactly one summarizer carrying no explicit label emits a scalar; anything else (multiple summarizers, or one with a `label()`) emits a list of `{ label, value }` objects, stacked in that one cell as v5 stacks them. The scalar case is the common one and stays minimal.

A column with no summarizer emits **no key at all** in `values`, per ADR-0002 minimisation. The renderer draws an empty cell for it; absence on the wire is what means empty, and nothing is emitted to say so.

### S4b — v5's heading cell, with a construction guard

The heading ("This page" / "Total") occupies the first column's footer cell and takes a `colspan` across the leading run of columns carrying no summary value, exactly as v5 does. Consequently `summarize()` on the **first declared column** throws at construction, per the ADR-0016 validate-at-construction convention.

The guard's limit is recorded honestly, because it is real: it sees only the *declared* order. The ADR-0025 column manager lets a reader hide columns or drag a summarized column into first position, and the server never learns that happened. The guard cannot cover it.

**Sub-decision, defaulted per the protocol.** Rather than drop a value in that reader-reachable case, the renderer degrades: when the first *visible* column does carry a summary, the heading and the value share that cell, heading muted above value, with a development warning. The declared-order geometry is exactly as elected; this only covers the states the guard structurally cannot see. Losing an author's data to preserve a layout rule would have been the wrong trade.

Rule 3(c) applies to the footer: its assertions are computed geometry — a summary cell's painted horizontal extent against its column's header cell, and the heading cell's resolved `colspan` — never presence.

### C1 — The swatch keeps v5's size, gains a ring and a name

`size-6 rounded-md` from v5, plus `ring-1 ring-border`, plus an `sr-only` span carrying the colour value.

Both additions are corrections rather than embellishments. v5's ringless swatch renders `#ffffff` invisibly on a light table and `#0a0a0a` invisibly in dark, and the visual review covers both modes, so a treatment that disappears in one of them is a defect regardless of what v5 ships. And a bare coloured div has no accessible name at all; `sr-only` is the ADR-0024 IconColumn precedent (icon `aria-hidden`, label in `sr-only`) and is what keeps the axe gate green. `title` was rejected for the name: it is a fine tooltip but is announced inconsistently and is unreachable by keyboard, so it is a weaker *name* even where it is a reasonable hint.

### C1b — `copyable()` ships

`ColorColumn::copyable()`, `copyMessage()`. Clicking the swatch writes the colour value to the clipboard.

This makes ColorColumn the site of Oriel's first clipboard interaction, and it brings a rule-6-shaped hazard with it: `navigator.clipboard` requires a secure context, so on plain `http` the click silently does nothing, and no Pest layer can see that. The gap is recorded with the feature, as rule 6 requires, and the copy affordance is designed to fail visibly rather than silently — an unavailable clipboard reports rather than no-ops.

### L1 — Mirror v5: layout columns are a second rendering mode

> **IMPLEMENTATION STATUS: SHIPPED 2026-07-26.** Summaries and ColorColumn
> shipped 2026-07-25; layout columns followed in the next session, which executed
> L1 and L2 without re-deciding anything. `nodes/table-layout-columns.json` now
> exists with its builder, and the parity row moved from `missing` to `full`.
>
> **Read the 2026-07-26 amendment at the end of this record before trusting the
> "verified Filament v5 behaviour" paragraph below.** Five of its claims about
> layout mode were wrong, three of them materially, and the amendment corrects
> them in place of this text.

A table declaring any layout column enters columns-layout mode. There is no header row. Rows render as content blocks composed from the layout tree. The column manager and column reordering are not initialised, exactly as v5's `initTableColumnManager()` early return dictates.

Two consequences follow and are recorded loudly, because they are surprising and neither is a bug:

1. **Summaries and layout columns are mutually exclusive in one table.** A summary row aligns values under columns; columns-layout mode has no column geometry to align to. Declaring both is refused at construction rather than silently dropping one.
2. ~~**A columns-layout table has no sort affordance.** v5's sort control lives in the `<thead>` that this mode deletes. Sorting remains expressible in the URL and the ADR-0011 whitelist still governs it, but nothing in the UI offers it.~~ **STRUCK by the 2026-07-26 amendment: this is factually wrong about v5, which renders a Sort by / direction select pair outside the `<thead>`. Oriel ships the equivalent.**

The rejected alternative — containers as ordinary columns occupying one slot in a normal headed table — would have preserved the manager, reordering, `fixed()`, anchor precedence, and summaries, at the cost of diverging from v5's rendering mode. Fidelity won. The divergence-cost ledger is inverted from ADR-0032's Tabs decision, and deliberately so: Tabs diverged because v5 *malformed* something (a hidden tab's errors), whereas here v5 is merely opinionated, and an opinion is not a defect.

### L2 — Children are the unit

A container is never itself sortable, searchable, toggleable, or row-link eligible; it has no single attribute for any of those to mean anything, and each is guarded at construction. Lookups flatten to children instead, matching v5's `Component::getColumns()` recursion: the sort and search whitelists, the ADR-0011 D3 row-shape boundary, and ADR-0033 anchor eligibility all see the flattened child list.

The manager pin is **void by construction** under L1 — there is no manager in columns-layout mode to have a unit. It is recorded rather than dropped so that a future session reversing L1 inherits the answer.

Anchor precedence descends. `recordUrl()`'s anchor rides the first eligible **text child** in flattened document order, so ADR-0033's rule keeps its intent: nothing interactive sits inside the row's `<a>`, and the anchor still prefers text because text is what assistive technology can announce and reach. Editable children work unchanged inside a container, since eligibility already excludes them from carrying the anchor. The no-nested-anchor proof extends across container combinations, including nesting.

### D1 — Three fixtures, no existing fixture touched

`nodes/table-summaries.json`, `nodes/color-column.json`, and (once L1 ships) `nodes/table-layout-columns.json`, kept separate because each is a distinct failure surface — a footer region, a cell shape, a container column shape — and the parity suite diffs them independently. The first two shipped; the third waits with L1, since the coverage guard fails a fixture that has no builder.

No existing fixture changes. Summaries are a new table prop, ColorColumn a new `type` discriminator value, containers a new column shape; every one is additive, so all pre-existing fixtures stay byte-identical and are byte-checked. **No breaking change in this ADR.**

## Consequences

A summarized table costs two extra aggregate queries per render, plus one per custom summarizer. That is the price of a footer that cannot disagree with its rows, and it is opt-in per table.

Once L1 lands, Oriel will have two table rendering modes rather than one, and a feature matrix where declaring a layout column switches three other features off. That is v5's design faithfully reproduced, including its awkwardness, and it is the single reason L1 was the piece that slipped: it is not additive to the existing renderer the way the rest of this record is. If it proves the wrong trade in practice, L1's rejected alternative is fully specified above and reversing it is additive.

ColorColumn brings a secure-context dependency into the renderer for the first time, which is a rule-6 class of defect: invisible to both Pest layers, provable only live.

## Amendment, 2026-07-26 — L1/L2 as built

L1 and L2 shipped. Every verdict recorded above held and none was re-decided. What did not hold is part of the **verified Filament v5 behaviour** this record based those verdicts on. Re-reading 5.1.1 before executing turned up five errors, and three of them changed what "mirror v5" means, so they are corrected here rather than quietly worked around.

**1. v5 HAS a sort affordance in columns-layout mode.** L1's second consequence above says it does not. That is wrong. `index.blade.php:955-1046` renders a *"Sort by [column] / [direction]"* select pair inside `fi-ta-content-header`, gated only on `count($sortableColumns)` and entangled straight to `tableSort`, the same state a header click writes. The original reading found the deleted `<thead>` and concluded the affordance died with it; the affordance moved. Oriel ships the equivalent pair, which makes this parity rather than the Oriel-only feature it would have been under the wrong premise. **The sentence "a columns-layout table has no sort affordance" in L1 is struck.**

**2. v5 leaves the `<table>` entirely, not just the `<thead>`.** L1 says "there is no header row. Rows render as content blocks." The stronger truth is that layout mode takes a different branch of `index.blade.php` altogether and emits `<div class="fi-ta-record" role="listitem">` with no `<tr>`, no `<td>`, and no colspan anywhere. Oriel mirrors this: a record list, not a headless table. It follows that there is no cell count to assert in this mode, so rule 3(c)'s computed-geometry assertions target the row's INTERNAL layout (a Split's painted axis, a Stack's resolved gap) instead of any relationship to a header.

**3. The namespace holds five concrete classes, not three.** `Split`, `Stack`, **`Grid`**, **`Panel`**, and **`View`**. Four shipped. `View::make($blade)` renders a host Blade template and is REFUSED rather than deferred: a server-named Blade file has no honest representation on a JSON wire, and inventing one would be an Oriel-only escape hatch with no v5 meaning.

**4. v5's column-manager trigger still renders in this mode.** L1 correctly says `initTableColumnManager()` early-returns, but `hasColumnManager()` never checks the mode, so the button appears and is clickable while the state it drives was never seeded. Oriel refuses `toggleable()` and `reorderableColumns()` at construction and suppresses the chrome outright. This is the accepted divergence class — v5 malforms something — not a fidelity break.

**5. Collapsible layout rows exist and were unrecorded.** `Layout\Component::collapsible()` / `collapsed()` on the shared base, diverted by `pushColumns()` into a single `$collapsibleColumnsLayout` slot. One per table; a second silently overwrites the first. Shipped, with the second refused at construction. v5's `collapse-all-table-rows` / `expand-all-table-rows` Alpine listeners exist but nothing in the framework dispatches them, so no toggle-all ships here either.

### Two additions the execution earned

**A duplicate column key in a layout tree is refused.** A row is a map keyed by column, so two columns sharing a key silently overwrite each other and the loser's formatting vanishes. This is possible in a headed table too, but a header row makes it visible; a layout tree hides it, and the tree's shape encourages scattering one field across containers. Found by making the mistake while composing the demo.

**The select-all checkbox carries a visible label, where v5's is bare.** Left bare it sits immediately before the words "Sort by" and reads as a checkbox labelled "Sort by". axe cannot see this, because the `aria-label` is already correct; it is purely what a sighted reader parses, and it was caught in the rule-3 visual review.

### What L2 looks like as built

Anchor descent works exactly as recorded and its proof grew rather than forked: `recordLinkColumnKey` is handed the FLATTENED tree, so ADR-0033's rule needs no nesting-aware logic at all — depth is flattened away before the key is chosen. One consequence worth naming: an UNKNOWN container's children are deliberately excluded from the flattened list, because including them would hand the anchor to a cell that is never rendered.

The wrapper decision moved out of `OrielTable` into a shared module and component used by both modes. That was not tidying. ADR-0033's guarantee is "eligibility plus a SINGLE wrapper site makes nested anchors unrepresentable", and a second copy of those four branches for layout mode would have demoted a structural guarantee to a convention.

**Parity effect.** `Tables: columns` reaches zero `missing` rows.

## Amendment, 2026-07-26 — the duplicate column key refusal widens to every table

The refusal above shipped scoped to columns-layout mode, on the reasoning that a header row makes the collision visible where a layout tree hides it. That reasoning justified finding the bug in layout mode. It does not justify leaving a headed table exposed to it.

The hazard is identical in both modes: a row is a map keyed by column key, so the second declaration of a key silently replaces the first and the loser's formatting vanishes. What differs is only whether an author who happens to look at the header row might notice two identical headers. "Visible if you happen to look" is not a guarantee, and the guard's own message ("the second declaration would silently replace the first") describes the headed table exactly as well as the layout tree.

Two rendering modes disagreeing about what is legal is its own trap besides. An author who moves a working headed table into layout containers should not discover a new construction error that was always latent, and an author who moves the other way should not lose a guard.

So the check moves out of `guardLayoutColumns()` into its own `guardUniqueColumnKeys()`, called unconditionally from `columns()`, and its message drops "in this layout tree" for "in this table". A pre-1.0 behaviour change with no consumers: the workspace was checked first, and no table in the playground declares a key twice, so nothing migrates. The layout-mode assertion is unchanged and still passes, since it matches on the stable half of the message.

## Amended by ADR-0145 (2026-10-19)

The claim at :36 that v5 names the parameters `$page` and `$all` was false: `summaries()` takes `$pageCondition` and `$allTableCondition`, and `numeric()` takes `$decimalPlaces`. The first column guard at :94 is lifted, since the renderer shares the heading cell with a summary value.

## Amended by the code review round 27 (2026-12-02)

A `Sum` over no numeric values in a `records()` table read 0 where the same rows from a `query()` read nothing: the SQL path selects `sum(col)`, which is NULL over an empty or all null set, and v5 formats that NULL, so the cell is omitted. The in memory twin now answers null for no numbers too, as `Average` already did, and the cell is omitted. No ADR chose the 0, so this is an accidental difference aligned with v5.
