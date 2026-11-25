# ADR-0075: Record-to-record navigation inside a filtered set

Date: 2026-09-04
Status: withdrawn 2026-11-25 (see the amendment at the end)

The eighth election's bundle 1, and the consumer audit's next-and-previous need (`docs/consumer-trial.md`, "From the audit"). A reader who opened one record from a filtered, sorted list moves to the record beside it **in that list**. One node, two public resolution members, one opt-in table lever, and no protocol bytes.

## The consumer, re-verified at the consumer's current HEAD, with three corrections to the record

Read read-only at the consumer's HEAD of the day (`git status --porcelain` empty at start and end).

**The identifier the roadmap cites does not exist.** The token name the audit recorded has ZERO occurrences anywhere in the consumer's history, at HEAD or at the audit's commit (whose `git grep` was positive-controlled on a known string), and `git log --all -S` is empty. The real name is a camelCase variant, and the URL parameter is plain `search`. The eighth election's own words, "a phrase search settles whether a NAME is in the repository, never whether the WORK is, and the audit's term is what settled it", turn out to apply to the audit's term as well: it named a string that was never in the code.

**The count is 21 sites across 13 files, not 14.** Reproduced three ways (per-file sum, line count, `-o` occurrence count), with 17 further sites under a second token name. The **five surfaces HOLD**, which is the load-bearing half; the file list was incomplete, missing two list views and one search enhancer.

**Each surface has TWO navigation targets**, the record page and a slideshow, so the navigation helper has roughly twenty call sites across five controllers rather than five.

### The mechanism, precisely

The token on a record link is `<token>-<absoluteOffset>`. The link token is a truncated sha1 of the JSON-encoded search input, and **the search input is stored in the SESSION** under that key; the offset is `(page-1)*perPage + index + 1`. Reading a token back takes the input out of the session, sets `page=<offset>, per_page=1`, and **re-executes the query**. Next is the record at offset + 1.

**So it is an offset into a re-executed filtered query: shape (S), confirmed.**

**But the consumer ships shape (M) as well.** One controller passes a match on the current record's slug, and when the token is unknown it re-executes the search from scratch in pages of 100, **linearly scans for the current record by field-match**, re-derives the offset from where it NOW sits, and recurses. So the checkpoint's fork was never "the consumer's shape versus a better one"; it was **which half of the consumer's own two-part shape leads**. The consumer leads with the offset because it must: its search is not in the URL. Oriel's is.

**It wraps at both edges.** Previous from offset 1 goes to the last page; next past the last returns to page 1 when the total is non-zero. There is no boundary-disabled state anywhere; the one `:disabled` is a save/loading flag, not a boundary.

**No drift guard exists.** The helper's tests cover only wrap-to-first and wrap-to-end, never an insert or delete during navigation, and nothing in the path matches `drift|stale|race|concurrent`. One surface computes a sha1 of the page's `(id, updated_at)` pairs that looks like a version guard, but it is only ever a cache-key suffix and is never compared against a previous value.

**The chrome** is two `<a>` anchors, each an icon **plus** a translated text label, shown only while the search is present and its token is alive in the session (hidden, not disabled, when the token is dead), with a Close anchor that always renders. **No position-in-set readout appears on any per-record view.** A consequence worth recording: that view-level session check makes the controller's key-anchored fallback nearly unreachable from the consumer's own UI, firing only for a hand-typed or stale-bookmarked URL.

**And the finding that most shaped this record.** The order filter shared by all five surfaces orders by a title with **no tiebreaker at all**, and offers a seeded `RAND()` with no secondary key. **The consumer runs offset navigation over orders that are not total**, so on three of its five modes the neighbour is undefined *even with zero drift*.

## Filament v5 has no counterpart, verified rather than assumed

Verified at **v5.7.8** (`filamentphp/filament`, fresh clone, `c75e0a9`), independently twice.

- **The name is absent.** Seventeen-plus vocabularies return zero. The one `previousRecord` hit is a Blade **grouping loop variable** (`packages/tables/resources/views/index.blade.php:1094`), and `record_navigation` hits are sidebar icon aliases (`packages/panels/src/View/PanelsIconAlias.php:47,51`).
- **The work is absent structurally.** `EditRecord` and `ViewRecord` use only `Concerns\InteractsWithRecord`, whose `resolveRecord(int|string $key)` (`packages/panels/src/Resources/Pages/Concerns/InteractsWithRecord.php:29-49`) resolves one model by key with no query, filter or order context. Only `ListRecords` and `ManageRelatedRecords` carry `$tableFilters` / `$tableSearch`. **A v5 record page cannot see its table's set at all.**
- **The chrome is absent.** The only previous/next labels in v5's translations are page pagination (`packages/support/resources/lang/en/components/pagination.php:37-42`), wizard steps (`packages/schemas/resources/lang/en/components.php:36-41`) and relative-date operators. The first attempt at this negative used a wrong lang path and returned empty for the wrong reason; the control was re-established on a known string before the negative was trusted.
- The raw material exists table-side (`getFilteredSortedTableQuery()`, `getAllSelectableTableRecordKeys()`, `packages/tables/src/Concerns/HasRecords.php:27-70`) and is never wired to a record page.
- `getRecordSubNavigation()` is navigation between DIFFERENT PAGES for the SAME record, which v5's own docs state (`filament/docs/03-resources/01-overview.md:587`).

So the parity row is **oriel-only**: an Oriel capability measured against a consumer, not a port measured against Filament.

## D1 — the drift-gap fork: key-anchored leads

**Elected: (M), neighbours re-derived from where the current record's key NOW sits.** Both shapes were priced.

Under **(S)**, a stored offset into a live query:

| Drift | What the reader sees |
| --- | --- |
| A record inserted before the current one | Next lands back on the record they just left |
| A record deleted before the current one | Next skips one, silently |
| The CURRENT record deleted | Undetectable: an offset is a position, not an identity, so Next skips and nothing knows |
| The set re-sorted | The offset indexes an order that no longer exists, so the neighbour is arbitrary |

Under **(M)** none of those four happens. Positions shift and neighbours stay correct; the deleted-current case becomes **detectable**, which is the one thing an offset structurally cannot do.

Three reasons, in order of weight:

1. **The family's precedent forbids (S).** The drift contract has been elected three times toward sanitize-and-continue (ADR-0011 D3, ADR-0051 D1, ADR-0025's 2026-07-19 amendment), and ADR-0051 D1's elected breaking cost states the rule in the terms that decide this one: *an old bookmark stops applying its filter rather than applying a wrong one*. An integer position **fails no whitelist**, so the dialect has no way to sanitize it, while it silently resolves to a different record. It is the one shape that contract cannot express.
2. **(S) is strictly worse in Oriel than in the consumer.** The consumer's token freezes the search input in the session, so its offset at least indexes the order it was minted under. Oriel's ride-along is live URL state, so a re-sort leaves a stored offset indexing an order that is gone. Porting the shape without porting the session snapshot would import the drift gap and widen it.
3. **(M) is the consumer's own second half.** Not an Oriel invention over the consumer: its own record search already does it.

**The cost is honest and it is not asymptotically worse.** (M) reads the ordered key column up to (and one past) the current position; (S)'s `offset(N)->limit(1)` makes the database produce and discard N rows. Both are O(N) in the reader's position — (S) pays in scanned rows, (M) in transferred scalars, and (M) gets the position and the total for free where (S) needs a separate count for the total. What (M) genuinely costs is a larger constant on a deep position in a very large set.

**CORRECTED 2026-09-16, AND THE PARAGRAPH ABOVE WAS FALSE FROM THE DAY IT SHIPPED.** It is left standing rather than rewritten, because what it claimed is the point of the correction. (M) did not read the key column "up to (and one past) the current position": it read ALL of it. `orderedKeys()` reaches `pluckRowKeys()` (`src/Schema/Components/Table/Concerns/HasRecordKey.php:76-90`), which takes no limit, so a record page transferred every matching key on every render and the cost was bounded by the SET rather than by the reader's position. On a five-row set it moved five keys to answer a question about one; on a fifty-thousand-row set it moved fifty thousand.

Nothing in the suite could see it, and that is the more useful half of this correction. Every test in `tests/RecordNavigationTest.php` asserted the ANSWER, which was always right — the neighbours, the position, the total, the drift cases, the total-order refusal. A claim about COST has to be measured to be checked, and no assertion measured one, so twenty-two green tests sat on a sentence the code did not keep.

**The transfer is gone as of 2026-09-16 and the claim is now true of the shape that replaced it, not of this one.** `recordNeighbours()` asks the database a single windowed question — `ROW_NUMBER()` and `COUNT(*) OVER ()` for the position and the total, `LAG`/`LEAD` for the two neighbours — and reads back exactly one row. The cost is one query returning one row, whatever the size of the set, and the pin is a measurement rather than a sentence: `tests/RecordNavigationTest.php` counts the rows the database hands back at two set sizes six times apart, and asserts one at both. Under the transfer those counts were 5 and 30.

`orderedKeys()` itself is UNCHANGED and still public. Its contract is "every matching key, in order", which is O(set) by definition and therefore not a lie; it was the record page's use of it that was priced wrong. Four query shapes still fall back to it and each is a correctness limit rather than a preference — a declared `recordKey()` (the ADR-0047 pivot regime), a UNION, a DISTINCT, and an order clause the window cannot render — so the fallback is slower and never wrong.

**The five-driver portability was RE-RUN rather than inherited, and that was not ceremony.** The 2026-09-15 probe recorded in `adr/README.md` proved `ROW_NUMBER()` and `COUNT(*) OVER ()` on all five; `LAG`/`LEAD` are new constructs this fix adds, and that same probe's own recorded lesson is that a new construct is EXECUTED rather than compiled, because `Grammar::whereRowValues()` has no per-driver override and compile-time portability returns a false green. Executed 2026-09-16 on SQLite 3.45.2, PostgreSQL 17.11, MySQL 8.4.11, MariaDB 11.8.9 and SQL Server 16.0.4275.2 — each returning position, total, previous and next from one statement over an order carrying the ADR-0045 O1a null-ordering `CASE`, with a filtered-out key returning no row. The instrument was positive-controlled in the same run: a row-value comparison in the same script still fails on SQL Server with `Msg 4145 ... near ','`, reproducing the 2026-09-15 finding, so the five passes are not a harness that quietly accepts everything.

**The total-order prerequisite.** A neighbour is only defined by a total order, and Oriel's default already gives one: `applyOrder()` ends `return $this->applyKeySort(...)` unconditionally, even for an empty order (`src/Schema/Components/Table/Concerns/CanSortRecords.php:378-409@5fa1816aac`), appending the model's qualified key unless the order already reaches it. `defaultKeySort(false)` opts out, and its docblock already named the hazard. So `orderedKeys()` **refuses** when the resolved order does not reach the ROW key — checked on the row key rather than the model key, because a pivot table allowing duplicates (ADR-0047) has two rows sharing a model key. The consumer's own title order would hit this refusal.

**The residual case.** A record deleted mid-visit is reported, not guessed: `recordNeighbours()` answers null, and the node draws the notice with the way back to the list intact — which is what the consumer's always-rendered Close anchor amounts to.

## D2 — the surface: a node, and an opt-in lever on the record url

**Elected: a dedicated node carrying a server-computed descriptor, plus an opt-in table lever.**

`RecordNavigation::make()->table(...)->record(...)->url(...)` serializes `{labels, position, total, previousUrl?, nextUrl?}` or `{labels, stale: true}`. **The derivation is server work by construction** — an order is SQL and cannot travel — following ADR-0058 D1's precedent, where a group's title closure could not travel so its boundaries were computed server-side too. A zero-node composition of two `Action`s was rejected: the position readout would have had nowhere to live, and every consumer would re-invent the chrome and its accessibility.

**The protocol moved zero bytes.** `oriel-protocol.schema.json` constrains node shape, not the set of type names, so a new type needs no schema edit — the same finding ADR-0070 made.

`Table::recordUrlCarriesState()` appends the table's own logical query string to each row's `_url`, off by default so every existing table is untouched. **The whitelist is the saved-view capture minus the window parameters** (`captureSavedViewParameters()`, less `page` and `per_page`). The capture is the right whitelist and is reused rather than rewritten: a parameter the dialect would refuse to store in a view cannot ride a record url either, so the two can never drift into different ideas of what this table's state is. The subtraction is stated rather than smoothed over, and it is one reason rather than two: **a set is not a window.** `page` was already outside the capture for exactly that reason; `per_page` is inside it and belongs to the same category, and the existing record-url tests are what surfaced it — with nothing else set, every row url was growing a `?per_page=10` that changed nothing about the set. The captured values are the RESOLVED ones, so a reader who arrived through `?view=<key>` carries the families that view expanded into rather than the view's name, which makes a neighbour immune to the view being edited or deleted mid-visit and echoes only what actually applied.

**Oriel needs no token, and that is the whole reason the consumer has one.** The consumer mints a session-backed handle because its detail screens do not carry their search in the URL. Oriel's ride-along IS the handle, in the open: addressable, shareable, and unable to expire out from under a reader.

## D3 — the accessibility model, and the edges

Icon **plus visible translated text** on both controls, so the accessible name comes from real text and the chevrons are `aria-hidden`. A `<nav>` landmark with its own translated name, because a landmark without one is the defect the doctrine says to fix rather than inherit.

**A visible "N of M" readout, which the consumer has nowhere.** No live region: a navigation here is a full document visit, so the readout is read on arrival; a live region would either duplicate that or fire on a change the reader did not make. The interpolating string travels as its **template** and the renderer substitutes, exactly as the pagination summary does, because `chrome()` takes no replacement parameter and both numbers are on the wire anyway.

**Both edges are drawn and DISABLED**, which is a deliberate divergence from the consumer's wrap. The falsifier is the readout this same chrome shows: "Next" from "340 of 340" landing on "1 of 340" contradicts the number beside it, so wrapping is only coherent for chrome that shows no position — which is what the consumer has. This follows the project's announced-state lineage: the pending-versus-applied Apply button, the `(continued)` group heading, an applied view's drift notice.

An enabled side is a real `<a href>` so modifier and middle clicks work natively, with only the plain click intercepted for an Inertia visit. A disabled side is a real `<button disabled>`, not an anchor with `aria-disabled`, which a keyboard and a middle click would still follow.

## D4 — the demo, the fixtures, and the mutation

The playground's `ProjectResource` already had Edit and View pages, a `status` filter and a sortable name column, and its seeded projects already interleave across statuses by name — so the excluded-adjacent positive control was available with **no seed or schema change**, and none was requested.

Two fixtures, because the wire branches on the reader's POSITION rather than on a setting: `nodes/record-navigation.json` (both neighbours) and `nodes/record-navigation-edge.json` (first record, no `previousUrl`). The third branch, `stale`, is not an authored state and is pinned in tests instead.

The mutation seam, named in advance: derive the neighbours from the UNFILTERED query, staged where the status filter excludes a name-adjacent record, red at the neighbour the reader actually lands on.

## Two defects this work found in itself

Both were caught by tests rather than by reading, and both are recorded because each was invisible to the layer above it.

**The neighbour url dropped the set after one step.** `url()` returned a bare resource route, so the first Next worked and the second walked a different order with a jumping position readout. The browser test asserting the SECOND position is what found it. The fix is that the node carries the state onto every neighbour url itself rather than leaving it to the author's closure, because it is a break an author cannot see and should not have to remember to prevent.

**`disabled="false"` reached the anchor branch.** The vendored Button forwards `disabled` through reka's `Primitive` as an ordinary attribute, so a literal `false` stringified onto the `<a>`. Now passed as `true` or `undefined`, with a regression pin.

And one thing the fixtures found: a `records()` table was growing a `?per_page=` on its neighbour urls. That source never consults the request (ADR-0011 D2), so it HAS no state and carrying one claimed something its own rows do not reflect. The append is now a no-op there, with a positive control that a `query()` table on the same call does carry.

## Filed, not built

- **Keyboard shortcuts for previous and next** (S). The consumer has none, v5 has none, and a global J/K binding is a page-level concern rather than a node's — it would need a shortcut registry no Oriel surface has. Elected on consumer demand.
- **A bounded position readout for very large sets** (S/M). `orderedKeys()` reads the key column up to the reader's position, which is fine for a review queue and wasteful at a million rows. The two candidate answers cost differently: a keyset predicate over the sort tuple (exact, one query, but ADR-0045's `SortExpression` compiles null ordering to a portable CASE that a row-value comparison cannot travel inside), or a count-and-window (two queries, same portability problem). Neither is a parameter on the current shape, so both are a decision rather than a tuning.
- **Navigation across a relation manager's nested table** (S). The bracket-namespaced state resolves correctly already; what is missing is a record page for a related record to navigate ON, which is ADR-0037's own boundary rather than this record's.

## Related

ADR-0022 D1/D2 (the ride-along and the resolution family this extends with its ordered member; the render-equals-resolution property), ADR-0038 O1/O2 and ADR-0053 D3 (the ordering spine and the key tiebreaker that make a neighbour definable), ADR-0069 D1/D2 (the drift contract whose thrice-elected posture decides D1, and the saved-view capture reused as the ride-along's whitelist), ADR-0017 D5 and ADR-0033 (the record url and the `{key}` placeholder scope), ADR-0011 D2/D3 (the URL dialect, its security boundary, and the request-blind static source), ADR-0058 D1/D3 (the server-computed-descriptor precedent and grouping's leading clause), ADR-0055 D5 (the reorder mode overriding the order), ADR-0047 (the pivot duplicates that make the row key rather than the model key the total-order question), ADR-0070 (the protocol-moves-zero-bytes finding), ADR-0009 (the accessibility gate).

## Amended by ADR-0145 (2026-10-19)

`recordNavigation()` is available on record pages, and `RecordNavigation::record()` takes a model, an int or a string.

## Amendment: withdrawn (2026-11-25)

The maintainer withdrew the feature on 2026-11-25, in his words: "If filament doesn't have it, we don't need it either. Just remove those links. I don't think they will be useful anyway", and then "remove it it is then". The scope he confirmed is the whole feature: the `RecordNavigation` node with its Previous and Next links and position readout, the record pages' `recordNavigation()`, the table's `orderedKeys()`, `recordNeighbours()` and `recordUrlCarriesState()`, the renderer's `OrielRecordNavigation`, and the playground's demo and tests. Filament v5 has no counterpart, as the section above already verified: its record pages resolve one model by key with no query, filter or order context.

It must be easy to bring back, so each repository removed it in one commit that contains nothing but the removal:

- core: `4d1f9782` (Remove record to record navigation (ADR-0075 withdrawn))
- renderer: `7cdfead` (the same subject)
- playground: recorded here when its removal commit lands.

Reverting those commits restores the feature. This record stays, and the sentences elsewhere that this removal marked as withdrawn point here. A restore also sets this record's status back to accepted, restores its row in the release notes, and adds an amendment saying why.
