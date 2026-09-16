# The 1.0 gap read

The distance between Oriel today and the bar the maintainer holds for 1.0, one row at a time, with a bin and a size on every one.

Written 2026-09-15 by the twelfth election's bundle 1, against 254 inventory rows at Filament v5.8.1 (monorepo `filamentphp/filament`, `2a8d99a775f837e3ba05b47deb1daa053da1a346`), re-confirmed current stable on a fresh clone rather than inherited, unmoved for a fourth consecutive election.

## Why this exists, and what the bar is

The recorded release posture (`adr/README.md`, *Release posture (2026-07-26)*) says it plainly: Oriel has not released 1.0, and the bar is **feature completeness against Filament v5, not a defensible subset**. Every `missing` and `partial` row in [the inventory](filament-parity.md) is therefore pre-1.0 work, and an elected roadmap is the ORDER that work gets done in rather than the boundary of it. Only the 23 `rejected` rows are outside it, because those are decisions rather than gaps.

So the 1.0 gap is exactly the `missing` plus `partial` rows, and before this page existed **57 of those 62 carried no size anywhere**. Five did, and three of the five were findable only by also reading the pool of filed-but-unbuilt items inside `adr/README.md`. Every election since the fifth has re-derived a slice of this by hand, one bundle at a time, and thrown the derivation away.

_61 gap rows: 32 missing, 29 partial._

This page is a PLAN, which is what separates it from [the short version](parity-summary.md). That page is a VIEW of what is true today and says so; this one carries bins, sizes and a proposed order, none of which belong in a mirror. Both are guarded, and against different things: `tests/ParitySummaryTest.php` checks the summary's COUNTS, and `tests/GapToOneTest.php` checks this page's SET.

**The difference is not pedantry, and this page can name the day it stopped being pedantry.** On 2026-09-14 ADR-0080 moved `Soft-delete action family` and `Soft-delete resource support` to `full` and correctly updated every count line on the summary — while that page's PROSE went on listing both rows as absent, in two separate domain sections, for a day. The counts were right and the list was wrong, and a count guard cannot see that. A page whose whole content is a list has to be guarded on the list, so this one is: every `missing` or `partial` row appears here exactly once, this page names no row that is not one of them, and a row that ships leaves both at once or the suite goes red.

## The three bins, and the bar for each

Every row is binned, and a bin is not a size. The bin says what KIND of answer the row wants.

**BUILD.** A real port or re-shape that should exist before 1.0. The bar: a size, and a citation the size rests on.

**REFUSE-CANDIDATE.** The row reads like a reasoned refusal waiting for an election to take it, and the grounds are stated here rather than decided here. The bar is a stated ground of one of four kinds — an Oriel doctrine already applied elsewhere, an SDUI boundary the capability sits outside, a v5 control that is inert or presentational-only, or a capability Oriel already ships under a different spelling. **These are OFFERED, never taken.** A refuse-candidate is still a `missing` or `partial` row today and is still counted in the 62; it becomes `rejected` only when an election says so. The precedent for the bin is the board's own 23 `rejected` rows, and the precedent for offering rather than deciding is [the rejection re-examination](parity-reexamination.md), which binned 26 rows in 2026-08-18 without moving one.

**DECIDE.** A genuine open question that needs its own checkpoint before anyone can honestly size it. The question is NAMED here and not answered. A DECIDE row may still carry a size where the size is stable across the candidate answers; three of the seven carry `—` because the size IS the answer.

### Partial rows are binned on their RESIDUE

A `partial` row is half built, so the bin applies to what remains, and the members that keep it `partial` are named per row below. Two consequences worth stating:

- A residue can be a refuse-candidate while the row is otherwise whole. `dehydrated()/dehydrateStateUsing()` is the clean case: `dehydrated()` shipped at ADR-0073 and `dehydrateStateUsing()` is refused on the ADR-0005 save-time ownership doctrine, so **the row stays `partial` forever by design** and that is the correct end state rather than a gap.
- A residue can be smaller than the row's own prose implies. Several are, and the corrections are listed below.

## The tiering, and why it is honest rather than uniform

**ANCHOR rows** — anything reading M or larger, plus anything that could lead a bundle at any size — carry a fresh-clone v5 citation, the Oriel seam the work attaches to, and a named falsifier: the single cheapest observation that would prove the size wrong. **36 rows are anchors.**

**TAIL rows** — XS and S that cannot lead a bundle — are triage-sized and flagged. **26 rows are tail.** A triage size is honest where a fake-precise one is not, and the standing method re-derives every size at slate-prep anyway, so a flagged triage size costs an election nothing it was not already going to spend. What it buys is that no row reaches an election with no number at all, which is the state 57 of these 62 were in this morning.

The guard enforces the asymmetry: a BUILD or REFUSE-CANDIDATE anchor may not carry `—`. A DECIDE row may, at either tier, because its size is what its checkpoint decides — three do, and writing a number on any of them would be inventing the verdict.

## What the read found, before the rows

**45 BUILD, 10 REFUSE-CANDIDATE, 7 DECIDE.** (44 / 10 / 6 over 61 rows as of 2026-09-16, when the third-vocabulary row was decided and shipped.) 36 anchors, 26 tail. The size distribution is 9 XS, 17 S, 9 S-M, 14 M, 4 M-L, 6 L, and 3 deliberately unsized.

**The risk the election named did not land.** The twelfth election sized this read at M with real risk of L, and said the risk was "entirely a question of how many of the 57 are ActionGroup-shaped rather than ToggleButtons-shaped". Measured: **26 of the 62 are XS or S**, and only 6 are L. The gap is broader than it is deep, and most of its breadth rides mechanisms Oriel has already built and can point at.

**Ten rows want a refusal rather than a build, and that is the single largest cheap move on this board.** Taking the refusal slate in one election would resolve 10 of 62 rows for almost no code — several of them need only a status cell and a documentation line, because the argument is already written in an ADR. It does not make Oriel more complete; it makes the remaining distance TRUE, which is what a release bar of "feature completeness" needs before it can be met.

**Three rows are already covered and the board does not know it.** `Actions::make()` is `Flex::make([Action::make(...)])` — verified by serializing it rather than by reading, because an Oriel `Action` extends `Component` (`src/Schema/Components/Action.php:28`) and drops into any container. Resource-page widgets are a `protected function content()` override on any of the four generic pages (`src/Page.php:512` declares it abstract and protected). And `Component key() plus assertion/targeting` reads as absent while `src/Testing/SchemaAssertions.php` ships three of v5's six helpers. Each of those three rows has an Oriel cell whose premise is false, which is the pattern this document family has recorded eight times before.

**Seven decisions are load-bearing and unanswered.** They are listed in full below, because a session that starts one of these rows without its checkpoint will invent an answer.

## The seven DECIDE rows, questions named and not answered

1. **Container-level `relationship()`** — does a stateless LAYOUT container get a write capability at all? ADR-0005 refuses save-time shaping to the controller; ADR-0067 granted it to a Repeater because a Repeater owns state, identity and an order column. A Section owns none of those. And if granted, does it cover `BelongsTo`? `CanSaveToRelationship` type-hints `HasOneOrMany` (`:10`), and `BelongsTo` inverts the write order, so "port v5's `relationship()`" is silently two relation families.
2. **Data source (query vs static records)** — does a closure data source take back ORDERING from the table, reversing for one source type the ownership ADR-0038 O1 made breaking on purpose? v5's `records()` injects `$sortColumn`/`$sortDirection` and lets the application decide; that is the exact opposite posture. Two shapes are defensible and incompatible.
3. **Pagination modes** — does a cursor become page state on the URL, or does cursor mode opt out of URL-is-state the way ADR-0025 D4 carved out column visibility? It decides whether a saved view can encode a cursor position at all.
4. **Inline form fields inside the modal** — does an action modal's body become a `Form` node (inheriting the ADR-0048 reactive endpoint and ADR-0074's orphan notice), or does the reactive channel gain a second scope? And who owns the re-evaluation endpoint, given the submit endpoint is the application's?
5. **`extraAttributes()` passthrough** — RAW or BOUNDED, and one answer for all nine v5 surfaces? Raw `class` defeats the theme and retires the pinned-class guarantee; bounded silently drops what a v5 author writes. It fixes the wire shape across ~51 renderer adapters at once and cannot be narrowed afterwards.
6. **View page / page header region** — does `Page` gain a header region (the ADR-0044 shape one level up), or does page chrome stay composition-only forever? A doctrine checkpoint rather than a sizing one, held since ADR-0029, and it closes rows 57 and 61 together.
7. ~~**Global search result actions** — does Oriel adopt a third size vocabulary (a six-case `IconSize`)?~~ **DECIDED AND CLOSED 2026-09-16, and the question was never this row's alone to hold.** This read framed it as "the only thing keeping the row off `full`", which was true of the row and wrong about the decision. Measured: `IconColumn` and `IconEntry` typed `size()` on a bare `?string` with no vocabulary at all, v5 types BOTH of them on `IconSize` (`tables/src/Columns/IconColumn.php:144`, `infolists/src/Components/IconEntry.php:123`, v5.8.2 `7f52d19`), and the prop was INERT on both besides — the renderer drew every icon cell at a hard-coded `size-4`. So a member repairing those four surfaces could not leave the vocabulary undecided, and the 2026-09-16 checkpoint took it rather than deferring it a third time: `Schema\Enums\IconSize` with v5's six cases, carried by the two icon display surfaces and by the global search result action, which reached `full` in the same move. **Six DECIDE rows remain.**

## The clusters

Grouped by the seam the work attaches to rather than by the inventory's domains, because a bundle is elected on a mechanism.

- **Ch1 — Chrome strings and levers, tables.** Column width/tooltip/wrap/disabled-click, `verticalAlignment()`, author `hidden()`/`visible()`, empty-state chrome, column-manager sub-levers, search chrome, group-checkbox chrome, chart chrome. Eight rows, every one S or XS, every one riding `ResolvesChrome::chrome()` or a vocabulary already shipped for another surface.
- **Ch2 — Action and modal chrome.** Trigger chrome, the modal chrome tail, ActionGroup dropdown geometry, plus `ReplicateAction` as the preset pattern's sixth instance. Four rows, S to M.
- **P — Container chrome and the stateless primes, and this is the read’s best clustering find.** Section’s residue, Callout and a general EmptyState are ONE mechanism rather than three rows: all three v5 components are the same trait set over a heading (`HasIcon` + `HasIconColor` + `HasIconSize`, `CanBeContained`, `CanBeCompact`, a footer-actions slot), and Oriel has ZERO of the icon family on any container today. Build the chrome once and Callout and EmptyState are each a node declaration plus a Vue component; build them in any other order and it gets written twice. The standalone Text/Badge residue and the Icon/Image/UnorderedList primes ride beside it as bare props nodes — with one caveat the read corrected against itself: the entry-side `HasImageDisplay` is NOT the seam for a stateless `Image`, because it serializes a record cell, while `StylesDisplayText`/`HasTextIcon`/`CanBeCopied` genuinely are the seam for Text/Badge.
- **G — Table header and query geometry.** ColumnGroup, responsive layout, relationship aggregate columns. The only three rows that change the table's `<thead>` structure or its select.
- **Q — Table query depth.** Record grouping, filter form layout, filter chrome and indicators, reordering's pivot branch, async and live loading. Five rows, S-M to M-L.
- **F — Field depth.** The calendar tuners (rows 41 and 42 are ONE work item, not two), TagsInput, Builder, `createOptionForm`'s residue, ToggleButtons, MorphToSelect, SelectColumn's searchable family. Eight rows riding the options vocabulary, the vendored calendar and the options route.
- **V — The vendored surfaces.** Slider, CodeEditor, RichEditor's extension seam, FileUpload's transport. Four rows, each carrying its own standing-rule-2 question, except Slider — which does not, and that is this read's most consequential single correction.
- **R — Resource and page depth.** Resource scaffolding, RelationManagers' tail, the View page's header region, resource-page widgets, nested resources.
- **X — The large singletons.** Import/export, ModalTableSelect, FusedGroup. Three L rows that share nothing with anything.
- **Refusals.** The ten refuse-candidates, offered as ONE decision rather than ten.

## THE PROPOSED 1.0 SEQUENCE

One sequence with its reasons, rather than three without. It is a proposal to the thirteenth election, not a decision, and every position states what would move it.

**The ordering principle, stated so it can be argued with: a 1.0 that lies about shipped behaviour is worse than a 1.0 missing a feature, and a gap that is honestly sized is worth more than a gap that is small.** So correctness on shipped code comes first, the refusal slate comes second because it makes the remaining distance true at almost no cost, and capability work is ordered after those by demand and by dependency.

### 1. The shipped-code debt cluster (S, three members) — **DONE 2026-09-16**

**Placed in the sequence rather than beside it, at the maintainer's direction (checkpoint D4, 2026-09-15).** The default this session carried was that these three ride as a fixed cluster immediately after it, unranked, on the reasoning that a parity map cannot rank non-parity debt. The maintainer chose REORDER, so they are ranked here on the same footing as the parity clusters, and the argument for position 1 is that all three are the same defect class: **shipped code that reports something untrue to the reader or the author, silently.**

- **The toolbar-state footgun (S-M).** A bulk action posts to a bare endpoint, and `selectedKeys()` gates the explicit selection by the filters in force, so a reader on `?filter[trashed][value]=0` who selects two trashed rows and acts on them gets success reported on nought of nought. Verified live this session: `withTableStateOnUrl()` is `private` and gated on `carriesStateOnRecordUrl()` (`src/Schema/Components/Table.php:1281`), which is a record-url lever, while `carryStateOnUrl()` beside it is public and `@internal`. **Every soft-delete bulk action is an instance**, because the rows such an action operates on are exactly the ones the default filter hides — so this is structural to the feature that shipped two days ago, not incidental to it.
- **`orderedKeys()` transfers the whole matching set (S).** Verified: `pluckRowKeys()` takes no limit (`src/Schema/Components/Table/Concerns/HasRecordKey.php:76-90`), so an ADR-0075 record page pays O(total matching set) in transferred scalars on every render. ADR-0075:67 priced it as bounded by the reader's position; it is bounded by the set. The probe already proved the fix portable on all five drivers.
- **The five-surface icon-size typing (S).** Verified: `size(?string $size)` is a bare nullable string (`src/Schema/Concerns/Display/HasIconDisplay.php:67`) serving four display surfaces, and the renderer's `lookup()` warns to the console and returns `""` for an unmatched value (`../oriel-vue3/src/lib/displayTuners.ts:131-141`). So `->size('2xl')` yields no class and no server-side refusal. **It should be taken with gap row 59**, whose DECIDE question is the same vocabulary question one surface over.

*What would move it:* a maintainer who reads these as latent rather than live. Two of the three are live today and were re-verified by command this session; the third is a performance characteristic rather than a wrong answer.

**DONE 2026-09-16. All three shipped whole, and the position found more of its own defect class than it was elected for.**

- **`orderedKeys()`'s transfer — SHIPPED, and ADR-0075:67's cost claim re-pinned.** `recordNeighbours()` now asks one windowed query (`ROW_NUMBER` + `COUNT(*) OVER ()` + `LAG`/`LEAD`) instead of transferring the matching set. The five-driver evidence was one election old and carried only two of the four constructs, so it was RE-RUN rather than inherited: `LAG`/`LEAD` were EXECUTED on SQLite 3.45.2, PostgreSQL 17.11, MySQL 8.4.11, MariaDB 11.8.9 and SQL Server 16.0.4275.2, each returning position, total, previous and next from one statement, with the same probe's row-value control still erroring on SQL Server so the run could not pass vacuously. `orderedKeys()` is untouched and still public: its contract really is the whole set, so it was never the thing lying. The measurement that pins it counts the rows the database hands back at two set sizes; it was 5 and 30 before and is 1 and 1 now.
- **The toolbar-state footgun — SHIPPED, and the filing described the WRONG HALF of it.** The filing said a bulk action "posts to a bare endpoint"; measured, the client has appended the page's query string to every bulk fire all along, so a bare endpoint was never the live case in a browser. What WAS live is the opposite: the append was a string splice, ADR-0080's own demo workaround put the state on the endpoint server-side, and the two stacked into a second `?` in the middle of a value. With one state parameter — which is every soft-delete case, since the trashed filter is one parameter — the reader's filter arrived corrupted, fell out of the dialect's whitelist, fell back to the default reading and resolved nought. So the outcome the filing predicted was real and its mechanism was not. Fixed by replacing both splices with the URL merge this repo already had, retiring the demo workaround, and retiring the docs advice that produced it.
- **The five-surface icon-size typing — SHIPPED, and it pre-empted DECIDE row 7 rather than shipping neutral.** The map counted "four display surfaces" behind one untyped setter; measured, it is TWO setters behind four surfaces, and v5 answers the two halves differently — `IconSize` for the icons, a CSS length for the images. The icon half was worse than filed: not "no class for an unmatched value" but no class for ANY value, because the renderer drew every icon cell at a hard-coded `size-4` and read the prop nowhere. So the vocabulary could not be deferred, and the 2026-09-16 checkpoint decided it. See the DECIDE list above.
- **A THIRD defect, in the same territory and found only by writing the test the cluster demanded.** All three of ADR-0080's bulk twins declare `put`/`delete` and the demo registered all three routes as POST, so every one of them had been dead since the day it shipped. It did not 405: the PUT fell through to the resource's own `PUT /oriel-projects/{record}` with `{record}` bound to the literal string `bulk-restore`. Nothing saw it because the Feature tests post with the verb the ROUTE declares and the browser suite never clicked these three at all. Pinned now by a guard that resolves every toolbar action's declared method and url through the router.

**And two defects in THIS PAGE, which are the same class turned on the instrument.** Its generator truncated its own cells at a ~290-character budget: 56 row cells and seventeen bullets end mid-sentence in an ellipsis, so a column titled "What the size rests on" carries cells that rest on nothing visible. That is why the 25-correction fold this page told a later session to read here could only be partly recovered — the corrections were inside the cells that were cut. Worse, one truncation split a multi-byte character, leaving the committed file INVALID UTF-8 at line 269, which every guard read past because they all use byte-oriented string functions. Both are repaired and both are now guarded in `tests/GapToOneTest.php`: validity outright, and the truncation count as a ceiling rather than a ban, because the lost text was never committed anywhere and cannot be recovered.

### 2. The refusal slate (XS–S, ten rows, ONE decision)

Ten rows want a reasoned refusal, and several need no code at all — `Automatic success/failure notification`, `dehydrated()/dehydrateStateUsing()`, `MarkdownEditor`'s residue and `Select searchable/async`'s residue are status cells and a documentation line, because the argument is already written in ADR-0080, ADR-0073, ADR-0056 and ADR-0061 respectively. `Actions::make()` and `Resource-page widgets` need a documentation recipe for a capability that already ships under a different spelling.

It goes at position 2 because it is the cheapest possible improvement to the map itself: it converts up to ten rows from "backlog" to "decided", and the bar for 1.0 is completeness against what remains a gap. **It cannot go at position 1** because it is a decision the maintainer makes in an election rather than work a session does, and because none of it is a live defect.

*What would move it:* a maintainer who prefers to see the refusals argued one bundle at a time as they come up. The cost of that is that the gap count stays overstated for as long as it takes.

### 3. The chrome sweeps, Ch1 + Ch2 (S, twelve rows)

Twelve rows, none larger than M, every one riding a mechanism Oriel has already built: `ResolvesChrome::chrome()` and the `ReorderTrigger` value object for chrome strings, `HasTableColumnHeading` for width and header wrap, `FlexVocabulary::normalizeVerticalAlignment()` for the vertical axis, `CanBeCollapsed` for the chart, the `DeleteAction` preset shape for `ReplicateAction`. **One thing the sweep must carry, and it is smaller than the read first claimed.** The read reported that the width/wrapHeader vocabulary ships in PHP while the table’s own renderer never uses it, and offered that as a correction; the verify pass refuted it as a correction, because the row already says `Absent on a TABLE column` and already reads `missing`, so it corrects a reading rather than a statement. The refutation found the real error in the same sentence instead: the row calls a table column the **fourth** consumer of the shipped shape, and `HasTableColumnHeading` has exactly TWO consumers today (`src/Schema/Components/Repeater/TableColumn.php:51` and `src/Schema/Entries/RepeatableEntry/TableColumn.php:24`), so it would be the third.

*What would move it:* consumer demand. the consumer asks for none of this directly, so an election optimising for the live consumer would push it behind position 4.

### 4. The consumer's remaining asks (M, four rows)

The consumer audit's open near-misses, placed together because they are the only rows on this board with a measured live consumer:

- **Relationship aggregate columns** — five in live use in one the consumer table. **The audit's own falsifier is discharged NEGATIVE this session**: it said the size holds "if the aggregate rides the existing column serialization" and becomes L "if it has to compose with the ADR-0034 summary footer's single combined select". Measured, the summary aggregates over a SUBQUERY (`fromSub($query->toBase(), 'oriel_summary')`, `src/Schema/Components/Table/Concerns/HasSummaries.php:142-146`), so a `withCount()` on the main query is visible to it for free. M, and the L branch is closed.
- **Responsive table layout** — `priority()` collapse in the consumer's own `ListTable`. Down from the ninth election's L to M-L, and it splits three ways: `contentGrid()` is S as an additive prop on the shipped `columnsLayout` flag (`Table.php:252`), `visibleFrom()`/`hiddenFrom()` is the genuine design question, and `stackedOnMobile()` is the whole new rendering mode. **The design question, found by hand:** v5 hides responsively by CSS class (`{breakpoint}:fi-hidden`, `tables/resources/views/index.blade.php:1794`) while Oriel hides by filtering a LIST (`visibleColumns`, `OrielTable.vue:335`), and `OrielTable.vue:743` derives the empty-state colspan from `visibleColumns.length`. Two hiding mechanisms in one table is the thing to decide before building.
- **Slider** — and this is where the read’s own loudest claim was REFUTED by its verify pass, which is worth recording in full because the refutation is the more useful finding. The read said the row’s conclusion (that a faithful port is a standing-rule-2 dependency decision) was false, because reka-ui is already a direct dependency and ships a Slider primitive. **The row is right and the read was wrong, and the whole disagreement is the word `faithful`.** reka’s primitive is complete AS A SLIDER and not as v5’s: v5’s `slider.js` passes 13 noUiSlider option clusters straight through and reka covers five or six, with `behaviour`, per-segment `connect`, `format`/`decimalPlaces`, `limit`, `padding`, non-linear range points, `tooltips` and the entire six-option `pips` system absent (the negative was confirmed against a `minStepsBetweenThumbs` positive control in the same directory). Rule 2 here is a VENDORING policy rather than a no-new-package rule — ADR-0027 vendors reka’s TagsInput *under* it — and reka’s Slider is not vendored at all: `oriel-vue3/src/components/ui/` holds 26 directories and no `slider`. **What survives is an annotation rather than a correction: a NON-faithful base slider is cheap, and that is a divergence to elect rather than a cost to avoid.** M on the divergence; L stands on a faithful port. **The consumer is live, and that half was confirmed by hand against a search failure**: the read reported zero demand after grepping `type="range"`/`noUiSlider`/`vue-slider`, and `ConsumerSlider.vue` is registered and dispatched at `the-consumer/resources/js/lib/components/ScoringCriteria/ScoringCriterion.vue:11-17`. The probe failed on its selector, not on its premise.
- **Server-side column persistence** — demand for the other side of a decided ADR-0025 divergence, so a decision to revisit rather than a gap.

*What would move it:* this is where an election optimising for the live consumer would start, ahead of position 3.

### 5. Container chrome, cluster P (M, five rows, and it leads on demand rather than on size)

Section’s chrome, then Callout, then a general EmptyState, then the two prime rows. **Callout leads, and it is the only row in this cluster with strong measured consumer demand**: `class="alert-*"` occurs 42 times in the consumer, mapping one-to-one onto v5’s `status()`/`danger()`/`info()`/`success()`/`warning()`. It also exercises every member of the shared chrome, so leading with it proves the mechanism the other two rows then reuse. The ship order is not optional — chrome first, then the two components that consume it, or it gets written twice. Section’s own falsifier is worth carrying: ADR-0028 L5 ties the collapse trigger’s accessible name to the heading, so if adding an icon to that header forces the trigger’s naming to be restructured, the icon family alone is its own sitting and the row is L.

### 6. Field depth, cluster F (M, eight rows)

The calendar tuners lead, and **rows 41 and 42 are ONE work item rather than two** — both fields share `HasDateTuners` and both renderers mount the same vendored calendar, so sizing them separately double-counts. ToggleButtons leads the options half because MorphToSelect depends on it. `createOptionForm`'s residue is one live affordance plus a refuse-candidate.

### 7. Table query depth, cluster Q (M–M-L, five rows)

Record grouping is the largest (per-group summaries plus an across-all-pages selection mode the envelope has no third state for). Filter chrome needs a new indicator channel. Async and live loading is much cheaper than its row implies — both mechanisms ship and are node-agnostic — but its row names Oriel's method wrong (`pollingInterval()`, not `poll()`, and on a shared `CanPoll` trait rather than a widget node).

### 8. The page header region decision, cluster R (M, and it is a doctrine checkpoint)

Rows 57 and 61 are one question, and the answer reverses a position held since ADR-0029. It sits here rather than earlier because it is a decision with a bundle attached. **The read claimed the deferral rested on a false v5 premise and the verify pass refuted that squarely**: v5’s base `ViewRecord` really does carry no header actions (`InteractsWithHeaderActions::getHeaderActions()` returns `getActions()`, which returns `[]`, and `ViewRecord` never overrides it), and the deferral was never grounded there in any case — ADR-0036 E4 grounds it in Oriel’s own doctrine and pre-empts exactly that reading with the words *rather than by omission*, with the v5 fact trailing as a corroborating aside. So this is a doctrine checkpoint on Oriel’s side alone, and there is nothing to re-read in Filament first.

### 9. The large singletons, cluster X, and nested resources (L each)

Import/export (the demand SPLITS — high for execution across ten the consumer files, zero for the mapper), ModalTableSelect (993 lines in v5 and `extends Field`, not a Select wearing a modal), FusedGroup (458 lines; ADR-0081 shipped its PREREQUISITE, not the feature), CodeEditor (a third standing-rule-2 exception; the cited phiki saving does not exist, because phiki is a server-side highlighter and an editor must re-highlight between keystrokes), RichEditor's extension seam, and nested resources (which needs an ADR before it starts).

*What would move it:* nothing cheap. These are the rows where 1.0 actually costs something, and an election that wants them done should start one early rather than stack them at the end.


## The rows

The feature cell is verbatim from [the inventory](filament-parity.md), which is what makes the drift guard able to check set identity at all. A `—` size is a TAIL row the read declined to fake a number for, or a DECIDE row whose size IS the answer.

### Schema / layout

| Row | Bin | Size | Tier | What the size rests on |
| --- | --- | --- | --- | --- |
| Section (bordered group with heading/description) | BUILD | M | ANCHOR | M, not S: the three flags (compact/secondary/divided) and contained() are pure renderer classes on oriel-vue3/src/components/OrielSection.vue, but the icon family has no container-side precedent anywhere in Oriel (grep 'function icon(' across oriel/src returns only per-node one-offs and D… |
| Wizard | REFUSE-CANDIDATE | XS | TAIL | XS for what actually gets built: hiddenHeader is one propUnless in oriel/src/Schema/Components/Wizard.php and one v-if in OrielWizard.vue. No new shape — Tabs already carries presentation booleans (oriel/src/Schema/Components/Tabs.php:109 contained()). |
| Text / Badge display components | BUILD | S | TAIL | S because every member but two is ALREADY WRITTEN in Oriel and just not mixed into the stateless node: badge/color/weight/size at StylesDisplayText.php:40,52,63,83; icon/iconPosition/iconColor at HasTextIcon.php:41,49,68; copyable/copyMessage at CanBeCopied.php:44,54. The PHP half is thre… |
| Component key() plus assertion/targeting | BUILD | XS | TAIL | XS: one fallback in `nameOf()` (or a sibling `schemaComponentByKey`) in one already-existing file. No protocol change (key is already on the wire at Component.php:742), no renderer change, and the traversal that has to find it (`schemaSubtrees()`, SchemaAssertions.php:230, walks children… |
| Callout | BUILD | M | ANCHOR | M and NOT the 'composition over shipped parts' the row claims — because the parts it needs are the same ones ROW 1 is missing. The icon family has no container-side implementation in Oriel (verified: `function iconColor(` hits only Display/HasTextIcon.php:68, GlobalSearchResultAction.ph… |
| Icon / Image / UnorderedList primes | BUILD | S-M | ANCHOR | S-M. Each prime is individually S — a ~45-line PHP node (Text.php:10-45 is the exact template), a small Vue component, one registry line — and UnorderedList is XS (children + a size class + the <ul><li> wrap; Oriel already has `Stack.php` at 320 bytes as precedent for a children-only… |
| EmptyState prime (generic) | BUILD | S | TAIL | S CONDITIONAL ON ROW 1 SHIPPING FIRST. v5's EmptyState is literally the section-chrome trait set (icon family + contained + compact + footer) applied to a centred heading — it shares five of six traits with Section and adds nothing of its own beyond the constructor. After row 1 it is a… |
| FusedGroup | BUILD | L | ANCHOR | L, and I re-derived it rather than inheriting it. ADR-0081 bought exactly ONE of the four pieces: a single named wrapper to swap, the analogue of FusedGroup.php:199. The other three do not exist in any form — a PHP builder, a Vue group renderer with the gap(false) divide-and-round compo… |
| Container-level relationship() | DECIDE | — | ANCHOR | Deliberately unsized — the bin is DECIDE and sizing it would answer the question. What IS measured: the nearest existing machinery is CanSaveToRelationship.php, 1 consumer, HasOneOrMany-scoped, and its docblock (:16-37) states the whole re-shape rationale (core validates and diffs, the… |

**Residues.** The members that keep each `partial` row partial.

- **Section (bordered group with heading/description)** — icon()/iconColor()/iconSize(); compact(); secondary(); divided(); contained(); afterHeader(); headerActions()/footerActions(). All eight re-verified absent from Oriel at v5.8.1.
- **Wizard** — submitAction() and cancelAction() — offered for refusal below. hiddenHeader() is the ONE member that stays a genuine XS BUILD regardless of that verdict: a boolean prop plus a v-if on the step strip in oriel-vue3/src/components/OrielWizard.vue. If the two are refused and hiddenHeader ships, this row goes full; if the two are refused and hiddenHeader does not, it stays partial forever by design.
- **Text / Badge display components** — The row names no residue at all. Measured, it is: copyable()/copyMessage(), fontFamily(), icon()/iconPosition()/iconColor(), tooltip(), weight(), size() — none on Oriel's Text node — plus the shape divergence that v5 makes badge a MODIFIER on Text while Oriel makes it a separate node type.
- **Component key() plus assertion/targeting** — One thing, and the row names none of it: the shipped assertions address by the `name` PROP, so a keyed-but-nameless component — a Section, a Text, a Grid, i.e. exactly this row's subject — is unreachable.

**Refuse-candidate grounds**, offered and not taken.

- **Wizard** — v5's `submitAction(string/Htmlable/null $action)` (Wizard.php:250) and `cancelAction(string/Htmlable/null $action)` (:243) take PRE-RENDERED BLADE HTML, not an Action object. That is precisely the substrate this row ALREADY refuses by name: ADR-0041 records that Oriel's wizard footer customiser 'reads only label and color and refuses url()/action()'. Accepting an HTML blob from the author would b…

### Tables: columns

| Row | Bin | Size | Tier | What the size rests on |
| --- | --- | --- | --- | --- |
| CheckboxColumn (editable boolean) | REFUSE-CANDIDATE | S | TAIL | S if built, triage-sized: one new final class copying src/Schema/Columns/ToggleColumn.php:23-57 minus `HasToggleAppearance`, one new `type` discriminator, one branch in the renderer's type switch at oriel-vue3/src/components/table/OrielTableEditableCell.vue:399 and one template branch bes… |
| SelectColumn (editable select) | BUILD | M-L | ANCHOR | M-L for the whole residue, which is two M members plus three S members and therefore more than one session. The row's per-member sizing survives re-measurement. THE SEARCHABLE FAMILY is M because it is one combobox-in-a-cell surface, not six levers: Oriel's form Select already ships `sear… |
| hidden() / visible() on a column (author condition) | BUILD | S-M | ANCHOR | S-M, and the M half is the SECOND consumer, not the setter. The setter is trivial: v5's whole shape is a two-property trait — `protected bool/Closure $isHidden = false; protected bool/Closure $isVisible = true;` with `isHidden()` returning `evaluate($isHidden) // ! evaluate($isVisible)`… |
| Data source (query vs static records) | DECIDE | — | ANCHOR | Deliberately unsized, because the size is a function of the unanswered question and would be invented otherwise. What IS measured: v5's `records(?Closure $dataSource)` is one setter at tables/src/Table/Concerns/HasRecords.php:40 with `resolveSelectedRecordsUsing()` beside it at :47, and t… |
| verticalAlignment() on a column | BUILD | S | TAIL | S, triage-sized, and it is the cheapest row in the cluster because every decision is already made. `FlexVocabulary::normalizeVerticalAlignment()` exists at src/Schema/Support/FlexVocabulary.php:69 over `VERTICAL_ALIGNMENTS = ['start','center','end']` at :27 — v5's exact vocabulary. The… |
| ColumnGroup | BUILD | M | ANCHOR | M, and it is the only row in the cluster that adds a `<thead>` ROW rather than an attribute. v5's class is small — `ColumnGroup extends Component` with label + columns + `HasAlignment` + `CanWrapHeader` + `CanBeHiddenResponsively` + `HasExtraHeaderAttributes` (tables/src/Columns/ColumnG… |
| Relationship aggregate columns | BUILD | M | ANCHOR | M, and the cost is NOT where the row implies. v5's aggregates are six fluent setters on a shared support concern (`counts()` at support/src/Concerns/CanAggregateRelatedModels.php:62, `avg()` at :51, and min/max/sum/exists beside them) applied to the table query as PLAIN ELOQUENT — `with… |
| Column width / headerTooltip / wrapHeader / disabledClick | BUILD | S | TAIL | S, triage-sized, because three of the four members have their semantics already fixed in shipped Oriel code and the fourth is a one-clause change. `width()` and `wrapHeader()` are settled at src/Schema/Concerns/HasTableColumnHeading.php:67 and :78 — same key names, same 'verbatim CSS wi… |
| Responsive table layout | BUILD | M-L | ANCHOR | M-L, DOWN from the ninth election's held L, and every step is measured. The row is three members and they are not one size. (1) `visibleFrom()`/`hiddenFrom()` is XS and rides M1 for free: in v5 it is two nullable string props on tables/src/Columns/Concerns/CanBeHiddenResponsively.php:9-35… |
| Table empty-state chrome | BUILD | S | TAIL | S, triage-sized. `emptyStateIcon()` is XS — one prop through the chrome path the concern's own docblock already describes ('this concern owns only the authored values; the serializer resolves and emits them', src/Schema/Components/Table/Concerns/HasEmptyState.php:9-14) plus an icon the… |
| Column manager sub-levers | BUILD | S | TAIL | S, triage-sized, and it drops from whatever it looked like before because one member now has a shipped object to copy rather than a shape to design. All six verified in one v5 file: tables/src/Table/Concerns/HasColumnManager.php — `deferColumnManager()` :48, `persistColumnsInSession()`… |

**Residues.** The members that keep each `partial` row partial.

- **CheckboxColumn (editable boolean)** — The checkbox PRESENTATION only. The editable-boolean capability, instant commit, validation (`rules(['boolean'])`), disabled state and the policy posture are all already covered by ToggleColumn.
- **SelectColumn (editable select)** — searchableOptions()/getOptionsSearchResultsUsing()/optionsSearchDebounce()/searchOptionLabels()/searchOptionValues()/forceOptionsSearchCaseInsensitive()/optionsLimit(); optionsRelationship()/preloadOptions()/getOptionLabelFromRecordUsing(); disableOptionWhen(); rememberOptions(); native()/position()/wrapOptionLabels() and five message strings. All five groups confirmed ABSENT in Oriel: a single grep for `searchableO…
- **Data source (query vs static records)** — The row is `partial` because `records(array)` covers the static half only. The residue is the ENTIRE closure contract: the six injected arguments, the paginator return, and `resolveSelectedRecordsUsing()`. The row's own note that the sort/summarize/select-all rows describe CONSEQUENCES of this gap without ever correcting this row's rating is accurate and still uncorrected.
- **Table empty-state chrome** — Three members: `emptyStateIcon()`, `emptyStateActions()`, `emptyState(view)`. The first two are BUILD. THE THIRD IS A REFUSE-CANDIDATE ON DOCTRINE ALREADY TAKEN, which the row does not notice: v5's signature is `emptyState(View / Htmlable / Closure / null)` (HasEmptyState.php:39), a Blade view override — and ADR-0077 D1 closed the View trio PERMANENTLY, maintainer verbatim 'Close it, and invest in the component ha…

**Refuse-candidate grounds**, offered and not taken.

- **CheckboxColumn (editable boolean)** — The CAPABILITY is shipped; only the drawn control differs, and v5's own source proves it rather than the row asserting it. `CheckboxColumn extends Column implements Editable, HasEmbeddedView` with `use CanBeValidated; use CanUpdateState;` and a `setUp()` that calls `disabledClick()` then `rules(['boolean'])` (/tmp/filament-v581/packages/tables/src/Columns/CheckboxColumn.php:14-31). `ToggleColumn`…

### Tables: query (filters, sort, search, pagination)

| Row | Bin | Size | Tier | What the size rests on |
| --- | --- | --- | --- | --- |
| Record grouping (groups / defaultGroup) | BUILD | M-L | ANCHOR | M-L because the residue is two distinct mechanisms, not one. (a) Per-group summaries: v5 computes one scoped aggregate per group per page (packages/tables/resources/views/index.blade.php:1127-1141) and needs a mid-body row construct; Oriel's summaries are a two-row footer over one filtere… |
| Filter form layout (columns/schema/placement) | BUILD | M | ANCHOR | M, and the M is the compound-state half alone. The seam exists and is proven: ParsesFilterState (/Users/tharindu/Code/oriel/src/Schema/Contracts/ParsesFilterState.php:24) is already walked over every schema descendant by BaseFilter::structuredSchemaFields() (/Users/tharindu/Code/oriel/src… |
| Record reordering (drag rows to persist an order) | BUILD | S-M | ANCHOR | S-M, cheaper than the cell's 'second write path' framing. Oriel already owns the whole surrounding shape: validateReorder() at /Users/tharindu/Code/oriel/src/Schema/Components/Table/Concerns/CanReorderRecords.php:226 and applyReorder() at :324. In v5 the pivot branch is 19 lines (/tmp/fil… |
| Pagination modes and extreme links | DECIDE | S-M | TAIL | Two members with two different costs, which is why this is DECIDE rather than BUILD. Simple is S: v5's own implementation is a one-line branch to simplePaginate() (/tmp/filament-v581/packages/tables/src/Concerns/CanPaginateRecords.php:35-40) and Oriel already describes the whole bar in on… |
| Async and live table loading | BUILD | S-M | ANCHOR | S-M, and MUCH cheaper than the cell implies — both mechanisms are already shipped and node-agnostic. poll(): CanPoll is a shared trait, not a widget member (/Users/tharindu/Code/oriel/src/Schema/Concerns/CanPoll.php:56 setter, :101 pollProps), and the renderer side is a generic composab… |
| Search chrome and persistence | BUILD | S | TAIL | S, and it splits three ways with only the first two being build. (a) searchPlaceholder() and defaultSortOptionLabel() are chrome strings over ResolvesChrome::chrome() (/Users/tharindu/Code/oriel/src/Schema/Concerns/ResolvesChrome.php:44) — the exact pattern reorderRecordsTriggerAction()… |
| Filter chrome and indicators | BUILD | M | ANCHOR | M because the row is two mechanisms and the second needs a new wire channel. (a) The trigger/apply/remove-all/reset-position/hidden-indicators family is S: all chrome, riding the ReorderTrigger + ResolvesChrome precedent (/Users/tharindu/Code/oriel/src/Schema/Components/Table/Concerns/Can… |
| Filter query seams | REFUSE-CANDIDATE | S | TAIL | S if built anyway: baseQuery() is one more closure slot beside the filter's existing apply path (/Users/tharindu/Code/oriel/src/Schema/Components/Table/Concerns/HasFilters.php:260-271), called before the flat application loop. Triage-sized, because the recommendation is not to build it. |
| Custom constraint authoring | REFUSE-CANDIDATE | S | TAIL | S, and the S is the carve-out rather than the refused half. constraintPickerColumns() takes v5's array<string,?int>/int bounded-grid shape (/tmp/filament-v581/packages/tables/src/Filters/QueryBuilder.php:287-295) and constraintPickerWidth() the Width vocabulary (:324) — both vocabularie… |

**Residues.** The members that keep each `partial` row partial.

- **Record grouping (groups / defaultGroup)** — per-group summary rows; across-all-pages group selection; groupsOnly(); Group::date()
- **Filter form layout (columns/schema/placement)** — filtersFormSchema(fn) — reordering the whole filter form; and the compound-field filter-state defect (Repeater, Builder, KeyValue)
- **Record reordering (drag rows to persist an order)** — the BelongsToMany pivot write branch
- **Pagination modes and extreme links** — paginationMode(Simple/Cursor)

**Refuse-candidate grounds**, offered and not taken.

- **Filter query seams** — The same argument ADR-0080 D2 already accepted for this row's other half, plus the ADR-0045 escape-hatch rule. (1) v5's baseQuery() exists for a MECHANICAL reason that does not exist here: it needs an outer-builder slot because it applies filters inside a nested where() group (HasFilters.php:188), where a global-scope removal would land on the sub-builder; Oriel applies filters flat, so the outer…
- **Custom constraint authoring** — ADR-0054 D2's trust posture, restated: the boundary validates every submitted constraint and operator against the AUTHORED set and refuses the whole tree otherwise, so an author-supplied operator carrying its own query() closure is precisely what that posture excludes — and a closure cannot cross the SDUI boundary in any case. Oriel's operators() is a name RESTRICTION over the closed built-in v…

### Tables: actions and selection

| Row | Bin | Size | Tier | What the size rests on |
| --- | --- | --- | --- | --- |
| Bulk selection and processing limits | BUILD | S-M | ANCHOR | S-M, and the read’s own S was REFUTED by its verify pass. The read measured `selectGroupsOnly()` on v5’s ARRAY-DATA branch (`tables/src/Concerns/HasBulkActions.php:140-171`, guarded by `if (! hasQuery())`) and called it view chrome. The DEFAULT Eloquent branch is `:173-206`: it scopes the filtered query by the group and plucks every matching key ACROSS EVERY PAGE. And once the flag hides the per-row checkboxes and the select-all link (`index.blade.php:819`), the group checkbox is the only selection control left. Oriel’s group checkbox is PAGE SCOPED and its own source says so (`../oriel-vue3/src/components/OrielTable.vue:868-872`), so shipping the flag on it would silently narrow v5. The board’s coupling to the across-all-pages group selection ADR-0058 filed at S/M is correct. |

**Residues.** The members that keep each `partial` row partial.

- **Bulk selection and processing limits** — selectGroupsOnly() and fetchSelectedRecords(false)

### Actions and modals

| Row | Bin | Size | Tier | What the size rests on |
| --- | --- | --- | --- | --- |
| Inline form fields inside the modal | DECIDE | — | ANCHOR | Unsized on purpose — the two candidate shapes have different costs and the choice changes the protocol. Shape A (wrap the modal body in a Form node) is M and reuses everything at oriel/src/Schema/Components/Form.php:322 plus the existing page-level twin. Shape B (teach the reactive endp… |
| Automatic success/failure notification | REFUSE-CANDIDATE | XS | TAIL | XS because there is nothing to build: the class exists, the status enum exists (oriel/src/Actions/BulkProcessingStatus.php), and the recipe is documented at oriel/docs/06-actions.md. The only work a BUILD verdict would create is core-invoking the notification, which is the thing being ref… |
| ReplicateAction | BUILD | S | ANCHOR | S because the preset pattern is shipped and this is its sixth instance. `DeleteAction` (oriel/src/Schema/Components/DeleteAction.php:35-45) shows the whole shape: override `instantiate()`, set label/key/method/color/requiresConfirmation/per-record predicate, and leave the endpoint to the… |
| ImportAction / ExportAction | BUILD | L | ANCHOR | L, and the cell's own 2026-09-15 re-derivation is CORRECT and re-verified this session at v5.8.1. Three costs, none of which Oriel has scaffolding for. (a) Queue convention: a search of oriel/src for `ShouldQueue`, `Queueable` and `Bus::batch` returns NOTHING (positive control: the same t… |
| Action trigger chrome | BUILD | S-M | ANCHOR | S-M. Four of six members are one prop each with a shipped renderer home: `badge()`/`badgeColor()` reuse the existing `Badge` node (oriel/src/Schema/Components/Badge.php) and the badge vocabulary ADR-0078 already ported onto a result action; `outlined()` is a variant beside the existing `b… |
| Modal chrome tail | BUILD | M | ANCHOR | M: eleven members, core + renderer + a measured visual pass, against a VENDORED dialog/sheet primitive Oriel does not own. The core side is cheap — `CanOpenModal` already holds a `$modal` map and eight setters (oriel/src/Schema/Concerns/CanOpenModal.php:47-166), and `registerModalAction… |
| ActionGroup dropdown chrome | BUILD | S-M | TAIL | S-M, triage-sized, riding rows 35/36. `tooltip()` and `buttonGroup()` are ordinary props; the four geometry levers land on the vendored dropdown in OrielActionGroup.vue, and the row names its own precedent correctly — ADR-0063 SHED two picker geometry levers after a visual pass found th… |
| Actions::make() schema node | REFUSE-CANDIDATE | XS | TAIL | XS: a documentation recipe naming `Flex::make([Action::make(...)])` as the `Actions::make([...])` equivalent, and at most a decision about the two v5-only chrome members (`sticky`, `fullWidth`). Nothing to build, because the capability is shipped under another name. |

**Residues.** The members that keep each `partial` row partial.

- **Inline form fields inside the modal** — Live/reactive state inside the modal body. The modal submits as a fresh POST and its schema children are NOT a Form node, so ADR-0048's reactive round trip cannot reach them: Page::applyReactive distributes the endpoint only to `$descendant instanceof Form` (oriel/src/Page.php:225-231). Positive control on the renderer: `OrielModal.vue` contains ZERO occurrences of `reactive`; `OrielForm.vue` contains 15. So $set/af…
- **Automatic success/failure notification** — Exactly one member: Oriel never INVOKES the notification. The arithmetic and the message both shipped (ADR-0080 D3) — `BulkProcessingReport::status()` at oriel/src/Actions/BulkProcessingReport.php:126 derives Success/Partial/Failure the way v5's getStatus() does, and `notify()` at :143 sends the matching notification with both counts. The application's route calls it. That is the whole difference from `full`.

**Refuse-candidate grounds**, offered and not taken.

- **Automatic success/failure notification** — The action pipeline is the application's route, not Oriel's — the standing rejection's reason, re-affirmed unchanged at ADR-0080 D3. Oriel supplies the arithmetic and the message; only the moment of sending is the route's. AND THIS ROW STAYS `partial` FOREVER BY DESIGN: the only member that could move it to `full` is the one the refusal exists to prevent. If the election accepts that, the hones…
- **Actions::make() schema node** — The capability is already composable (`Flex` + `Action`), the framework's own generated ViewRecord uses that composition, and a dedicated `Actions` node would be a SECOND WAY TO SAY ONE THING — the exact ground ADR-0078 used to refuse `iconAlias` ("adding one would be a second way to say one thing"). If the election wants the residue closed, the honest scope is not a node: it is `sticky()`/`ful…

### Forms: fields

| Row | Bin | Size | Tier | What the size rests on |
| --- | --- | --- | --- | --- |
| Select searchable/async | REFUSE-CANDIDATE | XS | TAIL | No code changes at all if the refusals are taken — only the status cell and a docs line. The refusal argument is already written (oriel/docs/adr/0061-*.md completion D1); the measurement backing it is /tmp/filament-v581/packages/forms/src/Components/Concerns/CanBeSearchable.php:107-116… |
| Select createOptionForm() | BUILD | M | ANCHOR | The row's own 2026-08-13 correction is CONFIRMED against the current code: keepOpen is snapshotted as a plain boolean at provide time — `provide(orielModalKey, { keepOpen: keepOpen.value, ... })` — so it cannot make one submit close while another stays open. It is ALSO already bound t… |
| DatePicker | BUILD | M | ANCHOR | M because it is core + renderer + playground/axe across TWO field components, but it is the SMALL end of M: five of the six are prop-forwards the vendored calendar already accepts. reka's CalendarRoot declares weekStartsOn, locale, isDateDisabled, defaultPlaceholder, minValue and maxValue… |
| DateTimePicker/TimePicker | BUILD | M | ANCHOR | SAME work item as row 41, not a second one. Both fields use the same HasDateTuners trait (oriel/src/Schema/Components/Fields/Concerns/HasDateTuners.php:24) and both renderers mount the same vendored Calendar. Sizing this separately double-counts: the marginal cost over row 41 is the secon… |
| FileUpload | BUILD | M-L | ANCHOR | M-L, and the L pressure is one member. v5's imageEditor rides cropperjs plus three FilePond plugins (packages/forms/resources/js/components/file-upload.js:2,6,7,11); Oriel hand-rolled OrielFileUpload.vue (19.1K) with NO FilePond, so there is nothing to enable — it is a fifth vendor deci… |
| RichEditor | BUILD | L | ANCHOR | L on the residue's own largest member, which ADR-0057 sized from v5's code rather than from the row's prose. Independent check: v5's RichEditor exposes plugins() (RichEditor.php:673) and tools() (:689) as an extension SEAM, and the custom-blocks/merge-tags/mentions trio all hang off it … |
| MarkdownEditor | REFUSE-CANDIDATE | XS | TAIL | No code. Status cell plus a one-line docs note. The three grounds are already written in ADR-0056 and the architecture facts behind them (no wire rules, app-owned write) are load-bearing elsewhere. |
| Builder | BUILD | S-M | ANCHOR | S-M and the M pressure is one member. blockLabels()/blockNumbers() are two booleans beside the three chrome flags already shipped from HasItemChrome (oriel/src/Schema/Components/Fields/Builder.php:181 blockHeaders, :187 truncateBlockLabel) — XS each. addBetweenAction is the real work: i… |
| TagsInput | BUILD | S | TAIL | S, triage-sized but cited. Oriel's TagsInput carries exactly three authoring methods today (oriel/src/Schema/Components/Fields/TagsInput.php:33 default, :55 suggestions, :68 showSuggestionsWhenEmpty), and all four residue members are pure presentation or pure client input handling over an… |
| dehydrated()/dehydrateStateUsing() | REFUSE-CANDIDATE | XS | TAIL | No code. Status cell only. Positive control for the negative claim: `grep -rn 'function dehydrated' oriel/src` hits CanBeValidated.php:176; `grep -rn 'function dehydrateStateUsing' oriel/src` returns nothing. |
| ToggleButtons | BUILD | S | ANCHOR | S, and it leads because row 52 depends on it. Core: ToggleButtons is a single-or-multi select over the SAME options vocabulary Radio and CheckboxList already share — oriel/src/Schema/Components/Fields/Concerns/NormalizesOptions.php (3.2K) — plus per-option colours and icons in the sha… |
| Slider | BUILD | M | ANCHOR | M, NOT the L the row implies. reka-ui's SliderRoot already declares min, max, step, orientation (vertical), dir (rtl), inverted, minStepsBetweenThumbs (= minDifference) and an array modelValue for multi-thumb range — oriel-vue3/node_modules/reka-ui/dist/Slider/SliderRoot.js:19-86 — an… |
| CodeEditor | BUILD | L | ANCHOR | L because it is a vendor checkpoint, not because the PHP is big — v5's CodeEditor.php is 86 lines with two setters. The weight is entirely client-side: v5's editor is CodeMirror 6 plus thirteen @codemirror/lang-* packages plus a theme and a keymap (packages/forms/resources/js/components… |
| MorphToSelect | BUILD | M | ANCHOR | M. The hard half is genuinely done as the row claims: ADR-0047 already resolves morph relations for the RelationManager attach family and gets the morph-type constraint from the relation itself, and ADR-0031/0061's optionsUrl gives the key select its async options for free. What is left i… |
| ModalTableSelect | BUILD | L | ANCHOR | L, not the composition the row describes. v5's ModalTableSelect is 993 lines and `extends Field` (packages/forms/src/Components/ModalTableSelect.php:34) — it is not a Select wearing a modal. It owns its own relationship lifecycle (fillStateFromRelationship at :429, saveStateToRelationsh… |
| extraAttributes() passthrough | DECIDE | M | ANCHOR | M once the question is answered, from the adapter count rather than from any single surface: nine carrying surfaces in v5 against ~51 node adapters in the renderer (oriel-vue3/src/components holds 285 .vue files; oriel/docs/adr/README.md independently sizes this 'M, ~51 adapters'). Core s… |

**Residues.** The members that keep each `partial` row partial.

- **Select searchable/async** — searchLabels(), searchValues(), allowHtml() — all three already argued as refusals in ADR-0061's completion. If the maintainer takes them this row moves to `full` or `rejected`; if not, it stays `partial` FOREVER BY DESIGN, which is the thing worth saying out loud.
- **Select createOptionForm()** — "Create & create another" (the one live v5 affordance left) and createOptionAction(Closure) (REFUSE-CANDIDATE, ADR-0046 rule-10, refused twice already).
- **DatePicker** — closeOnDateSelection(), defaultFocusedDate(), disabledDates(), firstDayOfWeek() + weekStartsOnMonday()/weekStartsOnSunday() sugar, locale() — and a SEVENTH the row never counted, resetFirstDayOfWeek().
- **DateTimePicker/TimePicker** — The same seven calendar tuners, on the DateTimePicker half only. The row is right that TimePicker escapes: v5's copies are dead on that subclass for the same reason its five date tuners are (DatePicker.php/TimePicker.php both override the hasTime()/hasDate() gate), so counting them against TimePicker would score Oriel against a v5 control that does nothing.
- **FileUpload** — The row NAMES NO RESIDUE AT ALL — alone among this cluster's eight partial rows — so I measured it. It splits in two. (a) BUILD, presentation: imageEditor() + its ten viewport/aspect-ratio siblings, openable(), downloadable(), previewable(), reorderable(), appendFiles(), panelLayout()/panelAspectRatio()/imagePreviewHeight(), and the client-side image resize/crop/EXIF family. (b) REFUSE-CANDIDATE, write configura…
- **RichEditor** — Named with researched sizes in ADR-0057 and I take them as filed: custom blocks (L, nine framework primitives), merge tags (M), private image delivery (M), mentions (M), text colours (S/M), resizable images (S/M), alt-text editing (S). json() is REFUSED, not filed.
- **MarkdownEditor** — commonMarkOptions(), commonMarkExtensions(), length()/minLength()/maxLength(), fileAttachmentsDisk(), fileAttachmentsDirectory(), getFileAttachmentUrlUsing(), saveUploadedFileAttachmentUsing(). ALL REFUSED. This row stays `partial` FOREVER BY DESIGN unless an election reclassifies it — say that explicitly rather than leaving it on the gap list where it inflates the 62.
- **Builder** — addBetweenAction() (a LIVE v5 affordance, not the closure hatch — see below), blockLabels(), blockNumbers(), and a defaultItems() equivalent (deliberately deferred, no answer to which type a default block would be). blockPreviews() is REFUSED with the seam named (an app-owned Blade template Oriel cannot put on the wire).
- **TagsInput** — splitKeys(), tagPrefix()/tagSuffix(), color(), reorderable(). separator() is REFUSED (no dehydration step).
- **dehydrated()/dehydrateStateUsing()** — dehydrateStateUsing() only. dehydrated(bool/Closure) SHIPPED (ADR-0073) and I confirm it: oriel/src/Schema/Components/Fields/Concerns/CanBeValidated.php:176. So this row stays `partial` FOREVER BY DESIGN unless reclassified.

**Refuse-candidate grounds**, offered and not taken.

- **Select searchable/async** — Both remaining members are inert-or-doctrine, not gaps. searchLabels()/searchValues() set nothing but v5's CLIENT-side filter field list: the flags are read only by getSearchableOptionFields() (CanBeSearchable.php:110-116) and that array is handed to the Alpine component at Select.php:2015 — there is no server consumer anywhere (positive control: the sibling flag getSearchDebounce() at CanBeSea…
- **MarkdownEditor** — Every member of the residue is already refused on a stated ground, and I confirm all three grounds hold against v5.8.1. (1) commonMarkOptions()/commonMarkExtensions(): the parser configuration IS the security boundary for Oriel's server-rendered preview (html_input=escape + allow_unsafe_links=false + symfony/html-sanitizer), so the only interesting author use of the setter is disabling it. v5 can…
- **dehydrated()/dehydrateStateUsing()** — The residue is one member and the ground is an architecture fact, not a preference: Oriel has NO dehydration step to hook. OrielForm posts `form.data` verbatim, so there is no point between the field's held state and the controller's received payload where a transform could run. Building one would mean inventing a client-side state-transformation layer for a single option — the same reasoning t…

### Infolists / entries

| Row | Bin | Size | Tier | What the size rests on |
| --- | --- | --- | --- | --- |
| inlineLabel() cascade | BUILD | S | TAIL | S, and this is the cluster's cheapest surprise. The INLINE LAYOUT IS ALREADY SHIPPED: OrielFieldFrame.vue already accepts `orientation: "horizontal"` (:80) and forwards it to the vendored Field (:154 → ui/field/Field.vue:19-22), and two production fields already pass it — OrielCheckbo… |

### Pages and panels

| Row | Bin | Size | Tier | What the size rests on |
| --- | --- | --- | --- | --- |
| Resources (List/Create/Edit/View scaffolding) | BUILD | S | TAIL | S. Record-title is XS: a `protected static ?string $recordTitleAttribute = null` plus two accessors, copied from the sibling that already has them (RelationManager.php:116,702-711), with three consumers waiting for it (global-search default attributes, breadcrumb/title derivation, and v5'… |
| View page | DECIDE | M | ANCHOR | M, on the ADR-0044 precedent measured rather than guessed: Oriel has already built exactly this region ONE LEVEL DOWN, for the Table (heading + description + headerActions + toolbarActions, drawn in v5's own DOM order, `docs/adr/0044-table-header-region.md`), and that record says the slot… |
| RelationManagers | BUILD | S | TAIL | S for the one buildable member. `Table::reorderable($column, $direction)` and `Table::reorderUsing($url, $method)` already ship (oriel/src/Schema/Components/Table/Concerns/CanReorderRecords.php:85,110) along with validation (:226), application (:324) and the full a11y chrome string set (T… |
| Nested resources | BUILD | L | ANCHOR | L, and it needs an ADR before it can start. The cell's "Achievable: yes — ADR-0037 already does parent-scoped routing and parent-scoped queries, which is the mechanism" is true of the CHILD side and silent about the expensive side. The URL half is genuinely cheap: `Resource::getUrl()` p… |
| Resource-page widgets | REFUSE-CANDIDATE | XS | TAIL | XS as a refusal-plus-recipe (document subclassing a generic page and dropping `Stat`/`Chart` into `content()`). S if row 57's header region is elected, because then this row is the same region with widget nodes in it and costs nothing additional — which is why it should be bundled with… |
| Widget lazy loading and chart chrome | BUILD | S | TAIL | S, and the cell overprices all three. (a) `collapsible()` is a `use CanBeCollapsed;` one-liner: the concern already exists as a generic, reusable trait with `collapsible()` at oriel/src/Schema/Concerns/CanBeCollapsed.php:53 and `collapsed()` at :65, already consumed by Section, Builder an… |

**Residues.** The members that keep each `partial` row partial.

- **Resources (List/Create/Edit/View scaffolding)** — TWO members, not three. (1) `$recordTitleAttribute` + `getRecordTitle()` on Resource — absent, and CONFESSED in Oriel's own source at oriel/src/Resources/Concerns/HasGlobalSearch.php:22 ("v5 derives that default from $recordTitleAttribute; Oriel has no such property, so the default here is the empty list"). It exists on the sibling class already (RelationManager::$recordTitleAttribute at oriel/src/Resources/Relati…
- **View page** — One member: a page header region. The Edit action currently rides `content()` inside a `Flex` (oriel/src/Resources/Pages/ViewRecord.php:51-58) rather than a named header position, and that is the only difference from v5's shape. Nothing else on this row is open — `content()` is overridable, the infolist is optional and no-op by default, the record resolves through the shared `resolveRecord()`.
- **RelationManagers** — THREE named members, and they are of three different kinds. (a) HasManyThrough/HasOneThrough — ALREADY A STATED REFUSAL in Oriel's own source, with v5's own behaviour cited against it (oriel/src/Resources/RelationManagers/RelationManager.php:198-206: v5 lists it compatible, then special-cases it with a bare select and offers it neither attach nor associate, so its action set is read-only in practice). This member…
- **Widget lazy loading and chart chrome** — THREE members, all on the chart. (a) Collapsible — absent on `Chart`. (b) The empty state — Oriel ships ONE fixed string, `'no_data' => $this->chrome('widgets.chart_no_data')` at oriel/src/Schema/Components/Chart.php:270, against v5's heading + description + icon + actions. (c) The Chart.js plugin seam — absent. The LAZY half is genuinely done (ADR-0070, DeferredRegion + whenVisible).

**Refuse-candidate grounds**, offered and not taken.

- **Resource-page widgets** — The capability — a widget on a resource page, with the record reachable — is already expressible by overriding the page class, which is Oriel's stated composition doctrine (ADR-0021/0029). v5's `getHeaderWidgets()`/`getFooterWidgets()` are NAMED POSITIONS on a page that has header and footer chrome; Oriel's page deliberately has neither. So the honest scope of this row is not 'widgets on page…

## Anchors: the falsifiers

Every anchor carries the cheapest observation that would prove its size wrong. Four are worth lifting out of the table because they would move a bundle rather than a row.

- **Slider.** Try `fillTrack([true, false])` on reka's `SliderRange`. If a two-thumb slider cannot paint independent per-segment fills without replacing `SliderRange`, that ONE member reopens the vendor question and the row goes back to L.
- **CodeEditor.** Measure a minimal CodeMirror 6 build (state + view + basicSetup + ONE language) behind a dynamic import, gzipped. If the renderer's `dist` delta lands near EasyMDE's measured 11,457 bytes, the rule-2 argument is the shape ADR-0056 already won and this is M rather than L.
- **Responsive table layout.** Decide the hiding mechanism first. If `hiddenFrom()` must hide by CSS class to match v5, then `visibleColumns.length` (`OrielTable.vue:743`) stops describing what is on screen and every span that counts columns is wrong at narrow widths — which is an M-L, not the S that `contentGrid()` alone would be.
- **ColumnGroup.** Confirmed NEGATIVE this session rather than left standing: the consumer audit's falsifier said the size rests on "the ADR-0034 summary footer not needing group-aware colspan". `headingSpan()` iterates the LEAF columns (`../oriel-vue3/src/components/table/OrielTableSummary.vue:54-66`) and a group adds a header row above them without changing the leaf list, so the footer is untouched. That branch is closed.

## The verify pass, and why its result is in this document

Every factual correction this read claimed was handed to an independent agent whose instructions were to REFUTE it, defaulting to refuted when it could not reproduce the measurement. **53 corrections were claimed, 51 were adjudicated, and 20 were refuted. Two in five.**

That number is the honest headline of this instrument, and it belongs here rather than in a session log, because anyone reading a size on this page is reading something produced by the same process. The refutations fell into three shapes, and all three are worth knowing before trusting a row:

- **Refuting a reading rather than a statement.** The most common failure by far. A row says "Absent on a TABLE column ... a fourth consumer of a shipped shape" and reads `missing`; the read grep'd the renderer, found nothing, and reported the row wrong. The row had said so. Half the refuted corrections are this.
- **Dropping a qualifying word.** The Slider correction turned on `faithful`, which the row used and the read did not carry. With the word, the row is right; without it, it looks wrong. One word decided a full size tier.
- **Measuring one branch of two.** The `selectGroupsOnly()` correction read the array-data branch of a function whose Eloquent branch says the opposite, and concluded the board had conflated two things it had correctly coupled.

**Six of the 31 were landed on the inventory itself**, dated 2026-09-15 with the departure precedent, and they are the six whose cells would send a session to do or skip the wrong work: `Component key() plus assertion/targeting` (three helpers ship, undocumented), `Actions::make() schema node` and `Resource-page widgets` (both read as absent for a capability that ships), `Resources` (a deferral member that shipped at ADR-0080), `CodeEditor` (the cited phiki saving does not exist) and `Record grouping` (a format decision the cell says is unmade and which shipped at ADR-0066). **The other 25 are recorded here rather than on the board**, because they are citation drift and annotations rather than claims that would misdirect, and folding 25 cell edits into a 439 KB inventory is its own mechanical pass with its own risk. A later session doing that pass reads this page for the list. **FOLDED IN PART 2026-09-16, and the honest number is NINE rather than 25.** The instruction above could not be followed as written, and the reason is this page's own defect rather than the folding session's: the generator truncated its cells at a ~290-character budget, so 56 row cells and seventeen bullets end mid-sentence in an ellipsis, and the corrections this paragraph promised were inside them. Nine were recoverable, each independently re-verified against source before it was written and each dated on the row it corrects: the `HasTableColumnHeading` consumer count (three, not four), `pollingInterval()` rather than `poll()` and on a shared `CanPoll` rather than a widget node, the ColumnGroup summary-footer branch closed negative, `ModalTableSelect` not being a composition, `Callout` not being a composition either and for the reason Section shares, the `Responsive table layout` size and its non-zero consumer, the `Text / Badge` residue the row named nowhere, the `FileUpload` residue splitting into two bins, and the `Nested resources` mechanism claim being true of the child side only. The rest are not recoverable from this page and no later session should be sent here for them. What IS recoverable is the method: re-derive against source, which is what produced these nine anyway — two of the ten candidates were dropped because the board had already been corrected by another route, and one was dropped as an inference the source would not support. **The 31 that survived are the ones this page rests on**, and they include three rows that read as absent for a capability that already ships, the `pollingInterval()`-not-`poll()` naming, the `ParsesFilterState` present-tense claim, and the calendar rows being one work item rather than two.

**One correction went the other way and was caught by hand rather than by the verify pass**: the read reported zero consumer demand for `Slider` after searching for `type="range"`, `noUiSlider` and `vue-slider`. The consumer's slider is its own component and matches none of those. `ConsumerSlider.vue` is registered and dispatched in `ScoringCriterion.vue:11-17`. The probe failed on its selector rather than on its premise, which is the third time this codebase's records have caught that exact shape.

## Corrections this read found

Row corrections are recorded in [the inventory](filament-parity.md) itself, dated, per the departure precedent. Three classes are worth naming here because they are about this document family rather than about any feature.

**Three rows read as absent for a capability that ships.** `Actions::make()` (composition: `Flex::make([Action::make(...)])`, verified by serializing it), `Resource-page widgets` (a `protected content()` override on any generic page), and `Component key() plus assertion/targeting` (three of v5's six helpers ship in `src/Testing/SchemaAssertions.php`, undocumented). All three Oriel cells state a premise that is false at HEAD.

**Two rows are sized in the wrong direction, and in OPPOSITE directions.** Slider is cheaper than filed (reka-ui is already a direct dependency, so there is no vendor question at all); CodeEditor is not cheaper than filed (the phiki saving the row cites does not exist, because phiki highlights on the server at serialization and an editor must re-highlight on the client between keystrokes). Anyone sequencing those two from the row prose would sequence them backwards.

**The summary's PROSE was stale in five places while its guarded counts were right**, and one of the five was stale against a dated entry in the same file written the same day. Corrected on `parity-summary.md` with this session's date. This is the ninth rotted cross-reference this document family has recorded, and the first that is entirely a consequence of guarding the right thing incompletely — which is why this page's own guard asserts SET IDENTITY rather than counts.

## The drift guard

`tests/GapToOneTest.php`. Five assertions, in the `ParitySummaryTest` lineage:

1. **Set identity.** Every `missing` or `partial` row in the inventory appears here, and this page names no row that is not one. Failure names the two sides separately: "unmapped" rows are gap rows absent from the map; "orphaned" rows are mapped rows that have shipped or been refused. A bundle that closes a row and forgets this page goes red.
2. **Each row exactly once.**
3. **Every anchor it can honestly size is sized.** `—` is legal on a TAIL row, and on a DECIDE row at either tier; never on a BUILD or REFUSE-CANDIDATE anchor. A second assertion caps the unsized share below a quarter of the map, so the DECIDE carve-out cannot quietly widen until the first assertion is checking nothing.
4. **The gap total agrees with the inventory**, missing and partial stated separately.
5. **A positive control**: the row table must parse to a non-empty set, so a table whose shape has drifted fails loudly rather than passing vacuously.

## Reading this page later

It is dated and correctable, like the audits beside it. A size here is a proposal to an election, and the standing method re-derives every size at slate-prep — this page exists so that re-derivation starts from a number and a citation rather than from nothing, not so that it can be skipped. Where a row's size disagrees with a later measurement, the later measurement wins and this page is corrected in place with the date, never quietly.

The bins are softer than the sizes and should be read that way. A BUILD is a default rather than a verdict; a REFUSE-CANDIDATE is an offer with its grounds attached and has moved no row; a DECIDE is a question this read deliberately declined to answer on its own authority.
