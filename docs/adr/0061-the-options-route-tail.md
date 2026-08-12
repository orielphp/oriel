# ADR-0061: the options-route tail

Status: accepted (partial execution, ladder taken)
Date: 2026-08-12
Supersedes: ADR-0031's preload-by-construction (D1, BREAKING)
Amends: ADR-0047 (the picker scope), ADR-0014 (the chart's chrome), ADR-0060 (the autosize migration note)

Filament v5 verified at **v5.7.6, commit `e220b31`**, confirmed current stable by version-sorting the remote tags (`git ls-remote --tags filamentphp/filament | sort -V`, nothing above it) and cloned at the tag. Every claim below was read from that tree. This is the same reference ADR-0056, ADR-0058, ADR-0059 and ADR-0060 cite, so nothing in the v5 half has decayed since 2026-08-05.

## The cluster reconciliation

The depth election sized bundle 8 as "five rows one level down the ADR-0031 seam". There are exactly five rows, across four domains, and the count is the only part of that sentence that survived contact.

| Election's name | The row | Outcome |
| --- | --- | --- |
| `preload()` as a third lazy mode | Forms: fields — Select relationship() | **SHIPPED**, `partial` → `full` |
| the relation-manager picker levers | Pages and panels — RelationManagers | re-annotated with D3's verdicts; a defect beside them fixed |
| `SelectColumn` async options | Tables: columns — SelectColumn | descoped, re-annotated with D2/D5 |
| `searchable(['cols'])` with `searchLabels()`/`searchValues()` | Forms: fields — Select searchable/async | descoped, re-annotated (it is three things, not two) |
| the create-option chrome | Forms: fields — Select createOptionForm() | descoped, re-annotated with D4 |

**Six corrections, and the first three change what the bundle could have achieved.**

1. **The bundle's ceiling was four rows, not five.** The RelationManagers row is `partial` for five reasons: `HasManyThrough`, reordering, nested-in-nested, `preloadRecordSelect()` and `recordSelectSearchColumns()`. Bundle 8 reaches the last two. Closing both leaves the row `partial`, so a slate reading "five rows" was reading five ITEMS and reporting them as five convertible rows.
2. **Row 2 is three deferrals wearing one name.** `searchable(['cols'])` is server-side SQL (`Select.php:1443-1469`). `searchLabels()`/`searchValues()` are client-side, on `CanBeSearchable`, feeding only the local `filterOptions()` filter that v5 does not run when a dynamic search is active — inert on the async path, exactly like the five `CanBeSearchable` members ADR-0060 refused on `CheckboxList`. And `allowHtml()` is a third the election never named. Shipping the two named ones would have left the row `partial` anyway.
3. **Row 4 names levers v5 does not have.** There is no `createOptionModalSubmitActionLabel()` and no `createOptionModalWidth()` on `Select` at v5.7.6 (verified twice, two patterns). Both are generic `Action` chrome (`CanOpenModal.php:266`, `:336`) reachable only through `createOptionAction(fn (Action))` — the seam ADR-0046 refused and ADR-0053 refused again. The row asked to port something whose seam was already a recorded refusal.
4. **Row 1 is under-read in the other direction.** v5's `SelectColumn` shares no concern set with the form `Select`; it carries about fifteen members of its own renamed vocabulary. "Async options" is the head of a surface.
5. **A capability with no row.** `SelectFilter` preloads unconditionally and its row reads `full` while saying "preload() satisfied by construction". Once `preload(false)` exists on `Select`, that becomes a divergence a `full` cell hides. Filed, not silently left.
6. **A defect all five rows are blind to** — see B1.

## B1 — the picker scope was a suggestion, not a boundary (red-first, shipped)

`modifyPickerQuery()` shaped exactly one path: `attachableOptions()`, the options route. The write path did not apply it. `handleAttach()` and `handleAssociate()` resolved submitted keys through a bare `$related->newQuery()->whereKey($keys)`, so **a manager that narrowed its picker still attached whatever key the client posted.**

That is ADR-0054's rule — a scoped options source is also the accepted set — broken on a shipped surface, and v5 is not behind it: `AttachAction`'s own handler re-applies `modifyRecordSelectOptionsQueryUsing` and resolves the record through the scoped query (`AttachAction.php:94-105`). Oriel was behind v5, which is the rarer direction and the reason this went red-first rather than into a backlog.

Both write paths now resolve through `pickableQuery()`, which is `modifyPickerQuery($related->newQuery(), '')`. **Detach and dissociate deliberately do not**: the scope governs what may ENTER the relation, never what may leave it, or a record attached before the scope existed would be stuck in the relation permanently. That asymmetry is pinned by its own test beside the two refusals and their positive controls.

The write path passes an EMPTY search, which is the same call the unsearched picker read makes, so an author's closure sees one shape rather than a special write-time case. v5 passes `null` there; Oriel's signature has no null to pass and the unsearched read already means `''`.

**Nothing in the workspace had ever overridden `modifyPickerQuery()`**, in any test or demo. The seam shipped in ADR-0047 with no consumer, and an unexercised seam is where this class of defect lives.

## D1 — preload semantics (BREAKING, shipped)

**What v5 does.** `preload()` lives on `CanBePreloaded.php:11`, defaults false, and is read only on the relationship options path (`Select.php:1065`, `1592-1599`, `1613-1619`), gating a `return null` that leaves the list empty until a search. Two of its behaviours are not reproduced:

- **Inert on a non-searchable select.** All three read sites short-circuit on `! isSearchable()`. v5 accepts `preload()` there and changes nothing. Oriel refuses an explicit `preload(false)` on such a field instead, naming the state.
- **A footgun on a static-options select.** v5's non-relationship branch (`Select.php:1596-1599`) flips `hasDynamicOptions()` true, costing a Livewire round trip on every dropdown open that re-fetches the identical array already rendered. Oriel refuses `preload()` without `relationship()` rather than reproducing it.

**The default is v5's, on the maintainer's election, and it is BREAKING.** ADR-0031 preloaded by construction. From here a *searchable* relationship select carries no options and needs `preload()` to get them back; a non-searchable one still embeds, because v5 does too and there is nothing to be lazy about when the whole list renders anyway. A lazy select with no resolvable endpoint is refused at serialization naming the three fixes, so the break is loud rather than an empty dropdown.

**Request discipline, and which half is parity.** The floor is v5's: the options request exists and is not made on mount. Everything past that is Oriel exceeding, and is labelled as such —

| state | mount | first open | re-open | search |
| --- | --- | --- | --- | --- |
| preloaded | 0 | **0** | **0** | debounced |
| lazy | 0 | **1** (empty term) | **0**, deduped | debounced; clearing restores the primed page from memory |

v5 re-requests the identical list on **every** open, with no cache keyed by anything (`select.js:1443-1494`), and its search path has no per-term cache either.

The `selectedOptions` edit-value guarantee gets *stronger* under lazy loading rather than weaker: with no options list at all, the server-resolved pair is the only thing that can render the current value, and it is still resolved through a targeted `whereIn` rather than by a fetch on mount.

**The wire flag is positive** (`lazyOptions: true`, absent when preloaded), because Vue coerces an absent boolean prop to `false` — the trap ADR-0027, ADR-0032 and ADR-0040 have each recorded.

## D2 — the boundary, per surface

The rule holds only where Oriel owns BOTH a re-resolvable source and a submit seam. Stated per surface rather than assumed:

- **Form `Select` — Oriel cannot check membership, and v5 can.** v5 adds `Rule::in()` by default from resolved option labels (`Select.php:1742-1812`), and for a relationship select those labels resolve *through* the `modifyQueryUsing` scope (`:831-869`, `:871-962`, with the eager-load shortcut itself gated on there being no scope), so an out-of-scope key is rejected at submit. Oriel has no submit seam at all: the form posts to the application's own controller and Oriel never invokes it. Membership stays the app's FormRequest, as ADR-0031 already required. **This is the reverse of this document's usual direction** — the thing v5 trusts less than Oriel does — and it is recorded as a boundary statement rather than left implicit.
- **RelationManager picker — Oriel owns both, and now enforces on both.** See B1.
- **`SelectColumn` — Oriel owns the seam, so membership must be re-derived rather than dropped.** Descoped, verdict kept: the whitelist re-derives from the column's own declared source (re-resolvable because it is a PHP declaration), and a column pointed at a bare author-supplied `optionsUrl` is refused at construction. That extends ADR-0054's refusal instead of eroding it: the refusal is about a URL the server cannot re-resolve, and the answer is to refuse the URL, not to drop the check.
- **`SelectFilter` — unchanged and correct.** Declared/relationship options keep the ADR-0012 whitelist; `optionsUrl` opts out with SQL binding plus `whereHas` as the floor (`SelectFilter.php:229-265`).

## D3 — the ADR-0047 residue

`preloadRecordSelect()` is a **port re-shaped onto the manager**: v5 does not delegate to the field's `preload()` either, it runs its own options closure eagerly and forces `dynamicOptions(false)` (`AttachAction.php:349-350`), and Oriel's equivalent is to serialize `attachableOptions($parent, '')` into the picker node while keeping the URL for search — `options` and `optionsUrl` coexisting on the one wire contract, no protocol change. `recordSelectSearchColumns()` is a **port onto the manager**, with v5's own OR group and v5's own refusal to traverse relationship paths (`generate_search_column_expression` reads a dot as SQL qualification; nothing joins for it). `recordSelectOptionsQuery()` was already shipped as `modifyPickerQuery()`. `tableSelect()` (AttachAction only; AssociateAction has no equivalent) is **filed, not refused**: it swaps the picker for a whole `TableSelect` field, which is a field type rather than a lever.

Both ports are descoped from this record's execution with the verdicts kept.

## D4/D5/D6

**D4.** The rule-10 mapping is the table in the reconciliation plus D3. On the maintainer's election the create-option submit-label and width setters ship as **Oriel-only extensions rather than ports**, and are mirrored onto the edit modal in a dated ADR-0053 amendment, because both modals render through one `optionModalNode()` path and a lever on one but not the other is a fork inside a shared seam. Descoped from execution with that verdict recorded.

**D5.** `SelectColumn` **participates** in the `createdOptions`/`updatedOptions` channels, on the maintainer's election. This goes past v5, whose `SelectColumn` has no create-option surface at all, and it needs a per-row identity story the cell-edit seam does not have today. It travels with the descoped row rather than shipping half.

**D6.** The mutation seam is the **preload discipline, observed as requests** — rule 9's own territory, since the rendered list is identical whether the page was fetched once, twice, or per open. Two candidates the mutant can confuse: a preloaded field that must fire zero requests on open, and a lazy field that must fire exactly one.

## Part 0b — the chart's chrome, and a miss that rendered as itself

Six strings, not the five the item named: `Value` (the point-chart column head) was hardcoded beside the others. They now ride the ADR-0014 bag, server-resolved, emitted **unconditionally** — a bag that appeared only in some locales would make the wire's SHAPE depend on the request's language, which is the thing ADR-0014 rejected. That is why `fixtures/nodes/chart.json` and `fixtures/pages/dashboard.json` both change; it is a protocol change to a node type, elected as such rather than taken quietly.

The loud half landed on `Component::chrome()` rather than on the chart, so every call site is covered by one check: Laravel answers a missing key with the key, so an unresolved chrome string used to reach the browser as the literal text `oriel::forms.select_loading`. It now throws where it is caused. **No existing key was missing** — the guard found nothing, which is the honest result to report for a guard.

`Series :number` is worth one line: no Oriel-built chart can reach it, because `Chart::dataset()` requires a label and always serializes one. It exists for a node assembled by something else, and its test says so rather than pretending the builder can exercise it.

## What shipped, and what the ladder took

Shipped: B1 (the picker scope defect), D1 (preload, breaking, core + renderer + playground migration), Part 0b, Part 0c.

Descoped, first rung first, each re-filed with its verdicts attached: `SelectColumn` async (D2/D5), the search-columns family (three deferrals, not two), the create-option chrome (D4), and the two picker-lever ports (D3). Nothing was descoped without its decision recorded, which is the difference between a rung and a gap.

## Dashboard

194 rows unchanged. full 129 → **130**, partial 25 → **24**, missing 1, rejected 25, oriel-only 14. Measured both sides with `dev/ParityParser.php` against the session-start commit.
