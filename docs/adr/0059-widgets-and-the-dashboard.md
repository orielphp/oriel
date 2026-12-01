# ADR-0059: Widgets and the dashboard

Status: accepted

Date: 2026-08-11

## Context

The depth election's bundle 6, and the electable output of the Panel interrogation that preceded it. The parity row had carried `missing` beside `rejected` Panel rows for long enough that the label looked inherited, and the 2026-08-07 audit found that it was: the widgets package has no Panel dependency, and this document's own prose had said so since it was written.

That audit's decomposition became this session's working hypothesis, and the session's job was to test it rather than execute it. A Stat is a schema `Component` of scalars; a chart hands a data blob to Chart.js; a `TableWidget` is a table with a heading ADR-0044 already ships; a Dashboard is an ADR-0021 `Page` holding an ADR-0028 `Grid`. If all of that held, most of the bundle would be composition and the protocol would grow by very little.

**Every claim about v5 below was verified against v5.7.6 from source**, the current stable at the time of writing, with the vendored v5.6.7 tree read for structure and every difference between the two called out. That mattered more than usual here: two of this record's load-bearing findings are things that CHANGED between those versions.

## What the research corrected before any code was written

**The chart is not a static blob.** The parity row said a chart widget "hands a static data blob to Chart.js once inside a `wire:ignore` container", and that is half right. The first blob is baked into an Alpine `x-data` attribute at first render, but `ChartWidget::rendering()` re-checksums the data on every Livewire render and dispatches an `updateChartData` event that an Alpine listener applies in place. The `wire:ignore` subtree is live-updated through an event bus. So the chart's liveness IS the poll, which coupled D1 and D2 more tightly than the filing assumed.

**`CanPoll` is on by default.** `protected ?string $pollingInterval = '5s'`, byte-identical in 5.6.7 and 5.7.6, used by `ChartWidget` and `StatsOverviewWidget`. `TableWidget` does not use the trait at all; its polling comes from the `Table`'s own `poll()`.

**v5's canvas accessibility is version-dependent, and current stable is not "nothing".** At v5.6.7 the chart canvas is bare: no role, no label, no fallback content. At v5.7.6 it carries `role="img"` and an `aria-label` built from the heading and description, with a WCAG 1.1.1 citation in the blade comment. The Stat sparkline went the other way and is now explicitly `aria-hidden="true"`, commented decorative.

**The inert-control streak ENDS at twenty-five.** At current stable the widgets package has no inert control that this session could find. The one defect it did have was real and is already fixed: at v5.6.7 `Stat::generateChartDataChecksum()` returned `md5(json_encode($this->getChart()) . now())`, so a value whose entire purpose is change detection changed on every call, and every five-second poll tore down and rebuilt every sparkline's Chart.js instance. v5.7.6 drops the timestamp, adds a `HasChartData` trait that compares per-stat checksums server-side, and switches the client to an in-place data update. Reporting a clean package is the finding; there was nothing here to decline to reproduce.

## Decisions

Locked at a maintainer checkpoint under the ADR-0016 protocol v3, two rounds as announced. **Two verdicts elected against the recommendation**, and both are recorded as such.

### D1 — Chart.js, for the chart AND the sparkline

The third labelled standing-rule-2 exception, taken and bounded exactly as ADR-0056's and ADR-0057's are.

The alternatives were measured rather than argued, in an isolated Vite library build against an empty-entry baseline of **72 bytes raw / 94 gzipped** (vite 8.2.1, default minifier, `gzip -9`). EasyMDE is re-measured on the same toolchain so the comparison is like for like, since ADR-0056 and ADR-0057 measured under an older esbuild-minify configuration.

| candidate | raw | gzip |
| --- | --- | --- |
| chart.js, sparkline registration only (v5.7.6's own six parts) | 186,697 | 55,985 |
| **chart.js, modular (what ships here)** | **246,180** | **72,388** |
| chart.js, full `registerables` | 262,588 | 76,455 |
| chart.js/auto (what v5 imports) | 262,624 | 76,474 |
| *EasyMDE, same toolchain, for scale* | *423,998* | *117,642* |
| *Tiptap, v5's default toolbar set (ADR-0057's figure)* | *662,622* | *178,810* |

**Chart.js is the LIGHTEST of the three exceptions**, not the heaviest, which is the opposite of what the previous two records had to say about their own.

**The bounds:**

- **Pinned** at `^4.5.1` (current stable, and the version v5 itself resolves). MIT. One runtime dependency, `@kurkle/color`.
- **An OPTIONAL peer dependency**, so a consumer whose pages carry no chart and no sparkline installs nothing.
- **Externalised and dynamically imported.** Verified rather than assumed: `dist/index.js` contains no Chart.js source and the `import("chart.js")` survives as a bare specifier. Measured: **the renderer's own dist grew 12,686 bytes raw and 3,749 gzipped** for the entire feature. Verified one level further out in the playground's real build, where chart.js lands in its own dynamic chunk (`isDynamicEntry: true`, 203,062 bytes raw / 68,718 gzipped) reached only from the renderer's chunk, and the main app chunk contains none of it.
- **Registration is MODULAR**, where v5 imports `chart.js/auto`. This is v5's own direction rather than a micro-optimisation: its sparkline made the same move between 5.6.7 and 5.7.6 and its shipped asset fell from 206,491 bytes to 148,033.
- **The OUT list, stated rather than discovered later**: `chartjs-adapter-luxon` and `luxon`, which v5 bundles for its time scale. No `TimeScale` or `TimeSeriesScale` is registered, so **a date axis is a category axis whose labels the server formatted**. A server-driven framework can always do that, and it keeps two dependencies and a date-formatting dialect out of the renderer.
- **A major bump is an ADR**, not a dependency update.

**The maintainer elected the sparkline into this too**, against the recommendation. The recommendation was a hand-rolled SVG polyline at zero bytes, on the ground that v5.7.6 marks its own sparkline canvas `aria-hidden="true"` and calls it decorative, so nothing it conveys is unavailable elsewhere. The election is v5-literal and it costs nothing at the margin: the sparkline's registration set is a strict subset of the chart's, so both share one dynamic import and one registration, where v5 ships two separate assets.

### D2 — the poll interval rides the NODE

The filed decision, elected here, and the second verdict taken against the recommendation.

The recommendation was to put `pollingInterval()` on the ADR-0039 `Region`, on a rule-10 reading: v5 puts it on the Widget because in Livewire a widget IS its own component, its own independently re-renderable unit, and Oriel's equivalent unit is the region. The maintainer elected v5's literal placement instead. So the interval rides the node and the client resolves it against the region the node happens to sit in.

**The wire.** The PHP surface takes v5's duration string (`'10s'`, `'750ms'`); the wire carries milliseconds as an integer, because a renderer should not be parsing a duration dialect. The key is omitted entirely when polling is off.

**Two divergences from v5 at the surface**, both because v5's defaults are hazards rather than preferences:

- **Off by default.** v5's `$pollingInterval` is `'5s'`, so every chart and stats widget polls unless told not to. A page issuing a request every five seconds that its author never asked for is a cost, and canonical minimisation wants the unset case to serialize nothing.
- **A floor of one second.** v5 declares none, so `'10ms'` is accepted and turns the page into a load generator pointed at its own application. Applied twice against the same value, at registration for a literal and at serialization for what a closure resolved to, which is the ADR-0017 amendment rule.

**The stop discipline is ours, and this is the mechanism finding the record rests on.** Read out of the installed `@inertiajs/core` 3.6.1: `doReload()` hardcodes `async: true`, and `visit.async ? this.asyncRequestStream : this.syncRequestStream` routes async visits to a stream constructed `{ maxConcurrent: Infinity, interruptible: false }`. **Reload visits never cancel or de-duplicate each other**, unlike a table's `router.get`, which goes to the sync stream at `maxConcurrent: 1, interruptible: true` and self-cancels. A timer on top of that stacks requests against a slow server until it falls over.

Each stop is mapped against what Livewire's `wire:poll` actually does at the installed 4.3.1:

| edge | Livewire v4.3.1 | Oriel |
| --- | --- | --- |
| what re-renders | the whole owning component; Filament ships zero uses of Livewire's Islands, verified | the region's node list only, `only: ['regions.<name>']`, strictly narrower |
| hidden tab | THROTTLED, not stopped: the poll loop drops a tick only `Math.random() < 0.95` of the time, so roughly one in twenty still fires; `.keep-alive` opts out of even that | STOPPED, and resumed on return. A 5% leak is a worse contract to document than a clean stop |
| in flight | a poll action arriving while a message for the same component is active is cancelled outright | dropped by our own guard, since Inertia supplies none |
| errors | nothing inspects the status; polling continues at full rate forever | exponential backoff, doubling to eight times the declared interval, reset on the first success |
| `.visible` | pauses while the element is out of the viewport | not shipped; filed |
| `.keep-alive` | disables the background throttle | not shipped; the stop is unconditional |

**The sub-question the verdict left open**, restated once at the checkpoint and defaulted per protocol: two widgets in one region may declare different intervals while any reload refreshes the whole region. **One timer per region, at the shortest interval among its mounted widgets.** Every widget then refreshes at least as often as it declared, and a second timer would fetch the same payload twice.

**A polling widget outside every region is refused at serialization.** Region content travels in a sibling Inertia prop and is serialized by `Page::regionNodes()`, never through `Envelope`, so anything the envelope walk can see is by construction outside every region and has nothing narrow to reload. Refused rather than degraded to a whole-page reload, which would be a performance regression nobody opted into, and refused rather than silently ignored, because an accepted setting that does nothing is the inert control this project declines to ship in its own code as much as in v5's.

**Middleware posture.** A poll is an ordinary Inertia GET visit against the page's own route, so it inherits that route's middleware and adds no endpoint. There is nothing here for standing rule 6 to catch: no new endpoint, no non-visit transport, and nothing that depends on middleware the testing environment disables.

### D3 — two new node types, and three zero-node findings

The hypothesis was tested against the code rather than inherited, and it held everywhere. `stat` and `chart` ship. Nothing else does, and each piece that needed no protocol is recorded as a finding per the ADR-0052 precedent:

- **A stats overview is a `Grid`.** v5's `StatsOverviewWidget` builds an internal `Section::make()->schema($stats)->columns(...)->contained(false)->gridContainer()`, with the column count computed from the stat count. Oriel's `Section` has no `contained()`, so a Section would draw a card around the group where v5 draws none; the grouping is therefore a plain `Grid` and the card belongs to the tile. One fewer concept for the same picture.
- **A TableWidget is a Table with a heading.** `TableWidget.php` read in full adds exactly three things over an ordinary table: the widget card wrapper, two `WidgetsRenderHook` extension points, and `PaginationMode::Simple` plus a class-name-derived fallback heading. That heading is set on the TABLE's own `heading()` (traced: `getTableHeading()` has exactly three references in the whole tree, and only `TableWidget::makeTable()` consumes it), which ADR-0044 already ships.
- **A Dashboard is a Page holding a Grid.** No page type, no dashboard class.

The `Widget` base needed nothing either: `Component` already carries `CanSpanColumns` and `CanOrderColumns`, so `columnSpan()`/`columnStart()` were already there; `visible()`/`hidden()` already covers `canView()`; and author array order already covers `$sort`. The protocol schema has no per-type enum, so two new types cost no schema change at all.

**`chartType()`, not `type()`.** Every `Component` declares `type()` as its own wire type, so the two cannot share a name. v5 has no fluent equivalent to collide with: it declares an abstract `getType()` a subclass overrides, and its eight type subclasses (`BarChartWidget` and the rest) are all `@deprecated` at v5.7.6 and override nothing but that method. Not reproducing them is v5's own direction rather than a divergence.

### D4 — the page-level header region is RE-FILED

The candidate rider, offered and declined, with its evidence sharpened rather than lost.

The filing's claim of "four hand-rolled `Heading::make` sites" is **correct**, and a scouting pass that reported otherwise had searched the wrong repository. They are in this package: `src/Resources/Pages/{List,Create,View,Edit}Record.php`, each opening `content()` with `Heading::make($this->getTitle())->level(1)`. Two more sit in the playground. `ViewRecord` additionally hand-rolls a `Flex` to hold its Edit action, with a comment explaining that a bare `Action` in the page's `flex-col` Stack stretches to full width and reads as a form submit, and it still lands BELOW the heading where v5 draws page header actions beside it. Six sites and one concrete composition defect.

Re-filed because D1 and D2 both elected the heavier option, putting the bundle above the size the rider was offered against, and the stat vertical is this bundle's floor.

### D5 — the Stat surface joins the shared display concerns

Verified v5 names throughout. `Stat` declares locally only what v5 declares locally: `value()`, `description()`, `descriptionIcon($icon, $position)` defaulting to `After`, `descriptionColor()`, `chart()`, `chartColor()`. `icon()`/`iconColor()` come from `HasTextIcon`, `color()`/`badge()`/`weight()`/`size()` from `StylesDisplayText`, and `url()`/`openUrlInNewTab()`/`action()` from `HasDisplayInteraction`.

**Joining them surfaced a real defect in Oriel's own code**, which is the point of the exercise rather than a side effect. `HasDisplayInteraction::url()` hardcoded `PlaceholderScope::Row`, which PERMITS `{key}`. A stat has no record, so reusing the concern as-is would have accepted a placeholder that could never be substituted and rendered a broken link. The scope is now a per-consumer hook, `Row` stays the default every shipped consumer keeps (pinned by a positive control), and `Stat` selects a new `Standalone` case that refuses the placeholder at construction and again at serialization for what a closure resolved to.

**A second generalisation fell out of it.** `HasTextIcon` and `StylesDisplayText` carry per-record halves that reach for `evaluateForRecord()` and `stringOrNull()`, which lived on `CanFormatState`. Composing them onto a component whose value is authored rather than read off a record would have meant taking `formatStateUsing()` along, which is inert surface on a Stat. The three helpers move into `ResolvesDisplayClosures`, which `CanFormatState` now composes, so nothing that used it before sees any change.

**Closures resolve at serialization here, not per record.** The shared emitters defer a Closure to a per-record decoration because their other consumers have a record. A stat has none, so every closure is an ordinary ADR-0017 serialization-time closure, resolved before the emitters run, and the wire never carries a `urlPerRecord` marker a stat could not honour.

### D6 — the chart's accessible alternative

**The fallback is the feature and the canvas is the enhancement over it.**

The sources are classified rather than blurred, because only one layer of this is normative:

- **Normative.** The HTML Living Standard §4.12.5 requires content conveying "essentially the same function or purpose" as the bitmap, and only PERMITS the canvas's own fallback slot as the place to put it. WCAG 2.2 **1.1.1 (A)** is the single success criterion a bare canvas categorically fails; 1.4.1, 1.4.3 and 1.4.11 are independent visual requirements a canvas can meet on its own. `role="img"` plus `aria-label` is a conforming technique (WAI-ARIA 1.2's `img` role, permitted on `canvas` by html-aria).
- **W3C non-normative.** The WAI Complex Images tutorial prescribes a TWO-PART alternative, a short description plus a long one. The WCAG 1.1.1 Understanding page says "where possible and practical, the actual data is provided in a table", hedged, and it is the closest thing to authority the table pattern has.
- **Convention, recorded as convention.** The always-present hidden data table has NO single normative source. It is assembled from that one hedged W3C example, USWDS (self-hedged, and written about SVG), Highcharts' on-demand disclosure feature, and practitioner opinion. Deque's own article on accessible charts omits it entirely.

So Oriel ships both halves. The canvas takes `role="img"` and an `aria-label` built from the heading and description, which is what v5.7.6 does. Beside it sits a real `<table>` of the same labels and series behind a `<details>` disclosure, which v5 has no equivalent of at any version. **Visible rather than screen-reader-only**, because a hidden table serves assistive technology alone and leaves sighted keyboard, zoom and cognitive users without the same drill-down; Highcharts' shipped feature is this same on-demand shape.

**The axe blind spot, and why the role is added rather than avoided.** axe-core contains **no rule that references `canvas` at all**, verified against its rule list and a repository-wide search, so a nameless, roleless canvas passes our serious-level gate cleanly. The one rule that does engage is `role-img-alt`, whose selector `[role='img']:not(img, area, input, object)` DOES match a canvas and which does not credit fallback content as a name source. Adding the role therefore converts a missing name from silence into a Serious failure. The chart's data is asserted at the table rather than left to the scan, because the table is the only surface a canvas's numbers exist on.

`Chart::make()` requires a heading for the same reason: it is the canvas's only accessible name, and one built from nothing is one nobody can use.

## Where Oriel goes past v5

- **The chart validates its own data.** v5 memoizes `getData()`, JSON-encodes it into an Alpine attribute and hands it to Chart.js untouched, so a series shorter than its labels renders as a plausible picture of the wrong thing. Here an empty chart, an empty dataset, a series that does not line up with its axis, a non-numeric value, a point chart whose data are not points, and an unknown type are all construction errors.
- **`options()` takes an array.** v5's takes `RawJs`, an escape hatch that emits an unescaped JavaScript expression into the page. That does not port to a JSON wire and is not wanted: a configuration prop that can carry executable source is a script-injection channel.
- **The long description**, per D6.
- **The poll's stop discipline**, per D2: three of its four stops are behaviours Livewire does not have.

## Consequences

- The `Dashboard + Widgets` parity row moves from `missing` to `full`, and the Pages and panels domain's `missing` list is down to multi-tenancy alone.
- The renderer takes a third optional peer dependency. A consumer who renders no chart and no sparkline still installs and downloads nothing.
- `Region` gains a second responsibility it did not have: it is now the unit a timer addresses, as well as the unit a partial reload addresses.
- Two shared display concerns changed shape (`HasDisplayInteraction`'s scope hook, and the `ResolvesDisplayClosures` extraction), so three shipped consumers are pinned unchanged.

## Rejected

- **A `stats-overview` container node**, per D3. Its whole behaviour is a Grid with a heading, and both already exist.
- **A generic `widget` node with a kind discriminator.** It fights the protocol's own convention, where every capability is its own kebab-case type in an exact-match registry.
- **v5's eight chart-type subclasses**, which v5 has deprecated.
- **`RawJs`-style options.**
- **The page-level header region**, re-filed per D4.

## Filed, not built

- **`ChartWidget`'s widget-level palette** (`protected string $color = 'primary'`, `getColor()`). **Filed until asked, annotated 2026-08-11 (ADR-0060 Part 0c), because the capability it names already exists here in a finer form.** v5 carries ONE colour for a whole chart: `getColor()` is read once in `chart-widget.blade.php:6` and reaches `->color(ChartWidgetComponent::class, $color)` at line 101, a single class on the widget container whose custom properties the chart JS then reads for every series alike. Oriel's `dataset($label, $data, ?string $color)` is PER DATASET, so a two-series chart can already say which series is which — something v5's single palette cannot express at all. What is genuinely missing is only the convenience of setting one colour for a whole chart rather than repeating it per series, which is a default rather than a capability. It is filed rather than refused because a many-series chart with one intended hue is a real shape; it is not built because nothing has asked, and building it now would mean choosing how a widget-level default interacts with a per-dataset override for no present reader.

- **`ChartWidget`'s filter surface**, in both forms: the singular `$filter` select, and the opt-in `HasFiltersSchema` trait (`$filters`, `filtersSchema()`, the trigger/apply/reset actions). M. Note for whoever takes it: the trait is not applied by `ChartWidget` itself, so the `method_exists()` guards in v5's blade are dead code unless a subclass adds it.

  **Annotated 2026-08-11 (ADR-0060 Part 0c): the LEAN is the schema mechanism only.** `filtersSchema()` subsumes the select — anything `$filter` expresses is one `Select` inside a schema — so building both would be two filter surfaces for one job, and the narrower one would exist only to be smaller. Oriel already owns every piece the schema half needs (ADR-0051's filter forms, ADR-0039's regions as the reload unit), which is what makes this the cheaper of the two rather than the harder.

  **One clause of the elected annotation was CORRECTED on re-verification rather than recorded.** It was filed as "the singular `$filter` is v5's deprecated direction", and at v5.7.6 that is not true: `public ?string $filter = null` (`packages/widgets/src/ChartWidget.php:27`) carries no `@deprecated` attribute anywhere in the class, and `packages/widgets/docs/03-charts.md:150` still teaches it under a "Basic Select filter" heading. The reason to skip it is the one above — redundancy against the schema — not a deprecation that has not happened. Recorded this way because the depth election put the v5 column itself under interrogation, and repeating a plausible v5 claim unchecked is exactly what that finding was about.

- **Deferred region loading.** ONE filed item as of 2026-08-11 (ADR-0060 Part 0c), superseding both the widget-level phrasing that stood here and the `Inertia::defer()` deferral in ADR-0039 R4b. The two were always the same decision seen from two ends: v5's `CanBeLazy` defaults `$isLazy = true` for every widget, and ADR-0039 R4b left `Inertia::defer()` per region as "a possible later opt-in", and in Oriel a widget is a node inside a region, so there is exactly one thing that could be deferred and it is the region. Merging them also fixes a real hazard in keeping them apart: taking the widget half alone would have meant inventing a second deferral mechanism beside the region one. **Elected on first-paint demand** — it is a perceived-performance feature rather than a capability, so it is worth building when a real page's first paint asks for it and not before, and the skeleton contract per region that R4b named as the cost is still the cost. S/M.
- **`wire:poll.visible`**, the pause-while-off-viewport modifier. S.
- **Backoff polish**: jitter, and a ceiling expressed in wall-clock rather than in multiples of the declared interval. S.

## References

Filament v5.7.6, verified from source on 2026-08-11:

- `packages/widgets/src/Widget.php`: `$columnSpan` (default `1`), `$columnStart`, `getSort()` (default `-1`), `make()` returning a `WidgetConfiguration`; byte-identical to v5.6.7.
- `packages/widgets/src/Concerns/CanPoll.php`: `protected ?string $pollingInterval = '5s'`, `getPollingInterval()`, no setter; byte-identical to v5.6.7.
- `packages/widgets/src/Concerns/CanAuthorizeAccess.php`: `hydrateCanAuthorizeAccess()` aborting 403.
- `packages/widgets/src/StatsOverviewWidget.php` and `StatsOverviewWidget/Stat.php`: `Stat extends Filament\Schemas\Components\Component` with `CanOpenUrl`/`HasColor`/`HasDescription`/`HasLabel`; the auto-computed `getColumns()`; the internal `Section` with `contained(false)`.
- `packages/widgets/src/StatsOverviewWidget/Concerns/HasChartData.php`: new at v5.7.6, and the fix for the `generateChartDataChecksum()` defect described above.
- `packages/widgets/src/ChartWidget.php`: `getType()` abstract, `getData()` unvalidated, `getOptions(): array|RawJs|null`, `$maxHeight` with its `'100%'` sentinel, `getCachedData()`/`generateDataChecksum()`/`updateChartData()`/`rendering()`.
- `packages/widgets/src/TableWidget.php`: the whole class, three declared members.
- `packages/widgets/resources/views/chart-widget.blade.php`: the `wire:ignore` container, the `@js()` data injection, `wire:poll.{interval}="updateChartData"`, and the `role="img"`/`aria-label` block new at v5.7.6.
- `packages/widgets/resources/views/stats-overview-widget/stat.blade.php`: `<canvas x-ref="canvas" aria-hidden="true">` and its decorative comment.
- `packages/widgets/resources/js/components/chart.js` and `.../stats-overview/stat/chart.js`: `import Chart from 'chart.js/auto'` for the chart, and the modular `Chart.register(...)` the sparkline moved to at v5.7.6.
- `packages/widgets/src/WidgetsServiceProvider.php`: `AlpineComponent::make(...)` registering the two committed `dist/` assets.
- Livewire v4.3.1 `dist/livewire.js`: the `wire:poll` directive's `throttleWhile(theTabIsInTheBackground ...)` with its `Math.random() < 0.95` drop, `pauseWhile(theDirectiveHasVisible ...)`, `stopWhen(theElementIsDisconnected ...)`, and the poll-cancelling branch in `coordinateNetworkInteractions`.
- `@inertiajs/core` 3.6.1 `dist/index.js`: `doReload()`'s `async: true`, and the `visit.async ? this.asyncRequestStream : this.syncRequestStream` selection over streams constructed `{maxConcurrent: 1, interruptible: true}` and `{maxConcurrent: Infinity, interruptible: false}`.
- axe-core `doc/rule-descriptions.md` and `lib/rules/role-img-alt.json`.
- HTML Living Standard §4.12.5; WCAG 2.2 SC 1.1.1 and its Understanding document; WAI-ARIA 1.2 `img`; the WAI Complex Images tutorial; Chart.js's own accessibility page.

Builds on ADR-0021 (the Page a dashboard is), ADR-0028 and ADR-0032 (the Grid it holds), ADR-0039 (the regions a poll reloads, and `Effect::refresh`'s reload path), ADR-0044 (the table heading a table widget is), ADR-0049 (the shared display concerns a Stat joins), ADR-0017 (serialization-time closures), and ADR-0056 and ADR-0057 (the standing-rule-2 exception bounds this one inherits).

## Amendment (2026-08-11): the chart's data table becomes visually opt-in

D6 shipped the long description behind an always-present, always-visible `<details>`, and argued visible-over-hidden on the ground that a screen-reader-only table "leaves sighted keyboard, zoom and cognitive users without the same drill-down". That argument still holds for a reader who wants the table. What it did not weigh is the cost to every reader who does not: a dashboard of six charts carries six disclosure controls nobody opens.

So the posture is now the author's, with three states rather than one, elected by the maintainer:

- **The default renders the table screen-reader-only.** The numbers stay in the document — and stay the surface every assertion reads, under the same `data-slot="chart-table"` — while the canvas is no longer followed by a visible control. WCAG 1.1.1 is satisfied exactly as it was, because the alternative is present and reachable by assistive technology; what changed is only whether it occupies a row on screen.
- **`dataTable()` promotes it** to the `<details>` disclosure this record shipped, which is the posture the visible-beats-hidden argument was made for, now elected per chart.
- **`dataTable(false)` removes it entirely**, and the author then owes the canvas an equivalent of its own. Nothing can check that, which is why it is stated in the docs rather than guarded.

**A chart whose canvas could not be drawn still promotes to the visible disclosure, open**, because at that point the table is the only rendering of the numbers there is — the fallback being the feature is unchanged. An explicit `none` is not promoted: the author declared they owe an equivalent, and quietly reinstating ours would make that promise untestable for them.

The wire carries a STRING (`"visible"` / `"none"`, omitted at the screen-reader default) rather than a boolean, because the state is three-valued and Vue coerces an absent boolean prop to `false` rather than `undefined` — the trap ADR-0027 and ADR-0032 both recorded — which here would have collapsed the default silently into the "removed" case.

Red-first, three pins: the default renders no visible disclosure, its table is present and screen-reader-only, and the opt-in renders the disclosure. The suppression half and its positive control sit on the same render because the playground dashboard now shows **both** postures — its summary chart takes the default, and a second chart opts in — since the posture is an author choice and a one-posture demo does not demo a choice.

**One real defect fell out of the change and is recorded rather than quietly fixed.** Wrapping the table in `sr-only` put an `overflow-x-auto` box inside it, and axe's `scrollable-region-focusable` fired: a scroll region whose content is not keyboard reachable, which inside `sr-only` it never can be. The scroll container now belongs to the visible posture alone. The rule was right in both directions — a scroll region nobody can scroll is a defect either way — and it was caught by the browser suite's axe gate rather than by review.

**Amendment (2026-11-27, ADR-0163).** The widgets in a page's header and footer bands are lazy by default, each its own load triggered deferred region; `lazyLoaded(false)` draws one with the page.

**Amendment (2026-12-01).** A table in a page's header or footer widget band draws as a card like the band's stat and chart cards, as v5's `TableWidget` (`widgets/resources/views/table-widget.blade.php`) draws its table inside the `fi-ta-ctn` container, rounded, ringed and filled (`tables/resources/css/container.css:1-2`). The band marks its tables (`Table::drawnAsWidget()`, internal) and the wire carries `widget: true` (fixture `nodes/table-widget.json`); the renderer draws the table's root with the chart card's surface, radius, ring and 16px padding. Tables elsewhere keep their frameless look: v5 frames every table, and aligning list pages, managers and modal tables is filed separately rather than folded in here.
