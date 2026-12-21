<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Schema\Columns\CheckboxColumn;
use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Columns\ImageColumn;
use Oriel\Oriel\Schema\Columns\SelectColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Columns\TextInputColumn;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Entries\ImageEntry;

// The per-record arm of the cell, input and image bags. A closure that asks for the record or the
// state resolves once per row and rides that row's cell value, so the column definition carries no
// bag and a table that never asks pays nothing on the wire. The header bag stays static.

const RECORD_ROWS = [
    ['_key' => '1', 'id' => 1, 'name' => 'Ada', 'estimate' => '3', 'done' => true, 'status' => 'a', 'avatar' => '/a.png', 'late' => true],
    ['_key' => '2', 'id' => 2, 'name' => 'Grace', 'estimate' => '5', 'done' => false, 'status' => 'a', 'avatar' => '/g.png', 'late' => false],
];

function recordTable(Column ...$columns): array
{
    return json_decode((string) json_encode(Table::make('people')->columns($columns)->records(RECORD_ROWS)->toNode()['props']), true);
}

dataset('record bag columns', [
    'text cell' => [fn (Closure $bag) => TextColumn::make('name')->extraCellAttributes($bag), 'extraCellAttributes', 'name'],
    'text input control' => [fn (Closure $bag) => TextInputColumn::make('estimate')->updateStateUsing('/cell')->extraInputAttributes($bag), 'extraInputAttributes', 'estimate'],
    'checkbox control' => [fn (Closure $bag) => CheckboxColumn::make('done')->updateStateUsing('/cell')->extraInputAttributes($bag), 'extraInputAttributes', 'done'],
    'select control' => [fn (Closure $bag) => SelectColumn::make('status')->updateStateUsing('/cell')->options(['a' => 'A'])->extraInputAttributes($bag), 'extraInputAttributes', 'status'],
    'image' => [fn (Closure $bag) => ImageColumn::make('avatar')->extraImgAttributes($bag), 'extraImgAttributes', 'avatar'],
]);

it('resolves a record closure once per row onto that row, and leaves the column definition bagless', function (Closure $make, string $prop, string $key): void {
    $props = recordTable($make(fn (array $record): array => ['data-id' => (string) $record['id']]));

    expect($props['columns'][0])->not->toHaveKey($prop)
        ->and($props['rows'][0][$key][$prop])->toBe(['data-id' => '1'])
        ->and($props['rows'][1][$key][$prop])->toBe(['data-id' => '2']);
})->with('record bag columns');

it('hands a closure the state too, and keeps a row whose closure returns nothing a plain value', function (Closure $make, string $prop, string $key): void {
    $props = recordTable($make(fn (mixed $state, array $record): array => $record['late'] ? ['data-late' => 'yes'] : []));

    expect($props['rows'][0][$key][$prop])->toBe(['data-late' => 'yes'])
        ->and($props['rows'][1][$key])->not->toHaveKey($prop);
})->with('record bag columns');

it('resolves a closure that asks only for the state per row, by either name', function (): void {
    $props = recordTable(
        TextColumn::make('name')->extraCellAttributes(fn (mixed $state): array => ['data-state' => (string) $state]),
        TextColumn::make('estimate')->extraCellAttributes(fn (mixed $rawState): array => ['data-raw' => (string) $rawState]),
    );

    expect($props['columns'][0])->not->toHaveKey('extraCellAttributes')
        ->and($props['rows'][1]['name']['extraCellAttributes'])->toBe(['data-state' => 'Grace'])
        ->and($props['rows'][1]['estimate']['extraCellAttributes'])->toBe(['data-raw' => '5']);
});

it('folds every layer per row, static ones included, with the later key winning', function (): void {
    $props = recordTable(
        TextColumn::make('name')
            ->extraCellAttributes(['data-a' => 'static', 'data-keep' => 'x'])
            ->extraCellAttributes(fn (array $record): array => ['data-a' => 'row-'.$record['id']], merge: true),
    );

    expect($props['rows'][1]['name']['extraCellAttributes'])->toBe(['data-a' => 'row-2', 'data-keep' => 'x']);
});

it('costs nothing on the wire when no closure asks for a record', function (): void {
    $props = recordTable(
        TextColumn::make('name')->extraCellAttributes(['data-a' => '1'])->extraCellAttributes(fn (): array => ['data-b' => '2'], merge: true),
    );

    expect($props['columns'][0]['extraCellAttributes'])->toBe(['data-a' => '1', 'data-b' => '2'])
        ->and($props['rows'][0]['name'])->toBe('Ada');
});

it('carries a per-record image bag on an image entry', function (): void {
    $node = Infolist::make()
        ->schema([ImageEntry::make('avatar')->extraImgAttributes(fn (array $record): array => ['data-id' => (string) $record['id']])])
        ->record(['id' => 7, 'avatar' => '/a.png'])
        ->toNode()['children'][0];
    $props = json_decode((string) json_encode($node['props']), true);

    expect($props)->not->toHaveKey('extraImgAttributes')
        ->and($props['value']['extraImgAttributes'])->toBe(['data-id' => '7']);
});

it('still refuses a record closure on the heading bag, which is one cell for every row', function (): void {
    expect(fn () => recordTable(TextColumn::make('name')->extraHeaderAttributes(fn (array $record): array => [])))
        ->toThrow(InvalidArgumentException::class, 'cannot read a record');
});

it('runs the belt on every resolved row, so a bad name is refused with a good one as the control', function (Closure $make): void {
    expect(fn () => recordTable($make(fn (array $record): array => ['data-ok' => '1'])))->not->toThrow(InvalidArgumentException::class);

    foreach (['a b', 'a>b', 'innerHTML', 'onVnodeMounted', '__proto__', 'ref'] as $name) {
        expect(fn () => recordTable($make(fn (array $record): array => [$name => 'x'])), $name)->toThrow(InvalidArgumentException::class);
    }
})->with([
    'cell' => [fn (Closure $bag) => TextColumn::make('name')->extraCellAttributes($bag)],
    'input' => [fn (Closure $bag) => TextInputColumn::make('estimate')->updateStateUsing('/cell')->extraInputAttributes($bag)],
    'image' => [fn (Closure $bag) => ImageColumn::make('avatar')->extraImgAttributes($bag)],
]);

it('passes a hostile value through raw on a row, as the static bag does', function (): void {
    $hostile = ['onclick' => 'alert(1)', 'style' => 'position:fixed;inset:0', 'href' => 'javascript:alert(2)'];
    $props = recordTable(TextColumn::make('name')->extraCellAttributes(fn (array $record): array => $hostile));

    expect($props['rows'][0]['name']['extraCellAttributes'])->toBe($hostile);
});

it('accepts a model typed closure where the table reads models', function (): void {
    $column = TextColumn::make('name')->extraCellAttributes(fn (?Model $record = null): array => ['data-has-record' => $record === null ? 'no' : 'yes']);

    expect(fn () => recordTable($column))->not->toThrow(InvalidArgumentException::class);
});
