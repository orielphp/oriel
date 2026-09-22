# Widgets

A widget is a small, self-contained readout you put on a page: a number with a label, or a chart. Oriel ships two of them, `Stat` and `Chart`, and nothing else. There is no widget container, no dashboard class and no page type, because a dashboard turns out to be things you already have: a [page](15-pages.md) holding a [grid](04-components/06-grid.md).

## Showing a number

`Stat::make()` takes a label and a value, in that order. Both are required, since a tile with no value is not a tile.

```php
use Oriel\Oriel\Schema\Components\Stat;

Stat::make('Open projects', 42)
```

The value may be a number or an already-formatted string, and Oriel keeps whichever you gave it. Format on the server, where you have the locale and the currency.

```php
use Oriel\Oriel\Schema\Components\Stat;

Stat::make('Budget committed', '$'.number_format(184500))
```

### Adding a supporting line

`description()` renders a second line beneath the value, and `descriptionIcon()` puts an icon beside it. The icon takes an optional position, and defaults to `After`.

```php
use Oriel\Oriel\Schema\Components\Stat;
use Oriel\Oriel\Schema\Enums\IconPosition;

Stat::make('Tasks done', 37)
    ->description('7% more than last week')
    ->descriptionIcon('trending-up')
    ->descriptionColor('success')
```

`descriptionIcon('trending-up', IconPosition::Before)` moves it to the leading edge. Icon names come from the [curated registry](04-components/05-badge.md), the same one every other icon on the wire uses.

### Colouring a tile

`color()` takes a name from the shared colour vocabulary (`primary`, `danger`, `gray`, `success`, `warning`, `info`) and applies it to the value. `icon()` and `iconColor()` put a separate icon in the tile's top corner, and `descriptionColor()` colours only the supporting line, so the three can differ.

```php
use Oriel\Oriel\Schema\Components\Stat;

Stat::make('Overdue', 6)
    ->color('danger')
    ->icon('circle-alert')
    ->iconColor('danger')
```

`badge()`, `weight()` and `size()` come from the same shared display concerns your table columns and infolist entries use, so a stat's value styles the way any other value does.

### Adding a trend line

`chart()` takes a flat list of numbers and draws a sparkline under the value. Pass `null` to omit it; an empty list is refused, because a chart of nothing is a mistake rather than a shape.

```php
use Oriel\Oriel\Schema\Components\Stat;

Stat::make('Tasks done', 37)
    ->chart([2, 5, 4, 9, 6, 8, 3])
    ->chartColor('success')
```

The sparkline is decorative. It carries `aria-hidden`, because the label and the value above it already say what it says, and a trend line adds nothing a screen reader can use.

### Linking a tile

`url()` turns the value into a link. There is no record in scope on a stat, so a `{key}` placeholder is refused when you write it: there would be nothing to substitute.

```php
use Oriel\Oriel\Schema\Components\Stat;

Stat::make('Open projects', 42)
    ->url('/projects?status=active', shouldOpenInNewTab: true)
```

The link wraps the value rather than the whole tile, so a tile can carry both a link and an `action()` without nesting one control inside another.

## Building a stats overview

There is no stats-overview component. Put the tiles in a grid.

```php
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Stat;

Grid::make(3)->schema([
    Stat::make('Projects', 12),
    Stat::make('Tasks done', 37),
    Stat::make('Budget committed', '$184,500'),
])
```

Each tile draws its own card, and the grid decides the columns. `Grid::make(3)` means three columns from the `lg` breakpoint up and one below it, so a row of stats stacks on a phone without you asking.

Every layout control a grid child has works here too, so `columnSpan()` on a tile makes it wider than its neighbours.

## Showing a chart

`Chart::make()` takes a heading, which is required: a canvas has no other accessible name, and one built from nothing is one nobody can use.

```php
use Oriel\Oriel\Schema\Components\Chart;

Chart::make('Projects created')
    ->chartType('line')
    ->labels(['March', 'April', 'May', 'June'])
    ->dataset('Created', [4, 9, 7, 12])
```

`chartType()` takes one of `bar`, `line`, `pie`, `doughnut`, `polarArea`, `radar`, `scatter` or `bubble`, and refuses anything else. It is spelled `chartType()` rather than `type()` because every component already has a `type()`, which is its own node type on the wire.

### Adding a second series

Call `dataset()` again. The order of the calls is the order of the legend, and the legend appears once there is more than one series.

```php
use Oriel\Oriel\Schema\Components\Chart;

Chart::make('Projects')
    ->chartType('bar')
    ->labels(['May', 'June', 'July'])
    ->dataset('Created', [4, 9, 7], 'primary')
    ->dataset('Archived', [1, 2, 2], 'gray')
```

The third argument names a colour from the shared vocabulary. Leave it out and each series takes the next colour in the palette.

### Plotting points instead of values

`scatter` and `bubble` plot point maps and carry no labels. A scatter point is `['x' => ..., 'y' => ...]`, and a bubble point adds `'r'`.

```php
use Oriel\Oriel\Schema\Components\Chart;

Chart::make('Estimate against actual')
    ->chartType('scatter')
    ->dataset('Tasks', [['x' => 2, 'y' => 3], ['x' => 5, 'y' => 4]])
```

### Sizing and describing

`description()` adds a line under the heading, and both of them become the canvas's accessible name. `maxHeight()` caps the canvas box with any CSS length.

```php
use Oriel\Oriel\Schema\Components\Chart;

Chart::make('Projects created')
    ->chartType('bar')
    ->description('The last six months.')
    ->maxHeight('14rem')
    ->labels(['July', 'August'])
    ->dataset('Created', [7, 12])
```

### Passing options through

`options()` takes an array that is merged over the renderer's own Chart.js options.

```php
use Oriel\Oriel\Schema\Components\Chart;

Chart::make('Projects')
    ->chartType('bar')
    ->labels(['July'])
    ->dataset('Created', [7])
    ->options(['plugins' => ['legend' => ['display' => false]]])
```

It takes an array and not a string of JavaScript. A prop that could carry executable source would be a way to inject a script through configuration.

### What a chart refuses

A chart validates its own shape when it serializes, rather than handing a malformed blob to the browser and letting it draw something plausible:

- no dataset at all,
- an empty dataset,
- a series whose length does not match the labels, on a chart that plots one value per label,
- a non-numeric value, where a gap is written as `null`,
- a point chart whose data are not point maps,
- an unknown chart type.

### The data is also a table

Every chart renders its numbers twice: once into the canvas, and once into a real table behind a "View as data table" disclosure underneath it. A canvas exposes nothing to a screen reader, so the table is where the data actually lives, and the picture is the enhancement over it. The table is visible rather than hidden, so it also serves anyone reading at high zoom or preferring numbers to a shape.

You do not configure this. It comes from the same labels and datasets the chart does.

### Installing the charting library

Charts and stat sparklines are drawn with [Chart.js](https://www.chartjs.org), which the renderer declares as an **optional** peer dependency and loads on demand. If your pages have no chart and no sparkline, you need not install it and nothing downloads it.

```bash
npm install chart.js
```

Without it, a chart still renders its heading, its description and its data table, with the disclosure already open. A stat still renders its label, value and description, without the trend line.

## Writing the chart's empty state

A chart whose series hold no points shows an empty state rather than an empty canvas. `emptyStateHeading()`, `emptyStateDescription()` and `emptyStateIcon()` set its words and its glyph. Leave the heading unset and it uses the localized default the chart already carries.

```php
use Oriel\Oriel\Schema\Components\Chart;

Chart::make('Projects created')
    ->labels(['March', 'April', 'May'])
    ->dataset('Created', [])
    ->emptyStateHeading('Nothing created yet')
    ->emptyStateDescription('Projects you create this quarter will chart here.')
    ->emptyStateIcon('inbox')
```

## Collapsing a chart

`collapsible()` lets the reader fold a chart away, and `collapsed()` starts it folded, which implies `collapsible()`. The heading names the control, so a reader always knows what they folded.

```php
use Oriel\Oriel\Schema\Components\Chart;

Chart::make('Projects created')
    ->labels(['March', 'April', 'May'])
    ->dataset('Created', [4, 9, 7])
    ->collapsible()
```

## Adding your own Chart.js plugins

A Chart.js plugin is JavaScript rather than data, so it is registered in the browser rather than declared in a schema. Call `registerChartPlugins()` once, before the first chart renders.

```js
import { registerChartPlugins } from '@oriel/vue3';
import annotationPlugin from 'chartjs-plugin-annotation';

registerChartPlugins(annotationPlugin);
```

Plugins register after Oriel's own, so one of yours can replace a built-in rather than being replaced by it.

## Refreshing on a timer

`pollingInterval()` declares how often a node's data should be re-read. It takes a duration string, and milliseconds are the unit on the wire. It is not a widget-only setter: a `Stat`, a `Chart` and a `Table` all carry the same one.

```php
use Oriel\Oriel\Schema\Components\Stat;

Stat::make('Open tasks', 6)
    ->pollingInterval('10s')
```

Polling is **off** unless you ask for it, and an interval under one second is refused.

### Polling a table

A table takes the same setter, and rows are what it re-reads:

```php
use App\Models\Task;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('tasks')
    ->query(Task::query())
    ->columns([TextColumn::make('title')->label('Title')])
    ->pollingInterval('15s')
```

The same region rule applies, for the same reason: put the table in a region or the page refuses to serialize. Two extra things are true of a table and not of a widget.

A poll **stops while the reader is reordering**, because rows moving under a drag would be worse than stale rows. It resumes when the reorder mode does.

And a polling table keeps its own state. Sorting, filtering, searching and paging all navigate, and the poll reloads the same region those visits address, so a tick never argues with a reader's sort.

Filament spells this setter `poll()` on a table. Oriel keeps one name for one capability across all three nodes rather than shipping a second spelling.

### A poll refreshes a region

A poll reloads the [region](15-pages.md) its widget sits in, because a region is the only part of a page that can reload on its own. A polling widget placed outside every region is refused when the page serializes, since there would be nothing narrow for it to reload and quietly reloading the whole page instead is not something you asked for.

```php
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Stat;

protected function content(): array
{
    return [
        Region::make('live'),
    ];
}

protected function regions(): array
{
    return [
        'live' => fn (): array => [
            Grid::make(2)->schema([
                Stat::make('Open tasks', Task::query()->where('done', false)->count())
                    ->pollingInterval('10s'),
            ]),
        ],
    ];
}
```

Each poll is an ordinary partial reload of that region, so your page's own code runs again and the numbers come from the database rather than from anything the browser cached.

### What stops a poll

Four things, and you configure none of them:

- The browser tab going into the background. Polling resumes when the reader comes back.
- The region leaving the page.
- A reload that is still in flight. The next tick is skipped rather than queued behind it.
- Errors. The interval doubles after each failure, up to eight times the declared one, and resets on the first success.

If two widgets in one region declare different intervals, the region polls at the shorter of them. A reload refreshes the whole region either way, so a second timer would only fetch the same thing twice.

### What slows a poll down

One thing, and you configure that one either. A region that keeps being answered successfully lengthens its own interval, a step at a time, to at most four times what it declared. It is the opposite sign to the error backoff above and it is deliberately much gentler: the backoff doubles on every single failure because the server is already in trouble, while the ramp takes a run of four successes to move one step because nothing is wrong.

It hands the interval straight back on the first error, and again the moment the reader returns to the tab, which is the one point at which we know the data is being looked at.

So the interval you declare is the floor on how often a region is fetched, not a promise of how often it is. That was already true of an erroring server before the ramp existed. If you need a hard cadence, the thing to reach for is a shorter declared interval, since the ceiling is a multiple of it.

There is a fifth thing, and it is the one you do configure: a poll stops for good when its own interval stops being an interval. `pollingInterval()` takes a closure, and every tick re-serializes the region, so a closure that answers `null` once the work it was watching is finished ends the polling rather than pausing it.

```php
use Oriel\Oriel\Schema\Components\Stat;

$finished = false;

Stat::make('Imported rows', 1_284)
    ->pollingInterval(fn () => $finished ? null : '5s')
```

Nothing is torn down on the server: the interval simply leaves the wire, and the browser drops the timer on the next tick's response.

## Building a dashboard

A dashboard is a page.

```php
use App\Models\Project;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Chart;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Stat;

class DashboardPage extends Page
{
    protected static ?string $title = 'Dashboard';

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Heading::make('Dashboard')->level(1),

            Grid::make(3)->schema([
                Stat::make('Projects', Project::query()->count()),
                Stat::make('Active', Project::query()->where('status', 'active')->count()),
                Stat::make('Archived', Project::query()->whereNotNull('archived_at')->count()),
            ]),

            Chart::make('Projects created')
                ->chartType('bar')
                ->labels(['July', 'August'])
                ->dataset('Created', [7, 12]),
        ];
    }
}
```

Register it like any other page, and add a region for whatever should refresh on its own.

A table on a dashboard is an ordinary [table](10-tables/01-overview.md) with a `heading()`. There is no separate table widget, because a table with a heading is what one is.

## Design rationale

[ADR-0059](adr/0059-widgets-and-the-dashboard.md) records the widget nodes, the polling contract and the accessibility decision, and [ADR-0039](adr/0039-per-region-partial-reloads.md) records the regions a poll reloads. See also [Pages](15-pages.md), [Grid](04-components/06-grid.md), and [Tables](10-tables/01-overview.md).
