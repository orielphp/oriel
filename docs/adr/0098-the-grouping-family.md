# ADR-0098: The grouping family: a whole group from its checkbox, selectGroupsOnly(), and groupsOnly()

Date: 2026-09-23
Status: accepted

The three members that closed the ADR-0058 and ADR-0022 family: the group checkbox selecting its group across every page, `selectGroupsOnly()`, and `groupsOnly()`. Filament v5 re-confirmed at **v5.8.4 (`168ecae`)** by `git ls-remote --tags` and read from a fresh clone at that tag.

## The premise, tested: v5 has no third selection mode

Two records filed the selection members behind a new protocol shape. ADR-0058 D6 filed across-all-pages group selection as needing "a new server resolution surface which must also agree with ADR-0022's deselected-key tracking", and position 3 filed `selectGroupsOnly()` as needing "a THIRD state on the ADR-0022 selection envelope". Both were read off Oriel's page-scoped checkbox. Neither was read off v5's mechanism, and v5's mechanism has no third state.

- **The group checkbox carries the group's keys.** `getGroupedSelectableTableRecordKeys()` scopes the filtered query by the group and plucks every key across every page unless `selectsCurrentPageOnly()` (`packages/tables/src/Concerns/HasBulkActions.php:136-206`), and the view json-encodes the result onto each group checkbox (`packages/tables/resources/views/index.blade.php:2164`).
- **Those keys join the two sets v5 already has.** The checkbox calls `toggleSelectRecords(keys)`, which in tracking mode deletes each key from `deselectedRecords` and otherwise adds it to `selectedRecords` (`packages/tables/resources/js/components/table.js:143-178`). Those two sets are exactly Oriel's `explicit` list and `all` mode's except-list (ADR-0022 D3, D5).
- **`selectGroupsOnly()` is a view flag.** Seven readers, every one in `index.blade.php` and every one a control that selects across groups in one click: the select-all link (`:819`) and the page checkbox in each of its positions (`:934`, `:936`, `:1470`, `:1577`, `:1703`, `:1902`). None in `table.js`, none on the server. The row checkbox does not read it (`:2351`), so it stays.

So the third mode is an option Oriel could choose, not a requirement it inherits. Its shape, derived from the two shipped modes, is `{mode: 'groups', groups: [keys]}` with the search, filters and `group` riding the URL as ADR-0022 D1 already carries them. It does not hold even for `selectGroupsOnly()`, whose row checkboxes stay, and it does not hold for the checkbox beside row checkboxes in general: a reader who ticks a group, ticks one row outside it and unticks one inside it needs `records` and `deselected` beside `groups`, and under all mode a deselected-groups list too. Priced at entry, it would have to be taught to `selectedKeys()`, `selectionMode()` and `envelopeKeys()` (`ResolvesSelection.php`), to reconciliation (`ReconcilesSelection.php`), to the ADR-0050 prefill GET, to both cap sites (`withinSelectionCap()`, `cappedSelectionQuery()`), to every application route's `mode` validation, and to the client's payload, count, cap check and replace. That is the mode growing past the members it serves, which is why it went to the maintainer rather than into the code.

## The checkpoint (2026-09-23, two rounds, three decisions, one re-elected)

Round 1 took the two independent decisions, round 2 the BREAKING one that depended on round 1. Every verdict elected the recommendation. **D2 was asked on a false premise and re-elected.** The question described v5's code as hiding the row checkboxes, repeating position 3's filing; the build's own citation check found that three of the seven sites carry the page checkbox's label (`bulk_select_page`) and that the row checkbox's gate never reads the flag. The maintainer was asked again on the corrected reading and elected the same principle, mirror v5's code, which now keeps the row checkboxes. Recorded because it is the species this project keeps paying for: a sentence in our own records, carried into a checkpoint, about what Filament does.

1. **D1, the mechanism: COMPOSE, v5's own.** Each group descriptor carries the group's selectable keys across every page, and the checkbox writes them into the selection the table already holds. The third mode is filed as the upgrade path, with the shape above, if a consumer's groups ever measure large.
2. **D2, what `selectGroupsOnly()` means: MIRROR v5's CODE**, re-elected on the corrected reading. The page checkbox and the "Select all" offer go; the row and group checkboxes stay. v5's docs say the flag prevents "bulk selection across multiple groups at once" (`tables/docs/04-actions.md:406`); v5 does nothing beyond removing those two controls, and the code was elected over the sentence.
3. **D3, the default scope: ACROSS PAGES, v5's default (BREAKING).** The page-scoped checkbox ADR-0058 D6 shipped changes meaning. `selectCurrentPageOnly()`, which Oriel already shipped under v5's name (ADR-0040 T2), keeps the checkbox on the page and, as in v5, keeps withholding the "Select all" offer.

Four `groupsOnly()` decisions were stated in the round plan as defaults rather than asked, each on doctrine, and none was objected to. They are recorded under D4.

## D1. The group checkbox selects its whole group

**The wire.** A descriptor gains `keys`, the list of every selectable row key the group holds across the whole filtered set, emitted when the table is a `query()` table with selection enabled and without `selectCurrentPageOnly()`. Absent otherwise, so the checkbox covers the rows on the page, which on a `records()` table is every row of the group, since a static source is one page. The renderer's group checkbox reads `keys` when present (`OrielTable.vue` `groupSelectionKeys()`) and hands them to the same `togglePage()` the page checkbox uses: into the explicit list, or out of the except-list in all mode. Its tri-state reads checked once the whole group is selected and indeterminate while only part of it is.

**How the keys are found.** Through the grouped read ADR-0097 D3 built for the summary rows, now shared by all three per-group consumers (`HasSummaries::keyedGroups()`): one grouped query over the filtered set yields each stored value of the group's key with a sample row, and resolving each sample through `Group::resolveKey()` says which stored values each key collects. The rows of the page's groups are then read with a `whereIn` over the keyed rows and keyed in PHP exactly as the page's rows are, with the selectability predicate applied (`HasSelection::withGroupSelectionKeys()`). So the blank group collects NULL and the empty string, and a boolean's false and NULL, as its heading does. v5 scopes with `where(column, key)` (`Grouping/Group.php:395-423`) after `getStringKey()` has folded NULL and the empty string into null, which reads, from the source, as a blank-group checkbox that misses the empty-string rows beyond the page.

**Refused, with the ADR-0097 ground.** On a `query()` table whose checkbox spans pages, a group whose key comes from `getKeyFromRecordUsing()`, or from an accessor on the group column, is refused at render: the group's stored values are found in SQL, and no SQL can run a PHP closure. `selectCurrentPageOnly()` or a `records()` source keeps either. v5 compares the column to the closure's key and selects the wrong rows. No playground table declares either shape.

**The ceiling, marked in code.** Every render of such a table ships the keys of the groups on its page and hydrates their rows, which is v5's cost; v5 also runs one pluck per group header. A `ponytail:` note in `withGroupSelectionKeys()` names the third mode as the upgrade.

**Resolution is unchanged.** A group's keys post through the explicit envelope, and `selectedKeys()` holds them to the search, the filters and the predicate the way it holds any claimed list (ADR-0050 D1), so a key the server sent can only act if it still matches.

## D2. `selectGroupsOnly()`

A setter on `HasSelection`, emitted as `selectGroupsOnly: true` only while selection is enabled. The renderer removes the page checkbox, in the header and in the columns-layout header alike, and the banner's "Select all" offer (`hasPageCheckbox`); the row and group checkboxes stay, and the header keeps its empty selection cell so the column still lines up. It is accepted on a table without `groups()`, as v5 accepts it: the flag still removes the page-wide controls there, so it is not inert. (The first build refused that case on the false premise that the flag left nothing to select with, and hid the row checkboxes; both were reverted with the corrected verdict.)

## D3. BREAKING: the default scope

Measured before the vote and paid in full: one browser test rewritten (`OrielTableGroupingTest.php`, which pinned the page scope and now pins twelve selected with ten on screen, page 2's two already ticked, and the archive post carrying all twelve keys), one docs sentence (`11-grouping.md`), ADR-0058 D6's selection row and one renderer comment. Zero fixtures, because `keys` rides only `query()` tables and every fixture is built from `records()`, and zero envelope change. Migration for a table that wants the old behaviour: `selectCurrentPageOnly()`.

## D4. `groupsOnly()`

- **It applies while a group is active**, which is where v5's view gates it (`index.blade.php:105`, `$isGroupsOnly() && $group`). v5's query side reads the flag alone: pagination (`Table/Concerns/CanPaginateRecords.php:134`), sorting (`Concerns/CanSortRecords.php:80`) and eager loading (`Concerns/HasRecords.php:47`) all switch off whether or not a group is active, so a v5 reader who ungroups gets every record, unpaginated and unsorted. Here an ungrouped table is an ordinary one. Reorder mode stands grouping down, so it stands `groupsOnly()` down with it.
- **No record is fetched.** The descriptors come from the shared grouped read, one per group across the whole filtered set in the group's own direction, titled and described from each group's sample row; their summaries come from the same plan as ADR-0097 D3's rows, a blank group's two stored values re-read in one scoped query. v5 renders the report by looping every record of the filtered set to find where each group ends. Measured here: four queries for three groups, none of them a page of records.
- **No pager, no sort control, no selection.** One page, as in v5. The reader's sort has no record to order, and v5 ignores it in this mode while still drawing the control; the renderer suppresses it, on the ADR-0055 D5 reorder precedent. Selection is off, as v5 switches it off (`index.blade.php:115`): no checkbox column and no descriptor keys.
- **The row's heading is the title alone** (`index.blade.php:2120`), rendered as the row's own `<th scope="row">`, which v5's heading cell also is (`components/summary/row.blade.php:112-118`). The heading keeps ADR-0034 S4b's span over the leading unsummarized columns, so every total sits under its own column header, measured to the pixel in both modes. v5's row drops the group's column from its cells and prepends the heading with no matching header cell (`components/summary/row.blade.php:22-26`); read from the view rather than measured in a browser, that shifts its cells off their headers unless the group's column is the first one displayed, and its own docs example groups by a column it does not display.
- **Refused without `groups()` or without a summarized column**, where v5 renders a table body with nothing in it.

## A defect found on the way, fixed red-first and committed on its own

Laravel's global `ConvertEmptyStringsToNull` cleans the query bag as well as the body (`TransformsRequest::clean()`), so the client's `group=` reached the table as a present key holding null, and `requestedGrouping()` read that as an absent parameter and restored the default group. So on any table with a `defaultGroup()`, under the default middleware stack, a reader could never turn grouping off. ADR-0058 D4's own test ran without the middleware, and no playground table declared a default group until the report demo did, which is where it was found. The key's presence is now the signal (`b1cd9f9`), pinned on both layers: a core test that runs the real middleware first, and the playground's feature and browser tests turning the report's grouping off.

## Rule 6, against the transport

The group checkbox changes client state only. Its writes ride the existing bulk POST, the CSRF-bearing path ADR-0019 built, carrying the unchanged explicit envelope. That seam was clicked live on `https://oriel-playground.test/oriel-group-report`: the group checkbox selected all six active projects with five on screen, and Archive posted them. The controller's own toast ("6 projects archived") came back, which a 419 would have stopped in middleware before the controller ran. The demo endpoint writes nothing. The database was read before and after (projects by status 6, 5, 1 and the latest `updated_at` unchanged), so there was nothing to restore. `groupsOnly()` is a GET render.

## Fixtures: two additions, pre-flagged, from the builder's output

`nodes/table-groups-only.json` (the ADR-0097 members table with a bulk action and `groupsOnly()`: no rows, no pagination, no sort, three descriptors carrying title-headed summaries, the total footer) and `nodes/table-select-groups-only.json` (the ADR-0058 members table with a bulk action and `selectGroupsOnly()`). Both were written from `builtOutput()`, and each has a parity-marked docs snippet. `keys` appears in neither, by construction. No existing fixture moved: `tests/BuilderParityTest.php` passed its 327 prior cases unchanged beside the two new ones. The selection envelope is byte-identical, which is D1's point.

## Inert or broken v5 controls not reproduced

Five findings, counted as defects rather than inert controls. The four marked "read" come from source and were not executed against a v5 install.

1. `groupsOnly()`'s query side reads the flag alone (D4).
2. `groupsOnly()`'s row shifts its cells off their headers unless the group's column is displayed first (D4, read).
3. `scopeQueryByKey()` reads the blank group as NULL alone (D1, read).
4. `scopeQueryByKey()` compares the column to a key closure's key (D1, read).
5. `selectGroupsOnly()`'s docs promise a restriction v5 implements only as far as removing two controls (D2, read).

And the three closures ADR-0058 filed beside these features, `groupQueryUsing()`, `scopeQueryUsing()` and `scopeQueryByKeyUsing()`, are refused on the ADR-0045 escape-hatch ground `orderQueryUsing()` already rests on: each hands an author a builder, and the case they exist for, a key the stored value cannot give, is the case refused on a `query()` table above.

## Observed and filed, not fixed

Oriel paints no fill on a selected record row, where v5 binds `fi-selected` on every ticked row (`index.blade.php`, the record row's class binding). It predates this record and matters most for a group checkbox that selects rows the reader cannot see, where the banner count is the only cue beyond the checkboxes on screen. A `bg-muted` fill has already failed axe contrast on this table once (the reorder lift, `OrielTable.vue` `rowClass()`), so it needs its own measured treatment and is filed rather than folded in.

**Shipped 2026-09-23 (ADR-0099 R1):** the fill landed at the stripe's weight with v5's start edge, measured against the muted-foreground pair in both modes.

## The review, and what it changed (2026-09-23)

An adversarial review of this record's diffs ran before the final suites and confirmed seven findings by execution. The load-bearing ones were re-run here before anything was touched, each fix has a test that failed first, and the two recorded limits were reproduced here too. The grouped keys themselves held: in every shape probed they matched the row path, and no probe found a key outside the search, the filters or the predicate reaching a descriptor.

1. **HIGH, fixed: a grouped selectable table crashed on every load when its query joined a table with its own `id`.** Every BelongsToMany relation manager is that shape. The row-key iteration (`HasRecordKey::lazyByRowKey()`) paged by a bare `id`, and Laravel's cursor adds `whereNotNull(id)` even to the first chunk, so the pivot join made it ambiguous. It predates this record on the predicate paths (`matchingKeys()` with `checkIfRecordIsSelectableUsing()`); D1 moved it onto every render. It now pages by the qualified key.
2. **MEDIUM, fixed: a duplicates-allowed manager crashed once the page's groups held more than 1000 pivot rows.** The relation manager moves the pivot key's alias off each model onto the pivot relation after the query runs (`RelationManager::pivotQuery()`), and `lazyById()` reads its cursor off the model. Also older than this record. A declared row key now pages in the key's own order instead, which its uniqueness keeps stable.
3. **MEDIUM, fixed: at a cap of one, a group click selected the whole group, which the server then refused.** v5 draws no group checkbox there (`index.blade.php:2159`), and now neither does Oriel.
4. **LOW, fixed: a group larger than the remaining cap drew a checkbox that was neither disabled nor labelled.** It is disabled now, with the cap message as its name and tooltip, as the page and row checkboxes already were. v5 disables it and says nothing.
5. **MEDIUM, fixed: `groupsOnly()` dropped a group whose summaries all came out empty.** The renderer draws a `groupsOnly()` row from its summary, and an empty summary was omitted. Every row now names each summarized column, empty where nothing came out, so the group keeps its place and its cells keep their columns.
6. **LOW, recorded: a `date()` group can disagree with its own heading about a timestamp that carries an offset.** The grouped read takes the day in the database and the heading takes it in PHP, in the application's timezone, and `keyedGroups()` assumes one stored value keys one way. Reproduced here with `meta.at` values carrying `Z` under `Asia/Colombo`: on page 2 the `2026-03-05` group carried `["3"]` where the row path keys rows 2 and 3 to that day. A column Laravel wrote agrees on both sides. The upgrade is grouping `date()` by the raw stored value, which costs one grouped row per distinct timestamp, so it waits for a consumer and is documented where authors read.
7. **LOW, recorded: the accepted collation limit reaches the heading checkbox.** On a case-insensitive collation the second spelling of a group finds no records beyond the page and draws no checkbox, reproduced here with SQLite `NOCASE`. The docs sentence recording the limit now says so.

Refuted: grouping by `pivot.role`, which was already refused as unsortable before this record, and a HasManyThrough manager, which `RelationManager` refuses outright. Clean, among others: a `withCount` alias, a JSON boolean, a backed-enum cast, a prefixed connection, the trashed filter in all three states, the predicate with a search, pivot keys under duplicates re-checked by `selectedKeys()`, `groupsOnly()` order, counts and summaries against the row path in both directions, a `using()` summarizer under `groupsOnly()`, and saved views capturing the emptied `group`.

## Consequences

- `Record grouping` and `Bulk selection and processing limits` reach `full`. Dashboard 255 · 162/17/11/24/16/25 to 255 · 164/15/11/24/16/25, gap 28 to 26.
- Two new wire keys, `keys` on a group descriptor and the table-level `groupsOnly`, plus the `selectGroupsOnly` flag; all additive and minimised away when absent. No protocol schema change.
- The grouped read is now shared by the summary rows, the group checkbox and `groupsOnly()`, run once per render when any of them needs it.
- The playground gains `/oriel-group-report`, a report and a whole-group selection over one shared factory, which is also the archive route's.
