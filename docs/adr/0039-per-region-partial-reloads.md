# ADR-0039: Per-region partial reloads

Status: accepted (2026-07-26)

## Context

ADR-0021 gave a page one `envelope` prop and scoped a table's state visits to it, which was as narrow as the wire then allowed. D5 closed with the next step named: "per component partial reloads (scoping `only` to a sub prop once the envelope is decomposed into addressable regions)". That deferral is what this record closes, as bundle 2 of the second parity election.

Two things about D5's own reasoning bear on how this was approached. It argued that dropping the shared `oriel` prop on a scoped visit was harmless, and ADR-0035 N2a found that wrong and reversed it, so the shared bag now rides `Inertia::always()`. And its cost claim was never measured. Both facts pushed this session to derive the mechanism from the installed Inertia source rather than inherit any claim about it, and to measure the saving rather than assert one.

ADR-0037 supplied the other half. A table may declare a `queryStringIdentifier()`, which namespaces every state parameter it reads and writes, and a relation manager gets one automatically. A page therefore already had a per-table name before it had a per-table reload.

## Scope

The v1 surface is an opt-in `regions()` map on `Page`, a `Region` placeholder node, a reserved `regions` Inertia prop whose leaves are per-region closures, region-aware scoping in the renderer's table state composable, and `Effect::refresh($region)`. Regions are opt-in: a page that declares none serializes byte-identically and emits no `regions` prop at all.

## Verified mechanism (Inertia v3)

Every claim below was read out of the installed source, not the documentation. Adapter `inertiajs/inertia-laravel` v3.1.1, client `@inertiajs/core` and `@inertiajs/vue3` v3.6.1.

- **Dot notation works, for `only` and `except` alike.** `PropsResolver::matchesOnly()` compares a recursively built path by string prefix, with an ancestor check (`leadsToOnly`) letting recursion reach a nested leaf. The returned shape stays nested.
- **Filtering happens BEFORE resolution.** `PropsResolver::resolveProps()` runs `shouldIncludeInPartialResponse()` and `continue`s before `resolveValue()`, at every recursion level. An excluded prop's closure is never invoked. This is the entire cost saving.
- **The laziness has one precise limit, and it dictates the prop shape.** Every level from the root to the leaf must be a plain PHP array. When a level is a Closure (or any resolvable), it is invoked to reach a requested descendant and then its whole subtree bypasses filtering: `$parentWasResolved || ! is_array($prop)` propagates down. So `regions` is a plain array whose leaves are closures, and `envelope` is a SIBLING closure rather than their parent. Had regions been nested under the envelope, a region partial would have rebuilt the entire page and shipped it.
- **A nested `only` cannot clobber sibling keys.** The client detects that a dotted path was requested, deep-merges the incoming nested object into the retained one, and only then performs its shallow prop spread (`@inertiajs/core` `mergeProps()`). This is unconditional and unrelated to server-side `Inertia::merge()` / `deepMerge()`, which are a separate opt-in accumulation mechanism.
- **`isObject()` excludes arrays**, so that deep merge replaces an array value wholesale and recurses into an object one. This decided R3: a region payload that is a LIST is replaced correctly, while a bare node object would have been merged prop by prop, resurrecting props that canonical minimisation omits when unset.
- **`always()` survives a partial unconditionally**, and can be a nested leaf, though wrapping an intermediate level cascades "always" over its whole subtree exactly as a closure cascades resolution.
- **A same-component partial patches, it does not remount.** The vue3 adapter regenerates its vnode `key` only when `preserveState` is false, and `router.reload()` hardcodes `preserveState: true`.
- **`preserveErrors` defaults to false**, which turned out to matter (see R4).

## Filament v5: nothing to borrow, and that is the honest answer

Verified against installed `filament/filament` v5.6.7 and `livewire/livewire` v4.3.1. A `RelationManager` extends `Livewire\Component` and is embedded through the `@livewire` directive, so it has its own `wire:id` and its own request lifecycle. Per-region reloading is not a concept Filament needed to name, because component boundaries hand it over for free; what exists is generic Livewire plumbing used ad hoc (`#[On('refresh-page')]`, `dispatch()->self()`, `resetTable()`). There is no `refreshTable()` or `refreshRelation()` anywhere in the source.

One layer down, Livewire v4 does have a genuinely close concept: `Features\SupportIslands` gives named islands with `renderIsland($name, $content, $mode = 'morph')` and per-island `lazy`/`defer`. Filament has zero references to it. "Region" is therefore Oriel's own coinage rather than a borrowed name, and "island" was available but not adopted, because taking Livewire's word for a mechanism Filament does not use would imply a parity that does not exist.

**Research decay check.** ADR-0037's correction of ADR-0011 was re-verified at v5.6.7 and still holds exactly: `getQueryStringIdentifier()`'s only consumer is still `CanPaginateRecords::getTablePaginationPageName()`, so the identifier namespaces the paginator page name and nothing else. No amendment needed.

## Decision

The decisions were locked at a maintainer checkpoint under the ADR-0016 protocol v3, three rounds as announced: R1 and R2 (the mechanism), R3 and R4 (the contract), R5 and R6 (what it unblocks, and delivery). Every verdict elected the recommendation.

### R1: Regions ride a nested `regions` prop, and `envelope` becomes its sibling closure

```php
Inertia::render($component, [
    'envelope' => fn (): Envelope => $this->envelope(),
    'title' => $this->getTitle(),
    'regions' => ['tasks' => fn (): array => $this->regionNodes('tasks')],
]);
```

A region reload is `only: ['regions.tasks']`. The alternative of one top-level prop per region under a reserved prefix was the fallback if the research had not confirmed nested addressing; it is certainly supported but pollutes the page's prop namespace with a name per region and needs a collision guard for each. A dedicated region route was rejected as a second page contract duplicating what Inertia's partial mechanism exists for.

`envelope` becoming a closure is what makes the saving real, and it is a sibling of `regions` for the reason the verified limit above gives.

### R1b: A region's content is declared in `regions()`, not inside `content()`

`Page::regions()` returns a map of name to a factory returning the same flat sibling list `content()` returns, and `content()` places a `Region::make($name)` placeholder. The name appears twice and is guarded in both directions.

Declaring the content inline in `content()` reads better and saves nothing, which is why it lost: resolving any region would require running `content()`, so the parent form would be rebuilt and refilled on every pagination of the table below it. The two-place declaration is the price of the one thing this record exists to deliver.

### R2: A region's name IS its table's query string identity, and regions are opt-in

A table inside a region must declare `queryStringIdentifier()` equal to the region name, enforced at serialization. The two identities therefore cannot drift into a table whose state nests under one name while its reloads address another. Relation managers get regions essentially free, since the base class already assigns the identifier.

The renderer needs no new table wire prop: `Region` provides its name by injection and the table reads it, so every existing table fixture is byte-identical. A separate author-declared region container was rejected for leaving two names to keep in sync, and making every Table and Form a region automatically was rejected for changing every page's prop shape.

**Outside a Page.** Hand-wiring an envelope stays supported (ADR-0021), but placing a `Region` in one is refused: there is no `regions` prop for it to resolve against, so it would render a permanent blank. A table that is inside an `OrielPage` but not inside a region keeps ADR-0021 D5's envelope scoping, and a table outside a page entirely keeps its unscoped full reload. All three are pinned.

**The additivity proof** is that a page declaring no region emits no `regions` prop, its envelope is unchanged, and all 52 pre-existing fixtures are byte-identical. One fixture was added, none was touched.

### R3: A region's payload is a LIST of nodes, and the client replaces it wholesale

`regions: { tasks: [node, ...] }`. The envelope carries only the placeholder. `Region` renders those nodes through the same `OrielNodeRenderer` as any other child and introduces no wrapper element, because a region is an addressing concept and must not add a box that changes layout.

A bare node object was rejected on evidence rather than taste: the client's deep merge recurses into objects, so a node's props would be merged key by key and a prop that canonical minimisation omits when unset would survive from the previous render (a cleared sort persisting is the concrete case). A per-region mini-envelope hits the same hazard one level deeper and introduces a second envelope concept for no gain.

**The no-remount guarantee, re-proven rather than inherited.** ADR-0037's T2 contract held because the whole envelope came back and Vue patched. With regions only part returns, so the merge path is new. Both halves that can fail independently are pinned: a sibling's DOM element is the same object after a region reloads, and a stateful sibling keeps the value typed into it. The browser pin goes further than the unit test by stamping a JS property on the parent input that no re-render could reproduce, so a remount fails it even if the form happens to re-seed identically. Reloading one region also leaves a sibling REGION intact, which is the half the client's shallow spread would have destroyed without its dotted-key deep merge.

### R4: What rides a region visit, enumerated and fixed

| Surface | Status |
| --- | --- |
| Shared `oriel` bag | Safe. `Inertia::always()` bypasses partial filtering (ADR-0035 N2a), pinned by a unit test that raises a notification and reads it off a region partial. |
| ADR-0022 `mode=all` ride-along | Safe. The bulk post reads the live URL query string, which a region visit writes identically. |
| Column manager `localStorage` | Safe. Keyed on `tableId`, never crosses the wire (ADR-0025 D4). |
| Cell-edit endpoint (ADR-0033) | Safe, and now a consumer. Server-declared inside the region subtree and re-serialized with it. |
| Inertia `flash` | Safe, and ADR-0021's claim confirmed: `resolveFlashData()` merges into the page payload outside `props`, after the resolver has run. |
| Validation errors | **Was broken, fixed here.** |

The errors bag was a real pre-existing defect, found by auditing rather than by a failure report. Laravel shares `errors` through `Inertia::always()`, so it is resent on every partial, resolved from a session whose flashed bag the failing submit already consumed, yielding an empty object that the client's shallow spread writes over the live errors. `preserveErrors` defaults to false. So sorting a table after a failed submit silently cleared the validation messages on a form beside it. `preserveErrors: true` now rides every state visit, region-scoped or not: the defect is identical on all three paths, and two behaviours in one composable would be worse than the bug.

### R4b: A full visit resolves every region eagerly

Regions are content, not a perceived-performance feature, so the first paint is complete and a region reload is purely an optimisation for later interactions. `Inertia::defer()` per region is verified to work and is left as a possible later opt-in; adopting it now would make every region-bearing page a two-request page and demand a skeleton contract per region.

**MERGED 2026-08-11 (ADR-0060 Part 0c).** This deferral and ADR-0059's separately filed "widget-level lazy loading" are now ONE filed item, **deferred region loading**, carried in ADR-0059's "Filed, not built" list. They were always the same decision approached from two ends: v5 defers per WIDGET (`CanBeLazy`, `$isLazy = true` by default), this record defers per REGION, and in Oriel a widget is a node inside a region, so there is exactly one unit that can be deferred and it is the one named here. Keeping them apart carried a real hazard rather than just duplication — taking the widget half on its own would have meant inventing a second deferral mechanism beside this one. The election is unchanged in substance: it is built when a real page's first paint asks for it, and the per-region skeleton contract named above is still what it costs.

### R5: `Effect::refresh($region)` ships, on a consumer that was built to fail without it

Parked twice (ADR-0018 D5, ADR-0021 D6) on reasoning that held while every effect arrived on a visit carrying fresh props. What changed is not the effects channel but the substrate: an ADR-0033 cell edit does not navigate at all, so nothing outside the edited cell refreshes, and a region is the first thing narrow enough to refresh cheaply.

The justification is stated honestly, because one part of the expected case did not survive checking. A modal save was expected to need this to protect a dirty parent form; it does not. `router.post` hardcodes `preserveState: true` and that carries through the 303, so the follow-up patches rather than remounts and the unsaved text already survives. On that path a refresh effect would save cost, not correctness.

So the demo was built around the case that IS a correctness gap. The playground's tasks table now has an editable `done` toggle and a `Completed` summary over the same filtered query. An inline edit returns one cell, so the summary kept the old count; the handler answers with `Effect::refresh('tasks')`, the region reloads, and the summary recomputes without a navigation and without disturbing the parent form. The browser pin asserts `Completed0` before the flip, so it proves a change rather than a coincidence, and live verification confirmed it against a real server with CSRF active (`Completed1` to `Completed2`, total 6 to 7, URL unchanged), which neither Pest layer can do (standing rule 6).

Its wire shape is `{ id, type: 'refresh', region }`. It fires `router.reload({ only: ['regions.<name>'] })`, so it never navigates: no URL change, no history entry, no scroll reset. The consumer joined the existing effects switch rather than getting its own, so the seen-id dedupe and the unknown-type tolerance stay a single path; the naming debt of a modal host handling a non-modal effect is recorded, and extracting an effects host is worth doing at the third such effect, not the first.

**Unknown region names** (R5b): the client dev-warns and no-ops, keeping ADR-0018's tolerance, because an effect may legitimately outlive the page shape that raised it. Server-side the elected verdict was to throw against the page's region map, and that is only partly achievable: an effect is raised from a request handler, which has no `Page` instance to ask. `Effect::refresh()` therefore validates the name's SHAPE and throws on a malformed one, and the canonical call site passes an identity rather than a literal (`Effect::refresh(TasksRelationManager::getQueryStringIdentifier())`), which cannot be misspelled at all. This is a deviation from the verdict's letter, recorded rather than papered over.

### R6: One fixture, and a measurement that is not flattering

`fixtures/pages/page-with-region.json` pins the placeholder in situ. A region's PAYLOAD cannot appear in any fixture, because a fixture is an envelope and the payload is a sibling prop; that limit is now stated in `fixtures/README.md` so nobody adds a second artifact kind to work around it. The payload is pinned by core unit tests and a playground feature test instead.

**Measurement.** One nested pagination on the project edit page: **7 queries and 6510 payload bytes before, 5 queries and 3943 bytes after.** A 29% query saving and a 39% payload saving.

"Before" is reproduced exactly rather than approximated, by requesting `envelope` and `regions.tasks` in one partial, which is precisely the work and the payload the single envelope used to carry. Measuring `only: ['envelope']` alone would have flattered the result badly, because with the table already moved out to a region that request builds neither half; the first attempt at this measurement did exactly that and reported an apparent regression, alongside a double-registered query listener that inflated the second reading. Both are recorded because the corrected numbers are only trustworthy if the way they were reached is.

What still runs, stated plainly: all five remaining queries are the region's own necessary work (resolve the parent for scoping, count for pagination, the page's rows, and the two ADR-0034 summary rows). The two saved are the parent form's record resolution and its fill. The parent project is resolved twice across a full visit, once by the form and once by the region closure, and that duplication is the direct price of the independence that makes the partial cheap. The payload saving is the larger of the two because a serialized form node tree is big; a page with a heavier parent and a lighter table would show more.

**BREAKING scan: none.** Opt-in means the wire is unchanged for any page that declares no region, proven by the fixture byte-check. One host-side wiring step is required and is additive: the application's thin wrapper page must forward `regions`. The playground's browser suite reported 13 failures until it did, which is recorded because it is exactly the failure a consumer will hit, and a page that declares no region needs nothing.

## Consequences

- A page's cost is now decomposable. A multi-table page stops re-serializing siblings, which is what bundles 3 through 6 of the roadmap were waiting on.
- A region is the first addressable sub-unit of a page, so the twice-parked refresh effect has somewhere to point.
- An author who adds a region takes on one guarded duplication (the name in two places) and one host wiring step (forwarding the prop).
- The parent record may be resolved more than once per full visit, by design.
- The `regions` prop name is reserved; `extraProps()` may not use it.

## Alternatives considered

- **Regions nested under the envelope.** Rejected on verified evidence: an intermediate closure is invoked to reach a requested leaf and then ships its whole subtree, so this would have rebuilt the page it was meant to avoid rebuilding.
- **One top-level prop per region.** Works, and was the fallback had nested addressing not been confirmed. Rejected for prop-namespace pollution and a per-region collision guard.
- **A dedicated region route.** Rejected: a second page contract, and it re-derives auth, middleware, and request-reading concerns the page already owns.
- **Declaring a region's content inside `content()`.** Better ergonomics, no saving. Rejected.
- **A bare node or a mini-envelope as the payload.** Rejected on the client's merge semantics, not on style.
- **Deferring regions on the first paint.** Verified to work, deferred as a later opt-in.
- **Fixing the errors bag only on the region path.** Rejected: it would leave a known defect standing beside a correct new path and put two behaviours in one composable.
- **Making the projects index a second region** so an editable summarized column there could demo the refresh effect. Rejected during execution: the region name must equal the table identity, so it would have forced `queryStringIdentifier('projects')` onto a shipped URL contract, a breaking change nobody elected. The demo moved down into the tasks region instead, where the identity already existed.

## Rejected

- A `refreshTable()` or `refreshAll()` vocabulary. A region is the unit; a table is refreshed by refreshing the region that holds it.
- Automatic regions for every Table and Form.
- A second rendering path for region content.
- A second fixture artifact kind for the region payload.

## Amendments to earlier records

**ADR-0037 (2026-07-26): the duplicate-identity half of the collision.** The envelope guard counted only tables with NO query string identity, on the reasoning that those share every state key. Two tables SHARING an identifier collide in exactly the same way, under the same prefix, and passed the guard. Found while making a region's identity unique, fixed in the same walk, and covered with a positive control that two distinct identities still serialize.

**ADR-0021 D5 (2026-07-26): closed.** Its deferral is realized here. Its cost claim ("a prop the change does not touch is neither serialized nor sent, and its server closure never runs") was true of the props it named and misleading about the total, because `envelope` was built eagerly in the controller and therefore ran regardless of any `only` header. It is a closure now, so the claim is true as written for the first time.

**ADR-0018 D5 and ADR-0021 D6 (2026-07-26): closed.** The refresh effect ships. Both deferrals were correct for the substrate they described.

**ADR-0038 (2026-07-26): two refusals filed by its own roadmap work.** `hiddenLabel()` is inherited by five components no renderer reads it on (Action, ActionGroup, Fieldset, Tabs, Tab — the fifth was not in the audit that filed this) and is now refused at construction on each, with wording naming what would have to exist first; on an action that is an icon surface, since the button is drawn from `label()` and `Action` has no `icon()` API at all. And `jsonPath()` on a `records()` array source had nothing to compile against and was a silent no-op; it is now refused at serialization, matching the reorderable-columns-in-layout-mode precedent, because the two calls may arrive in either order and only the serialize path sees both.

## Filed, not built

**Author-supplied expression ordering.** Three requests are one question and are filed together rather than answered piecemeal: expression ordering (`read_at IS NULL`, `COALESCE(...)`), `defaultSort()`'s closure form, and `sortable(query: Closure)`. "Unread first, newest throughout" is what actually wants the first of these, and v5 cannot say it either. The shape is settled even though the feature is not: a bounded expression object in the `AggregateExpression` mould, never composed raw SQL, level 9 with zero suppressions. One roadmap row, one inventory row, three open questions consolidated into one.

**Hidden-column search: a recorded divergence, not a gap.** Oriel searches every column declared `searchable()`; v5 consults only visible ones. Matching v5 would require the client's hidden-column set to ride every search request, which cuts directly against ADR-0025 D4's carve-out that column visibility is a personal chrome preference kept out of the URL and out of the wire. The divergence is deliberate, and its consequence is stated rather than hidden: a search can match on a column the reader has hidden, so a row may appear with no visible reason for matching. Recorded in the parity row and in the search docs.

## References

Inertia v3 partial-reload semantics verified against the installed `inertiajs/inertia-laravel` v3.1.1 (`PropsResolver::resolveProps`, `shouldIncludeInPartialResponse`, `matchesOnly`, `Response::toResponse`, `Middleware`) and `@inertiajs/core` / `@inertiajs/vue3` v3.6.1 (`mergeProps`, `deepMergeObjects`, `isObject`, `doReload`, `swapComponent`, the `getPendingVisit` defaults). Filament v5 verified against installed `filament/filament` v5.6.7 (`Resources/RelationManagers/RelationManager`, `Pages/BasePage`, `Tables/Concerns/InteractsWithTable`, `Tables/Table/Concerns/HasQueryStringIdentifier`) and `livewire/livewire` v4.3.1 (`Features/SupportIslands`). Builds on ADR-0021 (the page and the envelope prop this decomposes), ADR-0037 (the table identity a region reuses, amended above), ADR-0035 N2a (the always-shared bag that had to survive a region visit), ADR-0033 (the non-navigating cell edit that is the refresh effect's consumer), ADR-0022 (the query-string ride-along verified unaffected), ADR-0025 D4 (the localStorage carve-out that decides the hidden-column search divergence), ADR-0034 (the summaries the demo stales), and ADR-0016 (the checkpoint protocol and the anti-ceremony rule).
