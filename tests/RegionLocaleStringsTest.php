<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

/*
 * Oriel's interface strings ship under a language (`en`), and a host whose locales carry a region
 * (`en_GB`) resolves them through the locale's language when the full locale has none. Only the
 * `oriel` namespace falls back: a host's own strings are untouched.
 */

/** The trial consumer's shape: the fallback is region-qualified too, so nothing reaches `en` by fallback. */
function inLocale(string $locale): void
{
    app()->setLocale($locale);
    app('translator')->setFallback($locale);
}

afterEach(function (): void {
    inLocale('en');
});

it('resolves interface strings under a region-qualified locale through its language', function (string $locale): void {
    inLocale($locale);

    $node = Table::make('ledger')->columns([TextColumn::make('line')])->records([])->toNode();

    expect($node['props']['emptyStateHeading'])->toBe('No records')
        ->and(trans('oriel::modals.close'))->toBe(trans('oriel::modals.close', [], 'en'));
})->with(['en_GB', 'en-AU']);

it('leaves a host string under a region-qualified locale unresolved, as Laravel does', function (): void {
    app('translator')->addLines(['ledger.title' => 'Ledger'], 'en');
    inLocale('en_GB');

    expect(trans('ledger.title'))->toBe('ledger.title')
        ->and(trans('ledger.title', [], 'en'))->toBe('Ledger');
});

it('keeps a language without a region as it was', function (): void {
    inLocale('fr');

    expect(fn () => Table::make('ledger')->columns([TextColumn::make('line')])->records([])->toNode())
        ->toThrow(InvalidArgumentException::class, 'has no translation');
});
