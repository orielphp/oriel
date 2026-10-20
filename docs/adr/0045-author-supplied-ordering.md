# ADR-0045: Author-supplied ordering

Status: accepted

Date: 2026-07-29

## Context

Bundle 2 of the third parity roadmap, and it completes the model ADR-0038 started. That record fixed which ORDER BY reaches the driver and gave `defaultSort()` a composite form, and then its own visual review found the thing the composite could not say. The consequence paragraph is worth quoting because this record exists to delete it: a tiebreaker breaks a tie, so `created_at desc` reached every unread row (they all tie on a null `read_at`) and never the read ones (their `read_at` values differ), so "unread first, then newest received throughout" needed ordering by an expression and was filed rather than faked.

ADR-0039 filed it, and filed it deliberately as ONE question rather than three. Expression ordering (`read_at IS NULL`, `COALESCE(...)`), `defaultSort()`'s closure form, and `sortable(query: Closure)` are the same question asked from three directions, and answering them piecemeal would have settled it three times and risked three answers. That record also settled the SHAPE before the feature: a bounded expression object in the `AggregateExpression` mould, never composed raw SQL, level 9 with zero suppressions.

This record executes that. The one thing it did not inherit is the assumption that null ordering and null-ness ordering are the same member, which building the founding consumer disproved.

## Research decay: Filament v5 and Laravel, re-verified

Re-verified against v5.6.7 and Laravel 13.19 on 2026-07-29, per the doctrine, rather than inherited from ADR-0038.

**v5 has no bounded vocabulary at all, and that is the honest answer.** Searched `filament/tables` and `filament/support` for `nulls`, `NULLS FIRST`, `NULLS LAST`, `orderByRaw`, `DB::raw`, `orderByCase`: zero matches. There is no `SortDirection` enum, no order value object, and no null-ordering helper anywhere in either package. v5's entire answer to "sort by something computed" is to hand an author the raw Eloquent builder through one of two closures and let them call Laravel's own `orderByRaw()`:

- `Table\Concerns\CanSortRecords::defaultSort(string | Closure | null $column, string | Closure | null $direction = 'asc')`, read back through `getDefaultSort(Builder $query, string $direction): string | Builder | null`. Each call REPLACES; there is no array form and no accumulation of secondary defaults. The closure is injected `direction` and `query` by name-reflection and may return a string, a `Builder` that replaces the query wholesale, or null.
- `Columns\Concerns\CanBeSortable::sortable(bool | array $condition = true, ?Closure $query = null)`. The `query:` name is confirmed. Invoked from `InteractsWithTableQuery::applySort()`, which passes `direction` and `query` by name and DISCARDS the return value: the contract is to mutate the builder by handle.

**Two corrections to ADR-0038's own verified section, both in Oriel's favour.** First, v5 does not purely append. `Concerns\CanSortRecords::applySortingToTableQuery()` applies a clicked column's sort first and then applies a DIFFERING `defaultSort()` behind it, so a clicked sort and a default compose there much as ADR-0038 O2 composes them; what ADR-0038 described as a flat append is really "compose, but with no way to state a secondary except through the single default slot". The O1 divergence stands regardless, because v5 never calls `reorder()` and a pre-ordered base query still demotes the reader's sort. Second, `sortable(['a','b'])` reverses its array relative to the emitted `ORDER BY`, because `applySort()` iterates `array_reverse($this->getSortColumns(...))`. That is a v5 defect and is not mirrored.

**Laravel.** `orderBy()` accepts an `Illuminate\Contracts\Database\Query\Expression` and compiles it through the same `Grammar::wrap()`/`isExpression()` path as every other value, so an expression order needs nothing special. `orderByRaw()` bindings land in the `order` bucket, which `getBindings()` flattens after `where` and `having`, matching clause order. There is no null-ordering helper in the framework at all. `getCountForPagination()` strips `orders` unconditionally via `cloneWithout`, so no order can affect a paginator's total.

**Null-ordering portability, which decides the compilation strategy.** `NULLS FIRST` / `NULLS LAST` is native on SQLite from 3.30.0 and PostgreSQL from 8.3, and does not exist in MySQL, MariaDB, or SQL Server in any released version. SQL Server additionally refuses a bare `col IS NULL` as an ORDER BY expression, because T-SQL restricts predicates to WHERE, HAVING, ON and CHECK, so the short `IS NULL` emulation is not universal either. `CASE WHEN col IS NULL THEN 0 ELSE 1 END` is the only shape that compiles on all five. `COALESCE` is SQL-standard and implemented by all five; `IFNULL` is absent from PostgreSQL and SQL Server, and SQL Server's `ISNULL` derives its result type from its first argument alone rather than by standard type precedence, so the three are not interchangeable even where two of them parse.

## Decision

### O1: The vocabulary, and what it refuses

`Oriel\Oriel\Schema\Support\SortExpression` states an order. It is `final readonly`, immutable and fluent by copy, with a private constructor and named static constructors, mirroring `AggregateExpression`. Four members:

```php
SortExpression::column('name')->descending()
SortExpression::nullness('read_at')                          // and ->nullsLast()
SortExpression::column('due_date')->ascending()->nullsLast()
SortExpression::coalesce('due_date', 'created_at')->ascending()
```

- **`column()`** references one column at a direction. This is what `defaultSort()` already said, and it composes NO SQL: it stays a bare `orderBy('name', 'asc')`.
- **`nullness()`** orders by whether a column is null AND BY NOTHING ELSE. This is the `read_at IS NULL` ADR-0039 named, and it is the member that makes the founding consumer a sentence. Nulls lead unless `nullsLast()` says otherwise, because the missing rows are what an author reaches for this to surface.
- **`nullsFirst()` / `nullsLast()`** place nulls WITHIN a value order.
- **`coalesce()`** falls back across a chain, ordering by the first non-null value.

**`nullness()` and `nullsFirst()` are different questions, and conflating them was this session's one real mistake.** The vocabulary was designed with three members, `nullsFirst()` intended as the answer to "unread first". Building the inbox on it produced `order by case when "read_at" is null then 0 else 1 end asc, "read_at" asc, "created_at" desc`, and that middle clause is total on the read group, so `created_at desc` was back to breaking ties and the read rows were still listed by when they were read. A placement modifier cannot express the founding consumer, because the consumer does not want the value ordered at all. `nullness()` emits the rank and stops. Both members ship, because both questions are real: "unread first, newest throughout" is the first, and "by due date, undated last" is the second.

A direction is REFUSED on a `nullness()` order. There are no values in one to run either way, so `->descending()` would be a silent no-op on a query surface, and the message names `nullsFirst()`/`nullsLast()` instead.

**What the vocabulary refuses, and where to go instead.** No raw SQL strings, no arbitrary function calls, no `CASE` expressions, and no closure that hands an author a builder to put one in. **The escape hatch is your base query, where ADR-0038's composition rules already govern**: order your own builder, declare no sort, and the table leaves your ordering exactly as you wrote it. That is the load-bearing sentence of this design. It is what makes the vocabulary's narrowness affordable rather than limiting, and it is why refusing v5's two closures costs an author nothing they cannot express one layer out.

**This is a deliberate divergence from v5, recorded per the doctrine, and it is a divergence from "no design at all" rather than from a different design.** v5 has nothing here to mirror. Parity is the floor: an escape hatch to `orderByRaw()` on a surface that takes a request parameter is not behaviour worth reproducing when the same need has a bounded shape.

**Why level 9 with zero suppressions is the security posture rather than a style preference.** Ordering is the one Oriel query surface that takes a REQUEST parameter. `?sort=` selects among columns an author marked `sortable()` (ADR-0011 D3) and can never become part of a composed string; what `OrderExpression` composes comes from exactly two places, author-declared column keys and fixed literals, and there is no template parameter and no way to add one. That is what makes "the vocabulary refuses raw SQL" a property rather than a convention. A `mixed` reaching the composer is the failure mode that would break it, and at level 9 with no baseline that is an error rather than a warning. The identifier guard is the second half: a column name that is not a plain identifier or a JSON path is refused loudly rather than escaped into submission, exactly as `AggregateExpression::identifier()` does, and for the same reason (a key that shape means the author asked for something the vocabulary does not express).

### O1a: One portable CASE form on every driver

Null ordering compiles to `case when <value> is null then 0 else 1 end`, ordered ascending, with the two literals swapped to move the nulls. Unconditionally, on all five drivers, with no branch and no runtime version probe.

The alternative was native `NULLS FIRST`/`NULLS LAST` where supported (SQLite 3.30+, Postgres 8.3+) with `CASE` emulation elsewhere. It was rejected as a bad trade: the row order is identical either way, so what per-driver compilation buys is one PostgreSQL query plan that can use a NULLS-aware index, at the cost of a driver branch, a `getServerVersion()` probe for the SQLite floor, and five per-driver SQL assertions instead of one shape. The identifier quoting is the only per-driver difference that remains, and the grammar owns it.

`COALESCE` needs no such decision: it is standard and universal, and `IFNULL`/`ISNULL` are deliberately not used.

### O2: Three author surfaces, one mechanism

`defaultSort()` accepts an expression, alone or as a bare member of its composite array beside plain pairs:

```php
->defaultSort(SortExpression::coalesce('due_date', 'created_at')->ascending())
->defaultSort([SortExpression::nullness('read_at'), 'created_at' => 'desc'])
```

A `SortExpression` carries its own column, so it stands on its own rather than under a key, and an expression passed under a string key is refused for saying the same thing twice. The map form's "a column cannot be ordered twice" property was free from the key and is now an explicit guard across every member's primary column.

`sortable(sortUsing:)` is the per-column override. The closure receives the resolved `direction` and RETURNS a `SortExpression`; it never sees the builder.

**Two divergences here, both deliberate.** The parameter is named `sortUsing:` rather than v5's `query:`, because a parameter named `query` that never receives a query is a trap the docs would have to keep apologising for, and `sortUsing` matches the `*Using` convention Oriel already runs (`formatStateUsing`, `getStateUsing`, `updateStateUsing`). And the contract is return-an-expression rather than mutate-the-builder, because a closure holding the builder is raw SQL with extra steps and the bounded object is the point.

**Precedence between the two.** A PLAIN column reference defers to that column's own `sortUsing()`, so ordering by a column means the same thing whether a reader clicked it or a `defaultSort()` named it — which is v5's behaviour, since its default-sort string path routes through the column's `applySort()` too. An expression carrying null ordering, null-ness, or a chain states the order literally and is used verbatim. That split is what lets a table override a column's own definition when it needs to.

**THE COMPOSITION SEAM IS PARAMETERIZED, NOT FORKED.** Every order the table resolves is a `SortExpression`, including the plain column/direction pair, so there is no second path for an expression to drift down. `applyOrder()` reorders once and loops once, and the ADR-0038 O2 rules hold unchanged: a clicked sort still replaces the primary, a declared secondary still tiebreaks behind it, a clicked column still drops the declared member that names it, and an expression default composes exactly as a plain one does. The entire ADR-0038 pin matrix passed untouched, which is the evidence for that claim rather than the claim itself.

**The wire is unchanged.** `sort` stays one column and one direction. It is now resolved SEPARATELY from the clauses rather than derived from them, so a reader's click reports the column they clicked even when that column's `sortUsing()` returns a chain over something else, and an expression's shape never reaches the renderer. No prop added, no prop changed, no fixture touched.

### O3: Ordering cannot affect resolution, and that is structural

ADR-0022 D2 excludes sort and pagination from resolution. Verified rather than assumed, because the question was whether an expression order could break it:

- `filteredQuery()` reaches the builder through `searchedAndFilteredQuery()`, which applies search and filters. `applyOrder()` has exactly one caller, `serializeQuery()`. Ordering is not omitted from resolution by convention; it is absent from the code path.
- `matchingKeys()` is a set operation on that builder: it plucks the key column, or under the ADR-0040 S2 predicate iterates `lazyById()`, which imposes its own id ordering regardless.
- The survivor computation returns SUBMITTED order by construction. `ReconcilesSelection::survivingKeys()` intersects against a flipped lookup and then walks the client's key list, so query order never reaches it. The ADR-0040 S2 predicate path is a filter over that set and is equally order-independent.
- And `getCountForPagination()` strips orders, so `pagination.total` cannot diverge either.

So the answer to "can ordering affect resolution semantics" is no, and the pin asserts that: `filteredQuery()` on the real inbox carries the BASE query's own `->latest()` (correctly, since ADR-0038 O1 gives the table ownership only when it resolves an order, and resolution never does) and carries no `case when`, while the rendered page does. The positive control the doctrine asks for is the render, and the key set is asserted identical to a table declaring no order at all.

## Consequences

**The inbox finally says what it wanted.** `defaultSort([SortExpression::nullness('read_at'), 'created_at' => 'desc'])` is "unread first, newest throughout". The ADR-0038 comment recording what the line could not say is gone rather than extended, and the demo now carries a shorter note explaining why `column('read_at')->nullsFirst()` would NOT have fixed it, because that is the mistake a reader would otherwise repeat.

**One pin changed sides.** `it('orders the read rows by when they were read, which a tiebreaker cannot override')` asserted the limitation. Its FIXTURE is unchanged, because that fixture is what exposed the gap, and only the expectation inverts; it is renamed for what it now guarantees. A companion pin asserts both orders over one fixture, so the difference between the composite pair and the expression is itself under test. Every other ordering pin on that page passed byte-identical, on both layers, which was the session's stated contract.

**A formatting pin was made order-independent.** The tasks table's due-date pin read its rows positionally and broke when that table gained a default order. The property it tests is the formatting, so it is keyed by title now. Recorded because it is the second pre-existing assertion this session changed, and the only one not covered by the contract above.

**Nothing in the renderer changed.** Zero diff in `oriel-vue3`, the same query-side invariant ADR-0029, ADR-0035 and ADR-0038 recorded.

## Alternatives weighed

Recorded at each decision above: one portable CASE versus per-driver compilation versus native-only (O1a); `sortUsing:` versus v5's `query:` versus no per-column surface at all (O2); a builder-receiving closure versus an expression-returning one (O2). Two more have no home above.

**Admitting raw SQL behind a guard**, for example an `orderByRaw()`-style member that refuses strings containing request data. Rejected because the guard cannot be written: a string is opaque, so the check would be a denylist over SQL syntax, and a denylist on a surface reachable from `?sort=` is the shape of defect this project has already paid for once. The base query is the escape hatch precisely because it is code an author wrote rather than a string a framework has to inspect.

**Requiring every column in a chain to be a declared column.** Rejected: a fallback is by nature a value no column shows, so the requirement would force an author to declare a column purely to order by it. The primary is still guarded, because that is the one the reader is told they are ordered by. A typo in a fallback reaches the driver as a plain identifier and fails loudly there, which is the same failure an `orderBy('typo')` in a base query has.

## Amendments to earlier records

### ADR-0038 (Query composition and path honesty), amendment 2026-07-29

O2's closing paragraph filed the v5 closure form as "NOT built … Filed rather than half-built", and its Consequences recorded "what it still cannot say". Both are closed here, and neither by building the closure form: the closure was the wrong shape, and the bounded object is what the record predicted. The tiebreaker limitation O2 documented is real and remains true OF A PLAIN PAIR, which is why the companion pin asserts it that way rather than deleting the knowledge along with the workaround.

The record's verified section is corrected twice, both stated in full above: v5 composes a clicked sort with a differing default rather than purely appending, and `sortable(['a','b'])` reverses its array relative to the emitted `ORDER BY`. Neither correction weakens O1's divergence, which rests on `reorder()` and not on the append.

### ADR-0011 (Tables v1), amendment 2026-07-29

D2's sort application is now expression-valued: the whitelisted request sort still names a `sortable()` column and still yields to the declared order when it does not, and what the table applies for it may be more than one ORDER BY clause. D1's single `sort` URL parameter and D3's whitelist are untouched, and the wire state stays one column and one direction.

### ADR-0022 (Select-all matching), amendment 2026-07-29

D2's exclusion of sort from resolution is promoted from an implementation choice to a stated property with a pin, on the same footing ADR-0038 S1 gave the search-scoping guarantee: ordering is absent from the resolution path rather than omitted from it, and an expression order cannot change which rows a bulk action reaches.

## References

- ADR-0038, the composition model this completes, and the record whose consequence paragraph named the gap.
- ADR-0039, which filed the three requests as one question and settled the shape.
- ADR-0034, `AggregateExpression`, the precedent for a named composing type with its guard.
- ADR-0022 D2 and ADR-0040 S2, the resolution twin O3 pins.
- Filament v5.6.7 sources cited inline: `Table/Concerns/CanSortRecords.php`, `Concerns/CanSortRecords.php`, `Columns/Concerns/CanBeSortable.php`, `Columns/Concerns/InteractsWithTableQuery.php`.

## Amended by ADR-0146 (2026-10-20)

`sortable(['a', 'b'])` is built, and it mirrors v5's reversal on purpose. The verified section above (line 24) and the closing amendment (line 122) call the reversal a v5 defect that is not mirrored; the maintainer elected to mirror it instead (the review's D20, option B), so the list is applied in reverse at the clicked direction and the primary attribute is written last: `sortable(['grouping', 'name'])` orders by `name`, then `grouping`. Oriel had no array form before, so nothing that shipped changes. A list beside `sortUsing:` is refused where v5 lets the closure win, and an entry on a relationship column is a path from the table's model where v5 resolves it from the related model. Both are listed in ADR-0146 D20.

`resolveOrder()` also changed: a declared member and the clicked one are matched by the column key, not by the primary column of the resolved expression, so an expression naming another attribute than its key no longer repeats the declared member. The tiebreaker behaviour this record describes is otherwise as written.
