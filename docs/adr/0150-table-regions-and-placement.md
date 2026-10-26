# ADR-0150: Table regions and placement

Date: 2026-10-26
Status: proposed, a DECIDE record awaiting the maintainer's election (checkpoint protocol, ADR-0016 amendment of 2026-07-17). Nothing in it is built.

## Context

The trial consumer's large list page (`docs/consumer-trial.md`, second session) places five pieces of table chrome where an Oriel table cannot put them today:

- its state, season and form selectors beside the H1, which the Oriel page draws as `host:link-selector` nodes in the page content, because they are app context rather than filters (this works today and needs nothing);
- an Export dropdown and a Broadcast button at the right of the search row;
- the saved-view shortcuts as a bar under the search island;
- the column manager's cog in the header of the overflow column;
- column visibility and order saved on the server per reader and area.

What Oriel has, measured on 2026-10-26:

- `filtersLayout()` covers nine of v5's ten `FiltersLayout` cases (v5 also has `Hidden`), and every one is drawn inside the table node. `OrielTable.vue` has no `<slot>` at all, and its regions are drawn in a fixed order: header, filters above the content, the view notice, the toolbar, the table, pagination.
- `headerActionsPosition()` takes `Adaptive` or `Bottom` only.
- The toolbar accepts no host content: search, the filter trigger, the column manager, saved views, the bulk menu and toolbar actions are all Oriel's.
- Column visibility and order are kept in the browser (`orielColumnManager.ts`, one `localStorage` payload per table). ADR-0025 refused server persistence twice, each time for want of a consumer. The trial consumer is one.
- `SavedView` carries parameters and a column order and hidden set (`SavedView::columns()`).
- Of the table's chrome elements only the record link takes an attribute bag (`extraRecordLinkAttributes()`, ADR-0085); the table, toolbar and pagination take none.
- `docs/filament-parity.md` rejects "Table content render hooks" on the ground that a render hook injects markup through a global, string-keyed registry. The options below are not that: they are typed node arrays on one table, serialised as page content is, carrying no markup.

What v5 offers for the same placements: `TablesRenderHook::TOOLBAR_START`, `TOOLBAR_END`, `TOOLBAR_BEFORE`, `TOOLBAR_AFTER`, `HEADER_BEFORE`, `HEADER_AFTER`, `CONTENT_BEFORE` and `CONTENT_AFTER`, and `Table::header()` taking a view: placement by markup through the render-hook registry.

## The round plan

Two rounds. Round one batches the four decisions that depend on nothing unanswered: D1, D3, D4 and D5. Round two asks D2, which places a filter in a region and so depends on D1's region model; a D1 refusal reshapes D2's options, and round two restates them against the verdict.

## Round one

### D1. Named regions inside a table for host nodes

Should a table accept nodes of the host's own in named regions (`toolbarStart`, `toolbarEnd`, `aboveContent`, `belowContent`, `footer`), serialised like page content?

- **A. Build the five regions as node arrays on the table** (S to M, additive, not BREAKING). Covers the trial consumer's Export and Broadcast (`toolbarEnd`), a shortcuts bar (`aboveContent`) and footers; each region is a list of ordinary nodes, so an Action, a Custom node or a Text is placed without markup. Trade-off: five new places a table draws nodes from, each a renderer region and a wire prop to keep in step.
- **B. Build only `toolbarEnd`** (S). The trial consumer's one concrete need, the smallest surface. Trade-off: the next consumer asks for the next region, one at a time.
- **C. Refuse, and place host nodes beside the table in the page content** (nothing). Keeps the table closed, as the render-hook refusal does. Trade-off: the trial consumer's search row cannot carry its Export and Broadcast, which sit inside it.

Recommendation: **A.** The parity row's refusal ground (a global markup registry) does not apply to typed node arrays, and the trial consumer needs three of the five today.

### D3. Server-persisted column visibility and order, opt in

Should a table be able to keep a reader's column visibility and order on the server?

- **A. `persistColumnsUsing(Closure $load, Closure $save)`, a pair of host closures** (S). The renderer posts the manager's state to a route the page registers and reads the initial state from the load closure; the host owns storage (the trial consumer's `SettingsService`). Trade-off: a write endpoint per table, and ADR-0025's browser default stays the default.
- **B. A per-reader default saved view** (S to M). Reuses `SavedView::columns()`: the reader's last column state becomes their default view. Trade-off: couples column state to the saved views feature, which the trial consumer has separately.
- **C. Keep the refusal.** Trade-off: the trial consumer's readers lose the server-kept column settings they have today.

Recommendation: **A.** ADR-0025 refused for want of a consumer, and the trial consumer is one; closures keep storage the host's. ADR-0025 is amended only once this is elected.

### D4. Saved-view shortcuts

Should a saved view be drawable as a shortcut in a bar, as the trial consumer's shortcuts bar draws them?

- **A. A `shortcut()` flag on `SavedView`, drawn as a bar of links above the content** (S). Trade-off: one more saved view surface to style and test.
- **B. Host links in a Custom node** (nothing in Oriel; S in the host, after D1 A or B for placement). Trade-off: the host rebuilds the view URLs Oriel already knows.
- **C. Refuse.** Trade-off: the trial consumer's bar is lost.

Recommendation: **A.**

### D5. Attributes on the table's chrome

Should the table, its toolbar and its pagination take an attribute bag for host CSS hooks, as the record link does?

- **A. Build three bags under ADR-0085's rules** (XS). Trade-off: three more RAW bag surfaces in the security audit's outbound table.
- **B. Refuse; hosts key on the existing `data-slot` attributes.** Trade-off: a host styling one table among several has nothing to tell them apart by.

Recommendation: **A.**

## Round two

### D2. A filter drawn outside the table node, bound to its filter state

Should a filter be drawable in a region outside the table node (the trial consumer draws its state choice beside the H1), still applying through the table?

- **A. `placement()` on a filter, naming a page-level region** (M, after D1). The filter's control is drawn there and writes the table's filter state. Trade-off: the first table state written from outside the table node, so the renderer needs a shared state channel between a page region and a table.
- **B. A Custom node writing the filter's query-string namespace** (nothing in Oriel; S in the host). The query format is documented (`?filter[key][value]=`). Trade-off: the host depends on the wire's query format, and a deferred Apply is bypassed.
- **C. Refuse, and keep filters inside the table, `AboveContent` being the nearest shape.** Trade-off: the trial consumer's state choice stays a navigation link (which, as app context rather than a filter, it already is on the Oriel page).

Recommendation: **A** after D1. If D1 is refused, this round restates B and C only.

## Consequences

Electing D1 A amends the parity row "Table content render hooks" with the distinction above and adds a row per region family; electing D3 A amends ADR-0025; electing D5 A adds three rows to `docs/security-audit.md`'s outbound sinks. A verdict leaving a sub-question open is restated once in the next round, then defaulted to the recommendation and recorded here.
