<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Chart;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Stat;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Enums\IconPosition;
use Oriel\Oriel\Schema\Envelope;

it('serializes a stat in canonical minimised form', function () {
    expect(Stat::make('Open projects', 42)->toNode())->toBe([
        'type' => 'stat',
        'props' => ['label' => 'Open projects', 'value' => 42],
    ]);
});

it('keeps a numeric value numeric and a formatted one a string', function () {
    expect(Stat::make('Count', 42)->toNode()['props']['value'])->toBe(42)
        ->and(Stat::make('Ratio', 1.5)->toNode()['props']['value'])->toBe(1.5)
        ->and(Stat::make('Budget', '$184,500')->toNode()['props']['value'])->toBe('$184,500');
});

it('refuses a stat with no label', function () {
    expect(fn () => Stat::make())->toThrow(InvalidArgumentException::class, 'must be labelled');
});

it('resolves a stat closure at serialization rather than deferring it per record', function () {
    // The shared display concerns defer a Closure to a per-record decoration, because their other
    // consumers have a record. A stat has none, so the closure is an ordinary serialization-time
    // closure and the wire carries the resolved value, never a urlPerRecord marker.
    $props = Stat::make('Open', fn (): int => 7)
        ->color(fn (): string => 'success')
        ->url(fn (): string => '/projects')
        ->toNode()['props'];

    expect($props['value'])->toBe(7)
        ->and($props['color'])->toBe('success')
        ->and($props['url'])->toBe('/projects')
        ->and($props)->not->toHaveKey('urlPerRecord');
});

it('refuses a {key} placeholder in a stat url, where a column accepts one', function () {
    expect(fn () => Stat::make('Open', 1)->url('/projects/{key}'))
        ->toThrow(InvalidArgumentException::class, 'no record in scope');
});

it('refuses a {key} a stat url closure only resolves to at serialization', function () {
    // The same assertion runs twice, because registration cannot see what a closure will return.
    expect(fn () => Stat::make('Open', 1)->url(fn (): string => '/projects/{key}')->toNode())
        ->toThrow(InvalidArgumentException::class, 'no record in scope');
});

it('leaves the shared Row scope untouched for the concern its other consumers use', function () {
    // The positive control for the assertion above: lifting the scope to a hook
    // must not have moved the default, or every column and entry would start
    // refusing the placeholder they exist to substitute.
    $column = TextColumn::make('name')->url('/projects/{key}');

    expect($column->toArray()['url'])->toBe('/projects/{key}');
});

it('refuses an empty stat chart but accepts a null one', function () {
    expect(fn () => Stat::make('Open', 1)->chart([]))
        ->toThrow(InvalidArgumentException::class, 'at least one value')
        ->and(Stat::make('Open', 1)->chart(null)->toNode()['props'])->not->toHaveKey('chart');
});

it('refuses a non-numeric stat chart value', function () {
    expect(fn () => Stat::make('Open', 1)->chart([1, 'two', 3]))
        ->toThrow(InvalidArgumentException::class, 'flat list of numbers');
});

it('omits the description icon position at its After default and emits Before', function () {
    $after = Stat::make('Open', 1)->descriptionIcon('trending-up')->toNode()['props'];
    $before = Stat::make('Open', 1)->descriptionIcon('trending-up', IconPosition::Before)->toNode()['props'];

    expect($after)->not->toHaveKey('descriptionIconPosition')
        ->and($before['descriptionIconPosition'])->toBe('before');
});

it('drops a chart colour when there is no chart to colour', function () {
    expect(Stat::make('Open', 1)->chartColor('success')->toNode()['props'])->not->toHaveKey('chartColor');
});

it('serializes a chart with its datasets and labels', function () {
    $node = Chart::make('Projects created')
        ->chartType('line')
        ->labels(['June', 'July'])
        ->dataset('Created', [4, 9])
        ->toNode();

    expect($node)->toBe([
        'type' => 'chart',
        'props' => [
            'heading' => 'Projects created',
            'type' => 'line',
            'datasets' => [['label' => 'Created', 'data' => [4, 9]]],
            'labels' => ['June', 'July'],
            // The data table's chrome is server-resolved and rides every chart, the same rule the
            // select's combobox chrome follows. Asserted in full here rather than as a key check,
            // so a key that silently stops resolving fails this test as well as the guard in
            // Component::chrome().
            'translations' => [
                'data_table' => 'View as data table',
                'label' => 'Label',
                'point' => 'Point',
                'value' => 'Value',
                'no_data' => 'No data',
                'series' => 'Series :number',
            ],
        ],
    ]);
});

it('resolves the chart chrome through the active locale rather than painting English', function () {
    app('translator')->addLines(['widgets.chart_data_table' => 'Voir le tableau'], 'fr', 'oriel');
    app()->setLocale('fr');

    $node = Chart::make('Projets')->labels(['Juin'])->dataset('Créés', [4])->toNode();

    expect($node['props']['translations']['data_table'])->toBe('Voir le tableau')
        // ...and the untranslated siblings fall back to the English lines rather than to their own
        // key names.
        ->and($node['props']['translations']['label'])->toBe('Label');

    app()->setLocale('en');
});

it('refuses a chrome string with no translation instead of rendering its own key', function () {
    // Laravel answers a missing key with the key, so without this guard the browser renders the
    // literal "oriel::widgets.chart_data_table" and only a reader notices.
    app('translator')->setLoaded([]);
    app('translator')->addNamespace('oriel', __DIR__.'/../resources/lang-missing');

    expect(fn (): array => Chart::make('Projects')->labels(['June'])->dataset('Created', [4])->toNode())
        ->toThrow(InvalidArgumentException::class, 'has no translation');
});

it('refuses a chart with no heading, because a canvas has no other accessible name', function () {
    expect(fn () => Chart::make())->toThrow(InvalidArgumentException::class, 'must be headed');
});

it('refuses a chart with no dataset', function () {
    expect(fn () => Chart::make('Empty')->labels(['June'])->toNode())
        ->toThrow(InvalidArgumentException::class, 'declares no dataset');
});

it('refuses a dataset that does not line up with its own axis', function () {
    // The guard v5 does not have: it hands the blob to Chart.js untouched, so a
    // series short of its labels renders as a plausible picture of the wrong
    // thing rather than as an error.
    expect(fn () => Chart::make('Projects')->chartType('bar')->labels(['June', 'July'])->dataset('Created', [4])->toNode())
        ->toThrow(InvalidArgumentException::class, '1 values against 2 labels');
});

it('draws a bar chart whose every series is empty with no labels, and still asks a filled one for labels (ADR-0161 member 2)', function () {
    expect(Chart::make('Sold')->chartType('bar')->dataset('Revenue', [])->toNode()['props'])->not->toHaveKey('labels')
        ->and(fn () => Chart::make('Sold')->chartType('bar')->dataset('Revenue', [4])->toNode())
        ->toThrow(InvalidArgumentException::class, 'declares no labels()');
});

it('refuses an unknown chart type', function () {
    expect(fn () => Chart::make('Projects')->chartType('sankey'))
        ->toThrow(InvalidArgumentException::class, 'Unknown chart type "sankey"');
});

it('requires point maps for a scatter chart and no labels', function () {
    $node = Chart::make('Spread')
        ->chartType('scatter')
        ->dataset('Estimates', [['x' => 1, 'y' => 2], ['x' => 3, 'y' => 4]])
        ->toNode();

    expect($node['props'])->not->toHaveKey('labels');

    expect(fn () => Chart::make('Spread')->chartType('scatter')->dataset('Estimates', [1, 2])->toNode())
        ->toThrow(InvalidArgumentException::class, 'must hold {x, y} points');
});

// The data table is visually opt-in. The default keeps the table in the DOM for assistive
// technology and takes the visible disclosure away, so the assertable surface is unchanged while
// the canvas is not followed by a control most readers never open.
it('omits the data-table posture at its screen-reader default', function () {
    expect(Chart::make('P')->chartType('bar')->labels(['a'])->dataset('d', [1])->toNode()['props'])
        ->not->toHaveKey('dataTable');
});

it('promotes the data table to a visible disclosure when asked', function () {
    expect(Chart::make('P')->chartType('bar')->labels(['a'])->dataset('d', [1])->dataTable()->toNode()['props']['dataTable'])
        ->toBe('visible');
});

it('removes the data table entirely when refused', function () {
    expect(Chart::make('P')->chartType('bar')->labels(['a'])->dataset('d', [1])->dataTable(false)->toNode()['props']['dataTable'])
        ->toBe('none');
});

it('converts a polling interval to milliseconds on the wire', function () {
    expect(Chart::make('P')->chartType('bar')->labels(['a'])->dataset('d', [1])->pollingInterval('30s')->toNode()['props']['pollingInterval'])
        ->toBe(30000)
        ->and(Stat::make('Open', 1)->pollingInterval('1500ms')->toNode()['props']['pollingInterval'])->toBe(1500);
});

it('omits the poll key when polling is off, which is the default', function () {
    expect(Stat::make('Open', 1)->toNode()['props'])->not->toHaveKey('pollingInterval')
        ->and(Stat::make('Open', 1)->pollingInterval(null)->toNode()['props'])->not->toHaveKey('pollingInterval');
});

it('refuses a poll below the floor and a malformed duration', function () {
    expect(fn () => Stat::make('Open', 1)->pollingInterval('200ms'))
        ->toThrow(InvalidArgumentException::class, 'below the 1000ms floor')
        ->and(fn () => Stat::make('Open', 1)->pollingInterval('soon'))
        ->toThrow(InvalidArgumentException::class, 'duration such as "10s"');
});

it('refuses a poll a closure only resolves to below the floor', function () {
    expect(fn () => Stat::make('Open', 1)->pollingInterval(fn (): string => '10ms')->toNode())
        ->toThrow(InvalidArgumentException::class, 'below the 1000ms floor');
});

it('refuses a polling widget placed outside every region', function () {
    // A poll reloads a region, and region content never travels through an
    // envelope, so anything the envelope walk can see has nothing to reload.
    $envelope = Envelope::make(
        Stack::make()->schema([
            Grid::make(3)->schema([Stat::make('Open', 1)->pollingInterval('10s')]),
        ]),
    );

    expect(fn () => $envelope->toArray())
        ->toThrow(LogicException::class, 'declares pollingInterval() outside any region');
});

it('accepts the same widget without a poll, and a region placeholder beside it', function () {
    // The positive control: the guard fires on the poll, not on the widget, and
    // not on a page that declares a region at all.
    $envelope = Envelope::make(
        Stack::make()->schema([
            Grid::make(3)->schema([Stat::make('Open', 1)]),
            Region::make('live'),
        ]),
        ['live'],
    );

    expect($envelope->toArray()['schema']['children'])->toHaveCount(2);
});

it('finds a polling widget nested inside a slot, not only in children', function () {
    // The walk reaches named slots too, so a stat hidden in a section's footer
    // cannot slip past the guard.
    $envelope = Envelope::make(
        Stack::make()->schema([
            Section::make('Live')
                ->schema([Text::make('Body')])
                ->footer([Stat::make('Open', 1)->pollingInterval('10s')]),
        ]),
    );

    expect(fn () => $envelope->toArray())
        ->toThrow(LogicException::class, 'declares pollingInterval() outside any region');
});

it('refuses Stat::iconPosition() at the call, naming the descriptionIcon position it has instead', function (): void {
    expect(fn (): mixed => Stat::make('Open', 1)->icon('inbox')->iconPosition(IconPosition::After))
        ->toThrow(InvalidArgumentException::class, 'descriptionIcon()')
        ->and(fn (): mixed => Stat::make('Open', 1)->iconPosition('before'))
        ->toThrow(InvalidArgumentException::class);

    expect(Stat::make('Open', 1)->icon('inbox')->descriptionIcon('trending-up', IconPosition::Before)->toNode()['props'])
        ->toHaveKey('descriptionIconPosition', 'before');
});

it('keeps a table widget\'s column span and start inside a grid, as every other node keeps them (ADR-0161 member 5)', function () {
    $table = Table::make('flagged')->records([['_key' => 1, 'number' => 'OR-1']])->columns([TextColumn::make('number')]);
    $span = fn (Table $table): array => Envelope::make(Grid::make(2)->schema([$table]))->toArray()['schema']['children'][0]['props'];

    expect($span((clone $table)->columnSpanFull()->columnStart(1)))->toMatchArray(['columnSpan' => ['default' => 'full'], 'columnStart' => 1])
        ->and($span($table))->not->toHaveKeys(['columnSpan', 'columnStart']);
});

it('serializes a stat again with the answers its closures give now, not the first ones', function () {
    $round = 0;
    $stat = Stat::make('Open projects', 42)->color(function () use (&$round): string {
        return ['success', 'danger'][$round];
    });

    $first = $stat->toNode()['props']['color'];
    $round = 1;

    expect($first)->toBe('success')
        ->and($stat->toNode()['props']['color'])->toBe('danger');
});
