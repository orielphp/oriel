# 0036 — View pages and infolists

- Status: accepted
- Date: 2026-07-26
- Supersedes: nothing
- Amends: ADR-0029 R6 (which deferred the View page and the infolist whole), ADR-0033 L1 (whose anchor precedence is scoped here), ADR-0024 D2 (whose cell shape is reused verbatim)

## Context

ADR-0029 shipped Resources as List, Create, and Edit, and deferred View with an explicit reason: "The infolist is its own subsystem with its own entry vocabulary." Bundle 6a of the parity roadmap is that subsystem.

The deferral was right about the vocabulary and wrong about the cost. An infolist entry is a column outside a table. Everything a `TextColumn` does to turn a raw attribute into a rendered value, dot-path resolution, `formatStateUsing`, badge and colour and icon decoration, the scalar-versus-structured cell payload, is display work with nothing table-shaped about it. What makes a column a column is the other half: sorting, searching, toggling, pinning, summarising, inline editing. Separating those two halves is the whole of this record's core work, and the separation is a refactor of `Column`, not an addition beside it.

Three findings from re-verifying Filament v5 live shaped the decisions, and two of them contradict what this session was briefed to expect. They are recorded here because the briefing's assumption was reasonable and wrong, which is exactly the case the "research decays" doctrine exists for.

## The verified Filament v5 behaviour

Verified live against `filamentphp/filament` at `ref=5.x` on 2026-07-26, by reading source rather than docs prose.

**1. The unified Schema is real, and `Infolist` is gone.** There is no `Infolist` class anywhere in the 5.x tree. `Filament\Schemas\Schema` replaced it. `Filament\Infolists\Components\Entry extends Filament\Schemas\Components\Component`, the *same base class a form `Field` extends*, and `HasComponents::components()` type-checks only against that shared base. So a field and an entry may sit in one tree, structurally.

**2. v5 does NOT share display concerns between entries and columns, except the package-agnostic ones.** This session was briefed that "TextEntry and TextColumn are siblings over shared concerns". They are siblings only over `Filament\Support\Concerns\*`: `HasAlignment`, `HasPlaceholder`, `CanBeCopied`, `CanWrap`, `HasFontFamily`, `HasLineClamp`, `HasWeight`. Everything display-specific is **duplicated**, as two separate trait definitions with near-identical bodies differing only in the injected type: `HasColor`, `HasIcon`, `HasIconColor`, `CanFormatState`, `HasTooltip` all exist once under `Infolists\Components\Concerns` and again under `Tables\Columns\Concerns`; `HasLabel`, `HasName`, and `CanOpenUrl` exist under `Schemas\Components\Concerns` for the entry and under `Tables\Columns\Concerns` for the column. Confirmed by fetching and diffing both copies.

This matters for how the extraction below is labelled. It is not v5 parity. It goes past v5, under the doctrine that parity is the floor.

**3. `recordUrl` precedence is a literal ordered list.** `ListRecords::makeTable()` installs its default `recordUrl` closure only when the author has not set one, and that closure iterates `['view', 'edit']` in exactly that order, returning the first that resolves to a URL. A second fallback loop repeats the same order over `$resource::hasPage($action)` and `$resource::can{Action}($record)`. So view wins where both exist, and authorization participates. ADR-0029 R5's reading of this was correct and is re-confirmed rather than corrected.

Also verified: `Entry` supports `url()` (via `CanOpenUrl`) and `action()` (via `HasActions` on the shared `Component` base); `placeholder()` renders only when set, and nothing otherwise; `TextEntry` carries `listWithLineBreaks()`, `bulleted()`, `limitList(int = 3)`, and `expandableLimitedList()`; `hidden()`/`visible()` accept closures with `record` injected; `columnSpan()` comes from `CanSpanColumns` on the shared base; `Resource::infolist(Schema): Schema` exists and is **not** abstract, defaulting to a no-op; `ViewRecord` defines `form()`, `infolist()`, and `content()`, and carries **no** header actions of its own, because v5's generator writes `getHeaderActions()` returning `[EditAction::class]` into each generated subclass rather than baking it into the base.

## Decisions

### E1. An Entry is a Component, and the display concerns are extracted rather than duplicated

`Entry extends Schema\Component`, mirroring v5's inheritance exactly: an entry and a form field share one base. This is load bearing in Oriel specifically, because Oriel's `Column` is deliberately **not** a `Component` (ADR-0017 rejected D1 on that ground), and `columnSpan()`, `columnStart()`, `columnOrder()`, `visible()`, `hidden()`, `key()`, and node serialization all live on `Component`. An entry that extends `Component` drops into `Grid`, `Section`, `Fieldset`, and `Tabs` with no special-casing at all, and gets its span for free: the renderer's `OrielGridContext` wraps *any* child node by reading `child.props.columnSpan`, with zero awareness of the child's type. Verified, not assumed.

The display surface is **extracted** out of `Column` into shared traits under `Schema/Concerns/Display/`, which both `Column` and `Entry` then use. Extraction, never duplication: a duplicated display surface is the one outcome worse than shipping fewer entries, because every later fix either lands twice or lands once and silently diverges. The contract of the refactor is that the existing `Column` suite stays green **unchanged**. Not adjusted to fit the new shape; unchanged.

Concerns that transfer (DISPLAY): label derivation, `formatStateUsing()` and the `state`/`record`/`column` injection triple, alignment, wrap, tooltip, the `serializeCell()`/`cellDecoration()` scalar-versus-structured rule, `date()`/`dateTime()`/`numeric()`/`badge()`/`color()`/`limit()`, the icon boolean and by-state modes, image `alt`/`circular`/`size`, and the colour swatch's `alt`/`copyable`.

Concerns that do not (TABLE-ONLY): `sortable()`, `searchable()`, `toggleable()`, `toggledHiddenByDefault()`, `fixed()`, `grow()`, `CanBeSummarized`, `IsEditable` and everything under it, and the row-anchor precedence machinery (`isRecordLinkEligible()`, `guardExclusiveCellBehaviour()`).

**`url()` and `action()` ship on an entry**, matching v5. ADR-0033's anchor precedence does not apply here and is scoped accordingly: that rule exists to stop a cell anchor nesting inside a *row* anchor, and an infolist has no row anchor, so an entry's `url()` is unconditional and nothing competes for it. An entry's `action()` reuses the ADR-0008 Action node wholesale, inheriting confirmation hoisting (ADR-0015) and modal opening (ADR-0018) with no new vocabulary.

### E2. The record arrives through an explicit container

`Infolist::make()->record($record)->schema([...])`. The container provides the record to its descendants at serialization, so an infolist works on **any** Page, not only inside a Resource. The Resource integration in E4 then depends on that property rather than the other way round.

v5's mechanism does not transfer: it has no `Infolist` class, and the record reaches entries through the Livewire page component. Oriel has no Livewire, and a Page is a plain invokable controller, so something had to be elected. The alternative, a Page holding the record implicitly for entries to reach up for, was rejected for coupling every entry to a page context: an entry could no longer be unit-tested or composed outside one, an infolist inside a modal or a partial would have no page to reach, and the failure mode would be a null at a distance instead of a throw at the entry.

**An entry that serializes with no record in scope throws**, naming the entry and its attribute. Loudly, not silently: resolving null would render a detail page of blanks that looks like a data problem and is a wiring problem.

**Entries may go anywhere; a field inside an Infolist is refused at construction.** An entry is a plain `Component`, so it is legal inside a `Form`, and a read-only value beside editable ones is a real v5 pattern. The reverse is a defect rather than a feature: a field inside an infolist renders an input with no form, no submission target, and no validation path. v5 permits it structurally and thereby ships the footgun; Oriel refuses it per the ADR-0016 construct-time convention, naming the field. A deliberate divergence in the direction of the doctrine.

### E3. Six entry types

`TextEntry`, `IconEntry`, `ImageEntry`, `ColorEntry` mirror the shipped column display types and are near-free over the extracted concerns. `KeyValueEntry` mirrors the shipped field.

`RepeatableEntry` ships too, and the reason it is cheap while `Repeater` is not deserves stating, because the two look like the same problem. What stalls `Repeater` is index-stable error routing: a validation error has to find its way back to item 3's `email` field across a reorder. A `RepeatableEntry` is read-only. It has no errors to route, so the blocker is not merely smaller here, it is absent.

`placeholder()` is v5-exact: optional, rendered only when the author sets one, nothing rendered otherwise. Array display ships the full v5 surface: `listWithLineBreaks()`, `bulleted()`, `limitList()`, and `expandableLimitedList()`. The last of these carries client-side expand state, making it the one part of this record that is an interaction rather than a display; it is in scope by election.

### E4. ViewRecord, and view-over-edit precedence

`ViewRecord` joins `ListRecords`/`CreateRecord`/`EditRecord`, v5-named. `Resource::infolist(Infolist): Infolist` is **optional with a no-op default**, matching v5 and keeping an index-only resource legal per the ADR-0029 amendment: a resource that declares no infolist and no view page is unchanged in every respect. `getPages()` gains `'view'`.

**BREAKING: `recordUrl` precedence becomes view-over-edit.** ADR-0029 R5 set the List page's default to the edit page, describing itself as "the v5 framework behavior with view removed from its view-over-edit precedence". Restoring view restores the precedence. Blast radius is exactly one demo: `ProjectResource`, whose rows move from the edit page to the view page, and the two browser assertions that assert the edit path after a row click. `UserResource` is index-only and untouched. Migration is executed in the same session. The escape hatch predates this and is unchanged: an explicit `recordUrl()` has always won over the default, and still does.

The View page's Edit action ships as an ordinary page-level action inside `content()`. **A header-actions concept is deferred**, with reasoning rather than by omission: Oriel has no page chrome to hang a header on, and inventing one for a single action would be an app shell by another name, which is precisely what the Page primitive has avoided since ADR-0029. v5's own base `ViewRecord` carries no header actions either; its generator writes them into the subclass.

### E5. The wire, and the no-leak property

**An entry node's props are the column definition plus the resolved value.** The exact key set `Column::toArray()` emits, minus the table-only keys, plus the value. This makes "an entry is a column outside a table" literally true on the wire rather than only in prose, and it means the renderer reuses `OrielTableCell` verbatim: that component was already table-agnostic, taking `{column, value}` with no row, no `<td>`, and no editable state. The ADR-0024 D2 rule carries over unchanged, scalar by default and structured only when decorated. The attribute name is omitted from the wire entirely, since the value is already resolved and no renderer needs it.

Node types are distinct and kebab-case per ADR-0002, one per entry class (`text-entry`, `icon-entry`, `image-entry`, `color-entry`, `key-value-entry`, `repeatable-entry`) plus the `infolist` container, following the form fields' precedent rather than the columns' `type`-discriminator precedent, because entries are nodes and columns are props inside a node.

**The no-leak property, stated as a protocol property and pinned.** An infolist ships exactly what its entries display and nothing else. The record never crosses the wire; only resolved values do. An attribute not named by any entry never appears in the envelope. This is the same guarantee as the ADR-0011 D3 row whitelist, arrived at from the other direction: a row is a whitelist of declared column keys, and an infolist is a whitelist of declared entries. It is pinned by a security test rather than left as a consequence of how the code happens to be written, and it is not descopable.

`RepeatableEntry` **expands server side**: `children` becomes one group per item, each holding fully-resolved entry nodes. The renderer stays dumb and the no-leak property holds trivially, because every value on the wire was named by an entry. The alternative, shipping a template plus raw per-item state, is smaller on the wire and breaks the property the record is built on.

Three fixtures: `nodes/infolist.json` (container plus the four scalar entries, with decorations and a placeholder), `nodes/infolist-structured.json` (key-value plus repeatable), `pages/view-record.json` (the full View page envelope). One per distinct wire concern: flat entries, recursion, and the Resource integration. No existing fixture changes.

### E6. The demo, and the breaking scan

`ProjectResource` gains a View page exercising every shipped entry type, reached from the list row under the new precedence.

**BREAKING items, both labelled and both executed in-session:** the `recordUrl` view-over-edit precedence (E4), and the duplicate-column-key refusal widening from layout mode to every table (the ADR-0034 amendment of the same date, shipped in this session's Part 0).

Parity gains a new **Infolists / entries** domain rather than folding entries into Schema / layout, which keeps that domain about containers and lets the dashboard report a domain going from absent to shipped. Pages and panels moves materially on the View page and `Resource::infolist()` rows.

## Consequences

The `Column` refactor is the risk in this record, and its contract is falsifiable: the existing column suite passes unchanged. Any test that has to be edited to accommodate the extraction is evidence the extraction changed behaviour, not structure.

Two behaviour changes ship, both labelled BREAKING above, both pre-1.0, both with the workspace checked first and migrated in-session.

The new node types are additive to the protocol; frozen fixtures stay byte-identical. The parity and coverage guards fail then pass for three new fixtures, the expected signal per ADR-0009. Because this record changes rendered output, the playground browser suite in both colour modes at the serious axe level is required green before the session closes.

## Deferred

- **Header actions as a page-level concept.** Deferred with reasoning in E4, not by omission. Wants its own record, since every existing page would inherit it.
- **`CodeEntry` and `ViewEntry`.** Both exist in v5. `ViewEntry` is a Blade escape hatch with no Oriel analogue (there is no Blade layer); `CodeEntry` is a syntax-highlighting dependency decision, not an entry-family decision.
- **RelationManagers.** The other half of roadmap bundle 6, unchanged by this record.
- **Per-record authorization in the precedence chain.** v5 consults `canView()`/`canEdit()` when choosing the row URL. Oriel has no policy layer of its own and reaches authorization through ordinary Laravel middleware and policies, so the precedence here is page-registration-based only. Recorded as a known narrowing rather than a silent one.

## References

Builds on ADR-0002 (node type naming and canonical minimisation), ADR-0011 D3 (the row whitelist this record's no-leak property mirrors), ADR-0016 (concern-trait placement and the construct-time guard convention), ADR-0017 (closure evaluation and the record-aware injection set), ADR-0024 (the display breadth and the D2 cell shape reused verbatim), ADR-0028 and ADR-0032 (the layout containers entries drop into, and `columnSpan` on `Component`), ADR-0029 and its amendment (Resources, `getPages()`, `resolveRecord()`, index-only resources, and the R6 deferral this record closes), ADR-0033 (the anchor precedence scoped in E1), ADR-0034 (the structured-cell and layout-column work whose display machinery entries reuse).

Filament v5 verified live at `ref=5.x` on 2026-07-26: `packages/schemas/src/Schema.php`, `packages/schemas/src/Concerns/HasComponents.php`, `packages/schemas/src/Components/Component.php`, `packages/schemas/src/Components/Concerns/CanOpenUrl.php`, `packages/infolists/src/Components/Entry.php`, `packages/infolists/src/Components/TextEntry.php`, `packages/infolists/src/Components/Concerns/HasColor.php`, `packages/tables/src/Columns/Column.php`, `packages/tables/src/Columns/Concerns/HasColor.php`, `packages/panels/src/Resources/Resource.php`, `packages/panels/src/Resources/Pages/ViewRecord.php`, `packages/panels/src/Resources/Pages/ListRecords.php`, `packages/panels/src/Commands/FileGenerators/Resources/Pages/ResourceViewRecordPageClassGenerator.php`.

## Amendment (2026-07-26): hiddenLabel(), the repeatable's empty state, and two v5 corrections

Demoing `RepeatableEntry` end to end for the first time (ADR-0037 Part 0d) filed two gaps, both closed here, and re-verifying v5 while closing them corrected this record twice.

**`placeholder()` on a RepeatableEntry now renders.** E3 recorded `placeholder()` as v5-exact, and the builder always emitted it, but no renderer read it on a repeatable, so an empty collection rendered nothing at all rather than its declared empty state. This was renderer-only as predicted, and it needed no new wire field: an empty collection emits no `children` key (canonical minimisation), and the node renderer only installs a default slot when there is at least one child, so an absent default slot IS the empty state. Nothing about item count has to cross the wire for the renderer to decide it.

**`hiddenLabel()` ships on the entry family.** A repeatable renders its item schema once per item, labels included, so a two-field repeatable printed both labels on every row and there was no way to suppress them. The flag is omitted from the wire until set; the label itself stays, always, because suppression here is visual: the `<dt>` remains in the DOM carrying the definition-list pairing and the accessible name, and only goes `sr-only`. Dropping the term would leave a `<dd>` describing nothing.

Two corrections to what this record assumed about v5, both from re-verifying against v5.7.3 rather than the v5.1.1 the original was written against:

- **`hiddenLabel()` lives on the SHARED `Schemas\Components\Concerns\HasLabel`**, so v5 carries it on form Fields as well as Entries, and its wrapper renders the label element with `fi-sr-only` rather than omitting it (which is where Oriel's semantics come from). Oriel ships the entry half only, because the repeatable is what needed it; the field half is filed in the parity report rather than half-built. This is a narrower port than v5, recorded as such.
- **v5's own answer for a repeatable that reads as rows is not `hiddenLabel()` at all.** Current v5 has `RepeatableEntry::table([TableColumn::make(...)])`, which renders items as table rows under column headings, with `grid()` and `contained()` as lighter layout tuners. `hiddenLabel()` per child is the manual technique v5 has outgrown, so the `RepeatableEntry` parity row moves from `full` to `partial` and `table()` is filed. Oriel's rows read correctly today; they are not built the way v5 would build them.

## Amendment 2 (2026-07-29): `RepeatableEntry::table()`, and the derivation this record guessed wrong

The amendment above filed `table()` on the strength of re-reading v5, and moved the `RepeatableEntry` row from `full` to `partial` because of it. It ships here. Re-verifying against **v5.7.3** before building corrected the filing itself, which is the "research decays" line paying for its own re-read.

**Headings are not derived from the child entries.** The filing said v5 "renders items as table ROWS under column headings", which is true, and the natural reading, that the headings come from the child entries' own labels, is not. `RepeatableEntry::table()` takes an explicit `array<TableColumn>`, and `TableColumn::make()` takes its label positionally with no fallback to anything beneath it. Cells then pair with columns BY POSITION: the loop walks `$item->getComponents(withHidden: true)` and pairs the nth component with the nth column.

The maintainer elected the v5-faithful shape over a derived one at the checkpoint. So Oriel gains `Oriel\Oriel\Schema\Entries\RepeatableEntry\TableColumn`, a value object carrying a mandatory label plus `alignment()`, `width()`, `wrapHeader()`, and `hiddenHeaderLabel()`, mirroring v5's own concerns, and `table(array|Closure|null $columns)` on the entry.

**The one departure, and it is a parity-as-floor one.** v5's pairing loop is bounded by `count($tableColumns)` and silently DISCARDS every child entry past it: adding a third entry to the item schema of a two-column table makes that entry vanish from the page with nothing reported anywhere. Oriel throws at serialization, naming both counts. An empty column list is refused for the same reason rather than treated as "no table": `table([])` reads as a request that produced nothing, and the way to ask for the stacked rendering is to not call it.

**It is presentation and nothing else.** The children a `table()` repeatable serializes are byte identical to the ones the stacked rendering serializes, and that equality is pinned. The rows are the item schema already expanded server side (E5), so there is nothing here to sort, search, select, or paginate, and no per-row identity for any of those to key on. v5's own rendering is the same admission: a static HTML table built inline with no Livewire or Alpine binding anywhere in it. Nothing on the class offers those verbs, so there is no confusable to refuse; what is refused is the pairing mistake above, which is the one way this goes quietly wrong.

**The renderer applies a grid to the rows rather than building a table around them**, because those rows arrive through a slot already rendered. Below the `sm` breakpoint they stay stacked label-and-value blocks; above it they become the dense grid, which is the shape v5 reaches with a container query. A viewport breakpoint is the honest simplification: Oriel's repeatable is not inside a resizable panel the way v5's is, and the two widths are directly assertable.

**Every cell keeps its own `<dt>`**, visually hidden once the heading row appears. v5 removes the per-cell label at its wide breakpoint and leans on a real `<th scope="col">`; these rows are divs, so no `th` could be associated with them and a removed label would leave every cell unnamed. The heading row is therefore `aria-hidden`: it is the visual naming, and the cells carry the programmatic one. This is the same reasoning `hiddenLabel()` already carries in this record, applied one level out.

**Consequence for the demo, stated because it is a visible change.** The playground checklist stops using `hiddenLabel()` per child and uses `table()` instead. The child labels are no longer suppressed, and that is required rather than incidental: at a narrow width there is no heading row, so those labels are the only thing naming each value.

`grid()` and `contained()` stay filed. They are the lighter layout tuners beside this one and neither is blocked by anything.

## Amendment 2026-09-24: E4's deferral is decided (ADR-0100 D1)

The header-actions concept E4 deferred "with reasoning rather than by omission" was put at the position-8 doctrine sitting and decided: no named page-header region, and the four generic resource pages gain v5-named `getHeaderActions()`, `getHeaderWidgets()` and `getFooterWidgets()` hooks composed inside their own `content()`. The verdict was "Composition + resource hooks (Recommended)". E4's ground, that a header concept would be "an app shell by another name", overstated the risk for the heading, subheading and actions: measured against ADR-0052's test, a band drawn inside the page body owns no URL namespace and claims no navigation, and only breadcrumbs, sub-navigation and render hooks fail it. What decided it was the inherited body: `ListRecords` returns `[Heading, $table]`, so a stat band between the two forced a positional splice. The build is filed at S. `ViewRecord`'s Edit action moves beside the heading, where v5 draws it.

## Amendment (2026-12-02): limitList() says what it cut, in v5's words

The claim above that the full v5 array surface ships was false for two strings. v5 prints `more_list_items` ("and :count more") after a list `limitList()` cut when `expandableLimitedList()` is off, and `expand_list` and `collapse_list` ("Show :count more", "Show :count less") on the toggle (infolists `TextEntry.php`, lines 506 to 520, and its `components.php` lang file), each through `trans_choice` with the count of the hidden items. Oriel cut the list silently and drew the toggle in English from the renderer. A text entry whose limit cuts the list now carries `translations`: `{moreListItems}` when it cannot expand, `{expandList, collapseList}` when it can, each already resolved with the count (`schemas.php`, `text_entry_*`, through `trans_choice`). An entry the limit cuts nothing from sends none, and the renderer reads these strings instead of its own. Additive; the fixture is `fixtures/nodes/text-entry-limit-list.json`.
