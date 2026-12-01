<?php

declare(strict_types=1);

use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\Concerns\InteractsWithHeader;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Chart;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Stat;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;

/*
 * v5's CanBeLazy default (ADR-0163 member 3): a page's header and footer widgets are drawn after
 * the page, each as its own deferred region holding the widget's grid place, and lazyLoaded(false), v5's
 * `$isLazyLoaded = false`, draws one with the page.
 */

class LazyWidgetsPage extends Page
{
    use InteractsWithHeader;

    public static int $revenueQueries = 0;

    protected function getHeaderWidgets(): array
    {
        return [
            Grid::make(2)->columnSpanFull()->schema([
                Stat::make('Revenue', function (): string {
                    self::$revenueQueries++;

                    return '$1,200';
                }),
                Stat::make('Orders', 12),
            ]),
            Chart::make('Orders per month')->labels(['Jan'])->dataset('Orders', [3]),
        ];
    }

    protected function getFooterWidgets(): array
    {
        return [
            Table::make('latest-orders')->heading('Latest orders')->columns([TextColumn::make('number')])->records([['_key' => '1', 'number' => 'OR-1']]),
            Stat::make('Eager', 1)->lazyLoaded(false),
            Table::make('flagged-orders')->queryStringIdentifier('flagged')->columns([TextColumn::make('number')])->records([['_key' => '2', 'number' => 'OR-2']]),
        ];
    }

    protected function content(): array
    {
        return $this->withHeader([Text::make('Body')]);
    }
}

beforeEach(fn () => LazyWidgetsPage::$revenueQueries = 0);

it('draws each widget band member as a deferred region placeholder in its grid place', function (): void {
    $body = invokePage(new LazyWidgetsPage, inertiaRequest());
    $bands = $body['props']['envelope']['schema']['children'];
    $header = $bands[1]['children'];

    // v5's lazy widget loads when it scrolls into view (Livewire's x-intersect), and a band's
    // widgets travel in one request, as v5's one stats widget does: the band names the request.
    expect($header[0])->toMatchArray(['type' => 'region'])
        ->and($header[0]['props'])->toMatchArray(['name' => 'widgets-header-0', 'deferred' => 'visible', 'band' => 'widgets-header', 'columnSpan' => ['default' => 'full']])
        ->and($header[1]['props'])->toMatchArray(['name' => 'widgets-header-1', 'deferred' => 'visible', 'band' => 'widgets-header'])
        ->and($bands[3]['children'][0]['props'])->toMatchArray(['deferred' => 'visible', 'band' => 'widgets-footer'])
        // Nothing loads on its own after the paint: the renderer asks when the band is in view.
        ->and($body)->not->toHaveKey('deferredProps')
        // The widget's own data is not read on the first paint.
        ->and(LazyWidgetsPage::$revenueQueries)->toBe(0);
});

it('draws a lazyLoaded(false) widget with the page (positive control)', function (): void {
    $body = invokePage(new LazyWidgetsPage, inertiaRequest());
    $footer = $body['props']['envelope']['schema']['children'][3]['children'];

    expect($footer[0]['props']['name'])->toBe('widgets-footer-0')
        ->and($footer[1])->toMatchArray(['type' => 'stat'])
        ->and($footer[1]['props']['value'])->toBe(1);
});

it('answers the deferred request with the widget it stands for', function (): void {
    $body = invokePage(new LazyWidgetsPage, regionPartialRequest(['regions.widgets-header-0']));

    expect($body['props']['regions']['widgets-header-0'][0]['type'])->toBe('grid')
        ->and($body['props']['regions']['widgets-header-0'][0]['children'][0]['props']['value'])->toBe('$1,200')
        ->and(LazyWidgetsPage::$revenueQueries)->toBe(1);
});

it('answers a lazy table widget\'s region under its table\'s state identity, its own identifier or else the region\'s name', function (): void {
    $footer = invokePage(new LazyWidgetsPage, inertiaRequest())['props']['envelope']['schema']['children'][3]['children'];

    expect(array_map(fn (array $node): ?string => $node['props']['name'] ?? null, $footer))->toBe(['widgets-footer-0', null, 'flagged']);

    $body = invokePage(new LazyWidgetsPage, regionPartialRequest(['regions.widgets-footer-0', 'regions.flagged']));

    expect($body['props']['regions']['widgets-footer-0'][0]['props'])->toMatchArray(['queryStringIdentifier' => 'widgets-footer-0'])
        ->and($body['props']['regions']['flagged'][0]['props'])->toMatchArray(['queryStringIdentifier' => 'flagged'])
        ->and(array_column($body['props']['regions']['flagged'][0]['props']['rows'], 'number'))->toBe(['OR-2']);
});

it('redraws the widgets with the envelope on a partial that asks for it, so a table visit moves them', function (): void {
    $body = invokePage(new LazyWidgetsPage, regionPartialRequest(['envelope']));
    $bands = $body['props']['envelope']['schema']['children'];

    expect($bands[1]['children'][0]['type'])->toBe('grid')
        ->and($bands[1]['children'][0]['children'][0]['props']['value'])->toBe('$1,200')
        ->and($bands[3]['children'][0]['type'])->toBe('table')
        ->and(LazyWidgetsPage::$revenueQueries)->toBe(1);
});

it('draws each lazy widget\'s placeholder in the shape of the widget it stands for', function (): void {
    $body = invokePage(new LazyWidgetShapesPage, inertiaRequest());
    $header = $body['props']['envelope']['schema']['children'][1]['children'];

    expect(array_map(fn (array $region): array => $region['props']['skeleton'], $header))->toBe([
        ['shape' => 'stat', 'lines' => 2],
        ['shape' => 'stat', 'lines' => 3],
        ['shape' => 'chart'],
        ['shape' => 'stat', 'lines' => 2],
        ['shape' => 'card', 'height' => '20rem'],
        ['shape' => 'stat', 'lines' => 2, 'chart' => true],
    ]);
});

it('draws one skeleton per widget of a band, laid out by the band\'s own grid', function (): void {
    $body = invokePage(new LazyWidgetsPage, inertiaRequest());
    $header = $body['props']['envelope']['schema']['children'][1]['children'];

    // One card for the two stats would hold a quarter of their height once they stack on a phone.
    expect($header[0]['props']['skeleton'])->toBe([
        // The grid's columns ride as the grid's own wire value, absent at its default of 2.
        'shape' => 'grid',
        'items' => [['shape' => 'stat', 'lines' => 2], ['shape' => 'stat', 'lines' => 2]],
    ])
        ->and(LazyWidgetsPage::$revenueQueries)->toBe(0);
});

it('keeps a band\'s other widgets when one of its shared request\'s widgets throws', function (): void {
    $body = invokePage(new LazyWidgetShapesPage, regionPartialRequest(['regions.widgets-header-0', 'regions.widgets-header-3']));

    expect($body['props']['regions'])->toHaveKey('widgets-header-0')
        ->and($body['props']['regions'])->not->toHaveKey('widgets-header-3')
        ->and($body['rescuedProps'])->toBe(['regions.widgets-header-3']);
});

class LazyWidgetShapesPage extends Page
{
    use InteractsWithHeader;

    protected function getHeaderWidgets(): array
    {
        return [
            Stat::make('Orders', 12),
            Stat::make('Revenue', 3)->description('Up 3%'),
            Chart::make('Orders per month')->labels(['Jan'])->dataset('Orders', [3]),
            Stat::make('Broken', fn (): string => throw new RuntimeException('Down')),
            Table::make('recent')->columns([TextColumn::make('number')])->records([])->placeholderHeight('20rem'),
            Stat::make('Trend', 5)->chart([1, 2, 3]),
        ];
    }

    protected function content(): array
    {
        return $this->withHeader([Text::make('Body')]);
    }
}

/*
 * An author hook builds its components once per request, however many paths of the request read
 * them, and again on the next request (the page instance a route caches outlives the request).
 */
class CountedHooksPage extends Page
{
    use InteractsWithHeader;

    /** @var array<string, int> */
    public static array $calls = [];

    public static string $value = 'A';

    protected function getHeaderActions(): array
    {
        self::$calls['headerActions'] = (self::$calls['headerActions'] ?? 0) + 1;

        return [];
    }

    protected function getHeaderWidgets(): array
    {
        self::$calls['headerWidgets'] = (self::$calls['headerWidgets'] ?? 0) + 1;

        return [Stat::make('Revenue', self::$value), Stat::make('Eager', 1)->lazyLoaded(false)];
    }

    protected function getFooterWidgets(): array
    {
        self::$calls['footerWidgets'] = (self::$calls['footerWidgets'] ?? 0) + 1;

        return [Stat::make('Orders', 12)];
    }

    public function getBreadcrumbs(): array
    {
        self::$calls['breadcrumbs'] = (self::$calls['breadcrumbs'] ?? 0) + 1;

        return [];
    }

    protected function content(): array
    {
        self::$calls['content'] = (self::$calls['content'] ?? 0) + 1;

        return $this->withHeader([Text::make('Body')]);
    }
}

beforeEach(function (): void {
    CountedHooksPage::$calls = [];
    CountedHooksPage::$value = 'A';
});

it('evaluates each author hook once on a first paint', function (): void {
    invokePage(new CountedHooksPage, inertiaRequest());

    expect(CountedHooksPage::$calls)->toEqual(['content' => 1, 'headerActions' => 1, 'headerWidgets' => 1, 'footerWidgets' => 1, 'breadcrumbs' => 1]);
});

it('evaluates a band once on its deferred request', function (): void {
    $body = invokePage(new CountedHooksPage, regionPartialRequest(['regions.widgets-header-0', 'regions.widgets-footer-0']));

    expect($body['props']['regions']['widgets-header-0'][0]['props']['value'])->toBe('A')
        ->and(CountedHooksPage::$calls)->toBe(['headerWidgets' => 1, 'footerWidgets' => 1]);
});

it('evaluates each hook once when a partial redraws the envelope', function (): void {
    invokePage(new CountedHooksPage, regionPartialRequest(['envelope']));

    expect(CountedHooksPage::$calls)->toEqual(['content' => 1, 'headerActions' => 1, 'headerWidgets' => 1, 'footerWidgets' => 1]);
});

it('builds the widgets afresh on the next request to the same page instance', function (): void {
    $page = new CountedHooksPage;
    invokePage($page, regionPartialRequest(['regions.widgets-header-0']));
    CountedHooksPage::$value = 'B';
    $body = invokePage($page, regionPartialRequest(['regions.widgets-header-0']));

    expect($body['props']['regions']['widgets-header-0'][0]['props']['value'])->toBe('B')
        ->and(CountedHooksPage::$calls['headerWidgets'])->toBe(2);
});

class ClosureWidgetsPage extends Page
{
    use InteractsWithHeader;

    /** @var array<string, int> */
    public static array $evaluated = [];

    private static function counted(string $name, mixed $value): Closure
    {
        return function () use ($name, $value): mixed {
            self::$evaluated[$name] = (self::$evaluated[$name] ?? 0) + 1;

            return $value;
        };
    }

    protected function getHeaderWidgets(): array
    {
        return [
            Grid::make(2)->schema([
                Stat::make('Tenure', self::counted('value', '4 yrs'))
                    ->description(self::counted('description', '120 active'))
                    ->chart(self::counted('sparkline', [1, 2, 3])),
            ]),
            Chart::make('Leave')
                ->labels(self::counted('labels', ['Sales', 'Ops']))
                ->dataset('Days', self::counted('dataset', [3, 4]))
                ->options(self::counted('options', ['plugins' => ['legend' => ['display' => false]]])),
        ];
    }

    protected function content(): array
    {
        return $this->withHeader([]);
    }
}

it('builds no lazy widget\'s values on a first paint and each once on its deferred request', function (): void {
    ClosureWidgetsPage::$evaluated = [];
    invokePage(new ClosureWidgetsPage, inertiaRequest());

    expect(ClosureWidgetsPage::$evaluated)->toBe([]);

    $body = invokePage(new ClosureWidgetsPage, regionPartialRequest(['regions.widgets-header-0', 'regions.widgets-header-1']));
    $chart = $body['props']['regions']['widgets-header-1'][0]['props'];

    expect(ClosureWidgetsPage::$evaluated)->toEqual(['value' => 1, 'description' => 1, 'sparkline' => 1, 'labels' => 1, 'dataset' => 1, 'options' => 1])
        ->and($body['props']['regions']['widgets-header-0'][0]['children'][0]['props'])->toMatchArray(['value' => '4 yrs', 'description' => '120 active', 'chart' => [1, 2, 3]])
        ->and($chart['labels'])->toBe(['Sales', 'Ops'])
        ->and($chart['datasets'])->toBe([['label' => 'Days', 'data' => [3, 4]]])
        ->and($chart['options'])->toBe(['plugins' => ['legend' => ['display' => false]]]);

    // A second deferred request through the same application builds each again, nothing kept from the first.
    invokePage(new ClosureWidgetsPage, regionPartialRequest(['regions.widgets-header-0', 'regions.widgets-header-1']));

    expect(ClosureWidgetsPage::$evaluated)->toEqual(['value' => 2, 'description' => 2, 'sparkline' => 2, 'labels' => 2, 'dataset' => 2, 'options' => 2]);
});

it('marks a band\'s table as a widget, so it draws as a card beside the band\'s other cards, and leaves a body table alone', function (): void {
    $redrawn = invokePage(new LazyWidgetsPage, regionPartialRequest(['envelope']));
    $region = invokePage(new LazyWidgetsPage, regionPartialRequest(['regions.flagged']));

    expect($redrawn['props']['envelope']['schema']['children'][3]['children'][0]['props'])->toMatchArray(['widget' => true])
        ->and($region['props']['regions']['flagged'][0]['props'])->toMatchArray(['widget' => true])
        ->and(Table::make('body')->columns([TextColumn::make('number')])->records([])->toNode()['props'])->not->toHaveKey('widget');
});
