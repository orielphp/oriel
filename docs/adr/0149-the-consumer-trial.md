# ADR-0149: The consumer trial

Status: accepted (2026-10-26). Gate 2 of the 1.0 readiness read (ADR-0125). The requirements ledger and the generalised mapping are in `docs/consumer-trial.md`; this record holds the decisions and what they rest on.

## Context

The consumer audit (2026-08-17, summarised in `docs/consumer-trial.md`) sized Oriel against a private production application, the trial consumer, and found a substrate wall rather than a capability gap: PHP 8.3 against Oriel's 8.5, no Inertia, Vue 2.7 against Vue 3, Bootstrap 3 against Tailwind v4. Every verdict in that audit was a reading. Gate 2 asks for one page built across the wall, so that the reading meets a running consumer before 1.0.

## Decision

**D1. The substrate is an Inertia page and a Vue 3 island, and the consumer keeps its shell.** Inertia's middleware runs on the Oriel routes only, with a root view that extends the consumer's own full-page layout, so its header, menus and footer stay its own and Oriel draws only inside the content area. The client is a second Vite entry mounting Vue 3, `@inertiajs/vue3` and `@orielphp/vue3` (published as `@orielphp/vue3` since 2026-11-06; written as `@oriel/vue3`, see ADR-0001:33) on its own element. Vue 3 is an npm alias beside the root Vue 2.7; the Vue 2 plugin is scoped outside the island's directory and the Vue 3 plugin inside it, at the hook level, because both claim every `.vue` sub-request whatever their `include` says. The alternatives were rejected: consuming the Envelope JSON without Inertia forfeits `Page`, the Effect channel and partial reloads, and needs a renderer written from scratch for Vue 2; a whole-app Vue 3 migration is not a trial.

**D2. The page is a seven column list, over the consumer's own query.** Chosen from the consumer's list pages on the brief's criteria (a Blade list, at most eight columns, one filter, rows in the local database, no export); its rows exist in two local accounts, which the tenancy proof needed. The Oriel table's query is the consumer's own filter pipeline less the three filters the table owns (order, pagination, trashed), so tenancy, the translation join and the keyword search are the consumer's own code rather than a port of it.

**D3. The consumer's table abstraction is the test oracle.** The consumer's own test asserts that the Inertia response's wire rows carry the same ids, in the same order and with the same names, as its table abstraction produces for the same request, across a tie on the default sort, a keyword search and a row of another account, and that the Oriel page and the original page refuse and admit the same readers. A sixth test reads the rendered markup the client parses, because the first five passed while the live page drew nothing.

**D4. One core change ships, the rest is filed.** Within the trial's S cap, the only Oriel change built is the declared key tiebreaker (XS): a table may name its query model's key in `defaultSort()` without declaring it a column, which states the key's direction under any primary. Everything else the page needed is filed with a size: a row action URL over a non-key attribute (S), the reactive endpoint as a read served over POST (S), namespace-proof `Page::route()` (XS), interface strings for region-qualified locales (XS), two literal rem sizes in the vendored components (XS), and a documentation note on relationship filter options under repository-level tenancy (XS).

## The compatibility probe

The consumer boots and its picked module's tests pass under PHP 8.5, with one vendor deprecation (`ReflectionProperty::setAccessible()`). The live check then found what the module's tests did not reach: signing in throws under 8.5, because a first-party helper casts `-INF` to `int`. Adding Oriel also moves the consumer's openspout from v4 to v5, which its exports call directly, and the move breaks them: 10 of its export suite's 30 tests error on openspout v5 refusing `setCreator()`. Neither is a defect of Oriel; both are costs of adoption that the audit's table did not show.

## The mapping, in summary

Twenty-two behaviours of the consumer's table abstraction mapped: 11 the same, 7 divergent, 4 missing. The divergences are presentation and addressing (the edit link, parameter names, the trashed choice in a popover, column visibility kept in the browser as ADR-0025 decided) and one data path (the name's fallback language). The missing four are the row checkbox and the delete (writes the trial did not yet offer), responsive priorities (expressible through `visibleFrom()`, a page decision not made), and a feature intro and saved views bar (out of scope).

## The gap ledger, in counts

One built (XS), six filed (two S, four XS), two refused with grounds (server-side column persistence, ADR-0025's recorded divergence; responsive priorities, expressible already). Four further findings are the host's seams rather than Oriel's: the consumer's authorization reads the controller class; its Blade compiler sanitises every raw echo and so entity-escapes `@inertia`'s page object; its legacy route group prefixes string actions; and its dark mode is a recolouring library, which recolours the page and leaves the island's stylesheet alone.

## The adversarial review

One read-only reviewer probed authorization, connection selection, CSRF and the Vite scoping. It found one real defect: the reactive endpoint is a POST that re-renders the page, the consumer authorizes a POST as `create`, so a role that may create but not view could read every row. Proven red with that role, fixed in the consumer's page (which asks for `view` itself), and filed against Oriel as the read-over-POST seam. It found the build would ship Vue 2 silently if a Vue 3 package were left off the island's importer list; the build now fails on it, proven by a positive control. Connection selection and CSRF were clean, and tenancy was clean on every path this page uses, with one latent path (relationship filter options) filed as documentation.

## What the trial proves and does not prove

It proves that an Oriel page runs inside this application behind the application's own authorization, tenancy and CSRF (a cross-site POST refused with 419, live), inside the application's own shell, on the query its list already runs, with the same rows in the same order, and with no serious or critical axe finding in either mode where the page it replaces has four. It proves the wall is crossable at a known price: PHP 8.5 for the whole application, an openspout major, two Vue majors in one build, and four host seams.

It does not prove a write path, PJAX navigation into the page, behaviour at production list sizes, the fallback language path, or anything beyond a seven-column list. It did not decide the `Upload::claim()` candidate, since the page has no upload.

## Consequences

Gate 2 is met for its stated scope. The filed items are 1.0-relevant only if the consumer adopts Oriel; none blocks a tag. The consumer's branch is its maintainer's to keep, rework or drop.

## Amendment (2026-10-26, second session): the writes and module two

The maintainer's goal for the session: "the goal now isn't to do a perfect swap, but instead try to address any missing things in Oriel so that we can do a good job when it comes to it."

**D4 is superseded for the six filed gaps.** Five are built and one is refused with a replacement: a row action's `url()` closure over the record resolves per row onto the reserved `_actionUrls` row key (a new fixture, the wire's reserved names now 43); v5's `Page::canAccess()` authorizes the reactive re-render as the read it is (ADR-0048's amendment), replacing the read-over-POST alternative; `Page::route()` registers class and method pairs; the `oriel` namespace's strings fall back to the locale's language; the literal rem sizes are spacing steps, under a third ground for a vendored edit; the relationship filter options' tenancy is documented. The consumer's own shims for three of them are removed.

**D5. Writes run inside the consumer behind its own gates.** Bulk and row writes on two pages (delete, undelete, archive, unarchive, tag, untag) dispatch the consumer's own commands. The write methods live on the page class, so the consumer's verb-mapped authorizer reads the page's permission resource and asks what its own routes ask; ids come from Oriel's `selectedKeys()`, then the consumer's request classes and its scope restriction run over them. Proven against the consumer's test database with its commands as the oracle, and live on rows the session created and removed by id.

**D6. The second module is the consumer's largest list, over its own pipeline.** The page draws the default view and the selected form's custom-field columns from the consumer's own query, filters and enhancers (Eloquent's `afterQuery()`), its filter tray as Oriel filters whose options are read off the consumer's own markup, and three context selectors as component hatch nodes. The table abstraction is the oracle for ids, order and cell texts.

**What is now proven that the first session did not prove:** a write path (selection across pages, bulk and row actions, confirmations, a modal form) inside the host, behind its authorization, request classes, scope restriction and CSRF; the component hatch inside a host; a second module at no build cost; and that sign-in works under PHP 8.5 once the host stops passing a zero to the helper above.

**Costs of adoption found.** openspout v5 breaks the consumer's exports twice (`setCreator()` and `Style`'s setters), fixed on its branch; the PHP 8.5 helper defect reaches most commands, shimmed on the consumer side with the upstream patch written out for its maintainer; one consumer configuration nested where its reader cannot find it, recorded and left alone.

**The review found one state leak and fixed it.** The consumer's table abstraction narrows a request-scoped repository to the selected form, which would turn off the consumer's handlers' form conditions; its exploit was not reachable, and writes now resolve a fresh repository regardless.

**New Oriel gaps, all filed:** v5's column and entry `state()` and `default()` (S to M; two parity rows to partial, one of which had claimed them), v5's `SelectFilter::getSearchResultsUsing()` and `getOptionLabelUsing()` (S; one row to partial), a custom-field column's JSON-path sort (S to investigate). Five placement decisions go to the maintainer as ADR-0150.

## Amendment (2026-10-27, third session): the partial rows and the regions on the consumer

**The three filed gaps are built**, each red first with its docs page and parity row in the same commit: v5's `state()` and `default()` on every column and entry through one shared trait (the TextColumn and TextEntry rows full); v5's `SelectFilter::getSearchResultsUsing()` and `getOptionLabelUsing()` over the page's options route (the relationship select filter row full); and a custom-field column's JSON-path sort, which needed three compile changes recorded in ADR-0038's amendment. The consumer page uses each: its cells are drawn through `state()` (an icon column excepted), the person filter answers through the consumer's own autocomplete instead of embedding up to 1000 names, and text-like field columns sort in the order the consumer's own order clause gives.

**ADR-0150 is applied on the large list.** An export dropdown and a broadcast link sit in `toolbarEnd()`; the column layout is the consumer's own per-user setting, loaded and saved through its own services, so a layout saved on either page draws on the other; the table, toolbar and pagination carry hooks through the attribute bags; the keyword search stays the table search, and no tray filter is drawn inline, so `placement()` has no use there. The selection is capped at the consumer's largest page (100), since its delete loop runs one command per id inside the request.

**What is newly proven:** host content in the table's regions over the host's own data, and a server-persisted column layout shared with the host's own page through the host's own command. **Found on the way and fixed in Oriel:** the columns endpoint answered with a bare Symfony response, which a host middleware calling `header()` could not handle (ADR-0150's second build note).

**Not done:** the saved-view shortcuts (S-M, carried). The live checks proved the column round trip on the reader's own row (restored byte-identical), and found that every confirmation dialog drew static below the page because of how the island's `@scope` treats a teleported root, fixed on the consumer side. Two dark `color-contrast` findings on the search input and the export trigger remain with an open cause.

**Correction (2026-10-27, measured).** The third session's report counted +42 core tests and an earlier correction here counted 36; both were wrong. Measured by running each file at the session's first and last commits (`dd502d27`, `81af34cf`; `81af34cf` is the rewritten live-checks commit, the third session's last and the base the fourth session started from, and the session's report commit `3afd1d66` is its parent), the third session added 37 executed tests: `CellStateTest` 18, `SelectFilterSearchResultsTest` 7, `JsonPathSortColumnsTest` 10, and `ColumnPersistenceTest` 9 to 11 (+2); that is +30 by static count of `it()`/`test()` declarations, the difference being dataset rows. The fourth session (`81af34cf` to `54c79504`) added 4 executed tests, all of them collation dataset rows in `JsonPathSortColumnsTest`, and none by static count. No suite totals are given for the third session's commits because none was measured there; the suite at `54c79504` ran 7607 tests under `pest --ci` (measured 2026-10-29).

## Amendment (2026-10-27, fourth session): the collation guard

**The collation order raised MySQL 1253 on a utf8 connection,** which the consumer runs in production; the trial's tests ran on utf8mb4. Fixed in Oriel: the path is converted to the connection's charset before it is collated, and orders binary when either key is unconfigured (ADR-0038's amendment of today).

**A reader who may only view could not save a column layout,** because the consumer's authorizer maps the column POST to create. Fixed on the consumer side by exempting the page's column route from that authorizer and requiring authentication on it, through `PageRoutes::$columns`; no Oriel change.

