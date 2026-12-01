# ADR-0161: Charts, widgets and dashboard filters

Date: 2026-11-26
Status: accepted and built in part (2026-11-26): members 1, 2, 3, 5 and 6 built, member 4 and `HasFiltersAction` not. Framework lane of the showcase rebuild (maintainer decision of 2026-11-26: feature parity with the Filament demo). One section per member, in priority order; choices nothing settled were defaulted to v5's shape and are listed under Defaulted.

## Context

The Filament demo's Shop dashboard filters every widget from one live form, and three visual reviews of the playground's copy (`oriel-showcase-groundwork/review-shop*/REVIEW.md`) found chart, sparkline, table span and repeater defects. ADR-0059 settled widgets as nodes a page builds: a Stat and a Chart node, a table widget is a Table, a dashboard is a Page holding a Grid. Each member below starts from that.

## Member 1: the dashboard filters form

**Where v5 does the work (re-read 2026-11-26 at `5.x`, `packages/panels/src`).** `Pages\Dashboard\Concerns\HasFilters` holds `public ?array $filters` under `#[Url]`, so it rides the URL as `filters[...]`. `mountHasFilters()` takes the URL's filters, else (when `persistsFiltersInSession()`, default true) the session's under `getFiltersSessionKey()`, turns the strings `'null'`, `'true'` and `'false'` into their values (`normalizeFilterValuesFromQueryString()`), fills the filters form and stores the filters in the session; `updatedFilters()` stores each change. `HasFiltersForm::getFiltersForm()` builds a schema with `columns(['md' => 2, 'xl' => 3, '2xl' => 4])`, `live()` and `statePath('filters')`, handed to the page's `filtersForm(Schema $schema)`; the `Dashboard` page draws it above the widgets. Widgets using `InteractsWithPageFilters` receive the filters as the reactive `$pageFilters` (`$this->filters` kept as an alias). `HasFiltersAction` uses the same `HasFilters` with `FilterAction` (`Pages\Dashboard\Actions\FilterAction`): a gray funnel header action opening a `md` slide over, filled from `$filters`, whose submit replaces them.

**Decision.** `Oriel\Oriel\Pages\Dashboard\Concerns\HasFilters` and `HasFiltersForm` under v5's names. `Page::__invoke()` calls a page's `mountHasFilters()` when it has one, before anything builds, so `$this->filters` is set for `content()` and every region. It reads `filters` from the query, else the session (`oriel.dashboard.{sha256 of the class}.filters`), normalizes the three literals, and stores the result unless `persistsFiltersInSession()` answers false. `getFiltersForm()` returns the page's `filtersForm(Form $form)` over `Form::make(<the request url without filters>)->method('get')->live()->statePath('filters')`, filled from `$filters`. Two new Form setters carry it, under v5's schema names and refused on any form that is not a GET form: `live()` (wire `live: true`) and `statePath(?string)` (wire `statePath`). The renderer draws a live GET form with no submit, and 150ms after its state last changed (Livewire's live debounce) submits it as a visit with `preserveState`, `preserveScroll` and `replace`, its body nested under the state path, so the query becomes `?sort=name&filters[startDate]=...` and every widget is built again for the new filters. A newer change cancels a visit in flight, as any Inertia visit does.

**Divergences.** No dashboard class places the form: the page puts `getFiltersForm()` in its `content()`, and the schema's default columns are not applied (the demo wraps its fields in a Section with its own). Page code reads `$this->filters`, since a widget is a node the page builds, not a component with `$pageFilters`. When the session supplies the filters, the URL is not rewritten to show them, where Livewire's `#[Url]` would. The filters are not narrowed to the form's fields, as in v5. `HasFiltersAction` and `FilterAction` are not built: a header action's modal form posts to its action route, and a GET modal visit is a seam of its own (not started).

**Amendment (2026-11-26, verification).** Two defects found and fixed. A value a field refuses (`filters[statuses]=paid` for a multiple select) was refused with a 422 only after `mountHasFilters()` had stored it, so every later visit without filters read it back and was refused again: the session now keeps the filters from `updatedFilters()` (v5's name), which `Page` asks once the envelope has built, so a refused value is never kept. The options route and the tab badges route build the page's content without `__invoke()`, so they read `$filters` as null: both now mount the filters too. A partial reload that builds only a region does not store the filters (the visit that drew the page did). `Form::live()` took `(bool $condition)`, where v5's `Schema::live()` takes `(bool $onBlur = false, int|string|null $debounce = null, bool|Closure|null $condition = true)`, so `live(true)` meant onBlur in v5 and on in Oriel: it now takes v5's signature, and refuses `onBlur` and `debounce`, which the form's fixed 150ms visit does not honour (a gap, not built). Not narrowed further: v5's session key adds the tenant's key (Oriel has no tenancy), and v5 re-renders only the widgets that use `InteractsWithPageFilters` when a filter changes, where Oriel's visit rebuilds every widget on the page.

**Amendment 2 (2026-11-26, the cleared filter).** The open clear recorded above is fixed in the renderer. What travels: an HTML GET form sends nothing for an emptied multiple select (and an empty value for an emptied text field), and Laravel has no query spelling for an empty list, so a list cannot say "present but empty" on its own. v5 keeps the emptied state (`{statuses: []}`) on its Livewire component and stores it in the session from `updatedFilters()`. Decision: a GET form with a `statePath` sends an empty list as an empty value (`filters[statuses]=`), the spelling a browser uses for an emptied text field. Laravel's `ConvertEmptyStringsToNull` reads it as null, so `$filters` is `['statuses' => null]`: present, so the session is not read back, and stored, so the next visit without filters keeps the clear. The field fills with no default and draws empty. Divergence: v5 keeps `[]` where Oriel keeps null. An application that removes `ConvertEmptyStringsToNull` receives an empty string instead. Tests: renderer `tests/live-get-form.test.ts` "sends a cleared list as an empty value" (red before the change), core `DashboardFiltersTest` "keeps a filter the reader cleared" (the server half, which already held).

**Tests.** `tests/DashboardFiltersTest.php` (the traits did not exist before the change), renderer `tests/live-get-form.test.ts` (the live test failed with the source change stashed; the second test is the positive control).

## Member 2: chart legend, outlines and empty labels

**Where v5 does the work (`packages/widgets/resources/js/components/chart.js`, v5.9.0 and `5.x`).** `Chart.defaults.plugins.legend.position = 'bottom'` and nothing hides it, so every chart, a single series and a pie or doughnut included, draws its legend below. `normalizeDatasets()` keeps a dataset's own `borderColor` (`??=`), giving a bar series without one its fill darkened; `applyChartColors()` outlines a pie, doughnut or polar area's arcs in the colour of the surface behind the chart. `ChartWidget::getData()` is handed to Chart.js as is, so an empty chart needs no labels.

**Decision.** The renderer draws the legend below every chart. A series' own `borderColor` (fourth argument of `dataset()`) now wins; without it a series is outlined in its own `backgroundColor` when it has one, a slice chart in the card colour (`--card`), and otherwise in its fill, never in the primary colour around another fill. Core asks for `labels()` only when some series has values, so a bar chart whose every series is empty draws its empty state with no placeholder label.

**Divergences.** A bar series' outline is its fill, not the fill darkened by 20 percent. A line, radar or area series with its own `backgroundColor` and no `borderColor` is outlined in that fill, where v5 leaves its outline to the chart's theme border colour (only a bar and a scatter series take theirs from the fill in v5's `normalizeDatasets()`); v5 also darkens a slice chart's legend swatch outline, which Oriel does not. ADR-0059's legend rule (drawn only beside a second series) and the renderer test that pinned the border colour as a mapped key are reversed here.

**Tests.** Red first: core `WidgetNodesTest` "draws a bar chart whose every series is empty with no labels" (threw before the change), renderer `tests/chart-dataset-options.test.ts` "a dataset's outline" and "the legend" (6 failed before the change).

**Amendment (2026-11-28, outlines as v5).** The outline divergences above are reversed: an area fill is translucent, so a line drawn in it was almost invisible (the Shop dashboard's "Orders Year-over-Year" and "Customer Growth"). The renderer now follows v5's `normalizeDatasets()` for every type. A series' own `borderColor` wins. Otherwise a bar series with its own `backgroundColor` is outlined in that fill darkened by 20 percent and hovers darkened by 30 (Chart.js' own `color().darken()`, the helper v5 calls), a scatter series with its own `backgroundColor` is outlined in it, and every other series is outlined in its series colour (the `color` argument of `dataset()` or the palette), where v5 uses its single theme colour; slices stay parted by the card colour. A line or scatter series fills its points with its outline unless it names `pointBackgroundColor`. BREAKING for a line, radar or bubble series that set only `backgroundColor`: its outline moves from that fill to the series colour. Not aligned: v5 darkens a slice chart's legend swatch outline. Tests: renderer `tests/chart-dataset-options.test.ts` "outlines a %s series given only a backgroundColor as v5 does" (line, radar and bubble red before the change), "darkens each of a bar series' own fills", "fills a %s series' points with its outline".


**Amendment (2026-12-01, frame, grid and borders as v5).** Three differences no record chose, found at a phone's width by the round 20 review. A chart without `maxHeight()` was a fixed 16rem tall; v5's frame is `aspect-square`, and `@sm:aspect-[1.5]` from a 24rem wide section body (`widgets/resources/css/chart-widget.css`), so the HR dashboard's "Project Health", whose rotated labels took most of the 16rem, had about 70px of plot. Every chart drew vertical grid lines and axis borders where v5 sets `scales.x.grid.display`, `scales.x.border.display` and `scales.y.border.display` to false (`widgets/resources/js/components/chart.js:120-129`). A scatter or bubble chart got no themed scales at all, so its grid kept Chart.js's dark default on a dark card, where v5 themes the x and y grid of every type (`chart.js:277-278`). The renderer now draws v5's frame (the empty state and the lazy placeholder's chart body too, so nothing moves when the chart lands), hides the x grid and both borders, and themes every chart with x and y axes; a slice chart's scales stay Chart.js's. `maxHeight()` keeps its height. BREAKING for a page laid out around the old 16rem (docs/releases/1.0.md). Tests: renderer `tests/chart-scales-frame.test.ts`, `tests/fixture-rendering.test.ts` (the lazy placeholder).
## Member 3: the stat sparkline

**Where v5 does the work (`widgets/resources/views/stats-overview-widget/stat.blade.php`, `resources/js/components/stats-overview/stat/chart.js`, `resources/css/stats-overview-widget.css`).** `$chartColor = $getChartColor() ?? 'gray'`, and `getChartColor()` is `chartColor ?? color`, so an uncoloured stat's sparkline is gray. The line is the colour's 500 shade (gray 400) and the fill below it its 50 shade (`color-400/10` in dark), a light tint. The line plots with Chart.js' own scale.

**Decision.** The renderer falls back to gray, strokes the line in the colour and fills it with `color-mix(in srgb, <colour> 10%, transparent)`. A series whose values are all equal gets a y scale from that value to one above it, so it draws as a flat line along the bottom with nothing filled; Chart.js' own padding of a flat range drew it at mid height over a filled block, which on a zero series read as a solid bar.

**Divergences.** The tint is ten percent of the token, not v5's separate 50 shade. The flat series rule is Oriel's own: v5 leaves it to Chart.js.

**Tests.** Red first: renderer `tests/stat-sparkline.test.ts` (3 failed before the change).

## Member 4: lazy widget loading

**Where v5 does the work.** `Widgets\Concerns\CanBeLazy` defaults `$isLazy = true`, so every widget draws a placeholder and loads its data after the page.

**Not built.** The seam exists: ADR-0070's `DeferredRegion` (and `whenVisible()`) defers a region of widgets, opt in, and ADR-0059's amendment and the `Widget lazy loading and chart chrome` row settle that deferral is opt in where v5 defers every widget by default. Making it the default would change every page's first response and every region's shape, so it is a decision for the maintainer, not a defect fix.

## Member 5: a table's span in a grid

**Where v5 does the work.** `Widget::$columnSpan` and `$columnStart` apply to every widget, a `TableWidget` included; the demo spans its flagged orders table across the dashboard (`columnSpan = 'full'`).

**Decision.** `Table::resolveProps()` assembled its props without the shared bag, so `columnSpan()`, `columnStart()` and `columnOrder()` on a table were dropped and a table in a grid always took one track. It now appends the bag, as every other node's props carry it; the table writes nothing of its own there. The renderer's grid already reads the span off the child node.

**Tests.** Red first: core `WidgetNodesTest` "keeps a table widget's column span and start inside a grid" (no `columnSpan` before the change; its second half is the positive control).

## Member 6: the table repeater on a phone

**Where v5 does the work (`forms/resources/css/components/repeater.css`, the `.fi-fo-table-repeater` block from line 154, v5.9.0).** The table is `display: block` with its `<thead>` hidden and each row a padded grid of blocks, so every field stacks with its label; under `@supports (container-type: inline-size)` the wrapper is a container and from `@xl` (36rem) the table, header group, rows and cells take their table display back and the field labels hide.

**Decision.** The renderer does the same with Tailwind's container variants: the wrapper is an `@container`, the table, `<thead>`, `<tbody>`, rows and cells are block (rows a `grid gap-4 p-4` card) below `@xl` and table parts from it, and each cell shows its field's label below `@xl` (`not-sr-only!` on `[data-slot=field-label].sr-only`, the label the table gives the cell's own field; amended 2026-11-26, since the unqualified selector also hid a radio's or checkbox list's option labels from `@xl` up) and hides it again from it. This reverses ADR-0064's semantic table at every viewport (amended there).

**Divergences.** The breakpoint is v5's container width (`@xl`), not the viewport's `md` the review named. Below it the table loses its row and column semantics, as v5's does; each field keeps its own label.

**Tests.** Red first: renderer `repeater.test.ts` "stacks each row as a card with its labels shown below the xl container width" (failed with the source change stashed). happy-dom evaluates no container query, so this pins the class contract; the geometry at phone width is owed to a playground browser test.

## Defaulted

Each choice nothing settled, defaulted to v5's shape unless noted, for the maintainer:

- Dashboard filters sit in the session by default and are kept for a visit whose URL has none, as v5's `persistsFiltersInSession()`; the URL is not rewritten from the session (not v5's shape, Livewire's `#[Url]` would rewrite it).
- The live filters visit debounces 150ms, Livewire's `wire:model.live` default.
- `Form::live()` and `Form::statePath()` are refused on any form that is not a GET form (narrower than v5's schema methods, which also apply to a Livewire form).
- `HasFiltersAction` and `FilterAction` are not built.
- Lazy widgets stay opt in (member 4).
- The legend sits below every chart; a bar series' default outline is its fill, not v5's darkened fill (reversed by member 2's amendment of 2026-11-28).
- The table repeater stacks at v5's `@xl` container width, reversing ADR-0064.

**Amendment (2026-11-27, ADR-0163).** Member 4 is built: widgets in a page's bands are lazy by default, as v5's.
