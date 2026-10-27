# ADR-0149: The consumer trial

Status: accepted (2026-10-26). Gate 2 of the 1.0 readiness read (ADR-0125). The detail, the mapping table, the screenshots and the gap ledger are in `docs/consumer-trial.md`; this record holds the decisions and what they rest on.

## Context

`docs/consumer-trial.md` (2026-08-17) sized Oriel against the trial consumer, the maintainer's company application, and found a substrate wall rather than a capability gap: PHP 8.3 against Oriel's 8.5, no Inertia, Vue 2.7 against Vue 3, Bootstrap 3 against Tailwind v4. Every verdict in that audit was a reading. Gate 2 asks for one page built across the wall, so that the reading meets a running consumer before 1.0.

## Decision

**D1. The substrate is an Inertia page and a Vue 3 island, and the trial consumer keeps its shell.** Inertia's middleware runs on the one route only, with a root view that extends the trial consumer's own `layouts.page`, so the trial consumer's header, menus and footer stay the trial consumer's and Oriel draws only inside the content area, the division the audit's navigation section predicted. The client is a second Vite entry mounting Vue 3, `@inertiajs/vue3` and `@oriel/vue3` on its own element. Vue 3 is the `vue3` npm alias beside the root Vue 2.7; the Vue 2 plugin is scoped outside the island's directory and the Vue 3 plugin inside it, at the hook level, because both claim every `.vue` sub-request whatever their `include` says. The alternatives were rejected: consuming the Envelope JSON without Inertia forfeits `Page`, the Effect channel and partial reloads, and needs a renderer written from scratch for Vue 2; a whole-app Vue 3 migration is not a spike.

**D2. The page is the payment methods ListTable, over the ListTable's own query.** Chosen from 59 ListTables on the brief's criteria (a Blade list, at most eight columns, one filter, rows in the local database, no export); its rows exist in both local accounts, which the tenancy proof needed. The Oriel table's query is the ListTable's filter pipeline less the three filters the table owns (order, pagination, trashed), so tenancy, the translation join and the keyword search are the trial consumer's own code rather than a port of it.

**D3. The ListTable is the test oracle.** The trial consumer's own test asserts that the Inertia response's wire rows carry the same ids, in the same order and with the same names, as the ListTable produces for the same request, across a tie on the default sort, a keyword search and a row of another account, and that the page and the ListTable page refuse and admit the same readers. A sixth test reads the rendered markup the client parses, because the first five passed while the live page drew nothing.

**D4. One core change ships, the rest is filed.** Within the spike's S cap, the only Oriel change built is the declared key tiebreaker (core `aca6632`, XS): a table may name its query model's key in `defaultSort()` without declaring it a column, which states the key's direction under any primary. Everything else the page needed from Oriel is filed in `docs/SITE-PLAN.md` with a size: a row action URL over a non-key attribute (S), the reactive endpoint as a read served over POST (S), namespace-proof `Page::route()` (XS), interface strings for region-qualified locales (XS), two literal rem sizes in the vendored components (XS), and a documentation note on relationship filter options under repository-level tenancy (XS).

## The compatibility probe

The trial consumer boots and its picked module's tests pass under PHP 8.5.12, with one vendor deprecation (`ReflectionProperty::setAccessible()` in vendor-api). The live check then found what the module's tests did not reach: signing in throws under 8.5, because the first-party `trialconsumer/platform` `size_formatter()` casts `-INF` to `int`. Adding Oriel also moves the trial consumer's openspout from v4 to v5, which its exports call directly, and the move breaks them: 10 of the Exports suite's 30 tests error on openspout v5 refusing `setCreator()`. The spike branch carries that regression unfixed. Neither is a defect of Oriel or of the spike; both are costs of adoption that the audit's table did not show.

## The mapping, in summary

Twenty-two ListTable behaviours mapped: 11 the same, 7 divergent, 4 missing. The divergences are presentation and addressing (the edit link from the name cell rather than an overflow menu, parameter names, the trashed choice in a popover, column visibility kept in the browser as ADR-0025 decided) and one data path (the name's fallback language). The missing four are the row checkbox and the delete (writes the spike did not offer), responsive priorities (expressible through `visibleFrom()`, a page decision not made), and the intro bar intro and saved views bar (out of scope).

## The gap ledger, in counts

One built (XS), six filed (two S, four XS), two refused with grounds (server-side column persistence, ADR-0025's recorded divergence; responsive priorities, expressible already). Four further findings are the host's seams rather than Oriel's, recorded in `docs/consumer-trial.md`: the trial consumer's authorization reads the controller class, its sanitising Blade compiler entity-escapes `@inertia`'s page object, its legacy route group prefixes string actions, and its dark mode is DarkReader, which recolours the page and leaves the island's stylesheet alone.

## The adversarial review

One read-only reviewer probed authorization, connection selection, CSRF and the Vite scoping. It found one real defect: the reactive endpoint is a POST that re-renders the page, the trial consumer authorizes a POST as `create`, so a role that may create but not view payment methods could read every row. Proven red with that role, fixed in the trial consumer page (which asks for `view` itself), and filed against Oriel as the read-over-POST seam. It found the build would ship Vue 2 silently if a Vue 3 package were left off the island's importer list; the build now fails on it, proven by a positive control. Connection selection and CSRF were clean, and tenancy was clean on every path this page uses, with one latent path (relationship filter options) filed as documentation.

## What the trial proves and does not prove

It proves that an Oriel page runs inside this application behind the application's own authorization, tenancy and CSRF (a cross-site POST refused with 419, live), inside the application's own shell, on the query its list already runs, with the same rows in the same order, and with no serious or critical axe finding in either mode where the page it replaces has four. It proves the wall is crossable at a known price: PHP 8.5 for the whole application, an openspout major, two Vue majors in one build, and four host seams.

It does not prove a write path (selection, bulk actions, modals, the Effect channel never ran inside the trial consumer), PJAX navigation into the page, behaviour at the trial consumer's real list sizes, the fallback language path, or anything beyond a seven-column list. It did not decide the `Upload::claim()` candidate, since the page has no upload. Real-world use beyond one read-only list remains a claim.

## Consequences

Gate 2 is met for its stated scope. The four filed items are 1.0-relevant only if the maintainer adopts Oriel in the trial consumer; none blocks a tag. The trial consumer branch is the maintainer's to keep, rework or drop, and its island mechanism will need reconciling with the separately written one on the trial consumer's `feature/feature-branch`.

## Amendment (2026-10-26, second session): the writes and module two

The maintainer's goal for the session: "the goal now isn't to do a perfect swap, but instead try to address any missing things in Oriel so that we can do a good job when it comes to it." The detail, the mapping and the screenshots are in `docs/consumer-trial.md`'s second section.

**D4 is superseded for the six filed gaps.** Five are built and one is refused with a replacement: a row action's `url()` closure over the record resolves per row onto the reserved `_actionUrls` row key (core `cc901e4`, renderer `e3b0efe`, a new fixture, the wire's reserved names now 43); v5's `Page::canAccess()` authorizes the reactive re-render as the read it is (core `7b75ea0`, ADR-0048's amendment), replacing the read-over-POST alternative; `Page::route()` registers class and method pairs (`a6a0436`); the `oriel` namespace's strings fall back to the locale's language (`2570ce8`); the literal rem sizes are spacing steps, under a third ground for a vendored edit (renderer `628ed88`); the relationship filter options' tenancy is documented (`dce523d`). The trial consumer's own shims for three of them are removed.

**D5. Writes run inside the trial consumer behind the trial consumer's own gates.** Bulk and row writes on two pages (payment methods; large list: delete, undelete, archive, unarchive, tag, untag) dispatch the trial consumer's own commands. The write methods live on the page class, so the trial consumer's `Authorize` reads the page's `$resource` and the VerbAuthorizer asks what the trial consumer's own routes ask; ids come from Oriel's `selectedKeys()`, then the trial consumer's request classes and its chapter restriction run over them. Proven against `consumer_test` with the trial consumer's commands as the oracle, and live on rows the session created and removed by id.

**D6. The second module is the trial consumer's largest list, over the ListTable's own pipeline.** The large list page draws the ListTable's default view and the selected form's custom-field columns from the ListTable's own query, filters and enhancers (Eloquent's `afterQuery()`), its tray as Oriel filters whose options are read off the trial consumer's own markup, and the state, season and form selectors as component hatch nodes. The ListTable is the oracle for ids, order and cell texts.

**What is now proven that the first spike did not prove:** a write path (selection across pages, bulk and row actions, confirmations, a modal form) inside the host, behind its authorization, request classes, chapter restriction and CSRF; the component hatch inside a host; a second module at no build cost; and that sign-in works under PHP 8.5 once the host's bus stops passing a zero to `size_formatter()`.

**Costs of adoption found, beyond the first spike's.** openspout v5 breaks the trial consumer's exports twice (`setCreator()` and `Style`'s setters), fixed on the branch; `size_formatter()` throws on most commands under 8.5, shimmed in the trial consumer's bus with the platform patch written out for the maintainer; the trial consumer's `archived_set` config is nested where its reader cannot find it, recorded and left alone.

**The review found one state leak and fixed it.** The ListTable narrows the request-scoped `EntryRepository` to the selected form, which would turn off the trial consumer's handlers' form conditions; its exploit was not reachable (the trial consumer's `FormReset` drops an archived form on the write routes), and writes now resolve a fresh repository regardless.

**New Oriel gaps, all filed:** v5's column and entry `state()` and `default()` (S to M; two parity rows to partial, one of which had claimed them), v5's `SelectFilter::getSearchResultsUsing()` and `getOptionLabelUsing()` (S; one row to partial), a custom-field column's JSON-path sort (S to investigate). Five placement decisions go to the maintainer as ADR-0150.

**What remains unproven:** the remaining actions, the trial consumer's exports and saved views from an Oriel page, PJAX navigation into the island, real list sizes, and the conditional columns and filters the local account does not enable.

## Amendment (2026-10-27, third session): the partial rows and the regions on the trial consumer

Round two of module two. The detail and the mapping are in `docs/consumer-trial.md`'s third section.

**The three filed gaps are built**, each red first with its docs page and parity row in the same commit: v5's `state()` and `default()` on every column and entry through one shared trait (the TextColumn and TextEntry rows full); v5's `SelectFilter::getSearchResultsUsing()` and `getOptionLabelUsing()` over the page's options route (the relationship select filter row full); and a custom-field column's JSON-path sort, which needed three compile changes recorded in ADR-0038's amendment (`jsonPath()` vouching for a path sort attribute, the JSON column qualified with its table, and a JSON path ordered under the connection's collation on MySQL and MariaDB). The trial consumer page uses each: every ListTable cell is drawn through `state()`, the participant filter answers through the trial consumer's own autocomplete instead of embedding up to 1000 names, and text-like field columns sort in the order the trial consumer's own `orderByClause()` gives.

**ADR-0150 is applied on the large list page.** The export dropdown (the trial consumer's default and custom layouts from its own composer, as links carrying the trial consumer's own filter keys) and the broadcast link sit in `toolbarEnd()`; the column layout is the trial consumer's own per-user setting, loaded through `SettingsService` and saved through `ReorderLayoutCmd`, so a layout saved on either page draws on the other; the table, toolbar and pagination carry `data-consumer-*` hooks through the bags; the keyword search stays the table search, and no tray filter is drawn inline on the trial consumer, so `placement()` has no use there. The selection is capped at the trial consumer's largest page (100), since its delete loop runs one command per id inside the request.

**What is newly proven:** host content in the table's regions over the host's own data, and a server-persisted column layout shared with the host's own page through the host's own command. **Found on the way and fixed in Oriel:** the columns endpoint answered with a bare Symfony response, which the trial consumer's `HeaderMiddleware` middleware could not set a header on (ADR-0150's second build note).

**Not done:** the saved-view shortcuts (the trial consumer's views carry a `shortcuts.list` flag that maps to `SavedView::shortcut()`, but the page has no saved views wired to the trial consumer's `searches` rows; S-M, carried); nothing else: the live checks ran once the maintainer gave a sign-in, proved the column round trip on the reader's own row (restored byte-identical), and found that every confirmation dialog drew static below the page because of how the island's `@scope` treats a teleported root, fixed on the trial consumer's branch. Two dark `color-contrast` violations on the search input and the Export trigger remain with an open cause.
