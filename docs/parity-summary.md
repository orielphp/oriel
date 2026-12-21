# Oriel vs Filament v5: the short version

A one screen view of [the parity inventory](filament-parity.md), for a reader who wants the shape of Oriel's coverage without scanning 282 rows.

This page is a view, never the record. `docs/filament-parity.md` is the source of truth: it holds the per row Filament and Oriel cells and the reasons. Every count here is derived from that file by `ParityParser`, and `tests/ParitySummaryTest.php` fails if any count on this page disagrees with the rows it summarises, if a domain is added there and not here, or if the prose states a row total other than the inventory's.

_282 rows: 195 full, 10 partial, 1 missing, 16 rejected, 33 settled, 27 oriel-only._

## How to read the numbers

`full` and `oriel-only` are coverage. `partial` and `missing` are pre 1.0 work, because the bar for 1.0 is feature completeness against Filament v5 rather than a defensible subset. Four of those rows are parked past 1.0 by election (filter form layout, deferral inside repeater items and builder blocks, the code editor, and a table picker inside a modal), so the bar is every `partial` and `missing` row except those four. `rejected` and `settled` are different in kind: decisions, each stating its reason in its own row, and none of them 1.0 debt. They differ by what shipped. A `rejected` row has nothing built; a `settled` row is built out to its refused edge, which is why a near-complete field like `MarkdownEditor` reads `settled` rather than taking a word that would tell a reader it does not exist.

A `rejected` or `settled` row is a decision, not a wall. Which of those decisions are revisitable, and which rest on a seam that is genuinely Filament's rather than Oriel's, is the subject of [the rejection re-examination](parity-reexamination.md). A refusal names its residue explicitly rather than resting on a blanket reason.

A domain reporting zero `missing` is a claim about its rows, never about its capabilities, because the inventory can only count what someone wrote down; the row set is checked against v5's own documentation table of contents.

## Schema / layout

_24 rows: 15 full, 1 partial, 0 missing, 3 rejected, 3 settled, 2 oriel-only._

**Whole.** The base component API (make, schema, visible/hidden, key), Grid, Fieldset, Flex, Tabs, Section, Callout, EmptyState, the Icon/Image/UnorderedList primes, the columnSpan/columnOrder/columnStart family, collapsible state with persistence, named slots, container `relationship()`, and deferred loading for display containers. Stack and Heading are Oriel's own. The Wizard and component key assertions are `settled`, every remaining v5 member refused on a stated ground.

**Gap.** One `partial` row: per-container deferred loading (Repeater-item and Builder-block deferral), not built and parked past 1.0. `FusedGroup` is `settled`: every container cascades `disabled()`, and the group's action members are refused.

**Refused.** `Livewire::make()` (no durable request-spanning server object), `View::make()` (markup on the wire is generated or sanitized, never passed through) and client-side JS expressions (executable source on the wire).

## Tables: columns

_47 rows: 36 full, 1 partial, 0 missing, 2 rejected, 4 settled, 4 oriel-only._

**Whole.** The widest domain. TextColumn decorations, IconColumn, ImageColumn, ColorColumn, CustomColumn, the four editable columns (Toggle, Checkbox, Select, TextInput) with ported `rules()` and both lifecycle hooks, per cell `url()`/`action()`, summarizers over one filtered query, relationship aggregates, the four layout column classes, the column manager, author `hidden()`/`visible()` conditions, column width and header chrome, striping with per row classes, the responsive layout (columns that leave at a breakpoint, rows that stack on a phone, a grid of cards), `pushColumns()`, and nodes of the host's own at both ends of the toolbar and before and after the records, typed nodes where v5 injects markup through render hooks. A footer region after the pagination is Oriel's own, and so is a footer cell under a column (ADR-0174).

**Gap.** One `partial` row: list page tabs (ADR-0157), on `badgeTooltip()`, `badgeIconPosition()`, the column manager reset on a tab change, `RelationManager::getTabs()` and lazy badges on a manager's table. `ColumnGroup` is `settled`: headings over runs of columns, a whole group moved by its heading and toggled together in the manager, with an `Htmlable` label refused. `SelectColumn` is `settled` too: built through its relationship family and small setters, with `optionsSearchPrompt()` and four inert or markup members refused.

**Refused.** Narrowing search by the reader's column toggle (v5 does not do it either) and `Layout\View`, on the markup doctrine. The table empty state and the column manager sub levers are `settled`.

## Tables: query (filters, sort, search, pagination)

_33 rows: 22 full, 1 partial, 0 missing, 2 rejected, 3 settled, 5 oriel-only._

**Whole.** All four of v5's filter families including the QueryBuilder, deferred by default Apply, filter forms in all nine placements with filter chrome and indicators, sort with composite defaults and expression ordering, global and per column search, every pagination mode, grouping with per-group summaries, record reordering, deferred loading and polling.

**Gap.** One `partial` row: filter form layout, on `filtersFormSchema(fn)`. No `missing` rows.

**Refused.** Grouping inside columns layout mode (v5's markup breaks the list's ARIA structure) and the filter query seams (unnecessary, because Oriel applies filters flat onto the author's own builder). Search chrome, custom constraint authoring and session persistence are `settled`: the session remembers the last explicit state and a visit with no state is redirected once to the URL carrying it, where v5 restores silently, and the page is not stored.

**Past Filament.** Saved views, with shortcuts drawn as a bar above the records. v5 core has no named, reusable table configuration at all, and its session persistence never tells a reader when a persisted value has stopped applying; Oriel's drift contract does. Expression ordering, a table that owns its ordering and a filter placed on its own in one of its table's regions are Oriel's own too.

## Tables: actions and selection

_21 rows: 19 full, 0 partial, 0 missing, 1 rejected, 0 settled, 1 oriel-only._

**Whole.** Row, bulk and header actions, a row click firing a row action, selection with per row predicates, limits and select all matching, bulk form modals and prefill carrying the selection, submenus, and record action placement. Selection reconciliation after a bulk action goes past v5 rather than matching it.

**Gap.** None. Per record authorization, v5's `true` default and its refusal messages included, runs for an action whose closure Oriel runs (ADR-0170).

**Refused.** Chunked processing.

## Actions and modals

_31 rows: 24 full, 1 partial, 0 missing, 0 rejected, 5 settled, 1 oriel-only._

**Whole.** The common path is near drop in. An action's closure runs on the page's own call route with v5's lifecycle hooks, notifications and redirect (ADR-0170), or posts to the application's route; prefill is inline or a GET; trigger icons, icon buttons, tooltips and sizes on actions and group triggers, a button group drawn inline as v5's segmented run, slideOver, modal content as schema, extra footer actions, action arguments with the second submit, nested actions reading their parent modal, multi-step modals, reactive modal forms, the Effect channel, the soft delete presets, and v5's queued export and import with the column picker and the column mapper.

**Gap.** One `partial` row: ViewAction, which has no `mutateRecordDataUsing()` and no fallback to the form drawn disabled when no infolist is declared.

**Refused.** Nothing outright. Five rows are `settled`: nested action parent data (a nested action reads, validates and fills its parent modal and takes its record as v5 hands it; a round trip needing a row beyond the nearest outer one answers nothing, and one defect is filed), trigger chrome, the modal chrome tail, `Actions::make()` (a `Flex` whose children default to `grow(false)`, with `fullWidth()`, and the hide-when-empty and label members left out), and Import/Export (the export picker's select-all links are server closures).

## Forms: fields

_49 rows: 28 full, 2 partial, 1 missing, 1 rejected, 11 settled, 6 oriel-only._

**Whole.** Every documented v5 field type but `CodeEditor`, Select breadth (multiple, searchable, async over one options URL contract, create and edit option), one date and time storage contract, Repeater and Builder including relationship persistence, item identity and v5's add, delete and reorder flags, relationship saving on Select, CheckboxList and ModalTableSelect through one sync, reactive state through a Precognition round trip, and validation composition: the fields declare rules and the application's FormRequest composes them. The `oriel-only` rows are non-navigating saves with their per-record authorization, the Country, Currency and Phone fields, and the form level notice for an unplaceable error.

**Gap.** Two `partial` rows, both depth on components that already ship: `extraAttributes()` passthrough (twelve of v5's eighteen setters are built and six refused, and the base setter is still missing on most components) and `ModalTableSelect` (both modes ship, but not inside a modal, a repeater item or a builder block). One `missing`: `CodeEditor`.

**Refused.** `FileUpload::deleteUploadedFileUsing()`. Ten rows are `settled`: `FileUpload` (its panel, image rules and image editor built, the write settings, FilePond layout positions and Livewire hooks refused by name), `RichEditor` (the whole tail built; custom blocks, mentions and the plugin seam refused on no measured demand), Repeater and Builder item actions (a closure runs on the page's call route with the form's state and reads its item with `getItemState()`, or a route reads its item by position and may answer the rows the list should hold; no modal or key binding on an item action), `Select searchable/async`, `Select createOptionForm()`, `MarkdownEditor`, `dehydrated()`/`dehydrateStateUsing()` (only `dehydrateStateUsing()` is refused), `ToggleButtons`, `Slider` (its `RawJs` members refused, because the wire carries no code), and the editor content fakers (`RichContentFaker`/`MarkdownFaker`, with every member built on a concept an editor lacks refused by name). The application's FormRequest is the only thing that enforces, composing what the fields declare and overriding it per key.

## Notifications

_13 rows: 11 full, 1 partial, 0 missing, 0 rejected, 0 settled, 1 oriel-only._

**Whole.** Flash and toast covering persistence, icons, a predictable id that updates its toast in place, interactive actions, close by id from PHP, placement on screen, and database notifications over Laravel's own table with a documented reader and the shell's bell and slide over with each stored notification's actions (ADR-0169 and its amendment 1).

**Gap.** One `partial` row: broadcast, built over the application's own Laravel Echo with Echo's creation, driver and channel authorization left to the application, and proven against a fake Echo only.

**Refused.** Nothing.

## Infolists / entries

_17 rows: 11 full, 0 partial, 0 missing, 1 rejected, 1 settled, 4 oriel-only._

**Whole.** Seven entry types built over display concerns shared with table columns rather than duplicated, an explicit record container that works on any Page, server side code highlighting, extra content positions, and the no leak wire property.

**Gap.** None. The `inlineLabel()` cascade is settled: CheckboxList and RepeatableEntry draw it, and the four block editors keep the label above.

**Refused.** ViewEntry.

## Pages and panels

_35 rows: 19 full, 3 partial, 0 missing, 5 rejected, 5 settled, 3 oriel-only._

**Whole.** The Page primitive with v5's `canAccess()` asked on every endpoint, Resources building List/Create/View/Edit from one class with v5's header and widget hooks (opt in on any Page), RelationManagers with pivot data, the associate family and create, edit and delete factories over `form()`, Oriel's own actions left out where the route's policy would refuse, global search as a manifest plus a controller, widgets as two node types over composition, per region partial reloads with deferral, application-owned node and field types, and breadcrumbs in v5's shape with its `$breadcrumb` rename. Widget lazy loading and chart chrome is `settled`. Record sub navigation in v5's three positions and the related records page (ADR-0167). v5's simple page for a login form and the account and info widgets (ADR-0171).

**Gap.** Three `partial` rows: dashboard filters, on `HasFiltersAction` and its `FilterAction` slide over; RelationManagers, on a parked tail (a replicate route, a manager tab component, `$relatedResource`, `RelationManager::getTabs()` and the attach form's table picker); and nested resources, on the child's index URL from a parent's relation page and `$relatedResource`. Panel render hooks are `settled`: every hook Oriel can draw is built, 67 of v5's 83 panel hooks and 18 of its 20 table hooks, and the head, styles, scripts, auth form and tenant menu hooks and the two table cell hooks are refused. Navigation is `settled`: v5's statics feed one shared prop that the Vue shell, `OrielShell`, draws with its badges and their tooltips, with top navigation and right to left built into the shell (ADR-0177) with the item builder, `isActiveWhen()`, the active icon, custom items, declared groups and collapsible groups built (ADR-0181) and `NavigationBuilder`, parent items and clusters refused.

**Refused.** The largest refusal cluster, five rows: the Panel builder, multi tenancy, framework owned authorization, the Blade page escape hatch, and a CSP nonce for scripts Oriel never renders. Each rests on the Panel decision or on the application owning its own wiring.

## API idioms (make / configureUsing / closures)

_12 rows: 10 full, 0 partial, 0 missing, 1 rejected, 1 settled, 0 oriel-only._

**Whole.** Fluent conventions ported closely: `make()`, `configureUsing()`, closure visibility with the Operation enum, reflection-based utility injection with v5's whole set (`$get`, `$set`, `$record`, `$state` and the rest), and serialization-time evaluation.

**Gap.** None on the rows.

**Refused.** `$livewire` component injection. One row is `settled`: `mountUsing()`, which ships as a nested action's check before its modal opens, its fill use being `prefill()`.

## Where the work is

The count line under each domain heading is the measured answer, and the per row map of every `partial` and `missing` row, with sizes, is [the 1.0 gap read](gap-to-one.md), whose own guard asserts set identity against the inventory.
