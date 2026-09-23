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
