# ADR-0099: Deferring a table or a container without a region

Date: 2026-09-23
Status: accepted; BUILT 2026-09-23 (amendment below)

The loop's second design session in the ADR-0077 shape: options derived and priced by measurement, the maintainer elects, and the build files with the verdict. No wire change ships here. The subject is the position-7 tail's first checkpoint (ADR-0095 C1), whose verdict was **"Build the second scope (M)."**: `deferLoading()` for a table that loads deferred WITHOUT being an ADR-0070 region. One XS rider shipped beside it, the selected row's fill filed at ADR-0098 (R1 below).

**The end state.** The build is elected at **L**. A deferred table withholds its records on every full response and fetches them through the visit path it already has, and display containers outside a form defer their content the same way on a viewport trigger. Each deferred node carries a unique key, and the renderer tells the server which keys to fill. Four of the five options on the slate are rejected with their prices, and so are seven sub-options.

## Terms used in this record

- **Envelope**: the single Inertia prop (`envelope`) that carries the whole page tree, built by `Page::envelope()` and sent as one closure (`src/Page.php:140`).
- **Region**: ADR-0039's named slice of a page, declared in `Page::regions()` outside `content()`, sent as its own prop `regions.<name>`, and deferrable since ADR-0070.
- **Partial reload**: an Inertia request asking for named props only (`only: [...]`). The server knows it is one when `X-Inertia-Partial-Component` equals the rendered component (`vendor/inertiajs/inertia-laravel/src/PropsResolver.php:146`).
- **Full response**: any response that is not a partial reload. That covers the first page load, an in-app arrival from another page, and the redirect after a same-page action.
- **State visit**: the request a table makes when the reader sorts, pages, searches or filters (`useOrielTableState`, `../oriel-vue3/src/composables/orielTableState.ts:334-340,389-395`).
- **Withheld**: a deferred node's expensive part left out of a full response, to be fetched by a follow-up.
- **Loaded set**: the keys of the deferred nodes the renderer has loaded or wants, sent on a follow-up so the stateless server knows what to fill.

## Part 0: the ground

**Baseline, and the exception it took.** 69 commits were unpushed at session start (27 core, 14 renderer, 28 playground) and no push authorization was given, so the lean-baseline exception applied, and the start suites ran first:

- **Core:** Pest 3655 passed, PHPStan clean, Pint passed.
- **Renderer:** 1742 passed with 1 skipped; typecheck and lint exit 0.
- **Playground:** Pint, format check and PHPStan passed; 549 feature tests passed.

On origin, CI was green at the core's and the renderer's latest runs. The playground's `tests` workflow was red at `b50a1d4` from 2026-09-18, its sixth day, and it clears on the playground push alone. The maintainer pushes, in the order oriel, oriel-vue3, oriel-playground.

**References re-confirmed rather than inherited.**
- **Filament:** v5.8.4 (`168ecae`), current stable by `git ls-remote --tags`, read on a fresh clone.
- **Inertia, server:** the playground runs `inertiajs/inertia-laravel` v3.1.1, and the core develops against v3.3.1. `diff -u` of the two shows that the resolver, the partial filter and the deferred metadata are byte-identical; the versions differ only in DevTools hooks.
- **Inertia, client:** `@inertiajs/core` and `@inertiajs/vue3` are 3.6.1 in both JavaScript repos.

The baseline browser suite ran WHOLE in both modes before the rider touched UI. Each mode: 755 tests, 749 passed, 6 skipped. The verifier reported "7 documented exceptions, all still matching, over 351 scans".

## What v5 delivers, re-derived at v5.8.4

### `Table::deferLoading()`

- **Setter and memory.** The setter is `packages/tables/src/Table/Concerns/CanDeferLoading.php:11-26`. The state is a PUBLIC Livewire property, `public bool $isTableLoaded` (`packages/tables/src/Concerns/CanDeferLoading.php:7-28`), so v5 defers **once per component lifetime** and never again after an action.
- **Trigger.** `wire:init="loadTable"` (`packages/tables/resources/views/index.blade.php:224-225`) is the file's only `wire:init`, so the trigger is page load, not viewport.
- **What paints while unloaded.** The heading, header actions and the whole toolbar paint: search, the filters trigger and the column manager. Their gates read no load state (`:139-140`, rendered at `:278-283` and `:361-363`).
- **What is withheld.** The column header row (`:1454`), rows, summaries (`:925`, `:1434`), pagination (`:153`), the empty state (`:154`), the selection count and select-all (`:157`, `:787`), the record-actions probe (`:192`) and the result-count live region (`:904`).
- **The loader.** A `role="status" aria-busy="true" aria-live="polite"` container with a sr-only `filament-tables::table.loading` (`:2590-2602`), which reads "Loading..." in English (`packages/tables/resources/lang/en/table.php:243`). It is flex-centred at `h-32` (`packages/tables/resources/css/container.css:210-212`).
- **What still queries while unloaded.** Filter option loading and the grouped summary selected state (`:212-214`). `rg 'isLoaded|isTableLoaded' packages/tables/src` returns 7 lines in 3 files, all in the two traits and the contract, so nothing else in the package reads the load state.
- **Interaction before arrival.** Search and filters are live: `components/search-field.blade.php` carries no load gate.

### `Schema::deferLoading()`, new in v5.8.0 and never inventoried

**This is the finding the brief did not name.** v5 now has a second, per-schema deferral:
- `Schema::deferLoading()` (`packages/schemas/src/Schema.php:152-162`) on the child schema of a Section, Tab, Wizard step, layout, Repeater item or Builder block, per the docs: `03-sections.md:187`, `04-tabs.md:193`, `05-wizards.md:174`, `02-layouts.md:452`, `forms/docs/12-repeater.md:256`, `13-builder.md:436`.
- It is **viewport-triggered.** An IntersectionObserver (`packages/schemas/resources/js/index.js:104-140`) calls `loadDeferredSchema($schemaKey)`. On failure it keeps observing, so leaving and re-entering the viewport retries (`:129-131`).
- **The server renders only that schema.** It finds the schema by key and renders it alone through `PartialsComponentHook::renderPartial` (`packages/schemas/src/Concerns/InteractsWithSchemas.php:137-210`).
- **It remembers what loaded** (`$this->loadedDeferredSchemas[$schemaKey] = true`, `:198`) and refuses a missing or duplicate key with a `LogicException` (`:219` onward).
- **The placeholder** is `role="status" aria-busy="true"` with a sr-only `filament::components/loading-section.label` (`Schema.php`, `renderDeferredLoadingHtml()`).

It is **absent at v5.7.6 and present at v5.8.0**, measured by `gh api .../contents/packages/schemas/src/Schema.php?ref=<tag>`. The positive control is the Table's own `deferLoading()`, present at v5.7.6. ADR-0070 verified against v5.7.6 and could not have seen it. `docs/filament-parity.md` carried no row for it: `deferLoading` had one hit, the Table row, against a control of three `persistCollapsed` hits. The row is added by this record.

## What Inertia gives, at the installed versions

- **Nothing narrows inside the envelope.** The envelope is a closure, and a closure's children pass `parentWasResolved` (`PropsResolver.php:298`), which bypasses the `only`/`except` filter for all of them (`:311`). So a partial that reaches into the envelope resolves and ships ALL of it, and no dotted path can narrow inside it. The comment at `src/Page.php:132-139` said so; it is now measured.
- **A nested `DeferProp` would still work on first paint.** First-load exclusion is gated on `! $this->isPartial` alone (`:267`), not on `parentWasResolved`, and `Envelope` implements `Arrayable` (`src/Schema/Envelope.php:20`), which the resolver walks (`:444-446`). So a nested `DeferProp` would be excluded and advertised with its dotted path (`:508-511`).
- **The client fetches per group and merges by path.** `loadDeferredProps()` issues one reload per group (`@inertiajs/core/dist/index.js:3559-3565`). A dotted `only` deep-merges under its top key with arrays replaced (`:2708-2716`); anything else is a shallow top-level replace.
- **Same-page writes keep the page mounted.** `post`, `put`, `patch` and `delete` default to `preserveState: true` (`:3058-3069`), and the page component re-keys only when `preserveState` is false (`@inertiajs/vue3/dist/index.js:579`). A same-page write therefore patches the page in place and remounts nothing.
- **Two visit kinds.** `router.reload()` is an async visit (`core:3070-3081`), while `router.get()` is a sync one (`:3055-3057`), and a second sync visit interrupts the first on the client only.

## The slate

Every option was priced against the same four questions: what it costs now, what it costs the protocol forever, what v5 behaviour it matches, and what it misses.

| Option | Mechanism | Price now | Price forever | v5 fidelity |
| --- | --- | --- | --- | --- |
| **A.** Envelope decomposition | a deferred node's subtree rides its own top-level Inertia prop beside `envelope` and `regions` | **M** with a declared key, which is written twice and guarded both ways (the ADR-0039 R1b shape); **L** without one, because enumerating deferred nodes would then need `content()` on EVERY request, and every region reload and poll tick skips `content()` today (`src/Page.php:132-139`) | a second reserved prop root in ADR-0021's page contract, and a second addressing root in the renderer: `orielRegionPropPath()` hard-codes `regions.` (`composables/orielPage.ts:41`) at five call sites | no URL change, both triggers, per-node render as v5.8.0's schema deferral does; **misses chrome-first**, because a placeholder replaces the whole table, header and toolbar included |
| **B1.** An Inertia `DeferProp` nested inside the envelope | works on first paint (`PropsResolver.php:267`) | S server-side, but a failure state needs the node to learn its own positional path, and the renderer has no tree walker to supply one (`function (walk\|findNode\|...)` returns 0 against a control of 1 for `collectNames`) | Inertia objects inside `Envelope::toArray()`, which non-Inertia callers also read (`tests/PageTest.php:48,62`, `tests/PageRegionTest.php:126`, `jsonSerialize`, `toJson`); deferred paths that move whenever the layout does | same as B2 at a higher protocol price. **Dominated.** |
| **B2.** The node fetches its own withheld part | a full response withholds rows, pagination, groups and summaries but keeps chrome and request state; the renderer fires one follow-up through the path the table already uses (`only: ['envelope']`, or `regions.<name>` inside a region) | **M** for the table (members below) | one prop meaning "withheld" (not named `deferred`, below); one fixture per shape; the first Oriel read of an Inertia header, in `Page` only; **a renderer that ignores the prop draws the empty state**, a falsehood | **chrome-first, load trigger, no URL change, no region.** The follow-up re-renders the whole page, which is what every sort on a table outside a region already costs today |
| **C.** Region identity relaxed | a region may carry a table that keeps bare query keys, with uniqueness declared | **S**: a guard mode, a declared rule that at most one region holds a bare table and the envelope then holds none, and the collision fix below, which it would have to carry | a second identity mode in the region guard | load trigger and no URL change; **still a region**, since the table moves into `regions()`; no chrome-first |
| **D.** Refuse and document | wrap the table in a deferred region | XS docs | none | the URL keys are renamed and the table is a region. **It does not return**, because B2 prices at the elected M |

**Recommendation put: B2.** It is the only option that reproduces the Table's v5 shape, and every seam it needs already exists: the state visit, the scoped reload, the table's own loading state, and a request-aware pass in `Page`.

### Corrections to this session's own premises, made before the vote

A read-only adversarial pass attacked fourteen premises: 8 held, 6 were partly wrong, and none was refuted. Every correction was folded into the slate above before the question was put. Two corrections were load-bearing and were re-run by execution rather than read.

- **The trigger could not be `onMounted`.**
  - Six same-page full visits keep state and remount nothing: `composables/orielAction.ts:129,153,184`, `OrielForm.vue:1003`, and `table/OrielTableSavedViews.vue:98,130`. Under a withhold-on-full rule, a table patched in place would sit on its loader forever.
  - The trigger has to be a watch on the withheld marker, and it was confirmed at `core:3058-3069` and `vue3:579`.
- **One follow-up per node would rebuild the page N times.** `navigate()` is a sync visit, so N deferred tables would fire N envelope visits that interrupt each other on the client while the server rebuilds all N tables N times. The follow-ups are coalesced into one async reload per scope.
- **Request state is returned WITH the rows.** `serializeQuery()` returns both together (`src/Schema/Components/Table.php:223-225@051411c9`, returned at `:1737`, and the groups-only return at `:1606`), so withholding means splitting the method.
- **Some chrome still queries.** A withheld table still runs these, as v5's does:
  - a relationship filter's options (`src/Schema/Filters/SelectFilter.php:437@051411c946`, memoised at `src/Schema/Filters/SelectFilter.php:400@051411c946`);
  - an applied lazy filter's selected labels (`:287`);
  - the query builder's picker options (`src/Schema/QueryBuilder/RelationshipConstraint.php:239@051411c946`);
  - a preloaded Select inside an action's inline schema (`src/Schema/Components/Fields/Select.php:659@051411c946`).
- **`searchedAndFilteredQuery()` is skipped outright**, because it runs the author's own search and filter closures (`src/Schema/Components/Table.php:1016-1018@051411c946`).
- **The region guard's stated job is anti-drift, not uniqueness** (ADR-0039 R2, `docs/adr/0039-per-region-partial-reloads.md:64`; `src/Page.php:469-473@051411c9`). And it misses a real collision; see "Found and filed" item 1.
- **`<Deferred>` tests only presence** (`vue3:862-872`). The fetch is `loadDeferredProps()`, driven by `page.deferredProps`, which only a server `DeferProp` creates.
- **Absent pagination already has a meaning.** It means `paginated(false)` today, because the block is emitted only when non-null (`src/Schema/Components/Table.php:533-534@051411c946`), and the selection total falls back to `rows?.length` (`../oriel-vue3/src/composables/orielSelection.ts:130`). A withheld table would read "All 0 selected", so the total is gated while withheld.
- **`records()` tables gain nothing.** Their data is the author's own code in `content()` (`src/Schema/Components/Table/Concerns/HasQuery.php:52-58@051411c946`), so deferring one withholds no work. It is refused.
- **"deferred" is already taken twice** on this node, by `columnManager.deferred` (`OrielTable.vue:203`) and by deferred filters (`src/Schema/Components/Table.php:365-369@051411c946`), so the wire name is something else.

## The decisions

Four rounds, where the round plan opened with two. The D2 verdict opened the other two, and each question it left open was restated once, as the checkpoint protocol requires. Verdicts are quoted verbatim.

- **D1, the mechanism: "B2: own records fetch (Recommended)".**
- **D2, the scope: "Both in one build".** This was **elected against the recommendation**, which was "Table only, file schema". The build therefore takes v5.8.0's schema deferral as well, and the size moves from M to L.
- **D2a, the schema half's trigger: "Viewport, as v5 (Recommended)".** D5's load-only verdict rested on v5's TABLE having no viewport variant (0 relevant `lazy` hits in `packages/tables`), so it did not settle the schema half.
- **D2b, which containers: "Outside a form only (Recommended)".** The measured reason: `OrielForm` seeds its state once, by walking field nodes at setup (`OrielForm.vue:253-267`), and `useForm` deep-clones those defaults (`:280-285`). Fields that arrived later would not be in the form's state and would not post. This is ADR-0077's L-falsifier, a node taking part in form state, and it stays filed.
- **D3, when to withhold: "Every full response (Recommended)".** This is ADR-0070's own rule for deferred regions. After a same-page action the table returns to its loader and one extra rebuild runs, which v5, deferring once per lifetime, never does. That is recorded as the price.
- **D4, failure: "Inherit table visit (Recommended)".** A failed follow-up behaves as a failed sort does today (Inertia's error dialog), and after dismissal the node stays on its loader until the next visit.
- **D5, the table's trigger: "Load only (Recommended)".** This is v5's own `wire:init`.
- **D6, addressing: "Keys + loaded-set header (Recommended)".** With a stateless server, "fill on any partial" would let the first section scrolled into view, or any sort, fill every deferred node on the page. v5 remembers per schema (`InteractsWithSchemas.php:198`); Oriel's renderer holds that memory and sends it.

## The elected shape, which is the build's contract

**Server.**

1. **`Table::deferLoading(bool|Closure $condition = true)`**, v5's name. It is refused on a `records()` table and inside a deferred region, where it would be redundant. The doctrine reason is the same for both: an accepted setting that does nothing is an inert control.
2. **`deferLoading()` on the display containers outside a form**: Section, Fieldset, Grid, Flex and a Tabs tab, which are the Oriel counterparts of v5's layouts that take a child schema. It is refused anywhere inside a `Form`, with the reason from D2b.
3. **Keys.** A table keys on its `id` (`Table::make(?string $id)`, `src/Schema/Components/Table.php:120@051411c946`) and a container on its `key()` (`src/Schema/Component.php:185`). A deferred node with no key, or two sharing one, are refused at serialization, which is v5's own `LogicException` rule.
4. **A request-aware pass in `Page`**, modelled on `prepareReactiveForms()` (`src/Page.php:189-250`), run from `envelope()` (`:159`) and `regionNodes()` (`:454`). On a full response every deferred node withholds. On a partial, a deferred node fills only when its key is in the loaded set. The partial test copies `PropsResolver.php:146` exactly, through `Header::PARTIAL_COMPONENT` (`Support/Header.php:35`). With no request, which is `envelope()` called directly, nothing withholds; that early return is the existing one at `:196-200`, and it leaves every parity test and fixture as it is.
5. **A withheld table** emits its chrome and its request state (sort, search, filters, column searches, group). It withholds rows, pagination, groups and summaries, and skips `searchedAndFilteredQuery()`. `reconciledSelection` stays OUTSIDE the withheld set, because a session flash lasts exactly one request (`Illuminate/Session/Store.php:181-183,233-240`) and the follow-up would lose it.
6. **A withheld container** emits itself, meaning its heading, description and chrome, and withholds its children and slots.
7. **The wire.** One prop on a withheld node, named at the build; it carries the trigger for a container. The protocol schema moves zero bytes, since node props are open (`protocol/oriel-protocol.schema.json:37-41`) and two shipped table fixtures already carry no `rows`. One node fixture pins each withheld shape.
   **The forward-compatibility cost is recorded rather than hidden.** A renderer that ignores the prop renders a withheld table's EMPTY STATE (`OrielTable.vue:339`, `displayRows = props.rows ?? []`, with `emptyStateHeading` always sent, `src/Schema/Components/Table.php:543@051411c946`). ADR-0002's ignore-unknown tolerance was written for props that add, not for a prop that says the others are incomplete. It is accepted before 1.0, with one first-party renderer.
8. **The loaded-set header**, named at the build. It travels client to server only and is read in `Page` only.

**Renderer.**

9. **The withheld table** paints its chrome and uses its existing loading body: skeleton rows under the real header row, with `aria-busy` (`OrielTable.vue:1307,1685`). To that it adds v5's announcement, a `role="status" aria-live="polite"` sr-only "Loading...", which the table lacks today. Selection totals stay gated until arrival.
10. **The withheld container** gets a `role="status" aria-busy` placeholder with a sr-only label, the ADR-0070 skeleton's own solution (`components/region/OrielRegionSkeleton.vue:64-70`). It uses its OWN IntersectionObserver that retries on re-entry, as v5's does, rather than `WhenVisible`, whose `onFinish` disconnects even on failure (ADR-0070 D4a).
11. **The trigger** is a watch on the withheld marker (`immediate`), never `onMounted`.
12. **One coalesced async follow-up per scope per tick**: the envelope once, and each region once. Each follows the path `scopedProps()` already returns and carries the loaded set.
13. **The loaded set is a page-level registry** provided by `OrielPage`, beside `orielRegionsKey`.

**Two divergences, recorded as the doctrine asks.**
- **The table keeps its header row while withheld,** where v5 withholds it. The columns are known client-side, and the reader is shown what is coming. A sort pressed before arrival is simply a state visit that fills the table.
- **A table can defer inside an eager region.** Its follow-up scopes to `regions.<name>`, which v5 has no analogue for.

**Interplay cells the build pins:**
- a deferred table in an eager region;
- one refused in a deferred region;
- a polling table (the poll starts after arrival; `Envelope::guardPollPlacement()` already region-gates polls);
- a saved view applied through `navigate()`, a partial that fills, against one picked through `OrielTableSavedViews`' full visit, which withholds again;
- a bulk action (a full visit with `preserveState`: withholds again, and the watch fires again);
- a reactive form elsewhere on the page, whose envelope re-evaluation carries the loaded set so nothing already loaded is withheld;
- a cell edit, which never navigates (`lib/nonVisit.ts`).

**Verification the build owes.**
- **Rule 9, at the request.** First paint carries no rows, and the table's SQL fingerprint is absent from it, with the from-clause positive control ADR-0070 used. The follow-up carries the expected `only` and the loaded set, and the rows arrive.
- **A11y.** axe in both modes on the loader and on arrival.
- **The loader window.** It needs an instrument that can hold a GET: `App\Http\Middleware\SlowSubmits` delays writes only, so the build extends it or aborts the follow-up's route.
- **The mutation seam**, named in advance: remove the withhold branch, so the table loads eagerly, and the first-paint fingerprint test goes red.

**SIZE: L.**
- The table half is **M**: the `serializeQuery()` split S-M, the `Page` pass S, and the renderer half S-M.
- The schema half is **S-M**: container setters and refusals XS-S, and the placeholder and observer S.
- The shared addressing is **S**: keys, the loaded-set header and the coalescer.

**FALSIFIER, the conditions under which L becomes XL:** if the loaded set must ride Inertia's OWN internal requests (ADR-0070's `loadDeferredProps`, prefetch) through a global listener, or if the loader window cannot be held by extending the existing instrument.

## Rejected, with their prices

- **A, envelope decomposition.** M with a declared key, or L plus a per-request regression without one. A second addressing root forever. It misses chrome-first. It is the better fit for per-node rendering, and if a consumer ever needs a deferred container to re-render alone, as v5's does, rather than with its page, A's shape is the upgrade path.
- **B1, a nested `DeferProp`.** It puts Inertia objects into the data tree and uses positional paths, for B2's fidelity at a higher price. Dominated.
- **C, relaxing the region guard.** S, but the table is still a region and there is no chrome-first.
- **D, refuse and document.** XS, and it overrides the standing election. It did not return, because B2 priced at the elected M.
- **Table only, file the schema half (D2's recommendation).** M. Overridden.
- **Withhold on a hard load only.** It never re-defers after an action, but every in-app arrival is a full visit with `X-Inertia`, so most visits would never defer at all.
- **Keep stale rows during a same-page refetch.** No flash, but after a bulk delete it briefly shows the rows the reader just removed. S more.
- **Contain a failure like a region.** S more, and it makes the table's first fetch fail differently from its own sort.
- **Load and visible for the table.** Past v5, and a viewport trigger fails differently (ADR-0070 D4a).
- **A load trigger for the schema half.** A collapsed section would fetch content nobody opened.
- **Containers inside a form.** It needs a late-field seam into `useForm` state and its ADR-0048 D2 and validation interplay. L to XL, and a form-state ADR comes first.
- **Fill everything on any partial.** Viewport deferral degrades as soon as a page has two deferred nodes.

## Found and filed, not fixed here

1. **An unguarded identity collision, shown by execution.**
   - **The probe.** A throwaway Pest test, deleted afterwards, with the tree clean. A `content()` table with `queryStringIdentifier('tasks')` beside a region named `tasks` passes BOTH guards, and both tables serialize with identity `tasks`. The control, two `content()` tables sharing `tasks`, is refused with "query string identity \"tasks\"".
   - **Why it passes.** `Envelope::guardTableIdentities()` is envelope-level by its own admission (`src/Schema/Envelope.php:225-227`) and never reads the region names it already holds.
   - **Fix shape.** Refuse a `content()` table whose identifier equals a declared region name, since `Envelope` has `$this->regions`. XS-S.
2. **`Page::envelope()`'s docblock names a second consumer that has no call site.** It says the select-all-matching rebuild calls it (`src/Page.php:151-153`), but `rg -- '->envelope\(\)'` over `src` and the playground's `app` returns only `src/Page.php:137@051411c946`. XS docs.
3. **`--warning` measures 1.90:1 against the light page background**, read by a canvas probe in the live playground. The icon color variant maps `warning` to `text-warning` (`../oriel-vue3/src/lib/colorVariant.ts:38`, consumed by `OrielIcon.vue:24`; `layout/OrielContainerIcon.vue:32` maps it to `text-warning!` in its own table), and WCAG 1.4.11 asks 3:1 of a meaningful graphic. No record of it was found: `contrast` has 7 hits in ADR-0010 and 3 in `08-theming.md`, none about `warning`. Filed unsized.

## R1. The rider: the selected row's fill, shipped at XS

**v5.**
- **The row.** `.fi-ta-row.fi-selected` paints `bg-gray-50 dark:bg-white/5` unless the row is striped, and puts a 2px `primary-600` (`primary-500` in dark) inset shadow on its first cell, mirrored in RTL (`packages/tables/resources/css/row.css:48-60`).
- **The binding.** `index.blade.php:2309` for a record row and `:1256` for a layout-mode record. Below `sm` a row restacks as a block and gets a `::before` bar instead (`table.css:38-47`).

**Oriel.**
- **The marker.** A ticked row carries `data-state="selected"`, the vendored `TableRow`'s own selection hook, with a fill and the 2px `--primary` edge on its first cell. The layout-mode row gets the same pair (`OrielTable.vue`, `table/OrielTableLayoutRow.vue`).
- **The fill is `bg-muted/40`, the stripe's weight, and the reason is a measurement.** The contrast of `--muted-foreground` was resolved through a canvas in the live playground. In light it is 4.71:1 on the page, 4.55 on `bg-muted/40`, 4.51 on `/50`, and **4.31 on the vendored `bg-muted`**, which fails; `--info` sits at exactly 4.50 there. Dark passes on every candidate (5.70 at worst). This agrees with the measurement `table/OrielTableCell.vue:267-270` already records (4.34:1). A gray column paints exactly that token (`lib/colorVariant.ts:40`).
- **It mirrors v5's own relation.** v5's selected fill and stripe are one colour too. Oriel does not restack rows below `sm`, so the mobile bar has no counterpart.

**Proof.**
- **Renderer.** +2 unit tests (1742 to 1744 passed): the marker lands on the ticked row only, never on a refused row under select-all-matching, and the vendored fill is merged away.
- **Browser.** +2 tests (755 to 757). They read the RESOLVED paint (fill against an unticked neighbour, the edge's `box-shadow`, and muted text composited on the fill at or above 4.5:1) and run axe on the ticked state in each mode.
- **Mutations, against committed work, each reverted by line number** with `git diff --quiet` afterwards:
  - dropping the `data-state` binding reds 2 unit and 2 browser tests;
  - dropping the `/40` override reds 1 unit test and the light browser test at "4.349 is equal to 4.5 or is greater than 4.5", while dark stays green, as measured;
  - the same edit makes `check:classes` refuse the build (exit 1).
- **Visual.** Both modes at 1280 by 900, with the resolved backgrounds read before each capture (`rgb(255, 255, 255)`, `rgb(10, 10, 10)`).

This closes ADR-0098's "Observed and filed" fill.

## Parity and the map

- **One row added:** `Deferred schema loading (per-container)`, `missing`, in Schema / layout. The board goes 255 to 256 rows, and `missing` 11 to 12.
- **One row moves nowhere:** `Async and live table loading` stays `partial`, and its residue now names this design.
- **The gap map.** It gains the new row as BUILD at S-M, and the Async cell is rewritten whole. The gap goes 26 to 27. The truncation ceiling stays at 22, because the cell rewritten was not one of the 22.

## Amendment 2026-09-23: BUILT

The contract above was executed in one build session at the elected L, and the XL falsifier held (below). Every member and interplay cell is accounted for by name here. Where the build departed from the contract's wording, the departure is recorded as a delta with its reason rather than written back into the contract, so the record above still reads as what was elected.

### Part 0 of the build

- **Baseline, and the exception it took.** 74 commits were unpushed at start (30 core, 15 renderer, 29 playground) and no push authorization was given, so the start suites ran first: core Pest 3655 passed, PHPStan clean, Pint passed; renderer 1744 passed with 1 skipped, typecheck and lint exit 0 (2 pre-existing warnings); playground Pint, format check and PHPStan passed with 549 feature tests passed. On origin, the core's and the renderer's latest CI runs were green, and the playground's `tests` workflow was still red at `b50a1d4` (2026-09-18, its sixth day).
- **The baseline browser suite** ran whole in both modes: 757 tests, 751 passed, 6 skipped each, and the verifier reported "7 documented exceptions, all still matching, over 353 scans". The run overlapped the first core commits, which were inert for every page that existed.
- **References re-confirmed, not inherited.** Filament v5.8.4 (`168ecae`) is still current stable by `git ls-remote`, and every v5 citation above was re-read on a fresh clone at the same lines. `inertiajs/inertia-laravel` is still 3.1.1 in the playground and 3.3.1 in core development; `diff -u` of `PropsResolver.php` shows DevTools recorder lines only, and `Support/Header.php` differs by one added constant (`PRECOGNITION`), with `PARTIAL_COMPONENT` at `:35` in both. `@inertiajs/core` and `@inertiajs/vue3` are 3.6.1 in both JavaScript repositories.
- **The two riders, red first.** Found and filed item 1 is FIXED: the probe was kept as a test and failed with "LogicException not thrown", and `Envelope::guardTableIdentities()` now refuses a `content()` table whose identity is a declared region name (`cd13a0b`), beside a positive control. Item 2 is FIXED as docs: `rg -- '->envelope\(\)'` over `src`, the playground's `app` and `routes` returns only `src/Page.php:140` (the control: 9 hits in `tests`), because ADR-0022 built select-all-matching on a shared table factory, and the docblock now says so (`1b84d3e`). Item 3 stays in the pool, unsized, as the design session filed it.

### The members, as built

1. **`Table::deferLoading()`**: built (`src/Schema/Components/Table.php`), refused on a `records()` table at serialization and inside a deferred region by the page pass. The region refusal is reported rather than thrown at the reader, because a load-deferred region is rescued (ADR-0070 D4a), so the region's own failure state shows.
2. **Containers**: built on Section, Fieldset, Grid, Flex and a Tabs tab through one concern (`src/Schema/Concerns/CanDeferLoading.php`) and one contract (`src/Schema/Contracts/DefersLoading.php`). Refused inside a `Form` and inside a modal action's schema, by `Component::refuseDeferredContainers()` over `reactiveComponents()`, which reaches a repeater's item templates too.
3. **Keys**: built. A table keys on its id, a container on `key()`, a tab on its derived key. A missing key or a shared one is a `LogicException`.
4. **The request-aware pass**: built as `Page::prepareDeferredNodes()`, run from `envelope()` and `regionNodes()`. The partial test copies Inertia's constructor exactly (`X-Inertia-Partial-Component` equal to the rendered component).
5. **A withheld table**: built as `serializeWithheldQuery()`, which reports the request state through the same resolvers and never touches the builder. `reconciledSelection` stays outside the withheld set. The poll is withheld with the rows.
6. **A withheld container**: built; see delta 2.
7. **The wire**: one prop, `withheld`, and the protocol schema moves zero bytes. Two fixtures pin the shapes, `nodes/table-withheld.json` and `nodes/section-withheld.json`, written from the builders' own output; no existing fixture moved.
8. **The loaded-set header**: `X-Oriel-Loaded`, each key URI-encoded and the set joined by commas, read in `Page` only.
9. **The withheld table's renderer**: built in `OrielTable.vue`: its own loading body under the real header row, `aria-busy`, v5's announcement in a polite live region present from first paint, select-all and the selection banner gated, the empty state never drawn.
10. **The withheld container's placeholder**: built as `components/region/OrielWithheldContent.vue`, the ADR-0070 skeleton with its shared label and its own IntersectionObserver, which keeps observing after a failure.
11. **The trigger**: a watch, never `onMounted`.
12. **The coalesced follow-up**: one `router.reload()` per scope per microtask, in `composables/orielDeferred.ts`.
13. **The registry**: provided by `OrielPage` beside `orielRegionsKey`, one per page mount.

### The interplay cells, as proven

- **A deferred table in an eager region**: its follow-up scopes to `regions.<name>` and fills there (core `PageDeferLoadingTest`, playground feature and browser tests on the demo's feed region).
- **One refused in a deferred region**: reported, and the region's rescue path shows (core test with `Exceptions::fake()`).
- **A polling table**: the poll is withheld with the rows and starts on arrival, and every tick names the loaded set (core, renderer and browser tests).
- **A saved view**: applying one is a state visit that carries the loaded set and fills, with no second follow-up; saving one is a full visit that re-keys the page, and the table asks again on mount (browser test). See delta 6 for why it re-keys rather than patches.
- **A bulk action**: a full visit with `preserveState`, which withholds again, and the watch fires a second follow-up (browser test).
- **A reactive form elsewhere on the page**: its re-evaluation carries the loaded set and supersedes a follow-up in flight, and the loaded table never returns to its loader (feature test, and a browser test whose sampler records it). The review found the cell's test counted rows only (rule 11's trap) while a PRE-EXISTING ADR-0048 defect re-rendered the table at its default order, because the re-evaluation endpoint carried none of the page's query; the renderer now posts with the page's query, and the cell asserts the order the reader sees. A follow-up that the re-evaluation's post cancels is asked for again (browser test).
- **A cell edit**: never a page request, so the loaded table stays loaded (browser test, with the PATCH itself as the positive control).

### Deltas from the contract

1. **The table's marker carries its trigger too** (`withheld: "load"`), so one vocabulary serves both node kinds, the same one a region's `deferred` marker uses. The contract named the trigger for a container only.
2. **A withheld container keeps its named slots.** The contract said it "withholds its children and slots". On these five containers the only named slots are Section's `after-header` (its header actions), `footer` and `aside`, and v5's own docs say "the section and its header will render immediately" (`schemas/docs/03-sections.md:187`), so withholding them would have diverged from v5 and from the contract's own "emits itself, meaning its heading, description and chrome". Only the children are withheld.
3. **One refusal was added**: a deferred table inside a deferred container. The container already defers it, and the table would then wait for a second rebuild after the first, which is worse than inert.
4. **The pass does not evaluate visibility**, and this was measured rather than chosen: the first draft pruned invisible subtrees, and four core tests threw "This closure reads or writes form state, which needs a reactive form" because a reactive field's condition reads state that exists only once its form serializes. The price is that two deferred nodes sharing a key are refused even when a condition would hide one, and the docs say so.
5. **The coalescer closes three races that Inertia leaves open**, each measured at `@inertiajs/core` 3.6.1. Inertia applies an async response to any page with the same component and path whatever its query (`shouldSetPage`, `:2614-2627`), so a follow-up landing after a newer visit would put the old state back. Three rules follow.
   - A same-scope state visit or reactive re-evaluation SUPERSEDES the follow-up in flight, through its cancel token.
   - A node that sees a newer response while still withheld RENEWS its follow-up. The follow-up leaves the waiting set in `onBeforeUpdate`, which runs before `page.set` (`:2593`), so a node never mistakes its own response for a newer one.
   - A follow-up reloads with `preserveUrl`. This one was FOUND BY THE BROWSER SUITE, red before the fix: the feed region's follow-up landed after a sort in the envelope and took `?sort=` off the address bar while the rows stayed sorted.
   A follow-up that LANDS without filling its node is capped at three, so a server that withholds a key the renderer names cannot become a request loop. Failures are not counted, so a container keeps retrying on re-entry, as v5's does.
6. **Premise correction: a same-page full visit usually RE-KEYS the page rather than patching it.** The corrections list above says six such visits "keep state and remount nothing" (`orielAction.ts:129,153,184`, `OrielForm.vue:1003`, `OrielTableSavedViews.vue:98,130`). Measured at 3.6.1, `router.visit()` defaults `preserveState` to false (`getPendingVisit`, `:3443-3456`), and the page component re-keys whenever it is false (`@inertiajs/vue3` `:579`). So only the bulk action (`orielAction.ts:188`) and the reactive post pass `preserveState: true`. The action and saved-view visits remount, and the table asks on mount. The watch covers both paths, which is why the trigger decision stands. Only the premise's count was wrong.
7. **The loader window needed two instruments, not one.** `SlowSubmits` gains a `slow_load` arm that holds only a GET naming a loaded set, and the in-page sampler reads the window through it. It cannot serve an assertion made from PHP, because Pest's browser server runs inside the test process, so the middleware's `usleep` blocks the test code too and every PHP-side assertion runs after the delayed response has landed. The axe scans and the sort-before-arrival race therefore hold the follow-up in the browser instead, through a test probe that queues the XHR and reports a cancel of an unsent request to Inertia by hand.
8. **The header is sent only while the set is non-empty**, so every partial on a page with no deferred node is byte-identical to before this record, and the existing tests that pin exact reload options stayed unchanged.
9. **`OrielModalHost` reaches the registry through the mounted page**, because a host-mounted component sits outside the page tree; only the refresh effect and the poll use that pointer.
10. **A cancelled follow-up's keys are OWED, and every page response is told to the registry** (the review's findings 1 to 3). Inertia cancels every async request when a visit leaves the path (`@inertiajs/core` `:3166-3171`), a superseding state visit can itself be interrupted by another (`:3172-3174`), and a redirect whose envelope is deep-equal keeps the old object (`preserveEqualProps`, `:2648-2658`), so a node's own props never saw the response. `OrielPage` now watches the page's props OBJECT, which is new on every response, and bumps a counter, and a node still withheld asks again while its key is owed. A FAILED follow-up leaves nothing owed, so D4's rule stands.
11. **The waiting set is per scope** (finding 4), and the shared-key refusal says what it always covered: one scope, the page's content or one region, because a region's content is built on its own request. A key used in two scopes is one entry in the loaded set.
12. **Three refusals were widened or narrowed** (findings 7 to 9). A form inside a withheld container is refused on the full response rather than as a 500 on the follow-up. A deferred container in a filter's schema is refused, because the page pass never sees it. A deferred table in a withheld container's named slot is allowed, because slots are sent at once. The refusals ask whether `deferLoading()` was CALLED rather than evaluating it, so they can run before any form serializes.

### The adversarial review

One read-only slice attacked the fetch and addressing logic against real `@inertiajs/core` 3.6.1 with only its HTTP client replaced, and confirmed TEN findings by execution; its probe files were created and deleted outside every tracked file.

- **Fixed, each red first:** 1 to 3 (a cancelled follow-up never asked again; delta 10), 4 (one key in two scopes; delta 11), 6 (the reactive endpoint dropped the page's query), and 7 to 9 (delta 12).
- **Already fixed when it reported:** 5, the follow-up taking `?sort=` off the address bar, which the browser suite had caught first (delta 5, third rule).
- **Recorded, not fixed:** 10. With `preserveUrl` a follow-up no longer writes the history entry, so Back or Forward into it restores the withheld page and fetches again. Inertia's own deferred loads do not pay this. It is the price of delta 5's third rule, and it is accepted.
- **Unconfirmed, and left as the review filed them:** the loading live region sits inside the table's `aria-busy` wrapper, so a screen reader may hold its announcement until the wrapper clears, which v5's own loader shares; an older follow-up can still land after a newer poll tick of the same region if the data changed in between.

The review also probed and saw hold: no query on the withheld path under filters, search, groups, a summary, a bulk action, saved views and reorder; the key encoding round trip; the form refusal inside repeater items and builder blocks; the attempt cap; the scope of `supersede`; and every renderer-issued partial carrying the header.

### The XL falsifier: held at L

- **The loaded set never had to ride Inertia's own requests, and the review's verdict agrees.** Inertia's internal loaders (`<Deferred>`, `WhenVisible`, prefetch) only fetch a region whose content has not arrived, so nothing already loaded sits inside what they re-render. A deferred container inside such a region arrives withheld and asks through its own follow-up. After a same-page full visit Inertia fetches a deferred region again, and its containers re-withhold, which is D3's own rule rather than a regression. No global listener exists.
- **The loader window was held by extending the existing instrument**, with delta 7's browser-side hold for the assertions a PHP test makes. The shape stayed inside L: the table half, the schema half and the shared addressing each landed at their priced sizes.

### Verification plan, line by line

- **Rule 9 at the request.** The first paint carries no rows, and neither table's from-clause reaches the database (the core `PageDeferLoadingTest` and the playground `OrielDeferLoadingTest` feature tests), with the positive control on the follow-up that names the table. In the browser, the follow-up carries `only: envelope` and the loaded set, one per scope, coalesced (`OrielDeferLoadingTest` browser test). Live on the Yerd site, the first paint sent exactly two follow-ups in one tick (`envelope` and `regions.feed`, each carrying `projects,feed`).
- **A11y.** axe runs on the held loader and on arrival, in light and dark (two browser tests), with the loader's text read before and after the scan so the scan provably saw it.
- **The loader window.** Held as delta 7 records, sampled every 40ms with a vacuity check.
- **The mutation seam.** Named in advance and run against committed work: deleting the page pass's `withhold()` call reds BOTH first-paint fingerprint assertions, the core's "not to contain 'defer_loading_orders'" and the playground's "not to contain 'from "projects"'", which now run before any marker read so the fingerprint is what fails. Restored from a file backup and verified with `git diff --quiet`. Every member's own mutant went red the same way, and the four client-side fixes were proven served, with both builds rebuilt and their literals counted down and back.

### Found and filed, not fixed here

1. **A default page size outside the declared options paints an empty per-page select, unguarded.** Found while building the demo: `paginationPageOptions([5])` with the default of 10 serves 10 rows and a blank "Rows per page" control. Unsized, to the pool.
2. **A poll can revert the address bar exactly as a follow-up did** (delta 5, third rule), by the same measured mechanism: a region's poll is an async reload without `preserveUrl`, and it is not superseded by a sort in its own region. This is reasoned from the mechanism and not yet confirmed by execution. XS-S, to the pool.
3. **Selecting a Select option through agent-browser also submitted the enclosing form** on this demo and on ADR-0070's `/oriel-deferred`, which predates this build. Pest's Playwright click does not reproduce it, so it may be the harness's click landing on the Save button beneath the closing listbox. Unsized and unconfirmed as a product defect.

## References

- **Filament v5.8.4** (`filamentphp/filament`, `168ecae`), fresh clone:
  - `packages/tables/src/Concerns/CanDeferLoading.php`, `packages/tables/src/Table/Concerns/CanDeferLoading.php`, `packages/tables/resources/views/index.blade.php`, `packages/tables/resources/css/{container,row,table}.css`;
  - `packages/schemas/src/Schema.php`, `packages/schemas/src/Concerns/InteractsWithSchemas.php`, `packages/schemas/resources/js/index.js`.
- **Inertia:** `inertiajs/inertia-laravel` v3.1.1 and v3.3.1 (`PropsResolver`, `Support/Header`, `DeferProp`, `OptionalProp`), and `@inertiajs/core` and `@inertiajs/vue3` 3.6.1.
- **Builds on:**
  - ADR-0077, the design-session shape;
  - ADR-0070, the region and its skeleton, trigger and failure lessons;
  - ADR-0039, the region guard;
  - ADR-0021, the envelope prop and the state-visit scoping;
  - ADR-0002, the tolerance this record prices;
  - ADR-0048, the form-state seam that bounds D2b;
  - ADR-0095, the verdict this designs;
  - ADR-0098, the fill R1 closes;
  - ADR-0016, the checkpoint protocol.

## Amendment 2026-09-24: two filings closed and one premise corrected (ADR-0100)

- **Found and filed 1, the blank per-page select: CLOSED.** The filing was half right. v5 derives an unset default (ten when offered, else the first option), so a guard on the resolved default would have refused v5-legal configurations. Built as the derivation plus a build-time refusal of an explicit default the options do not offer (ADR-0100 D2).
- **Found and filed 2, a poll reverting the address bar: CONFIRMED by execution and FIXED.** A held tick of the feed region's poll, released after a sort of the projects table, took `?sort=budget` off the address bar. The poll now reloads with `preserveUrl`, delta 5's third rule. A same-region sibling, older rows landing after a sort in the polled region itself, is filed in ADR-0100.
- **The form-bound price rests on a false premise.** This record priced deferral inside a form at L to XL on the reading that `OrielForm` seeds its state once, so a late field could never post. `OrielForm` already registers every field that appears after setup through `form.defaults(seeds)` (`../oriel-vue3/src/components/OrielForm.vue:987-1029`, ADR-0048), so the client half of the form-state record this record named as a prerequisite already exists. The row stays DECIDE; its server half is unpriced.

## Amended by ADR-0145 (2026-10-19)

The claim at :122 about keys needs one correction: a deferred Section with a heading derives its node key from the heading, and the key does go on the wire, because the renderer asks for a withheld node by `node.key`.

**Amendment (2026-11-27, ADR-0163).** `deferLoading(whenVisible: true)` withholds a table's rows with the `visible` trigger, fetched when the table enters the viewport; a lazy relation manager uses it by default.
