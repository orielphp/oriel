<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\CheckboxColumn;
use Oriel\Oriel\Schema\Columns\ColorColumn;
use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Columns\CustomColumn;
use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\ImageColumn;
use Oriel\Oriel\Schema\Columns\Layout\Component as LayoutComponent;
use Oriel\Oriel\Schema\Columns\Layout\Grid;
use Oriel\Oriel\Schema\Columns\Layout\Panel;
use Oriel\Oriel\Schema\Columns\Layout\Split;
use Oriel\Oriel\Schema\Columns\Layout\Stack;
use Oriel\Oriel\Schema\Columns\SelectColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Columns\TextInputColumn;
use Oriel\Oriel\Schema\Columns\ToggleColumn;
use Oriel\Oriel\Schema\Components\Table;

// v5's base extraAttributes() on a column lands on the element that holds the column's content,
// inside the cell, which is a different element from the cell bag. The bag rides the column
// definition as `extraAttributes`, or, when a closure asks for the record or the state, that row's
// cell value. The four layout columns carry it on their own element.

const CONTENT_ROWS = [
    ['_key' => '1', 'id' => 1, 'name' => 'Ada', 'done' => true, 'avatar' => '/a.png', 'color' => '#f00', 'icon' => 'check', 'status' => 'a'],
    ['_key' => '2', 'id' => 2, 'name' => 'Grace', 'done' => false, 'avatar' => '/g.png', 'color' => '#0f0', 'icon' => 'x', 'status' => 'a'],
];

function contentColumns(): array
{
    return [
        'text' => fn () => TextColumn::make('name'),
        'icon' => fn () => IconColumn::make('icon'),
        'image' => fn () => ImageColumn::make('avatar'),
        'color' => fn () => ColorColumn::make('color'),
        'checkbox' => fn () => CheckboxColumn::make('done')->updateStateUsing('/cell'),
        'select' => fn () => SelectColumn::make('status')->updateStateUsing('/cell')->options(['a' => 'A']),
        'text input' => fn () => TextInputColumn::make('name')->updateStateUsing('/cell'),
        'toggle' => fn () => ToggleColumn::make('done')->updateStateUsing('/cell'),
        'custom' => fn () => CustomColumn::make('name')->component('acme:cell'),
    ];
}

function contentTable(Column ...$columns): array
{
    return json_decode((string) json_encode(Table::make('people')->columns($columns)->records(CONTENT_ROWS)->toNode()['props']), true);
}

dataset('content columns', array_map(static fn (Closure $make): array => [$make], contentColumns()));

it('covers every column builder', function (): void {
    $builders = [];

    foreach (glob(__DIR__.'/../src/Schema/Columns/*Column.php') as $file) {
        $class = 'Oriel\\Oriel\\Schema\\Columns\\'.basename($file, '.php');

        if ($class !== Column::class && is_subclass_of($class, Column::class)) {
            $builders[] = $class;
        }
    }

    expect(array_map(static fn (Closure $make): string => $make()::class, array_values(contentColumns())))->toEqualCanonicalizing($builders)
        ->and($builders)->toHaveCount(9);
});

it('sends a static content bag on the column definition and nothing when unused', function (Closure $make): void {
    $bare = contentTable($make());
    $bagged = contentTable($make()->extraAttributes(['data-testid' => 'content']));

    expect($bare['columns'][0])->not->toHaveKey('extraAttributes')
        ->and($bagged['columns'][0]['extraAttributes'])->toBe(['data-testid' => 'content'])
        ->and($bagged['columns'][0])->not->toHaveKeys(['extraCellAttributes', 'extraHeaderAttributes']);
})->with('content columns');

it('resolves a record closure once per row onto that row, keeping the definition bagless', function (Closure $make): void {
    $props = contentTable($make()->extraAttributes(fn (array $record): array => ['data-id' => (string) $record['id']]));
    $key = $props['columns'][0]['key'];

    expect($props['columns'][0])->not->toHaveKey('extraAttributes')
        ->and($props['rows'][0][$key]['extraAttributes'])->toBe(['data-id' => '1'])
        ->and($props['rows'][1][$key]['extraAttributes'])->toBe(['data-id' => '2']);
})->with('content columns');

it('runs the belt on a column and passes hostile values raw', function (Closure $make): void {
    $hostile = ['onclick' => 'alert(1)', 'style' => 'position:fixed', 'srcdoc' => '<b>'];

    expect(contentTable($make()->extraAttributes($hostile))['columns'][0]['extraAttributes'])->toBe($hostile);

    foreach (['a b', 'a>b', 'innerHTML', 'onVnodeMounted', '__proto__'] as $name) {
        expect(fn () => $make()->extraAttributes([$name => 'x']), $name)->toThrow(InvalidArgumentException::class);
    }
})->with('content columns');

function layoutMakers(): array
{
    return [
        'stack' => fn () => Stack::make([TextColumn::make('name')]),
        'split' => fn () => Split::make([TextColumn::make('name')]),
        'grid' => fn () => Grid::make(2)->schema([TextColumn::make('name')]),
        'panel' => fn () => Panel::make([TextColumn::make('name')]),
    ];
}

function layoutNode(LayoutComponent $layout): array
{
    $columns = json_decode((string) json_encode(Table::make('people')->columns([$layout])->records(CONTENT_ROWS)->toNode()['props']), true);

    return $columns['columns'][0];
}

dataset('layout columns', array_map(static fn (Closure $make): array => [$make], layoutMakers()));

it('covers all four layout columns', function (): void {
    expect(array_map(static fn (Closure $make): string => $make()::class, array_values(layoutMakers())))
        ->toEqualCanonicalizing([Stack::class, Split::class, Grid::class, Panel::class]);
});

it('carries a layout column bag on its own node, only when set, behind the belt', function (Closure $make): void {
    expect(layoutNode($make()))->not->toHaveKey('extraAttributes')
        ->and(layoutNode($make()->extraAttributes(['data-testid' => 'layout']))['extraAttributes'])->toBe(['data-testid' => 'layout']);

    expect(fn () => $make()->extraAttributes(['a b' => 'x']))->toThrow(InvalidArgumentException::class)
        ->and(fn () => layoutNode($make()->extraAttributes(fn (array $record): array => [])))->toThrow(InvalidArgumentException::class, 'cannot read a record');
})->with('layout columns');
