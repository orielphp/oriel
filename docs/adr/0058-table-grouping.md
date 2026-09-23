# ADR-0058: Table grouping

Date: 2026-08-10
Status: Accepted
Filament v5 verified at: **v5.7.6, commit `e220b31`**, cloned at the tag and confirmed current stable on packagist (published 2026-08-05). Every claim below was read from that source rather than inherited from an earlier record.

The depth election's bundle 5: `groups()`, `defaultGroup()`, the grouping selector, group headers, and collapsible groups.

## The election's premise, tested rather than inherited

The roadmap filed this row with a specific claim: the ordering half "tests TRUE for the plain-column case ... but NOT for v5's relationship-subquery branch". The instruction attached to the bundle was to test that rather than inherit it.

It is false, and the correction is the cheapest thing in this record.

`Group::orderQuery()` does have exactly the three-way branch the earlier session recorded, re-verified verbatim at v5.7.6 (`packages/tables/src/Grouping/Group.php:350-368`): an author-closure escape, a `RelationshipOrderer` subquery, and a plain `orderBy`. What the filing missed is that **Oriel already had the second branch.** ADR-0055 D1 shipped `RelationPath::orderSubquery()`, which is Oriel's own equivalent of `Support\Services\RelationshipOrderer::buildSubquery()`, and `CanSortRecords::applyRelationOrder()` already routes any `SortExpression` whose primary column is a relation path through it. So the group order is:

```php
SortExpression::column($group->getColumn())
```

and nothing else. Both of v5's non-closure branches fall out of the one existing member.

**The seam stayed closed, and not by restraint.** ADR-0045's rule is that `SortExpression` and `OrderExpression` take no new member until a second consumer asks for one. Grouping is a second consumer of an *existing* member, so the test was never reached, and no checkpoint decision about the vocabulary was needed.

This is the second time the roadmap has mis-sized a bundle by reading a claim about **Oriel's own code** off an earlier record's summary rather than off the code. Bundle 2 did it with `ExpandsItemSchemas::guardNoNestedSubtreeState()`; this did it with `applyRelationOrder()`. Both times the estimate survived, because both times the weight sat somewhere the filing had also identified. That is a real pattern and it is worth naming: the failure mode is not "we did not re-verify v5", it is "we trusted a prose summary of ourselves".

Oriel's relation-path order is also stronger than v5's on two counts, both structural rather than incidental. A morph constraint's class string travels as a **binding**, because the subquery reaches `orderBy()` as a builder and Laravel's `createSub()` lifts its bindings into the order bucket; v5 interpolates values into raw SQL through `Connection::escape()`. And a multi-hop path joins its intermediates without `invade()`, which v5 needs to reach a `HasOneThrough`'s protected `throughParent`.

## Round 1

### D1: the `groups` wire shape

**Verdict: server-computed descriptors, keyed on the group key.**

The question looked like a wire-size trade and is not one, because of a fact about closures. `Group::getTitleFromRecordUsing()` takes a PHP closure, and so does `getDescriptionFromRecordUsing()` and `getKeyFromRecordUsing()`. A closure cannot travel on a wire. So title derivation is **server work by construction** rather than by preference, and standing rule 10's question (where does the work happen, and does Oriel own that seam) answers itself.

Once the server must resolve titles anyway, it may as well resolve boundaries too, and hand the client finished descriptors rather than the machinery to compute them. v5 reaches the same place: its boundaries are computed server-side in Blade, in a run-length scan comparing consecutive records (`index.blade.php:2019`).

What travels, beside the rows:

```json
"groupOptions": [{ "value": "status", "label": "Status" }],
"group": { "key": "status", "collapsible": true, "collapsedByDefault": true },
"groups": [
    { "key": "active", "title": "Status: active", "count": 3 },
    { "key": "archived", "title": "Status: archived", "count": 2, "description": "…" }
]
```

One descriptor per contiguous run, so the wire cost is O(groups) rather than O(rows). The collapse flags ride the *active* group rather than each descriptor, because only one group is ever active and they cannot vary between runs. All three keys are omitted when they say nothing, so every table shipped before this one serializes byte-identically.

**Boundaries and fold state ride the KEY, and this is a divergence.** v5 opens a new group when the rendered *title* changes and keys `toggleCollapseGroup()` on the title string too (`table.js:291-323`). A `getTitleFromRecordUsing()` closure is under no obligation to be injective, so in v5 two adjacent groups that happen to render the same text merge under one heading and fold together. Here they are two groups with two headings, which looks redundant and is honest. The cost of the divergence is exactly that redundancy; the cost of matching v5 is a silent merge.

### D2: groups across a page boundary

**Verdict: v5-literal split, plus a continuation marker.**

v5's answer, read from the pagination path rather than the docs: pagination is entirely grouping-agnostic. `paginateTableQuery()` (`packages/tables/src/Concerns/CanPaginateRecords.php:29-59`) has no group-aware term, `applyGroupingToTableQuery()` only prepends an `orderBy` so a group's rows are contiguous, and a plain `LIMIT`/`OFFSET` then slices that stream with no knowledge of where the groups are. A group larger than a page therefore splits.

What happens at the top of the next page is the part worth recording: `$previousRecordGroupTitle` is re-initialized to `null` at the start of every page render (`index.blade.php:2001`), so the first record always compares against null and the header is unconditionally re-emitted — **with nothing marking it**. A continued group is indistinguishable from one that begins there.

Oriel splits identically and marks the carry-over. The first descriptor on a page after the first carries `continued: true` when its run also ran on the previous page, and the heading reads `Status: active (continued)`. The cost is one extra single-row read (`skip(offset - 1)->first()`) on pages after the first while grouping is active — the same shape v5 already pays for its own next-page peek in `shouldRenderTrailingGroupedTableSummary()`, which runs a dedicated query to avoid rendering a premature per-group summary.

The stronger guarantee (never split a group) was priced and rejected in the checkpoint: page size stops being the number the reader chose, `total` and `lastPage` stop being derivable from a `COUNT`, and a single group larger than the page size has no answer at all.

The `all` page size (ADR-0055) is documented as the companion for group-heavy tables, since it puts every matching row on one page and no group can split. The docs also repeat where it is safe to offer, which is a result set bounded by something.

### D3: the ordering half

**Verdict: reuse `SortExpression::column()`; the seam stays closed.** See the premise section above.

Three consequences worth recording as behaviour rather than as derivation:

- **Grouping's clause leads.** A reader's sort orders *within* each group, which is the only reading under which a group's rows stay contiguous, and it is v5's order of operations too (`HasRecords::getFilteredSortedTableQuery()` calls grouping then sorting).
- **A click on the grouped column steers the group.** v5 emits both clauses, so `order by status asc, status desc` reaches the driver with a second clause that can never do anything and a header arrow pointing a way the query does not go. Here the click sets the group's direction: one clause, no dead SQL, and a header that tells the truth.
- **A dotted path is resolved, not assumed.** `Group::getRelationshipName()` is pure string `beforeLast('.')` (`Group.php:468-477`) and `RelationshipOrderer::buildRelationshipChain()` then calls the segment as a method with no guard, so `Group::make('meta.title')` over a JSON column throws in v5 — while `Group::groupQuery()` on the *same class* guards the identical question with `hasAttribute()`/`isRelation()`. Oriel routes through `RelationPath`, which asks Eloquent, so the JSON path composes instead of throwing.

## Round 2

### D4: the selector and its dialect

**Verdict: one parameter, in the dialect `sort` already speaks.**

v5 encodes both group and direction in one Livewire property, `$tableGrouping = "{groupId}:{direction}"`, bound `#[Url(as: 'grouping')]` in the panel layer (`ListRecords.php:42`). Oriel already had a settled way to say "a column with a direction": `sort` uses a leading `-`. Both are composite single parameters and they disagree only on spelling, so the tiebreaker was internal coherence rather than v5 fidelity: `?sort=-name&group=-status` reads one way, and two dialects for one concept in one query string is the worse outcome. It rides `paramName()` for free, so a namespaced table gets `tasks[group]` with no plumbing (ADR-0037 T1).

An explicit empty value is "ungrouped", and it has to be distinguishable from an *absent* parameter, or a table with a `defaultGroup()` could never be turned off. The first implementation read that with `??` and silently restored the default group every time a reader turned grouping off; a test named for the reader's action caught it.

**Choosing a group returns to page 1, and v5 does not.** `packages/tables/src/Concerns/CanGroupRecords.php:32` declares `updatedTableGroupColumn()`, but the property is `$tableGrouping` (`:10`). No property named `tableGroupColumn` exists anywhere in the tree, and there is no generic `updated()` in `packages/tables/src` or `packages/panels/src` to catch it; the sort sibling gets it right with a matched `updatedTableSort()`. So the hook never fires, and a v5 reader who regroups keeps whatever page number they were on while every row beneath them changes. Every other Oriel table control resets the page, and grouping reshuffles the result set more thoroughly than any of them.

**Placement is a divergence, and it is v5's own second variant.** v5 renders the two controls inside a dropdown behind an icon-button trigger by default, and renders the identical pair inline when `groupingSettingsInDropdownOnDesktop()` is off. Oriel ships one placement, the inline one, because it is the shape `OrielTableSortControl` already established for exactly this question and because nesting a listbox inside a menu is two portalled overlays with their own focus models for no behaviour anyone asked for. `groupingSettingsInDropdownOnDesktop()` and `groupRecordsTriggerAction()` are therefore not reproduced.

### D5: collapsible groups

**Verdict: client state, not persisted.**

v5's fold is a plain Alpine array, `groupVisibility` (`packages/tables/resources/js/components/table.js:15`), with no `localStorage`, no `sessionStorage`, and no `Alpine.$persist` anywhere in that file, and no Livewire property behind it. It dies on reload and resets when the reader picks a different group. So the fidelity default is not-persisted, and ADR-0032's opt-in `persistCollapsed()` precedent stays available for a later consumer rather than being spent here.

Oriel's fold stores the **delta** from the server's `collapsedGroupsByDefault()`, which is the discipline `OrielSection` already established: a server-side default change does not leave the client asserting a stale absolute. It fires zero requests, pinned as such.

Two places Oriel goes past v5. A folded run is **removed from the DOM** rather than hidden with `display: none` as `.fi-collapsed` does; both leave the accessibility tree, and removing also stops a folded row's controls holding state. And the fold control is a **button and only a button**: v5 additionally hangs `x-on:click` on the wrapping `<div>` (`index.blade.php:2116`), which carries no role, no tabindex and no key handler, so it is a pointer-only target sitting beside a correct one.

### D6: the interplay matrix

| Cell | v5 | Oriel |
| --- | --- | --- |
| User sort | Group clause first, sort within | Same, plus the same-column click steers the group |
| Selection | Per-group checkbox resolving the group across ALL pages | Per-group checkbox scoped to the run on THIS page; across-pages filed at S/M |
| Reordering | One-directional: grouping stands down in reorder mode, declaring both is legal | Same |
| Summaries | A summary row per group, page-boundary aware | Table-level footer only; per-group filed at M |
| `all` page size | Unaffected, except `groupsOnly()` disables pagination outright | Unaffected; documented as the companion for group-heavy tables |
| Page boundary | Splits, header re-emitted unmarked | Splits, carry-over marked (D2) |
| Columns-layout | Groups, with an invalid `role="list"` child | Refused at construction (see below) |

**Selection** ships page-scoped. v5's version scopes the full filtered query by group key (`HasBulkActions.php:175`) when `selectsCurrentPageOnly()` is false, so a group's checkbox selects across every page. That needs a new server resolution surface which must also agree with ADR-0022's deselected-key tracking in `mode=all`, and it is filed with that size rather than half-built. The page-scoped version costs nothing, because the client already holds the run's keys from the descriptor's count.

**Per-group summaries file at M**, sized honestly rather than squeezed. They need one scoped aggregate per group per page (v5 runs `$group->scopeQuery(...)` per boundary), plus the next-page peek for the trailing row, plus a renderer construct that does not exist: `OrielTableSummary` is a `<tfoot>`, structurally a sibling of `<tbody>`, and a per-group summary is a row *inside* the body. `groupsOnly()` rests on them and files behind them.

**Columns-layout mode is refused at construction**, and not on preference. v5 does group in its content-grid branch, and its header there is a bare `<div>` emitted as a **direct child of the `role="list"` container**, a sibling of the `role="listitem"` records (`index.blade.php:1128`, inside the list opened at `:1063`) — an `aria-required-children` violation, so reproducing it literally is not open to us under the accessibility half of the parity doctrine. Doing it correctly means a heading plus a nested list per group, which is a second rendering of the whole feature rather than a flag. Refused loudly in the style ADR-0034 L1 already uses for `reorderableColumns()`.

### D7: the demo and the fixtures

The projects table declares two groups and **no** `defaultGroup()`, so it opens ungrouped and grouping is something the reader turns on. That is what keeps every browser test written before this session green, and it makes every "grouping is absent" assertion pair naturally with the reader turning it on.

`status` is a plain column and `owner.name` is a relation path, so one demo carries both halves of D3. The tasks relation manager gets a third group on the boolean `done`, with `getTitleFromRecordUsing()` turning 0 and 1 into "Outstanding" and "Completed" — which is also the clearest demonstration of D1, since that closure runs on the server by construction. It is the one table that can both group and reorder, so it is where the legality cell is pinned. No database change was needed: every group reads a column that already existed.

One fixture, `nodes/table-record-groups.json`, pre-flagged and additive. No frozen fixture was touched, and the protocol schema needed no edit at all, since `props` is an open object.

## Inert or broken v5 controls not reproduced

The a11y streak ended at twenty-five in ADR-0057 and moves only on real findings. This record adds **three defects** rather than inert controls, which is a different category and counted separately:

1. `updatedTableGroupColumn()` against a `$tableGrouping` property — the page never resets on a group change (D4).
2. `getRelationshipName()`'s unguarded string split — a dotted path over a non-relation throws, while the same class guards the same question correctly elsewhere (D3).
3. The title-keyed boundary and fold — distinct groups with the same rendered title merge (D1).

And **two controls** not reproduced with reasons: `groupingSettingsInDropdownOnDesktop()` and `groupRecordsTriggerAction()`, both placement customisation for a toolbar that has one placement here (D4). `getDescriptionUsing()` is not counted, being a deprecated alias v5 itself directs away from.

## Consequences

- Three new wire keys on the table node, all additive and all minimised away when absent. No protocol change.
- One new value object (`Group`) and one new concern (`CanGroupRecords`), following the ADR-0016 placement rules.
- Two new internal renderer components, neither registered nor exported.
- Six new translation keys, three of which interpolate `:title` client-side because a page of identically-announced controls is unusable.
- The `SortExpression` and `OrderExpression` seams are untouched.
- Filed with sizes: per-group summary rows (M), across-all-pages group selection (S/M), `groupsOnly()` (behind the summaries), `date()` grouping (behind a display-format decision), and columns-layout grouping (refused, with the correct shape named).

## Amendment 2026-09-23: per-group summaries ship, and D6's pricing of them was wrong about v5 (ADR-0097 D3)

D6 filed per-group summaries at M on the reading that they "need one scoped aggregate per group per page (v5 runs `$group->scopeQuery(...)` per boundary)". Re-derived at v5.8.4 (`168ecae`), that misread v5. `index.blade.php:212-214` runs ONE grouped query up front, `getTableSummarySelectedState()` over the filtered query with `$group->groupQuery()` applied (`CanSummarizeRecords.php:85-203`), and the per-boundary `scopeQuery()` only builds a builder that a summarizer queries on its own when it is not combinable (`Summarizer.php:74-168`). So the cost is one query for every combinable summarizer however many groups there are, which is what ADR-0095 recorded as the crux and what ADR-0097 D3 ships: the D6 matrix's "Summaries" row now reads the same on both sides, a summary row per group, page-boundary aware (a group continuing onto the next page shows its row where it ends, v5's `shouldRenderTrailingGroupedTableSummary()`). The renderer construct D6 said did not exist was a lift, not an invention: the footer's row became a shared component the body draws after each run. `groupsOnly()` stays filed; it is now unblocked rather than blocked.

## Amendment 2026-09-23: the group checkbox selects its whole group, and groupsOnly() ships (ADR-0098)

D6's matrix filed across-all-pages group selection as needing "a new server resolution surface which must also agree with ADR-0022's deselected-key tracking in `mode=all`". Re-derived at v5.8.4 (`168ecae`), v5 needs neither: its group checkbox carries the group's keys (`Concerns/HasBulkActions.php:136-206`, `index.blade.php:2164`) and writes them into the same two sets ADR-0022's modes already are (`table.js:143-178`). ADR-0098 D1 does the same, so the D6 "Selection" row now reads the same on both sides, a per-group checkbox resolving the group across ALL pages, with `selectCurrentPageOnly()` as v5's own opt-out. The page scope D6 shipped was reversed at checkpoint (ADR-0098 D3, BREAKING). The "`all` page size" row's `groupsOnly()` cell ships too (ADR-0098 D4): no pagination while a group is active, as in v5, and none of v5's switches when no group is. The three closures D6's consequences filed beside these features, `groupQueryUsing()`, `scopeQueryUsing()` and `scopeQueryByKeyUsing()`, are refused on the ADR-0045 escape-hatch ground `orderQueryUsing()` already rests on.
