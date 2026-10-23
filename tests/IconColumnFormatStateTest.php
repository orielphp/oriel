<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Entries\IconEntry;

it('resolves the icon and colour from the formatted state', function (): void {
    $column = IconColumn::make('status')
        ->formatStateUsing(fn (string $state): string => strtoupper($state))
        ->icon(fn (string $state): string => $state === 'ACTIVE' ? 'circle-check' : 'circle-alert')
        ->color(fn (string $state): string => $state === 'ACTIVE' ? 'success' : 'warning');

    expect($column->serializeCell('active'))->toBe(['icon' => 'circle-check', 'color' => 'success', 'label' => 'ACTIVE'])
        ->and($column->serializeCell('paused'))->toBe(['icon' => 'circle-alert', 'color' => 'warning', 'label' => 'PAUSED']);
});

it('reads the boolean from the formatted state', function (): void {
    $column = IconColumn::make('answer')->formatStateUsing(fn (string $state): bool => $state === 'yes');

    expect($column->serializeCell('yes'))->toMatchArray(['icon' => 'circle-check', 'color' => 'success', 'label' => 'Yes'])
        ->and($column->serializeCell('no'))->toMatchArray(['icon' => 'circle-x', 'color' => 'danger', 'label' => 'No']);
});

it('serialises an unformatted state unchanged', function (): void {
    expect(IconColumn::make('on')->serializeCell(true))->toMatchArray(['icon' => 'circle-check', 'color' => 'success', 'label' => 'Yes'])
        ->and(IconColumn::make('on')->serializeCell(null))->toBeNull();
});

it('formats an icon entry the same way, as both surfaces share the concern', function (): void {
    $entry = IconEntry::make('answer')->formatStateUsing(fn (string $state): bool => $state === 'yes');

    expect($entry->serializeCell('no'))->toMatchArray(['icon' => 'circle-x']);
});
