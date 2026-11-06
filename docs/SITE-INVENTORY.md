# Documentation site inventory

The per file and per section record behind [the site plan](SITE-PLAN.md). Read once per batch: the gotchas listed under each file are the facts a rewritten page must keep.

## Files

One row per legacy narrative page. Sections counts are keep / rewrite / drop. "Keeps" is the rough share of the page that survives.

| File | Bytes | ADR mentions | Sections (k/r/d) | Keeps | Lands on |
|---|---|---|---|---|---|
| `01-introduction.md` | 3156 | 0 | 1/3/1 | 45% | Getting started > Introduction; Release notes (project status / roadmap line) |
| `02-installation.md` | 4121 | 2 | 4/2/0 | 60% | Getting started > Installation |
| `03-rendering-schemas.md` | 5665 | 1 | 5/3/0 | 55% | Getting started > Your first schema (envelope, Inertia, OrielRenderer); Advanced > The wire protocol (appendix: node shape, JSON example, type resolution) |
| `04-components/01-stack.md` | 1560 | 1 | 3/0/1 | 85% | Schemas > Layout > Stack |
| `04-components/02-section.md` | 10264 | 5 | 3/6/1 | 60% | Schemas > Layout > Section; Advanced > Deferred regions (cross-link) |
| `04-components/03-heading.md` | 1024 | 1 | 3/0/1 | 90% | Schemas > Heading (or merged into Schemas > Text and Heading) |
| `04-components/04-text.md` | 3514 | 3 | 2/3/1 | 65% | Schemas > Text |
| `04-components/05-badge.md` | 1014 | 2 | 2/0/1 | 85% | Schemas > Badge |
| `04-components/06-grid.md` | 5506 | 3 | 6/2/1 | 80% | Schemas > Layout > Grid |
| `04-components/07-fieldset.md` | 2444 | 2 | 3/1/1 | 80% | Schemas > Layout > Fieldset |
| `04-components/08-tabs.md` | 6643 | 2 | 5/4/1 | 70% | Schemas > Layout > Tabs |
| `04-components/09-flex.md` | 4400 | 2 | 4/3/1 | 80% | Schemas > Layout > Flex |
| `04-components/10-wizard.md` | 16989 | 4 | 5/9/2 | 50% | Schemas > Layout > Wizard; Actions > Modals (cross-link for wizard in modal); Forms > Validation (cross-link) |
| `04-components/11-callout.md` | 3558 | 1 | 2/3/1 | 60% | Schemas > Callout |
| `04-components/12-empty-state.md` | 1783 | 1 | 2/1/1 | 80% | Schemas > Empty state |
| `04-components/13-primes.md` | 2256 | 1 | 3/1/1 | 75% | Schemas > Icon; Schemas > Image; Schemas > Unordered list |
| `05-forms/01-getting-started.md` | 4334 | 1 | 5/2/0 | 80% | Forms > Getting started |
| `05-forms/02-text-input.md` | 8011 | 1 | 8/6/0 | 60% | Forms > Text input; Forms > Field basics (shared label, placeholder, helper text, default, required, live, disabled, affixes) |
| `05-forms/03-textarea.md` | 3355 | 3 | 2/3/0 | 60% | Forms > Textarea |
| `05-forms/04-select.md` | 43104 | 7 | 17/17/5 | 45% | Forms > Select; Forms > Select > Relationships; Forms > Select > Searching and async options; Forms > Select > Creating and editing options; Forms > Modal table select |
| `05-forms/05-checkbox.md` | 2169 | 1 | 2/2/0 | 65% | Forms > Checkbox |
| `05-forms/06-toggle.md` | 2385 | 1 | 3/2/0 | 65% | Forms > Toggle |
| `05-forms/07-validation.md` | 29097 | 5 | 6/11/1 | 40% | Forms > Validation; Forms > Validation > Composing rules from the schema; Advanced > Reactivity (live validation cross-link) |
| `05-forms/08-date-picker.md` | 8716 | 2 | 5/2/6 | 60% | Forms > Date picker |
| `05-forms/09-radio.md` | 4995 | 3 | 5/1/5 | 50% | Forms > Radio |
| `05-forms/10-checkbox-list.md` | 7993 | 4 | 6/2/5 | 55% | Forms > Checkbox list |
| `05-forms/11-tags-input.md` | 5052 | 2 | 3/2/6 | 50% | Forms > Tags input |
| `05-forms/12-key-value.md` | 5239 | 2 | 6/1/5 | 55% | Forms > Key value |
| `05-forms/13-file-upload.md` | 18262 | 3 | 9/7/0 | 55% | Forms > File upload; Forms > File upload > Writing the upload endpoint; Forms > File upload > Image editing and avatars |
| `05-forms/14-repeater.md` | 38417 | 4 | 9/15/3 | 45% | Forms > Repeater; Forms > Repeater > Simple and table modes; Forms > Repeater > Relationship repeater; Forms > Repeater > Item actions |
| `05-forms/15-builder.md` | 20194 | 4 | 4/7/1 | 55% | Forms > Builder |
| `05-forms/16-reactivity.md` | 17515 | 3 | 6/6/0 | 55% | Advanced > Reactivity; Advanced > Reactivity > Conditional validation |
| `05-forms/17-date-time-picker.md` | 9228 | 3 | 7/4/4 | 60% | Forms > Date-time picker |
| `05-forms/18-time-picker.md` | 5972 | 3 | 4/4/3 | 55% | Forms > Time picker |
| `05-forms/19-color-picker.md` | 2812 | 2 | 2/0/4 | 50% | Forms > Color picker |
| `05-forms/20-hidden.md` | 2708 | 2 | 2/2/0 | 50% | Forms > Hidden |
| `05-forms/21-markdown-editor.md` | 11283 | 0 | 6/6/0 | 65% | Forms > Markdown editor; Advanced > Testing (Faker content generators) |
| `05-forms/22-rich-editor.md` | 40060 | 0 | 5/19/0 | 45% | Forms > Rich editor; Forms > Rich editor > Attachments; Forms > Rich editor > Merge tags; Forms > Rich editor > Displaying and security; Advanced > Testing (Faker content generators) |
| `05-forms/23-saving-without-navigating.md` | 11138 | 0 | 5/5/1 | 65% | Forms > Saving without navigating |
| `05-forms/24-country.md` | 4264 | 0 | 3/3/1 | 60% | Forms > Country |
| `05-forms/25-currency.md` | 4273 | 1 | 5/2/1 | 65% | Forms > Currency |
| `05-forms/26-phone.md` | 3444 | 0 | 4/3/1 | 65% | Forms > Phone |
| `05-forms/27-field-chrome.md` | 8683 | 0 | 5/2/0 | 70% | Forms > Fields overview > Hints; Forms > Fields overview > Adding extra content; Forms > Fields overview > Inline labels; Infolists > Entries overview (extra content positions) |
| `05-forms/28-toggle-buttons.md` | 6811 | 3 | 5/3/0 | 60% | Forms > Toggle buttons |
| `05-forms/29-morph-to-select.md` | 12809 | 4 | 6/6/1 | 55% | Forms > Morph-to select |
| `05-forms/30-relationship-containers.md` | 6815 | 3 | 3/5/0 | 70% | Forms > Saving data to relationships (layout containers); Schemas > Layout > Section (relationship) |
| `05-forms/31-slider.md` | 12000 | 1 | 8/9/0 | 55% | Forms > Slider |
| `05-forms/32-fused-group.md` | 4446 | 0 | 3/5/0 | 70% | Schemas > Layout > Fused group |
| `06-actions.md` | 27844 | 4 | 17/12/0 | 50% | Actions > Overview (url, action, method, color, disabled, outlined, badge, label); Actions > Modals (confirmation + form modal, customizing dialog); Actions > Grouping actions (ActionGroup, submenus, flatten, placement); Actions > Keyboard shortcuts; Actions > Arguments; Actions > Replicate; Actions > Layout (Flex placement); Actions > Handlers (notifications, redirect/back, authorization) |
| `07-notifications.md` | 23371 | 2 | 12/8/0 | 55% | Notifications > Overview (send, title, body, status, duration); Notifications > Icons and actions; Notifications > Toaster setup and placement; Notifications > Database notifications (store, payload, reader table, unread badge); Notifications > Delivery and troubleshooting (session driver, stacking) |
| `08-theming.md` | 3765 | 2 | 5/2/0 | 75% | Advanced > Theming |
| `09-extending.md` | 18352 | 3 | 7/7/0 | 60% | Advanced > Extending Oriel > Custom components (PHP + Vue); Advanced > Extending Oriel > Custom fields; Advanced > The wire protocol (prop and node rules appendix) |
| `10-tables/01-getting-started.md` | 35237 | 7 | 15/14/0 | 45% | Tables > Getting started (data source, sorting basics, pagination, empty state, striping, row classes); Tables > Sorting (defaultSort, SortExpression, base query order, primary key); Tables > Pagination (page sizes, all, paginated(false), simple/cursor, extreme links); Tables > Header and toolbar actions (heading, description, headerActions); Tables > Deferred loading (or Advanced > Deferred regions); Advanced > The wire protocol appendix (URL state parameters) |
| `10-tables/02-columns.md` | 63413 | 4 | 14/24/1 | 50% | Tables > Columns > Getting started (make, label, paths, sortable, visibility, width, alignment, cell links); Tables > Columns > Text column (formatting, badge, color, limit, tooltip, html); Tables > Columns > Icon column; Tables > Columns > Image column; Tables > Columns > Color column; Tables > Columns > Relationships and aggregates (paths, counts/exists/avg/max/min/sum); Tables > Columns > Column groups; Tables > Columns > Editable columns (toggle, checkbox); Tables > Columns > Select column (editable, options, search, relationship); Tables > Columns > Text input column; Tables > Columns > Handling edits on the server (validateEdit, completeEdit, hooks, CSRF); Advanced > The wire protocol appendix (cell edit request/response) |
| `10-tables/03-searching-and-filtering.md` | 43213 | 4 | 12/17/0 | 55% | Tables > Search (global, per-column, targets, debounce, term splitting); Tables > Filters > Getting started (filters(), select, attribute, default, applying, chips); Tables > Filters > Select filter (options, multiple, relationship, searchable, preload, optionsUrl); Tables > Filters > Ternary filter; Tables > Filters > Custom filters (Filter query, schema form, compound fields); Tables > Filters > Layout (filtersLayout, form columns/width, reset position); Tables > Filters > Indicators and buttons (chips, indicateUsing, renaming trigger and actions); Tables > Actions > Bulk actions (deselectAllRecordsWhenFiltered); Advanced > The wire protocol appendix (filter and search URL parameters) |
| `10-tables/04-row-actions.md` | 13778 | 5 | 3/7/0 | 65% | Tables > Actions > Row actions; Tables > Actions > Row actions > Clickable rows (record URL) |
| `10-tables/05-bulk-actions.md` | 31557 | 10 | 8/15/0 | 50% | Tables > Actions > Bulk actions; Tables > Actions > Bulk actions > Selecting records (select all, page-only, cap, selectability); Tables > Actions > Bulk actions > Handling the request (selectedKeys, filteredQuery, reconcile) |
| `10-tables/06-column-manager.md` | 11949 | 6 | 4/7/0 | 60% | Tables > Columns > Column manager (toggling and reordering) |
| `10-tables/07-summaries.md` | 6443 | 0 | 3/5/0 | 70% | Tables > Columns > Summaries |
| `10-tables/08-layout-columns.md` | 9779 | 2 | 6/8/0 | 65% | Tables > Layout columns (Split, Stack, Grid, Panel) |
| `10-tables/09-query-builder.md` | 17639 | 0 | 10/6/0 | 65% | Tables > Filters > Query builder; Tables > Filters > Query builder > Relationship constraints and aggregates |
| `10-tables/10-record-reordering.md` | 10113 | 0 | 7/2/1 | 65% | Tables > Reordering records |
| `10-tables/11-grouping.md` | 18491 | 0 | 1/11/0 | 55% | Tables > Grouping; Tables > Grouping > Selecting groups and group summaries |
| `10-tables/12-saved-views.md` | 11863 | 4 | 7/3/2 | 70% | Tables > Saved views |
| `10-tables/13-soft-deletes.md` | 11404 | 1 | 3/5/0 | 70% | Tables > Filters > Trashed filter (soft deletes); Tables > Actions > Soft delete actions; Resources > Soft deletes |
| `10-tables/14-custom-data.md` | 10670 | 0 | 4/4/0 | 70% | Tables > Custom data (records closure) |
| `10-tables/15-responsive-tables.md` | 5390 | 1 | 2/3/0 | 75% | Tables > Responsive tables |
| `11-global-configuration.md` | 3297 | 1 | 4/1/1 | 75% | Advanced > Global configuration |
| `12-localization.md` | 4900 | 2 | 3/2/1 | 70% | Advanced > Localization |
| `13-closures.md` | 11822 | 1 | 3/5/0 | 40% | Advanced > Closures (injection, utilities, table of what each prop receives); Advanced > Closures > The record; Schemas > Hiding a component conditionally (visible/hidden) |
| `14-modals-and-effects.md` | 42489 | 1 | 11/17/1 | 45% | Actions > Modals (forms, content, chrome, footer, dismissal, slide-over, sticky, click-through); Actions > Prefilling modal forms; Actions > Multi-step modals and chaining modals; Actions > Nested actions (parentAction, mountUsing); Advanced > Effects (closeModal, openModal, refresh, event, closeNotification); Getting started > Installation (mounting OrielModalHost, only the snippet) |
| `15-pages.md` | 13889 | 4 | 7/8/1 | 60% | Pages & navigation > Pages; Getting started > Installation (client wiring of OrielPage and the layout resolver); Pages & navigation > Regions (independent partial reloads); Pages & navigation > Page headers and widgets |
| `16-resources.md` | 39456 | 6 | 7/16/1 | 55% | Resources > Getting started (anatomy, routes, URLs, FormRequests); Resources > Listing records (list page defaults, header actions); Resources > Creating and editing records (hooks, fill, operations); Resources > Viewing records (view page and infolist); Resources > Record navigation (previous/next); Resources > Customizing pages (headings, widgets, getPages, modal-only resources, labels, record titles); Resources > Authorization; Resources > Multi-tenancy; Resources > Nested resources |
| `17-infolists.md` | 14914 | 0 | 5/11/1 | 50% | Infolists > Getting started; Infolists > Text entry (formatting, arrays, badges, html, links); Infolists > Code entry; Infolists > Repeatable entry (hidden labels, table mode); Infolists > Layout (Grid/Section composition, inlineLabel, entries in forms); Resources > Viewing records (cross-link) |
| `18-relation-managers.md` | 35152 | 1 | 5/14/0 | 50% | Resources > Relation managers (overview, declaring, owner record, placing); Resources > Relation managers > Routes and authorization; Resources > Relation managers > Attaching and detaching (BelongsToMany/MorphToMany, pivot fields, picker); Resources > Relation managers > Associating and dissociating (HasMany/MorphMany); Resources > Relation managers > Soft deletes and allowing duplicates; Resources > Relation managers > Read-only managers; Tables > Multiple tables on a page (queryStringIdentifier); Pages & navigation > Regions (relation manager as region) |
| `19-global-search.md` | 15849 | 4 | 7/9/1 | 50% | Advanced > Global search (setup: searchable attributes, registry config, route); Advanced > Global search > The search field (OrielGlobalSearch props and shortcuts); Advanced > Global search > Customizing results and result actions; Advanced > Global search > Scoping and authorization |
| `20-widgets.md` | 15666 | 2 | 14/10/1 | 60% | Widgets > Stats; Widgets > Charts; Widgets > Polling and live data; Widgets > Building a dashboard |
| `21-deferred-regions.md` | 17812 | 4 | 3/11/3 | 45% | Advanced > Deferred regions; Tables > Deferring the loading of records; Schemas > Layout (deferring content section) |
| `22-extra-attributes.md` | 15326 | 2 | 2/5/0 | 55% | Advanced > Extra HTML attributes |
| `23-exports.md` | 7796 | 0 | 4/3/0 | 80% | Advanced > Exports; Tables > Actions > Export action (cross-link) |
| `24-imports.md` | 13062 | 0 | 5/2/1 | 80% | Advanced > Imports; Tables > Actions > Import action (cross-link) |
| `25-testing-schemas.md` | 2231 | 0 | 4/0/0 | 95% | Advanced > Testing > Testing schemas |
| `26-the-wire-protocol.md` | 12536 | 6 | 5/3/0 | 75% | Advanced > The wire protocol (appendix); Advanced > The wire protocol > Reserved names; Advanced > The wire protocol > Changelog |
| `releases/1.0.md` | 17042 | 192 | 0/12/1 | 35% | Release notes > Oriel 1.0 |
| `releases/tag-gate.md` | 18156 | 4 | 0/0/3 | 0% | (none: do not publish; keep as internal maintainer runbook outside the Mintlify site) |

Total: 85 files, 1115147 bytes, 384 ADR mentions.

## Trim verdicts per section

Keep means the substance survives, re-toned. Rewrite means it belongs but needs restructuring or loses history and refusal grounds. Drop means a user does not need it.

### `01-introduction.md`

What Oriel is, how envelope/Inertia/renderer fit, the three packages, project status and ADR relationship.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Core pitch: PHP describes UI, Vue renders; re-tone only. |
| How it fits together | rewrite | Keep the 3-step flow (compose, envelope, renderer); drop the 'wire format is the contract' protocol aside, defer to appendix. |
| The packages | rewrite | Keep oriel/oriel and @orielphp/vue3 roles; drop the playground bullet and 'other renderers' speculation. |
| Project status | rewrite | Keep pre-1.0 stability warning in one line; drop protocol-versioning/reserved-names changelog talk and the stale roadmap list (tables, effects, TS types, pages are all built per other docs). |
| How these docs relate to the ADRs | drop | ADR references are banned from the site. |

Gotchas that must survive: Pre-1.0: PHP API may still shift, pin to a known checkout. Feature not documented on a feature page should be treated as not available.

### `02-installation.md`

Requirements, installing both packages from local checkouts, the one CSS import, mounting the toaster, BigInt key option.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Summarizes the two installs plus CSS line plus toaster. |
| Requirements | rewrite | Keep version list; trim BigInt paragraph to what to set and why (large keys round) and drop the changelog/renderer-support cross-reference. |
| Installing the packages | keep | Copy-pasteable composer/npm steps and the build-the-checkout gotcha; remove pre-1.0 pointer to Introduction. |
| Adding the styles | keep | Single-import contract is what users need; shorten the explanation. |
| Mounting the toaster | keep | Working code and the theme prop note; duplicated in Notifications so link there. |
| Rendering your first schema | rewrite | Becomes a next-step link; drop the ADR 'Design rationale' footer. |

Gotchas that must survive: Needs PHP 8.5+, Laravel 12/13, Inertia 3, Vue 3.5+, Tailwind 4. @import '@orielphp/vue3/oriel.css' must come after @import 'tailwindcss'. Oriel expects the app to define shadcn base tokens, else use tokens.css. Packages are not on Packagist/npm yet: path repo + file: dependency, and the renderer checkout must be built (npm run build) first. Record keys above 2^53 require Inertia preserve_big_integers=true (UUID/ULID keys do not). Toaster must be mounted once in a persistent layout; useAppearance is the starter kit's helper, theme takes light/dark/system.

### `03-rendering-schemas.md`

Building an Envelope in PHP, returning it via Inertia, rendering with OrielRenderer, wire JSON shape, node shape, type registry resolution.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | States the path end to end. |
| Building an envelope | keep | Core example; drop the parity HTML comment marker. |
| Passing it to Inertia | rewrite | Keep controller snippet; replace the hand-wiring sentence with a plain pointer to Pages. |
| Rendering it in Vue | keep | Complete client side snippet. |
| One Oriel app per page | rewrite | Keep the rule and the id-collision symptom; drop the 'deliberate scope decision / alternative refused / vendored reka' rationale paragraph. |
| What the wire looks like | keep | Useful JSON example, move to the wire protocol appendix. |
| How a node is shaped | keep | type/props/children/slots/key reference, appendix material. |
| How a type resolves to a component | rewrite | Keep exact-match and dev/prod unknown-type behaviour; cut 'does not guess' framing; link to Extending. |

Gotchas that must survive: Mount only one Oriel app per page; two apps mint colliding ids so a label points at the first field. Compose into one app (Grid/Section/regions). Unknown type: dev placeholder, production logs and renders nothing for it. Wire is canonical: empty/default props and children are omitted. key() gives list identity for updates. Registry lookup is exact match, no fuzzy fallback.

### `04-components/01-stack.md`

Stack: vertical container, schema() and gap().

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Defines stack and the root-container use, with example. |
| Adding children | keep | How to call schema(), with example. |
| Setting the gap | keep | gap() signature and unit meaning. |
| (closing paragraphs: design rationale, related pages) | drop | ADR link and internal-architecture remark; keep only the one-line pointer to Grid for horizontal layout. |

Gotchas that must survive: Stack is vertical only; use Grid or Flex for horizontal composition. gap() is Tailwind spacing units (6 = 1.5rem).

### `04-components/02-section.md`

Section: bordered container with heading, disabled, columns, collapse/persist, footer/aside, chrome, header actions, deferLoading.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Drop the 'supersedes the earlier card component' history; keep what a section is. |
| Disabling a section | rewrite | Keep: disabled() takes bool or closure, disables nested fields at any depth, values are dropped on save, child disabled(false) cannot lift it, list of containers having it; drop 'as in Filament'. |
| Adding a heading and a description | keep | make() heading, heading(), description(), plain surface when omitted. |
| Laying content out in columns | rewrite | Keep columns() semantics and example; drop 'exactly as Grid' framing in favour of a link. |
| Making a section collapsible | keep | collapsible(), collapsed() implies collapsible, state resets next visit. |
| Remembering the collapsed state | rewrite | Keep persistCollapsed(), browser-only storage, key() derivation and stable-key tip, untouched state stores nothing, collapsed section expands on validation error; drop Filament item-collapse parity discussion, keep one line that Repeater/Builder item collapse is per visit. |
| Adding a footer and an aside | keep | footer() and aside() usage, example, content columns scope, collapsed hides footer so put key info in description. |
| Chrome: the icon, the surface and the header region | rewrite | Split into Icon, Surface (compact/secondary/divided/contained), Header actions, Footer alignment; drop a11y rationale paragraph beyond 'icon is decorative' and Filament footerActions comparison; keep grow(false) alignment gotcha. |
| Deferring the loading of content | rewrite | Keep deferLoading() and mandatory key(); header/footer/aside render immediately; collapsible defers until expanded; retry on re-entry; drop 'refusals' and table-comparison talk. |
| (closing: design rationale, related pages) | drop | ADR links (5 refs) and cross-reference sprawl. |

Gotchas that must survive: disabled() on a container disables every nested field, a field's disabled(false) cannot lift it, and posted values are dropped. deferLoading() requires key(). persistCollapsed() is browser-local, keyed by key() or heading; set key() if heading may be reworded. persistCollapsed() is Section only; Repeater/Builder item collapse is not remembered. collapsed section expands on validation error. footer is hidden while collapsed. headerActions() and afterHeader() are aliases, last call wins. footer alignment needs Flex plus grow(false) on the action. aside is for components, not a layout, and contentcolumns() governs content only.

### `04-components/03-heading.md`

Heading: title text with level 1 to 6.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | What it is and make() text. |
| Setting the text | keep | content() equivalent to make(). |
| Setting the level | keep | level() 1 to 6, sets tag and size, default 2. |
| (closing: design rationale, related pages) | drop | ADR link. |

Gotchas that must survive: default level is 2. level sets both HTML tag and size.

### `04-components/04-text.md`

Text: inline text with colour, type tuning, icon, tooltip and copyable.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | What Text is, with example. |
| Setting the content | keep | content() equals make(). |
| Coloring the text | rewrite | Keep palette names and inherit-when-unset/primary behaviour; drop token-mapping internals, link to Theming. |
| Tuning the type | rewrite | Split into Type (weight/size/fontFamily), Icon (icon/iconPosition/iconSize), Tooltip, Copyable; drop 'Filament has no iconColor' parity line but keep user note that icon takes text colour; drop inherit-for-badge plumbing remark. |
| Badges are their own node here | rewrite | Keep one-line pointer: Text has no badge() modifier, compose Badge with a Text child (with icon); drop Filament comparison. |
| (closing: design rationale, related pages) | drop | Three ADR references. |

Gotchas that must survive: unset or primary colour inherits the surroundings. copyMessage() implies copyable(). copyable text renders as a button. text icon cannot have its own colour (no iconColor()). no badge() on Text: use Badge node. tooltip is keyboard-focusable, not a native title.

### `04-components/05-badge.md`

Badge: coloured status pill.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | What it is and make() label. |
| Coloring the badge | keep | color() palette names, primary default, filled surface. |
| (closing: design rationale, related pages) | drop | ADR links. |

Gotchas that must survive: default colour is primary. badge with icon is composed from a Text child (see Text page), no icon setter on Badge.

### `04-components/06-grid.md`

Grid: responsive columns, spans, order, start, bounded vocabulary, deferLoading.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | What grid is with example. |
| Setting the column count | keep | Default 2, integer applies from lg, stacks below. |
| Responding to breakpoints | keep | Breakpoint array keys and mobile-first semantics. |
| Spanning columns | keep | columnSpan(), full, columnSpanFull(), no effect outside grid. |
| Reordering children | keep | columnOrder(), first/last, negatives, no implicit base (bare number from lg). |
| Starting on a specific column | keep | columnStart() values, no implicit base, Flex note on which setters apply. |
| The bounded vocabulary | rewrite | Keep the limits (1 to 12, six breakpoint keys, out-of-range throws at construction); drop the Tailwind class-table rationale. |
| Deferring the loading of content | rewrite | Keep deferLoading() and required key(); drop refusals/table comparison. |
| (closing: design rationale, related pages) | drop | ADR links. |

Gotchas that must survive: integer column count applies from lg up; below lg it is one column. default grid has 2 columns. columnSpan outside a grid has no effect. values outside 1 to 12 / six breakpoint keys throw at construction. bare columnOrder(3) or columnStart applies from lg only. deferLoading() requires key().

### `04-components/07-fieldset.md`

Fieldset: labelled border group, label, columns, deferLoading.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Real fieldset/legend semantics and two-column default. |
| Setting the label | keep | make() or label(); plain border without. |
| Changing the columns | keep | columns() overrides default 2, columnSpan on children. |
| Deferring the loading of content | rewrite | Keep deferLoading() with key(), border stays; drop refusals/table comparison. |
| (closing: design rationale, related pages) | drop | ADR links. |

Gotchas that must survive: default is 2 columns. deferLoading() requires key().

### `04-components/08-tabs.md`

Tabs and Tab: panels, active tab, columns, icons/badges, presentation, URL persistence, error reveal, a11y, deferLoading.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Structure, accessible label on make(), only Tab children allowed (throws). |
| Choosing the opening tab | keep | activeTab() 1-indexed. |
| Laying a tab out in columns | keep | Tab columns() and child spans. |
| Icons and badges | keep | icon, iconPosition, badge, badgeColor, badgeIcon; unregistered icon renders nothing. |
| Presentation | rewrite | Keep contained(false), vertical() (arrow keys change), scrollable(false) wraps; drop Filament dropdown-divergence essay and scrollbar rationale. |
| Keeping the active tab in the URL | keep | persistTabInQueryString(), param name, key derived from label slug, set key() for stability. |
| Validation errors in a tab you cannot see | rewrite | Keep: first errored tab activates and all errored tabs are marked; link to Forms validation. |
| Accessibility | rewrite | Condense to keyboard behaviour (arrows wrap, Home/End) and that error marker is icon plus text. |
| Deferring the loading of content | rewrite | Keep Tab::deferLoading(): content loads on select, tab stays visible, retry, key derived from label; drop refusals. |
| (closing: design rationale, related pages) | drop | ADR links. |

Gotchas that must survive: only Tab instances in tabs(); anything else throws. Tabs::make() string is the accessible name, not visible. activeTab is 1-indexed. unregistered icon name renders nothing (warns in dev); register icons. persistTabInQueryString uses tab key (label slug); set key() to survive label rewording; use own param name when multiple tabs on a page. deferred Tab needs no key (derived from label). scrollable(false) wraps rather than collapsing to a more menu.

### `04-components/09-flex.md`

Flex: horizontal row with from(), grow, align, sticky, order, deferLoading.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Unequal-width row use case with example. |
| Stacking on narrow screens | rewrite | Keep from() breakpoint semantics and breakpoint list; clarify wording: horizontal from that breakpoint, stacked below; default is always horizontal. |
| Controlling which child takes the slack | keep | children grow by default, grow(false) opts out. |
| Aligning the row | keep | align() and verticalAlignment() values and defaults. |
| Keeping a row in view | keep | sticky() behaviour and action-bar use case. |
| What does not apply inside a flex row | rewrite | Keep: columnSpan/columnStart ignored, columnOrder works. |
| Deferring the loading of content | rewrite | Keep deferLoading() with key(); drop refusals/table comparison. |
| (closing: design rationale, related pages) | drop | ADR links. |

Gotchas that must survive: children grow by default; use grow(false) so align() has room to move an item. from() sets where it becomes horizontal; below it stacks. columnSpan/columnStart ignored in Flex; columnOrder works. deferLoading() requires key().

### `04-components/10-wizard.md`

Wizard and Step: gated multi-step form, Precognition validation, cross-step rules, error return, start/persist, skippable, step decoration, hidden labels, Back/Next, hiddenHeader, labels, deferred steps, a11y.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | What a wizard is, full Form example, single form posts together, Back/Next and final submit supplied. |
| What Next validates, and why there is no new endpoint | rewrite | Keep: Next sends Precognition validate-only to the form's own action, one FormRequest, 204/422, controller does not run, precognition middleware required, out-of-scope rules not registered; drop 'worth reading' tone and justification prose. |
| Compound fields, and the dotted keys the gate sends | drop | Internal pattern-matching mechanism; user does nothing. Keep at most one line that tags, key-value and checkbox-list steps are validated. |
| Rules that span steps | keep | Cross-step rules resolve against full payload; put the rule on the later field. |
| When the submit fails on a step you have left behind | rewrite | Keep: wizard navigates to earliest errored step and marks all errored steps (icon plus text); drop tabs comparison. |
| When the check itself fails | rewrite | Keep: expired session, rate limit or network drop keeps reader on step with a retry message; drop 'written to avoid' commentary. |
| Starting somewhere else, and keeping your place | keep | startOnStep() 1-indexed, persistStepInQueryString() param name and replace-not-push history. |
| Turning the gate off | rewrite | Keep: skippable() validates nothing on advance, markers clickable; wizard outside a Form has no gate, usable as read-only progress; drop Filament naming remark. |
| Step decoration | keep | description, icon, completedIcon (default check), columns default 2, required label derives key, key() for stability. |
| Icon-only step markers | rewrite | Keep hiddenLabel() (name stays accessible) and give step an icon else number shows; drop Tab/Tabs refusal ('tab and tabs container both refuse this flag') and Filament comment, or reduce to 'only Step supports it'. |
| Renaming Back and Next | keep | nextAction()/previousAction() closures; only label() and color() apply; url()/action() throws. |
| Hiding the step strip | rewrite | Keep hiddenHeader(): markers removed, gate still works, error markers go with it but reveal still navigates; drop Filament name remark. |
| The wizard's own words | rewrite | Keep submitLabel() (overrides Form/modal label, narrower scope wins) and cancelLabel() (modal only, nothing drawn on a page form). |
| Deferring a step | rewrite | Keep: Step::deferLoading(), Next disabled while current step is withheld, submit still validates all steps and form waits for withheld steps, errored arriving step is revealed, container deferral inside step/repeater item/builder block is not supported; drop ADR-0120 and refusal framing. |
| Accessibility | rewrite | Keep progress is an ordered list of buttons, aria-current=step, panels are groups, 'Step 2 of 3' announced, hidden-header moves name onto panel; drop the entire Filament-claim correction history and file:line cites. |
| (closing: design rationale, related pages) | drop | ADR-0120/0041/0032 links. |

Gotchas that must survive: route must use HandlePrecognitiveRequests middleware (same as live() fields). Next never posts the form; it sends a Precognition request to the form's own action, so controller body does not run on Next. one FormRequest holds all steps' rules; no per-step endpoint. put cross-step rules on the later field. skippable() validates nothing on advance; a wizard outside a Form has no gate. persistStepInQueryString replaces URL, does not push history. step label required and derives the step key; set key() for stability. nextAction/previousAction only honour label() and color(); url()/action() throws. hiddenLabel needs an icon() or marker shows the number. hiddenHeader removes error markers but gate and error navigation still work. cancelLabel only has effect in modals. deferred step: Next disabled until its fields arrive; submit still validates withheld steps; container deferral inside a step, repeater item or builder block is unsupported. session expiry or network failure on Next shows a retry message, not a validation error.

### `04-components/11-callout.md`

Callout: tinted notice block with statuses, colour/icon overrides, actions and controls.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | What it is, page content not a notification, example. |
| Statuses | rewrite | Keep danger/info/success/warning shortcuts and status(); unknown status renders without icon or announcement; drop the screen-reader rationale prose to one line. |
| A note for applications coming from another vocabulary | rewrite | Collapse to one tip: use danger, not error (status 'error' renders unstyled); the factory example optional; drop Filament parity argument. |
| Colour and icon | keep | color() beats status colour, icon/iconColor/iconSize, announcement follows status. |
| Actions and controls | rewrite | Keep actions() under text and controls() top corner (dismiss), aliases footer()/controlActions(), alignment via Flex with grow(false); drop Filament naming asides. |
| (closing: design rationale, related pages) | drop | ADR link. |

Gotchas that must survive: status names are danger, info, success, warning; 'error' is not recognised (no icon, no announcement). color() overrides surface colour but screen-reader announcement follows status. callout is page content, not a toast; use Notifications for transient messages.

### `04-components/12-empty-state.md`

EmptyState node: heading, description, icon, footer actions, chrome.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | What it is, example, heading is required. |
| Chrome | keep | icon/iconColor/iconSize/compact/contained; compact lays icon beside text. |
| This is not the table's empty state | rewrite | Keep one-line pointer: tables have their own empty state via emptyStateHeading() and siblings; drop 'on purpose' rationale. |
| (closing: design rationale, related pages) | drop | ADR link. |

Gotchas that must survive: heading is required. compact() puts the icon beside the text, it does not just tighten padding. table empty state is configured separately on the table.

### `04-components/13-primes.md`

Icon, Image and UnorderedList small nodes.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep as intro for three pages, but they split by node. |
| Icon | keep | make/color/size/label; unknown name renders nothing; label makes icon announced, unlabelled is hidden. |
| Image | keep | URL and alt required, alt: '' marks decorative, width/height/size accept px or CSS length, alignment; note it is not an infolist image entry. |
| Unordered list | keep | Holds components, real ul, two columns from sm, columns() override. |
| (closing: design rationale, related pages) | drop | ADR link. |

Gotchas that must survive: unlabelled Icon is hidden from screen readers; add label() when it is the only content. unknown icon name renders nothing. Image alt is required; pass '' for decorative. imageWidth/Height/Size take px number or CSS length. UnorderedList items are components, not strings. list defaults to two columns from sm.

### `05-forms/01-getting-started.md`

Form::make(url), adding fields, submitLabel, method, resetOnSuccess, id, and handing the submit to a FormRequest.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Form::make(url) with absolute: false is the entry point; example is copy-pasteable. |
| Adding fields | rewrite | Keep schema() and nesting in layouts; field list becomes an IA index, and it links to dead-style 17 to 31 file names. |
| Labeling the submit button | keep | submitLabel() option with default 'Submit'. |
| Setting the request method | keep | method() accepts post/put/patch/delete. |
| Clearing the form after a successful submit | keep | resetOnSuccess() semantics (default keeps values) is user-facing. |
| Identifying the form | keep | id() option; trim the 'target from a test' remark. |
| Handling the submission | rewrite | Keep FormRequest + redirect + flash notification flow; drop the ADR 'Design rationale' footer. |

Gotchas that must survive: Pass route(..., absolute: false) as the submit URL; the renderer submits to a relative path. Default is to keep submitted values; a create form wants resetOnSuccess(). The submit button is generated, never a field in the schema.

### `05-forms/02-text-input.md`

TextInput: label, placeholder, helper text, default, required, live, disabled, affixes, length, input type, email/url/tel/password/numeric/integer shorthands, and the absence of masks.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | What the field is and that name must match the validated attribute. |
| Setting a label | keep | label() is the base example for the shared options. |
| Suppressing a label | rewrite | Keep hiddenLabel() and that it stays as accessible name; drop the entry-side/HasLabel concern talk. |
| Adding placeholder text | keep | placeholder() option. |
| Adding helper text | keep | helperText() option. |
| Setting an initial value | keep | default() option. |
| Marking the field as required | keep | required() gotcha: asterisk only unless the request composes rules (see Validation). |
| Validating when the field loses focus | keep | live(onBlur: true) needs HandlePrecognitiveRequests. |
| Disabling the field | keep | disabled() also stops the value being written. |
| Adding a prefix or a suffix | rewrite | Keep prefix/suffix/icon/iconColor options and which fields share them; drop 'one shared capability rather than seven copies'. |
| Limiting the length | rewrite | Keep maxLength/minLength are HTML attributes not validation; drop the Filament length() comparison. |
| Choosing the input type and keyboard | rewrite | Keep inputType/inputMode/step; drop the 'why not type()' wire-protocol explanation, keep one line that it is inputType(). |
| The type shorthands | rewrite | Keep email/url/tel/password/numeric/integer and the number-cast result; drop Filament-pairing narration, point tel users to Phone field. |
| Input masks | rewrite | Reduce to one-line limitation: mask() is not supported, normalise in your FormRequest; drop Alpine/Filament argument. |

Gotchas that must survive: required() draws an asterisk only; the rule comes from the FormRequest or a composing request. live() needs the HandlePrecognitiveRequests middleware on the route. maxLength()/minLength() are browser attributes, not validation. tel() accepts any digits and punctuation; use the Phone field for real numbers. email()/url() contribute rules but the request is still the validator. numeric()/integer() values reach validated() as float/int. there is no mask(). use inputType(), not type().

### `05-forms/03-textarea.md`

Textarea: rows, shared options, autosize, maxLength/minLength.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | What the field is. |
| Setting the height | keep | rows() sets visible lines. |
| Shared options | rewrite | Collapse to one sentence linking to shared field options. |
| Growing the field as the user types | rewrite | Keep autosize() and that without it rows() is fixed height; drop the ADR-0060 changelog and Filament comparison (move to release notes if needed). |
| Limiting the length | rewrite | Keep maxLength/minLength not validation, and that there is no cols() (use columnSpan on a grid); drop Filament stylesheet argument. |

Gotchas that must survive: autosize() is opt-in; without it rows() is a fixed height. maxLength is a browser attribute only. no cols(); set width through columnSpan() on a grid.

### `05-forms/04-select.md`

Select: options shapes, closure options, placeholder/default/multiple, searchable, async optionsUrl, resource getSearchResultsUsing, Eloquent relationship (saving, validation, preload, multi-column search), selected label resolution, combobox messages, create/edit option modals, option modal tuning, ModalTableSelect, create-another.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | What Select does and the name-ties-everything note. |
| Defining the options | keep | value=>label map, order preserved. |
| Using each option as its own value | keep | plain list shorthand. |
| Preserving value types with explicit pairs | keep | [value,label] pairs keep integer types; real gotcha. |
| Deferring the options with a closure | keep | options(fn) example; link to Closures. |
| Setting a label | drop | Duplicate of shared field basics. |
| Adding placeholder text | keep | placeholder is the empty-state prompt on a select. |
| Adding helper text | drop | Duplicate of shared field basics. |
| Setting an initial selection | keep | default() must match an option value. |
| Marking the field as required | drop | Duplicate of shared field basics. |
| Validating as the user chooses | drop | Duplicate of live() in shared basics/Validation. |
| Disabling the field | drop | Duplicate of shared field basics. |
| Selecting multiple values | rewrite | Keep multiple() array state, chip UI, scalar-default refusal; drop 'matching Filament'. |
| Making a single select searchable | keep | searchable() filters static options client-side. |
| Loading options from the server | rewrite | Keep optionsUrl, search param, debounce, response shape, pair with exists:/in: rule; drop 'contained async surface' project talk. |
| When the options fetch fails | rewrite | Keep 401/419 and 429 notifications and Retry-After behaviour; drop 'only per-keystroke request Oriel makes' and cross-feature contract talk. |
| Searching with a closure on a resource | rewrite | Keep getSearchResultsUsing, auto options route, 404 on hidden/disabled select, non-resource failure; cut the $get-vs-authorization essay down to one gotcha. |
| Options from an Eloquent relationship | keep | relationship(name,titleAttribute), optionsLimit, model() on standalone forms. |
| Saving through the relationship | rewrite | Keep sync/re-parent/associate per relation type and the saveRelationships calls; compress query-boundary paragraphs and Filament asides. |
| Every value is checked against the query | rewrite | Keep: submitted keys must be in the relationship query; drop 'before this rule' history. |
| Leaving the record out of its own options | keep | ignoreRecord: true for parent selects. |
| Labelling the options from the record | keep | getOptionLabelFromRecordUsing + searchable([cols]). |
| Preloading, and when the options are fetched instead | rewrite | Keep preload() and lazy default for searchable relationship selects and the refusals; drop the ADR-0061 behaviour-change notice (release notes). |
| Searching more than one column | rewrite | Keep searchable([...]), dot paths, refusal of empty array; drop 'wider than Filament' and LIKE escape internals beyond one line. |
| The edit value always renders its label | rewrite | Keep getOptionLabelUsing/getOptionLabelsUsing for async selects; drop wire-prop name. |
| Customizing the combobox messages | keep | searchPrompt/loadingMessage/noSearchResultsMessage/noOptionsMessage. |
| Creating a new option without leaving the form | rewrite | Keep createOptionForm/Url/ModalHeading, CreatedOption::make()->send(), route example, token-required throw; drop token security digression. |
| Editing the option that is selected | rewrite | Keep editOptionForm/Url with {key}, UpdatedOption, manageOptionForm; drop 'differs from CreatedOption' narration. |
| Tuning the option modal | rewrite | Keep optionModalSubmitActionLabel and optionModalWidth; drop Filament comparison. |
| Picking the record from a table in a modal | keep | ModalTableSelect + tableConfiguration is a distinct field (own page). |
| What the table offers, and what the field accepts | rewrite | Keep relationship query scoping both table and validation; drop dropped-action list detail. |
| Picking several records | keep | multiple/minItems/maxItems/badge/pivotData. |
| Labels and badges | keep | getOptionLabelFromRecordUsing, badge, badgeColor. |
| The action and its slide-over | keep | selectAction() customisation and slideOver(false). |
| Passing arguments to the table | keep | tableArguments() and the closure limits. |
| What the field saves | rewrite | Keep per-relation save table; drop 'as in Filament' repetition. |
| Where the field can go, and what is not built | rewrite | Keep as 'Limitations': not in modals, repeater items, builder blocks, deferred regions; drop tableSelect() refusal grounds. |
| Deferred capabilities | rewrite | Reduce to user-facing limits: option groups and disableOptionWhen not supported, native() absent; drop 'deferred' roadmap tone. |
| Create, and create another | rewrite | Keep: multiple() selects get a create-another button automatically, no setter; drop Filament gate rationale. |

Gotchas that must survive: searchable() on a relationship select without an optionsUrl and outside a Resource throws at serialization. searchable relationship selects no longer preload; add preload() to ship options with the page. preload() without relationship() and preload(false) without searchable() are refused. async select options are presentation only; pair with exists:/in: in the FormRequest. relationship select derives a membership rule: forged keys fail as invalid selection. getSearchResultsUsing() works only on a Resource; elsewhere use optionsUrl(). options route 404s when the select or any ancestor is hidden/disabled by a state-free condition. CreatedOption::make() throws without the select's token: give the create flow its own route. editOptionForm is refused beside multiple(). list default() requires multiple() and a multiple select rejects scalar default. dot-path columns in searchable([...]) must start with a relation or JSON-cast attribute. ModalTableSelect is refused in modals, repeater items, builder blocks, option forms and deferred regions. application pages must call fillRelationships/withoutRelationships/saveRelationships themselves.

### `05-forms/05-checkbox.md`

Checkbox: boolean field, default, label placement, no accepted().

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Boolean field overview. |
| Checking the box by default | keep | default() ticks. |
| Shared options | rewrite | One line: shared options apply, no placeholder; point to toggle. |
| Placing the label | rewrite | Keep inline(false); drop Filament parity and keep one note on inlineLabel containers; drop 'There is no accepted()' as Filament talk but keep 'use the accepted rule in your FormRequest'. |

Gotchas that must survive: terms acceptance is the accepted rule in the FormRequest, not a field option. inline() has no effect under an inlineLabel() container.

### `05-forms/06-toggle.md`

Toggle switch: default, icons, colours; same boolean as checkbox.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Switch vs checkbox guidance. |
| Turning the switch on by default | keep | default(). |
| Shared options | rewrite | Collapse to a sentence. |
| Showing an icon in the switch | keep | onIcon/offIcon; trim the accessibility rationale to one line. |
| Colouring the switch | rewrite | Keep onColor/offColor and defaults; drop 'one shared capability' remark, keep cross-link to ToggleColumn. |

Gotchas that must survive: stores the same boolean as Checkbox. onColor defaults primary, offColor defaults gray.

### `05-forms/07-validation.md`

FormRequest rules, SchemaFormRequest composition from field options, error clearing, live Precognition, compound/repeater/upload errors, errors in hidden tabs, wizard step validation, orphan-error notice, Filament divergences.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep 'your FormRequest is the authority; fields can feed it rules'; drop 'rules SOURCE' framing. |
| Writing the rules | keep | Rule keys match field names; copyable FormRequest. |
| Composing rules from the schema | rewrite | Keep SchemaFormRequest/trait, schema() and own*() hooks, never declare rules()/attributes()/messages(); drop merge-philosophy and the 'one authority' prose. |
| What a field can declare | keep | required/rule/rules/nestedRecursiveRules/validationAttribute/validationMessages/dehydrated/disabled option list. |
| The order the rules are assembled in | rewrite | Keep the 5-step order and closure-resolver rule; drop 'Filament v5's own order' and the example's surrounding narration. |
| What is excluded rather than validated | rewrite | Keep the five exclusion causes, validated() widening and the two narrowing levers; drop trust-line and non-navigating-save asides. |
| The operation and the record | keep | Set operation()/record() in schema() on own routes; resources do it automatically. |
| Numbers arrive as numbers | rewrite | Keep int/float casting rules and Currency exception; drop timing measurements (77 to 245 microseconds) and wire remarks. |
| Handling the submission | keep | Controller with FormRequest, flash notification, redirect. |
| When an error clears | rewrite | Keep: editing a field clears its own message, array-level errors persist until next response; drop philosophy. |
| Validating live | keep | live() forms and the HandlePrecognitiveRequests middleware. |
| Validating compound fields | rewrite | Keep aggregation under the field and live() checks only parent rules; drop the 2026-08-19 bug-history paragraph. |
| Per-item errors in a repeater | rewrite | Keep wildcard keys, errors follow rows, wizard pointer, Builder pointer; drop compiler/quadratic/Rule::forEach internals and bag-ordering minutiae to a short note. |
| Validating an upload | keep | SignedUpload rule on the token; do not use file/mimes. |
| Errors in hidden tabs | rewrite | Keep first-error tab activates, errored tabs marked, collapsed sections expand; drop wire/announcement internals. |
| Validating one step of a wizard | rewrite | Keep rule-on-later-step guidance; defer detail to the Wizard page. |
| When a failure has no field | rewrite | Keep the form-level notice meaning and the two fixes; drop 'smoke alarm' and Filament comparison. |
| Divergences from Filament v5 | drop | Pure parity talk. |

Gotchas that must survive: live() needs HandlePrecognitiveRequests. do not declare rules()/attributes()/messages() on a composing request; use ownRules()/ownAttributes()/ownMessages(). composition widens validated(); use dehydrated(false) or ownRules 'exclude' to narrow. a key in ownRules replaces the derived rule wholesale. disabled/dehydrated(false)/hidden fields are excluded, not validated. a SchemaFormRequest schema() instance is consumed; do not reuse it to render. compound field live() runs parent rules only. upload fields: use SignedUpload on the token, never file/mimes. 2 fields sharing one name are refused. a rule on a hidden field in your own rules() yields the form-level notice.

### `05-forms/08-date-picker.md`

DatePicker: ISO Y-m-d value, native vs calendar, min/max, displayFormat, captionLayout, default, and the date_format rule.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep ISO Y-m-d is always the value and there is no format(); drop comparison to date-time/time pickers wording. |
| Setting a label | drop | Duplicate of shared field basics. |
| Adding placeholder text | drop | Duplicate of shared field basics. |
| Adding helper text | drop | Duplicate of shared field basics. |
| Choosing a native input or a calendar | rewrite | Keep default native, native(false) for bundled calendar, theming note; drop 'deliberate polarity' and decorative-icon accessibility detail. |
| Restricting the selectable range | keep | minDate/maxDate. |
| Formatting the calendar's display | keep | displayFormat tokens, calendar-only, value unchanged; includes the combined example. |
| Reaching a far-off date quickly | keep | captionLayout options, calendar only. |
| Setting an initial date | keep | default() ISO string. |
| Marking the field as required | drop | Duplicate of shared field basics. |
| Validating as the user chooses | drop | Duplicate of live() in shared basics. |
| Disabling the field | drop | Duplicate of shared field basics. |
| The format your FormRequest names | keep | date_format:Y-m-d over date, nullable, min/max need server rules too; move to a Validation section on the page. |

Gotchas that must survive: use date_format:Y-m-d, not date; add nullable to optional dates. minDate/maxDate are browser-side; pair with after_or_equal/before_or_equal. displayFormat and captionLayout do nothing unless native(false). native(true) is the same as the default. unsupported displayFormat tokens are refused at declaration.

### `05-forms/09-radio.md`

Radio group: options, descriptions, inline, boolean() shorthand, default.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Single-choice overview. |
| Defining the options | rewrite | Keep link to Select options shapes; one example. |
| Adding a description to an option | keep | descriptions() keyed by value. |
| Setting a label | drop | Duplicate of shared field basics. |
| Adding helper text | drop | Duplicate of shared field basics. |
| Laying the options out inline | keep | inline(). |
| Using the yes or no shorthand | keep | boolean() uses ints 1/0; pair with boolean rule. |
| Setting an initial selection | keep | default(); holds the combined example. |
| Marking the field as required | drop | Duplicate of shared field basics. |
| Validating as the user chooses | drop | Duplicate of shared field basics. |
| Disabling the field | drop | Duplicate of shared field basics. |

Gotchas that must survive: boolean() values are integers 1/0, validate with boolean not in:. default must match an option value.

### `05-forms/10-checkbox-list.md`

CheckboxList: options, columns/gridDirection, descriptions, BelongsToMany relationship sync, default, searchable, bulkToggleable.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Value is an array of selected values. |
| Defining the options | rewrite | Link to Select options shapes; one example. |
| Setting a label | drop | Duplicate of shared field basics. |
| Adding helper text | drop | Duplicate of shared field basics. |
| Laying the options out in columns | keep | columns() fills down then across; gridDirection(Row). |
| Describing each option | keep | descriptions() keyed by value. |
| Options from a relationship | rewrite | Keep relationship()/sync/pivotData/label callbacks and app-page calls; compress query-bounds sentences. |
| Setting the initial selections | keep | default(array); holds combined example. |
| Marking the field as required | drop | Duplicate of shared field basics. |
| Validating as the user chooses | drop | Duplicate; compound live() caveat lives in Validation. |
| Disabling the field | drop | Duplicate of shared field basics. |
| Letting the user search the options | keep | searchable() is client-side filtering. |
| Selecting every option at once | keep | bulkToggleable() acts on visible options only; requires options or relationship. |

Gotchas that must survive: select-all with an active search selects only matching options and never touches disabled ones. searchable() and bulkToggleable() without options()/relationship() are refused at build. relationship() syncs BelongsToMany; unticked records are detached. app pages must call fillRelationships/withoutRelationships/saveRelationships. dotted interests.1 errors aggregate under the field.

### `05-forms/11-tags-input.md`

TagsInput: array of strings, suggestions, show-when-empty, default, and no separator().

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Value is an array of strings. |
| Setting a label | drop | Duplicate of shared field basics. |
| Adding placeholder text | drop | Duplicate of shared field basics. |
| Adding helper text | drop | Duplicate of shared field basics. |
| Offering suggestions | rewrite | Keep suggestions(), keyboard behaviour in two lines, free tags still allowed; trim. |
| Showing suggestions before the user types | keep | showSuggestionsWhenEmpty(false). |
| Setting initial tags | keep | default(array). |
| Marking the field as required | drop | Duplicate of shared field basics. |
| Validating as the user chooses | drop | Duplicate of shared field basics. |
| Disabling the field | drop | Duplicate of shared field basics. |
| Storing tags as a delimited string | rewrite | Keep as a limitation: no separator(); implode in your handler; drop 'decision not a gap' and Livewire talk. |

Gotchas that must survive: no separator(); join the array yourself. free-typed tags are always allowed alongside suggestions. per-item rules go through skills.* nestedRecursiveRules.

### `05-forms/12-key-value.md`

KeyValue: map of string to string, labels, add label, reorderable, default, duplicate-key blocking, locking rows.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Value is a string map. |
| Setting a label | drop | Duplicate of shared field basics. |
| Adding helper text | drop | Duplicate of shared field basics. |
| Labeling the key and value columns | keep | keyLabel/valueLabel. |
| Labeling the add row button | keep | addActionLabel. |
| Making rows reorderable | keep | reorderable(). |
| Setting the initial pairs | keep | default(map); holds combined example. |
| Preventing duplicate keys | keep | Built-in client behaviour users will see; nothing to configure. |
| Validating as the user edits | drop | Duplicate of compound live() note in Validation. |
| Marking the field as required | drop | Duplicate of shared field basics. |
| Disabling the field | drop | Duplicate of shared field basics. |
| Locking the rows | rewrite | Keep editableKeys/editableValues/addable/deletable; trim read-only vs disabled rationale to one line. |

Gotchas that must survive: duplicate keys are blocked in the browser only; add a server rule if it matters. locking both editableKeys and editableValues makes it read-only. inside a Repeater row an empty map currently posts empty string (see Repeater).

### `05-forms/13-file-upload.md`

FileUpload: token-based upload flow, endpoint, security contract, SignedUpload rule, claiming, editing existing files, private disks, multiple, UI, thumbnails, panel, avatar, image editor, unsupported v5 setters.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | What FileUpload gives you and the basic example. |
| How a file actually travels | rewrite | Keep: upload to your endpoint, token is the value, submit stays JSON; drop the multipart-rejected measurements. |
| Writing the endpoint | keep | Complete controller and route with field whitelist and validate-before-store. |
| The security contract | rewrite | Keep token not owner-bound, route authorization, validate-first, tmp store config, prune schedule; compress. |
| Validating the form | keep | SignedUpload on the token; never file/mimes. |
| Claiming the file | keep | Upload::claim in mutateFormDataBeforeSave. |
| Editing a record that already has a file | keep | disk() mints retained token; files() escape hatch. |
| A file on a private disk | rewrite | Keep visibility('private') signed URL and preview_ttl; drop 'by accident' history. |
| Several files | keep | multiple/maxFiles/maxSize, array of tokens, errors keyed attachments.1. |
| What the reader sees | rewrite | Keep progress, remove never deletes, drop-zone, save waits for upload, endpoint rejection shown on file; trim. |
| Thumbnails | rewrite | Keep: image thumbnails automatic, no flag; drop provenance of preview source. |
| The panel | keep | panelLayout and ratio/height options with accepted formats; openable/downloadable/reorderable/appendFiles. |
| Avatars and image rules | keep | avatar() bundle and crop/resize options. |
| The image editor | keep | imageEditor options and automaticallyOpenImageEditorForAspectRatio requirements. |
| Not carried | rewrite | Keep as 'Unsupported options' list with use-instead, no direct-to-cloud/chunked; drop ADR references and per-group reasons. |
| Where this differs from Filament | rewrite | Keep 'removing never deletes; delete the old file in your handler' and oriel:prune-uploads; drop Livewire/v5 comparison. |

Gotchas that must survive: the field value is a signed token, not a path; validate it with SignedUpload, never file/mimes. validate the file BEFORE storing in your endpoint. tokens are not owner-bound: put authorization on the routes and keep tokens out of logs. point oriel.uploads.disk at a non-public disk. schedule oriel:prune-uploads hourly. removing a file never deletes it; delete old files in your save handler. disk() is required for edit pages to show the stored file. private disks need visibility('private'). maxFiles/minFiles/reorderable/appendFiles are refused on a single-file field. automaticallyOpenImageEditorForAspectRatio needs a single field with exactly one imageAspectRatio. directory(), storeFiles(), saveUploadedFileUsing() and other Filament setters throw. active-content SVG/HTML never gets an open link.

### `05-forms/14-repeater.md`

Repeater: rows as sub-schemas, wildcard validation, error routing through reorder/delete, row contents, modals, wizard steps, controls and chrome, headings, item actions and MountedItem, simple(), table(), relationship() persistence.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | What it is, example, and value shape. |
| The item model | drop | Wire template/naming internals; only the wildcard-as-rule-key fact survives, moved to Validation. |
| Validation | keep | Wildcard rules and minItems/maxItems are not enforcement. |
| What happens when you reorder after a failed submit | rewrite | Keep: errors stay with their row through reorder/delete, deleted-row message, array-level errors; drop identity mechanics and ordering-by-rule note. |
| What can go in a row | rewrite | Keep supported fields, nested Repeater refusal, KeyValue empty-map defect as a gotcha; drop 'Filament nests nowhere' and ADR-0063 reference. |
| Inside a modal or a relation manager | rewrite | Keep: works in modals; prefilled modal needs defaultItems(0) and loses closure headings; drop mechanics. |
| Inside a wizard step | keep | Step must send field name plus each row pattern; real gotcha. |
| The controls | keep | Combined itemLabel/addActionLabel/defaultItems/min/max/collapsible/cloneable example. |
| Adding, removing and reordering | rewrite | Keep flags and the refused combinations as bullets; drop Filament inset() note and closure-versus-literal essay beyond one line. |
| Where the add button sits | rewrite | Keep addActionAlignment values; drop justify/between refusal reasoning to one line. |
| A row heading that wraps | keep | truncateItemLabel(false). |
| Rows with no header at all | rewrite | Keep itemHeaders(false) removes all header controls and throws with reorderable/collapsible/cloneable; drop Filament contrast. |
| Row headings | rewrite | Keep itemLabel string vs closure snapshot semantics, positional fallback, defaultItems, collapsible/collapsed, live scope; drop Filament-contrast sentences. |
| Adding actions to each row | rewrite | Keep extraItemActions, MountedItem getItemState/getRawItemState/getIndex/getRecordKey, untrusted position; drop 'Neither is trusted more' prose to one line. |
| Changing the list | rewrite | Keep getState/fillState returning state JSON and addable/deletable check scope; drop key-comparison minutiae. |
| What an item action cannot be | rewrite | Keep refused options as a short limitations list; drop Filament $arguments['item'] remark. |
| One field, a flat list: simple() | rewrite | Keep simple(), flat value, hidden-label requirement, refused header options; drop Filament inconsistency paragraphs. |
| Rows under headings: table() | rewrite | Keep TableColumn options, position pairing and count-must-match throw, scroll behaviour; drop Filament contrast. |
| Rows that are database records: relationship() | keep | relationship(), orderColumn, fillFromRelationship example. |
| The controller does the write | keep | validateRelationship then saveRelationship; declare the same field in controller. |
| The one rule your FormRequest must add | keep | Repeater::RECORD_KEY nullable rule or every save duplicates records. |
| Rows nothing claims are deleted | keep | Unclaimed records are deleted; mark field 'present'. |
| Ordering | rewrite | Keep orderColumn permutes existing values and reorder needs it; drop table reorder cross-talk detail. |
| What the flags enforce | rewrite | Keep: on a relationship repeater addable/deletable hold at the server; compress boundary minutiae. |
| What is refused | rewrite | Keep: no simple()+relationship(), only hasMany/hasOne; drop Filament belongsToMany deletion tale. |
| Builder | drop | Pointer with ADR reference; replace by a nav link. |
| Where this differs from Filament | drop | Parity talk. |

Gotchas that must survive: a relationship repeater deletes records no row claims; mark the field present. add tasks.*.Repeater::RECORD_KEY => nullable/integer or validated() strips it and saves duplicate records. minItems/maxItems are browser affordances; the FormRequest enforces. inside a wizard step send the field name plus each tasks.*.field pattern; tasks.* alone validates no rows. a Repeater cannot contain another Repeater. KeyValue inside a row posts empty string for an empty map; give a default() or accept it in rules. prefilled modal needs defaultItems(0) and closure itemLabel does not resolve. closure itemLabel is a server snapshot and does not follow typing. itemHeaders(false) beside reorderable/collapsible/cloneable throws. addable(false) with cloneable() is refused. simple() cannot combine with schema(), table() or relationship(). table() column count must equal schema field count. orderColumn is required to reorder a relationship repeater. relationship must be hasMany/hasOne.

### `05-forms/15-builder.md`

Builder: typed blocks, {type,data} stored shape, block picker, per-type validation with Rule::forEach, unknown stored types, shared repeater chrome, between-block insertion, item actions.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Builder vs Repeater and the full example. |
| The block model | rewrite | Keep Block name uniqueness, schema/label/icon/maxItems/columns; drop 'no blocks prop on the wire' and source file paths and ADR-0024 reference. |
| The stored shape | keep | {type,data} shape, array cast, and the .data. segment in rule and error keys. |
| The picker | keep | blockPickerColumns/blockPickerWidth with derived width, empty state. |
| Searching the picker | rewrite | Keep searchable/searchPrompt/noSearchResultsMessage/searchDebounce and refusal without searchable; drop popover-vs-menu implementation note. |
| The validation pattern | rewrite | Keep the Rule::forEach FormRequest, relative keys, and the sometimes() trap; drop test-file references, Filament injected-rule comparison and ADR-0005 reasoning, and reconcile with the composing request which does require a declared type. |
| Tolerance for an unknown stored type | rewrite | Keep: unknown stored blocks render read-only and round-trip unchanged; drop the Filament put-down. |
| What a Builder shares with a Repeater | rewrite | Keep combined example and Builder-specific names (truncateBlockLabel, blockHeaders, blockIcons, blockLabels, blockNumbers); drop 'same machinery' narration. |
| Inserting a block between two others | rewrite | Keep addBetweenAction() opt-in, one picker per gap; drop the Filament differences paragraph. |
| Adding actions to each block | keep | extraItemActions with MountedItem, type beside data; points to Repeater page. |
| Not shipped yet | rewrite | One-line limitation: no block previews, no defaultItems(); builder starts empty. |
| Where this differs from Filament | drop | Parity talk. |

Gotchas that must survive: rule keys and error keys carry an extra .data. segment: content.0.data.text, template content.*.data.text. use Rule::forEach for per-type rules; sometimes() silently never runs for content.*.data.text. write content.*.type with Rule::in([...]) in a hand-written request (a composing request requires a declared type itself). Block names must be unique within a Builder, duplicates throw. Block maxItems is a client affordance; the request enforces. blockHeaders(false) beside reorderable/collapsible/cloneable/blockIcons throws. blockIcons() throws when no block declares an icon. picker search options without searchable() are refused. stored blocks of an unknown type survive unchanged. no defaultItems(): a builder always starts empty.

### `05-forms/16-reactivity.md`

visible/hidden/disabled closures with $get, afterStateUpdated/$set, live() modes, validating conditional fields, repeater-scoped $get, operation-scoped visibility, request cost, multiple reactive forms, forms that cannot react.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Visibility and computed values are PHP closures run on the server. |
| Showing a field only when it applies | keep | visible(fn Get) with live() on the driver; $get by name or type hint. |
| What happens when a field is hidden | rewrite | Keep: hidden fields are not rendered, hold no value, do not submit; drop Filament and tree-construction explanation. |
| Disabling instead of hiding | keep | disabled(fn) still submits but is excluded; dehydrated() writes it. |
| Computing one field from another | rewrite | Keep afterStateUpdated/$set, closure params, hooks add up, $set does not trigger own hook (shouldCallUpdatedHooks), reactive state is untrusted so scope queries; drop 'it is an endpoint you wrote' preaching to one line. |
| Choosing when a field reacts | keep | live(), live(onBlur), live(debounce); onBlur+debounce refused. |
| Validating a conditional field | rewrite | Keep: composing request excludes hidden fields automatically; otherwise Rule::excludeIf; drop ADR-0048 D2 amendment talk and repeated authority prose. |
| Reading a field inside a repeater | rewrite | Keep relative $get, isAbsolute: true, added-row-first-reaction timing, filled rows paint correct shape; drop 'one thing a first render cannot see' unless trimmed to the closure-default gotcha. |
| Showing a field only on some operations | keep | visibleOn/hiddenOn/disabledOn and $operation. |
| What this costs | rewrite | Keep: one request per reaction, patches only that form, onBlur/debounce reduce; drop 23-field benchmark numbers. |
| More than one form on a page | rewrite | Keep: give each reactive form a key(); duplicates refused; submit waits for in-flight reaction; drop session-save internals. |
| When a form cannot react | keep | Hand-assembled forms need ->reactive(url); modal actions need a key(). |

Gotchas that must survive: the driving field needs live(); the shown/hidden field needs no marking. hooks receive browser-posted values: scope queries (auth()->user()->projects()->find) instead of Project::find. $set does not fire that field's own afterStateUpdated unless shouldCallUpdatedHooks: true. afterStateUpdated adds hooks; null clears them. onBlur and debounce together are refused. hand-written request: scope rules with Rule::excludeIf or a hidden field fails with an invisible error. hand-assembled forms need reactive(url) or $get closures throw. give each reactive form on one page a key(). a just-added repeater row shows the short shape until its first reaction. a closure default read by another closure on first render has nothing to read.

### `05-forms/17-date-time-picker.md`

DateTimePicker field: native vs calendar, range, display vs stored format, seconds/steps, and the date_format FormRequest contract.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Value contract is essential but the opening front-loads format talk and cross-links; keep default string and the date_format pointer. |
| Setting a label | drop | Generic label() boilerplate repeated on every field; belongs once in Forms fields overview. |
| Adding placeholder text | keep | Short placeholder() example, fold into a single options list. |
| Adding helper text | drop | Generic helperText() boilerplate covered by the shared field page. |
| Choosing a native input or a calendar | keep | native(false) opt-in swaps to calendar; real user decision. |
| Restricting the selectable range | keep | minDate/maxDate usage with ISO strings. |
| Formatting the calendar's display | rewrite | Keep displayFormat is calendar-only and not what is stored; drop 'exactly as on DatePicker' parity phrasing and the combined example's parity marker. |
| Reaching a far-off date quickly | keep | captionLayout values and inert-without-native(false) gotcha. |
| Showing or hiding seconds | rewrite | Keep seconds(false); drop 'matching Filament's default'. |
| Setting the step size for each unit | keep | hoursStep/minutesStep/secondsStep signatures and defaults. |
| Setting an initial date and time | keep | default() with ISO local string. |
| Marking the field as required | drop | Generic required() boilerplate covered by validation page. |
| Disabling the field | drop | Generic disabled() boilerplate. |
| Choosing the stored format | rewrite | Keep the four-format table, backslash note, and seconds/precision mismatch rule; drop 'deliberate' framing and refusal prose beyond one-line limitation. |
| The format your FormRequest names | keep | Copy-pasteable rules and the date_format/nullable gotchas are the most useful part. |

Gotchas that must survive: Stored value is a local string with no timezone: default Y-m-d H:i:s, seconds(false) gives Y-m-d H:i, format() can give the T separator. FormRequest must use date_format with the exact stored format, not the tolerant date rule; \T must be escaped in the rule. Add nullable on optional fields: date_format alone fails an explicit null. displayFormat(), minDate/maxDate, captionLayout only apply with native(false). format() accepts only four values; arbitrary display tokens are rejected (use displayFormat for looks). format without seconds beside a seconds-showing control throws at build; seconds(false) with Y-m-d H:i:s is legal and stores :00. default() is an ISO local string.

### `05-forms/18-time-picker.md`

TimePicker field: time of day only, seconds and steps, stored format H:i:s or H:i, and the date_format FormRequest contract.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep value contract; trim the make() name boilerplate. |
| Setting a label | drop | Generic label() boilerplate. |
| Adding placeholder text | keep | placeholder() option. |
| Adding helper text | rewrite | Keep helperText() line; the trailing paragraph is v5 parity talk, keep only 'no date options on TimePicker' as one-line limitation. |
| Showing or hiding seconds | rewrite | Keep seconds(false); drop 'matching Filament's default'. |
| Setting the step size for each unit | keep | Step setters plus the combined quarter-hour example. |
| Setting an initial time | keep | default() string in the stored format. |
| Marking the field as required | drop | Generic required() boilerplate. |
| Disabling the field | drop | Generic disabled() boilerplate; also holds the ADR line to remove. |
| Choosing the stored format | rewrite | Keep the legal mismatch example and the pinning gotcha; drop 'refused/tells you' narration. |
| The format your FormRequest names | keep | Rules example and why date_format beats date. |

Gotchas that must survive: Stored value is H:i:s by default, H:i with seconds(false). FormRequest must use date_format:H:i:s or H:i, never date (which accepts 09:30 as today and rolls 25:70 forward). Add nullable on optional fields. seconds(false) with format('H:i:s') edits to the minute and stores :00 (for TIME columns). format('H:i') while seconds shown throws at build. Naming format() pins it: later flipping seconds() on a pinned field throws. No native()/minDate/displayFormat/captionLayout on TimePicker.

### `05-forms/19-color-picker.md`

ColorPicker field: text input plus swatch panel, hex/hsl/rgb/rgba formats.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | What it is and minimal example. |
| Setting a label | drop | Generic label() boilerplate. |
| Choosing a color format | keep | Core option with sugar setters and the allowed-set error. |
| Adding helper text | drop | Generic helperText() boilerplate. |
| Marking the field as required | drop | Generic required() boilerplate. |
| Disabling the field | drop | Generic disabled() boilerplate; holds ADR/parity footer to remove. |

Gotchas that must survive: Default format is hex (#3b82f6); hex()/hsl()/rgb()/rgba() sugar or format(). format() outside hex, hsl, rgb, rgba throws at build. No hsla() format.

### `05-forms/20-hidden.md`

Hidden field: carries a value through form state with no rendered control.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Use case (parent id, signed token) and example. |
| The one tuner it has | rewrite | Keep default() and fill(); drop Filament comparison and 'inert control' philosophy. |
| Label and helper text are refused, not silently ignored | rewrite | Collapse to one-line limitation: label() and helperText() throw on Hidden; use a visible field; drop v5 comparison. |
| What still works | keep | Lists inherited props that apply; drop ADR footer. |

Gotchas that must survive: label() and helperText() throw InvalidArgumentException on Hidden. No placeholder(). default() is the main tuner; Form::fill() seeds it from a record. disabled() stops it contributing a value; required/live/visible/hidden still work.

### `05-forms/21-markdown-editor.md`

MarkdownEditor: EasyMDE install, toolbar, server-rendered sanitized preview, attachments, fill, validation, faker.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep what it is and the stored-as-plain-string note; trim make() boilerplate. |
| Installing the editor | rewrite | Keep npm and CSS imports; trim dynamic-import bundle-chunk detail to one line. |
| Setting a placeholder and a height | keep | placeholder/minHeight/maxHeight with defaults. |
| Choosing the toolbar buttons | keep | Button list, grouping, disable/enable helpers; keep keyboard note as one line. |
| Adding a preview | keep | previewUsing() plus controller using renderPreview(); drop 'deliberately the only one' narration. |
| What the preview is safe against | rewrite | Keep a short Security note (escaped HTML, safe protocols, allow-list); drop 'neither layer is load-bearing' and CommonMark defaults talk. |
| Accepting attachments | rewrite | Keep endpoint, limits, controller and orphan-file gotcha; drop the 2026-08-19 history paragraph. |
| Filling from a record | keep | Form::fill() example. |
| Validation | keep | FormRequest rules example. |
| Generating fake content | rewrite | Keep orielMarkdown() usage; move to Testing page; drop 'Filament's filamentMarkdown() portable' line. |
| Rendering the generated content | keep | toString vs toRenderedHtml. |
| Hostile mode | rewrite | Keep hostile() for tests; drop the 'divergence from Filament v5' sentence. |

Gotchas that must survive: npm install easymde and import easymde/dist/easymde.min.css before @orielphp/vue3/oriel.css. Value is a raw markdown string; nothing converts it. Unknown toolbar button name throws. Without previewUsing() there is no preview control. Only supported way to turn markdown into HTML is renderPreview(); it escapes raw HTML, blocks javascript:/data: links, and sanitizes. fileAttachmentsMaxSize is in kilobytes; both limits re-checked on server. Empty accepted-types list means any type accepted; to disable attachments declare no endpoint. Attachments upload immediately; abandoned drafts leave files behind, sweeping is the app's job. fileAttachments(false) disables even with an endpoint. validateFileAttachment($request) in the controller; return {url}.

### `05-forms/22-rich-editor.md`

RichEditor: Tiptap WYSIWYG storing HTML; toolbar, tables, colours, images, merge tags, attachments (public/private), security belts, faker, unsupported v5 members.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep WYSIWYG-stores-HTML definition; drop 'last field v5 had that Oriel did not' parity line. |
| Installing the editor | rewrite | Keep npm command and same-version warning; drop measured byte counts and bundle-growth numbers. |
| The state is HTML, stored verbatim | rewrite | Keep 'stored as HTML, render through html()'; drop v5 json() mode rationale and cross-link web. |
| Choosing the toolbar buttons | rewrite | Keep button vocabulary, default groups, disable/enable helpers; drop v5 console-error comparison and hasToolbarButton internals. |
| The table tools | rewrite | Keep list of table operations and 'not configurable'; drop 'Filament v5's own, carried over' and floatingToolbars() talk. |
| Headings, marks and blocks beyond the default toolbar | rewrite | Keep the opt-in buttons and stored markup shapes; drop v5 class=lead comparison and the display-door explanation. |
| Text colours | rewrite | Keep textColors()/TextColor examples, customTextColors, renderer palette example; drop v5 'accepts any string' and belt internals. |
| Images: resizing and alt text | rewrite | Keep resizableImages/editableImageAlt and stored attributes; drop wire-change reasoning and v5 comparison. |
| Keeping the toolbar in view | rewrite | Keep sticky methods, overflow gotcha and stickyOffset formats; drop v5 panel-placement comparison. |
| Reading the content as plain text | keep | toText() example for mail text parts. |
| Wording the upload line | keep | uploadingFileMessage() option; one line. |
| Accepting attachments | rewrite | Keep endpoint contract, limits, controller; drop 2026-08-19 history and parity marker. |
| Keeping attachments private | rewrite | Keep disk/visibility setup, endpoint, getFileAttachmentUrlUsing and key-rotation gotchas; drop 'as in Filament v5' asides. |
| Merge tags | rewrite | Keep declaration, three insertion ways, display maps and the trust warning; drop 'exactly as v5 stores it' and digit-key v5 comparison. |
| Filling from a record | keep | Form::fill() example. |
| Validation | rewrite | Keep rules example and HTML-length gotcha; drop v5 maxLength comparison. |
| Security | rewrite | Keep: stored verbatim, always render via html(), allowed links/protocols, rel noopener, 20,000 byte read; drop belt-by-belt internals, mutation-check talk, v5 migration class-alias paragraph and refused-setter rationale. |
| An image with no alt text is your page's problem to solve | rewrite | Keep the user-facing accessibility gotcha and three remedies; cut 'both repairs are worse' defence to one line. |
| Generating fake content | rewrite | Keep orielRichContent() usage and block list; move to Testing page. |
| Using a field's own merge tags | keep | Factory example with the field vocabulary. |
| Rendering the generated content | keep | toHtml vs toRenderedHtml, renderUsing. |
| Hostile mode | rewrite | Keep hostile() purpose and example; drop the exhaustive catalogue and v5 divergence. |
| What the faker refuses | rewrite | One-line limitation: mention(), customBlock(), block(), inline(), toArray(), toValue() are not supported. |
| What Filament v5 has that this does not | rewrite | Parity talk and refusal grounds drop; keep a short 'Not supported' list (json storage, linkProtocols, length rules, custom blocks, mentions, plugins) with no rationale. |

Gotchas that must survive: Optional peer packages must be installed together at one version (@tiptap/core, pm, starter-kit, extension-*); @tiptap/suggestion for merge tags; without them the toolbar renders but the surface stays empty. State is HTML stored verbatim: never echo it in Blade; render with ->html() on TextEntry/TextColumn or RichContentRenderer. Unknown toolbar button name throws. enable/disableToolbarButtons are refused against a closure toolbar. Table tools appear automatically with the table button and are not configurable. h4-h6, highlight, small, lead, details, grid are opt-in via toolbarButtons. textColors() colours must be hex/keyword/rgb/hsl-family, otherwise throws; pass the same palette to html() or the renderer for colours to match. Dark mode follows the page's dark class; mail/PDF get the light shade. resizableImages() and editableImageAlt() are opt-in; width/height stored as plain numbers. stickyToolbar needs every ancestor overflow visible; use Section contained(false); stickyOffset accepts only a length or var(). fileAttachmentsMaxSize in KB; empty types list accepts all; no endpoint means no attachments. Attachments upload at once; abandoned drafts leave files. Private attachments need fileAttachmentsVisibility('private') on a disk that can sign URLs; saveUploadedFileAttachment() in the endpoint; rotating the app key without APP_PREVIOUS_KEYS breaks stored ids; id names a file not a record. Merge tags: value maps supplied on html()/renderer; undeclared tags show as nothing; a reader can place any key, so the map must hold only values writers may read. Digit-only merge tag ids can't be declared. max: rule bounds HTML length including tags. Renderer reads only the first 20,000 bytes. Images stored without alt are not fixed by the renderer; app must constrain writers or audit input. Unsupported: json() storage, linkProtocols(), length/minLength/maxLength, custom blocks, mentions(), plugins/tools/floatingToolbars/runCommands, dropdown toolbar group.

### `05-forms/23-saving-without-navigating.md`

Form saveUsing(): committing form state to a JSON endpoint without a page visit, triggers, controller, authorization, failure handling.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Motivation, minimal complete example, defines saveUsing(). |
| It sends what a submit sends | keep | Most important gotcha plus the shared FormRequest example; trim 'deliberate' narration. |
| The four shapes it covers | keep | Four triggers with examples (savesOnChange, onBlur, savesForm, state apply); trim the long savesForm placement sentence. |
| The controller | rewrite | Keep controller example and three callouts; drop 'core owns the boundary' division line and 'inline cell editing and reordering' references. |
| Authorization | rewrite | Keep both forms, fail-closed null behaviour, server-side check; drop the 'if omission meant anyone' argument. |
| What a save is allowed to write | rewrite | Keep the two-tier user-visible behaviour (unknown key refuses, disabled dropped); condense. |
| What the reader sees when a save fails | keep | Response/behaviour table; trim the revert prose. |
| Two saves at once | keep | Queue and last-write-wins behaviour. |
| Trust | rewrite | Keep untrusted-input warning; drop the cross-reference to reactivity's own duty paragraph. |
| Filament differences | drop | Pure parity talk about v5, Livewire and inline-editable columns. |
| Not yet built | rewrite | Reduce to one-line limitation: no debounced whole-form autosave; drop planned-work framing. |

Gotchas that must survive: A non-navigating save posts the form's whole state, same body as submit; one FormRequest validates both. Use sometimes rules in the FormRequest; omitted conditional fields are not failures. saveUsing() requires authorizeSaveUsing() or saveWithoutAuthorization(); omitting both errors. Anything other than literal true from the authorize closure refuses (null refuses). Build the same form in the page and the controller; validateSave() reads writable fields from it. Notifications must travel in the response body under the oriel key, not the session. validateSave() throws: AuthorizationException gives 403, ValidationException gives 422. Body keys naming no declared field refuse the whole write; declared-but-disabled fields are dropped unless dehydrated(). savesForm() action needs a form around it and not a modal, or it throws at build. savesOnChange(onBlur: true) for text inputs. Status handling table: 200, 403, 422 keeps input, 401/419 reload, 429 wait, 500 silent revert. Second save is queued, last write wins. Posted state is untrusted input; scope any closure queries yourself. No debounced autosave.

### `05-forms/24-country.md`

Country: factory returning a Select preloaded with 249 ISO 3166-1 countries, localized labels, Countries helper.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep 'returns a Select, every Select method works'; drop the factory-not-component design justification and wire type: select detail. |
| Reach for searchable() | keep | Practical advice and client-side filtering note. |
| Curating the list | keep | only()/except() example and unknown-code behaviour. |
| Localizing the labels | rewrite | Keep locale-following and ext-intl fallback; the example does not pass a locale as the prose claims, fix when writing. |
| The value contract | keep | Uppercase alpha-2 and Rule::in validation. |
| The list itself | rewrite | Keep the Countries method table; drop the platform-enumeration explanation (RangeError, CLDR). |
| Filament parity | drop | Parity talk. |

Gotchas that must survive: Country::make() returns a Select, so every Select method works. Call searchable() yourself; no options route, filtering is client-side. Submitted value is uppercase ISO alpha-2 code, never a name. Countries::only()/except() throw on an unknown code. Validate with Rule::in(Countries::codes()). ext-intl not required; falls back to English names. Labels follow the app locale.

### `05-forms/25-currency.md`

Currency: money input displayed formatted, submitted as a plain decimal string in major units.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | What it does and minimal example. |
| The value contract | rewrite | Keep display-vs-submit table and rules; replace the ADR-0066 sentence with plain 'validate with date_format-style rules in your FormRequest' wording. |
| Choosing the currency | keep | currency()/locale() and the invalid-code rule. |
| What is not sent | rewrite | Keep decimalPlaces() override; compress the Intl.NumberFormat derivation. |
| Negative amounts | keep | allowNegative() opt-in. |
| Defaults | keep | default() types and normalization. |
| The optional dependency | keep | npm install and graceful fallback. |
| Filament parity | drop | Parity talk about v5 money handling. |

Gotchas that must survive: Displays $1,234.50 but submits 1234.50 as a string in major units. Stored cents must be converted in your own write. Use decimal:0,2 rule so a formatted value fails 422 instead of silently becoming 1. Currency code is author config (default USD), must be three uppercase letters. decimalPlaces() overrides the currency's implied precision. Negatives are opt-in via allowNegative(). default() accepts string, int or float. vue-currency-input is an optional peer; without it falls back to a plain decimal input with the same contract. Oriel converts nothing; an untouched stored value comes back unchanged.

### `05-forms/26-phone.md`

Phone: country dial-code picker plus national number input, submitting canonical E.164.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | What it does and minimal example. |
| The value contract | keep | E.164 table and validation advice. |
| Choosing the default country | keep | defaultCountry() and the +1 tiebreak gotcha. |
| Curating the picker | rewrite | Keep countries() example; shorten the seven-excluded-codes list. |
| Changing the country keeps the number | keep | User-visible behaviour, one line. |
| What the picker cannot do | rewrite | Keep shared-code best effort limitation; drop Anguilla example detail. |
| No third-party library | rewrite | Reduce to one line: the picker is a native select, keyboard and screen-reader friendly; drop justification. |
| Filament parity | drop | Parity talk about TextInput::tel(). |

Gotchas that must survive: Submitted value is canonical E.164 (+ then digits only), punctuation dropped as typed. Per-country validity is not checked; use a regex rule or a package like propaganistas/laravel-phone. defaultCountry() also breaks ties on shared dial codes such as +1; a code with no calling code throws. countries() curates the picker; default is 242 countries (seven ISO codes have no calling code). Changing country re-dials the same national number. Stored-value-to-country matching is longest-prefix best effort and never alters what is submitted. Picker is a native select.

### `05-forms/27-field-chrome.md`

Hints, hintIcon/hintColor, ten extra content positions, inlineLabel, and aria wiring shared by all fields and infolist entries.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Frames hints and extra content positions on every field. |
| Hints | keep | hint, hintIcon, hintColor and icon-registry note. |
| Extra content positions | keep | Ten-position table and Badge/Action examples. |
| The same positions on an infolist entry | keep | Eight-of-ten fact and example. |
| Hint or helper text? | keep | Practical guidance on when to use each. |
| Putting labels beside their fields | rewrite | Keep inheritance rules, responsive behaviour, composition bullets and the no-effect list; drop Filament centring comparison and 'Oriel offers no alignment option' parity lines. |
| What a reader is told | rewrite | Keep as a short accessibility note: helper and error are wired through aria-describedby automatically. |

Gotchas that must survive: hintIcon() second argument is the accessible name and tooltip; without it the icon is decorative. Icon names come from the icon registry; add more with registerIcons(). Entries offer eight of ten positions (no error positions). helperText instructs below the control, hint qualifies beside the label. inlineLabel() on a container reaches every nested field; field setting wins, nearest container wins, null defers. inlineLabel stacks below 640px (sm). RichEditor, Repeater, Builder, rule builder ignore inlineLabel (accepted, no effect). Toggle/checkbox with inline label draws control in wide column; inline() has no effect there. hiddenLabel() keeps the label column in place. helper text and errors stay with the control, hint and required marker with the label. aria-describedby wiring is automatic.

### `05-forms/28-toggle-buttons.md`

ToggleButtons: segmented radio or checkbox group with colours, icons, tooltips, layouts, sizes and boolean() sugar.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | What it is, when to use, minimal example. |
| What it is, underneath | rewrite | Keep native radios/checkboxes accessibility note in two lines; drop 'Filament renders it the same way'. |
| One value or several | keep | multiple() with default list. |
| Colours, icons and tooltips | keep | Parallel-map shape and selection/tooltip gotchas; drop 'Filament's own shape' and 'Filament makes the same trade'. |
| Layout | rewrite | Keep grouped/inline/columns/gridDirection/fullWidth/size/hiddenButtonLabels; drop 'as in Filament' asides and the refused-size comparison. |
| Yes and no | keep | boolean() sugar and its multiple() limitation. |
| Validation | keep | Implicit in rule and multiple() .* behaviour. |
| What is not here | rewrite | One-line limitation: disableOptionWhen() is not supported; drop distinct() blocking talk and ADR footer. |

Gotchas that must survive: Renders native radios (single) or checkboxes (multiple), so keyboard and screen readers behave normally. multiple() makes value a list and default must be a list. colors()/icons()/tooltips() are parallel maps keyed by option value. Colour only shows on the selected option; unselected draw as outline. Unknown colour name draws default surface with a dev warning. Disabled option with a tooltip stays enabled and uses aria-disabled. grouped(), inline() and columns() are alternatives. size() accepts xs, sm, md, lg, xl; anything else throws. hiddenButtonLabels() needs icons() or buttons are blank. boolean() seeds 1/0 with Yes/No, colours and icons; boolean() with multiple() throws. Declared options add an implicit in rule (on field.* under multiple()). disableOptionWhen() not available.

### `05-forms/29-morph-to-select.md`

MorphToSelect: kind selector plus record selector for a morphTo relation, with server-side search per type.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | What it does and the full example. |
| It needs a reactive form | rewrite | Keep the requirement and fix; drop 'nothing client-side knows' internals. |
| The two columns | keep | Column naming, validation rules and columnNames(). |
| What a type is | keep | Type, morph alias and alias() with duplicate-alias error. |
| The record selector before a kind is chosen | rewrite | Keep 'drawn empty and disabled'; drop Filament hidden/dehydrated comparison. |
| Drawing the kind as a row of buttons | keep | typeSelectToggleButtons() and searchable() scope. |
| Searching a type's records on the server | keep | titleAttribute, searchColumns, modifyOptionsQueryUsing, optionsLimit, custom search closures. |
| How the route knows which type to search | drop | Options-route 404 and URL internals; keep only one-line note that the route exists on resources/relation managers. |
| The stored record on an edit screen | rewrite | Keep label resolution and getOptionLabelUsing; trim leak-protection detail to one line. |
| Validation | keep | Key validated against the chosen type's query. |
| Changing the two selectors | rewrite | Keep modify*SelectUsing and type-level callback; cut the rationale about options route judging, keep the 'cannot change visibility' limitation. |
| Case folding in a type's search | rewrite | Keep forceSearchCaseInsensitive and PostgreSQL note; drop 'follows Filament' and SQLite ASCII-folding detail. |
| What is not here | rewrite | Keep one-line limitations (preload, native, allowHtml unsupported; types() is an array); drop justification and ADR footer. |

Gotchas that must survive: make() takes the morphTo relation name; writes {name}_type and {name}_id (columnNames() to rename). Only works inside a reactive form: a Page form already is, hand-built forms call Form::reactive($url); otherwise serialization throws. Write the Rule::in rule for the _type column yourself. Type stores the morph alias (class name unless morph map); alias() pins it; duplicate aliases throw. Record selector is drawn empty and disabled until a kind is chosen. typeSelectToggleButtons() changes only the kind selector. A type with titleAttribute() is searched on the server via the options route; a type with options() embeds them; both can mix. Options route exists only on resources and relation managers; on a page form use options() types or no searchable(). Search honors searchColumns, modifyOptionsQueryUsing, optionsLimit (50), LIKE escaped. modifyTypeSelectUsing/modifyKeySelectUsing run once at build, cannot read $get. Type-level modifyKeySelectUsing cannot change hidden/visible/disabled/dehydrated (throws). forceSearchCaseInsensitive: LIKE case behaviour depends on DB (PostgreSQL case sensitive). types() takes an array, not a closure. Validation of the key follows the chosen type query.

### `05-forms/30-relationship-containers.md`

relationship() on Section/Fieldset/Grid/Flex: filling and saving a related record's fields through HasOne, MorphOne, BelongsTo, MorphTo.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep what and example; drop 'follows Filament v5's own saving data to relationships'. |
| Filling and saving on your own page | keep | The controller recipe and server-side lookup guarantee. |
| What each relation does | keep | Per-relation behaviour including nullable FK requirement; drop 'exactly as v5 requires'. |
| Saving conditionally | rewrite | Keep condition closure and delete-vs-dissociate behaviour; drop 'deliberate departure from v5'. |
| Two containers, one relation | rewrite | Keep first-visible-wins behaviour; drop 'as in v5'. |
| Inside the container | keep | What fields, closures and relationship selects see. |
| What is refused | rewrite | Convert to a 'Limitations' list of one-liners with the use-instead alternative; drop v5 mutate* hook refusal reasoning. |
| A relation container or a field with a structured value | rewrite | Keep the Key value vs container distinction in two lines; drop ADR footer. |

Gotchas that must survive: Fields inside get the relation name as prefix (team.name) in rules, errors and relative $get. Own page: fillRelationships($record) after fill(); controller must call withoutRelationships() and saveRelationships(). Resource edit/create pages and relation managers do this automatically. Related record is found server-side through the relation, never from the request. HasOne/MorphOne missing record is created; BelongsTo created first so FK must be nullable; MorphTo is update-only unless relatedModel is given. Condition false deletes HasOne/MorphOne but only dissociates BelongsTo/MorphTo. Hidden containers are not posted, nothing written. Two containers can bind one relation; first visible decides. Closures inside get the related record as $record (null if absent); relationship Select inside names a relation of the related model. Unsupported: Form::relationship(), nested relation containers, Repeater/Builder inside, plural relations, model-method names like delete/save. No mutateRelationshipData* hooks.

### `05-forms/31-slider.md`

Slider field (noUiSlider): range, step, multiple handles, orientation, tooltips, pips, behaviours, non-linear tracks, derived rules.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep required-by-default and seed-minimum behaviour; drop 'setter for setter Filament's slider' parity line. |
| Installing noUiSlider | keep | npm command and no-extra-stylesheet note. |
| The range and the step | rewrite | Keep range/step/decimalPlaces and rounding; compress derived-rule reasoning, drop Filament server-rounding comparison. |
| Keeping the handles off the ends | rewrite | Keep rangePadding() usage and two-number form; cut the padding-with-step and track-exception detail to one line. |
| Several handles | rewrite | Keep list default, array-cast and per-handle accessible name; drop Filament shape-reading comparisons. |
| A vertical track | keep | vertical() and rtl(false). |
| Right to left | rewrite | Keep follows page dir and rtl() override; drop panel comparison. |
| Tooltips | rewrite | Keep tooltips() booleans/list; drop RawJs formatter reference except one-line limitation. |
| Filling the track | keep | fillTrack() list semantics. |
| Pips | keep | pips(), PipsMode meanings, pipsValues, density, steppedPips. |
| The distance between handles | keep | minDifference/maxDifference and not-server-validated gotcha. |
| Behaviour | keep | Behavior enum meanings and combination limit. |
| A non-linear track | keep | nonLinearPoints() with example and unvalidated-steps gotcha. |
| Reacting to a change | rewrite | Keep one-request-per-change and onBlur note; drop 'Filament does the same'. |
| Validation | rewrite | Keep the single- vs multi-handle rule summary; drop Filament-derived-rule comparisons. |
| Accessibility | keep | Keyboard model and labelling, user-facing. |
| What is refused | rewrite | One-line limitations: pipsFormatter/pipsFilter unsupported; list the build-time errors without RawJs/wire rationale; drop ADR footer. |

Gotchas that must survive: npm install nouislider@15.8.1; no second stylesheet needed, rules ship in oriel.css. Slider is required by default and a slider with no default seeds its minimum; required(false) to change. Range defaults 0 to 100; derived rules keep values within it. Value rounded to step's decimals before posting; decimalPlaces() derives decimal:0,n rule and refuses over-precise values. rangePadding() moves min/max rules. A list default makes a multi-handle slider whose shape cannot be changed by the posted body; save to an array-cast column. minDifference/maxDifference are client-side only; validate in FormRequest. Behavior::Unconstrained cannot combine with min/max difference. Non-linear per-section steps are not server-validated. live() slider sends one request per change, onBlur behaves the same. pipsFormatter() and pipsFilter() throw; tooltips() takes booleans only. Invalid combinations (no room, step <= 0, wrong list lengths, Fixed without two handles, etc.) throw at build with the field named. Horizontal tracks follow page dir; vertical is 10rem tall.

### `05-forms/32-fused-group.md`

FusedGroup: draws several fields as one bordered control with one label and one error.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep what it does and example; drop 'It is Filament's FusedGroup'. |
| Which fields fit | rewrite | Keep supported-member list and a one-line 'others throw'; drop Filament comparison. |
| Every member needs a label | rewrite | Keep the required-label rule and hidden accessible name; drop 'Filament leaves placeholder' comparison. |
| One row per member, or a grid | keep | columns() and columnSpan() with example; drop the 'rules drawn for any arrangement' sentence. |
| Errors | keep | Single-error behaviour. |
| What a member keeps and loses | keep | Clear list of kept vs group-owned chrome. |
| Label chrome | rewrite | Keep label/helperText/extra positions summary; drop 'as in Filament'. |
| What it does not offer | rewrite | Retitle: disabled() and relationship() behaviour are features, not refusals. |

Gotchas that must survive: Members stay ordinary fields posting their own keys. Only single-bordered-box fields fit: text input, select, date, date-time, time, color picker; others throw InvalidArgumentException. Every member must have label() (kept as hidden accessible name) or it throws. Default is one row per member; columns() puts them side by side from a breakpoint, columnSpan() sets width. Group shows one error: first failing member's first message. Members lose visible label, hint, helper text, error, extra content positions and extraFieldWrapperAttributes; put chrome on the group. Group is required when any member is. helperText() is belowContent() with one text; last call wins. inlineLabel() on a container reaches the group label only. disabled() on the group wins over a member's disabled(false). relationship() works as on a fieldset.

### `06-actions.md`

Action builder: url/action/method/color/confirmation/modal form, grouping, outline/badge/key bindings, replicate, arguments, visibility, lifecycle and notification porting.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | What an action is plus first example. |
| Navigating to a URL | keep | Core usage. |
| Opening a URL in a new tab | keep | Option with example. |
| Running a server operation | keep | Core; keep url/action exclusivity throw. |
| Prefer path URLs for same-app endpoints | rewrite | Keep path-vs-absolute tip as a short note under Running a server operation. |
| Preserving table state | rewrite | Keep 'redirect back() to keep query string'; drop StartSession::storeCurrentUrl internals. |
| Setting the request method | keep | Signature and example. |
| Coloring the button | keep | Option list and example. |
| Disabling the button | keep | Short option. |
| Requiring confirmation | rewrite | Keep requiresConfirmation; replace modalContent/footer sentence with a link to the Modals page. |
| Customizing the confirmation dialog | keep | Four methods with example. |
| Collecting input in a modal | keep | Form modal, prefill, keepOpen, no url(); point to Modals and effects page. |
| Placing actions side by side in a schema | rewrite | Keep Flex example and align('end'); drop 'same composition resource view page uses'. |
| Grouping actions | keep | ActionGroup::make intro. |
| Labelling the trigger | keep | label() option. |
| Explaining the trigger | keep | tooltip() option. |
| Placing and sizing the menu | rewrite | Keep dropdownPlacement/AutoPlacement/Offset/Width/MaxHeight; drop 'as Filament writes it'. |
| Drawing the actions as a button group | keep | buttonGroup() option, rebuilt as v5's inline segmented row (ADR-0148). |
| Nesting a group as a submenu | rewrite | Keep example, label requirement, keyboard nav; drop parity marker. |
| Flattening a group into its parent menu | rewrite | Keep dropdown(false) rules and example; drop 'Changed in ADR-0050' callout and v5 comparison. |
| Drawing the button as an outline | keep | outlined() option. |
| Putting a count on the button | keep | badge/badgeColor and the build-time refusal. |
| Giving an action a keyboard shortcut | rewrite | Keep syntax, bare-key rule, chord limit, modal scoping, group items, row-action refusal; drop 'Filament shares the defect' and 'as Filament does' talk. |
| Copying a record | keep | ReplicateAction usage; drop 'same way deleting and restoring are' aside. |
| Deferring the label, URL, or operation with a closure | rewrite | Keep closure support on label/url/action and the recordActions {key} placeholder pointer; cut the long when-not-to-use digression. |
| Passing arguments to an action | rewrite | Keep API (arguments/mergeArguments/argumentsFromRequest) and the handler snippet and sealing gotchas; drop 'Unlike Filament' and the closure-measurement internals. |
| Hiding an action conditionally | keep | visible/hidden example. |
| Running code before and after the operation | rewrite | Keep the 'your controller is the action, put logic in it' handler example and FormRequest hooks; drop the Filament six-hooks comparison and halt() asymmetry. |
| Telling the reader the operation succeeded or failed | rewrite | Keep Notification-in-handler example; drop the Filament automatic-notification and bulk-count comparison; keep the bulk-count advice in one line pointing to bulk actions. |

Gotchas that must survive: url() and action() on one action throws InvalidArgumentException at build time. Prefer path URLs (route(..., absolute:false)) for same-app endpoints; absolute only for external links. Redirect with back() (not route redirect) to keep table search/filter/sort/page; relies on Referer. method() accepts post/put/patch/delete, default post. A form modal forbids url(); an action opens a confirmation OR a form, not both; prefill() and keepOpen() only on form modals. Bare action in Stack stretches full width; use Flex to put actions side by side. Nested ActionGroup is a submenu and needs a label(); empty group rejected; dropdown(false) flattens (no label, only valid when nested); dropdown geometry on a flattened group is refused. If all actions in a group are hidden the group leaves the wire. badgeColor without badge is refused at build time. keyBindings: mod = Cmd/Ctrl, single chords only (sequences refused), bare-key shortcuts ignored while typing, browser default suppressed; while a modal is open only its actions answer shortcuts. Table row actions take no key bindings (refused at build); put them on header/toolbar action. arguments are sealed to the action's url+method; handler reads argumentsFromRequest(); the seal is not authorization, missing seal reads [], GET carries no arguments, keep action() url independent of arguments, values must be plain JSON. visible()/hidden() resolve once at serialization; inside recordActions they evaluate once for the table, not per row. No automatic success/failure notification: send it yourself in the handler. Authorization and validation live in your route; Oriel adds no server action layer.

### `07-notifications.md`

Flash toasts (title, body, status, duration, icon, actions, id), toaster mounting and placement, delivery requirements, database notifications and reader table pattern, non-visit failure toasts.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | What a notification is and the send() call. |
| Setting the title and body | keep | title/body methods. |
| Choosing a status | keep | Four status methods plus danger-not-error note. |
| Setting the duration | keep | duration()/seconds(). |
| Keeping a toast until it is dismissed | keep | persistent() with the last-call-wins gotcha. |
| Adding an icon | keep | icon/iconColor and registerIcons snippet. |
| Adding actions | keep | Example plus the cannot-open-modal and link-style limits; reword 'refused when you build it' into a plain limitation. |
| An action in a toast is an accelerator, never the only route | rewrite | Keep the rule in two sentences; drop toast library design justification. |
| Reusing an id to update a toast | keep | Progress example and shared-id caution. |
| Raising a notification from an action or a form | keep | Handler example; keep precognitive note. |
| Mounting the toaster | rewrite | Duplicate of installation; keep one sample and cross-link. |
| Where the toasts appear | rewrite | Keep alignment/verticalAlignment values and defaults; drop Filament Notifications::alignment comparison and the Justify/Between paragraph. |
| How delivery works, and what it needs from you | rewrite | Keep session-driver warning, flash stacking and the two-path summary in short form; drop 'one of ours is written' test talk and always-included prop internals. |
| Database notifications | keep | Intro distinguishing flash vs stored. |
| Storing one | keep | sendToDatabase, migration command, Notifiable; cut 'two packages own one schema' line. |
| The stored payload | rewrite | Keep payload table and downloads() example; trim the format-stamp rationale. |
| Reading them: the pattern | keep | Full reader table, scoped query, routes and bulk handler are copy-pasteable and security-critical; tighten commentary. |
| There is no bell, and where yours goes | rewrite | Keep share-the-count snippet and cost note; reduce 'decision not a gap' framing to 'build the bell in your layout'. |
| What is not supported | rewrite | Keep as one-line user-facing limits (no broadcast, no stored actions, no polling) with the alternative; drop subsystem reasoning. |
| When a request that is not a visit fails | rewrite | Keep the 401/419 and 429 toast behaviours; drop the 'speak one failure language' framing. |

Gotchas that must survive: Negative status is danger(), not error(). title() is required; send() is terminal. persistent() and duration() are the same setting, last call wins. Unknown icon name renders no icon; custom icons need registerIcons(). Toast actions: max two; cannot open a modal form (refused at build), use an open-modal effect; render as links, call button() for solid. Firing a toast action dismisses the toast; never make a toast action the only route to an operation (toasts are outside tab order). Shared id replaces the on-screen toast; unrelated features sharing an id overwrite each other; identical resend changes nothing. Precognitive requests raise no notification. Two POSTs without following redirects stack both flashes in one response. Session driver must persist (file/cookie/database/redis); the array driver silently drops notifications in production. Database notifications: no Oriel migration, run php artisan make:notifications-table; recipient needs Notifiable. Stored payload fields and format=oriel, duration forced persistent, id not stored. sendToDatabase() refuses notifications with actions. Reader query MUST come from auth()->user()->notifications() (never DatabaseNotification::query()), filter data->format, call reorder(). No bell, broadcast, or polling shipped: use your own layout, Laravel broadcast, share unread count as an Inertia prop. 401/419 and 429 on non-visit requests raise a reload/wait toast. Rate limiting is the app's job.

### `08-theming.md`

One CSS import, six-color palette, overriding added colors, danger contrast, unknown colors, non-shadcn tokens.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Explains tokens-in-your-app model. |
| The single import | keep | Core snippet; shorten the four-things list. |
| The color palette | keep | Six names and which are added. |
| Overriding a color | keep | CSS example. |
| Tuning the danger contrast | rewrite | Keep the override snippet; drop the 'deliberately ships no fallback' rationale. |
| Handling an unknown color | keep | Real gotcha (typo silently default). |
| Theming an app without shadcn tokens | rewrite | Keep tokens.css import and the not-yet-validated caveat as a one-line note. |

Gotchas that must survive: Import oriel.css after Tailwind; app must define shadcn base tokens and its own dark mode. Palette: primary/gray/danger map to existing tokens; success/warning/info added by Oriel. Override added colors with unlayered :root and .dark tokens, no !important. Oriel ships no --destructive fallback; tune it yourself for contrast (stock red barely passes). Unknown color name is not validated in PHP; falls back to default and misspelling renders default silently. Without shadcn tokens import @orielphp/vue3/tokens.css (not validated against a real non-shadcn app).

### `09-extending.md`

Vendor-namespaced custom types, registering Vue components and fields, Custom/CustomComponent/CustomField in PHP, prop wire rules, unknown-type behaviour, TS exports.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Frames the registry extension model. |
| Namespacing your types | rewrite | Keep required acme: prefix and the throw; drop 'collision impossible rather than unlikely' reasoning, keep Vue core-key override note short. |
| Registering a custom component | keep | createDefaultRegistry, OrielPage registry, props, orielReceivesNode. |
| Registering a custom field | keep | useOrielField example and its four returns. |
| Reaching for the form context directly | rewrite | Keep the escape hatch and fieldDefault/ownsSubtreeState registration; delete the dated 'Until 2026-09-07 this section said...' correction note. |
| Declaring the node type in PHP | rewrite | Just a short intro to the three PHP routes. |
| Writing a one-off node | keep | Custom::make example and JSON output; drop parity marker. |
| Giving a node type its own class | keep | CustomComponent example. |
| Writing a field in PHP | rewrite | Keep Rating example, fieldDefault reading node, rules; drop 'Field is not sealed' discussion down to a one-line use-CustomField. |
| Fields that hold a structured value | keep | Address example with dotted rule keys; keep the no-variable-length-list limit as one line. |
| Knowing what a prop promises | rewrite | Keep verbatim delivery and JSON-safe value list with DateTime example; trim prose. |
| Relying on the two properties the wire gives you | rewrite | Keep prop-is-text, undeclared props dropped, unknown-type dev/prod behaviour; drop 'until this existed' history and the translatability digression. |
| Wire rules your additions must follow | rewrite | Fold into the wire protocol appendix; drop ADR-0002 link. |
| Using the TypeScript types | keep | Exported API list. |

Gotchas that must survive: Custom types must carry a vendor namespace with a colon; Custom::make('text') or nodeType() 'text' throws. Registering a Vue component under a core key is allowed and replaces the core component. Pass the registry to OrielRenderer, or to OrielPage if used; otherwise custom type renders as unregistered. Undeclared props are dropped (typos fail silently); set static orielReceivesNode to get the raw node. useOrielField needs the wire node to carry a name prop; standalone it falls back to the value passed. fieldDefault resolver must read the node (ignoring it overwrites the server default()). Extend CustomField, not Field, for namespace guard. Field rules() compose by field name; FormRequest still wins. Structured-value fields use dotted rules (address.postcode); variable-length list fields are not supported, nest your field in a core Repeater. Props arrive verbatim including null/false/empty; only JSON-safe values allowed (no DateTimeImmutable, format to string first). Props are text, not markup; use TextEntry::html() for sanitized HTML. Unknown type: dev placeholder names the type, production shows a generic notice (not translatable); register a component for the type to customize.

### `10-tables/01-getting-started.md`

Table basics: data source (query/records), scoping, default sort and SortExpression vocabulary, pagination options and modes, row classes, header region and actions, empty state, pushColumns, striping, URL state, deferLoading.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Explains what a table is, shows the canonical Table::make example, and notes state lives in the URL; drop the 'later release' line about table id. |
| Choosing a data source | keep | query() vs records() with examples, the custom-data closure pointer, and the throws-if-both gotcha are all user-facing. |
| Narrowing the query | rewrite | Keep modifyQueryUsing signature, example, stacking, $isResolvingRecord, grouped-where safety and records() refusal as plain behavior; drop 'differs from Filament' framing and the ADR-0120 line. |
| Setting the initial order | keep | defaultSort(column, direction) example plus the rule that only sortable() columns sort from the header but defaultSort may name any column. |
| Ordering more than one column | keep | Map form of defaultSort, tiebreaker semantics, and how a clicked header interacts are real usage detail; trim wording. |
| Ordering by an expression | rewrite | Short intro only; fold into one 'Sort expressions' page section that links the sub-topics. |
| Ordering by whether a value is missing | keep | SortExpression::nullness() example and nullsLast() are how to call it. |
| Placing nulls within a value order | keep | nullsFirst/nullsLast vs nullness distinction is a gotcha users will hit; keep with the due_date example. |
| Falling back to another column | keep | SortExpression::coalesce() example and the 'only first column must be declared' note. |
| Defining what ordering by a column means | keep | sortable(sortUsing:) signature, example, and that defaultSort expressions bypass it. |
| What the vocabulary refuses, and what to do instead | rewrite | Keep one-line limitation (no raw SQL in sort; order the base query with orderByRaw and declare no sort, with example); drop PHPStan/security-by-construction rationale and Filament comparison. |
| How an expression composes with a reader's sort | rewrite | Keep the four composition bullets as a short list; drop 'one mechanism' commentary. |
| What a base query's own order means | keep | Rule that a resolved sort replaces base order and no sort leaves it alone, with the latest() example, is a real gotcha. |
| The primary key behind every order | rewrite | Keep: key is auto-appended for stable paging, defaultKeySort(false) for keyless models and its risk; drop the long total-order essay. |
| Choosing the page sizes | rewrite | Keep defaults (10; 5,10,25,50), defaultPaginationPageOption/paginationPageOptions, example, start-size rule, and that an unoffered default throws; drop Filament comparison and localization aside. |
| Offering every row on one page | keep | 'all' option, the unbounded-table warning, per_page=all fallback and pager disappearing are user gotchas; drop the 'no ceiling because' reasoning. |
| Switching pagination off entirely | rewrite | Keep paginated(false), closure support, difference from 'all', and the paginated([..]) array quirk; drop Filament-shape talk. |
| Classing a row by what is in it | keep | recordClasses() four forms, example, composition with striping, and the Tailwind safelist gotcha. |
| Jumping to the first or last page | rewrite | Keep extremePaginationLinks() and that it hides when one page; drop Filament accessibility comparison. |
| Paging without a count | rewrite | Keep PaginationMode Simple/Cursor/Default, example, cursor-in-URL, editable-token fallback, plain-columns-only cursor limit, extreme links unsupported, bulk actions still count; drop saved-views ADR bullet. |
| Naming the table | keep | heading/description/headerActions example, closure support, region renders with no rows and in columns layout. |
| Which action slot to use | rewrite | Keep headerActions vs toolbarActions rule, bulk action in headerActions throws, accessSelectedRecords() alternative; drop the ADR-0044 Filament divergence line. |
| Where the actions sit | keep | headerActionsPosition / HeaderActionsPosition::Bottom example; drop 'mirror Filament' sentence. |
| Writing the empty state | keep | emptyStateHeading/Description/Icon/Actions with examples, plus the note that the filtered-empty state is not customizable. |
| Adding columns to a set someone else declared | rewrite | Keep pushColumns with Table::configureUsing, ordering vs columns(), duplicate-key throws; drop the Filament comparison. |
| Striping the rows | keep | striped() example, closure form, group restart, and striped plus layout columns throws. |
| How the table state travels | rewrite | Keep sort/page/per_page URL params, minus-prefix descending, and that unlisted sorts are ignored; drop spatie-conventions aside or move to protocol appendix. |
| Acting on rows | rewrite | Becomes a two-line pointer to Actions pages (row actions, toolbar and bulk actions). |
| Deferring the loading of records | rewrite | Keep deferLoading() with closure form, what ships first vs withheld, skeleton loading, refused on records(); drop the Design rationale ADR line and Related pages ADR links. |

Gotchas that must survive: Setting both query() and records() throws InvalidArgumentException at build time. modifyQueryUsing() on a records() table throws; modifyQueryUsing must return the builder it was given or nothing. Only sortable() columns can be sorted from the header or URL; unlisted sort params are silently ignored. A resolved sort (defaultSort or header) replaces the base query's ordering; no sort leaves it untouched. Raw/custom SQL ordering is not supported through the table; order the base query and declare no sort. The model primary key is appended to every order; use defaultKeySort(false) only for keyless models and accept unstable paging. defaultPaginationPageOption not in paginationPageOptions throws at build time. Offering 'all' on a table that can grow without bound can hang the browser; per_page=all on a table that did not offer it falls back to default. paginated(false)->paginated([25, 50]) re-enables pagination because the array form forwards to paginationPageOptions(). Cursor mode only orders by plain columns on the table (relation/JSON-path sort, default sort or group throws) and extremePaginationLinks() is refused beside simple or cursor. A table with bulk actions still runs the count in simple/cursor mode. A bulk action in headerActions() throws; use toolbarActions() or a plain action with accessSelectedRecords(). recordClasses() class names must exist in your stylesheet; add to Tailwind safelist or keep them where the content scan reaches. pushColumns() is discarded by a later columns() call, and a duplicate key throws. striped() together with layout columns throws. deferLoading() on a records() table throws.

### `10-tables/02-columns.md`

Table columns: labels, dot-path/JSON/relation keys, sortable, formatting, text decoration, html(), Icon/Image/Color columns, editable columns (toggle, checkbox, select, text input) with endpoints, validation, hooks and select options, relationship aggregates, visibility, column groups, sizing, alignment, disabled click, cell links/actions, icon names.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Intro is stale (says three column types; the page covers many) and 'following Filament' framing; keep what make('key') reads from (attribute vs array key). |
| Setting a header label | rewrite | Keep label() example and that the default is sentence case derived from the key; drop 'exact Filament v5 transform'. |
| Reading a value from a path | rewrite | Keep dot-path over JSON casts and eager-loaded relations, null when missing, and 'label path columns yourself'; drop Filament attribution and the sort/search material that duplicates the next sections. |
| Making a column sortable | keep | sortable() as header affordance and whitelist, with example. |
| Sorting or searching a JSON path | rewrite | Keep jsonPath() for class casts (AsArrayObject, AsCollection), relation paths sort/search with chains, to-many sort and MorphTo sort refused, and no summarizers on path columns; trim the refusal prose to one-line limitations and fold the relation material in from the path section. |
| Formatting the value | rewrite | Keep date/dateTime/numeric/formatStateUsing with closure args (state, record, column), last formatter wins, sort uses the raw value; drop 'wire carries' internals. |
| Decorating a text column | rewrite | Keep badge, color names, alignment (and Alignment enum), limit, wrap, tooltip with examples; drop wire-mapping talk (which enum members the renderer applies, static vs per-record riding the wire). |
| Displaying rich content | rewrite | Keep html() for rich editor content, server sanitization, mergeTags/textColors/getFileAttachmentUrlUsing pointers, and that html() cannot combine with limit/words/badge; drop 'html key vs value key' wire detail. |
| Icon columns | keep | IconColumn boolean default, trueIcon/falseIcon/trueColor/falseColor, closure icon()/color(), accessible Yes/No label; move the 'Icon names and the Heroicon divergence' lucide-names fact here. |
| Sizing an icon | rewrite | Keep size() with six steps and IconSize enum; reduce the refusal to 'sizes outside the six are not accepted'; drop the Filament comparison and compile-time rationale. |
| Image columns | rewrite | Keep circular(), size() as pixel int or CSS length, default sizes, alt() defaulting to label, and that tokens sm/md/lg are no longer accepted (use 24/36/48) as one-line migration; drop the 'Changed 2026-09-16' history and Filament comparison. |
| Colour columns | rewrite | Keep ColorColumn example, alt() accessible name, ring, copyable()/copyMessage(), secure-context clipboard caveat, copyable+url() throws; drop the 'differs from Filament' framing. |
| Editable columns | rewrite | Keep the four types, read-only until updateStateUsing(url, method), the combined example, 12rem input floor; drop 'deliberate' security editorializing. |
| Choosing between a toggle and a checkbox | keep | Setting vs selection semantics, name() hidden input only inside a form, updateStateUsing url with {key}; trim the Livewire comparison. |
| The dispatch contract | rewrite | Users need the 200/422 JSON response shapes, that only the cell is returned, inline notifications, and that other columns do not refresh until navigation; move shapes to the wire protocol appendix. |
| The endpoint is an ordinary web route | rewrite | Keep: route in web group, XSRF handled by Inertia client, no csrf meta tag needed, never add to CSRF $except (fix the credential), 419/401 session-expired and 429 outcomes; drop origin-check and http.getClient internals except one line that a reconfigured Inertia client affects it. |
| Commit and revert | rewrite | Keep toggle/select commit immediately, text input on blur/Enter, Escape reverts, optimistic update with revert plus toast on failure; drop the Filament comparison. |
| The security doctrine | rewrite | Keep the validateEdit()/completeEdit() handler example, record required, ordered refusals, authorization stays yours; rename to 'Handling the write' and drop doctrine/'wire is never authority' rhetoric. |
| Validation rules | rewrite | Keep rules()/validationMessages()/validationAttribute() enforced server-side with errors keyed by column; drop the FormRequest-rule asymmetry essay. |
| Running code around the write | rewrite | Keep beforeStateUpdated/afterStateUpdated closures ($state, $record, $column), replace/null semantics, example, hook without endpoint throws; drop the one-handler-match rationale and Filament action-hook comparison. H4s below fold in here. |
| Options that belong to one row | keep | Table-wide array vs per-row closure, closure receives record not value, empty per-row list allowed but empty table-wide throws. |
| Fetching a row's options instead of embedding them | keep | optionsUrl(), getOptionLabelUsing(), the one-line editOptions() route, fetch once per open, and the three refused shapes as user-facing limitations. |
| Letting a reader search a cell's options | rewrite | Keep searchableOptions() (not searchable()), search runs server via optionsUrl or client otherwise, optionsSearchDebounce() default 1000ms and throws without searchable; drop 'v5's own' attributions and empty-state sentence detail. |
| Creating an option from a cell | keep | createOptionForm/createOptionUrl/createOptionModalHeading example and that the new value is committed through the row whitelist so an out-of-whitelist create rolls back. |
| Disabling options | keep | disableOptionWhen() with $value/$label/$record, disabled option cannot be written, merge: true. |
| Remembering a per-row list | keep | rememberOptions() example and the staleness caveat when the closure reads the record. |
| The control and its dropdown | rewrite | Keep native(), position(), wrapOptionLabels(false), optionsLimit() and the native-select conflicts; drop 'Filament defaults it on' comparison. |
| Messages | rewrite | Keep the four message setters with example and which setup each needs; drop Htmlable and optionsSearchPrompt not-offered commentary (or a one-line limitation). |
| Options from a relationship | rewrite | Keep optionsRelationship() with scope closure, BelongsTo-only and query() source requirements, searchable route and editOptions(null) example, preloadOptions/optionsLimit/forceOptionsSearchCaseInsensitive, eager-load advice, refused combinations as limitations; drop the 'Not offered, each for a reason' paragraph. |
| Counting and aggregating a relationship | keep | counts/exists/avg/max/min/sum, key naming rule (missions_count etc.), scoped array form, sortable/summarize, searchable unsupported, hidden vs column-manager cost. |
| Hiding a column yourself | keep | hidden()/visible() with closure example and how it differs from toggleable(). |
| Grouping columns under a heading | rewrite | Keep ColumnGroup example, heading options, hiding behavior, reorderableColumns rules, and the cannot-combine-with-layout-columns limit; move the columnGroups wire prop to the appendix and drop the dense fixed()/reorder paragraph to a short note. |
| Sizing a column and its header | keep | width(), wrapHeader(), headerTooltip() examples. |
| Aligning a cell on the vertical axis | keep | verticalAlignment() and the shorthands with default center. |
| Making a cell unclickable | keep | disabledClick() removes cell url/action and recordUrl link; link moves to the next column. |
| Per-cell links and actions | keep | url() (string or closure, new tab) and action(Action) with examples; one or the other, both throws. |
| Anchor precedence | rewrite | Keep the rule that a cell url() wins and the row link moves to the next eligible column; drop the Filament nested-anchor comparison. |
| Icon names and the Heroicon divergence | rewrite | Keep one line: icon names are Lucide names (not Heroicons), unknown names render nothing with a dev warning; drop the divergence essay. |
| Notes | drop | Only ADR links and a related-pages list; the column manager pointer becomes an ordinary cross-link. |

Gotchas that must survive: Label path columns yourself: data.title headers as 'Data' otherwise. A path over a relation needs the relation eager loaded for display; a to-many relation path cannot be sorted (it can be searched) and MorphTo cannot be sorted. jsonPath() is needed for class casts (AsArrayObject, AsCollection, custom casts); a relation path refuses it and a key with no path refuses it. A path column cannot carry a summarizer. Formatters share one slot: the last of date/dateTime/numeric/formatStateUsing wins; sort uses the underlying value. html() cannot be combined with limit(), words() or badge(). ImageColumn size() takes pixels or a CSS length, not sm/md/lg (use 24/36/48); IconColumn size() outside the six steps is refused. A copyable() ColorColumn needs a secure context (https) and cannot also have url(). Editable columns are read-only until updateStateUsing(url, method) is given. Editable column handler must call Table::validateEdit() before writing and completeEdit() after the save; record argument is required for per-row select options. Never add the cell-edit route to CSRF $except; a 419 means a missing or stale token or session cookie. After an inline edit only that cell refreshes; other columns and updated_at stay stale until the next navigation. A throwing afterStateUpdated hook leaves the row saved but the cell rolling back; beforeStateUpdated throwing ValidationException refuses the write. beforeStateUpdated/afterStateUpdated without updateStateUsing() throws at serialization. optionsUrl() requires options() behind it, a per-row closure (not a table-wide array), and {key} in the url. searchableOptions() is distinct from searchable(); optionsSearchDebounce() without searchableOptions() throws. native() select cannot combine with optionsUrl(), position() or wrapOptionLabels(false); searchableOptions() wins over native(). optionsRelationship() needs a BelongsTo whose foreign key is the column and a query() source; a searchable relationship column needs optionsUrl() or preloadOptions(). Aggregate column key must match Laravel's generated name (missions_count, missions_exists, missions_avg_hours) or it throws at build. searchable() does not work on an aggregate column. A column hidden via the reader's column manager still computes its aggregate; hidden() costs nothing. A column can have url() or action(), not both; a cell url() wins and the row link moves to the next column. Icon names are Lucide names, not Heroicons.

### `10-tables/03-searching-and-filtering.md`

Table global and per-column search (targets, debounce, term splitting, LIKE escaping, scoping), SelectFilter/TernaryFilter/Filter/schema filters, filter layouts, relationship and async option filters, defaults, apply/reset, chips and indicators, trigger renaming, deselect on filter.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Describes the search box, URL shareability and marking columns searchable; light re-tone. |
| Making a column searchable | keep | searchable() shows the box and is the whitelist, with two examples. |
| Giving a column its own search box | rewrite | Keep isIndividual and isGlobal: false, AND-narrowing behavior, independent gates, ?column_search[email]= URL form; drop Filament comparisons and head-vs-body row rationale. |
| Hidden columns are still searched | rewrite | Keep as a one-paragraph gotcha: hidden columns are still searched, so a result may have no visible reason, and clear a per-column term before hiding; drop the divergence justification. |
| How the search reaches the query | rewrite | Keep partial case-insensitive matching, any-column OR, ?search= param, debounce, back to page one, distinct no-results state; trim. |
| The search stays inside your query (a scoping guarantee) | rewrite | Keep as a short 'Search respects your query scope' with the example; drop the tested-from-both-directions claim, and keep the one gotcha that a custom Filter::query() closure must group its own OR (with example) while dropping the 'deliberately does not wrap' rationale. |
| Changing the search box's words and timing | keep | searchPlaceholder, searchDebounce (default 400ms), searchOnBlur, applies to per-column inputs. |
| Searching more than the columns | rewrite | Keep searchable([...]) aliases, query: closure, Table::searchable() extra targets with dotted relation paths (to-many allowed), searchUsing() replaces everything; drop the Filament comparison paragraph but keep 'quoted phrases are not supported'. |
| Searching for a percent sign | rewrite | One line: % and _ are matched literally everywhere search is used; drop Filament comparison and the release-defect history. |
| Searching more than one word | rewrite | Keep word-splitting (every word must match), splitSearchTerms(false), over 50 words returns 413; drop the 'used to match whole string' change history and Filament quote note. |
| Adding a select filter | keep | SelectFilter::make with options(), filters() registration, filter button with active count, label(). |
| Filtering a different column | keep | attribute() example. |
| How a filter reaches the query | rewrite | Keep the URL form (?filter[role][value]=admin, isActive/value/values field names) and that undeclared keys and out-of-vocabulary values are ignored, reset clears filters and search; drop the 'breaking change' history and serializer talk. |
| Filtering with several values at once | rewrite | Keep multiple(), array URL form, one combined chip, invalid values dropped; drop the comma-join history and the contradictory comma refusal sentence. |
| True, false, or either | keep | TernaryFilter with nullable(), trueLabel/falseLabel/placeholder, URL values, queries() with true/false/blank. |
| Filtering with your own query | rewrite | Keep Filter::make()->query()->toggle(), $query/$data/$state args, runs only when active; drop the 'closure never travels' internals but keep that select-all-matching bulk actions respect it. |
| A filter that carries a form | keep | schema() with layout components, $data keyed by field name, URL form, and the 'closure runs on every request, guard it' gotcha; schema() only on Filter and no default() beside it. |
| Compound fields in a filter form | rewrite | Keep KeyValue example and that Repeater/Builder/KeyValue arrive in their own shape; keep the nested compound field limit as one line; drop the 'drops the filter' internals. |
| Where the filters render | rewrite | Keep filtersLayout() with FiltersLayout placements (Dropdown, Modal, AboveContent, AboveContentCollapsible, BelowContent, BeforeContent, AfterContent and collapsibles), filtersFormColumns, filtersFormWidth refusal for inline layouts, reset position, deferred-apply note; drop dates and 'Filament does X' comparisons. |
| Filtering by a relationship | keep | relationship(name, titleAttribute, closure) example, needs query() source, combines with multiple(). |
| Searching a filter's options | keep | searchable() on SelectFilter gives a combobox; declared options filter in browser. |
| Preloading a searchable relationship filter's options | rewrite | Keep lazy vs preload() with example, optionsUrl() off a resource, optionsLimit, async contract (GET with search param, JSON {value,label}), stale-value empty result, refused shapes; drop the 'This changed in ADR-0061' paragraph and ADR-flavored rationale. |
| Starting with a filter applied | keep | default() example, chip shown and clearable, ?filter[role]= clear form, undeclared default dropped. |
| Applying filters | keep | Apply button buffers by default, chips apply immediately, deferFilters(false) for live apply. |
| Renaming the buttons | rewrite | Keep filtersApplyAction/filtersResetAction/filtersRemoveAllAction closures taking $default and returning text, and that reset clears filters only not search; drop the Filament comparison. |
| Seeing and removing active filters | rewrite | Keep chip behavior per filter type, remove and clear all, search is not a chip, hiddenFilterIndicators() and active count; cut the layout-future sentence and compress. |
| Writing your own chips | rewrite | Keep indicator(), indicateUsing() with keyed chips, Indicator::make()->color(), removable(false), removeField must exist; drop the removeLivewireClickHandler not-ported sentence and Filament comparison. |
| Renaming the filter button | keep | filtersTriggerAction with FiltersTrigger label/icon example, label is accessible name; closure must return the trigger. |
| Keeping a selection when the query changes | rewrite | Keep default of clearing selection on search/filter, deselectAllRecordsWhenFiltered(false), throws without a selection; drop the 'alternative quietly lies' rationale; move to bulk actions page. |

Gotchas that must survive: Only columns marked searchable() are searched, including via hand-edited URLs; the box appears once one column is searchable. Hidden (column manager) columns are still searched, so a row can match with no visible reason; clear a per-column term before hiding its column. A custom Filter::query() closure gets the real builder: group your own OR conditions or they widen the table's query scope. Schema filter closures run on every request even with empty fields; early-return when there is no input. schema() works only on Filter, and default() cannot be combined with schema(). Multi-word search splits on whitespace and every word must match (splitSearchTerms(false) restores whole-string); over 50 words returns 413; quoted phrases are not supported. Searching a to-many relation path works even though sorting refuses it; searchUsing() replaces columns and extra targets entirely. Filter URLs are field keyed (?filter[role][value]=admin; values for multiple; isActive for base filter); the old scalar form is no longer read. Filter values outside the declared options are ignored; unknown filter keys are ignored. A searchable relationship filter no longer preloads: call preload() for the old behavior, or give it optionsUrl() off a resource. A lazy searchable relationship filter shows an empty table (not unfiltered) when a stale value is in the URL. preload() without relationship() and preload(false) without searchable() throw. filtersFormWidth() is refused for AboveContent, AboveContentCollapsible and BelowContent; filtersResetActionPosition is refused on the Modal layout. Filters buffer behind Apply by default; use deferFilters(false) for live. filtersResetAction clears filters only, not the running search. Selection is cleared on search/filter change by default; deselectAllRecordsWhenFiltered(false) needs selectable() or a bulk action or it throws. A relationship filter needs a query() data source. The filter trigger closure must return the FiltersTrigger it was given.

### `10-tables/04-row-actions.md`

Row actions: recordActions(), {key} placeholder, confirmation, preserving table state, bulk styling hook, position/alignment, grouping into kebab menu, whole-row links via recordUrl().

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep 'one action defined once, drawn per row, ordinary Action'; trim to two sentences. |
| Adding row actions | rewrite | Keep recordActions() example; drop 'following Filament's name'. |
| Pointing an action at a row | keep | {key} is URL-encoded, works in url()/action()/prefill(); any other placeholder throws at build time. |
| Navigating and acting | rewrite | Mostly duplicates the previous section; fold the modalHeading/modalSubmitActionLabel example into the confirmation example and drop the rest. |
| Preserving table state | keep | Real gotcha: redirect with back(), not to_route(), or filters/page are lost; keep one-line pointer to Actions page. |
| Giving every row action the same treatment | rewrite | Keep modifyUngroupedRecordActionsUsing(), configureUsing() composition, pushRecordActions(); drop 'Filament's own scope' talk. |
| Moving the actions off the trailing edge | rewrite | Keep the four RecordActionsPosition values and which tables allow which; refusal text becomes a one-line limitation (cell positions not valid on layout-column tables and vice versa); drop prose-heavy mobile reading-order essay to one tip. |
| Aligning the actions inside their cell | rewrite | Keep recordActionsAlignment() and Alignment values/default-follows-position; drop Filament factoring, playground pixel measurements and AfterCells refusal (one-line 'AfterCells is not supported'). |
| Grouping row actions | keep | ActionGroup example, {key} inside groups, visible()/hidden() per-row closure, nested menus; keep warning that visible() only hides the button so your route must authorize. |
| Making the whole row navigate | rewrite | Keep recordUrl()/openRecordUrlInNewTab() example, first text column becomes the link, row actions/editable cells do not trigger navigation; drop reserved _url wire key, 'as in Filament' and ADR/Related footer. |

Gotchas that must survive: Only {key} is allowed as a placeholder in url()/action()/prefill(); anything else throws at build time. Use back() not to_route() in the action route to keep search/filter/sort/page state. visible()/hidden() on a row action only hides the button; the action's own route must authorize. Cell-based RecordActionsPosition values (BeforeCells, AfterColumns) are for classic tables; AfterContent only for layout-column tables; wrong combo throws at serialization. 'after-cells' value is unsupported. modifyUngroupedRecordActionsUsing skips grouped actions. recordUrl first text column becomes the link; columns with own url()/action() and editable columns are skipped.

### `10-tables/05-bulk-actions.md`

Bulk actions: BulkAction, toolbarActions(), handling the posted selection (explicit vs all mode), select-all, form modals and prefill, selectable(), selectability predicate, page-only and capped selection, deselect/reconcile, authorization and chunking guidance.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep what a bulk action is and what the table grows; drop 'as Filament's is' fill comment. |
| Adding a bulk action | keep | BulkAction::make()->action() example; :count token; url() or {key} throws at build. |
| Registering toolbar actions | rewrite | Keep toolbarActions() example, checkbox column auto-appears, plain actions always visible, bulk group/submenu; drop 'following Filament v5' and 'Depth is not capped here either'. |
| Handling the submission | keep | Body carries records + mode; always validate keys server-side, count from validated keys; keep validator example. |
| How the selection behaves | rewrite | Keep: header checkbox is page-level with indeterminate state, selection survives paging, cleared on search/filter change, kept after action; drop 'matching Filament'. |
| Selecting all matching records | rewrite | Keep Select all N banner, all mode with exclusions, server recomputes count; drop 'mirrors Filament's tracking selection'. |
| The submission contract | keep | Explicit {records, mode} vs all {mode, deselected} plus query string; validate so modes are not mixed. |
| Sharing the table with the route | keep | Table factory used by page and route; needed so filteredQuery() resolves the same set; drop 'no registry' remark. |
| Resolving the set | keep | filteredQuery()/matchingKeys() signatures and chunkById example; ride-along params are whitelisted. |
| Resolving both modes in one call | rewrite | Keep selectedKeys() recommendation and what it gates (search, filters, selectability, existence), deselectAllRecordsWhenFiltered(false) exception; drop gate-standards prose and 'Filament makes the same choice'. |
| Collecting input with a bulk form modal | keep | schema() on BulkAction, :count in modal copy, form merged with selection envelope; fields cannot be named records/mode/deselected. |
| Prefilling the form from the selection | rewrite | Keep prefill() endpoint contract (GET with selection envelope, omit key to leave default, keepOpen resets to prefilled values, long explicit lists may fail); drop 'Filament resolves the same way' and ADR-0026/0050 line. |
| Plain actions and the create modal | rewrite | Keep one-liner that a toolbar Action with schema() opens a create modal; drop Related/Design rationale footer with ADR links. |
| Selecting without a bulk action | keep | selectable() + accessSelectedRecords(); plain action visible but disabled until selection; needs action(), not allowed on BulkAction, selectable(false) with bulk action throws. |
| Deciding which rows may be selected | keep | checkIfRecordIsSelectableUsing(); filteredQuery() throws on such tables so use matchingKeys(); closure takes model or array. |
| Restricting the selection to the current page | rewrite | Keep selectCurrentPageOnly() example and effect; drop 'as Filament's does'. |
| Capping how many records may be selected | rewrite | Keep maxSelectableRecords(), browser disables checkboxes/select-all, server LogicException in selectedKeys()/filteredQuery(), closure form, 10,000-key 413 limit; drop Filament lazyById/limit comparison and 'deliberate difference' remarks. |
| Clearing the selection after an action | rewrite | Keep deselectRecordsAfterCompletion() and clears-on-success-only; drop Filament divergence sentence. |
| Reconciling the selection afterwards | rewrite | Keep reconcileSelection() call after the work, never before; all-mode prunes exclude list; client replaces selection; stale checkbox on other pages caveat. |
| What survives | rewrite | Keep the four survival gates and the filter-gate example; tighten. |
| When not to call it | rewrite | Keep one line (not with deselectRecordsAfterCompletion); drop Filament-does-none-of-this and ADR-0026 reference. |
| Authorizing individual records | rewrite | Keep partition-by-policy snippet as how to authorize per record in your handler; drop ADR-0068 history and entire Filament authorizeIndividualRecords mechanics. |
| Processing a large selection | rewrite | Keep chunkById snippet with whereKeyNot and matchingKeys() tip; drop chunkSelectedRecords/lazyById Filament comparison and ADR-0022. |

Gotchas that must survive: Bulk action posts keys in body; never url() or {key} placeholder (throws). Always validate keys: only keys travel, check exists and authorization in your route. Prefer selectedKeys() over hand-resolving explicit and all modes. filteredQuery() throws on a table declaring checkIfRecordIsSelectableUsing(); use matchingKeys(). Form schema field names records/mode/deselected are rejected. prefill: omitted key leaves field at its default; long explicit selections can exceed server URL limit. reconcileSelection() must be called after the work. Do not call reconcileSelection with deselectRecordsAfterCompletion(). selectable(false) with a bulk action throws; accessSelectedRecords() requires action() and is refused on BulkAction. Changing search/filter clears selection unless deselectAllRecordsWhenFiltered(false). maxSelectableRecords exceeded throws LogicException server-side; more than 10,000 keys returns 413. Selection is kept after an action unless deselectRecordsAfterCompletion(). Per-record authorization is your handler's job.

### `10-tables/06-column-manager.md`

Column manager: toggleable() visibility, reorderableColumns() and fixed(), manager UI/keyboard, column groups, deferred apply, modal layout, reset position and trigger, localStorage persistence, interaction with responsive hiding.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep per-reader hide/reorder remembered across visits and opt-in chrome; drop the Filament-mirroring and ADR-0025 persistence-divergence paragraph. |
| Letting a reader hide a column | keep | toggleable() and isToggledHiddenByDefault / toggledHiddenByDefault(); saved preference wins over default. |
| Letting a reader reorder the columns | keep | reorderableColumns() on table, fixed() pins to start edge; checkbox and actions cells are never reorderable. |
| Pinning a column type by default | rewrite | Keep configureUsing(fn => ->fixed()) snippet and fixed(false) override; drop 'ADR-0013 hook' wording. |
| What the reader sees | rewrite | Keep manager button/checkboxes/reset behaviour and the grip + keyboard controls (space/enter lift, arrows, escape); condense screen-reader announcement detail. |
| Column groups in the manager | rewrite | Keep group entry with nested members, mixed state, group moves as a block, all-fixed group has no grip; condense. |
| Applying the changes together, or as they are made | rewrite | Keep deferColumnManager(false); drop upgrade-history sentence about staging becoming default, reword as 'default is Apply button'. |
| Drawing the manager as a modal | keep | columnManagerLayout(Modal) and columnManagerColumns(); columns() in dropdown layout throws at build. |
| Moving the reset, and renaming the trigger | rewrite | Keep columnManagerResetActionPosition(Footer) and columnManagerTriggerAction() label/icon only; drop 2026-09-23 default-change note and 'Filament does' remark; modal layout resets always in footer. |
| How the preference persists | rewrite | Keep localStorage per table, not in URL or server, reset clears, stale keys dropped, defaults come from the definition; drop sanitizing and SSR guard internals. |
| When the screen takes a column off | keep | hiddenFrom()/visibleFrom() beats the manager choice, not stored, keeps its reorder slot; trailing ADR links and Related footer dropped. |

Gotchas that must survive: Preference lives in the reader's browser localStorage, not URL, session or server. Saved reader preference overrides toggledHiddenByDefault. Manager Apply button is the default; use deferColumnManager(false) for immediate toggles. columnManagerColumns() requires the modal layout or throws at build. Reset position cannot be set on the modal layout (throws). columnManagerTriggerAction() must return the given trigger; only label/icon honored. Layout-column tables refuse toggleable()/reorderableColumns()/fixed(). A column hidden by hiddenFrom()/visibleFrom() stays off even if toggled on.

### `10-tables/07-summaries.md`

Column summaries in a table footer: Sum/Average/Count/Range, custom using(), page vs total rows, how filters narrow them, caveats, formatting, query cost.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep summarize() example with Sum/Average; drop 'named as Filament names them'. |
| What a summary covers | rewrite | Keep 'This page' vs 'Total' rows, page row only when multiple pages, summaries(page: false); drop 'matching Filament exactly'. |
| Filters and search narrow a summary by construction | rewrite | Keep user-facing result (filters/search narrow the footer; records() tables summarize every declared row); drop 'structural property/one builder' implementation prose. |
| What a summary does not reflect | keep | Real gotchas: inline cell edits don't refresh the footer; footer is as fresh as the response; hidden columns hide their summary. |
| Cost | keep | Two extra aggregate queries per render regardless of summarizer count; using() adds one query per row; grouped tables add one. |
| Formatting | rewrite | Keep summarizer-owned formatting with money()/numeric()/prefix()/suffix() and defaults; drop formatStateUsing design justification. |
| Custom summarizers | keep | Summarizer::make()->using(); closure receives Eloquent builder on query() tables and Collection on records() tables. |
| The first column cannot be summarized | rewrite | Keep: summarize() on first declared column throws; renderer merges heading and value if reader drags a summarized column first; drop 'matching Filament'. |

Gotchas that must survive: summarize() on the first declared column throws. Inline cell edit does not update the footer until next navigation. records() tables ignore filters so summaries cover every declared row. Custom using() closure gets a builder (query()) or a Collection (records()). Summarizers on a layout-columns table are refused.

### `10-tables/08-layout-columns.md`

Layout columns (Split, Stack, Grid, Panel) that turn a table into a list of record blocks, grow, nesting, collapsible, sorting, row links, refused combinations, when to use.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | What layout columns are and when they fit (inbox/feed/log, not spreadsheet). |
| Layout mode is a mode, not a container | rewrite | Keep: one layout column switches table into columns-layout mode, no header, no column manager, no summaries, toolbar/search/filters/bulk/pagination kept; drop 'mirrors Filament exactly' and ADR-0034. |
| The four containers | rewrite | Pure heading; fold into per-container pages/sections. |
| Split | keep | Split::make([...])->from(); allowed breakpoints default/sm/md/lg/xl/2xl; omitted = always horizontal. |
| Stack | keep | space() 1-3 and alignment()/alignStart/Center/End. |
| Grid | keep | Grid::make(tracks)->schema([...]) signature differs from siblings. |
| Panel | rewrite | Keep bordered padded box; drop 'one CSS class' rationale. |
| Growing | keep | grow(false) inside Split; no effect outside Split. |
| Nesting | keep | Containers nest to any depth; nested columns still searchable/sortable; keep inbox example. |
| Disclosing part of the row | rewrite | Keep collapsible()/collapsed(); one collapsible container per table (second throws); drop Filament silent-last comparison. |
| Sorting without a header | rewrite | Keep: 'Sort by' + direction control above the list, shown only when a column is sortable(); drop earlier-reading correction and ADR-0034 amendment. |
| Row links descend | rewrite | Keep recordUrl() link goes on first eligible text column (not url()/action()/editable/swatch); drop Filament nested-anchor critique. |
| What is refused, and why | rewrite | Keep as a short 'Limitations' list (no summarizers, toggleable(), fixed(), reorderableColumns(), second collapsible, empty container, duplicate column key); drop the 'why' column and the duplicate-key essay. |
| Choosing this mode | rewrite | Keep guidance on when to use vs headed table and alignEnd Stack stays right-aligned when Split stacks; drop 'Filament behaves identically'. |

Gotchas that must survive: Any layout column puts the whole table in columns-layout mode: no header, column manager or summaries. toggleable(), fixed(), reorderableColumns(), summarize() throw in this mode. Only one collapsible container per table. Grid::make() takes tracks and children go in schema(). Empty containers and duplicate column keys throw. grow(false) only matters inside Split. alignEnd Stack stays right-aligned when Split stacks on small screens.

### `10-tables/09-query-builder.md`

QueryBuilder filter: constraints (Text, Number, Boolean, Date, Select, Relationship), operators, limits, server validation, hand composition with RuleBuilder/RuleTree, icons, picker layout, reader UX, relationships, aggregates, relative dates.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | What a query builder is, AND/OR groups, state in URL. |
| Adding one to a table | keep | QueryBuilder::make()->constraints([...]) example; default name queryBuilder, pass a name for several. |
| The attributes a reader can ask about | keep | Constraint types table, attribute(), nullable(), integer(), SelectConstraint options()/multiple(), operators() ordering. |
| Bounding what a reader can build | keep | maxRules (25) and maxNestingDepth (3) defaults; enforced server-side; maxNestingDepth(1) means no OR groups. |
| What the server trusts, and what it does not | rewrite | Keep: reader never names a column, unrecognised query returns 422 as a whole, values checked against declared options, LIKE wildcards escaped; trim the reasoning essay. |
| Composing one by hand | keep | RuleBuilder field inside Filter with RuleTree->apply() in query() closure. |
| Giving a constraint an icon | keep | icon() opt-in; shipped icon names type/hash/calendar/chevrons-up-down/circle-check. |
| Laying the attribute list out | rewrite | Keep constraintPickerColumns()/constraintPickerWidth() and derived width table; drop Filament placement remark and Builder comparison. |
| What the reader does | keep | Add rule, comparison dropdown with negations, Add rule group (OR), nothing applied until Apply. |
| Unfinished rules | rewrite | Keep: empty-value rules are not applied, marked incomplete with a count above Apply; drop 'same failure the server refuses' reasoning. |
| Applying and clearing | rewrite | Keep Apply, one chip per top-level rule, clearing a chip, URL shareable; drop 2026-09-23 chip prefix change history and Filament shape remark. |
| Asking about a relationship | keep | RelationshipConstraint: multiple()/emptyable()/selectable(), comparison table, to-one behaviour. |
| Narrowing what can be picked | keep | modifyOptionsQueryUsing() scopes options and accepted keys; optionsLimit() default 50 limits list only; searchable() fetches past the cap through the options route, preload() sends the first page; unknown relationship path throws at build. |
| Filtering a column on a related record | keep | relationship() or a dotted attribute() on text, boolean, date and select constraints compares inside whereHas, the inverse inside it; the closure scopes the related records; nested paths allowed. |
| Comparing an aggregate of related rows | keep | NumberConstraint with dotted attribute or relationship(), whose closure scopes the aggregate, aggregate table, one relation deep only, NULL aggregate matches nothing. |
| Relative dates | rewrite | Keep date/preset/offset comparisons, 23 presets, time() adds time presets and units; drop Filament mode-switch comparison. |
| What is not here yet | rewrite | Reduce to a one-line limitation: SelectConstraint options cannot be loaded from a URL; drop design rationale. |

Gotchas that must survive: Constraint name is the column unless attribute() is set. Invalid or unrecognised query returns 422 and applies nothing. nullable() is required to offer is filled/is blank. Default limits are 25 rules and depth 3. Aggregate over a dotted attribute is required and one relation deep only (has-one/has-many/belongs-to-many). Aggregate over no related rows is NULL and matches neither comparison nor its inverse. A related column on a scalar constraint never matches a record with no related record, even inverted. time() needed for hour/minute presets and time offsets. Unfinished rules are not applied. Select options cannot load from a URL. A searchable() picker needs the options route of a resource or a page registered through Page::route(). Relationship path not on the model throws at build. QueryBuilder is refused on closure-fed records() tables.

### `10-tables/10-record-reordering.md`

Record reordering: reorderable()/reorderUsing(), route with validateReorder()/applyReorder(), permuting write semantics, column setup, pointer/keyboard use, toggle label, interaction with sort/filters/pagination, pivot reordering.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Reorder mode persisted to a model column. |
| Declaring it | keep | reorderable(column, direction) and reorderUsing(url, verb); both required or throws; declaring is not authorization, your route is the only gate. |
| The route | keep | validateReorder() then applyReorder() with its returned keys; three refusals; client sends table query string so scope matches the view. |
| What the write actually does | rewrite | Keep permuting existing sequence values (safe under filters/pages), null column fills from max, last write wins; tighten prose. |
| The column | keep | Nullable integer column migration; space values (10, 20, 30). |
| How a reader uses it | keep | Grip drag, up/down buttons, keyboard keys table, nothing saved until drop, escape cancels. |
| Renaming the toggle | rewrite | Keep reorderRecordsTriggerAction() example, return the trigger given, default labels/icons; drop paragraph on why it is not an Action vs Filament. |
| What happens to the rest of the table | keep | Behaviour table (sort hidden, filters stay, pagination stays, selection handle replaces checkbox, row links suspended); mode lives in URL. |
| Reordering a pivot | keep | Relation-manager pivots: same two calls, column must be in withPivot() or the write targets the wrong table. |
| Differences from Filament v5 | drop | Pure parity talk; keep only one line 'reorderable(condition:) and authorizeReorder() are not supported; your route is the gate' (already in Declaring it). |

Gotchas that must survive: reorderable() and reorderUsing() must both be declared or construction throws. Declaring reorderable grants no write access; your route must authorize. Always pass applyReorder() the keys validateReorder() returned. validateReorder() rejects empty list, duplicate keys and keys outside the scoped query (422). Build the table in the route from the same declaration so the query string scopes the whitelist. Sequence column should be nullable integer; leave gaps. Sorting controls hidden while reordering; bulk actions hidden. Pivot sequence column must be listed in withPivot(). Concurrent reorders: last write wins. reorderable(condition:) and authorizeReorder() are not supported.

### `10-tables/11-grouping.md`

Grouping: groups()/Group/defaultGroup(), headings and titles, date() grouping, ordering/relation paths, collapsible, pagination interaction, the selector and its hiding, selecting groups, per-group summaries, groupsOnly(), reorder/layout interactions.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | What grouping is, toolbar control, state in URL. |
| Declaring the groups | rewrite | Keep groups()/defaultGroup()/collapsedGroupsByDefault() example and ungrouped-vs-default behaviour; defaultGroup must name a declared group (throws); drop Filament v5 typo comparison. |
| What a heading says | rewrite | Keep title = label prefix + value, titlePrefixedWithLabel(false), None for null, getTitleFromRecordUsing/getDescriptionFromRecordUsing, getKeyFromRecordUsing; keep one-line 'a new group starts when the key changes, not the title'; drop v5 title-compare critique. |
| Grouping a date column by its day | rewrite | Keep date(format) and ISO-day key; drop 'Filament table-level default format' remark. |
| Ordering | rewrite | Keep reader's sort applies inside groups, dot-path relation groups (to-one only), clicking the group column steers group direction; drop v5 comparisons and orderQueryUsing refusal reasoning (one line: not supported, order your base query). |
| Folding a group away | rewrite | Keep collapsible(), collapsedGroupsByDefault(); folds are browser-only, not in URL, not persisted, cleared on regroup; drop 'what Filament does'. |
| Groups and pages | rewrite | Keep: groups split across pages with '(continued)' heading, 'all' page size tip with unbounded-query warning; drop v5 comparisons. |
| The selector | rewrite | Keep Group by + direction controls, group query parameter dialect (?group=-status), page reset, groupingSettingsHidden()/groupingDirectionSettingHidden(); drop v5 misnamed-hook claim. |
| Selecting a group | rewrite | Keep heading checkbox selects whole group across pages, selectCurrentPageOnly() keeps it on page, maxSelectableRecords interplay, selectGroupsOnly(); keep SQL-keying limitation (getKeyFromRecordUsing or accessor group refused while checkbox spans pages) and key-volume cost note; drop Filament docs-vs-behaviour critique. |
| What grouping does not change | rewrite | One sentence (footer still totals whole filtered set); merge into summaries section. |
| A summary row per group | rewrite | Keep per-group summary row, covers whole group, shows on page where it ends, query cost, using() cost, closure-key groups refused on summarized query() tables; compress collation/timezone caveats into two user-facing limitations. |
| Showing only the groups | rewrite | Keep groupsOnly() report mode (no pager, no sort, no checkboxes, footer kept), needs groups() and a summarized column, reorder and layout-columns interactions as limitations; drop Filament loads-every-record comparison. |

Gotchas that must survive: defaultGroup() must name a declared group or it throws. New group starts when the key changes, not when the title text changes. Groups split across pages; use the 'all' page size only on bounded sets. Group via relation path supports to-one only. getKeyFromRecordUsing or accessor groups are refused on summarized/page-spanning-checkbox query() tables. Case-insensitive collations merge groups differing only by case. date() groups: timezone offset caveat in JSON paths. Folding state is browser-only and is lost on reload. groupsOnly() needs groups() and a summarized column or throws. Grouping unavailable on columns-layout tables (throws); stands aside during reorder mode. Header sort on the group column steers the group direction.

### `10-tables/12-saved-views.md`

Saved views: SavedView list via savedViews(), stored parameters, shared(), default(), column layout, saving/deleting endpoints, authorization, scoping, stale view handling.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep what a view stores and the ownership split (Oriel draws picker and validates, you store); drop 'same split as cell edit/reorder' history. |
| Listing a reader's views | keep | savedViews([SavedView::make(key, label)->parameters()]); key rules (non-empty, no brackets, ampersands, equals). |
| Storing the parameters your application never has to understand | keep | validateSavedView() returns canonical array to store; only sort/group/search/column_search/filter/per_page stored; page number never stored. |
| Marking a view as shared | keep | shared() is descriptive; authorization is separate. |
| Applying one view automatically on arrival | keep | default(); only one default (second throws); any reader state overrides it. |
| Carrying a reader's column layout | keep | columns(order, hidden:); view layout wins and becomes stored layout; screen-hidden columns not recorded; columns([], []) resets vs omitted keeps reader's. |
| Letting a reader save the view they are looking at | rewrite | Keep saveViewUsing(), controller example, validateSavedView() whitelists state and column order, captures resolved state incl. default sort, you validate the name; trim column-group-order refusal prose. |
| Saying who may save and delete | keep | Must declare authorizeSavedViewsUsing() or savedViewsWithoutAuthorization() else serialization throws; closure args; only literal true allows; {key} in delete URL (route() sentinel trick); validateSavedViewDeletion(). |
| Loading only the views a reader should see | keep | Scoping is yours; own views plus shared example. |
| What happens when a view outlives the thing it names | rewrite | Keep: resolvable parts apply, skipped parts reported above table; unknown key says so; URL-loaded filter options can't be reported stale; drop 'same rule as table state' rationale. |
| Filament differences | drop | Pure parity talk about Filament session persistence. |
| Design rationale | drop | ADR links; Related footer replaced by site cross-links. |

Gotchas that must survive: Declare authorizeSavedViewsUsing() or savedViewsWithoutAuthorization() when using save/delete endpoints or serialization throws. Only literal true authorizes; null refuses. View key: non-empty string, no brackets, ampersands or equals signs. Only sort, group, search, column_search, filter, per_page are stored; page number never. Only one default() view; a reader with any table state skips it. Delete URL uses {key} placeholder; with route() swap a sentinel. validate the view name yourself. columns([], []) resets customisation; omitting columns() leaves reader's layout. Scope which views load; Oriel serves whatever list you pass. URL-loaded filter options cannot be checked for staleness.

### `10-tables/13-soft-deletes.md`

Soft deletes: TrashedFilter, Restore/ForceDelete/Delete row actions, per-record visibility (visibleForRecord), opening deleted records, restore/force endpoints, bulk twins, BulkProcessingReport.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | What is provided; model must use SoftDeletes, no columns added. |
| The trashed filter | keep | TrashedFilter::make(), three states, default is live-only, ternary setters available, throws if model lacks SoftDeletes; drop 'matching Filament'. |
| Row actions | rewrite | Keep Restore/ForceDelete/Delete actions, one shown per row, per-row visibility; drop wire-serialization explanation. |
| Your own per-record action | rewrite | Keep visibleForRecord()/hiddenForRecord(), key() required, unique keys within a table (including inside groups), groups hide when empty; compress the long list of surfaces that refuse these into a one-line limitation (row actions only; elsewhere use visible()/hidden() with $record). |
| Opening a deleted record | rewrite | Keep recordRouteBindingWithoutScopes() override and that it is opt-in; deleted records 404 by default; drop 'matching Filament make:resource' rationale. |
| The endpoints | keep | Restore and force-delete routes/names table; throw on non-soft-delete models. |
| Bulk twins | rewrite | Keep RestoreBulkAction/ForceDeleteBulkAction/DeleteBulkAction, no per-record predicate (use visible() reading request), table state rides endpoint automatically (do NOT append query string), your own endpoint parameters win; drop Filament comparison and the 2026-09-16 correction history (keep one-line 'do not append the query string yourself'). |
| Reporting what a bulk operation actually did | rewrite | Keep BulkProcessingReport::for()/reportFailure()/notify(), status() enum, per-record failure guard is yours; drop Filament count remark and ADR-0080 footer. |

Gotchas that must survive: TrashedFilter throws if model lacks SoftDeletes. Declaring TrashedFilter scopes the list to live rows by default. Per-record actions need key(); keys must be unique within the table including grouped actions. visibleForRecord()/hiddenForRecord() only work on row actions. Deleted records 404 unless recordRouteBindingWithoutScopes() returns SoftDeletingScope. Do not append the table query string to bulk endpoints; the client already does and double '?' breaks the filter. Bulk soft-delete actions have no per-record predicate; use visible(). restore() on a never-deleted record returns true; guard it yourself. Restore/force routes throw on non-soft-delete models.

### `10-tables/14-custom-data.md`

records() with a closure for non-Eloquent data: arguments ($search, $filters, $sortColumn, $page, ...), paginator return types incl. cursor, row keys, selection, deferLoading, and what a closure table refuses.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep: records(closure) for APIs/indexes/custom reports, table validates state and hands it to your closure; drop 'ports as it is' Filament claim to one line. |
| Returning rows | keep | Closure returns array/Collection (no pager) or models; example with sort. |
| The arguments your closure receives | rewrite | Keep argument table (search, columnSearches, filters, sortColumn/Direction, sort, page, recordsPerPage) and validated-first guarantee; keep defaultSort carried and filters-only-applied shape as plain facts; drop 'differs from Filament' framing and untrusted optionsUrl warning stays as gotcha. |
| Paging | keep | LengthAwarePaginator, Paginator, CursorPaginator with paginationMode(Cursor); out-of-range behaviour; mismatched pager refused; queryStringIdentifier() for two tables; no pageName. |
| Row keys | rewrite | Keep _key rule, fallback to returned key (forPage keeps keys stable), duplicate keys collapse; drop Filament __key naming comparison. |
| Selecting records | keep | selectCurrentPageOnly() required for selectable closure table; selectedKeys() resolves the current page only; resolveSelectedRecordsUsing() for cross-page; matchingKeys() throws, filteredQuery() null. |
| Fetching after the page arrives | keep | deferLoading() works on closure tables, not on records() arrays. |
| What a closure table refuses | rewrite | Keep the list as a 'Not supported with a closure' list (groups, summarize, reorderable, builder-only searchUsing/sortUsing/counts/jsonPath, Filter query(), TernaryFilter queries(), QueryBuilder, multi-column defaultSort, orderedKeys/recordNeighbours); drop 'Filament lets most go quiet'. |

Gotchas that must survive: A selectable closure table must call selectCurrentPageOnly() or it throws at build. selectedKeys() resolves only the current page unless resolveSelectedRecordsUsing() is set. CursorPaginator requires paginationMode(PaginationMode::Cursor); $page is then the cursor string. $recordsPerPage may be 'all' (type int/string) and null when paginated(false). optionsUrl() select filter values arrive unvalidated; treat as untrusted. groups(), summarize(), reorderable(), QueryBuilder and builder-only declarations throw on closure tables. filteredQuery() returns null and matchingKeys() throws on closure tables. defaultSort() is passed as sort args when reader hasn't sorted. Duplicate _key rows collapse to the last. Two tables on a page need distinct queryStringIdentifier().

### `10-tables/15-responsive-tables.md`

Responsive tables: hiddenFrom()/visibleFrom() column breakpoints, stackedOnMobile() label/value rows, contentGrid() card grids for layout-column tables.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Names the three responsive tools. |
| Hiding a column at a breakpoint | rewrite | Keep hiddenFrom()/visibleFrom(), breakpoint list with pixel widths, closures/null accepted, invalid breakpoint throws; drop 'where Filament would accept it' phrasing. |
| What the screen does not change | keep | Hidden-by-screen columns stay sortable/searchable/summarized/exported unlike hidden(); active column search input reappears; row link moves to next visible column; column manager choice loses to screen; layout columns accept both methods; keep as a short gotcha list. |
| Stacking rows on a phone | rewrite | Keep stackedOnMobile() behaviour below sm, header controls move above rows, combines with hiddenFrom/visibleFrom, summary and group rows stack; layout-column tables refuse it (one-line limitation); drop 'where Filament accepts it' and ADR-0126/Related footer. |
| A grid of cards | rewrite | Keep contentGrid() breakpoint map (1-12), bare count applies from lg, requires layout columns or throws; drop Filament comparison. |

Gotchas that must survive: Only sm/md/lg/xl/2xl accepted; other values throw. hiddenFrom/visibleFrom is client-side: column is still sortable, searchable, summarizable and exportable (use hidden() to remove). hidden-by-screen column with an active column search shows its input above the table. Screen-hidden columns are never stored in column manager preference or saved views. stackedOnMobile() throws on layout-column tables. contentGrid() throws without layout columns. hiddenFrom before visibleFrom ('visibleFrom(xl)' + 'hiddenFrom(md)') never draws the column.

### `11-global-configuration.md`

configureUsing defaults per component type or base class, per-instance override, flushConfiguration in tests.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Why globals. |
| Setting a default for a component type | keep | configureUsing example in boot(). |
| Overriding a global default on one instance | rewrite | Keep override rule; the code block repeats the previous snippet verbatim, replace with one that shows the override call. |
| Configuring a whole family of components | keep | Field::configureUsing hierarchy example. |
| Resetting configuration in your tests | keep | flushConfiguration usage; belongs under Testing as well. |
| What a configuration closure is, and is not | drop | Wire-closure-free internals not needed to use the feature. |

Gotchas that must survive: Register configureUsing in a service provider boot(). Chained setters after make() override the global. Closure on a base type (Field) reaches all subclasses, base-down, and a subclass closure refines rather than replaces. Registry is process-wide: call Component::flushConfiguration() in test setup (beforeEach).

### `12-localization.md`

Translating Oriel chrome strings via Laravel translator, publishing, overriding keys, key table, locale selection.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep own-text vs Oriel-chrome distinction and English defaults; drop 'Vue renderer has no locale' implementation detail. |
| Publishing the translations | keep | Command and file groups. |
| Overriding a string | keep | German example and partial-translation fallback. |
| The translation keys | keep | Key/default table and placeholders note; verify keys against source before publishing. |
| How the locale is chosen | rewrite | Keep App::setLocale and no client switching; drop 'server is single authority' justification. |
| The pagination controls | drop | Vendored-component slot internals and ADR-0014 limitation talk; at most one line that pagination strings are translatable via the keys above and first/last keys are reserved. |

Gotchas that must survive: Publish with php artisan vendor:publish --tag=oriel-translations. Translate only the keys you want; untranslated keys fall back to English. Keep :label, :first, :last, :total, :count placeholders in translations. Locale resolves at serialization from the request locale (App::setLocale in middleware); no client-side locale switching, change needs a new request. Your own labels are yours to wrap in __().

### `13-closures.md`

Closure-capable props, parameter resolution order, available named values table, the record in forms/actions/table row modals, utilities, conditional visibility, build-time vs record-aware.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep what closures are and the Select options example; drop 'wire never carries a closure' framing. |
| How a closure resolves | rewrite | Keep resolution order as a short numbered list; drop 'in Filament's order' and 'where Filament passes null' comparisons. |
| What a closure receives | keep | Reference table of props and available names is directly usable. |
| The record | rewrite | Keep first two paragraphs (where $record comes from, nullable, TextInput unique rule example); the row-modal and nested-action paragraphs are internal edge-case machinery, reduce to the requirements (schema, key, query(), Page) and one nested-action sentence. |
| The other utilities | keep | Documents $context, $model, $component, $parentRepeaterItemIndex, $state, $rawState; drop 'as Filament' phrasing. |
| Hiding a component conditionally | keep | visible/hidden semantics and recordActions gotcha; move to Schemas page. |
| Build time versus record aware | rewrite | Keep the point that only recordUrl and formatStateUsing are per row; drop 'service provider boot' digression. |
| What stays out of closures | rewrite | Keep one line: closures run once at serialization and are not reactive (link to reactivity); drop 'room for wire-side reactivity later' roadmap talk. |

Gotchas that must survive: Closures resolve once at serialization; two serializations run twice, no caching. Unresolvable parameter throws naming it (does not pass null to an untyped one). Name a parameter $record to get the row whatever its type; interface/parent type hints go to the container (Authenticatable is the signed-in user). $record is null (not an empty model) when none: type it nullable on create+edit forms. Plain value props evaluate once; only formatStateUsing() and recordUrl() are per-row. visible()/hidden() independent; false component and its children leave the tree; inside recordActions they evaluate once for the whole table, not per row; group with all invisible members still renders its trigger. Row-modal record rules: action needs schema() and key(), table needs query() (not records()) and must be served by a Page, else refused at serialization. $state outside a form that knows state is refused by name. Closures are not reactive: no re-run without full page load.

### `14-modals-and-effects.md`

Action modals (form, content, steps, chrome, footer, nested-action state), prefill, submit handling, and the server effects channel (close/open modal, refresh region, window events, close notification), plus mounting OrielModalHost.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep the one-line what-it-is (modal form submits to a route, closes on success); drop the 'this page covers' table of contents. |
| Opening a form in a modal | rewrite | Keep schema()+action() example and the url()/confirmation exclusivity limitation; drop the 'follows Filament' sentence. |
| Fields that react inside the modal | rewrite | Keep live/$get/$set example, key() requirement, closure variables and the list of refused placements; drop internals (page hands its endpoint, per-region request, ADR-free but implementation talk) and the $operation vs Filament comparison. |
| Setting the modal heading, description, and width | keep | Short how-to with the Width enum example; only trim 'mirrors Filament'. |
| Prefilling the form from the record | rewrite | Keep prefill() semantics, the wantsJson controller example and the authorization-on-the-branch gotcha; drop 'Oriel's one non visit request' internals and tighten the hard-wrapped authorization prose. |
| When the prefill fetch fails | rewrite | Keep the 401/419/429/error behaviours as a short table; drop the 'one contract shared by three non-visit requests' framing. |
| Prefilling from data you already have | rewrite | Keep literal/closure/nested-data usage and when to choose it over fetching; drop the 'verb is prefill() not fillForm()' Filament comparison paragraph. |
| Handling the submit | rewrite | Keep the controller example and the close/error behaviour; drop 'presentation agnostic handler' philosophy and the no-refresh-effect aside, keep a one-line authorization reminder. |
| Keeping the modal open after a submit | rewrite | Keep keepOpen() example; drop the Filament-has-no-equivalent paragraph. |
| Closing and chaining modals with effects | rewrite | Keep closeModal/closeAllModals/openModal and the chaining example; trim the net-one-open-modal explanation. |
| Refreshing one region | rewrite | Keep Effect::refresh usage, the editable-column summary-row use case and getQueryStringIdentifier tip; drop the 'you do not need this after an ordinary action' redirect reasoning to one line. |
| Telling the page's own JavaScript that something happened | keep | Usage, listener example, name rules and the data-not-code warning are all user-facing; tighten the security paragraph. |
| Closing a notification the server sent | keep | Short how-to with persistent() pairing and no-op behaviour; drop the 'deliberate rather than lenient' defence. |
| When a payload is for one field, not the whole page | drop | Scoped result props and 'if you are adding a channel of your own' is framework-internals design talk with no user action. |
| Mounting the modal host | keep | Required setup snippet for OrielModalHost beside OrielToaster; move to installation page and cross-link notifications. |
| Rendering the modal as a slide-over | keep | Option, example and modalWidth interplay. |
| Putting your own content in the modal body | rewrite | Keep modalContent/modalContentFooter, content-only read-only modal and Infolist-in-modal tip; drop 'Filament takes Blade, Oriel takes schema' and raw-HTML security remark. |
| Adding buttons to the modal footer | keep | extraModalFooterActions example and the plain-actions-only limitation. |
| A second submit | rewrite | Keep makeModalSubmitAction + argumentsFromRequest example and placement limits; drop the Filament halting comparison. |
| Keeping a modal from being dismissed | keep | Both options with the accessibility caution; trim. |
| Closing the modals a chain opened | keep | cancelParentActions vs cancelParentActionsOnClose with examples. |
| Reading the modal a nested action sits in | rewrite | Keep key() requirement, fromRequest/getRawData/getValidatedData/fillData/getArguments semantics and the untrusted-input warning; drop 'as Filament's $parentAction', sealed-argument and how-the-page-rebuilds internals. |
| Checking the parent before the nested modal opens | rewrite | Keep mountUsing example and its where-allowed rules; drop the 'root action's mount is prefill' and Filament fillForm asides. |
| Pinning the heading or the footer while the body scrolls | keep | Two setters with example. |
| Taking away the modal's own controls | keep | modalCloseButton/modalAutofocus/modalSubmitAction/modalCancelAction(false) with accessibility cautions. |
| Keeping the machinery and skipping the modal | keep | modalHidden() one-liner use case. |
| Leaving the page behind it usable | rewrite | Keep modalClickThrough() behaviour; drop 'Filament does the same'. |
| A multi-step modal | rewrite | Keep steps() example, exclusivity rules, submit-on-last-step and compatible setters; drop the Filament-discards-extra-actions comparison. |
| Choosing the next step on the server | rewrite | Keep steps() vs effect-chain decision and example; drop the 'true of Filament v5 as well' remark. |

Gotchas that must survive: A form modal cannot also use url(), and cannot also be requiresConfirmation(); both throw as you build. Reactive fields in a modal (live/visible closure/afterStateUpdated) require the action to have a key(); without it the page refuses to build. Keys need to be unique only within the page content or one region. Modal reactivity is refused inside a form, for a modal opened by a server effect, and for fields in modalContent()/modalContentFooter(); only the form's own fields are posted. Without prefill() a row modal opens on field defaults with no request; prefill() on a row action does a GET to the action route asking for JSON, so the route must branch on wantsJson(). The prefill JSON branch is a second authorization surface: gate the branch (e.g. Gate::authorize('prefill', $user)), not the whole route, and prefer a read-named ability or a separate url. Prefill literal data cannot depend on table selection or the clicked row; use the url mode for those. A later prefill() replaces an earlier one. Prefill fetch failures: 401/419 notifies 'reload', 429 notifies 'wait', server error/network show the error state only. The submit handler needs no modal-specific code: validate, mutate, flash a notification, return back(). The client closes the modal on success and validation errors keep it open. keepOpen() applies only to a form modal; makeModalSubmitAction()'s keepOpen() resets the form after its own submit. extraModalFooterActions() accepts plain actions only (no groups, no bulk actions); refused next to steps(). steps() and schema() are mutually exclusive; steps() requires action(), refuses url() and requiresConfirmation(). modalSubmitAction(false) and modalCancelAction(false) accept only false; use modalSubmitActionLabel()/modalCancelActionLabel() to relabel. Disabling Escape/click-away/close button/autofocus hurts keyboard users; modalClickThrough() removes click-away dismissal. cancelParentActions() closes the chain on success; cancelParentActionsOnClose() closes it on dismiss. Nested-action getRawData() is unvalidated reader input; act only on getValidatedData(). fromRequest() returns null when the parent was not open and refuses a parent with no key. Type $parentAction as nullable (?MountedAction). mountUsing() on a nested action validates the parent before its modal opens; the handler should still validate because a request can arrive without a mount; an action with no modal cannot use mountUsing(). A nested action dispatched as GET carries no parent state. Effects ride the next response once (never replayed on redirect); Effect::refresh() of an undeclared region is ignored with a dev warning, malformed name is refused. Effect::event() names must start with a letter and use only letters, digits, - _ :; the payload is data, never put detail into innerHTML or location without sanitizing. closeNotification needs a notification you gave an id and persistent(); closing an absent id is a silent no-op. OrielModalHost must be mounted once in a persistent layout beside OrielToaster, with no props.

### `15-pages.md`

The Page class (content, route, title, request, extra props), the one-time client wiring of OrielPage, table partial reloads, Regions for independent reloads, composing a page header, and what a page does not do.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep 'a class with one method replaces controller boilerplate'; drop the hand-wired-controller reassurance to a single cross-link. |
| Creating a page | keep | Core example; mention the implicit root stack in one line. |
| Binding a page to a route | keep | One-line how plus example. |
| Setting the title | keep | $title and the derived-name default are user-visible. |
| Reading the request | rewrite | Keep request() accessor example; drop the 'matching Filament' aside. |
| Merging extra props | keep | Example plus the reserved-name list. |
| Wiring the client once | keep | Required setup (config key, wrapper component, layout resolver); move to Getting started and trim narration. |
| Reloading only the table | rewrite | Keep 'table state changes refetch only the envelope prop' and the always-resent oriel bag fact; drop the 'earlier version of this page said the opposite' history. |
| Regions: reloading one part of a page | rewrite | Keep opt-in, regions()+Region::make example and why content lives in regions(); drop 'exactly as it always has' framing. |
| A region's name is its table's identity | keep | Naming rule and getQueryStringIdentifier tip are essential. |
| One wiring step for your wrapper page | keep | Forwarding regions prop snippet and the blank-region failure mode. |
| What it costs and what saves | drop | Playground measurement (7 vs 5 queries, byte counts) is benchmark detail; keep at most one sentence ('skips the parent form's lookup and payload') in the Regions page. |
| Nothing else remounts | rewrite | Keep the user-visible promise (neighbouring form edits and errors survive); trim to two sentences. |
| Outside a page | rewrite | Keep the one-line limitation that Region needs a Page; drop the backwards-compat reassurance. |
| Composing a page header | rewrite | Keep the Flex/Heading/Action example, grow(false) gotcha and header/footer widgets Grid; drop the ADR-0100 reference, 'decided rather than missing' and the measured 20px/4px Filament comparison. |
| What a page is not yet | rewrite | Keep: no navigation/menus/breadcrumbs, use Resource for List/Create/Edit; drop ADR references, the 'closes the record binding gap' reasoning and the 'not yet' framing. |

Gotchas that must survive: Page is an invokable controller: bind with Route::get('/users', UsersPage::class); middleware, name and authorization are plain Laravel. content() takes no request parameter; read it through $this->request(). If $title is unset, the title derives from the class name ('UsersPage' becomes 'Users Page'). extraProps() cannot use the reserved names envelope, title, regions, actionScope, formScope. Config key oriel.inertia.page_component (default 'OrielPage'); your wrapper page must exist under that name and the layout resolver needs a branch for it. The wrapper page must forward the regions prop, otherwise a Region renders a permanent blank. A Region's name must equal its table's queryStringIdentifier(), checked at serialization; derive it from getQueryStringIdentifier(). Region content is declared in regions(), not content(); a region reload never calls content(). A Region cannot be used in a hand-wired envelope (refused); a table outside a region reloads the whole envelope. A band of header widgets re-renders when a body table changes state; put slow widgets in a region. In a header row, wrap actions in their own Flex with grow(false) or the button lands mid-page. Actions sit level with the heading top, not vertically centred on wide screens. A page draws no navigation, menus, panels or breadcrumbs; use your own layout.

### `16-resources.md`

Resource class: model/form/table declaration, routes, FormRequests, hooks, record fill, list/view pages, record navigation, header and widgets, labels and record titles, custom pages, modal-only resources, authorization, tenancy, and nested resources.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep 'one class serves List, Create, Edit (and View)'; drop 'pure composition, nothing changes on the wire/renderer' internals. |
| Anatomy | keep | Core ProjectResource example, required $model and one form serving create+edit; mention no generator in one line. |
| Routes and URLs | keep | Registration, route names, slug, prefix, except: and getUrl() are all user-facing; trim. |
| The FormRequest contract | rewrite | Keep request classes, operation/record behaviour, Precognition note; drop 'Filament has no FormRequest concept' and 'Oriel naming' talk. |
| Hooks | rewrite | Keep hook names, order, notifications/redirects and resolveRecord() scoping gotchas; drop 'Filament v5's names and default behavior' and move the export-route sentence to the exports page; restructure into subsections (mutation hooks, record resolution). |
| Filling the form from the record | rewrite | Keep fill rules, date cast gotcha and direct Form::fill(); drop internal mapping narration. |
| List page defaults | rewrite | Keep row-link default, automatic Create header action and Delete action example; drop the 'This moved in ADR-0100' history and the Filament placement remark. |
| The view page | keep | infolist() method, optional behaviour, URL and name, link to Infolists. |
| Row links now prefer view | rewrite | Keep the view-then-edit default and the explicit recordUrl override; drop ADR-0036 history, the 'now' framing and the canView()/canEdit() Filament narrowing. |
| Moving between records | rewrite | Keep RecordNavigation usage, recordUrlCarriesState() and what rides in the URL; drop the ADR-0075 and Filament-has-no-equivalent closing paragraph. |
| The set is the reader's, and it is re-derived every time | rewrite | Keep the three behaviours (insert/delete, re-sort, record left set) as a short list; drop design justification. |
| Both edges are drawn, and disabled | rewrite | One sentence: first Previous and last Next render disabled; drop the wrap-around reasoning. |
| It needs a total order | keep | A real gotcha: ties break neighbours; defaultKeySort or name the key in defaultSort(). |
| Resolving the set yourself | rewrite | Keep orderedKeys()/recordNeighbours() snippet; drop the filteredQuery()/matchingKeys() family comparison to a single sentence. |
| The page header and widgets | rewrite | Keep hooks table, ListProjects example, filteredQuery() widget reading and its two refusals; drop 'three differences from Filament are deliberate and measured' and the Livewire/InteractsWithPageTable comparison, and shorten the visibility-narrowing breaking-change note into one warning. |
| Labels and titles | keep | Label/slug overrides and submit label behaviour; trim. |
| The record title | rewrite | Keep $recordTitleAttribute, getRecordTitle() fallback, where it is used (page titles, global search); drop the v5 title-casing and breadcrumb/modal-heading comparison paragraphs to one line each. |
| Customizing the pages | keep | getPages() example with subclassed pages. |
| Resources with modal editing | rewrite | Keep index-only getPages() recipe and what it changes; drop the 'Oriel spelling of Filament simple resources' framing. |
| Sharing the table with bulk routes | keep | getTable() accessor and bulk handler example. |
| Authorizing a resource | rewrite | Keep the policy ability table, 404/403 semantics, authorizeMutation() override, unchecked routes list and route-group guarding; drop 'Oriel has no authorization builder... intended path' philosophy, canAccessPanel and Gate::before Filament comparisons. |
| Scoping a resource to a tenant | rewrite | Keep global-scope + route prefix + middleware recipe and the 'every surface inherits it' benefit; drop 'Oriel has no tenancy feature' framing and the tenant-switcher aside (one line: switcher is your layout). |
| Nested resources | rewrite | Keep property declarations, routes prefix, 404/403 boundary, create/update scoping, limitations (no import, no inverse relationship fields, query() required), URL helpers; drop Filament comparisons and the 'refused scaffold' note; split into a dedicated page, and rewrite the 'Not built yet' line as a user limitation. |
| What a resource is not yet | drop | Stale roadmap (claims header hooks and record titles are unbuilt, contradicting the page's own sections) plus ADR references; keep only 'no panels/navigation' as a limitation elsewhere. |

Gotchas that must survive: $model is required; form() and table() receive already-configured builders and one form serves Create and Edit. There is no generator command; the class is about a dozen lines. Call Resource::routes() from a routes file inside your middleware group, never from a service provider boot (skipped under route:cache). Route names are {slug}.{index,create,store,edit,update,destroy}; slug derives from class name, overridable with $slug; routes('admin/projects') changes path not names. Parameter names 'record' and 'resource' are reserved on resource routes. Mutation routes bind even if no action points at them; drop unused ones with routes(except: [...]). $storeRequest and $updateRequest are required (routes() throws at registration if missing), except for an index-only resource. A failed FormRequest redirects back with errors keyed by field name; live() fields validate on blur via Precognition against the store/update route. Create renders under the create operation, edit under edit with the record; visibleOn/hiddenOn/$operation/$record work as in Filament. Success notifications say Created/Saved/Deleted; create redirects to edit, update and destroy to the index. Edit fill skips nulls and ignores unknown keys; give date columns an explicit cast like 'date:Y-m-d'; call Form::fill() only after the schema is complete. resolveRecord() defaults to the list table's query scopes, so a row the list hides is a 404 on edit/update/delete; a limit()/offset() in the table query is refused (override recordRouteBindingQuery()). List rows link to view then edit unless recordUrl() is set; a 'New {label}' Create header action is automatic (override getHeaderActions()); a Delete row action is not automatic. If you restated 'New {label}' in toolbarActions(), it now shows twice. infolist() is optional; an unset one renders an empty container. Record navigation needs table->recordUrlCarriesState() on the list; page/per_page are not carried; neighbours re-derive from the current key; first/last edges render disabled; ties need a total order (defaultKeySort or name the key in defaultSort()). Header widgets over the list table read ->filteredQuery(); it refuses a table with checkIfRecordIsSelectableUsing() or a maxSelectableRecords() smaller than the matching set. Subclasses declaring private $heading/$subheading or the new hook names with narrower visibility no longer load. $recordTitleAttribute powers edit/view titles and global search defaults; without it pages keep the lowercase model label. $heading changes the h1 only, not the browser title. getPages() must keep 'index'; an index-only resource registers only index and skips the Create/edit defaults. Write routes ask the model policy (create/update/delete/restore/forceDelete); no policy or missing method allows the request; out-of-scope row is 404, refused row 403; override authorizeMutation() to change or opt out. Read routes, reactive routes, inline-edit columns, row actions posting to your controller and reorder are NOT policy-checked. saveUsing() forms must also declare authorizeSaveUsing() or saveWithoutAuthorization(). Multi-tenancy is a model global scope plus route prefix and middleware; every Oriel surface inherits the scope. Nested resource: declare $parentResource, $parentRelationship, $inverseRelationship; routes() needs a prefix containing the parent parameter; parent must exist and allow view or update else 404/403; table must use query(), not records(); imports are refused; relation fields to the inverse relationship are refused; getTable()/getUrl() need a parent from args or request. Not built: $relatedResource on relation managers and ManageRelatedRecords.

### `17-infolists.md`

Infolist container and entries: record binding, no-leak guarantee, TextEntry, html(), CodeEntry, empty values, labels, RepeatableEntry (including table mode), arrays, links/actions, layout and form interaction.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Two-sentence statement of purpose is already user-facing. |
| An entry is a column outside a table | rewrite | Keep 'entries share TextColumn's display methods; no sorting/searching/toggling/editing on an entry'; drop the shared-traits architecture and the Filament-duplicates-its-traits comparison. |
| The record | keep | Infolist::make()->record()->schema() example, model or array, works on any page or layout. |
| A missing record is loud | rewrite | Keep the exception message as a troubleshooting note; drop the design justification. |
| Nothing leaks | rewrite | Keep the user-facing guarantee that only declared entries reach the browser; drop 'pinned by a test' and the tables comparison. |
| The entries | drop | Bare container heading with no prose of its own; its H3 children become the entry pages. |
| TextEntry | keep | Badge, date/dateTime/numeric, formatStateUsing closure and dot-path examples are the feature; drop 'literally the same code'. |
| Displaying rich content | rewrite | Keep html() example, sanitization note, and the refused combinations; drop wire-key mechanics ('travels under an html key'), the renderer class name, and merge-tag list to a cross-link to the rich editor page. |
| CodeEntry | rewrite | Keep grammar(), JSON encoding, light/dark themes, copyable() and placeholder; drop '228 grammars same as Filament', the one-payload mechanism and the 'deliberately does not have' framing (state no line numbers/no editor as limitations). |
| Empty values | rewrite | Keep placeholder() including the RepeatableEntry blank state; drop 'Filament's behaviour exactly'. |
| Suppressing a label | rewrite | Keep hiddenLabel() example and pointer to table() and inlineLabel(); drop the Filament-wrapper explanation. |
| A repeatable that reads as a table | rewrite | Keep table() + TableColumn example, options, count-mismatch error and keep-labelled advice; drop 'Filament truncates instead' and 'Filament's own rendering is the same' comparisons. |
| Arrays | keep | bulleted/limitList/expandableLimitedList example; add a fuller example on the page. |
| Links and actions | rewrite | Keep url() and action usage; drop the table row-link precedence contrast. |
| Layout | keep | Grid example with columnSpanFull and visible()/hidden(). |
| Entries and form fields | rewrite | Keep 'entries are allowed in forms; form fields in an Infolist throw'; drop the Filament-ships-a-footgun remark. |
| On a resource view page | rewrite | Keep as a short cross-link to Resources > Viewing records (infolist() is optional); duplicate of the resources page. |

Gotchas that must survive: An entry serialized with no record throws 'The entry "name" has no record to resolve against'; fix by calling Infolist::make()->record(...). record() accepts an Eloquent model or a plain array, and schema()/record() order does not matter; nested entries still resolve. An infolist ships only what its entries display; attributes no entry names never reach the browser. Entries have no sortable/searchable/toggleable/summarizer/inline editing. date()/dateTime()/numeric() are sugar over formatStateUsing(); the last one called wins. Closures receive state, record and entry. html() output is sanitized server-side and cannot be combined with limit(), words() or badge() (throws at serialization); mergeTags()/textColors()/getFileAttachmentUrlUsing() without html() throw. CodeEntry highlights on the server (needs phiki); unknown grammar is refused at serialization; arrays/JSON default to the JSON grammar; no line numbers; copyable() copies code not markup. placeholder() is shown for blank values; with none, nothing renders. hiddenLabel() keeps the label as the accessible name; for repeatables prefer table(). RepeatableEntry::table() column count must equal the child entry count or serialization throws; TableColumn alignment applies to the heading only (use entry alignment() for values); keep child entries labelled for narrow widths. The repeatable table is presentation only: no sorting, search or selection. A form field inside an Infolist throws at construction; an entry inside a Form is fine. An entry's url() is unconditional (no row-link precedence). A resource's infolist() method is optional; unset renders an empty container.

### `18-relation-managers.md`

RelationManager class: declaring a managed table and form, owner record, route registration and policy checks, nested-resource placement, parent scoping, placement and actions, read-only mode, titles, two-table query-string identity, attach/detach, associate/dissociate, duplicates, soft deletes, supported relationships and regions.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep what a relation manager is and the parent-scoping security point; drop the ADR-0037 'Design rationale' line. |
| A relation manager | keep | Core TasksRelationManager example, $relationship, optional form(), request classes and operations. |
| The owner record | keep | getOwnerRecord() and static::writeOwner() with their LogicException cases are what users hit. |
| Registering the routes | rewrite | Keep the routes() call, prefix, route table, except: and policy tables; drop the 'as Filament does' repetition and split into Routes and Authorization subsections (read policy table, authorizeMutation/authorizeView overrides). |
| On a nested resource's child | rewrite | Keep 'register with the child resource, prefix must carry every ancestor parameter, 404/403 chain'; trim to a short paragraph. |
| The parent scoping is the point | rewrite | Keep 'child resolved through parent: other parent's id is 404; foreign key set by Eloquent'; drop the pseudo-code RelationManager class block, which is internals. |
| Placing it | rewrite | Keep the Section example and where it can live; drop the Filament auto-placement comparison but keep 'a manager you never place renders nothing'. |
| Actions | keep | getUrl() usage for delete/export/import/bulk actions and links to the factories. |
| Read-only on a view page | rewrite | Keep 'no actions = read-only', relationTable(), $readOnly and what 403s; drop the Filament contrast. |
| Titles and labels | rewrite | Keep $title/$modelLabel/$pluralModelLabel effects as a list; drop the 'where Filament's takes both arguments' remark. |
| Two tables on one page | rewrite | Keep queryStringIdentifier() example, URL shape and the missing-identifier error; move to Tables, drop the Filament-namespaces-only-pagination paragraph and the 'opt-in deliberate' commentary. |
| Unsaved form state is safe | rewrite | Keep the one-sentence promise; drop the 'covered by a browser test' testing-internals clause. |
| Attaching and detaching | rewrite | Keep the CollaboratorsRelationManager example and the picker/search/preload/pivot guidance; drop the Filament 'second footer button' comparisons and restructure the four bold 'worth knowing' blocks into proper subsections (picker, search columns, preload, pivot fields, wrong relationship type). |
| Associating and dissociating | keep | Associate actions example and the multi-tenant modifyPickerQuery() security warning. |
| The same record twice | rewrite | Keep $allowsDuplicates, pivot primary key requirement, per-pivot-row detach and bulk delete refusal; drop the Filament naming comparison and the allowDuplicates framing. |
| Restoring and force deleting | rewrite | Keep the four routes/actions, SoftDeletingScope override, TrashedFilter requirement and 404 behaviour; drop the policy-bypass reasoning and 'Replicate is not here'. |
| Supported relationships | rewrite | Keep supported list and that others throw with a message plus the Select-with-relationship alternative; drop the Filament-fails-deep and HasManyThrough justification. |
| What is not here yet | rewrite | Keep as a concise limitations list (no $relatedResource, ManageRelatedRecords, replicate, tab badges, modal table picker); drop 'not a Filament member' remark and shipped-features restatements. |
| A relation manager is the canonical region | keep | Region + regions() example using getQueryStringIdentifier(); cross-link to Regions. |

Gotchas that must survive: $relationship names a method on the parent model; only HasMany, MorphMany, BelongsToMany, MorphToMany are supported and others throw naming the supported set. $storeRequest and $updateRequest are required; registration fails immediately if missing; store validates under create, update under edit. getOwnerRecord() works in table()/form(); in static hooks use static::writeOwner(), which throws outside a write; an instance built with new has no owner. Register with TasksRelationManager::routes(ProjectResource::class, 'prefix'); pass the prefix when the resource is not pathed at its slug; names key on slug; params 'record' (parent) and 'child' are reserved. routes(..., except: [...]) can leave unused routes unbound; soft-delete routes bind only when the related model uses SoftDeletes. Every child resolves through the parent: another parent's child is a 404 (same as nonexistent); a project_id in the payload is ignored. Write routes check the related model's policy (create, update, delete, deleteAny, attach, detach, ...); reads ask viewAny/view and refusals are 404; no policy or missing method allows; bulk routes ask only the Any ability once; override authorizeMutation()/authorizeView(). On BelongsToMany, bulk delete deletes the related model itself and leaves other owners' pivot rows dangling unless the DB cascades. There is no auto-placement: call getTable($parent) in the edit page content(); a declared but unplaced manager renders nothing. Row action URLs come from getUrl(); attach/detach/associate/dissociate/soft-delete actions come from the manager's own factories (attachAction etc.). $readOnly = true or isReadOnly() makes every write route answer 403 and the action factories return hidden actions; hand-built actions are refused on click; on a view page use $this->relationTable(...). Two ordinary tables on a page must each call queryStringIdentifier() or serialization throws; relation managers do it automatically using the relationship name; a namespaced table ignores bare ?sort=. Paging or sorting the relation table does not discard typed form state. Attach picker: excludes already-attached records, searches $recordTitleAttribute or $recordSelectSearchColumns (dot paths allowed), 50-record cap via getPickerOptionsLimit(), $preloadRecordSelect embeds options, modifyPickerQuery() is a security boundary on submit while detach is deliberately unscoped. Pivot fields need $attachRequest or the action throws; pivot columns must be in withPivot(); read as pivot.<column> in columns; create forms also split pivot fields. attachAction() on a HasMany or associateAction() on a pivot relation throws naming the right one. Associate moves rows from other owners without asking their policy: scope modifyPickerQuery() in multi-tenant apps. $allowsDuplicates = true needs a primary key on the pivot table; rows keyed by pivot key; bulk delete is refused, use bulk detach. Restore/force delete need recordRouteBindingWithoutScopes() returning SoftDeletingScope and a TrashedFilter in table(); a restore action shows only on trashed rows. Declared $title/$modelLabel/$pluralModelLabel drive the table heading, empty state and bulk notifications; table()->heading() wins. Not available: $relatedResource row links, ManageRelatedRecords whole-page, replicate, tabs with badges, modal table picker; no manager inside a manager.

### `19-global-search.md`

Global search: opting a resource in, registry config, registering the endpoint, mounting OrielGlobalSearch (props, shortcut, accessibility), result titles/details/URLs/actions, scoping and authorization, limits, ordering, eager loading.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep 'one endpoint, results grouped by resource with title, link, optional details'; drop the Filament-Panel comparison and the registry/route split rationale, keeping 'you register the route, mount the field'. |
| Making a resource searchable | rewrite | Keep getGloballySearchableAttributes, dot-path whereHas, record-title default; trim the Filament-tokenizer divergence to 'quoted phrases are not supported'. |
| Registering resources | keep | config/oriel.php discovery, the 'resources' override and validation are setup steps. |
| Registering the endpoint | keep | OrielSearch::routes() with middleware, default path and route:cache note. |
| Mounting the search field | keep | OrielGlobalSearch layout snippet; drop the 'like the toaster' framing to one clause. |
| Props | rewrite | Keep the props table; drop 'which is Filament's own default too' and the collision rationale. |
| The shortcut hint | rewrite | Keep keyBindingSuffix and suffix usage, platform glyph behaviour and aria-keyshortcuts; drop the Filament User-Agent and uppercasing comparisons. |
| Keyboard and screen readers | rewrite | Keep the key map (arrows, Enter, Escape, left/right across row cells); drop 'Filament's own field has none of this' and the ADR-0052 reference. |
| Controlling what a result says | keep | Title/details overrides and the URL default with null-drops-it behaviour. |
| Actions on a result | rewrite | Keep GlobalSearchResultAction examples, url vs action exclusivity and the JSON notification response; trim. |
| What an action can say | rewrite | Keep the list of setters and the xs..xl size vocabulary; drop the 'separate vocabulary follows Filament' and ADR-0078 shortfall commentary. |
| What a result action does not have | rewrite | Keep as a one-line limitation (no confirmation, schema or modal; use the record's own page). |
| Scoping, and the mistake to avoid | keep | The security warning, parent:: example and canGloballySearch() gate are essential; drop 'neither is inferred from a policy the way Filament's is' to one clause. |
| Searching for a wildcard character | rewrite | Keep one line: wildcards are escaped so % finds a percent sign; drop compiler internals and fold into Making a resource searchable. |
| Limits and ordering | keep | $globalSearchResultsLimit, $globalSearchSort and server-side limit behaviour; drop 'Filament's order too'. |
| Eager loading | keep | modifyGlobalSearchQuery() example. |
| What is not here | drop | Filament parity talk and ADR-0078 correction history; keep only one line 'result actions have no keyboard shortcuts or form/submit bindings'. |

Gotchas that must survive: A resource is searchable only if it declares getGloballySearchableAttributes() or a $recordTitleAttribute; $isGloballySearchable = false opts out. Dot paths cross one relationship (whereHas); terms split on whitespace and are AND-ed; no quoted phrases. config('oriel.search') discovers resources from path/namespace; listing 'resources' replaces discovery entirely and each entry is validated. Oriel does not register the route; call OrielSearch::routes() (default path oriel/search) from a routes file inside your own middleware group, not a provider boot. Mount OrielGlobalSearch once in the persistent layout; url prop is required. No keyboard shortcut by default; pass keyBindings (e.g. ['meta+k','ctrl+k']); suffix wins over keyBindingSuffix. Results link to view then edit; a record with no URL is dropped; getGlobalSearchResultUrl() returning null drops it. A result action must have exactly one of url() or action(), otherwise it throws; action() posts without navigating and the endpoint should answer JSON, optionally with an oriel notifications bag. Result actions cannot confirm, open modals or forms; put those on the record's own page. Result action size setters use xs..xl; iconSize() has no 2xl. getGlobalSearchEloquentQuery() defaults to the list table's scope; overriding it replaces the scope, so call parent:: or you can expose rows across the whole endpoint; a limit()/offset() in the table query is refused. canGloballySearch() is the coarse per-request gate; override it to fail closed. There is no policy inference: both controls are yours. Each resource returns at most 50 results ($globalSearchResultsLimit, server-enforced) applied before unroutable records are dropped; groups ordered by $globalSearchSort then class name. modifyGlobalSearchQuery() is where to eager load what details read. LIKE wildcards in a typed term are escaped, so '%' finds a percent sign. No per-action keyboard shortcuts on result actions.

### `20-widgets.md`

Stat and Chart widgets, building a stats grid and dashboard page, chart empty/collapse/plugins, and pollingInterval() on Stat/Chart/Table with region rules.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep 'two widgets, dashboard = Page + Grid'; drop 'nothing else / no container' framing. |
| Showing a number | keep | Stat::make(label, value) signature and format-on-server tip are core usage. |
| Adding a supporting line | keep | description(), descriptionIcon() with IconPosition, descriptionColor() with example. |
| Colouring a tile | keep | color/icon/iconColor/descriptionColor; badge/weight/size note shortened, drop curated-registry link detail. |
| Adding a trend line | rewrite | Keep chart()/chartColor() and empty list throws; drop aria-hidden rationale to one line. |
| Linking a tile | rewrite | Keep url() with new-tab and no {key} placeholder gotcha; drop nesting rationale. |
| Building a stats overview | keep | Grid of Stats, Grid::make(3) responsive columns, columnSpan on tiles. |
| Showing a chart | rewrite | Keep heading required, chartType() values; drop 'why not type()' to a note. |
| Adding a second series | keep | dataset() repeat, legend, colour third arg. |
| Plotting points instead of values | keep | scatter/bubble point-map shape. |
| Sizing and describing | keep | description(), maxHeight() usage. |
| Passing options through | rewrite | Keep options() array merge over Chart.js options; drop script-injection justification to 'array only, not JS'. |
| What a chart refuses | rewrite | Reframe as 'Validation: these shapes throw at serialization' list; user-facing. |
| The data is also a table | rewrite | Keep accessible 'View as data table' disclosure, automatic; trim a11y philosophy. |
| Installing the charting library | keep | npm install chart.js, optional peer, fallback behavior without it. |
| Writing the chart's empty state | keep | emptyStateHeading/Description/Icon with example. |
| Collapsing a chart | keep | collapsible()/collapsed() usage. |
| Adding your own Chart.js plugins | keep | registerChartPlugins() JS snippet and ordering (yours can replace built-ins). |
| Refreshing on a timer | keep | pollingInterval('10s') on Stat/Chart/Table, off by default, under 1s refused; drop Filament poll() naming remark. |
| Polling a table | rewrite | Keep table example, stops during reorder, keeps sort/filter state; drop poll() Filament comparison. |
| A poll refreshes a region | keep | Polling widget outside a Region fails serialization; Region + regions() example. |
| What stops a poll | rewrite | Keep tab background, error backoff, shortest interval wins, closure returning null stops; drop internals tone. |
| What slows a poll down | rewrite | Keep one-paragraph note: success ramp to 4x, resets on error/tab return; drop 'fifth thing' structure, move closure-null to previous section. |
| Building a dashboard | keep | Full DashboardPage example, table-with-heading note. |
| Design rationale | drop | ADR links only. |

Gotchas that must survive: Stat::make requires both label and value; Chart::make requires a heading. Stat url() with {key} placeholder is refused (no record). chart([]) empty list throws; chart(null) omits. Chart validation throws: no dataset, empty dataset, series length != labels, non-numeric (use null for gap), bad point maps, unknown type. chartType() not type(). options() takes an array, never JS. chart.js is an optional peer dep: npm install chart.js, otherwise no canvas/sparkline but heading and data table still render. Polling is off by default; interval under 1s refused. A polling widget or table must be inside a Region or the page refuses to serialize. Table polling pauses during reorder. Region polls at the shortest declared interval; interval backs off on errors (up to 8x) and relaxes on success (up to 4x). pollingInterval(closure) returning null ends polling. Chart plugins registered in JS via registerChartPlugins() before first chart.

### `21-deferred-regions.md`

Deferred regions (DeferredRegion, triggers, skeleton, failure), polling composition, and node-level deferLoading() mechanics, keys, refusals and use inside forms.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep 'defers expensive region, placeholder until loaded, perf feature only'; trim. |
| Declaring one | rewrite | Keep DeferredRegion::make() in regions() plus Region skeleton in content(); drop the 'why beside the factory' internals. |
| What it costs the first paint, and what it does not | rewrite | Keep: factory not called on first paint so side effects run later, on another request; drop the rest. |
| The two triggers | keep | On load default vs whenVisible(); when to use each. |
| The skeleton | rewrite | Keep skeleton(height, lines) and skeleton() on non-deferred region throws; trim a11y details to one line. |
| When a region fails | keep | Load trigger contains failure with retry; whenVisible failure is uncontained, so prefer load for fallible work. |
| Polling a deferred region | rewrite | Keep one sentence: timers start after content arrives, nothing to configure. |
| Interactions worth knowing | rewrite | Keep table-in-region queryStringIdentifier() = region name and namespaced ?region[view]= link; drop upgrade history; table deferLoading() pointer. |
| Filament parity | drop | Pure parity comparison. |
| Deferring without a region | rewrite | Keep: Table::deferLoading() and container deferLoading() exist with links; drop mechanism preamble. |
| How it works | rewrite | Keep one paragraph: full responses withhold, content loads on visible/placeholder follow-up; drop X-Oriel-Loaded header internals. |
| Keys | keep | Deferred table uses its id, container needs key(), tab/step derive from label; missing or duplicate key throws LogicException. |
| What is refused | rewrite | Keep as a short 'Not supported' list (records() tables, nested in deferred region/container, modal/filter schemas, repeater/builder/wizard items, select create/edit forms); drop reasons. |
| Inside a form | rewrite | Keep supported containers, submit waits for arrival, server still validates all, example; drop the bulleted reactive/refusal internals to one line each. |
| Only inside a Page | rewrite | Keep one-line gotcha: envelope() called directly serializes deferred nodes eagerly. |
| Forward compatibility | drop | Wire 'withheld' prop detail belongs in the protocol appendix only. |
| Divergences from Filament v5 | drop | Parity talk plus ADR links. |

Gotchas that must survive: Region factory side effects run later, on a second request. whenVisible() failures are not contained and have no retry; prefer load trigger for fallible work. skeleton() on a non-deferred region throws at serialization. Table inside a region must set queryStringIdentifier() equal to the region name. Saved view link inside a region is ?region[view]=key. Deferred container with no key or duplicate keys throws LogicException. Deferred records() tables, tables/containers nested in deferred ones, modal and filter schemas, repeater/builder/wizard items, and select create/edit forms are not supported. Form submit waits until deferred containers arrive; server validates the whole schema regardless. Deferral only applies when a Page serializes; envelope() directly is eager. Deferred table in a region is pollable only after content arrives.

### `22-extra-attributes.md`

The extra*Attributes() setters (surfaces, replace vs merge, key collisions, errors) and the XSS security note on computed attribute names.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep escape-hatch purpose (test ids, data- attrs) and pointer to security note; drop Filament framing. |
| The surfaces | rewrite | Keep setter table and per-surface examples; drop 'Filament binds/where Filament...' asides and extraDropdownAttributes remark. |
| Replacing and merging | keep | Second call replaces; merge: true adds a layer; closures resolve once at serialization. |
| When your key collides with Oriel's own | rewrite | Keep: your key wins, class is added, renderer-owned data-oriel-* attributes win, overriding role/id/aria-*/disabled can break a11y; drop v5 Toggle/Textarea remark. |
| What Oriel refuses | rewrite | Keep throw cases: list instead of map, invalid names, Vue-reserved keys, bag with nothing to land on, closure asking for $record; drop modalClickThrough Filament remark. |
| What is not here yet | rewrite | One-line limitation: base extraAttributes() only on Action/ActionGroup; drop counts, ADR links and Filament list. |
| Security: your values are safe, your keys are not | keep | Names are unescaped; compute values only under data-/aria-, never names; record link href javascript: caveat; drop security-audit sink reference. |

Gotchas that must survive: extraAttributes(['data-flag']) is a list and throws; write ['data-flag' => true]. Calling a setter twice replaces; pass merge: true to add. Your key overrides Oriel's own (role, id, aria-*, disabled) but class is appended. Renderer-owned data-oriel-* hooks always win. extraInputAttributes() throws on pickers with no single input; use extraTriggerAttributes() for calendar button; native picker refuses the trigger bag. extraModalWindowAttributes()/extraModalOverlayAttributes() throw on an action with no modal; overlay bag lands on nothing with modalClickThrough(). Column/input/record-link bag closures cannot take $record (resolved once at serialization). Layout-column tables refuse header and cell bags. extraRecordLinkAttributes() lands on nothing without recordUrl(). Attribute names and values are not escaped: never compute attribute names; javascript: href in a record link bag runs on click. Base extraAttributes() only works on Action and ActionGroup.

### `23-exports.md`

ExportAction/ExportBulkAction: defining an Exporter with ExportColumns, wiring, queue/migration/routes requirements, download notifications, retention, testing.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep what the actions do; drop 'Filament v5's actions' framing. |
| Defining an exporter | keep | Exporter class, ExportColumn options, formula injection, getOptionsFormComponents/modifyQuery/getFormats hooks; drop '(Filament writes labels as typed)' and 'as in Filament'. |
| Adding the action | keep | headerActions/toolbarActions example, modal options, route registration for relation managers and custom pages; drop 'as Filament does' asides. |
| What the application provides | keep | Queue, batches table, migrations publish, polymorphicUserRelationship(), auth middleware, OrielExports::routes(). |
| When the files are ready | rewrite | Keep database notification with signed links, owner/ExportPolicy check, retention_days and model:prune; drop signature-no-expiry reasoning to one line. |
| Testing an exporter | keep | Exporter::test()->export() and Bus::fake()/assertChained() are user-facing testing. |
| Differences from Filament | rewrite | Drop comparison; keep as limitations: no select-all links in modal, csvDelimiter() on action not supported (set on exporter). |

Gotchas that must survive: Needs a working queue plus the job batches table (php artisan make:queue-batches-table); sync connection runs in-request. Publish and run oriel-migrations for the exports table. Export routes must sit behind auth; register OrielExports::routes() in same middleware group. Call Export::polymorphicUserRelationship() and switch migration to morphs('user') for multiple user models. Relation manager and custom pages need an explicit route (getUrl(..., 'export', ...) or Route::post calling ->export()). Call preventFormulaInjection() on user-input columns. Header labels always quoted-prefixed if they start with = + - @. Nothing deletes exports by default: set oriel.exports.retention_days and schedule model:prune. Set CSV delimiter on the exporter, not the action. Load aggregates when using Exporter::test().

### `24-imports.md`

ImportAction: defining an Importer with ImportColumns, hooks and record resolution, wiring routes, migrations, uploads, failed-rows notifications, events, testing.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep what the action does; drop 'Filament v5's action' framing. |
| Defining an importer | rewrite | Keep example, resolveRecord(), lifecycle hooks, RowImportFailedException, modifyQuery() scoping gotcha, enum()/numeric casting; split enum() and numeric casting into own subsections; drop 'as Filament does' asides. |
| Adding the action | keep | headerActions example, mapper behavior, maxRows/chunkSize/headerOffset/csvDelimiter/fileRules, relation manager route and three-route custom page registration. |
| What the application provides | keep | Queue, batches table, migrations, polymorphic user, OrielImports::routes(), 12 MB cap config, throttle and oriel:prune-uploads. |
| When the import finishes | keep | Notification severity, failed rows download, preventFormulaInjection(), soft-deleted rows need withTrashed(). |
| Events | keep | ImportStarted/ImportChunkProcessed/ImportCompleted with listener example. |
| Testing an importer | keep | Importer::test() assertions and Bus::assertBatched(). |
| Differences from Filament | drop | Parity talk; surviving numeric casting and enum behavior moves into Defining an importer. |

Gotchas that must survive: Default resolveRecord() matches the key across the whole model: override modifyQuery() to scope updates. Needs queue, batches table, and published migrations for imports and failed_import_rows. Import routes must be behind auth; OrielImports::routes(). Custom page needs three routes: submit, /upload, /example. Relation manager import needs the manager's route and parent key in options(); nested resources/managers of nested records have no import routes. 12 MB upload cap (oriel.imports.max_file_size, KB); put throttle on upload route; schedule oriel:prune-uploads. No policy check per row: authorize in resolveRecord() or a hook. Soft-deleted records are not found unless withTrashed(). Failed rows file is not formula-escaped unless preventFormulaInjection(). enum() blank cells pass (add required); int-backed enum rejects 1.5, 01, +1. Duplicate headers or non-text files are refused; use sensitive() to keep values out of the failed rows file. Numeric cells: $1,234.50 becomes 1234.5, 1e2 becomes 100. polymorphicUserRelationship() needed for multi-model users.

### `25-testing-schemas.md`

SchemaAssertions helpers for asserting a serialized node contains a component and carries state.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | States the node-based assertion idea and where assertions live. |
| Finding a component | keep | Addressing by name or key(), assertSchemaComponentExists/DoesNotExist with example. |
| Checking state | keep | assertSchemaStateSet and assertSchemaComponentStateNotSet with example. |
| Hidden components | keep | Invisible components are omitted from the node; hidden() fields still exist. |

Gotchas that must survive: Components without a name must have key() to be found. Not-visible components are absent from the node; use assertSchemaComponentDoesNotExist to prove it. hidden() fields remain on the node with their value. Assertions take the serialized node (->toNode()) as first argument.

### `26-the-wire-protocol.md`

Protocol versioning rules, the 40 reserved names table, a changelog (fused-group, BigInt support) and cross-origin request behavior.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | keep | Short intro of the protocol contract and page purpose. |
| The protocol is versioned and evolving | rewrite | Keep integer versioning, additive vs breaking rules, lockstep server/renderer releases; drop maintainer quote, ADR citations and pre-changelog breaking-change history. |
| Reserved names | keep | The 40-name table and seal description are the appendix core; drop ADR-ish framing and the 'not a freeze' sentence. |
| Changelog | keep | Appendix content users with custom renderers/packages need. |
| The fused-group node (protocol 1, additive) | keep | New node type, props, migration for older renderers. |
| Big integers under Inertia's preserve_big_integers (protocol 1, additive) | rewrite | Keep option behavior, version note and migration consequences; heavily condense, drop exhaustive failure enumeration. |
| What the schema declares | rewrite | Keep JSON schema declares 7 of the names; drop tests/ProtocolReservedNamesTest.php internals. |
| Requests to another origin | keep | No cookies/XSRF to other origins, proxy through own origin; visits still go through Inertia. |

Gotchas that must survive: Do not use reserved names (_key, regions, etc.) for form fields, page props or custom node props. Server and renderer must be released in lockstep; old renderers silently ignore withheld/_hiddenActions. fused-group needs a renderer that registers it, else fails loudly. preserve_big_integers: turn on only with the matching renderer and Inertia client; with it off, ints past 2^53 round. Requests to another origin carry no cookies or XSRF token: proxy through your own origin. Do not put an object with a $bigint key in a page prop.

### `releases/1.0.md`

Oriel 1.0 release notes by domain: promises, non-goals, shipped capabilities and refusals, security, internal records.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | rewrite | Keep one-line product description and release date; drop parity-inventory and ADR citation sentence. |
| What 1.0 promises | rewrite | Keep versioned protocol and optional peer-dependency libraries (EasyMDE, Tiptap, chart.js, vue-currency-input, noUiSlider, cropperjs); drop parity doctrine and ADR cites. |
| What 1.0 does not promise | rewrite | Keep as 'Not in 1.0': deferral inside repeater items/blocks, filtersFormSchema, CodeEditor, panel layer, relation manager gaps; drop inventory rows and refusal grounds. |
| Schemas and layout | rewrite | Keep list of components and features (hatch, defer, fields); strip ADRs and settled/refused jargon. |
| Forms and fields | rewrite | Keep field type list, select, repeater/builder, editors, wizard, reactive state, validation; strip ADRs and refusal/parity prose. |
| Tables | rewrite | Keep column, filter, sorting, search, grouping, reorder, saved views and action capabilities; strip ADRs, 'past v5' boasts and refusal inventory. |
| Actions and modals | rewrite | Keep capabilities list; strip ADRs and refusal talk. |
| Resources, pages and relation managers | rewrite | Keep Page, Resource, relation manager, nested resource capabilities; strip ADRs. |
| Infolists, widgets and notifications | rewrite | Keep entry types, widgets, notification features; keep user-facing refusals (no ViewEntry, no broadcast) as one-line limits. |
| Search, import and export | rewrite | Keep global search, import, export capabilities; strip ADRs. |
| Theming, localization, testing and the protocol | rewrite | Keep theming, configureUsing(), server-side strings, testing, protocol changelog; strip ADRs. |
| Security and authorization | rewrite | Keep policy-by-default handlers, escaped search wildcards, page size validation, XSRF stripping; drop 'stricter than v5' and audit refs. |
| Internal records | drop | Pure ADR process index with no user capability. |

Gotchas that must survive: Not in 1.0: CodeEditor, deferred loading inside repeater items/builder blocks, filtersFormSchema(), HasManyThrough/HasOneThrough relation managers, panel layer (nav, user menu, multi-tenancy). Charts, markdown editor, rich editor, currency, slider, image editor load optional peer dependencies the app must install if used. Handlers ask the model policy by default (resource/relation manager). Server and renderer ship in lockstep with protocol version 1.

### `releases/tag-gate.md`

Maintainer-only checklist for tagging v1.0.0 across three repos: CI state, Dependabot PRs, push/tag/publish steps and evidence.

| Section | Verdict | Grounds |
|---|---|---|
| (opening) | drop | Internal maintainer process, not user documentation. |
| State measured at the pushed heads | drop | Loop-internal CI measurements and commit SHAs. |
| The checklist | drop | Release runbook (push, tag, npm publish, Packagist) is maintainer-only, belongs outside the public site. |

