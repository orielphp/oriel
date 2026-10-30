# ADR-0095: The searchable cell, and two questions the maintainer decided

Date: 2026-09-22
Status: accepted

Gap position 7's tail. One member shipped whole, the largest single item left in cluster F, and two checkpoint questions answered. Filament v5 re-confirmed at **v5.8.4 (`168ecae`)** on a fresh clone, re-checked by `git ls-remote --tags` rather than inherited; the tag has not moved since ADR-0090.

Both checkpoint verdicts went against the recommendation and both elected something larger than XS, so both are recorded and filed here rather than executed. The build budget went to the member the descope policy names as the floor.

## The checkpoints

### C1. `deferLoading()`: the maintainer elected a SECOND DEFERRAL SCOPE (M), against the recommendation

**Verdict, verbatim: "Build the second scope (M)."**

The recommendation was that the ADR-0070 region is the answer and a table wanting deferred load gets wrapped in one, at XS. Three facts were put beside it and all three re-derived clean at source. The region is genuinely composable today through the shipped public API (`Page::regions()` at `src/Page.php:308-311@f66d7a4565`, `DeferredRegion::make()` at `src/Schema/Support/DeferredRegion.php:62@f66d7a4565`). The `queryStringIdentifier()` rename is mandatory and enforced rather than conventional: `Page::guardRegionIdentity()` (`src/Page.php:471-497@f66d7a4565`) throws when a table in a region has no identifier or one that is not the region's name, and that identifier namespaces `page`, `sort`, `per_page`, `search` and `filter[...]` from bare keys into a bracketed namespace. And ADR-0070 D6 had already declined that exact trade for its own shipped members table, on the ground ADR-0039 used when it declined to make the projects index a region.

**The consumer-demand check came back empty and the verdict overrode it.** `grep -i defer` over the consumer audit returned three hits, all inside its later-loading-regions need, all card-shaped (a dashboard's per-card statistics fetch, a settings status poll, a score recalculation poll), against a positive control of dozens of `defer` hits across `docs/*.md` for unrelated senses of the word. (Corrected 2026-10-27: the same grep over `docs/consumer-trial.md` returns none, since the ledger that replaced the audit states that need as "Regions that load later, lazily, or on a poll" without the word.) Nothing on record asks for table-granular deferral inside an otherwise eager page.

**What the elected option costs, stated so the sitting that takes it starts from a measured shape rather than a size.** v5 defers one table inside an already-painted page with no region and no URL change, riding Livewire's `wire:init` to flip a public boolean (`tables/src/Concerns/CanDeferLoading.php:7-28` for the component half, `tables/src/Table/Concerns/CanDeferLoading.php:11-26` for the setter, `index.blade.php:121,152,224-225` for the render). Oriel cannot reach that shape by naming a path, because `Inertia::defer()` addresses dotted paths from the props root and the whole envelope arrives as ONE eager prop (`src/Page.php:137@f66d7a4565`, `'envelope' => fn (): Envelope => $this->envelope()`), which the file's own comment at `src/Page.php:129-133@f66d7a4565` says holds only because `envelope` is a sibling of `regions`. So a second deferral scope means either decomposing the envelope into per-node deferrable props or adding a non-region deferral channel, and each is an architecture change rather than a setter. It is filed at M with that shape and wants its own sitting.

The `Async and live table loading` row therefore keeps its `partial` and its residue stops being a DECIDE: it is now a BUILD with a verdict behind it. **Designed 2026-09-23 in ADR-0099**, which elected option B2 (the table fetches its own withheld records through its existing state visit) and grew the build to L by taking v5.8.0's `Schema::deferLoading()` into it.

### C2. `filtersResetActionPosition()`: the maintainer elected HEADER FOR BOTH (BREAKING, wider), against the recommendation

**Verdict, verbatim: "Adopt Header for BOTH (BREAKING, wider)."**

**The recommendation this overrode had itself been corrected before the vote, and the correction is the part worth keeping.** The brief recommended adopting v5's Header default on the fidelity-bar precedent, citing ADR-0066's storage defaults, ADR-0030's deferred-filter Apply and ADR-0050's v5-literal submenus. All three are real BREAKING default adoptions and all three are about BEHAVIOUR. The one precedent about the PHYSICAL POSITION of a shipped reset control went the other way, five days earlier, and neither the brief nor the gap map named it: ADR-0082 gave the column manager `ColumnManagerResetPosition::Footer` as its default where v5's is Header, deliberately, and wrote the reason into the enum's own docblock — matching v5 there would move a control every reader of every table already knows the position of, for no gain but a matching default. Recommending the opposite for the sibling control would also have put two reset controls on one table in different places for no reason a reader could name.

The maintainer resolved that asymmetry in the other direction, and consistently: both controls move to Header rather than one.

**The blast radius was priced before the vote and is smaller than the word BREAKING suggests.** Fixtures: ZERO, and for a structural reason rather than a coincidence — no fixture carries a reset position at all, because the position is not wire-encoded today (`grep -rli 'resetposition|reset_action|resetaction' fixtures/` returns nothing, against a positive control of one hit for `filtersLayout`). Browser tests asserting the filters reset's position or order: ZERO; the only `getBoundingClientRect` reset assertion in the suite (`OrielProjectsTest.php:1523-1565`) is the COLUMN MANAGER's, a different member, and counting it would have been the trap this session was told to expect. Unit and feature tests pinning Footer: ZERO (`tests/LocalizationTest.php:31` pins the string, `table-filter-form.test.ts:152-153` pins presence by active count, neither pins position), against a positive control of `ColumnManagerChromeTest.php`, which does pin the sibling's position. Executable doc snippets: ZERO. Playground demos whose reset visibly moves: SIX.

So the flip reds nothing, which lowers its risk and is also worth saying plainly: today's Footer choice has no regression protection either, on either control.

**What the elected option needs, and why it is not a one-line setter.** `OrielTableFilters.vue:44,136` has a plain `heading` string prop rendered as a bare `<span>`, not a slot, and the heading itself renders on only two of the nine ADR-0051 placements. So Header position needs a header row that exists whether or not a heading does, plus the enum, the setter and the prop, mirroring `HasColumnManager`'s own shape (`:57` for the default, `:183-186` for the emit-unless-default). It is S, it is BREAKING on both controls, and it carries an ADR-0082 amendment, so it files with its verdict rather than executing here.

The `Filter chrome and indicators` row keeps its `partial` and this member stops being a DECIDE too.

## D1. The searchable cell, and the fact that sized it

**`SelectColumn`'s searchable family ships**, at the M the gap read carried, and the load-bearing fact held: `Table::editOptions()` already applied the search filter server-side (`src/Schema/Components/Table/Concerns/HasEditableColumns.php:266@f66d7a4565`, the `$search === ''` early return with a case-insensitive `str_contains` over the label beneath it), so the backend half was largely built and the remainder was ONE combobox-in-a-cell surface rather than six levers.

`searchableOptions()` carries v5's own name, including the `Options` suffix, for the reason v5 gives it one: a Column already has `searchable()`, which puts the column into the table's own search, and the two would collide on one class.

**Where the search runs needed no second setter, and that is the shape rather than a shortcut.** A lazy column sends the term to the route `optionsUrl()` names, which answers through `editOptions()` from the same declaration `validateEdit()` re-derives the whitelist from. A list already in the client is filtered there. The client half is the SHARED ADR-0031 D4 decision logic, `useOptionsCombobox`, which the form select and the tags input already consume and which already skips its own filter whenever the server has narrowed the list.

`optionsSearchDebounce()` takes v5's name and v5's own 1000ms default (`SelectColumn.php:68` at v5.8.4), omitted from the wire at that default. Declaring it without `searchableOptions()` throws, because a debounce with no term to debounce is one of the inert controls the doctrine says to omit rather than reproduce.

**One new chrome string, and it is a third rather than a reuse.** `editOptionsNoResults` is gated on a searchable column. A term that matched nothing and a row that offers nothing are different facts, the listbox modes can only ever reach the second, and a reader who has just typed needs to be told which they are looking at. The key is the form side's `forms.select_no_results`, so the sentence is translated once.

## D2. Three divergences, each measured

**v5's ARRAY overload of `searchableOptions()` is refused with its seam named.** On a form Select the array names the SQL columns a relationship search ORs across (ADR-0061 V2). A `SelectColumn` has no relationship source in either project: v5's array form only reaches `optionsRelationship()`, which is a separate unbuilt member of this row, and Oriel's search runs over declared label pairs where there is no column to name. Accepting it would take an argument this column can do nothing with.

**A searchable cell NAMES THE VALUE IT HOLDS at rest, and reka will not do that on its own.** Its `ComboboxInput` re-runs `displayValue` only from `resetSearchTerm`, which fires on a selection or a close and never at mount, so a cell that merely mirrored reka would paint an empty input on every row. That is tolerable for a form field, where the label sits beside the control, and wrong for a column whose whole job is to be read. The cell therefore holds its own text and seeds it on mount, and the query mirrors that text only while the surface is open, so a closed cell showing its value never asks the endpoint about it. Both bindings ship and each covers what the other cannot, which D4 records the cost of.

**The clear affordance is not gated on there being candidates.** A row that offers nothing can still be emptied, the listbox mode has always said so, and gating the placeholder on the list state would have made "no candidates" quietly mean "cannot be cleared".

## D3. What the tail is, re-derived rather than inherited, and two row facts corrected

`getOptionsSearchResultsUsing()` has no Oriel analogue and needs none in the same shape. The options ROUTE is app-owned here and can already return whatever the application likes, which is the hook v5 needs a closure for.

`searchOptionLabels()`/`searchOptionValues()` stay refused on the inert-control line the `Select searchable/async` row settled, reaching this column through the same client consumer.

**Two corrections to the parity row, both measured at v5.8.4 rather than carried.** `forceOptionsSearchCaseInsensitive()` exists at `SelectColumn.php:778` (one hit, against a positive control of nine `forceSearchCaseInsensitive` hits across the packages) and is LIVE rather than inert, but BOTH of its readers are relationship-query paths (`:617`, `:798`), so it is blocked on the relationship family rather than deferred beside it. Oriel's own filter is unconditionally case-insensitive on both sides, so there is nothing to force today. And `optionsLimit()` is not relationship-only as the row's grouping implies: `:982` passes it into the client payload unconditionally, beside its two `limit()` sites at `:625` and `:689`, so it caps a client list too and carries at S.

## D4. Two defects this found, neither in any record, and one of them outside the member

**A pick wrote the raw id into the cell.** With `v-model` alone and no `displayValue`, reka's own `resetSearchTerm` stringifies the model value into the input on every selection and close, so choosing "Grace Hopper" left the cell reading `2`. Both bindings now ship. The label resolver behind `displayValue` had a second bug its own test caught: it fell back to `selectedLabel`, which names the value the cell CURRENTLY holds, for ANY value it could not explain, so a freshly picked option would have worn the label of the one it replaced. The fallback is now scoped to the current value.

**Choosing an option committed the edit and then navigated away from the table, and the cause is not in this member at all.** The shared row-navigation guard, `lib/rowNavigation.ts`, named `a, button, input, select, label, [role="menuitem"]` and nothing else. That held only because every overlay in a row until now portalled its list OUT of the row: the action-group dropdown does, and so does reka's Select, which is why the guard's own docblock said only their triggers ever reached it. A `ComboboxItem` is a `<div role="option">` rendered INSIDE the row, so the click bubbled to `onRowClick()` and navigated. The guard now names the two listbox roles. That is the fix at the shared seam rather than at this call site, because relying on every future overlay to remember to portal is the fragile half of the arrangement.

Both were invisible to the unit layer and both were caught by the browser suite, which is the layering ADR-0009 describes working as intended.

## D5. Verification

Rule 6 binds: an editable select cell is a write on the ADR-0033 path, and both Pest layers sit inside the CSRF exemption. The live check ran against `https://oriel-playground.test/oriel-projects` and is recorded in the session report: the typed term reached the server (`GET /oriel-projects/1/reviewer-options?search=Live%20Check%20Two`, 200), the commit was a `PATCH /oriel-projects/1/cell` answering **200 rather than 419**, the database held `reviewer_id=53`, the page did not navigate, and the found value (`null`) was restored afterwards.

The rule 3 visual pass ran in both modes at 1440x900 with the resolved background read rather than assumed. Two live confirmations came out of it that no automated layer asserts: a cell names its value at rest on every row, and both real dismissal paths (Escape, and an outside pointer dismissal) put the label back after opening cleared it. One blank cell observed mid-pass was an artifact of a synthetic `blur()` that never dismissed reka's layer, confirmed by reaching the same cell through Escape and seeing the label restored; it is not a state a reader can reach, and it is recorded here rather than fixed so that a later session does not rediscover it as a defect.

## What shipped, and what carries

| Row | Before | After | Members |
| --- | --- | --- | --- |
| SelectColumn (editable select) | `partial` | `partial` | the searchable family; the relationship family and four smaller members carry |
| Async and live table loading | `partial` | `partial` | `deferLoading()` elected as BUILD at M, filed |
| Filter chrome and indicators | `partial` | `partial` | `filtersResetActionPosition()` elected BREAKING on BOTH resets, filed |

**Three members carry untouched, each named with its 2026-09-22 ground**, and they are the descope ladder this session took from the tail. Per-group summary rows (S-M): `OrielTableGroupHeader` already emits from inside `<TableBody>` off the same descriptor list, and the crux re-derived clean this session — a per-group aggregate is ONE extra grouped query over `HasSummaries::queryValues()`'s existing combined plan, not N, and not derivable from the fetched page. Builder `addBetweenAction()` (S): the insert primitive ships as `duplicateItem()`'s own splice at `position + 1` in `orielItemCollection.ts`, and v5 gives its between-slots ONE shared label rather than distinct names, which lowers the naming burden rather than raising it; the picker is inline in `OrielBuilder.vue` rather than extracted, which is the real remaining step. The custom-indicator family (S-M): its size is **re-derived and HELD against a slice that tried to lower it to S**, because reducing it to a colour channel mistook Oriel's own per-part chip removal for v5's author-facing `removeField()`; the family needs a server-authored indicator array (`label`, `color`, `removable`, `removeField`) replacing a chip derivation that is entirely client-side today, plus a refusal for `removeLivewireClickHandler()`, which has no Oriel analogue.
