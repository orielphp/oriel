# ADR-0100: The page-header doctrine and the session-shaped DECIDEs

Date: 2026-09-24
Status: accepted. D2 and D7 BUILT in session; D1, D3, D4, D5 and D6 FILED with their verdicts; the form-bound deferral question (map item 8) INVENTORIED and not put.

Position 8 of [the 1.0 gap read](../gap-to-one.md), held as a doctrine checkpoint rather than a build. The map's DECIDE list stood at seven rows carrying six questions, and this sitting put every question whose research could be served in one session: five of the six, plus one rider shape and one divergence the re-derivation found. Seven verdicts were taken in two rounds; two of them went against the recommendation. The seventh DECIDE row, deferral inside a form, was inventoried and left filed as its scope required, and the inventory found that its price rests on a false premise about Oriel's own renderer.

## Terms used in this record

- **The gap map**: `docs/gap-to-one.md`, every inventory row still `missing` or `partial` before 1.0, binned and sized.
- **DECIDE**: the map's bin for a row that needs a maintainer verdict before it can be honestly sized.
- **Rule 1**: the standing rule that PHP APIs use Filament's names wherever an equivalent exists.
- **The Panel**: Filament's PHP-owned application shell (navigation, breadcrumbs, a URL namespace). ADR-0052 records it as rejected and gives the test a design must pass to stay clear of it: it renders nothing, owns no URL namespace and claims no navigation.
- **The envelope**: the single Inertia prop that carries a page's whole tree (`src/Page.php:146-160`).
- **A region**: a named sibling Inertia prop a page declares through `regions()`, which reloads on its own (ADR-0039, ADR-0070).

## Method

Filament v5 was re-confirmed at current stable on a fresh clone: `v5.8.4`, `168ecaeb46e4bf1d7afbd295c9b63136f7d0de37`, unchanged since it was last verified, so there is no tag window to diff and no new capability to note. Five read-only research agents ran: one slice per candidate cluster (the page header; the two table questions; the three form-state questions), one slice measuring consumer demand in the consumer, and one adversarial check on the lead recommendation whose instructions were to refute it. Every load-bearing claim a verdict rests on was then re-run by hand, negatives with positive controls, and three of the agents' own claims were corrected by that pass (listed under Corrections).

The orchestrator's recall of the DECIDE set was checked against the map before anything was put. It matched: seven rows (`Container-level relationship()`, `Deferred schema loading (per-container)`, `Data source (query vs static records)`, `Pagination modes and extreme links`, `Inline form fields inside the modal`, `View page`, `Resource-page widgets`), six questions, because `View page` and `Resource-page widgets` are one. No DECIDE was missed.

## Round plan, as opened

Six decisions in two rounds, split only by the four-question limit, since none depended on another: round 1 put the lead question, the per-page rider, closure data sources and pagination modes; round 2 put container `relationship()`, the modal reactive scope, one sub-question the lead verdict left open, and one divergence the rider's re-derivation found.

## D1. The page-header doctrine (the lead question)

**The question.** Does Oriel gain a named page-header region, meaning v5's heading, subheading, header actions, header widgets and footer widgets as a page surface, or do page headers stay composition inside `content()`?

**v5's contract, derived at the clone.** The page component (`panels/resources/views/components/page/index.blade.php`) draws a custom `getHeader()` view if one is set (`:49-50`), otherwise the default header when there are actions, breadcrumbs, a heading or a subheading (`:52-80`). That header (`components/header/index.blade.php:16-86`) holds breadcrumbs, an `h1`, the subheading, and the actions BESIDE them (`:62-85`), flex column below `sm` and a row from `sm` (`panels/resources/css/components/header.css:2`). Then come the header widgets (`:107-111`), the content slot (`:113`) and the footer widgets (`:115-119`). The members: heading, subheading and title on `BasePage.php:29-33,75-91` (both `string|Htmlable`); header actions on `InteractsWithHeaderActions.php:55-73`, where `getHeaderActions()` returns `getActions()`, which returns `[]`; `Page::content()` is an identity no-op (`panels/src/Pages/Page.php:405-408`); `headerWidgets()` and `footerWidgets()` are separate schemas with their own render hooks, `Grid` columns (default 2, `:306-309`, `:356-359`) and `hidden()` when empty (`:443-453`, `:455-465`), each widget a keyed, lazy-by-default Livewire child (`:423-441`; `support/src/Concerns/CanBeLazy.php:9`).

**What is Panel-only, and stays refused under every answer:** breadcrumbs (derived from resource registration, `panels/src/Resources/Pages/Page.php:240-246`, gated by the Panel), sub-navigation (cluster navigation, `Pages/Concerns/HasSubNavigation.php:26-33`), the `PanelsRenderHook` injection points (`panels/src/View/PanelsRenderHook.php:65,77`), and the page-table widget bridge (`panels/src/Widgets/Concerns/InteractsWithPageTable.php`). `$maxContentWidth` is page-local and only its fallback is the Panel's; Oriel already reaches it by passing a value through `extraProps()` to the application's own layout.

**What reaches a standalone table or schema without a Panel:** table heading, description and header actions (`tables/src/Table/Concerns/HasHeader.php:17-31`, `HasHeaderActions.php:32`), which Oriel ported at ADR-0044; Section header actions, after-header and footer (`schemas/src/Components/Concerns/HasHeaderActions.php:20`, `Section.php:155,165`), ported at ADR-0086; the `Actions` component; and the widgets, whose package does not depend on panels (`widgets/composer.json:12-13`).

**Oriel today.** `Page::content()` is `abstract protected` at `src/Page.php:713`, wrapped in a `Stack` by `envelope()` (`:173-184`); the renderer's page mount draws only the document head and the tree (`../oriel-vue3/src/components/OrielPage.ts:61-62`). The four generic resource pages each hand-roll `Heading::make($this->getTitle())->level(1)`, and `ViewRecord` puts its Edit action in a `Flex` UNDER the heading (`src/Resources/Pages/ViewRecord.php:46,56-59`) where v5 draws it beside, the placement defect ADR-0059 D4 recorded.

**The measurement that decided the shape.** Re-render independence belongs to regions, not to a header concept: a region reload never invokes the envelope closure (`tests/PageRegionTest.php:149-167` asserts it), so a band composed in `content()` and a named header node inside the envelope behave alike. But the adversarial check refuted the pure-composition recommendation on one reading of the code, and the refutation held when re-run: `ListRecords` applies its table defaults only inside `content()` (`src/Resources/Pages/ListRecords.php:54-72`) and returns `[Heading, $table]` (`:77-80`) with no other hook, so v5's header-widgets case, a stat band between the heading and the table, forces an author to splice `parent::content()` by position or copy the wiring. Two playground demos already splice by position (`ViewProject.php:38-39`, `EditProject.php:38-39`). Putting the table in a region instead forces `queryStringIdentifier()` onto a shipped URL contract, the trade ADR-0039 and ADR-0070 D6 both refused.

**Demand.** Zero either way, and the negative is weaker than it looks: the consumer uses neither Filament nor Inertia, so a search for v5 method names cannot hit. The consumer's shape is breadcrumbs doubling as the heading (the consumer audit in `docs/consumer-trial.md`, reproduced), which is Panel-side and refused under every answer.

**Options put.** Composition plus v5-named hooks on the four generic resource pages (S, additive, recommended); a named page-header surface on the base Page (M, BREAKING for positional splices, two demos and core tests pinning envelope positions such as `tests/ResourceReactiveRouteTest.php:117,149`); pure composition with a recipe and the placement fix (XS, but its own falsifier fires).

**VERDICT, verbatim: "Composition + resource hooks (Recommended)"**

**D1 sub-question, restated once as the protocol requires: where does `ListRecords`' Create action default? VERDICT, verbatim: "Moves to the header"**, against the recommendation that it stay on the table toolbar. It is BREAKING against ADR-0029 R5, and it matches v5's generated pages rather than v5's base class.

**What the build owes (FILED at S, one work item closing `View page` and `Resource-page widgets` together):**

1. Protected hooks on the four generic resource pages, their names forced by rule 1: `getHeaderActions()`, `getHeaderWidgets()` with `getHeaderWidgetsColumns()`, and `getFooterWidgets()` with `getFooterWidgetsColumns()`, composed from shipped nodes inside the pages' own `content()`. No new node, no new prop, no protocol change, no base-Page member.
2. The header row drawn as v5 draws it: `Flex::make([Stack::make([Heading, subheading]), actions])->from('sm')`, the subheading inside the heading's own group rather than beside it (`components/header/index.blade.php:25-54`).
3. Defaults: `ViewRecord` returns its Edit action, now beside the heading; `ListRecords` returns Create, moved from the table toolbar by the sub-verdict (BREAKING, the ListRecords demos and any fixture carrying the toolbar Create move); `EditRecord` returns `[]`, as v5's base does.
4. Two residues the adversarial check named, owed a price by the building session rather than silence: a stat over the table's filtered set cannot reuse `Table::filteredQuery()` on a table that declares `checkIfRecordIsSelectableUsing()`, which throws there (`src/Schema/Components/Table.php:1023-1024`, and the playground's own list table declares it at `UserResource.php:287`); and v5's `getPageTableRecords()` has no Oriel spelling. A heading given as `Htmlable` has no spelling outside the ADR-0077 component hatch.
5. Plain Pages stay composition, documented as a recipe in `docs/15-pages.md`.

ADR-0036 E4's deferral is closed by this verdict (amendment of this date there).

## D2. The per-page options rider (BUILT)

**The filing** (ADR-0099, found and filed 1) said a default page size outside the options paints an empty per-page select, and asked for a guard at construction. **The re-derivation found the filing half right.** v5 derives an UNSET default: ten when the options offer it, else the first option (`tables/src/Table/Concerns/CanPaginateRecords.php:107-121`), and falls back to the first option for an explicit default it does not offer (`tables/src/Concerns/CanPaginateRecords.php:73-91`). Oriel hard-coded ten, so the filed demo case and the documented global example `paginationPageOptions([15, 30, 50])` both painted a blank select, and a guard on the resolved default would have refused v5-legal configurations, including that documented example.

**VERDICT, verbatim: "Derive + guard explicit (Recommended)"**

Built red-first in `CanPaginateRecords`: `getDefaultPaginationPageOption()` under v5's name ports the derivation, and an explicit default the options do not offer is refused at build time, naming both, where v5 falls back in silence (the ADR-0084 guard precedent). The guard stands down on a table that paginates nothing, since no select is drawn. Six tests, three red before the fix and three controls green before and after; the mutation seam is the derivation's return and the guard's call, each mutant reds its own test.

## D3. Closure data sources

**The question.** v5's `records(Closure)` receives EIGHT injections, not the six the map recorded (`columnSearches`, `filters`, `page`, `recordsPerPage`, `search`, `sort`, `sortColumn`, `sortDirection`, `tables/src/Concerns/HasRecords.php:102-111`), must return the finished page, and v5 applies nothing afterwards (`:113-144`). It silently disables select-all-matching (`Table/Concerns/HasBulkActions.php:133`), summaries (`Concerns/CanSummarizeRecords.php:69-88`) and grouping (`Concerns/CanGroupRecords.php:69`, reached only from the query path), and reorder has no guard at all (`Concerns/CanReorderRecords.php:17-45`). Oriel's `records(array)` is a request-blind static page (ADR-0011 D2). Does a closure source take ordering back from the table, reversing ADR-0038 O1 for that one source type?

**VERDICT, verbatim: "Port v5's records(Closure) (Recommended)"**

**FILED at M, additive.** Under v5's name; the table still validates the reader's sort, search and filter state against what it declares (the ADR-0011 D3 clamp) and the closure applies it; grouping, summaries, select-all-matching and reorder are refused at build time where v5 goes inert or fails at persist. ADR-0038 O1 is amended narrowly by this verdict: the table owns the state, and a source the table cannot hold applies it (amendment of this date there).

## D4. Pagination modes

**The question.** v5 binds a cursor to the URL under the same key as the page number (`cursorName: $this->getTablePaginationPageName()`, `tables/src/Concerns/CanPaginateRecords.php:37-49`), and its pager draws Simple and Cursor identically, Previous and Next only with no total (`support/resources/views/components/pagination/index.blade.php:16,48-62,118`). The saved-view half of the map's question dissolved on contact: ADR-0069 D1 never captures page state at all. Does a cursor become URL state?

**VERDICT, verbatim: "Both modes, cursor on URL (Recommended)"**

**FILED at S-M, additive.** `paginationMode(Simple|Cursor)` under v5's names; the cursor rides the table's page key as an opaque token; the renderer makes `total` and `lastPage` optional (`../oriel-vue3/src/components/table/OrielTablePagination.vue:19-31@950a9fa` requires both, pinned to 950a9fa, before both became optional). One clamp is owed and was measured: a Laravel cursor is unsigned base64 JSON (`Pagination/Cursor.php` `encode()`), a malformed one decodes to `null` and starts at the first page, but a hand-edited one missing an order column throws `UnexpectedValueException` (`Cursor::parameter()`, reached from `Database/Concerns/BuildsQueries.php:445-467`), so the table must catch it and start at the first page as the page clamp does.

## D5. Container `relationship()`

**The question.** v5 lets Grid, Section, Fieldset, Flex, Group, FusedGroup and Form bind to HasOne, MorphOne or BelongsTo (`schemas/src/Components/Concerns/EntanglesStateWithSingularRelationship.php`, seven consumers, the closed type union at `:230`), and BelongsTo inverts the write order: save the child, associate it, save the parent (`:161-164`, against `:166`). Only the first sibling sharing a relationship name writes (`:108-110`). Does a layout container get a write capability, and which families?

**VERDICT, verbatim: "Grant all three, app-called (Recommended)"**

**FILED at M-L, additive.** Re-shaped to ADR-0067's seam: core fills, validates and saves, and the application's controller calls it, which is why ADR-0005 does not bar it (ADR-0067 already granted exactly this to Repeater). The BelongsTo inversion and the first-sibling dedupe are ported. `CanSaveToRelationship` refuses anything that is not `HasOneOrMany` (`src/Schema/Components/Fields/Concerns/CanSaveToRelationship.php:431-433`), so the singular family is new code rather than a widening. The consumer shows no form sub-section saving to a singular relation (0 of 7 `->relation()->updateOrCreate()` sites qualify), and the verdict rests on the 1.0 bar the Slider verdict set, faithfulness over a subset.

## D6. Inline form fields inside an action modal

**The question.** In v5, `live()`, `$set` and `afterStateUpdated()` work in a modal because the modal's schema is bound to the page's own Livewire component (`actions/src/Concerns/HasSchema.php:45-47`). In Oriel the page wires its reactive endpoint only onto `Form` nodes (`src/Page.php:208-264`, the gate at `:244-245`), while `OrielModal` already synthesizes a client-side form node for its fields with no endpoint (`../oriel-vue3/src/components/OrielModal.vue:233-235`). The map's sub-question, who owns the re-evaluation endpoint given the submit endpoint is the application's, does not separate a modal from a page form: a page `Form`'s submit endpoint is the application's too, and its re-evaluation endpoint is the page's.

**VERDICT, verbatim: "Page endpoint reaches modals (Recommended)"**

**FILED at M, additive.** One reactive channel: the page treats an action's modal schema as a reactive scope and emits its own endpoint on the action node as a new optional prop, which `OrielModal` hands to the form it already synthesizes, so ADR-0048's re-evaluation and ADR-0074's orphan notice arrive through the existing `OrielForm`. The load-bearing cost is record scope: a row action's modal re-evaluates against its record, so the request carries the action's address and the record key.

## D7. The default page-size list (BUILT, and a divergence nobody had elected)

Found while re-deriving D2. Oriel offered `[10, 25, 50]` by default; v5 offers `[5, 10, 25, 50]` (`getPaginationPageOptions()`, `tables/src/Table/Concerns/CanPaginateRecords.php`). ADR-0055 cited v5's list and no record elected the difference.

**VERDICT, verbatim: "Adopt and execute now"**, against the recommendation to file it.

Built as a BREAKING wire change: the default is v5's list, and the 42 fixtures that carry it gain the five, with one PHP pin moved (`tests/TableTest.php:129`). The starting size stays ten because ten is offered, so no row count moves anywhere. The playground registers a global `Table::configureUsing(paginationPageOptions([10, 25, 100]))`, which masks the default on every demo table, so the change is visible to a consumer and invisible to the demos.

## Map item 8, deferral inside a form: INVENTORIED, NOT PUT

The row stays DECIDE and was not put, as the sitting's scope required. **Its price rests on a premise that is false at HEAD.** ADR-0099 priced the form-bound half at L to XL behind a form-state record, on the reading that `OrielForm` seeds its state once and `useForm` deep-clones those defaults, so a field arriving on a follow-up could never post. The clone is real (`@inertiajs/vue3` 3.6.1, `useForm()` clones eagerly), but `OrielForm` already widens its posted key set after setup: a deep `watch` on the form's node registers every field that appears through `form.defaults(seeds)` (`../oriel-vue3/src/components/OrielForm.vue:987-1029`, shipped with ADR-0048 for revealed fields). So the map's own falsifier for dropping the size to M, "a form whose fields can be added after setup without re-seeding", fires on a reading of shipped code. What remains unpriced is the server half: serializing a withheld container's fields in form context on a follow-up, and lifting `Component::refuseDeferredContainers()` (`src/Schema/Component.php:731`). The research slice that inventoried this reported the falsifier's path CLOSED, from the eager clone alone; the hand re-run found `defaults()` beside it, and the slice's claim is recorded as refuted here.

## The second rider: a poll reverting the address bar (CONFIRMED AND FIXED)

ADR-0099's found-and-filed 2 reasoned that a region poll, an async reload without `preserveUrl` that nothing supersedes, could take a newer visit's query off the address bar. **Confirmed by execution**: on `/oriel-defer-loading` the feed region's poll tick was held in the browser, the page's projects table was sorted, and releasing the tick took `?sort=budget` off the address bar (`location.search` became empty) while the held tick was sent rather than cancelled. Fixed in the one shared function Stat, Chart and Table polls all route through (`../oriel-vue3/src/composables/orielPoll.ts`, `preserveUrl: true`, the rule a deferred follow-up already follows), with a request-level pin in `tests/orielPoll.test.ts` (rule 9) and the browser pin in `tests/Browser/OrielDeferLoadingTest.php`. The mutant, deleting the option, reds both layers with both bundles rebuilt.

A sibling is filed and not confirmed: a tick sent before a sort IN ITS OWN REGION still lands after it and puts the older rows back, because `preserveUrl` fixes the address bar and nothing supersedes a poll. The follow-up's supersede rule (ADR-0099 delta 5, first rule) is the shape a fix would take. No demo has a sortable polled table, which is why this was reasoned rather than executed.

## Corrections this sitting found

1. **The map's DECIDE tallies were stale three ways.** "Three of the seven carry `—`" (`gap-to-one.md:27`), "four do" (`:42`) and "4 deliberately unsized" (`:46`) were all wrong against the guard's own row pattern, which counted five, and the size distribution on `:46` was two sessions old.
2. **`content()` is at `src/Page.php:713`, not `:512`**, and v5's widget schemas are at `panels/src/Pages/Page.php:443-453` and `:455-465`, not from `:439`.
3. **There is no `Page::applyReactive`.** The reactive distribution the map cites is `prepareReactiveForms()` at `src/Page.php:208`, with the `Form` gate at `:244-245`.
4. **v5's closure receives eight injections, not six**, the tuple `sort` being the one the map and the inventory both missed.
5. **The pagination row cited a clone that no longer exists** (`/tmp/filament-v581/...:35-40`); at v5.8.4 the Simple branch is `tables/src/Concerns/CanPaginateRecords.php:37-42`.
6. **"A flat `content(): array` cannot express two independently positioned, independently columned regions"** (the Resource-page widgets row) is false as a statement about a list, since two `Grid`s with their own columns and visibility are exactly that, and true in effect on an INHERITED resource body, which is what D1's hooks answer.
7. **ADR-0099's form-deferral premise is false on the client half** (above), and so is the research slice's report that the falsifier's path was closed.
8. **`fixtures/pages/view-record.json` already differs from `ViewRecord`'s real output**: a bare action where the page emits a `Flex`. The D1 build reconciles both.
9. **The pagination filing's premise named the wrong half**: "the default of 10" was a hard-coded ten, not a default the author set, and v5 has no blank-select case at all.

## Filed, not built

- **D1, the resource-page header hooks (S)**, closing `View page` and `Resource-page widgets` together, with the Create move (BREAKING against ADR-0029 R5) and the two residues named above.
- **D3, `records(Closure)` (M).**
- **D4, `paginationMode(Simple|Cursor)` (S-M)**, with the cursor clamp.
- **D5, container `relationship()` for HasOne, MorphOne and BelongsTo (M-L).**
- **D6, the page's reactive endpoint reaching action modals (M)**, with record scope.
- **A poll tick landing after a same-region sort puts older rows back (XS-S, reasoned, not confirmed).**
- **Map item 8 stays DECIDE**, its client-side prerequisite dissolved and its server half unpriced.

## Verification

- Core: `php8.5 vendor/bin/pest -p` 3701 passed against a session-start 3695, the six new tests the whole delta; PHPStan level 9 clean; Pint clean.
- Renderer: `npm test` 1783 passed, 1 skipped, against 1782 and 1; typecheck, lint (0 errors, the 2 pre-existing warnings) and build green; the `preserveUrl` literal counted 2 to 3 in `dist/index.js` and in the served playground bundle.
- Playground: the non-browser suite, and the browser suite WHOLE in both modes with the axe verifier after each (results in the session report).
- Rule 6 does not bind: nothing shipped depends on middleware the testing environment disables; the poll is a GET.

## Amendment 2026-09-24 (later the same day): D1 and D4 built, the poll sibling fixed, map item 8 priced (ADR-0101)

The first verdict-execution bundle built D1 and D4 as filed and recorded them in [ADR-0101](0101-resource-page-headers-and-count-free-pagination.md). Four things it found belong beside the verdicts here.

- **D1's item 2 shape was right in substance and needed three measured details**: the header degrades to a bare `Heading` or a `Stack` when it holds no actions, which kept the create and edit envelopes byte-identical; the actions need their own `Flex` with `grow(false)`, without which the row splits in half; and the actions sit level with the heading's top where v5 centres them against a subheading. The recipe this record added to `docs/15-pages.md` was never rendered, and rendered verbatim it painted its button mid-row; it is corrected and pinned by a browser test.
- **D1's residue 4 named one `filteredQuery()` refusal where there are two**: a `maxSelectableRecords()` cap the matching set exceeds refuses too. Both are one read-only sibling at S, filed.
- **D4 needed two refusals the filing did not name**: a cursor cannot order by a relation or JSON path (measured: `cursorPaginate()` failed on the subquery), and a selectable table still carries the matching total, which v5 counts in the same case.
- **The poll sibling filed as reasoned is CONFIRMED BY EXECUTION and FIXED**, with the supersede rule a deferred follow-up already follows. **Map item 8's server half is PRICED at M**, and the price the research slice returned (S-M) missed a submit sent before a withheld section arrives.

## Amendment 2026-09-24 (a third time that day): D3 and D6 built, map item 8 decided (ADR-0102)

The second verdict-execution bundle built D3 and D6 as filed and put the one question this record inventoried without putting, and [ADR-0102](0102-the-custom-data-source-and-the-modal-reactive-scope.md) records all three. What belongs beside the verdicts here:

- **Map item 8 was put: VERDICT "Build M + price the rest"**, against the recommendation to build the M alone. Filed: the M for layout containers in a page form, the pre-arrival submit included, and a pricing rider for Wizard-step, Repeater-item and Builder-block deferral. The gap map has no DECIDE row left.
- **D3's grounds moved in two places.** v5 does not disable grouping on a records table; it still draws a header per run, over an order it never gave the closure. And reorder's missing guard is a fatal on persist rather than an inert control. Both are refused, as filed.
- **D6's record scope dissolved.** "A row action's modal re-evaluates against its record" rested on a record injection no Oriel form closure has ever had (`ReactiveContext::namedBag()` holds `$get`, `$set` and `$operation`), so no record rides the request and the map's falsifier for the M fired. The address that does ride is the action's key and its region. The missing `$record` is general to every form, so ADR-0102 filed it and corrected the `Closure utility injection` row from `full` to `partial` rather than building it into modals alone.

## Amended by ADR-0147 (2026-10-20)

D1's line that the base Page takes no header member still holds. ADR-0147 D32 generalises the resource pages' header hooks into an opt in trait, `Oriel\Oriel\Pages\Concerns\InteractsWithHeader`, which any Page may use, with `content()` returning `$this->withHeader($body)`; the resource pages' trait is a thin layer over it. A plain page overrides `getHeading()` and `getSubheading()` rather than setting v5's properties, because PHP refuses a class that redeclares a property its own trait declares with another default.

## Amended by ADR-0154 (2026-11-25)

"What is Panel-only, and stays refused under every answer" (`docs/adr/0100-the-page-header-doctrine-sitting.md:33`) no longer covers breadcrumbs, and the Panel's definition (`:13`) is read without "breadcrumbs" in its parenthesis; the decision text stays as written. v5 derives them from resource registration under the Panel; Oriel derives them in `Page::getBreadcrumbs()` and the resource pages, sends them as the `orielBreadcrumbs` page prop and draws them in a Vue component, so no Panel gates them. Sub navigation, the render hook injection points and the page table widget bridge stay refused.

## Amended by ADR-0173 (2026-12-09)

D1's line that `$maxContentWidth` is reached "through `extraProps()` to the application's own layout" (`docs/adr/0100-the-page-header-doctrine-sitting.md:33`) is superseded: a `Page` now declares `$maxContentWidth` and `getMaxContentWidth()` as v5 does, and sends the value as the page prop `maxContentWidth`, which `OrielShell` reads over its own `maxContentWidth` prop (default 7xl). An `extraProps()` entry of that name still works, since extra props are spread last. The decision text stays as written.

## Amended by ADR-0179 (2026-12-10)

"What is Panel-only, and stays refused under every answer" (`docs/adr/0100-the-page-header-doctrine-sitting.md:33`) no longer covers the `PanelsRenderHook` injection points as a class. ADR-0179 builds typed render hooks, which return nodes and never markup: twenty of the page points are served from the server, among them the page's start and end, the heading, the header actions, both widget bands and the list and related records tables. The points in the shell and in sub navigation need the renderer, and the head, style, script, sign in form and tenant menu points stay refused with their reasons in that record. The decision text stays as written.
