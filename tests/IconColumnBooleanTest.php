<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\ColorColumn;
use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\ImageColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Entries\IconEntry;
use Oriel\Oriel\Schema\Enums\IconSize;

/**
 * IconColumn and IconEntry share one trait, so every rule is asserted on both surfaces: a static
 * icon(), a boolean() that takes a Closure or false, a color() that wins in boolean mode, Closure
 * boolean icons and colours, a Closure size, and a null state that draws nothing.
 */
function iconCells(IconColumn $column, mixed $state, mixed $record = null): mixed
{
    return $column->serializeCell($state, $record);
}

it('draws a static icon for every row, which is by-state mode without a closure', function (): void {
    $column = IconColumn::make('status')->icon('star');

    expect(iconCells($column, 'a'))->toBe(['icon' => 'star', 'label' => 'a'])
        ->and(iconCells($column, true))->toBe(['icon' => 'star', 'label' => 'Yes'])
        ->and(iconCells($column, 'a')['icon'])->toBe(iconCells($column, 'b')['icon']);

    // The positive control: with no icon() the same states draw the boolean pair.
    expect(iconCells(IconColumn::make('status'), true)['icon'])->toBe('circle-check');
});

it('lets a color beside a static icon colour it', function (): void {
    expect(iconCells(IconColumn::make('s')->icon('star')->color('warning'), 'x'))->toBe(['icon' => 'star', 'color' => 'warning', 'label' => 'x']);
});

it('honours color() in boolean mode, over the true and false colours, as v5 does', function (): void {
    $plain = IconColumn::make('on');
    $coloured = IconColumn::make('on')->color('info');

    expect(iconCells($plain, true)['color'])->toBe('success')
        ->and(iconCells($plain, false)['color'])->toBe('danger')
        ->and(iconCells($coloured, true))->toBe(['icon' => 'circle-check', 'color' => 'info', 'label' => 'Yes'])
        ->and(iconCells($coloured, false))->toBe(['icon' => 'circle-x', 'color' => 'info', 'label' => 'No']);

    // A colour that resolves to nothing falls back to the boolean colour instead of blanking it.
    expect(iconCells(IconColumn::make('on')->color(fn (): ?string => null), false)['color'])->toBe('danger');
});

it('takes a Closure for boolean() and asks it per cell with the state and the record', function (): void {
    $seen = [];
    $column = IconColumn::make('flag')->icon('star')->boolean(function (mixed $state, mixed $record) use (&$seen): bool {
        $seen[] = [$state, $record];

        return $record['mode'] === 'bool';
    });

    // icon() wins while it is set, so the closure has no say yet.
    expect(iconCells($column, 1, ['mode' => 'bool'])['icon'])->toBe('star');

    $closureOnly = IconColumn::make('flag')->boolean(function (mixed $state, mixed $record) use (&$seen): bool {
        $seen[] = [$state, $record];

        return $record['mode'] === 'bool';
    });

    expect(iconCells($closureOnly, true, ['mode' => 'bool'])['icon'])->toBe('circle-check')
        ->and(iconCells($closureOnly, true, ['mode' => 'other']))->toBeNull()
        ->and($seen)->toBe([[true, ['mode' => 'bool']], [true, ['mode' => 'other']]]);
});

it('draws nothing for boolean(false) with no icon, and the icon when there is one', function (): void {
    expect(iconCells(IconColumn::make('on')->boolean(false), true))->toBeNull()
        ->and(iconCells(IconColumn::make('on')->boolean(false)->icon('star'), true)['icon'])->toBe('star');

    // boolean(true) still clears an icon() that came before it, which is how it re-enables the pair.
    expect(iconCells(IconColumn::make('on')->icon('star')->boolean(), false)['icon'])->toBe('circle-x');
});

it('draws nothing for a null state in boolean mode, where a red No stood in for it', function (): void {
    $column = IconColumn::make('verified');

    expect(iconCells($column, null))->toBeNull()
        ->and(iconCells($column, false))->toBe(['icon' => 'circle-x', 'color' => 'danger', 'label' => 'No'])
        ->and(iconCells($column, 0)['label'])->toBe('No')
        ->and(iconCells($column, true)['label'])->toBe('Yes');
});

it('leaves a null cell null in a serialized table row and a blank value on an icon entry', function (): void {
    $table = Table::make('people')
        ->columns([TextColumn::make('name'), IconColumn::make('verified')])
        ->records([['_key' => '1', 'name' => 'Ada', 'verified' => null], ['_key' => '2', 'name' => 'Grace', 'verified' => false]]);

    $rows = $table->toNode()['props']['rows'];

    expect($rows[0]['verified'])->toBeNull()
        ->and($rows[1]['verified'])->toBe(['icon' => 'circle-x', 'color' => 'danger', 'label' => 'No']);

    $entry = fn (mixed $state): mixed => Infolist::make()->record(['verified' => $state])->schema([IconEntry::make('verified')])->toNode()['children'][0]['props']['value'];

    expect($entry(null))->toBeNull()
        ->and($entry(true)['icon'])->toBe('circle-check');
});

it('resolves the boolean icons and colours per cell when they are Closures', function (): void {
    $column = IconColumn::make('on')
        ->trueIcon(fn (mixed $state, mixed $record): string => $record['trueIcon'])
        ->falseIcon(fn (): string => 'minus')
        ->trueColor(fn (): string => 'primary')
        ->falseColor('gray');

    expect(iconCells($column, true, ['trueIcon' => 'heart']))->toBe(['icon' => 'heart', 'color' => 'primary', 'label' => 'Yes'])
        ->and(iconCells($column, false, ['trueIcon' => 'heart']))->toBe(['icon' => 'minus', 'color' => 'gray', 'label' => 'No']);
});

it('resolves the size once at serialization, refusing what is not a size', function (): void {
    expect(IconColumn::make('s')->size(fn (): IconSize => IconSize::Large)->toArray()['size'])->toBe('lg')
        ->and(IconColumn::make('s')->size(fn (): string => 'xl')->toArray()['size'])->toBe('xl')
        ->and(IconColumn::make('s')->size(fn (): ?string => null)->toArray())->not->toHaveKey('size')
        ->and(fn () => IconColumn::make('s')->size(fn (): string => '24px')->toArray())->toThrow(InvalidArgumentException::class, 'is not one of Oriel\'s six')
        ->and(fn () => IconColumn::make('s')->size('24px'))->toThrow(InvalidArgumentException::class, 'is not one of Oriel\'s six');
});

it('gives the entry the same surface as the column', function (): void {
    $node = fn (IconEntry $entry, mixed $state): array => Infolist::make()->record(['x' => $state])->schema([$entry])->toNode()['children'][0]['props'];

    $props = $node(IconEntry::make('x')->icon('star')->color('info')->size(fn (): string => 'lg'), 'v');

    expect($props['value'])->toBe(['icon' => 'star', 'color' => 'info', 'label' => 'v'])
        ->and($props['size'])->toBe('lg')
        ->and($node(IconEntry::make('x')->color('info'), true)['value']['color'])->toBe('info')
        ->and($node(IconEntry::make('x')->boolean(false), true)['value'])->toBeNull();
});

it('carries a closure url() on an icon and an image cell, as a color cell does', function (): void {
    $rows = Table::make('people')
        ->columns([
            TextColumn::make('name'),
            IconColumn::make('verified')->url(fn (array $record): string => '/people/'.$record['_key']),
            ImageColumn::make('avatar')->url(fn (array $record): string => '/people/'.$record['_key'].'/avatar'),
            ColorColumn::make('tint')->url(fn (array $record): string => '/people/'.$record['_key'].'/tint'),
        ])
        ->records([['_key' => '1', 'name' => 'Ada', 'verified' => true, 'avatar' => 'https://example.test/a.png', 'tint' => '#ff0000']])
        ->toNode()['props']['rows'];

    expect($rows[0]['tint']['url'] ?? null)->toBe('/people/1/tint')
        ->and($rows[0]['verified']['url'] ?? null)->toBe('/people/1')
        ->and($rows[0]['avatar']['url'] ?? null)->toBe('/people/1/avatar');
});
