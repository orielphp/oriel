<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\CustomColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

function customColumnTable(CustomColumn $column, array $records): array
{
    return Table::make('orders')
        ->columns([TextColumn::make('name'), $column])
        ->records($records)
        ->toNode()['props'];
}

it('serialises the column definition with the component it names', function () {
    $column = CustomColumn::make('progress')->component('acme:progress-bar')->toArray();

    expect($column)->toBe(['key' => 'progress', 'label' => 'Progress', 'type' => 'custom', 'component' => 'acme:progress-bar']);
});

it('keeps every ordinary column key working beside the component', function () {
    $column = CustomColumn::make('progress')
        ->component('acme:progress-bar')
        ->label('Done')
        ->sortable()
        ->toggleable(isToggledHiddenByDefault: true)
        ->alignEnd()
        ->width('8rem')
        ->toArray();

    expect($column)->toMatchArray([
        'label' => 'Done',
        'sortable' => true,
        'toggleable' => true,
        'toggledHiddenByDefault' => true,
        'width' => '8rem',
        'component' => 'acme:progress-bar',
    ])->and($column['align'])->toBe('end');
});

it('always sends the cell as the state with the props beside it', function () {
    $props = customColumnTable(
        CustomColumn::make('progress')->component('acme:progress-bar')->props(['max' => 100, 'unit' => 'pt']),
        [['_key' => '1', 'name' => 'Order', 'progress' => 40]],
    );

    expect($props['rows'][0]['progress'])->toBe(['value' => 40, 'props' => ['max' => 100, 'unit' => 'pt']]);
});

it('omits props when there are none', function () {
    $props = customColumnTable(CustomColumn::make('progress')->component('acme:progress-bar'), [['_key' => '1', 'name' => 'Order', 'progress' => 40]]);

    expect($props['rows'][0]['progress'])->toBe(['value' => 40]);
});

it('evaluates a props closure once per row with the state and the record', function () {
    $props = customColumnTable(
        CustomColumn::make('progress')
            ->component('acme:progress-bar')
            ->props(fn (mixed $state, array $record): array => ['label' => $record['name'], 'done' => $state >= 100]),
        [
            ['_key' => '1', 'name' => 'First', 'progress' => 40],
            ['_key' => '2', 'name' => 'Second', 'progress' => 100],
        ],
    );

    expect($props['rows'][0]['progress']['props'])->toBe(['label' => 'First', 'done' => false])
        ->and($props['rows'][1]['progress']['props'])->toBe(['label' => 'Second', 'done' => true]);
});

it('formats the state and carries a per record tooltip like any column', function () {
    $props = customColumnTable(
        CustomColumn::make('progress')
            ->component('acme:progress-bar')
            ->formatStateUsing(fn (int $state): int => $state * 2)
            ->tooltip(fn (mixed $state): string => "Now {$state}"),
        [['_key' => '1', 'name' => 'Order', 'progress' => 40]],
    );

    expect($props['rows'][0]['progress'])->toBe(['value' => 80, 'tooltip' => 'Now 40']);
});

it('refuses a column that names no component when it serialises', function () {
    expect(fn () => CustomColumn::make('progress')->toArray())->toThrow(InvalidArgumentException::class, 'needs the component');
});

it('applies the namespace rule of Custom and CustomField', function (string $type, string $message) {
    expect(fn () => CustomColumn::make('progress')->component($type))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'a core name' => ['text', 'vendor namespace'],
    'a malformed name' => ['Acme:Bar', 'vendor namespace'],
    'an empty name' => ['', 'needs the wire type'],
]);

it('refuses props the renderer owns, unnamed props and values that cannot cross the wire', function (array $props, string $message) {
    expect(fn () => CustomColumn::make('progress')->props($props))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'value' => [['value' => 1], 'set by the renderer'],
    'rowKey' => [['rowKey' => 1], 'set by the renderer'],
    'a list' => [[1, 2], 'must be named'],
    'an object' => [['when' => new DateTimeImmutable], 'cannot cross the wire'],
    'a closure' => [['max' => fn (): int => 1], 'holds a closure'],
    'a nested closure' => [['max' => ['a' => fn (): int => 1]], 'holds a closure'],
]);

it('refuses what a props closure returns by the same rules', function (mixed $returned, string $message) {
    $column = CustomColumn::make('progress')->component('acme:progress-bar')->props(fn (): mixed => $returned);

    expect(fn () => customColumnTable($column, [['_key' => '1', 'name' => 'Order', 'progress' => 40]]))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'a scalar' => [5, 'must be an array'],
    'a reserved name' => [['rowKey' => 'x'], 'set by the renderer'],
    'an object' => [['when' => new DateTimeImmutable], 'cannot cross the wire'],
]);
