# ADR-0097: Filter chrome and per-group summaries, the position-7 bench emptied

Date: 2026-09-23
Status: accepted

The three members the position-7 tail carried, taken together: the reset position both reset controls share, the filter indicator family, and per-group summary rows. Filament v5 re-confirmed at **v5.8.4 (`168ecae`)** by `git ls-remote --tags` and read from a fresh clone.

## The checkpoint (2026-09-23, one round, four decisions)

The round was opened after all three members were re-derived, so every question carried a measured premise rather than a carried one.

1. **Modal layouts and the reset position: MIRROR v5** (the recommendation). v5 ignores the position inside a modal on both controls. See D1.
2. **Server-authored indicators: REPLACE the client derivation, BREAKING** (against the recommendation, which was to feed it additively). See D2.
3. **A group split across pages: its summary paints only where it ends** (the recommendation, v5 parity). See D3.
4. **A `using()` summarizer under grouping: RUN PER GROUP** at v5's cost (against the recommendation, which was to refuse the combination). See D3.

## D1. Both resets move to v5's Header, and a modal takes its reset from v5

ADR-0095 C2 elected "Adopt Header for BOTH (BREAKING, wider)". What ships:

- **`filtersResetActionPosition(FiltersResetPosition)`**, v5's name and v5's default. The enum drops "Action" from v5's `FiltersResetActionPosition` for the reason `ColumnManagerResetPosition` gives: Oriel's reset is a control the form draws, not an `Action` node. The wire carries `filtersResetPosition: "footer"` only; Header is absent.
- **The column manager's default flips from Footer to Header**, which re-opens ADR-0082; its amendment of this date records the reversal and why.
- **The filter form grows a header row** (`data-slot="table-filters-header"`), because the heading renders on only two of the nine ADR-0051 placements and the reset needs a row whether or not a heading does. The reset sits at the row's end, v5's `justify-between` (`filters.blade.php:16-40`). The footer row (`table-filters-footer`) holds Apply and, under Footer, the reset after it; it is no longer drawn empty under live filters with nothing to hold.
- **A modal ignores the position on both controls**, as v5's does (`index.blade.php:616` and `:722`; the resets are extra modal footer actions at `Table/Concerns/HasFilters.php:263-270` and `HasColumnManager.php:257-264`). Naming a position beside `FiltersLayout::Modal` or `ColumnManagerLayout::Modal` is refused at serialization as an inert control, on the `filtersFormWidth()` precedent. The ADR-0095 pricing did not know this; the re-derivation found it and the checkpoint decided it.

**Two things deliberately unchanged.** The filter form's reset still appears only once a filter is active, where v5 draws it always; and both resets keep Oriel's ghost button where v5 uses a danger link in the header and a danger button in the footer. Neither is position, and neither was elected. One consequence of the first is recorded rather than fixed: under `deferFilters(false)` in a placement with no heading, the header row appears after the first filter applies and the controls move down by one row. No demo uses live filters (0 `deferFilters(false)` in the playground's `app/`, against 6 files declaring filters).

**Verification.** Core pins both defaults, both Footer emissions, both modal refusals with positive controls, and the filters key's absence on a table with no filters. The renderer pins DOM order for every branch: the filter form's header and footer, the header row's appearance only when a reset needs it, the manager's dropdown in both positions and the modal's forced footer. The browser layer measures WHERE each paints, in both modes, with axe on every open surface: the users table (both defaults, reset above the controls, flush with their end edge), the projects table (Footer filters: one reset, below the controls, centred on Apply's row, after Apply; the modal manager: the same against its last toggle), and the placement page (the below-content reset centred on its heading's row; the modal filters reset after Apply).

## D2. The server writes every chip (BREAKING), in v5's shape

The checkpoint elected to REPLACE the renderer's chip derivation, against the recommendation to feed it additively. Round 2 restated the one sub-question the verdict left open and elected the recommendation: the filter button's badge follows v5.

**The ground, re-derived and held.** Oriel's chip derivation was entirely client-side (six variants in `OrielTableFilterChips.vue`), and v5's is a server-authored indicator array (`Filters/Indicator.php`, `Filters/Concerns/HasIndicators.php:14-63`). The prior sitting's attempt to lower the family to S mistook Oriel's own per-part chip removal for v5's author-facing `removeField()`; that did not recur, because the re-derivation traced removal on both sides before anything was sized.

**What ships.**

- **`Indicator`**, v5's value object: `label`, `color()`, `removable()`, `removeField()`, canonical on the wire (`{label, color?, removable?: false, removeField?}`). Plain values rather than v5's closures, and a string label rather than v5's `Htmlable`, because a chip passes no markup belt.
- **`HasIndicators`** on every filter, v5's concern: `indicator()` renames the prefix or supplies a whole `Indicator`, and `indicateUsing()` replaces the type's default with the author's closure, evaluated with v5's `data` and `state` over the APPLIED state (plus `filter`). A string key sets `removeField`, a bare string becomes `Indicator::make()`.
- **Every type's v5 default, ported.** A select names its value through its options or, for a lazy relationship filter, its related title; a multiple select writes ONE chip joined with ", " and " & " (reversing ADR-0030 D4); a value nothing on the server can name draws no chip. A ternary reads "{label}: {true or false label}"; the trashed filter's chip is the bare label; a base filter's is its label alone; a filter carrying its own schema draws none until its author writes one. A query builder writes one chip per top-level rule with `removeField` naming the rule's index and no prefix, its summary built server side again (reversing ADR-0054 D3).
- **The table emits `filters[i].indicators`** beside `value`, under the same applied-state gate, so a chip can never describe a state the rows are not in. It is emitted even under `hiddenFilterIndicators()`, because the badge counts it and that flag hides only the row.
- **The renderer derives nothing.** It renders each indicator's label, draws no remove control on `removable: false`, paints a named colour through the shared badge vocabulary (an uncoloured chip keeps the neutral chip), and on removal clears the whole filter, drops the one named field, or splices the named rule. Clear-all skips a filter holding an unremovable chip and disappears when no chip can be removed, which is v5's `removeTableFilters()`.
- **The badge follows v5's `getActiveCount()`**: a select counts once, a query builder once per leaf rule, any other filter once per chip. The filtered empty state and the filter form's reset still key off APPLIED filters, so an applied filter with no chip still resets.

**Refused, with grounds.** `removeLivewireClickHandler()`: it puts a Livewire JavaScript expression on the chip, which would be author script on the wire with no component to call, and v5 itself overwrites every filter indicator's handler unconditionally (`Table/Concerns/HasFilterIndicators.php:30-34`), so it is inert there too.

**Divergences, each recorded.** A `removeField()` naming no field of its filter is refused at serialization, where v5 silently clears the whole filter (`Concerns/HasFilters.php:96-107`). Removing a chip under deferred filters applies that one filter, where v5 also applies whatever else is pending in the form (`:115-119`); ADR-0030 D5's one-complete-intent rule stands. The query builder's chip keeps the rule builder's own "and"/"or" words rather than v5's per-operator summary strings.

**Rule 6, against the transport.** No write ships. A chip removal is the same `router.get` partial visit the chip row always made (`orielTableState.ts` `navigate()`), a GET through the URL state, so there is no CSRF-exempt path to prove live. Verified: the removal assertions read the URL the client wrote.

**Fixtures: an empty delta, for a structural reason.** Every fixture is built from `records()`, whose applied filter state is hard-coded empty because a static source is request blind (ADR-0011 D2), and indicators ride only on applied state. So no fixture gains bytes, which `tests/BuilderParityTest.php` confirmed by passing unchanged. The contract is pinned by the core suite (per type, per closure shape, the refusal) and by the renderer's chip specs instead.

## D3. A summary row per group, from one grouped query

The crux ADR-0095 recorded held at source: a per-group aggregate is ONE extra grouped query over `HasSummaries`' existing combined plan, not N, and not derivable from the fetched page. Two checkpoint verdicts shaped the rest: a split group's row paints only where the group ends (the recommendation, v5 parity), and a `using()` summarizer runs per group at v5's cost (against the recommendation to refuse the combination).

**What ships.**

- **The plan is shared, not copied.** `queryValues()` split into `summaryPlan()` (the aliased aggregate expressions) and `summaryValues()` (the read-back), so the footer rows and the group rows are the same aggregates by construction.
- **One grouped query**: the filtered, unpaginated summary query (the ADR-0034 S1 invariant) with the group's key selected under one alias, `oriel_group_key`, and the plan run once with `GROUP BY` on it. A relation path selects the correlated scalar its ordering already uses (ADR-0055 D1), so no outer join changes the row set; `date()` selects the day through the guarded `AggregateExpression`. Asserted flat: one grouped query for two groups and for five. (Where the key is read, and a sample read beside it, changed the same day; see the review section.)
- **A stored key is keyed the way a row is.** As first built, a plain column's stored value was read back through a fresh model instance; the review showed that could not match a related model's cast, a JSON boolean or an accessor, and each stored group is now keyed by resolving one of its own rows. `Group::keyFromValue()` stays the shared normalisation under `resolveKey()`.
- **Where several stored values share one key** (NULL and '' are both the blank group; a boolean's false and NULL are too), that group is re-read in ONE scoped query rather than merged by hand, which an average cannot survive. Asserted: the blank group's average across a NULL row and a '' row is 6, which no sum of per-value averages produces.
- **`using()` per group**, handed an Eloquent builder over the keyed subquery aliased as the model's own table and narrowed to that group's stored values, without the model's global scopes, which the subquery already applied (or, under a trashed filter, deliberately removed). Asserted: one run per group on the page.
- **The trailing group** keeps its row only when it ends on this page, which costs one single-row read of the next row, and only when there is a next page. A continued run on the next page carries the whole group's total.
- **The records() twin** summarizes each group's records in memory, where an author key closure works because keys are read in PHP.
- **The wire**: `groups[i].summary = {heading, values}`, the footer row's own shape, headed `:group summary` (v5's `summary.subheadings.group`), omitted when no column is summarized or the group continues. Emitted whatever `summaries(page:, all:)` says, which v5 gates the same way.
- **The renderer** draws it in the body after the run's last record through the footer's row, now `OrielTableSummaryRow`, shared by both, outside the collapse gate so a folded group keeps its total (v5's), suppressed while loading as the footer is.

**Refused, with its ground.** A group whose key comes from `getKeyFromRecordUsing()` on a summarized `query()` table: no `GROUP BY` can run a PHP closure. Checked over every declared group, so the author meets it on the first render rather than a reader on picking the group. v5 groups by the column and looks the result up by the closure's key, so its rows silently miss (`Grouping/Group.php:247-263` against `:328-348`). No consumer declares one (0 `getKeyFromRecordUsing` in the playground's `app/`).

**A defect found on the way, fixed red-first and committed on its own.** `Group::resolveKey()` refused any non-scalar value before the `date()` fold ran, so a model casting its column to `datetime` put every row in the blank group. The shipped ADR-0094 tests never cast the column. `keyFromValue()` now reads a date value by its day under `date()` and by its timestamp otherwise.

**The ceiling, marked in code.** The grouped query aggregates every group in the filtered set, as v5's does, not only the page's; a `ponytail:` note names the `whereIn` over the page's stored keys as the upgrade if a table with very many groups measures slow.

**Rule 6.** No write: a summary row is part of a GET render.

**Fixture: one addition, pre-flagged.** `nodes/table-group-summaries.json`, written from the builder's actual output on the records() path, where every group ends on the single page, so every descriptor carries its row and the blank group is summarized like any other. No existing fixture moved (`nodes/table-record-groups.json` summarizes nothing, so it gains no key).

## The review, and what it changed (2026-09-23)

An adversarial review of this record's diffs ran before the report, and six of its findings were CONFIRMED by execution against sqlite, then re-run personally before anything was touched. Every one sat in D3's key handling, and every one reproduced on a table that rendered correctly before this record once a column was summarized. They are fixed at the root rather than one by one, and each is now a test that failed first.

**The key is read in a derived table.** D3 first selected the group column qualified on the BASE table, which crashed on a select alias (`withCount()`'s `tasks_count`: "no such column: summary_group_rows.tasks_count"), on a JSON path under `date()` ("no such column: meta.day"), and on a connection with a table prefix, where the qualified name missed the prefix. The key is now read over the summary query as a derived table, where a count alias, a JSON path and a prefixed column are all just columns; only a relation path stays inside the base query, because its correlated subquery needs the base table to correlate to.

**A stored group is keyed by resolving one of its OWN rows.** D3 first normalised a stored value by hand through a fresh model instance, which could not match a related model's cast (`owner.active`: an inactive owner's `0` and a missing owner's NULL are both the blank group on the row path, and the summary read 30 where 57 was right), a JSON boolean (sqlite hands back `0` for `false`, so the blank group lost its row), or an accessor reading a sibling attribute (it crashed). The grouped query now also selects one sample key per group, and those rows are read through the table's own query with the group's relation eager-loaded, so each stored group is keyed exactly as the page's rows are. The cost stays flat in the number of groups and is now stated as such: one grouped query plus one read of the samples (plus the relation's eager load for a relation path), asserted equal for two groups and five.

**An accessor on the group column is REFUSED on a summarized `query()` table**, on the key-closure ground, which the review sharpened: an accessor reading a sibling makes the stored value a COARSER key than the row's, so one GROUP BY row holds two of the row path's groups and no SQL can split it. A cast stays allowed, being a function of the stored value alone. Checked over every declared group, on the base model or on a relation path's final model.

**A key that recurs on the page gets its row only on its LAST run**, and not on the page's trailing run when the group continues. Runs can recur when the order does not keep a group's stored values together (NULL and '' under a database that sorts NULLs last); D3 first painted the whole group's total on every run.

Two smaller findings on D2, both fixed: a `removeField()` naming a compound field's CHILD (`terms.0.word`) passed validation while the filter's state keys only by `terms`, so the chip's remove control did nothing; it now accepts the state's own field names. And a filter that applies while absent (a schema filter's closure imposing a default range) is now asked for its chips, as v5 asks every filter; one that does nothing while absent is not. One on the renderer: a ternary counts once on the badge however many chips it carries, because v5's `TernaryFilter` extends its `SelectFilter`.

**Recorded, not fixed.** On a MySQL case-insensitive collation (the default `utf8mb4_0900_ai_ci`), `GROUP BY` merges `'Apple'` and `'apple'` while the row path keys them apart, so one of the two runs gets the merged total and the other none. The grouping itself already fragments there (the ORDER BY interleaves the two), so this is a limit of grouping by a case-variant column on such a collation rather than of the summary alone; a binary collation on the key is the upgrade if a consumer meets it.
