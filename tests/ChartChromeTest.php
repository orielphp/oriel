<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Chart;

// ADR-0082, the chart's half: the collapse pair over the shared vocabulary, and
// an empty state with more than one fixed string in it.

function chromeChart(): Chart
{
    return Chart::make('Projects created')->labels(['Jan', 'Feb', 'Mar'])->dataset('Created', [1, 2, 3]);
}

it('carries the shared collapse pair, and omits it when unasked', function () {
    expect(chromeChart()->toNode()['props'])->not->toHaveKey('collapsible')
        ->and(chromeChart()->collapsible()->toNode()['props']['collapsible'])->toBeTrue()
        // collapsed() implies collapsible(), as it does on every other consumer
        // of the shared trait: a collapsed region nobody can expand is inert.
        ->and(chromeChart()->collapsed()->toNode()['props'])
        ->toMatchArray(['collapsible' => true, 'collapsed' => true]);
});

it('carries an author empty state and falls back to the localized string otherwise', function () {
    $bare = chromeChart()->toNode()['props'];

    // The default is NOT emitted under a second key: it has ridden the
    // translations bag since ADR-0061, in the request's own language, and
    // emitting it twice would change every shipped chart fixture to say what it
    // already said.
    expect($bare)->not->toHaveKey('emptyStateHeading')
        ->and($bare['translations']['no_data'])->toBe('No data');

    $dressed = chromeChart()
        ->emptyStateHeading('Nothing yet')
        ->emptyStateDescription('Projects created this month will appear here.')
        ->emptyStateIcon('inbox')
        ->toNode()['props'];

    expect($dressed)->toMatchArray([
        'emptyStateHeading' => 'Nothing yet',
        'emptyStateDescription' => 'Projects created this month will appear here.',
        'emptyStateIcon' => 'inbox',
    ]);
});

it('resolves closures for the empty state at serialization', function () {
    expect(chromeChart()->emptyStateHeading(fn (): string => 'Resolved')->toNode()['props']['emptyStateHeading'])
        ->toBe('Resolved');
});

it('lets a chart with nothing to plot serialize, and still refuses a mix', function () {
    // ADR-0082 makes an all-empty chart a LEGAL state, which it was not: the
    // guard refused an empty dataset outright, so a query returning no rows
    // threw rather than drawing the empty state the author wrote.
    $empty = Chart::make('Invoices raised')
        ->labels(['Jan', 'Feb'])
        ->dataset('Raised', [])
        ->emptyStateHeading('No invoices yet')
        ->toNode()['props'];

    expect($empty['datasets'][0]['data'])->toBe([])
        ->and($empty['emptyStateHeading'])->toBe('No invoices yet');

    // What the guard still refuses is the case it was written for: one series
    // with points beside one without renders a picture of the wrong thing, and
    // no empty state covers it because the chart is not empty.
    expect(fn () => Chart::make('Invoices raised')
        ->labels(['Jan', 'Feb'])
        ->dataset('Raised', [1, 2])
        ->dataset('Paid', [])
        ->toNode())
        ->toThrow(InvalidArgumentException::class, 'while its siblings do');
});
