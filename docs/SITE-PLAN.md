# Documentation site plan

The plan for Oriel's Mintlify site: the navigation tree, the screenshot pipeline, the guard and the batches. The navigation tree and the trim verdicts in [the inventory](SITE-INVENTORY.md) await the maintainer's election. The tone rules live in [the tone guide](STYLE.md).

## Where things stand

The site lives in `docs/`: `docs.json` at the root, one `.mdx` file per page in folders that mirror the navigation (`forms/text-input.mdx`), images under `docs/images/`. `.mintignore` excludes every `.md` file, `adr/`, `bin/` and the generated parity HTML, so the legacy pages, the instruments and the decision records are never published, indexed or reachable by URL. Mintlify serves `llms.txt` and its MCP server from the published pages automatically.

To work on the site locally, run `npm run docs:dev` (the preview at `http://localhost:3333`), `npm run docs:links` (Mintlify's link check), `npm run docs:screenshots [prefix]` (regenerate images) and `npm run docs:check` (the guard, the snippet runner, Mintlify's strict build validation and the link check together). None of them installs anything; Mintlify runs through `npx` at a pinned version.

Hosting (not set up yet): Mintlify builds from the GitHub repository. Turn on the "docs.json is in a subdirectory" toggle in the dashboard's Git Settings with the path `/docs`; after that every push to `main` deploys. The site serves at `<subdomain>.mintlify.site` until a custom domain is added under Custom domain setup (two TXT records, then a CNAME to `cname.mintlify.builders`).

Batches 1 to 13 are finished: all one hundred and seven pages in the tree are live in `docs.json`, and every legacy page is deleted. Release notes are not site content (see the Release notes section). `docs.json` lists only finished pages. A stub per planned page would render the whole tree today, but every stub would also be published, searched and handed to agents through `llms.txt` and the MCP server as an empty page, and the guard would need an exemption for pages without content. Listing finished pages keeps the published site true at every commit; this file holds the full tree instead.

## Navigation tree

Size is the writing effort: XS under an hour of source, S one sitting, M a long page or a page assembled from several sources. Screenshots name the playground page that supplies them, or a MISSING entry from [the list below](#missing-demo-pages). Sources are paths under `docs/`.

### Introduction

| Page | Purpose | Sources | Screenshots | Size | Batch |
|---|---|---|---|---|---|
| `introduction/overview` | What Oriel is, when to use it, how the PHP and Vue halves fit | 01-introduction, 03-rendering-schemas | none | S | done |
| `introduction/getting-started` | Install both packages, render the first page | 02-installation, 03-rendering-schemas, 15-pages | `/oriel-check` (DONE; MISSING 10 for a matching page) | S | done |

### Schemas

| Page | Purpose | Sources | Screenshots | Size | Batch |
|---|---|---|---|---|---|
| `schemas/overview` | Composing components, visibility, operations, keys | 13-closures (visible/hidden), 16-resources (operations) | none | S | done |
| `schemas/section` | Section: heading, description, icon, collapsible, aside, footer, header actions | 04-components/02-section | `/oriel-container-chrome`, `/oriel-check`; MISSING 3 for the plain set | S | done |
| `schemas/grid` | Grid columns, responsive breakpoints, column span and start | 04-components/06-grid | `/oriel-dashboard`; MISSING 4 | S | done |
| `schemas/flex` | Flex rows, grow, alignment, reflow | 04-components/09-flex | `/oriel-fused-group`; MISSING 4 | S | done |
| `schemas/fieldset` | Fieldset grouping | 04-components/07-fieldset | `/oriel-team-membership` | XS | done |
| `schemas/tabs` | Tabs, icons, badges, persisted tab | 04-components/08-tabs | `/oriel-profile` | S | done |
| `schemas/wizard` | Wizard steps, step validation, skippable, submit | 04-components/10-wizard | `/oriel-wizard`; MISSING 5 | M | done |
| `schemas/fused-group` | Fields fused into one control | 05-forms/32-fused-group | `/oriel-fused-group` | S | done |
| `schemas/stack` | Vertical stack and gap | 04-components/01-stack | `/oriel-check` | XS | done |
| `schemas/text-heading-badge` | Text, heading and badge display primitives | 04-components/03, 04, 05 | `/oriel-check` | S | done |
| `schemas/callout` | Callout tones and actions | 04-components/11-callout | `/oriel-container-chrome` | XS | done |
| `schemas/empty-state` | Empty state with icon and actions | 04-components/12-empty-state | MISSING 1 | XS | done |
| `schemas/icon-image-list` | Icon, image and unordered list | 04-components/13-primes | MISSING 3 | XS | done |

### Forms

| Page | Purpose | Sources | Screenshots | Size | Batch |
|---|---|---|---|---|---|
| `forms/overview` | Form, submit, field basics shared by every field (label, placeholder, helper text, hint, default, required, disabled, inline label, extra content) | 05-forms/01-getting-started, 05-forms/27-field-chrome | `/oriel-form`, `/oriel-inline-label` | M | done |
| `forms/text-input` | Text input | 05-forms/02-text-input | `/oriel-form` (DONE) | S | done |
| `forms/textarea` | Textarea, rows, autosize | 05-forms/03-textarea | `/oriel-form` | XS | done |
| `forms/select` | Select: options, multiple, searchable, relationships, async options, create option | 05-forms/04-select | `/oriel-form` (topic, country, labels open) | M | done |
| `forms/checkbox` | Checkbox | 05-forms/05-checkbox | `/oriel-form` | XS | done |
| `forms/toggle` | Toggle with icons and colors | 05-forms/06-toggle | `/oriel-form` | XS | done |
| `forms/validation` | Form requests, composing rules from the schema, live validation, errors | 05-forms/07-validation | `/oriel-form` (empty submit) | M | done |
| `forms/checkbox-list` | Checkbox list, columns, searchable, bulk toggle | 05-forms/10-checkbox-list | `/oriel-profile` | S | done |
| `forms/radio` | Radio, inline, descriptions | 05-forms/09-radio | `/oriel-profile` | S | done |
| `forms/toggle-buttons` | Toggle buttons, icons, colors, multiple | 05-forms/28-toggle-buttons | `/oriel-profile` | S | done |
| `forms/tags-input` | Tags input, suggestions, separator | 05-forms/11-tags-input | `/oriel-profile` | S | done |
| `forms/key-value` | Key value editor | 05-forms/12-key-value | `/oriel-profile` | S | done |
| `forms/date-time-pickers` | Date, date-time and time pickers, native or calendar, formats | 05-forms/08, 17, 18 | `/oriel-form` (call_at, follow_up_at open, reminder_at) | M | done |
| `forms/color-picker` | Color picker | 05-forms/19-color-picker | `/oriel-form` | XS | done |
| `forms/hidden` | Hidden field | 05-forms/20-hidden | none | XS | done |
| `forms/file-upload` | File upload, the upload endpoint, images, editor, reordering | 05-forms/13-file-upload | `/oriel-gallery` | M | done |
| `forms/rich-editor` | Rich editor, toolbar, attachments, merge tags, safe display | 05-forms/22-rich-editor | `/oriel-rich-tail` | M | done |
| `forms/markdown-editor` | Markdown editor, preview, attachments | 05-forms/21-markdown-editor | `/oriel-projects/create`; MISSING 6 | S | done |
| `forms/slider` | Slider, range, steps, pips | 05-forms/31-slider | `/oriel-slider` | S | done |
| `forms/country` | Country select | 05-forms/24-country | `/oriel-form` | XS | done |
| `forms/currency` | Currency input | 05-forms/25-currency | `/oriel-form` | XS | done |
| `forms/phone` | Phone with country picker | 05-forms/26-phone | `/oriel-form` | XS | done |
| `forms/morph-to-select` | Morph-to select | 05-forms/29-morph-to-select | `/oriel-tasks/{record}/edit` | S | done |
| `forms/repeater` | Repeater, simple and table modes, item actions, relationships | 05-forms/14-repeater | `/oriel-projects/create`; MISSING 6 | M | done |
| `forms/builder` | Builder blocks | 05-forms/15-builder | `/oriel-projects/create`; MISSING 6 | M | done |
| `forms/modal-table-select` | Picking records from a table in a modal | 05-forms/04-select (modal table select part) | `/oriel-table-select` | S | done |
| `forms/relationships` | Saving layout containers to relationships | 05-forms/30-relationship-containers | `/oriel-relationship` | S | done |
| `forms/saving-without-navigating` | Saving a form in place | 05-forms/23-saving-without-navigating | `/oriel-workspace-settings` | S | done |

### Tables

| Page | Purpose | Sources | Screenshots | Size | Batch |
|---|---|---|---|---|---|
| `tables/overview` | A table page: data source, columns, header actions, empty state, striping | 10-tables/01-getting-started | `/oriel-projects`; MISSING 1 | M | done |
| `tables/sorting-and-pagination` | Default sort, sort expressions, page sizes, simple and cursor pagination | 10-tables/01-getting-started | `/oriel-pagination` | S | done |
| `tables/columns/overview` | Columns: labels, paths, sortable, searchable, visibility, width, alignment, links | 10-tables/02-columns | `/oriel-projects` | M | done |
| `tables/columns/text` | Text column: formatting, badges, colors, limits, tooltips, sanitized HTML | 10-tables/02-columns | `/oriel-users`; MISSING 7 | M | done |
| `tables/columns/icon` | Icon column | 10-tables/02-columns | `/oriel-users` | S | done |
| `tables/columns/image` | Image column, stacked, circular | 10-tables/02-columns | `/oriel-users` | S | done |
| `tables/columns/color` | Color column | 10-tables/02-columns | `/oriel-projects` | XS | done |
| `tables/columns/custom` | Custom column | 10-tables/02-columns | `/oriel-projects` | XS | done |
| `tables/columns/relationships` | Relationship paths and aggregates | 10-tables/02-columns | `/oriel-projects` | S | done |
| `tables/columns/editable` | Toggle, checkbox, select and text input columns, server side edits | 10-tables/02-columns | `/oriel-select-cells`, `/oriel-projects` | M | done |
| `tables/columns/groups` | Column groups | 10-tables/02-columns | `/oriel-column-groups` | S | done |
| `tables/search` | Global and per column search | 10-tables/03-searching-and-filtering | `/oriel-users` | S | done |
| `tables/filters/overview` | Select, ternary and custom filters, defaults, indicators | 10-tables/03-searching-and-filtering | `/oriel-users` | M | done |
| `tables/filters/layout` | Filter placement, form columns, buttons | 10-tables/03-searching-and-filtering | `/oriel-filter-placement` | S | done |
| `tables/filters/query-builder` | Query builder constraints and groups | 10-tables/09-query-builder | `/oriel-query-builder` | M | done |
| `tables/actions/row` | Row actions, record URLs | 10-tables/04-row-actions | `/oriel-users` | S | done |
| `tables/actions/bulk` | Bulk actions, selection, select all matching, handling the request | 10-tables/05-bulk-actions | `/oriel-users` | M | done |
| `tables/columns/manager` | Column manager, toggling and reordering columns | 10-tables/06-column-manager | `/oriel-users` | S | done |
| `tables/summaries` | Column summaries | 10-tables/07-summaries | `/oriel-group-report` | S | done |
| `tables/layout` | Split, stack and panel layouts | 10-tables/08-layout-columns | `/oriel-responsive-cards`, `/oriel-notifications` | S | done |
| `tables/responsive` | Responsive collapse | 10-tables/15-responsive-tables | `/oriel-responsive` | XS | done |
| `tables/grouping` | Grouping rows, collapsible groups, group summaries | 10-tables/11-grouping | `/oriel-group-report` | M | done |
| `tables/reordering` | Reordering records | 10-tables/10-record-reordering | `/oriel-users` | S | done |
| `tables/soft-deletes` | Trashed filter and soft delete actions | 10-tables/13-soft-deletes | `/oriel-projects` | S | done |
| `tables/custom-data` | Tables over a closure instead of a query | 10-tables/14-custom-data | `/oriel-custom-data` | S | done |
| `tables/deferred-loading` | Loading records after first paint | 21-deferred-regions (deferLoading part) | `/oriel-defer-loading` | S | done |

### Infolists

| Page | Purpose | Sources | Screenshots | Size | Batch |
|---|---|---|---|---|---|
| `infolists/overview` | Infolists, layout, inline labels | 17-infolists | `/oriel-projects/{record}` | S | done |
| `infolists/text-entry` | Text entry: formatting, lists, badges, links | 17-infolists | `/oriel-projects/{record}` | S | done |
| `infolists/entries` | Icon, image, color, key value and code entries | 17-infolists, 04-components/13-primes | `/oriel-projects/{record}` | S | done |
| `infolists/repeatable-entry` | Repeatable entry, table mode | 17-infolists | `/oriel-projects/{record}` | S | done |

### Actions

| Page | Purpose | Sources | Screenshots | Size | Batch |
|---|---|---|---|---|---|
| `actions/overview` | Actions: URL or handler, color, icon, badge, confirmation, authorization, keyboard shortcuts, arguments | 06-actions | `/oriel-actions` | M | done |
| `actions/modals` | Modal forms and content, slide-overs, footer, dismissal, prefill | 14-modals-and-effects | `/oriel-actions` | M | done |
| `actions/groups` | Action groups and submenus | 06-actions | `/oriel-users` | S | done |
| `actions/multi-step-and-nested` | Multi-step modals, chained and nested actions | 14-modals-and-effects | `/oriel-actions`, `/oriel-parent-data` | S | done |
| `actions/effects` | Close, open and refresh effects, events | 14-modals-and-effects | none | S | done |
| `actions/prebuilt` | Create, edit, delete, replicate and restore actions | 06-actions, 16-resources | `/oriel-projects` | S | done |

### Resources

| Page | Purpose | Sources | Screenshots | Size | Batch |
|---|---|---|---|---|---|
| `resources/overview` | Resource anatomy, routes, form requests | 16-resources | `/oriel-projects` | M | done |
| `resources/listing` | The list page, header actions, widgets above the table | 16-resources | `/oriel-projects` | S | done |
| `resources/creating-and-editing` | Create and edit pages, hooks, fill | 16-resources | `/oriel-projects/create`, `/oriel-projects/{record}/edit` | S | done |
| `resources/viewing` | The view page, infolist | 16-resources | `/oriel-projects/{record}` | S | done |
| `resources/authorization-and-tenancy` | Policies, tenancy, scoping | 16-resources | none | S | done |
| `resources/nested` | Nested resources | 16-resources | `/oriel-projects/{project}/work-items` | S | done |
| `resources/relation-managers` | Relation managers: declaring, placing, owner record, read only | 18-relation-managers | `/oriel-projects/{record}/edit` | M | done |
| `resources/relation-managers/attaching` | Attach, detach, associate, dissociate, pivot fields | 18-relation-managers | `/oriel-projects/{record}/edit` (Collaborators) | M | done |

### Pages and navigation

| Page | Purpose | Sources | Screenshots | Size | Batch |
|---|---|---|---|---|---|
| `pages/overview` | Page classes, routes, titles, extra props, hand wired controllers | 15-pages, 03-rendering-schemas | none | S | done |
| `pages/regions` | Regions that reload on their own | 15-pages | `/oriel-projects/{record}/edit` | S | done |

### Widgets

| Page | Purpose | Sources | Screenshots | Size | Batch |
|---|---|---|---|---|---|
| `widgets/stats` | Stat widgets, trends, polling | 20-widgets | `/oriel-dashboard` | S | done |
| `widgets/charts` | Chart widgets | 20-widgets | `/oriel-dashboard` | S | done |
| `widgets/dashboards` | Building a dashboard page | 20-widgets | `/oriel-dashboard` | S | done |

### Notifications

| Page | Purpose | Sources | Screenshots | Size | Batch |
|---|---|---|---|---|---|
| `notifications/overview` | Sending toasts: status, body, icon, actions, duration, placement | 07-notifications | `/oriel-actions`; MISSING 2 | M | done |
| `notifications/database` | Database notifications and the reader table | 07-notifications | `/oriel-notifications` | S | done |

### Advanced

| Page | Purpose | Sources | Screenshots | Size | Batch |
|---|---|---|---|---|---|
| `advanced/closures` | Where closures are accepted and what they receive | 13-closures | none | S | done |
| `advanced/reactivity` | live(), dependent fields, afterStateUpdated, conditional rules | 05-forms/16-reactivity | `/oriel-reactive` | M | done |
| `advanced/deferred-regions` | Deferring parts of a page | 21-deferred-regions | `/oriel-deferred` | S | done |
| `advanced/saved-views` | Saved table views | 10-tables/12-saved-views | `/oriel-users` | S | done |
| `advanced/imports` | Importing records | 24-imports | `/oriel-projects`; MISSING 8 | S | done |
| `advanced/exports` | Exporting records | 23-exports | `/oriel-projects`; MISSING 8 | S | done |
| `advanced/global-search` | Global search setup, field, results and result actions | 19-global-search | any page (header search) | M | done |
| `advanced/theming` | The stylesheet, tokens, dark mode | 08-theming | `/oriel-form` light and dark | S | done |
| `advanced/extending` | Custom components and custom fields | 09-extending | `/oriel-check` (application owned components) | M | done |
| `advanced/extra-attributes` | Extra HTML attributes | 22-extra-attributes | none | S | done |
| `advanced/configuration` | Global configuration | 11-global-configuration | none | XS | done |
| `advanced/localization` | Translating chrome strings | 12-localization | none | XS | done |
| `advanced/testing` | Testing schemas and pages; links the fake content generators documented on the rich and markdown editor pages | 25-testing-schemas | none | S | done |
| `advanced/wire-protocol` | The envelope, node shape, reserved names, changelog (appendix) | 26-the-wire-protocol, 03-rendering-schemas | none | S | done (moved into batch 1) |

### Release notes

Not on the site, by election (2026-10-19): Filament's documentation carries no release notes either. `releases/1.0.md` and `releases/tag-gate.md` stay maintainer material, excluded by `.mintignore`.

## Screenshot pipeline

`node docs/bin/screenshots.mjs [prefix]` regenerates every image, or those whose file starts with the prefix, in light mode (`<state>.png`) and dark mode (`<state>-dark.png`). Every frame on the site shows the image that matches the reader's theme.

- Source: the playground's existing pages, served by `artisan serve --no-reload` against a temporary copy of `database/database.sqlite`. Sessions, cache and any request a shot makes land in the copy. The script reads the real database's hash before and after and fails if it changed.
- Browser: the playground's own Playwright (no new dependency), Chromium, a fixed 1280 by 900 window, device scale 2, reduced motion, one context per theme with the matching color scheme and `appearance` cookie and local storage key, animations and transitions zeroed, the caret hidden, fonts awaited.
- Framing: each shot names a playground path, a target element and optional steps. The script marks the target, makes everything else on the page invisible, optionally pins the target's width (560 for fields, 720 for sections) so text stays near its real size in the docs column, and clips to the target plus 24 pixels.
- Output: `docs/images/<page path>/<state>.png`, committed. Same page, same bytes: three consecutive runs produced identical hashes.
- Clock: the browser clock starts at 2026-10-15 10:00 and the served app's Carbon clock is pinned to the same instant (an `auto_prepend_file` loaded through `PHP_INI_SCAN_DIR`), so calendars and relative dates ("2 months ago") come out the same on every run. The served app gets a long session lifetime, because the browser checks cookie expiry against the real clock.
- Popovers: an open modal sets `aria-hidden` on the rest of the page, so `section()` matches headings by text, not role. Targets that appear during the steps can be pinned after them (`pinAfterSteps`).
- Tables: `column()` crops one column's header, first rows and summary cells. The users table is shot sorted by name (`?sort=name`), which keeps leftover live check accounts out of the images.
- Hiding: a shot may name parts inside its target to remove (`hide`), such as a playground field's helper text the documented snippet does not declare.
- Determinism limits: relative dates (`since()`, `diffForHumans()`) and `now()` based seed values on `/oriel-users`, `/oriel-projects/{record}` and `/oriel-notifications` drift with the clock, and the dashboard stats poll. Shots of those pages need a mask option (blank the element before capture) or MISSING 9. None of the current shots touch them.
- Payload rewrite: the dashboard's charts read the playground database, which holds too little history to draw a useful line. `payload()` rewrites named nodes' props in the first page payload inside the browser (never the database), so a chart shot draws the numbers its snippet passes. Shots whose snippet computes values from a query keep the live values.
- Shared state: all shots in a theme share one browser context, so localStorage (column manager choices, collapsed sections) carries from shot to shot. A shot that needs the default state clears it first, as the column manager overview does.
- Built assets: the playground's `public/build` is used as is. After a renderer change, rebuild the playground before regenerating.

## Missing demo pages

Filed for the playground. Each is small on its own; together they argue for one docs only route group with fixed data and no async work.

1. Table with no rows and an empty state component (S).
2. Notification gallery: success, warning, danger, info, with actions, persistent (S).
3. Section and primitive variants in the plain set: collapsible, collapsed, aside, icon, description; icon, image and unordered list (S).
4. Grid and flex with responsive columns at a glance (S).
5. A single wizard in its first step (S).
6. Minimal repeater, builder and markdown editor forms, outside the long project form (S).
7. Text column catalogue: badge, icon, description, copyable, tooltip, limit, color (M).
8. Finished import and export states: progress, failed rows, completion notification (M; needs a seeded export row in the copy).
9. Relative date pages with a frozen clock, or a mask option in the pipeline (S).
10. A getting started page whose code matches the docs example exactly (S). The current shot uses `/oriel-check`, and the docs example reproduces that section literally.
11. Tab badges, vertical tabs, a tab's own columns and the error marker on a tab holding a failing field (S).
12. Flex alignment (`between`, `center`), a sticky row, a disabled fused group, and a stat grid with fixed values the docs can quote (S).

## Agent readability

Every page carries a `description` in its frontmatter and opens with a summary paragraph, so search, `llms.txt` and an agent reading one page in isolation get the gist first. Code blocks are complete: imports at the top, executed by the snippet runner. Reference pages end with a method reference of signatures. Every image has alt text and nothing depends on an image alone. All of this is enforced by the guard except the prose itself.

## The guard

`docs/bin/check` runs `tests/DocsSiteTest.php`, `tests/DocsSnippetsTest.php` and `mint broken-links`. `DocsSiteTest` asserts:

- every navigation entry in `docs.json` resolves to an `.mdx` file;
- every `.mdx` file is in the navigation, so no page is published unlisted;
- `.mintignore` keeps `*.md` and `adr/` out of the site;
- every page has a `title`, a `description` and an opening summary paragraph;
- no page and not `docs.json` contains `ADR-` or a link into `adr/`;
- every imported `Oriel\` class exists, and no PHP block is indented where the snippet runner would miss it;
- every referenced image exists, every `<img>` has alt text, and every light screenshot is paired with its dark variant (`block dark:hidden` and `hidden dark:block`).

`DocsSnippetsTest` now runs site pages alongside the legacy pages and accepts a file title on a PHP fence.

## Batches

| Batch | Pages | Size | Why here |
|---|---|---|---|
| 1 (done) | Overview, forms overview, validation, textarea, select, checkbox, toggle, plus the wire protocol appendix (8) | 3 M, 2 S, 3 XS | The first things a new user writes. The forms overview takes the field basics every field page then links to. |
| 5 (done) | Layout: schemas overview, section, grid, flex, fieldset, tabs, wizard, fused group, stack, text heading badge (10) | 1 M, 7 S, 2 XS | Every later example nests in these. |
| 2 (done) | Choice and structured fields (8) | 1 M, 5 S, 2 XS | Completes the common fields. |
| 7 (done) | Tables core: overview, sorting and pagination, columns overview, text, icon, image, color, relationships (8) | 3 M, 4 S, 1 XS | The second most used surface. |
| 8 (done) | Table interaction: editable columns, column groups, search, filters, filter layout, query builder, row and bulk actions (8) | 4 M, 4 S | Completes tables for real use. |
| 10 (done) | Actions and notifications (8) | 3 M, 5 S | Needed before resources. |
| 11 (done) | Resources and relation managers (8) | 3 M, 5 S | Ties forms, tables and actions together. |
| 3 (done) | Rich fields (8) | 2 M, 3 S, 3 XS | Heavier fields, fewer users. |
| 4 (done) | Repeater, builder, modal table select, relationships, saving in place, reactivity (6) | 3 M, 3 S | Depends on the forms overview and validation. |
| 6 (done) | Display primitives and infolists (7) | 4 S, 3 XS | Small pages, fast batch. |
| 9 (done) | Table depth and saved views (10) | 1 M, 8 S, 1 XS | Less common table features. |
| 12 (done) | Pages, regions, widgets, global search (6) | 1 M, 5 S | Shell level features. |
| 13 (done) | Advanced (10) | 1 M, 7 S, 2 XS | Reference material for experienced users. |

Each batch regenerates its screenshots through the pipeline, files any missing demo it needs, and runs `docs/bin/check`.

A batch deletes each legacy page whose every destination has landed, retargets links that pointed at it, and moves its snippet ledger entries to the site page. The wire protocol appendix moved into batch 1 because the guard for the "versioned, not frozen" statement reads the overview's link to it.

## Defects found in the reference pages

- `03-rendering-schemas.md` says production renders nothing for an unknown component type. The renderer draws a short notice (`OrielNodeRenderer.ts`). The site page states the current behaviour.
- `05-forms/14-repeater.md` says an untouched key value map inside a repeater row submits an empty string. That defect was fixed; it now submits `{}`. The key value page states the current behaviour.
- `05-forms/19-color-picker.md` describes swatch and picker panels. The field renders the browser's own color input beside a text input.
- `TagsInput` accepts the six affix setters and the PHP tests list it as an affix consumer, but `OrielTagsInput.vue` draws none of them, so an affix on a tags input is silently dropped. The tags input page leaves the affixes out until the renderer draws them or the setters go. **Fixed (renderer 3245bea, docs ec1742d).**
- `tests/TableRowChromeTest.php` names a test "leaves a per-action setter free to override" for `modifyUngroupedRecordActionsUsing()`, but it asserts only the modifier's color. Running the code shows the modifier runs after the action is built and overrides the action's own setters; the row actions page states the real order, and the test's name overstates what it checks. **Fixed (core 9e623a3: renamed, and it now checks the order).**
- The playground's `ProjectResource` infolist gives the Owner entry `icon('user')`, which is not in the renderer's icon registry and is not registered by the playground, so the icon draws nothing. Entries have no `hint()`; a bare entry inside a form throws until it sits in an `Infolist` with a `record()`. **Icon fixed (playground 0b3a45d registers `user`).**
- `05-forms/14-repeater.md` (now deleted) is named in a comment in the renderer's `OrielRepeater.vue`; the renderer was read only for this work. **Fixed (renderer ae6ba5c).**
- `07-notifications.md` (now deleted) left a comment pointer in the playground's `app/Support/DemoNotifiable.php`; the playground was read only for this work, so that comment still names the old page. **Fixed (playground 88c67c2, with five more stale pointers).**
- `FileUpload::minFiles()` reaches the renderer but `OrielFileUpload.vue` never reads it, so it is not enforced in the browser; the file upload page says to use `min` in the form request. `upload.preview_ttl` is read by `Upload` but missing from `config/oriel.php`. **`preview_ttl` fixed (core d1d8760). `minFiles()` by design: it stays a server rule; v5 builds the `min` rule from it and passes only `maxFiles` to FilePond, and the page says to use `min` in the form request.**
- `Country` labels follow PHP's default `Locale`, not Laravel's app locale; the country page says so and shows passing a locale to `make()`. **Fixed: labels default to `app()->getLocale()`, an explicit locale still winning; the country page says so (Filament has no country field).**
- The rich and markdown editors accept `maxLength()` and `minLength()` (rules under composition) but do not stop typing in the browser. **Filed M: the length unit (stored markup or visible text) is a design question.**
- The legacy resources page suggested a `DeleteAction` in an edit page header; it throws there (it declares `hiddenForRecord()`). The creating and editing page shows a plain confirming `Action` instead. The legacy relation managers page passed `getQueryStringIdentifier()` straight to `Region::make()`, which threw for a camel case relationship name such as `workItems`; the identifier is the manager's kebab case slug now, so no override is needed. **Stale: `DeleteAction` in an edit page header works (core dee8703, `RecordConditionsOutsideTableTest`).**
- The legacy actions and modals pages described a modal icon and alignment, and a cancel label on form modals. None exists in the code; the site pages leave them out. (The action icon, size and tooltip they also described exist since ADR-0147 and are documented.)
- `10-tables/03-searching-and-filtering.md` said the filter form's reset clears filters only. It also clears the search and the per column searches; only the chip row's clear all is filters only.
- `05-forms/02-text-input.md` says `required()` and `maxLength()` are visual or browser only. Under schema composition they are rule sources (`05-forms/07-validation.md`). The site page states both.
- `Stat::size()` accepts `TextSize::Medium` (`md`), but the renderer's size map in `OrielStat.vue` has `xs`, `sm`, `base`, `lg` and `xl`, so `md` falls back to the default `text-3xl`. The stats page lists no size values until this is settled. **Fixed (renderer c5ca888, docs 5a352c9).**
- The global search field's `keyBindings` matches only `meta`, `ctrl`, `shift` and `alt` (`matchesBinding` in `OrielGlobalSearch.vue`). `mod` is drawn in the hint (`⌘` or `Ctrl`) but never matches a key press, so `mod+k` shows a shortcut that does nothing. **Fixed (renderer 2c258cb, docs 02c01f4).**
- The legacy widgets page said every chart shows its "View as data table" disclosure, open. The code keeps the table for screen readers only unless the chart calls `dataTable()`, and opens it only when Chart.js is missing.
- The legacy closures page said `visible()` and `hidden()` on a record action run once for the whole table. A closure that names `$record` runs per row.
- The legacy localization page said the first and last page pagination keys are reserved and unused. `Table::extremePaginationLinks()` sends both.
- The legacy extending page told custom fields to call `validate()` on blur and listed four `useOrielField()` returns. Core adapters call `blurred()`, and the composable returns six values. It also named an `OrielField` type export that `@orielphp/vue3` does not have.
- The legacy theming page implied `tokens.css` can replace `oriel.css`. It holds tokens only; the state variants, toasts and editor styles are in `oriel.css`.
- Extra attribute bags pass names and values through unfiltered, including `on*` handlers and `href`. Only malformed names, Vue reserved keys and record reading closures are refused. This is author controlled, but the extra attributes page warns against computed names and sink attributes.

## Code defects found by the accuracy audit

The 2026-10-19 adversarial accuracy pass verified each of these against the source. The pages describe today's behaviour (or stay silent where a feature does not work yet); none was fixed when the pass ran. The 2026-10-20 triage session re-verified each at source and marked it in bold at the end of its line: fixed (with the commits, by repository), stale, or filed with a size and a ground (ADR-0125 amendment 11).

- `actions/groups`: A bare side normalizes to alignment center, which ActionGroup omits from the wire, and the renderer defaults an absent alignment to end, so dropdownPlacement('top') opens end aligned rather than centered. **Fixed (renderer fa13510).**
- `actions/groups`: A menu item draws only its label, icon, tooltip, disabled state and a danger variant; badge(), badgeColor(), outlined(), button(), link(), iconButton(), size(), iconPosition(), extraAttributes() and non danger colors are shipped and ignored inside a group, and a submenu entry draws no tooltip. **Filed M: v5 draws badge, badgeColor, every color and extraAttributes on a grouped item but not outlined, button, link, iconButton, size or iconPosition; several channels plus the submenu tooltip.**
- `actions/groups`: buttonGroup() adds only -ms-px rounded-s-none to a borderless ghost trigger, and the table header row keeps its gap-2, so the trigger does not visibly join its neighbour (see actions/groups/button-group.png). **Fixed: buttonGroup() rebuilt as v5's inline segmented run of the group's actions (ADR-0148); the joined trigger is gone, and the button-group shot now photographs the docs gallery's Post actions toolbar instead of the users table header.**
- `actions/modals`: modalHidden() serializes modal.hidden, but no renderer code reads it, so a hidden confirmation or form modal is still drawn. **Filed M: about six dialog openers read nothing, and what a hidden form modal does is a design question.**
- `actions/multi-step-and-nested`: Only OrielModal reads cancelParentActions/cancelParentActionsOnClose; a confirmation drawn by OrielAction through OrielConfirmDialog ignores both, so the documented requiresConfirmation()->cancelParentActionsOnClose() example leaves the parent modals open. **Filed M: needs a close all path into OrielConfirmDialog's consumers, and success only cancelling needs the request outcome.**
- `advanced/closures`: A parameter typed with the abstract Model base class and no record in the bag reaches app()->make(Model::class) (is_subclass_of(Model, Model) is false) and throws BindingResolutionException instead of falling to the default or null. **Fixed (core d7413f0).**
- `advanced/imports`: $shouldPreventFormulaInjection is one static on the Importer base written through static::, so calling preventFormulaInjection() on one importer that does not redeclare the property turns it on for every importer. **Kept as v5 has it (one switch, v5's own comment says so); the imports page now says so (core 97fa530).**
- `advanced/reactivity`: PHP accepts a seconds duration such as '2s', but the renderer reads liveDebounce with Number.parseInt, so '2s' becomes 2 milliseconds. **Fixed (renderer 25cc9cd, docs 3f3865e).**
- `advanced/theming`: oriel.css colours the error toast text with var(--destructive-foreground), but tokens.css defines --destructive only, so with tokens.css the light mode error toast reads an undefined variable. **Fixed (renderer 65f3eeb, 7a8f5c0).**
- `forms/builder`: The duplicate button and duplicateItem() check only the builder's maxItems, so a block at its type cap can still be duplicated in the browser (reachable with the page's cloneable() plus maxItems(1) example). The server now refuses the submit, through the derived per type count rule, so the remaining defect is the browser offering a duplicate it will refuse. **Fixed (renderer 70381e3, docs 198d0ed).**
- `forms/checkbox`: `inline(false)` draws the label below the box, where v5 puts it above. The page describes today's behaviour. **Fixed: the label sits above, as in v5 (renderer 8c93d61, playground 039b0e9, docs 71c592e, 4fa5a5c).**
- `forms/checkbox-list`: options() and relationship() are exclusive only in one call order: relationship() after options() throws, but options() after relationship() is accepted and resolveProps() silently replaces the declared options with the related records (Select refuses both orders). **Fixed (core f51955e).**
- `forms/date-time-pickers`: Without locale() the calendar panel is English, not the reader's browser locale as the page, the locale() docblock and the parity row intend: Calendar.vue formats with props.locale ?? 'en' and reka's useLocale falls back to 'en' because no ConfigProvider sets one, so month and weekday names and the week start come from 'en' (two duplicate findings merged). **Fixed (renderer 5be7fbd).**
- `forms/date-time-pickers`: locale() never reaches the displayFormat() trigger text: both pickers call displayLabel() without its optional locale argument, so month and weekday names in the trigger always use the browser locale, although the page (and locale()'s purpose) say they follow locale() (two duplicate findings merged). **Fixed (renderer 5be7fbd).**
- `forms/file-upload`: A file smaller than minSize() is refused with the wrong_type message ('That file type is not accepted.') instead of a size message (two duplicate findings merged). **Filed S: a size message needs a new translation key, which is a fixture change.**
- `forms/file-upload`: files() decides the default's shape from isMultiple() at call time, so files([...])->multiple() stores only the first token as a scalar default while multiple()->files([...]) stores the array; call order changes the field's value (two duplicate findings merged). **Fixed (core 04e12b4).**
- `forms/key-value`: The value is a plain JS object built in row order, and JavaScript enumerates integer-like keys ('1', '10') first in ascending order, so reordering rows whose keys are integer-like changes nothing in the posted object and the order the user set is lost on submit. **Filed M: keeping the order changes the posted shape (wire).**
- `forms/markdown-editor`: fileAttachmentsUsing()'s $method argument is ignored: the renderer declares fileAttachmentsMethod but uploads through sendForm(), which always POSTs. **Fixed (renderer 9859d77, docs 1dca511).**
- `forms/morph-to-select`: A search typed into the key select while the type toggle's reactive round trip is in flight is lost: the answer rebuilds the key select, so the reader's typed term and the results already on screen disappear, and the reader must type again. Found on 2026-10-23 behind the CI flake in `OrielTaskAssignmentTest` (run 39788280600), reproduced in the browser by delaying `/_oriel/reactive` 250 ms and 600 ms; the test now waits for the answer, so nothing pins the reader's view. **Filed S: the rebuilt select keeps a term typed since the request left and runs it again against the new type's options, with a browser test that types inside a held round trip.**
- `forms/overview`: Checkbox and Toggle (control-first fields) outside an inlineLabel() container never render aboveContent(), beforeContent(), afterContent() or belowContent(): the frame wraps those four positions in v-if="!controlFirst" and draws the control earlier through a separate slot, so four of the ten documented positions are silently dropped. **Fixed (renderer f132c16).**
- `forms/phone`: defaultCountry() is never checked against countries(). **Fixed (core 17356b8).**
- `forms/rich-editor`: The rich editor does not draw through the shared field frame, so hint(), hintIcon(), hintColor(), the extra content positions and extraFieldWrapperAttributes() are accepted but never rendered; its template draws only the label, helper text and errors. **Fixed (renderer d9b6cf2, b7a6962).**
- `forms/rich-editor`: fileAttachmentsUsing()'s method argument is serialized as fileAttachmentsMethod but the renderer always uploads through sendForm(), which POSTs. **Fixed (renderer 9859d77, docs 1dca511).**
- `forms/rich-editor`: placeholder() never shows: the adapter sets data-placeholder and the CSS draws it only on .is-editor-empty, a class only Tiptap's Placeholder extension adds, and the editor never registers that extension (StarterKit does not include it); plain.png shows an empty surface. **Fixed (renderer 4a47952, d7dde92: Tiptap's Placeholder, loaded only when declared).**
- `forms/saving-without-navigating`: validateSave() compares top-level request keys with the declared dotted field names, but a dotted field (a relationship container's team.name, or meta.color) posts as a nested object, so the key team matches no declared field and every save of such a form answers 403 'This form does not accept a value for team'. **Fixed (core d434692).**
- `forms/tags-input`: A listed split key is handled in a capture keydown handler that always calls preventDefault and stopImmediatePropagation, even on an empty input. **Fixed for Tab, which no longer traps focus on an empty input; printable keys and Enter stay held as in v5 (renderer 5542a6f, docs c7b9ada, parity 95dc9e0).**
- `forms/textarea`: The vendored textarea always carries min-h-16 (4rem), so rows(1) and rows(2) both draw about 64px at md and above, more than one or two lines; the height follows rows() only from 3 up (2 up below md). **Fixed (renderer cb8fa2a, playground 039b0e9).**
- `forms/toggle`: Toggle::inline(false) serializes inline: false but OrielToggle declares no inline prop and hard codes orientation="horizontal", so the label never stacks above the switch as the page and parity row describe. **Fixed (renderer 64f784f, playground 039b0e9).**
- `forms/toggle-buttons`: On a disabled field an option with a tooltip keeps its input enabled (aria-disabled only) and select() has no disabled guard, so clicking that button still changes the value of a disabled field. **Stale: fixed by the `isOff()` guard (renderer 0156868).**
- `forms/toggle-buttons`: The boolean() plus multiple() guard recognises boolean options by comparing the colors map to exactly [1 => success, 0 => danger], so calling colors() after boolean() lets boolean()->multiple() serialize without the documented exception. **Fixed (core ea55607).**
- `infolists/entries`: OrielImageEntry forwards only circular, size, tooltip and extraImgAttributes to the cell, so stacked, overlap and ring never reach it and a stacked image entry draws no overlap or ring. **Fixed (renderer efbbd74).**
- `infolists/entries`: tooltip() is shipped on every entry but drawn only by TextEntry: the cell's icon and image branches have no tooltip trigger, and ColorEntry, KeyValueEntry and CodeEntry never read the prop. **The icon and image halves fixed with the cell tooltips (renderer d1b9af6). Filed S: ColorEntry, KeyValueEntry and CodeEntry need a block tooltip trigger, and a copyable colour swatch needs its keyboard focus to open one.**
- `infolists/overview`: An entry's visible()/hidden() closure receives $record as null inside an Infolist with a record (probed), because the bag's record comes from the reactive context, not the infolist. **Fixed (core 1c51381).**
- `infolists/repeatable-entry`: resolveItems() passes any array through array_values(), so an associative array yields one item per value, contradicting its own docblock and the page. **Fixed (core 330acf8, df0f632).**
- `schemas/callout`: The callout icon is never tinted: the vendored alert applies *:[svg]:text-current, which outranks the text color class OrielContainerIcon adds, so neither the status color nor iconColor() reaches the icon (warning.png shows a black icon on an amber surface). **Fixed (renderer 897c2ed, playground 60c597c).**
- `schemas/callout`: color('gray') cannot beat a status color: gray is the omitted default of propUnlessResolved, so resolveProps() sees no color and applies the status, e.g. warning()->color('gray') draws the warning tint although the page says an explicit color wins. **Fixed (core a1d1838).**
- `schemas/icon-image-list`: UnorderedList::columns() runs the shared grid minimisation, which collapses an array holding only lg to a bare number, and the list renderer reads a bare number as every width: columns(['lg' => 3]) draws three columns at all widths. **Fixed (core c77af6b).**
- `schemas/section`: A collapsed() plus deferLoading() section reaches the renderer with no children, so isCollapsible (which requires children.length > 0) is false, open initialises to true, the section renders expanded with no toggle and fetches as soon as it is in view; open is never recomputed when the content arrives, so the documented 'waits until it is expanded' does not happen. **Fixed (renderer 8393d6e).**
- `schemas/section`: A literal contained(true) and a literal collapsed(false) return early without touching state, so they cannot undo an earlier call or a configureUsing() default: contained(false)->contained(true) still serializes contained false, and collapsed()->collapsed(false) still serializes collapsed true. **Fixed (core 31b1956).**
- `schemas/section`: iconColor('primary') renders the muted gray default: OrielContainerIcon uses textColorClass(color) || 'text-muted-foreground' and textColorClass has no primary entry. **Fixed (renderer 735b3fe).**
- `schemas/wizard`: The at least one step invariant is enforced only in steps(): Wizard::make() and Wizard::make([]) skip steps() and serialize an empty wizard, the progress list with nothing to walk that the steps() guard exists to refuse. **Fixed (core 7eeb59a).**
- `schemas/wizard`: Wizard::hiddenLabel() (from HasLabel) silently emits hiddenLabel on the wizard node, but OrielWizard declares no such prop and nothing reads it; Tabs and Fieldset refuse hiddenLabel() for the same lack of renderer support. **Fixed: refused, as on Tabs and Fieldset (core b55154e).**
- `tables/actions/row`: OrielTableRowActions always gives a row action group the icon button classes 'size-7 px-0' (a 28px square, no padding), so a group with a label() draws its text inside a 28px box instead of a text button. **Fixed (renderer 8f66fe4, playground 3c49604).**
- `tables/columns/editable`: ToggleColumn serializes onIcon, offIcon, onColor and offColor, but OrielTableEditableCell draws a bare Switch and nothing outside the form OrielToggle reads them, so no icon or track color appears in a table cell (two duplicate findings merged). **Fixed (renderer dd189c3).**
- `tables/columns/manager`: On a reorderable table with no toggleable column the renderer draws the manager, but the server emits the columnManager props and the columnManager, columnManagerReset and toggleColumn translations only when a column is toggleable, so columnManagerLayout(), deferColumnManager(), the reset position, the trigger label and icon and the locale strings are silently ignored there. **Fixed (core 70a1ca3).**
- `tables/columns/overview`: A closure url() on IconColumn and ImageColumn is dropped: serializeIconCell() and serializeImageCell() never merge cellDecoration() (the color cell does), yet the column still serializes urlPerRecord, which also makes it ineligible for the recordUrl() row link. **Fixed (core 8c37a09).**
- `tables/columns/overview`: IconColumn ignores formatStateUsing(): serializeIconCell() reads the raw value and never calls format(), while image and color cells apply it. **Fixed: formatStateUsing() runs before the icon, color and boolean resolve (IconEntry the same), recorded as Oriel only since v5's IconColumn takes no formatting.**
- `tables/columns/overview`: alignEnd() maps to the physical text-right class rather than the logical text-end, so an end aligned column sits on the wrong edge in a right to left page. **Fixed: text-end, as v5 (renderer 39573b4, docs 521cd84).**
- `tables/columns/overview`: tooltip() draws only on text cells: OrielTableCell's icon, color, image and html branches come before the tooltip branch and never render one, so a tooltip() on IconColumn, ImageColumn, ColorColumn or an html() text column is accepted and never shown. **Fixed for icon, image and colour cells (renderer d1b9af6); an html cell carries no tooltip by design.**
- `tables/filters/layout`: filtersFormWidth() is accepted for Dropdown (HasFilterLayout lists Dropdown among the layouts that read it) but the dropdown popover is a fixed w-72 and only the Modal and the before and after blocks read the width, so the call does nothing there. **Fixed (renderer 6b76fb1, docs aade848).**
- `tables/overview`: A pushColumns() call inside Table::configureUsing() can never add a column to every table: configure() runs inside make(), and the table's own columns() resets the declared set, so the pushed column survives only on a table that never calls columns(). **Kept as v5 behaves (configure runs inside make()); the docblock that promised otherwise is corrected (core 0bc468b). By design: v5's `columns()` also resets the pushed set, so a `pushColumns()` inside `Table::configureUsing()` survives only on a table that never calls `columns()`.**
- `tables/overview`: recordClasses() is silently ignored on a table with layout columns: the server serializes _class, but only the headed table row applies it through rowClass(); OrielTableLayoutRow never reads it. **Fixed (renderer 4884ea0).**
- `tables/search`: Table search is not case insensitive on PostgreSQL: applySearchTarget() calls LikeTerm::contains() without caseInsensitive, so case folding is left to the collation and 'ada' misses 'Ada Lovelace' on PostgreSQL, although LikeTerm::foldsCaseInsensitively() (used by the select column search) exists for exactly this. **Fixed (core 45cf6d4).**
- `tables/search`: The no results state ignores individual column searches: isFiltered checks only the global term and applied filters, so a column search that matches nothing shows the plain empty state with no reset control. **Fixed (renderer 783c963).**
- `widgets/charts`: pie, doughnut and polarArea get one backgroundColor string per dataset, so every slice draws in the same colour. **Fixed, and an author's backgroundColor now wins (renderer db7d749, docs d51ec6d).**
- `widgets/stats`: Stat::iconPosition() (from HasTextIcon) serializes iconPosition, but OrielStat declares no such prop and always draws the icon in the top corner. **Fixed: `Stat::iconPosition()` throws at the call, naming `descriptionIcon()`, since v5's Stat has no `iconPosition()`.**

## Filed by the consumer trial

Gaps the one-page consumer trial found (`docs/consumer-trial.md`, ADR-0149), each sized and not built. The key tiebreaker direction was built in the spike itself.

- `tables/actions`: A row action's URL is a `{key}` template or a closure over the key, so a route bound to another attribute (the trial consumer's slug-bound edit route) cannot be addressed without making that attribute the record key, which also changes selection and the wire's `_key`. v5's `url()` takes a closure over the row's record. **S. Built: a `url()` closure asking for `$record` resolves per row onto `_actionUrls`.**
- `pages/routing`: `Page::route()` registers the page class as a string action, so a legacy route group with a `namespace` prefixes it and the route fails to register; the trial consumer needed a leading backslash. Registering `[$page, '__invoke']` makes it namespace proof. **XS. Built: `Page::route()` registers the page's GET and its reactive POST as `[$page, '__invoke']`.**
- `introduction/getting-started`: Oriel's interface strings exist only under `en`, so a host whose locales are region qualified (`en_GB`) resolves none of them and the loud-miss guard throws, and a host that reads translations from a package path cannot fix it by publishing. Resolving `oriel::` strings through the locale's language when the full locale misses closes it; the consumer trial carries the same fallback in its Inertia middleware. **XS. Built: the translation loader falls back to the locale's language for the `oriel` namespace alone, per group.**
- `pages/reactive-forms`: The reactive endpoint is a read served over POST, so a host that authorizes by HTTP verb (the trial consumer's verb-mapped authorizer maps POST to `create`) asks the wrong permission of it: a role that may create but not view could read every row through it, and a view-only role is refused a re-evaluation. The consumer trial guards the page itself; Oriel could expose the endpoint's nature (a route name or default a host can key on) so a verb-based authorizer can treat it as a read. **S. Refused with a replacement: the endpoint stays a POST and Oriel exposes nothing new for a verb-based authorizer to key on; instead `Page::canAccess()` (v5's name) is asked on the page's GET and on both endpoints, so the re-render is authorized as the read it is (ADR-0048 amendment). The view-only reader a verb-based middleware refuses on the POST is the host's to exempt, by the route name's `.oriel-reactive` suffix.**
- `tables/filters`: A relationship `SelectFilter`'s options read the related model's own query, narrowed only by `modifyRelationshipQueryUsing()`, as v5's do, so a host whose tenancy is a repository condition rather than a global scope must restate the account there. Say so on the page. **XS. Done: `tables/filters/overview` says it under Filtering by a relationship.**
- Renderer: two literal rem sizes in the vendored components (`text-[0.8rem]` on the small button, `text-[0.625rem]` on a badge) escape a host's theme, so on a host with a 10px root (Bootstrap 3) the small button's text draws at 8px. **XS. Built: restated as spacing steps (`text-[calc(var(--spacing)*3.2)]`, `*2.5`), two of the four sites registered vendored edits under a third ground, and a guard refuses a literal rem text size.**

- `tables/columns`: v5's `state()` (a computed state, a closure over the record) and `default()` (a state used when the record's is null) on every column and entry. The trial consumer's large list reached its star column through a select alias instead. Needs guards: a state column sorts or searches only through `sortUsing` or a search closure, and an editable column refuses it. **S to M. Built: `state()` (alias `getStateUsing()`) and `default()` on every column and entry through one shared trait; the two guards were not built, because v5 sorts and searches a `state()` column by its name and lets an editable column take one. The trial consumer page draws its cells, the person and status columns among them, through `state()`.**
- `tables/filters`: v5's `getSearchResultsUsing()` and `getOptionLabelUsing()` on `SelectFilter`, a search over a source that is not a relationship. The trial consumer's person and organisation typeaheads search a repository; the Oriel page declares the whole list instead (capped at 1000 people). **S. Built: both closures over the page's options route, the search cut to `optionsLimit()`; the trial consumer's person filter answers through its own autocomplete query and names an applied slug within the account.**
- `tables/columns`: sorting a custom-field column. The trial consumer orders a field column by a JSON path with a collation and, for numbers, a `+0` cast (its own order clause), which `SortExpression` does not carry; whether a dotted `values.<slug>` path over the record's cast reaches an acceptable order was not tried. **S to investigate. Built: `jsonPath()` vouches for a path passed to `sortable([...])`, the JSON column carries its table, and on MySQL and MariaDB a JSON path orders under the connection's collation (ADR-0038 amendment). The trial consumer's text-like field columns sort in the order its own order clause gives; numeric and formula fields stay unsortable, since a JSON number still orders as text.**

## Candidates

Ideas recorded for a decision, not built. Each says what decides it.

- `forms/file-upload`: A core `Upload::claim()` variant that chooses the target name, so a deferred claim needs no second write (today `claim()` stores the file under a random forty character name, so a host that wants its own name moves the file a second time after claiming it). **Candidate: decided by the consumer trial.** Not decided by the 2026-10-26 spike, whose page has no upload.
