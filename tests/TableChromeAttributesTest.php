<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

function chromeBagTable(): Table
{
    return Table::make('members')
        ->columns([TextColumn::make('name')])
        ->records([['_key' => '1', 'name' => 'Ada Lovelace']]);
}

it('carries the table, toolbar and pagination bags, each its own, and none when unset', function () {
    $props = chromeBagTable()->toNode()['props'];

    expect($props)->not->toHaveKeys(['extraAttributes', 'extraToolbarAttributes', 'extraPaginationAttributes']);

    $props = chromeBagTable()
        ->extraAttributes(['data-table' => 'members'])
        ->extraAttributes(['class' => 'members-table'], merge: true)
        ->extraToolbarAttributes(fn (): array => ['data-toolbar' => 'members'])
        ->extraPaginationAttributes(['data-pager' => 'members'])
        ->toNode()['props'];

    expect((array) $props['extraAttributes'])->toBe(['data-table' => 'members', 'class' => 'members-table'])
        ->and((array) $props['extraToolbarAttributes'])->toBe(['data-toolbar' => 'members'])
        ->and((array) $props['extraPaginationAttributes'])->toBe(['data-pager' => 'members']);
});

it('refuses a bag closure that asks for a record, since the bag resolves once for the table', function () {
    expect(fn () => chromeBagTable()->extraToolbarAttributes(fn (Model $record): array => [])->toNode())
        ->toThrow(InvalidArgumentException::class, 'cannot read a record');
});

it('refuses a pagination bag on an unpaginated table, where it would reach nothing', function () {
    expect(fn () => chromeBagTable()->paginated(false)->extraPaginationAttributes(['data-pager' => 'x'])->toNode())
        ->toThrow(InvalidArgumentException::class, 'draws no pagination bar');
});
