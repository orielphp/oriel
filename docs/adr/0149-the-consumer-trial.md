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
