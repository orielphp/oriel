# ADR-0038: Query composition and path honesty

Status: accepted

Date: 2026-07-26

## Context

Bundle 1 of the second parity roadmap, and it is deliberately first because it builds no new surface. It closes two defects the roadmap filed against work already shipped, and it answers a third question nobody had filed at all.

The two filed defects came from the same place: the database-notifications reader (ADR-0035 N5). That demo is the first table Oriel ever pointed at a relation it did not construct itself, and at a payload that lives inside a JSON column, and each of those exposed a hole.

1. **Base-order composition.** `serializeQuery()` appended its `orderBy`. Laravel's own `notifications()` relation applies `->latest()`, so the reader's chosen sort arrived behind an `ORDER BY` that was already total, making it a tiebreaker that never broke a tie. The header flipped, the arrow moved, the rows did not. The reader worked around it by stripping the relation bare with `reorder()`, and the workaround's own comment recorded that every other playground table hands over an unordered builder for the same reason.
2. **Path honesty.** Dot-path column keys (ADR-0035 amendment DB2) decide whether a path is queryable by INFERRING from the head segment's cast. The inference reads `Model::hasCast($head, ['array', 'json', 'object', 'collection'])`, and that can never answer for a class cast.

The third question is the one this record cares most about. Search appends an OR set across the searchable columns. If that set is not wrapped in a closure group before it reaches the caller's query, `where(scope)->orWhere(a)->orWhere(b)` compiles to `scope OR a OR b`, and an active search on a SCOPED table returns rows from outside the scope. The notifications reader is scoped to one notifiable. A resource over a tenant is scoped to one tenant. A relation manager is scoped to its parent. So the question is not academic: if the group were missing, search would be a cross-tenant read primitive. It was audited before anything else in this session.

### Today's behaviour, measured

Read from a throwaway test rather than from the source, because the source is what produced the defect:

- **Ordering.** A table over `Model::query()->latest()` with one `sortable()` column and `?sort=name` emitted `order by "created_at" desc, "name" asc` and returned rows in `created_at` order. The clicked sort had no observable effect.
- **Cast inference.** A model casting `payload` with `AsArrayObject::class`, column `payload.title` marked `sortable()->searchable()`, threw `InvalidArgumentException: The column [payload.title] is a path over [payload], which … does not cast as JSON`. So the failure mode was never a silent no-op or wrong SQL: it was a loud, and WRONG, refusal of a legitimate JSON column.
- **Search grouping.** A table over `Model::query()->where('tenant_id', 1)` with `?search=Ada` emitted `select * from "…" where "tenant_id" = 1 and ("name" like '%Ada%' or "id" like '%Ada%')` and returned only the in-scope match, while an identically named row in tenant 2 stayed out. **The group is already there.** There is no leak, and there never was.

### Research decay: Filament v5 and Laravel, re-verified

Re-verified against current 5.x source on 2026-07-26, per the doctrine, rather than inherited from ADR-0011 or ADR-0035.

**v5 appends too, and has no general secondary sort.** `Filament\Tables\Concerns\CanSortRecords::applySortingToTableQuery()` resolves the sortable column and calls `$column->applySort($query, $direction)`, which is an `orderBy`. It never calls `reorder()`. A v5 table over a pre-ordered query therefore has the same dead header Oriel had. The one ordering concept v5 does own is `hasDefaultKeySort()` (default true), which appends `orderBy($model->getQualifiedKeyName(), $direction)` unless an existing order already targets the key column, purely so pagination is deterministic. That is a tiebreaker for stability, not an author-facing secondary sort.

**v5's `defaultSort()` takes one column.** `Filament\Tables\Table\Concerns\CanSortRecords::defaultSort(string | Closure | null $column, string | Closure | null $direction = 'asc')`, read back through `getDefaultSort(Builder $query, string $direction): string | Builder | null`. There is no multi-pair form; the closure returning a builder is how a v5 author states a composite default order.

**v5 does not sniff casts at all.** `Filament\Tables\Columns\Concerns\InteractsWithTableQuery::getJsonSafeColumnName()` rewrites every dot after the table-name prefix to `->`, unconditionally, and both `applySort()` and `applySearchConstraint()` route through it. Relationship-versus-column is decided by `hasRelationship($query->getModel())`, never by a cast. So v5 would happily compile `payload->title` for the case Oriel refused, and would equally happily compile a typo into valid SQL over a column that does not exist.

**v5 groups its search.** `CanSearchRecords` wraps both the column search and the global search in `$query->where(function (Builder $query) …)` before appending, with an `$isFirst` flag choosing `where` versus `orWhere` inside the group. Oriel's shape matches.

**Laravel.** `Query\Builder::reorder()` nulls `orders` and `unionOrders` and clears both binding buckets, then applies one `orderBy` if given a column; Eloquent does not override it. `isJsonCastable()` matches exactly nine literal cast names (`array`, `json`, `json:unicode`, `object`, `collection`, and the four `encrypted:` variants), and `getCastType()` returns the raw class string for anything `class_exists()` accepts, so `AsArrayObject`, `AsCollection`, and every application `Castable` are structurally invisible to any name-based check: they are detected only by `isClassCastable()`. `Grammar::isJsonSelector()` fires on any column string containing `->`, and all four shipped grammars implement `wrapJsonSelector()` (MySQL `json_unquote(json_extract(…))`, SQLite `json_extract(…)`, SQL Server `json_value(…)`, Postgres an arrow chain); the base `Illuminate\Database\Grammar::wrapJsonSelector()` throws `RuntimeException('This database engine does not support JSON operations.')`. And `Eloquent\Builder::where(Closure)` hands the closure a fresh `newQueryWithoutRelationships()` and lifts only its wheres, eager loads, and removed scopes into the parent — which decides S2 below.

## Decision

### O1: The table owns its ordering (BREAKING)

An active sort now REPLACES the base query's ordering. `applyOrder()` calls `reorder()` before stating the table's own order.

The precise contract, because the interesting part is the boundary:

- The table takes ownership whenever it resolves an order at all, whether from a clicked header or from a declared `defaultSort()`. Both reorder.
- A table that resolves NO order — no `defaultSort()`, and no request sort naming a `sortable()` column — does not touch the builder's ordering. A pre-ordered relation handed to a bare table still renders in its own order.

The second half is what makes the first safe. "The table owns ordering" would otherwise mean "Oriel silently discards your scope's `orderBy`", which is a worse defect than the one being fixed. Stated as it is, the author has a way to keep base ordering (declare no sort) and a way to override it (declare one), and neither requires knowing anything about `reorder()`.

**This is a deliberate divergence from v5, recorded per the doctrine.** v5 appends. Parity is the floor, not the ceiling: a clicked header that provably does nothing is not behaviour worth mirroring, and v5's own `defaultKeySort` shows it already accepts that the table gets to add ordering the author did not ask for. The divergence is one-directional and safe to reverse: an author who wants v5's exact composition can express it as a declared secondary (O2) instead of as a base-query order.

**Why not the alternatives.** Prepending, with the base order kept as a tiebreaker, keeps a scope's intent alive and looks gentler, but a base `->latest()` over a near-unique timestamp is dead weight in the tail, every declared order grows the SQL, and the author still cannot predict how many clauses reach the driver. A per-table switch defaulting to today's behaviour is purely additive and was rejected because it preserves the broken default: every table over a pre-ordered relation would keep needing either the switch or the `reorder()` workaround, which is the state this record exists to leave.

### O2: `defaultSort()` states a composite order, and a click composes with it

`defaultSort()` accepts a map of column to direction beside its existing single-column form:

```php
->defaultSort('name')                                        // unchanged
->defaultSort('read_at', 'asc')                              // unchanged
->defaultSort(['read_at' => 'asc', 'created_at' => 'desc'])  // new
```

A map rather than a list of pairs, because a column cannot be ordered twice and the key enforces that for free. Passing a direction beside a map is refused, an empty map is refused, and a list (integer keys) is refused with a message naming the map form. Every direction is validated at build time, and every named column must be a declared column — the guard now covers the tiebreakers, not just the primary, because a tiebreaker naming an undeclared column would order by something the reader cannot see.

**The composition rule.** The resolved order is: the resolved sort first, then every declared pair whose column the sort did not already name, in declaration order.

- No request sort: the declared pairs, in order. `['read_at' => 'asc', 'created_at' => 'desc']` is "unread first, newest within".
- A clicked column: the click takes the primary slot, and the declared pairs stay behind it as tiebreakers. Sorting the notifications inbox by read state still lists newest first inside each group.

A clicked column that names a declared pair drops that pair rather than contradicting it.

**The secondary is not user state.** Only the primary reaches the wire, as the existing `sort` prop, and only the primary has a header affordance. A secondary has no URL parameter, no control, and nothing new for the renderer to draw. That keeps the ADR-0037 namespaced `sort` parameter exactly as it was: one parameter, one value, whether or not a table declares tiebreakers.

The v5 closure form (`defaultSort(fn ($query) => …)`) is NOT built. It would be a request-time closure (ADR-0030's category) whose return value is a builder, so it needs its own evaluation and refusal rules; the map covers the case that motivated this record. Filed rather than half-built.

### P1: `jsonPath()` declares a JSON head, and declares nothing else

`Column::jsonPath(bool $condition = true)` declares that a dot-path key's head is a JSON column, so the path compiles to the arrow form regardless of cast.

**Contract over sniffing, because sniffing cannot be fixed.** The inference stays the default, so nothing that works today changes, and it stays exactly as narrow as it was: widening the cast-name list is not a smaller version of this feature, it is a fantasy, because `getCastType()` returns a class string for every `Castable` and no list of names will ever match one.

What the declaration does NOT relax:

- **A relation path stays refused.** A relation needs a join strategy; `owner->name` would reach the driver as perfectly valid SQL over a column that does not exist. With `jsonPath()` declared, a head that `Model::isRelation()` recognises is refused with a message saying so, which is a different failure from the cast refusal and names a different fix.
- **Summarizing a path stays refused.** `AggregateExpression::identifier()` owns that, and a JSON aggregate answers differently per driver (SQLite's `json_extract` returns the raw value where MySQL's is wrapped in `json_unquote`).
- **A key with no path refuses the flag outright.** There is nothing to compile, so the flag would be a no-op, and a silent no-op on a query surface is worse than a loud construction failure.

It is a plain `bool`, not `bool|Closure`: it is consulted while composing SQL, not while serializing props. It never reaches the wire, because only the query cares which SQL a key compiles to — so the renderer sees nothing and no fixture moves.

**Driver behaviour is Laravel's, unwrapped.** Oriel adds no driver pre-check. All four shipped grammars compile `->`; anything else throws Laravel's own `RuntimeException` about JSON operations, which names the cause better than a guess made one layer up could.

**Why not an interface a `Castable` implements.** It reads elegant and it misses the reported case entirely: `AsArrayObject` and `AsCollection` are framework classes an application cannot make implement anything. It would also be a second mechanism for one need, needing its own precedence rule against the flag.

### S1: The scoping guarantee is PINNED, not fixed

The audit found no defect. Search already wraps its OR set in `$query->where(function (Builder $builder) …)`, and filters apply single `where`/`whereIn`/`whereNull` clauses that cannot escape a constrained query. So the deliverable here is not a fix but a guarantee that cannot regress:

- An active search on a query constrained by a base `where` returns nothing outside the constraint, with two positive controls (the term matches inside the scope, and the excluded rows are reachable once the scope is removed).
- The compiled SQL keeps the constraint and the group in that relationship: `where "tenant_id" = 1 and (…)`, with nothing OR-ing past it.
- The same for filters, for a search and filter together, for a `multiple()` filter's `whereIn`, and for the ADR-0022 `mode=all` resolution twin — which inherits it structurally, because `filteredQuery()` is the one applier both rendering and bulk resolution run.
- On a real scoped query too, not only a synthetic one: the notifications inbox pins that a term matching another notifiable's row returns only this reader's match, on the read path and through a `mode=all` bulk mark.

This is stated as a guarantee rather than an implementation detail because applications rely on it: a table's `query()` is frequently the security boundary, and "search cannot widen it" is part of what makes that boundary meaningful. It is documented where search is documented for the same reason.

### S2: An author's filter closure keeps the real builder

A custom `Filter::query()` closure receives the table's builder directly, so an author's own bare `orWhere` inside it could escape the base scope. Oriel does not wrap it, and the reason is measured rather than aesthetic: `Eloquent\Builder::where(Closure)` hands the closure a fresh `newQueryWithoutRelationships()` and lifts only its wheres into the parent, so wrapping would SILENTLY DISCARD any `orderBy`, `join`, `select`, or `limit` an existing filter closure applies. Trading a documented author responsibility for a silent loss of clauses is a worse bargain, and v5 passes the builder raw for the same practical reason. The requirement is documented beside the closure filter instead: group your own OR set.

## Consequences

**The breaking change, and who feels it.** Any table whose `query()` carries an `ORDER BY` and which also states a sort will produce different SQL and different row order. That is the point of the change; it is called out because it is observable. Nothing in the core suite or the playground broke, because every existing table either handed over an unordered builder or worked around the composition by hand.

**Migration.** Delete `->reorder()` workarounds. A table that WANTS the old composition states the base order as declared tiebreakers instead: `->defaultSort(['clicked_thing' => 'asc', 'created_at' => 'desc'])`.

**The inbox now says what it wanted.** `NotificationsTable::query()` hands over Laravel's relation untouched, `->latest()` and all, and the table declares `defaultSort(['read_at' => 'asc', 'created_at' => 'desc'])`. Both workarounds are gone from the demo readers copy from.

**And what it still cannot say, found in the visual review.** A tiebreaker breaks a tie, so `created_at desc` reaches every unread row (they all tie on a null `read_at`) and never the read ones (their `read_at` values differ, so the primary is already total there). The read group therefore lists earliest-read first, not newest-received first. "Unread first, then newest received throughout" needs ordering by an EXPRESSION (`read_at IS NULL`), which no column-based sort can express — v5's cannot either — so it is filed as an open question rather than faked. The demo's comment, the docs, and a Feature pin all state the real semantics instead of the aspirational ones.

**One applier, still.** Ordering lives beside search and filters as a returning applier, and stays deliberately outside `filteredQuery()` (ADR-0022 D2 excludes sort and pagination from resolution), so `matchingKeys()` and the summary rows inherit whatever ships without a parallel path to drift.

**The renderer did not change.** No new prop, no changed prop, no fixture touched. Both halves of this record are query-side by construction, which is the same composition invariant ADR-0029 and ADR-0035 recorded.

## Amendments to earlier records

### ADR-0011 (Tables v1), amendment 2026-07-26

D2 said the table "applies the whitelisted sort and the pagination bounds to the builder". It did so by appending, and this record replaces that with the O1 contract: an active sort reorders first, and a table stating no order leaves the builder's ordering alone. D3's whitelist is untouched — a request sort still has to name a `sortable()` column, and one that does not still falls back to the declared order, which is now a composite one. The single `sort` URL parameter recorded in D1 is also untouched: a secondary never reaches the URL.

### ADR-0035 (Notifications breadth), DB2 amendment 2026-07-26

The dot-path amendment recorded that "a custom cast class (`AsArrayObject`, `AsCollection`, an application's own `Castable`) is deliberately NOT recognised", on the reasoning that accepting them would mean "maintaining a list of everything that happens to serialize as JSON". The reasoning was right and the conclusion was half a feature: the answer is not a longer list but an author declaration, which is P1. Inference stays the default and its refusal message now names `jsonPath()` instead of telling an author with a legitimate JSON column to go sort something else.

### ADR-0012 (Search and filter resolution), amendment 2026-07-26

D2's "combined with OR across the searchable columns" is promoted from an implementation note to a stated guarantee: the OR set is grouped before it is appended, so it cannot widen a constrained base query. S1 records the pins. This is not a behaviour change; it is a claim Oriel now makes on purpose and tests.

## Alternatives weighed

Recorded above at each decision: prepending versus replacing versus a per-table switch (O1); a `Castable` interface versus a column declaration versus both (P1); wrapping an author's filter closure versus documenting the requirement (S2). The one alternative with no home above is doing nothing about O1 and documenting the `reorder()` workaround instead. It was rejected because the workaround has to be applied by every author who ever hands Oriel a relation, and Laravel's own `notifications()` relation is one — a default that requires a workaround to be usable is a defect with documentation, not a design.

## Amendment 2026-09-24: O1 and a source the table cannot hold (ADR-0100 D3)

O1 stands for every source the table can order. The position-8 sitting elected v5's `records(Closure)` ("Port v5's records(Closure) (Recommended)"), and a closure that fetches one page from a remote source cannot be ordered by a table that never holds the rest of it. So for that source only, the table owns the STATE (the reader's sort, search and filters, validated against what it declares) and the closure APPLIES it, as v5's closure does with its eight injections. Filed at M; nothing about the query path changes.

## Amendment 2026-09-24, later the same day: the closure source BUILT (ADR-0102)

The amendment above filed the narrowing, and ADR-0102 built it. O1 now reads in two halves. For every source the table can hold, a query and a `records()` array, the table owns the ordering, exactly as before. For a `records()` closure the table owns the STATE and the closure APPLIES it: the reader's sort, search, column searches, filters, page and page size are resolved by the same resolvers the query path uses and bounded by the same ADR-0011 D3 clamps (`resolveSort()`, `resolvePage()`, `resolvePageOption()`, `resolveFilters()`, `resolveSearchTerm()`, `resolveColumnSearches()`), and the closure receives them under v5's eight names (`src/Schema/Components/Table.php`, `resolveDataSource()`).

Two consequences for this record's own decisions. O1's second half, that a table resolving no order leaves the source's order alone, holds for a closure unchanged: it receives `null` for both sort arguments and returns its rows in its own order. O2's composite order does not transfer, because a closure receives one column and one direction: a `defaultSort()` naming more than one plain column is refused on a closure table rather than truncated to its primary, and `defaultKeySort()`, which appends the key to a builder, applies to nothing there. The declared default does reach the closure, where v5 passes it `null` until the reader clicks, because the wire reports the declared primary as the active header (O2) and the rows must agree with it.

## Amendment 2026-10-27: a path sort attribute, the table's qualifier and the JSON collation

The consumer trial's large list draws each custom field as a column keyed by a name that is no attribute, its cell from `state()`, while the value lives at `<table>.values->'$.<slug>'`. The trial consumer orders that column with `<table>.values->'$.<slug>' COLLATE utf8mb4_unicode_ci`. Four changes let Oriel say the same through the existing composition, with no new vocabulary.

1. **`jsonPath()` vouches for a path sort attribute.** The declaration covered only the column's own key. It now covers every dot path the column puts in a query, its key and its `sortable([...])` attributes, so `TextColumn::make('c_field')->state(...)->sortable(['values.field'])->jsonPath()` sorts by the path. The "has no path" refusal moves from the setter to the column's serialization, because whether a path exists now depends on two calls in either order; it still fails loudly on every surface, a `records()` table included.
2. **The JSON column carries the model's table.** `qualifyPathForQuery()` returned `values->field`, which a joined table, or a select alias of the same name, makes ambiguous. The trial consumer's list query does both (it selects `... AS 'values'` and joins `users`), and MySQL refused the order with error 1052. A JSON path now compiles to `<table>.values->field` through `Model::qualifyColumn()`, for sort and search alike, and SQLite was shown ambiguous on a join before the change.
3. **A JSON path orders under the connection's collation on MySQL and MariaDB.** An extracted JSON string carries `utf8mb4_bin` there (measured on the trial consumer's MySQL: `COLLATION(JSON_UNQUOTE(JSON_EXTRACT(...)))` is `utf8mb4_bin`, so `Banana` sorted before `apple`), while a text column compares under the connection's collation. A single-path value clause in the order now appends `collate <connection collation>` when the collation is a plain identifier, and leaves it out otherwise rather than quoting it. SQLite and PostgreSQL compare both alike already and are untouched. This changes the order an existing JSON path sort gives on MySQL from case-sensitive to the connection's, which is the comparison its text columns already had.

4. **The sort identifier admits the qualifier.** `OrderExpression::identifier()` admitted `data->title` but not `table.data->title`, so the qualifier of change 2 would have refused every fallback chain over a JSON path; it now admits one optional table qualifier, and a JSON key after an arrow may lead with a digit, since the grammar quotes keys and the trial consumer's field slugs are random word strings. The collated order composes through a new `OrderExpression::collated()`, under the same identifier rule, rather than a raw expression.

**Not built:** a JSON number still orders as text, since the vocabulary has no numeric cast; the trial consumer keeps its numeric and formula field columns unsortable on that ground. **Proof:** `tests/JsonPathSortColumnsTest.php` (SQLite execution, a join that was ambiguous before the qualifier, and the MySQL grammar's SQL through a pretended connection, red before the collation), and the trial consumer's page test on MySQL, where a text field's order over `cherry`, `Banana`, `apple` and a blank equals the order the trial consumer's own sort helper produces in both directions.

## Amendment (2026-10-27): the collation guard

Change 3 appended `collate <connection collation>` directly to the extracted JSON string. That string is utf8mb4, so on a connection configured `charset=utf8, collation=utf8_unicode_ci` (a legacy configuration a trial consumer runs in production) MySQL refused the order with error 1253, `COLLATION 'utf8_unicode_ci' is not valid for CHARACTER SET 'utf8mb4'`. The trial's own tests ran on a utf8mb4 connection and never saw it.

**The guard.** A JSON path now orders by `convert(<path> using <connection charset>) collate <connection collation>`, and only when BOTH keys are configured and both are plain identifiers; otherwise the path orders as the grammar writes it, with no collation. `OrderExpression::collated()` takes the charset and holds it to the same identifier rule as the collation. Converting a utf8mb4 string to utf8 replaces a character outside the Basic Multilingual Plane with `?` for the comparison only; the selected value is untouched, and such a connection could not store that character in a text column either.

**Divergence.** v5 orders a JSON path case-sensitively on MySQL and MariaDB, since it compares the extracted string under `utf8mb4_bin`; Oriel orders it under the connection's collation, as the connection's text columns already order.

**Proof.** `tests/JsonPathSortColumnsTest.php` compiles the order through a pretended MySQL connection for utf8 with utf8_unicode_ci, utf8mb4 with utf8mb4_unicode_ci, a missing charset, a missing collation and a non-identifier of each, red before the change on four of the six. Live, read-only, on a utf8 connection against MySQL 8.4.9 over a derived table of literals: the old form raised 1253 and the new one ordered `A, a, b, C`.
