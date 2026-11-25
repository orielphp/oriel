# The consumer trial: what a real application needed from Oriel

Oriel was read against, and then drawn inside, one private production application: the trial consumer. ADR-0149 is the decision record; this document is the requirements ledger it points to. It names no consumer, host, route, screen, role, module or class, and carries no screenshot. What stays is what a reader of a public package can use: what an application of this shape needed, what Oriel lacked, what was built and where, and what is carried.

## The consumer, in technology terms

Laravel 13 on PHP 8.3, Vue 2.7 with the Options API beside a newer controller pattern, Bootstrap 3 with Sass, no Inertia, MySQL with one database per region, a legacy `utf8` connection charset, an algorithmic dark mode (a browser recolouring library rather than a class), and a Blade compiler that sanitises every raw echo. Its lists all run through one in-house table abstraction (a column interface of title, name, value, html, sortable, visible, fixed, priority), and its largest list draws 53 columns. Its authorization middleware maps the HTTP verb to a permission (GET to view, POST to create, and so on) and reads the resource off the route's controller class.

## How the trial ran

| Date | Session | What it did |
| --- | --- | --- |
| 2026-08-17 | The audit | Read only. Sized Oriel's inventory against the consumer's hottest screens, eight pattern classes, six readers. Found the substrate wall and six clusters of need. |
| 2026-08-27 | Re-verification | The field-types, responsive-collapse and next-and-previous needs re-read at the consumer's then HEAD. |
| 2026-10-26 | Trial one | A seven column list page drawn by Oriel inside the consumer's own shell, on its own query, behind its own authorization, tenancy and CSRF. Read only. |
| 2026-10-26 | Trial two | Writes on that page, then the consumer's largest list (53 columns, bulk and row actions, a modal form, filters, tags). |
| 2026-10-27 | Trial three | The partial rows of trial two, then table regions (ADR-0150) applied on the large list. |
| 2026-10-27 | Trial four | The collation guard and the consumer side's layout-save authorization. |

All consumer-side work lives on a private, unpushed branch in the consumer's own repository. Nothing from the consumer is copied into Oriel.

## The substrate wall

| Layer | Oriel requires | The consumer had | Crossed by |
| --- | --- | --- | --- |
| PHP | `^8.5` | `^8.3` | running the whole application under 8.5; one first-party helper casts `log(0)` to `int`, which 8.5 refuses, and needed a guard |
| Laravel | 12 or 13 | 13 | nothing |
| Transport | Inertia 3 | none | `inertia-laravel` on the Oriel routes alone, one Inertia middleware |
| View layer | Vue 3.5 | Vue 2.7 | a second Vite entry mounting Vue 3 through an npm alias, each SFC plugin fenced to its own directory, and a build check that fails when Vue 2 reaches the island |
| CSS | Tailwind v4 | Bootstrap 3 | Tailwind without preflight, a scoped reset, the utilities inside `@scope` so they cannot reach the host's shell (which shares class names such as `collapse`), every rem token restated in pixels against the host's 10px root |
| Spreadsheets | openspout 5 | openspout 4 through a spreadsheet wrapper | the consumer's export writer rewritten for openspout 5 (two breaks: the creator setter throws, and styles lost their setters) |

## The requirements ledger

Each line: what the consumer needed, in generic terms; what Oriel lacked; what was built and where, or what is carried, with its size.

### From the audit

| Need | Oriel lacked | Outcome |
| --- | --- | --- |
| A write that does not navigate, outside a table (settings that save on change, a form's autosave, a discount code applied in place) | one non-navigating write, the table cell edit | built, ADR-0068 |
| Country, currency, phone and address fields | no field type for any of them, since v5 has none | built, ADR-0076 (address carried to the compound items work, ADR-0062) |
| Saved, named, shareable list configurations, and named export layouts | nothing | built, ADR-0069 (saved views); the column order and hidden set ride on a view (ADR-0025 amendment) |
| Regions that load later, lazily, or on a poll | pieces in three places, no single answer | built, ADR-0070 |
| Responsive column collapse by priority, and a grid or list toggle | the `<td>` half | built, ADR-0126 (one responsive derivation); priority to breakpoint mapping stays a page decision |
| Next and previous inside a filtered set | nothing | built, ADR-0075, withdrawn 2026-11-25, see ADR-0075's amendment |
| A slider; relationship aggregate columns; extreme pagination links; file dimension and length limits | each absent | built, ADR-0105, ADR-0084, ADR-0071, ADR-0127 |
| A header the page composes, and a custom data source | no doctrine | settled, ADR-0100 to ADR-0103 |

The audit also recorded what the consumer confirmed rather than contradicted: a `fixed()` column (Oriel's extension, reached independently under the same name), the broadcast and notification-bell rejections, FormRequest as the single validation authority, marking every erroring tab, URL-is-state, and server-built chart config.

### From trial one

| Need | Oriel lacked | Outcome |
| --- | --- | --- |
| Ties broken by the key ascending whatever the primary's direction, as the consumer's lists do | the key tiebreaker followed the primary's direction, and `defaultSort()` refused the key as an undeclared column | built (XS), `TableOrderCompositionTest` |
| A row action addressed by another attribute than the key (a slug) | `url()` was a `{key}` template or a closure over the key | built in trial two (S): a closure asking for `$record` resolves per row onto `_actionUrls`; fixture `nodes/table-record-action-record-url.json` |
| A page registered inside a legacy route group that prefixes a controller namespace | `Page::route()` registered a string action, which the group prefixed | built in trial two (XS): `[$page, '__invoke']` |
| Interface strings under region qualified locales (`en_GB`) | strings only under `en`, so the loud-miss guard fired | built in trial two (XS): the `oriel` namespace falls back to the locale's language, `RegionLocaleStringsTest` |
| Sizes that honour a host's 10px root | two literal rem classes in vendored components | built in trial two (XS): restated as spacing steps, `no-literal-rem.test.ts` |
| The reactive endpoint authorized as the read it is, under a verb-mapped authorizer | the endpoint is a POST, so a verb-mapped authorizer asked create of a read, both ways | refused with a replacement (S): v5's `Page::canAccess()`, asked on the page and every endpoint, `PageCanAccessTest` |
| Relationship filter options under repository-level tenancy | options read the related model unscoped | documented (XS) on `tables/filters/overview` |
| Server-persisted column visibility | ADR-0025's divergence | refused in trial one, then built in trial three under ADR-0150 D3 |

### From trial two

| Need | Oriel lacked | Outcome |
| --- | --- | --- |
| A cell whose value no attribute holds (drawn from a column's own markup) | v5's `state()` and `default()` on columns and entries | built in trial three (S): `HasCellState`, `CellStateTest` |
| A select filter searching thousands of people through the application's own autocomplete | v5's `getSearchResultsUsing()` and `getOptionLabelUsing()` | built in trial three (S): over the options route, cut to `optionsLimit()`, `SelectFilterSearchResultsTest` |
| Sorting a custom field column stored in a JSON column | `jsonPath()` could not vouch for a sort attribute; the JSON column was unqualified (ambiguous on a join, MySQL 1052); a path ordered case-sensitively under the extract's binary collation | built in trial three (S), ADR-0038 amendment, `JsonPathSortColumnsTest` |
| The same order on a legacy `utf8` connection | the collation clause raised MySQL 1253 on the utf8mb4 extract | built in trial four (XS): `convert(<path> using <charset>) collate <collation>`, only with both keys configured; ADR-0038 amendment of 2026-10-27 |
| Host nodes inside the table (an export menu, a broadcast link), a filter drawn outside the table, server-persisted columns, saved-view shortcuts, attributes on the table's chrome | no region, no outside filter, no column endpoint, no shortcut bar, no chrome bag | built, ADR-0150 (D1 to D5) |
| v5's `FiltersLayout::Hidden` | the tenth layout case | recorded in ADR-0150's context; not needed |
| Seventeen bulk and nineteen row actions, a status select, header actions | nothing: page work Oriel already expresses | not Oriel gaps |

### From trials three and four

| Need | Oriel lacked | Outcome |
| --- | --- | --- |
| The column endpoint surviving a host middleware that calls `header()` on every response | it returned a bare Symfony `Response`, which has no `header()`, so the save failed 500 | built (XS): `response()->noContent()`, still a 204, `ColumnPersistenceTest` red behind a header-setting middleware |
| The column endpoint's CSRF requirement pinned on Laravel 12 and 13 | no Pest pin | built (XS), the same file |
| A reader who may only view saving their own column layout, under a verb-mapped authorizer | nothing on Oriel's side: the authorizer maps the column POST to create | consumer side (XS): the page's column route is exempted from the verb-mapped authorizer and requires authentication instead, through `PageRoutes::$columns`. A view-only reader saves a layout, a guest is refused, the page, reactive and options routes are unchanged |
| Saved-view shortcuts applied on the large list | built in Oriel (ADR-0150 D4), not applied on the consumer page | carried (S-M) |
| A JSON number ordering as a number | the vocabulary has no numeric cast | carried (M): numeric and formula field columns stay unsortable |
| Priority to breakpoint mapping on the large list | nothing: a page decision | carried (S) |

## The mapping, in general terms

The seven column page, the consumer's table abstraction against Oriel, after trial two: 12 same, 8 divergent, 2 missing over twenty-two lines.

| The consumer's table abstraction | Oriel | Fidelity |
| --- | --- | --- |
| a row checkbox | the table's selection with bulk actions | divergent: Oriel's selection spans pages and every matching row, the consumer's the current page only |
| an overflow menu with edit, delete and undelete | an action group with `url()` over the slug, `DeleteAction`, `RestoreAction` dispatching the consumer's own commands | same for edit; divergent for undelete (Oriel offers it on a deleted row, the consumer under the trashed filter) |
| a name column, translated through a joined alias | `TextColumn` with `formatStateUsing()` and `url()` | divergent: the default language only; Oriel's link styling |
| sortable value and order columns | `TextColumn::sortable()` | same |
| an updated column drawn relative, exported absolute | `since()` with `dateTimeTooltip()` | divergent: the absolute date is a tooltip |
| a created column hidden by default | `since()->toggleable(isToggledHiddenByDefault: true)` | divergent: Oriel's column manager shows it without a round trip, so the query selects it |
| `priority()` | none | missing: `visibleFrom()` exists, the mapping is a page decision |
| `fixed()` | none needed | same |
| server-saved column visibility | `toggleable()`, then ADR-0150 D3 | same after trial three |
| default order updated descending, ties by id ascending | `defaultSort(['updated_at' => 'desc', 'id' => 'asc'])` | same; under a clicked sort ties can differ |
| `?order=&dir=` | `?sort=-updated_at` | divergent: parameter names |
| page sizes 10, 25, 50, 100 | `paginationPageOptions()`, `extremePaginationLinks()` | same |
| a keyword search through the abstraction's own filter | the abstraction's filter fed `?search=` | same rows |
| a trashed select beside the heading | `TrashedFilter` in the filter popover | divergent: placement |
| a heading and a manager-only create link | `Heading` and a header `Action` | same |
| a feature intro, a saved view bar, active filter badges | none | missing in trial one; the saved view bar is carried above |

The 53 column list followed the same shape: its query, filters and cells are the consumer's own, every cell compared with the abstraction's drawn text in the consumer's tests, the column layout read and written through the consumer's own per-user store.

## The proof, in counts

| Surface | Tests | Oracle |
| --- | --- | --- |
| The seven column page | 17 | the consumer's table abstraction run on the same request |
| The 53 column list | 41 (151 assertions) | the same, plus the consumer's own commands for every write |
| The consumer's export suite | 31 | its own, after the openspout 5 rewrite |

Live, on the consumer's local site: a cross-site POST refused 419 and a same-origin one answered; a column layout written through Oriel's manager and restored byte-identical by id; axe at serious and critical with a positive control in both modes. Rows the checks wrote were counted before and after and restored by id.

## What is carried

| Item | Size | Ground |
| --- | --- | --- |
| Saved-view shortcuts on the large list | S-M | built in Oriel, not yet applied on the consumer page |
| Two dark-mode `color-contrast` findings on the search input and the export trigger (`rgb(10, 10, 10)` on `rgb(36, 37, 37)`) | S, cause open | no rule the page's sheets enumerate yields that colour; the dark screenshot draws both light, and the host's recolouring library forces their colour; predates trial three's stylesheet fix |
| The host's recolouring library paints a modal overlay opaque | none on Oriel's side | the library's fallback sheet paints every element's background `!important`; the host's seam |
| PJAX navigation into the island | unproven | the island mounts on a full page load |
| Performance at production list sizes | unproven | local accounts hold at most 24 rows |
| A JSON number ordering as a number | M | the sort vocabulary has no numeric cast |

## Two consumer defects, reported to the consumer's maintainer

- An export test keys its expected rows by field titles drawn from an unseeded Faker `word()` per field, so two fields can share a title (or a title can match a fixed header) and collapse into one key, which fails the test rarely and at random.
- A response middleware calls `->header()` on whatever response comes back; a Symfony file or streamed response has no such method, so it fails on those, where `->headers->set()` would not.
