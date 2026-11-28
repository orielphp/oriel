# ADR-0167: Record sub navigation and the related records page

Date: 2026-11-28
Status: accepted and built (2026-11-28). The maintainer's decision: "If filament has all three, let's build all three" (the three sub navigation positions, the record sub navigation and the related records page). It lifts ADR-0139's "sub navigation stays refused as panel chrome" and builds the page ADR-0138's gap map parked as "the whole page for one relation".

## v5, read at source (5.9.0)

`filament/src/Pages/Enums/SubNavigationPosition.php` (Start, End, Top). `Resources/Resource/Concerns/HasNavigation.php`: `$subNavigationPosition`, `getSubNavigationPosition()` (the panel's default is Start, `Panel/Concerns/HasSubNavigation.php:21`) and `getRecordSubNavigation(Page $page): array`, empty. `Resources/Pages/Concerns/InteractsWithRecord.php:121-131`: a record page's sub navigation is the resource's, with `['record' => ...]` as the parameters. `Pages/Concerns/HasSubNavigation.php:163-200` `generateNavigationItems()`: each page that `shouldRegisterNavigation($parameters)` and `canAccess($parameters)` yields its `getNavigationItems()`, active by route. `ViewRecord.php:198` asks `canView($record)`, `EditRecord.php:425` `canEdit($record)`; labels "View" and "Edit", icons eye and pencil square. `Resources/Pages/ManageRelatedRecords.php`: `canAccess()` asks the related model's `viewAny` (`:110-133`), breadcrumb and navigation label the relationship title, title "Manage :label :relationship" (`:337-346`), icon rectangle stack. The demo's `PostResource` returns View, Edit and ManagePostComments with `SubNavigationPosition::Top`.

## Decision

- `Oriel\Oriel\Pages\Enums\SubNavigationPosition` with v5's cases and values. `Resource::$subNavigationPosition`, `getSubNavigationPosition()` (Start by default) and `getRecordSubNavigation(Page $page)`.
- `Page::generateNavigationItems(array $components)` under v5's name, returning `{label, url, icon?, active?}` items: each page's `getSubNavigationUrl($parameters)` answers null when the reader may not open it (View: the `view` policy; Edit: `canWrite('update')`; ManageRelatedRecords: the related `viewAny`; any: `shouldRegisterNavigation()`), and the page drawing it is `active`. Record pages pass `getSubNavigationParameters()`: the record and the resource.
- View, Edit and ManageRelatedRecords wrap their content (header widgets, body, footer widgets; the heading and header actions stay above) in a new `sub-navigation` node, props `items`, `position` (omitted for start) and `label` (chrome `resources.sub_navigation`, "Record pages", the nav's accessible name). Three new fixtures, one per position. No protocol schema change: the node schema is generic.
- `Oriel\Oriel\Resources\Pages\ManageRelatedRecords` names a relation manager (`$relationManager`), draws its declared table eagerly (not lazily, as v5's page table) at `/{record}/{manager slug}` with its re-evaluation POST, registered by `Resource::routes()` for any page in `getPages()` that extends it, named `{slug}.{page name}`; `getUrl()` accepts any declared page name. Its writes are the manager's routes, already scoped to the owner and authorized per ADR-0124 and ADR-0155; no new write route.
- The renderer's `OrielSubNavigation` draws a labelled `nav` of Inertia links, the current one `aria-current="page"`: Start and End a column beside the content from `lg` (End after it), Top a tab row above it. The `layers` icon is registered as a built in.

## Divergences

- The related records page names a manager instead of declaring `$relationship`, `table()`, `form()` and `infolist()` itself, so one manager serves the edit page and its own page.
- Navigation groups, badges and child items inside a sub navigation are not drawn; v5's select below `lg` is a stacked list.
- The edit and view pages' navigation labels are "Edit" and "View" (v5's), where they fell back to the page title before; only a sub navigation reads them.

## Tests

Core `tests/RecordSubNavigationTest.php` (8): the three items at Start with the current one marked on edit and on view, Top and End, an item the policy refuses absent beside its positive control, no node on a resource declaring none, the related page's title, crumbs, rows of the owner only and its create action posting to the owner's manager route, 404 for a missing owner, 403 under a refusing `viewAny`, and a write through the manager scoped to the owner. `BuilderParityTest` reproduces the three fixtures. Renderer `tests/sub-navigation.test.ts` (5): each position from its fixture, the named nav, the links, the content, the single `aria-current`. Owed browser proofs: the painted layout per position at desktop and phone width, keyboard order, and an axe scan in light and dark.

## Amendment 2026-11-28: a write lands back on the page

The integrator's browser flow found the related records page's writes landing on the owner's edit page, as every manager write did, so editing a comment on a post's Comments page left the page. `RelationManager::getRedirectUrl()` now returns the related records page drawing that manager when the write's previous url is that page, keeping its query and reading only the path, so the redirect stays on the application's own url; every other write lands where it did (`tests/RecordSubNavigationTest.php`, red first). A manager below a view page still lands on the edit page, a difference from v5 left as it was (reported, not aligned).

## Amendment 2 (2026-11-28): every page drawing a manager

The amendment above covered the related records page only; a manager drawn below a View page still landed its writes on the Edit page, where v5's actions stay on the page the reader is on. `RelationManager::getRedirectUrl()` now also returns the owner's view or edit page when the write's previous url is that page (path compared, query kept), so the three pages a manager is drawn on under a resource (view, edit, related records, a nested child resource's included through the owner's parameters) keep the reader where they were; any other previous url, another record's page or another host lands on the edit page as before. Test: core `tests/RecordSubNavigationTest.php` "lands a manager's write back" (view and edit with their query, the list page, another record, another host, no referer).
