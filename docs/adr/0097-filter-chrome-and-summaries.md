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
