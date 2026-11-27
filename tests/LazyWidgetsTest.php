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

    expect($header[0])->toMatchArray(['type' => 'region'])
        ->and($header[0]['props'])->toMatchArray(['name' => 'widgets-header-0', 'deferred' => 'load', 'columnSpan' => ['default' => 'full']])
        ->and($header[1]['props']['name'])->toBe('widgets-header-1')
        // A band's widgets travel in one request, as v5's one stats widget does.
        ->and($body['deferredProps'])->toBe([
            'widgets-header' => ['regions.widgets-header-0', 'regions.widgets-header-1'],
            'widgets-footer' => ['regions.widgets-footer-0'],
        ])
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
