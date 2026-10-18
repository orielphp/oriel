# The Force audit: Oriel's inventory read against a live consumer

Dated 2026-08-17. This is the fifth election's bundle 1, a reading session with no build, and it is the first time this project has sized anything against a real application rather than against Filament's table of contents.

The subject is `~/Code/the-force`, the maintainer's company application (Award Force): Laravel 13, PHP 8.3, 1,171 Blade views, 701 Vue components, 65 PHP domain modules, 12,861 commits in the last twelve months. The instrument is `docs/filament-parity.md` (241 rows) and the ADRs.

The headline finding is not a gap. It is that Force already runs a server-driven UI system of its own, in its largest and second-hottest modules, and arrived independently at several of Oriel's own design decisions. What Force needs beyond that is concentrated in four mechanisms, two of which have no row in the inventory at all.

## Methodology

Force was READ ONLY. No file in it was written, no command was run inside it, no database was touched. `git status --porcelain` was empty at session start and at session end. This document, its corrections, and the election record are the session's only artifacts, and all three live in Oriel's repository.

Confidentiality: Force is production company code. This document cites file paths and pattern shapes. It carries no credentials, no environment values, no keys, no customer data, and no business logic beyond what naming a UI pattern requires.

**The frame** was elected by the maintainer at the opening checkpoint from three candidates: the Manage back office ordered by git heat, plus one entrant screen and one judge screen as calibration probes. Roughly twelve screens over the hottest 250 files. The two probes exist so the frame cannot presuppose its own answer, since a back-office-only read would confirm that a back-office toolkit fits a back office.

**The taxonomy** has eight classes rather than the seven originally proposed, because orientation found two clusters that did not fit: a real media stack (CKEditor 5, Pintura, Plupload, signature capture, video.js, Vimeo) and a computational tier (HyperFormula, leaderboard normalisation, live builder previews). Folding those into "forms" and "everything else" would have hidden the two places the inventory has least to say.

**Verdicts** are assigned per pattern, not per screen. Screens are evidence. Three disciplines from the standing rules govern them:

- **Rule 10.** The question is where the work happens and whether Oriel owns that seam, never whether a method could be named.
- **The manifest-not-shell test** (ADR-0052): a Force pattern that looks Panel-shaped is interrogated against three parts (does it render nothing, does it own no URL namespace, does it claim no navigation) rather than labelled by resemblance.
- **The granularity policy** (Methodology, 2026-08-17): a row is a capability and a method is an annotation on one. A Force pattern that maps to a member of an existing row is recorded against that row, not proposed as a new one. The exception is a pattern sitting on a seam Oriel does not own, or standing for a whole absent axis.

**The reading was fanned out** across six readers, one per surface cluster, each carrying the scouted context so none re-derived it. Every reader was bound by the read-only and confidentiality rules verbatim, was required to put a path behind every claim, and was required to name the command behind every negative. Every negative claim that carries verdict weight was then re-run personally with a positive control, so the command was seen to succeed rather than merely return nothing.

**This instrument is dated and correctable**, like the parity inventory beside it. Its claims about Force were true of the commit read on 2026-08-17 (`5b371aca4fd`). Force is under heavy active development, so a session executing against any verdict here re-verifies it rather than inheriting it.

## The substrate wall

This conditions everything below, so it comes first. Oriel cannot be adopted into Force today, and the reason is four prerequisites rather than any capability gap. Measured on both sides:

| Layer | Oriel requires | Force has | Gap |
| --- | --- | --- | --- |
| PHP | `^8.5` (`composer.json`) | `^8.3` | real |
| Laravel | `illuminate/contracts ^12.0\|\|^13.0` | `^13.0` | **none** |
| Transport | `@inertiajs/vue3 ^3`, a hard peer dependency | no Inertia in `composer.json` or `package.json` | real |
| View layer | `vue ^3.5` | `vue ^2.7.16` | real |
| CSS | Tailwind v4 (`@theme`, `@source`, `@custom-variant`) | Bootstrap `^3.4.1` plus Sass and PurgeCSS | real |

The Inertia coupling is not uniform, and the asymmetry decides what a partial adoption could salvage. `Envelope` implements `Arrayable` and `JsonSerializable` and carries no Inertia reference, so the PHP builders and the wire tree are transport agnostic. `Page`, `Effect`, notifications and the shared-prop plumbing are Inertia bound (`src/Page.php:124` calls `Inertia::render`), and `inertiajs/inertia-laravel` sits in `require-dev` rather than `require`. On the renderer side the coupling is deep rather than adapter thin: fourteen source files import `@inertiajs/vue3`, including `OrielTable.vue`, `OrielForm.vue`, `OrielModalHost.vue`, `OrielSelect.vue`, `OrielToaster.vue`, and the table-state, action, poll and errors composables.

So Force could consume `Envelope` JSON without Inertia, and would forfeit `Page`, the Effect channel, notifications and partial-reload regions, and would still need a renderer written from scratch, because Vue 2.7 cannot mount `@oriel/vue3`.

**This does not make the audit hypothetical.** The audit's question is which of Force's UI patterns Oriel's vocabulary can express, and that question re-points the roadmap whether or not a migration ever happens. The wall is recorded as a seam note, and it is deliberately not a verdict on any row.

One further seam, smaller and sharper. Force's shared component library mixes two authoring conventions on purpose: of 320 `.vue` files in `lib/components/`, 46 carry a companion `.controller.ts` under the prescribed controller pattern, and the remaining 274 are plain Options API left alone under an explicit "soft debt is not a rewrite reason" rule (`.claude/rules/frontend.md`). Anything plugging into this codebase has to sit beside both shapes rather than assume one.

## The finding: Force already runs an SDUI system

Two of Force's hottest surfaces are server-driven UI, hand rolled, and they converge on Oriel's design in ways nobody planned.

**The entry-form module is a node renderer.** A program manager builds a form definition, which is stored as normalised rows plus two JSON escape hatches (`options` and `configuration`). The server hands that definition to a Vue tree, and `resources/assets/js/src/modules/entry-form/Fields/Field.vue` dispatches on it with `<component :is="fieldTypes[field.type]">` against a registry exported from `resources/assets/js/src/lib/components/Fields/index.js`. That is Oriel's architecture exactly: a `type` discriminator resolved through a client registry to an adapter. The same `EntryForm.vue` tree renders both the builder and the entrant's form, switched by a `configure` prop.

**Every list in the application is one table abstraction.** `Platform\Search\Columnator`, from the first-party `awardforce/platform` package, backs the Entries list, the Users list, organisation members, score sets, assignments, rounds, the leaderboard, the downloads centre, and the list mode of the judge's queue. Its `Column` interface is `title()`, `name()`, `field()`, `value($record)`, `html($record)`, `sortable()`, `visible()`, `fixed()`, `priority()`, `styles()`, `tooltip()`, `footer()`. Nine of those twelve map onto Oriel rows that already read `full`.

Two of the remaining three are worth naming precisely. `fixed()` pins a column to the start edge, which is the exact name and the exact behaviour of an Oriel extension that the parity row for `reorderableColumns()` describes as having no Filament equivalent. An independent consumer reached the same method under the same name. And `priority()` drives responsive column collapse, for which Oriel has no counterpart, the *Responsive table layout* row reading `missing`.

## The map

### 1. Tables and record lists

**What Force does.** One server-rendered table framework, described above, wrapped by `resources/views/search/datatable.blade.php`. A jQuery DataTables instance is mounted over the server markup with `bPaginate`, `searching` and `bSort` all disabled, so DataTables contributes only column drag-reorder and responsive collapse, never table logic. Filtering is a slide-out tray (`resources/views/search/filtertron/filtertron-search.blade.php`) that is a plain GET form, so filter state lives in the query string and is applied server side. Sorting is plain anchor links writing `?order=&dir=&page=1`. Pagination offers 10, 25, 50 and 100 with first, previous, numbered, next and last links plus a summary line. Selection is checkbox based and page scoped. Bulk actions number roughly fifteen on Entries, each a small Vue component rendered into a `portal-vue` target that posts the selected ids to a dedicated route. Row actions are an overflow dropdown built by an `ActionOverflow` column. Column visibility and order persist server side through `search.columns.save`, keyed per area.

**Verdict: EXPRESSIBLE TODAY**, for the whole of the above except four members. The rows carrying it: *Row-level actions*, *Toolbar/table-level actions*, *ActionGroup for row actions*, *Bulk action plus simple action() callback*, *Bulk action with modal form*, *Grouped bulk actions*, *Selection enabled by presence of a bulk action*, *Selection persists across pagination*, *Basic select filter*, *TernaryFilter*, *Custom Filter with arbitrary query closure*, *Column sortable() flag*, *Default sort*, *Global search across searchable columns*, *Pagination page-size options*, *label()*, *Dot-path / nested column keys*, *formatStateUsing()*, *badge()/color()*, *url()/action()*, *alignment()*, *tooltip()*, *toggleable()*, *reorderableColumns()*, *ImageColumn*, *IconColumn*, *summarizers / aggregates*. A demo-shaped proof would be cheap here, and mostly already exists in the playground.

The column types Force actually uses map without reshaping: selection markers, an action overflow, thumbnails and profile photos (`ImageColumn`), status and moderation labels (`badge()`/`color()`), entry links (`url()`), a star toggle (per-cell `action()` or `ToggleColumn`), and a roles list.

**NEAR-MISSES**, four, each with a size and what would falsify it:

- **Relationship aggregate columns**, five columns named in live use (`FilesCount`, `ContributorCount`, `CollaboratorsCount`, `TotalMemberships`, `TotalScoreColumn`). Row status `missing`, currently unplaced at M. Falsifier: M holds if the aggregate rides the existing column serialization as a computed select; it becomes L if it has to compose with the ADR-0034 summary footer's single combined select. **SHIPPED 2026-09-19 (ADR-0084) at S, and BOTH halves of this bullet were corrected by building it.** The falsifier discharged NEGATIVE by executed SQL rather than by reading, so the L branch is closed. And the demand is far smaller than this line says. It is not five in one table: four are registered by `ManageEntriesColumnator.php:182-189` and `TotalMemberships` by a different table's `UserSearchColumnator`. Worse, only ONE of the five is a relationship aggregate of the kind v5's `counts()`/`avg()` express — `CollaboratorsCountFilter.php:15` uses `withCount(['collaborators' => closure])`, which is v5's array-with-closure form one for one. `FilesCount` has a null `field()` and is filled by a post-query batch enhancer; `TotalScoreColumn` is a `selectRaw` average over a join with a conditional formula v5's `avg()` cannot express; `TotalMemberships` is a PHP `->count()` over an external repository result; and `ContributorCount` reads an attribute with NO producer anywhere under `app/`, confirmed against a positive control in the same scope that finds the collaborators one. The row was still a genuine v5 parity gap and it shipped; the consumer behind it is one column.
- **`priority()` responsive collapse.** Row *Responsive table layout*, `missing`. The `<th>` half is already inside elected bundle 4 (M). Falsifier: bundle 4's size rests on the ADR-0025 column manager and the ADR-0034 summary footer not needing group-aware colspan.
- **`extremePaginationLinks()`.** Force renders first and last links. Row *Pagination modes and extreme links*, `missing`, in contention at M. The extreme-links half alone is S. Falsifier: S holds only if it is a pager-chrome flag; the cursor and simple modes in the same row are the M.
- **Server-side persistence of column visibility and order.** Oriel persists to localStorage as a recorded ADR-0025 divergence, deliberately keeping personal chrome out of the URL and off the wire. Force posts it to the server, keyed per area. This is demand for the other side of a decided divergence, so it is a decision to revisit rather than a gap, sized S as an opt-in second backend. Falsifier: S holds if the persistence target is a strategy behind the existing key derivation; it is M if the hidden-column set then has to reach the server on every search request, which is the exact consequence the ADR-0039 divergence declined to pay.

**Absent from the inventory entirely: Saved Views.** Every list in Force offers named, saved, re-selectable filter sets, with a shortcuts bar and CRUD. This is not the `rejected` *Persist filters/search/sort/page in session* row, and the distinction matters: session persistence is an invisible second source of truth for the same values, whereas a saved view is a named, addressable, shareable configuration that resolves to a URL and therefore agrees with URL-is-state rather than fighting it. There is no row for it. See the slate, cluster D.

### 2. Forms and fields

**What Force does.** Twenty-two field types, enumerated in `app/Modules/Forms/Fields/Services/FieldType.php`, with availability gated per resource and per form type by an explicit matrix in the same file. Per-field configuration covers multilingual label, hint and help text, access flags, required, type-specific options, category scoping, file-type allow lists, a data-protection level, and conditional visibility. Conditional logic is stored declaratively (trigger field, one of sixteen operators, a value, and show or hide) and implemented twice: once in JavaScript at `lib/store/modules/entry-form/conditions.js` and once in PHP at `app/Modules/Forms/Fields/Http/Validation/ConditionalFieldValidator.php`, whose `VisibleFields` consumers exclude a hidden field from what the server sends. Validation is authoritative on the server and returns Laravel errors keyed by dotted paths including nested indices, which the client parses back into a per-field bag rendered per field, per tab, and per page. Layout is a strip of reorderable tabs over a fixed vocabulary of tab types, not nestable, with no column primitive.

**Verdict: EXPRESSIBLE TODAY** for thirteen of the twenty-two types (`text`, `textarea`, `numeric`, `email`, `url`, `date`, `datetime`, `time`, `checkbox`, `checkboxlist`, `radio`, `drop-down-list`, `file`) against the shipped field rows, plus `content` against the `oriel-only` *Text / Badge display components* and *Heading component* rows, plus `table` against `Repeater::table()` (ADR-0064).

Three structural pieces map cleanly and are worth stating because they are the expensive parts:

- **Conditional visibility** is `visible()`/`hidden()` with `$get` over the ADR-0048 round trip, and ADR-0017 D3 already omits an invisible component from the wire, which is precisely what Force's server-side `VisibleFields` classes exist to do. A stored declarative condition compiles to the closure. Oriel would implement the operator set once where Force implements it twice, and the two Force copies are already noted in its own code as differing on operand handling.
- **Validation ownership** is an exact philosophical match. ADR-0005 makes the FormRequest the single authority and refuses field-level `rules()`; Force does the same thing and treats the client rules as UI affordances.
- **Per-tab error surfacing** matches an Oriel divergence rather than v5. ADR-0032's Tabs mark every erroring tab where v5 marks none.

**NEAR-MISSES:**

- **Four field types with no Oriel row and no v5 equivalent**: `phone` (intl-tel-input, `lib/components/Fields/PhoneField.vue`), `currency` (`CurrencyField.vue`, plus inline and table-cell variants), `address` (`AddressField.vue` with a Google Places adapter, among the hottest files in the repo), and `country`. These are new rows rather than status changes, because the inventory is built from v5's table of contents and v5 has none of them. Sizes: `country` S, `currency` S, `phone` M, `address` M. Falsifiers: `phone` is S if a bounded pattern plus a country `Select` is acceptable and M only if intl-tel-input must be vendored, which is a standing-rule-2 decision; `address` is L rather than M if geocoding is in scope rather than a plain compound field.
- **Per-step save, distinct from per-step validate.** Force's "Save and Next" persists the tab before advancing, and a background autosave runs once an entry exists. Oriel's wizard gates a step with a Precognition validate-only request that deliberately never runs the controller (ADR-0041). Save-as-draft has no row. See the slate, cluster A.
- **File constraints beyond the shipped set**: image dimension bounds and minimum and maximum video length, both per field. `FileUpload` carries `acceptedFileTypes`, `maxSize`, `minSize` and `image()`. S, additive on a shipped field. Falsifier: S holds while the constraint is declared and enforced by the app's own upload route, which is where ADR-0042 already puts the write; it is M if the renderer must measure media client side before upload to give the reader feedback, which is what Force does.
- **`Slider` has a live consumer.** Force's scoring criteria offer four control types and `slider` is one of them (`ScoringControlSlider`). The *Slider* row is `missing` and is already elected as bundle 5b at M, sized on the finding that reka-ui ships the primitive as an installed transitive dependency.

**OUT OF SCOPE:** `formula`, `lookup` and `ai` are domain features, not UI vocabulary. See class 8.

### 3. Modals and multi-step flows

**What Force does.** Three layers over one Bootstrap 3 base modal from the private `vue-bootstrap` package, imported at 181 sites: a `ModalWrapper` plus `useModal()` composable for controller-pattern components, two generic confirmation components (`ConfirmationModal.vue` at 20 sites, teleporting through `portal-vue` to escape ancestor z-index; `ConfirmationSimpleModal.vue` at 5), and a legacy jQuery `Dialog` path for un-migrated screens. Nested modals are supported and used (`CartModal.vue`, `FormsList.vue`, `CollaboratorsListModal.vue`). There is one shared visual stepper, `Shared/Steps.vue`, with exactly one consumer.

**Verdict: EXPRESSIBLE TODAY.** Rows: *Basic clickable action*, *Confirmation modal*, *Modal heading/description/submit-cancel labels*, *Inline form fields inside the modal*, *Modal width via shared tokens*, *Arbitrary custom modal body* (as schema), *Extra modal footer actions*, *Close ancestor modal on nested action*, *Disable close-on-backdrop*, *Group actions into a dropdown*, *Multi-step modal*, *Prefill form before opening*. Oriel's modal stack has been id-scoped and nestable since ADR-0018 D4 and its A1 amendment, which is the capability Force reaches for with `portal-vue`.

One pattern needs a reshape rather than a port: the score-matrix modal fetches server-rendered HTML and injects it. ADR-0040 M2 made `modalContent()` an array of ordinary schema nodes deliberately, so the Oriel spelling is a Table node in the modal body. That says the same thing without an escape hatch, and the parity row records the reframing.

**Notable absence, and it corroborates a recorded Oriel note.** Force has no slide-over, drawer, or off-canvas panel anywhere, verified personally (`rg -il 'slide-?over|off-?canvas|drawer' resources/assets/js/src resources/views` returns nothing, against 312 files matching `modal` as the positive control). Its one sliding surface is the filter tray, whose animation is jQuery class toggling over CSS. Oriel shipped `slideOver()` in ADR-0040 M1, and `CanOpenModal.php:79-81` already records `slideOverPosition()` as unported for want of demand. This consumer supplies no demand for either.

### 4. Dashboards, reporting and exports

**What Force does.** Force abandoned its own widget dashboard. `/dashboard` now serves a third-party embedded-analytics product, with Award Force minting a scoped token, supplying filter variables and a client context, and rendering a web component (`app/Modules/NewDashboard/Clients/Embeddable.php`, `resources/views/components/dashboards/embeddable.blade.php`). The Blade-widget dashboard is demoted to an unlinked `/dashboard-legacy`, and the heat confirms which line is alive: 44 commits to `NewDashboard` in six months against 2 to `Dashboard`. Where charts do exist, in the legacy dashboard, the full `{labels, datasets}` shape is assembled server side in PHP view classes and the JavaScript only calls `new Chart()`.

Exports are one macro reused across Orders, Entries, Users and the report drill-down. The dropdown lists preset and custom layouts, each row offering an Excel link and a CSV link, so format is chosen by which link is clicked. Custom layouts are built in a drag-and-drop column mapper (`DraggableColumns.vue` with add, remove, clear-all and add-all, paired with `ColumnSelector.vue` for search-and-insert at a position) and persisted as named, reusable layouts. Exports are queued, completion broadcasts `download.ready`, and finished files collect in a downloads centre built on the shared datatable, with expiry.

**Verdict on dashboards: EXPRESSIBLE TODAY**, and simultaneously LOW DEMAND from this consumer. ADR-0059's `stat` and `chart` nodes plus the three zero-node compositions cover every legacy widget type Force had (stat tiles, tables, line and pie charts, link cards). The chart shape is an exact match: Oriel's `options()` takes an array where v5 takes `RawJs`, and Force likewise builds its config server side. Two things are worth recording. Force's `<canvas>` carries no `aria` or `role` and has no data-table fallback, so the long-description disclosure ADR-0059 added past v5 addresses a defect this consumer actually has. And the consumer's own answer to dashboards was to buy rather than build, which is demand evidence about where further widget investment pays, not a defect in the ADR.

**Verdict on exports: NEAR-MISS, and it validates an unelected rejection while sizing its carve-out.** The fifth election presented a rejection sweep arguing that ImportAction/ExportAction is "~1,539 lines of queue, Eloquent and CSV machinery that is ordinary Laravel, with only its column-mapper a real gap". It was not elected, so the row stays `missing`. Force confirms both halves independently: the machinery is ordinary Laravel (its own queued job, Spatie SimpleExcel and OpenSpout, a broadcast, a downloads list on the shared table), and the column mapper is exactly the piece Force built and reuses everywhere. Force's version is richer than v5's per-export modal, because the mapping is a persisted, named, reusable layout. Size M for the mapper alone, on the ADR-0043 Repeater machinery plus a `Select` per row. Falsifier: M holds if a layout is an ordinary record the application owns and Oriel only draws the editor; it is L if Oriel is expected to own the export execution, which is the part the rejection correctly calls ordinary Laravel.

**Also: `laravel-echo` is absent.** Force drives Reverb through raw `pusher-js` in three files. See the corrections section.

### 5. Navigation and shell

**What Force does.** Two top-level Blade shells. Across a PJAX navigation the header, the context menu, the main menu sidebar, the footer and the filter tray all persist, and only `#vue-root` inside `#pjaxContainer` is replaced. `Composer.loadModule()` destroys the previous Vue root and mounts a fresh one per route. Navigation itself is PHP built: `app/Modules/Menu/MainMenu.php` lists seventeen top-level items, a generator resolves the session-backed context, and `ContextCollection` supplies the four audiences. The settings area is a second, two-level PHP-built sidebar of eleven categories over roughly fifty items. Breadcrumbs are server-rendered and double as the page heading.

**Verdict: OUT OF SCOPE**, covered by the `rejected` rows *Panel builder (multi-panel)*, *Navigation/sidebar*, and *User menu / plugins*.

**The manifest-not-shell test was applied rather than assumed**, because this is exactly the shape ADR-0052 warns about. Force's menu system is PHP classes producing a link tree, which superficially resembles the global-search registry that passed the test. It fails two of the three parts: it renders (a sidebar, a header strip, a context switcher and a settings tree), and it claims navigation. It owns no URL namespace, which is the one part it passes. Two of three failed means it is genuinely the rejected shell rather than a separable manifest. The context switcher confirms it from the other side: selecting a context does a `PUT` and then a hard `window.location` redirect, which is shell state changing out of band from any page.

Force therefore keeps its own shell under any adoption story, which is precisely the division of responsibility the Panel rejection describes, where Inertia's persistent Vue layout owns the shell and Oriel owns what renders inside it.

### 6. Notifications

**What Force does.** Two independent channels. Toastr through a typed wrapper at 105 call sites, including a convention where an ajax response body's `error`, `warning`, `info` or `success` key becomes a toast. Separately a server session flash rendered inline as a Blade alert banner by five controllers, with nothing bridging it into a toast. There is no in-app notification centre and no bell: `app/Modules/Notifications/` is a manager-configured email and SMS trigger system, and the only header badge is a third-party product-updates widget. Real-time is genuinely wired, through raw `pusher-js` rather than Echo, binding roughly twelve named server events to toasts, PJAX partial refreshes and DOM toggles, plus a typed composable used for a live collaboration dialog in the entry form.

**Verdict: EXPRESSIBLE TODAY** for the toast channel. Rows: *Flash/toast*, *Persistent / non-dismissing*, *Custom icon*, *Icon color*, *Custom/predictable ID*, *Notification actions*, *Global default configuration*. Oriel's flash-to-Inertia-prop-to-vue-sonner path is the same shape as Force's flash-plus-toastr path, and Oriel's ajax-response classification is ADR-0035 Part B.

**OUT OF SCOPE, and both rejections are corroborated by construction rather than by argument:**

- The `rejected` *Notification bell in the app shell* row says a bell lives in the application shell, outside any envelope. Force has no bell at all, and the one badge it does have is a third-party widget in its own shell.
- The `rejected` *Real-time / broadcast* row says a persistent websocket client outliving the page lifecycle is an app-level concern. Force has exactly that, in `common/broadcast.js`, living outside any page and binding server events to toasts. The consumer built it where the rejection said it belongs, which is the strongest form of confirmation this audit can offer.

### 7. Rich and media inputs

**What Force does.** A wrapper per concern in the shared library: CKEditor 5 behind `TextEditor.vue` at 21 sites; Pintura for avatar cropping, notably not centralised; a `Uploader` whose transport is chunked, signed, direct-to-S3 through Plupload, with credential refresh mid-upload for long transfers; signature capture with draw, type and upload modes; video.js and a Vimeo player; a vanilla-JS lightbox shim; a colour picker; intl-tel-input; a currency input; and a Google Places adapter behind the address field.

**Verdict: MIXED, and this is the class where Oriel has least to say.**

EXPRESSIBLE TODAY: rich text against *RichEditor* (`partial`, Tiptap) and *MarkdownEditor*; the colour picker against *ColorPicker* (`full`).

NEAR-MISS: the upload transport. Oriel's `FileUpload` is `partial`, and its own row already names what is missing on this seam. Force's uploads are chunked and direct-to-cloud with a refreshable signed policy, which is precisely the pair ADR-0042 deferred with their own blockers. Size L, and the falsifier is whether the signed-policy refresh can live entirely in the application's upload route, in which case the renderer's half is M.

OUT OF SCOPE, though not by an existing rejection: Pintura, video players, the lightbox and Google Places are third-party widget integrations. Oriel's answer to these is documented and is per node rather than per page: `docs/advanced/extending.mdx` records `createDefaultRegistry({'acme:stat-card': StatCard})` with a reserved vendor namespace, and `Component::type()` is abstract with no whitelist, so an application serializes its own node type and registers its own adapter. That is the honest verdict here, and it is the same hatch the `rejected` *Custom Blade/view escape hatch* row points at.

### 8. Bespoke and computational

**What Force does.** HyperFormula backs the formula field on both sides: in the browser as a single-cell sheet re-evaluating reactively against other fields' live values, and on the server through a Node subprocess for batch recalculation, with a depth guard. A leaderboard recalculation is an async job with a polling status banner. A live preview in the scoring-criterion builder re-renders the real control from in-progress configuration. A random-assignment summary computes client side as selections change. A visual theme editor uses `vue-draggable-resizable` as a genuine layout canvas. There is a home-grown product-tour engine and an inline quick-triage panel for list rows.

**Verdict: OUT OF SCOPE as domain features**, with two exceptions worth pulling out because they are mechanism rather than domain:

- **The live builder preview** and the **random-assignment summary** are both "recompute a rendered fragment from in-progress form state", which is what the ADR-0048 round trip does. Expressible, and nothing in the inventory says so.
- **The quick-triage panel** (act on a list row without opening the record) is row actions plus a modal schema, already `full`.

The formula engine itself is a dependency decision of the standing-rule-2 kind, and nothing suggests Oriel should take it.

## The Force-informed slate

The near-misses clustered by mechanism. The clustering disagreed with the per-pattern filing twice, which is the same thing the fifth election's own slate preparation found.

### Cluster A. Non-navigating writes outside a table (M)

The strongest signal in the audit, and the only one with four independent consumers: the settings toggle that saves on change, the entry-form's per-tab save and background autosave, the judging screen's autosave on Next and Previous, and the checkout's discount-code apply. All four write without navigating, and none of them is in a table. **CORRECTED 2026-08-19 (ADR-0068), by reading the consumers rather than this list:** they are not four shapes of one size. THREE of the four post their WHOLE form, so the characterisation of the entry form's per-tab save as "a named SUBSET of a form" is falsified — `entry-form-api/actions.js:97-133` posts every entry value, with `entrytab` travelling as a hint; the judging screen serializes the entire `form.autosave` (`lib/autosaver.js:166-192`); and the checkout serializes the whole cart form (`CartForm.controller.ts:12-38`). Only the settings toggle is field-shaped (`AIToolsSettings.controller.ts:23-49`). That measurement is what made the FORM rather than the field the unit ADR-0068 built on.

**CORRECTED 2026-08-19 (ADR-0068): TWO, not one.** The ADR-0055 D4 record reorder is a second non-navigating mutation, and `../oriel-vue3/src/lib/recordReorder.ts:5` says so in its own docblock: "Oriel's SECOND non-navigating mutating request, after the ADR-0033 cell edit whose shape it copies exactly." It has its own boundary twin, `validateReorder()`. This is not a pedantic count: the `validateEdit()`/`validateReorder()` pattern being proven TWICE is part of why cluster A executed at M rather than L, since the bundle was its third consumer rather than its second. Uploads are a third non-visit write, though a staged one. The sentence below is left as written, with this correction above it.

Oriel has exactly one non-navigating mutation, ADR-0033's cell edit, and it is Column-only: `updateStateUsing()` lives on a Column, and the endpoint, the boundary (`validateEdit()`) and the client transport are all table shaped. The seam itself is general, though: `lib/nonVisit.ts` is the sanctioned network module and ADR-0035 Part B is the shared failure classification.

Size M. Falsifier: M holds if a form-field-level write reuses the cell-edit endpoint shape and the existing non-visit seam, with the app owning the route as it already does. It becomes L if it needs its own wire channel, or if the answer has to reconcile with `Form`'s posted-state model rather than sitting beside it.

**Rule 6 applies with force here.** This is a write behind CSRF, and both Pest layers run inside Laravel's testing exemption, so neither can prove it. ADR-0033's cell edit shipped green while returning 419 on every real click. Any execution of this cluster owes live verification, recorded with the feature.

### Cluster B. Field types outside v5's vocabulary (S to M each)

`country` (S), `currency` (S), `phone` (M), `address` (M). New rows rather than status changes, because the inventory is v5's table of contents and v5 has none of them. This is the cluster that most directly delivers the premise of electing this session: it is invisible to every count in the parity document and would never have been proposed by reading Filament.

Falsifiers are per member and are given in class 2 above. The cluster's own falsifier is the shared one: all four are leaf fields on the ADR-0027 contract, so if any of them turns out to own subtree state (a compound address that submits a structured object is the candidate) it joins the compound-field family and is sized against that instead.

### Cluster C. Saved, named, reusable configurations (M)

Two consumers, and neither has a row: Saved Views on every list, and named export layouts reused across four areas.

These are one mechanism. Both store a named configuration, both are re-selectable from a control beside the thing they configure, and both are shareable rather than personal. Crucially neither is the `rejected` session-persistence row, and the distinction is worth stating because the resemblance is close enough to bury it: session persistence is an invisible second source of truth for the same values, while a saved view is an explicit named object that resolves to a URL. It agrees with URL-is-state rather than fighting it.

Size M. Falsifier: M holds if a saved view is a stored query string plus a label, owned by the application, with Oriel drawing the selector and the save affordance. It is L if a saved view must survive schema drift, since a stored filter naming a column that no longer exists needs a reconciliation rule, and that rule is a design decision rather than a port.

### Cluster D. Deferred, lazy and polled regions (M)

Three consumers: the judge dashboard's per-card statistics fetch, the domain-settings status poll with backoff, and the leaderboard recalculation poll.

Oriel has the pieces in three places and no single answer. `poll()` exists on widget nodes with four client stop conditions (ADR-0059 D2). `Effect::refresh($region)` reloads one region (ADR-0039). *Deferred regions* is FILED and unbuilt, and its own filing names the missing half precisely: the skeleton wire contract, meaning a placeholder shape, a size hint, and an accessible busy state. *Widget lazy loading* is a separate `missing` row.

Size M. Falsifier: M holds if the region is the right unit. Force's judge dashboard defers per card, and a card is a node inside a region, so if per-node deferral is required then the unit is wrong and this is L. That question is answerable cheaply by reading whether Force's cards could be regions.

### Cluster E. Responsive column behaviour (M, already partly elected)

`priority()` collapse plus the grid-versus-list toggle. The `<th>` half sits inside elected bundle 4 already. The grid half is `full` today through columns-layout mode. What is genuinely open is the `<td>` half and `stackedOnMobile()`, the latter in contention at L as a whole new rendering mode.

### Cluster F. Record-to-record navigation inside a filtered set (S/M)

One consumer, no row, and Oriel owns the seam. The judging screen's Next and Previous thread a search token so movement stays inside the active filter. `filteredQuery()` and `matchingKeys()` are exactly the resolution this needs.

Size S/M. Falsifier: S if an offset into the filtered query is enough; M if it needs cursor semantics to stay stable while the underlying set changes under an active edit, which is the case a judging queue actually produces.

### Singletons worth filing

- **`Slider`**, already elected bundle 5b, now with a named consumer.
- **Relationship aggregate columns**, five columns named across two tables, of which one is a true relationship aggregate. **SHIPPED 2026-09-19 (ADR-0084).**
- **`extremePaginationLinks()`**, in use, S as a pager-chrome flag.
- **Server-side column-state persistence**, demand for the other side of the ADR-0025 divergence. **CLOSED 2026-08-21 and RE-CONFIRMED CLOSED 2026-09-19 (ADR-0084).** The ADR-0025 amendment ships it by name as a saved view's own `{order, hidden}` payload key, and the pin is on v5's side: v5.8.2 has no column store beyond the session and no author seam for one, zero driver hits across `packages/tables/src` against a sibling control of four `session()` calls in the same file. It was never a parity gap in either direction.
- **Image dimension and video length constraints** on `FileUpload`, S.

## What Force validates

Recorded because a consumer confirming a decision is evidence of the same kind as a consumer contradicting one, and this project has spent five elections without any.

- **`fixed()`**, an Oriel extension with no Filament equivalent, exists independently in Force under the same name with the same behaviour.
- **The broadcast rejection** is confirmed by construction: Force built the app-level websocket client exactly where the rejection says it belongs.
- **The notification-bell rejection** is confirmed the same way: no bell, and the only badge is a third-party widget in Force's own shell.
- **The Panel and navigation rejections** hold under the manifest-not-shell test, applied rather than assumed.
- **FormRequest as the single validation authority** (ADR-0005) is Force's own architecture.
- **Marking every erroring tab** (ADR-0032, past v5) is what Force independently does.
- **Chart accessibility past v5** (ADR-0059's data-table disclosure) addresses a defect Force's own canvases have.
- **URL-is-state** is Force's model for filters, sort and pagination.
- **Server-built chart config**, an array rather than `RawJs`, is Force's model too.

## Where Oriel already exceeds this consumer

Stated so the roadmap does not spend on things this consumer does not want.

- **Select-all-matching across pages** (ADR-0022). Force is page-scoped only.
- **Per-column search** (ADR-0051). Force has one global keyword box.
- **The `all` page size** (ADR-0055 D2). Force offers 10, 25, 50, 100.
- **Tab state in the URL** (`persistTabInQueryString()`). Force renders every panel and toggles with `v-show`, with no URL state.
- **One conditional-visibility implementation** instead of Force's two, which its own code already notes are diverging.
- **`slideOver()`**. Force has none, anywhere.

## Coverage statement

**What the frame read.** The Manage back office ordered by git heat, plus two probes: the Entries list, the Users list, the entry-form builder and one entrant submission screen, judging setup with score sets and scoring criteria and judge assignment, one judge scoring screen, organisations and members, the settings surface including the theme editor, payments and billing, dashboards and reporting and exports, and the cross-cutting shared library covering modals, shell, notifications, media inputs and the bespoke tier. Roughly twelve screens and the 250 hottest files, across eight pattern classes.

**What it did not read.** Most of the application. Specifically: the Guest and public surfaces entirely (gallery, cart, ecommerce checkout beyond its form patterns, the public entry gallery); the entrant experience in depth, which was probed once and has 92 entry routes behind it; the judge experience in depth, probed once; grants, grant reports, contracts, funding and allocations; content blocks and interface text; integrations, webhooks, the API surface and the Kessel control plane; imports; broadcasts and the notification trigger system as a configuration surface; audit and deletion logs; and roughly fifty of the 65 PHP modules. The `locale.php` SEO route mirrors were not examined. No screen was read in a browser; every finding is from source.

**What a second session would take.** Three things, in the order they would pay:

1. **The entrant and judge experiences properly**, since they are two of the four audiences and both were probed rather than read. The entrant side in particular is where Force's volume is, and the frame's own bias is that a back-office toolkit was measured against a back office.
2. **The public and ecommerce surfaces**, which are the ones most likely to want vocabulary Oriel does not have, and which would test whether the four missing field types are the whole of cluster B or just its visible edge.
3. **A second pass over the shared library specifically for the compound and validation families**, since `lib/components/Fields/` carries its own client-side rule framework and a `TableField` family with configurators, and this audit read their shapes rather than their contracts.

A fourth, cheaper item: a demo-shaped proof in the playground of the Entries list rebuilt from Oriel builders, which would convert the largest EXPRESSIBLE verdict in this document from an argument into an artifact.

## Amendment 2026-08-27 (the seventh election session): clusters B, E and F re-verified at Force's current HEAD

The re-read note at the top of this document says a session executing against any verdict here re-verifies it rather than inheriting it. The seventh election's slate prepared three of these clusters as bundle anchors, so all three were re-verified before being offered, read only, with Force left on the branch and commit it was already on (`security/gallery-manager-bypass`, `5396c1e12ed`).

**The decay is large, which is the first thing worth recording.** `5b371aca4fd`, the commit this instrument was written against, is still an ancestor of Force's HEAD, and **571 commits and 469 files (+12,528/−2,895 lines) separate them**. Two of the three clusters changed under that, and in both cases the change was to a claim this document had explicitly flagged as the one to check.

**Cluster B: three sizes hold, and `address` moved because the cluster's OWN shared falsifier fired.** `country` holds at S and `currency` at S, both scalar (`CountryField.vue:39` calls `onInput(selected)` with a single string). `phone` holds at M, still vendoring `intl-tel-input` and still scalar (`PhoneField.vue:199` calls `onInput(this.fullNumber)`, one string). **`address` is no longer a leaf field.** `AddressField.vue:104-108` emits seven bracketed hidden inputs (`${name}[street]`, `[city]`, `[region]`, `[postcode]`, `[country]`, and two more), and the server agrees independently: `app/Modules/Forms/FieldValues/Values/Address.php:12` declares `PARTS = ['street', 'city', 'region', 'postcode', 'country', 'country_code', 'place_id']`, and `app/Modules/Forms/Fields/Http/Validation/AddressValidator.php` validates per part with per part length caps and a `REQUIRED_PARTS` list at `:25`. It submits a structured object, so by this cluster's own words it "joins the compound-field family and is sized against that instead" rather than sitting in the S to M leaf range. The falsifier was written naming this exact member as the candidate, and it was right.

**Cluster E: citations hold, the size holds at M, and the L escalation is RETIRED rather than resized.** The `<th>` half is still `head.blade.php:4` (`data-priority`), the `<td>` half still carries no priority or responsive markup at all (`row.blade.php:7`), and the grid versus list toggle is still an explicit reader control rather than a breakpoint (`Shared/Judging/EntryListLayout.vue`). Force gets its column hiding from DataTables Responsive acting on the DOM (`lib/datatable.js`, `lib/components/DataTable.vue`, `responsive: true`), which is why an Oriel native renderer must build that half itself. **`stackedOnMobile()` has no Force consumer**: a case insensitive search for `stacked` across `resources/assets/js/src` and `resources/views` returns zero hits, against a positive control in the same scope that succeeds. Force's mobile behaviour is the DataTables `dtr-inline` child row expansion, meaning columns collapse into an in-row detail list and the table never restructures into stacked cards. So the "in contention at L as a whole new rendering mode" note is not a size risk on this cluster at all; it is a capability no measured consumer asks for, and it should be weighed on Filament parity grounds alone.

**Cluster F: the size holds at S, and "one consumer, no row" is FALSE.** The mechanism citation holds and is more specific than filed: `NextPrevious::next()`/`previous()` (`app/Library/Search/NextPrevious.php:25-63`) parses a token as `<hash>-<page>` and re-runs the stored filter fresh at `page = N ± 1, per_page = 1` (`app/Library/Search/Linker.php:21-27` mints the token from the filter INPUT, `:40-47` reloads it). That is a pure offset into a live re-executed filtered query, with no record identity cursor anywhere, so the falsifier's S branch is literally what Force shipped. **But there are five production consumers of one shared class, not one**: `JudgingController.php:226`, `GalleryController.php:121`, `QualifyingController.php:138`, `TopPickController.php:163` and `VotingController.php:154`, verified by command with a positive control in the same scope, and `routes/web.php` pairs each of gallery, judging, qualifying, top pick and voting with both a direct and a slideshow next/previous route. **This corrects the framing and not only the number**: a mechanism five controllers already share is proven reuse, which strengthens the case for building it rather than weakening it. One further finding belongs with the size: because the offset re-executes a live query, an edit that reorders the set mid session can silently skip or repeat a record, and Force's only recovery path (`NextPrevious.php:114-133`) fires on an expired session token rather than on drift. Force accepted that gap. An Oriel port choosing the S branch inherits it, and choosing not to inherit it is the M.

## Corrections to the parity inventory

**No row's status moved, and that is the honest outcome rather than an omission.** The parity document compares Oriel to Filament v5. Force is a third party to that comparison, so it can supply demand evidence and it can corroborate or contradict reasoning, but it cannot falsify a claim about what v5 does or about what Oriel ships. Every candidate correction was checked against that test and none survived it.

One cell's reasoning is corrected, without moving its achievability:

- **Broadcast / real-time notifications** (*Technically constrained by SDUI*, achievability `rejected`). The cell read that "an app that wants one already has Echo". Force wants one and does not have Echo: it drives Laravel Reverb through raw `pusher-js` in three files, and `laravel-echo` and `window.Echo` are absent from its entire frontend source (verified by command, with the three `pusher-js` import sites as the positive control). The verdict is untouched and is in fact strengthened, since the client Force built lives outside the page lifecycle exactly as the rejection predicts. Only the named library was too specific. Corrected 2026-08-17 to name the Pusher protocol rather than one client of it.
