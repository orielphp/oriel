<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Oriel\Oriel\Schema\Columns\Layout\Stack as LayoutStack;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

// ADR-0082: the AUTHOR's own condition on whether a column exists at all. A
// different question from toggleable(), which is the reader's column manager.

function visibilityTable(TextColumn ...$extra): Table
{
    return Table::make('projects')
        ->columns([TextColumn::make('name')->label('Name')->searchable()->sortable(), ...$extra])
        ->records([['_key' => '1', 'name' => 'Ada', 'secret' => 'x', 'budget' => 5]]);
}

it('resolves hidden and visible in v5 order', function () {
    expect(TextColumn::make('a')->isHidden())->toBeFalse()
        ->and(TextColumn::make('a')->hidden()->isHidden())->toBeTrue()
        ->and(TextColumn::make('a')->visible(false)->isHidden())->toBeTrue()
        // hidden() wins outright, which is v5's own order rather than a choice.
        ->and(TextColumn::make('a')->hidden()->visible()->isHidden())->toBeTrue()
        ->and(TextColumn::make('a')->hidden(false)->visible(false)->isHidden())->toBeTrue();
});

it('takes a hidden column out of the serialized tree', function () {
    $columns = visibilityTable(TextColumn::make('secret')->label('Secret')->hidden())
        ->toNode()['props']['columns'];

    expect(array_column($columns, 'key'))->toBe(['name'])
        // POSITIVE CONTROL: the same column is there without the condition.
        ->and(array_column(visibilityTable(TextColumn::make('secret')->label('Secret'))->toNode()['props']['columns'], 'key'))
        ->toBe(['name', 'secret']);
});

it('takes it out of a layout container too', function () {
    $columns = Table::make('projects')
        ->columns([
            LayoutStack::make([
                TextColumn::make('name')->label('Name'),
                TextColumn::make('secret')->label('Secret')->hidden(),
            ]),
        ])
        ->records([['_key' => '1', 'name' => 'Ada', 'secret' => 'x']])
        ->toNode()['props']['columns'];

    expect(array_column($columns[0]['children'], 'key'))->toBe(['name']);
});

it('takes it out of the SEARCH whitelist, which is the half a tree-only filter would miss', function () {
    // v5 gates its own search on the same isHidden() flag
    // (tables/src/Concerns/CanSearchRecords.php:91,159,185,281 at v5.8.2), and
    // this is the assertion that says Oriel does too. Observed through the one
    // thing the whitelist decides that a reader can see: a table whose ONLY
    // searchable column is hidden offers no search box at all.
    $hidden = Table::make('projects')
        ->columns([TextColumn::make('name')->label('Name'), TextColumn::make('secret')->label('Secret')->searchable()->hidden()])
        ->records([['_key' => '1', 'name' => 'Ada', 'secret' => 'x']]);

    expect($hidden->toNode()['props'])->not->toHaveKey('search')
        // POSITIVE CONTROL: the same column unhidden brings the box back, so
        // this is the condition rather than a table that never had a search.
        ->and(Table::make('projects')
            ->columns([TextColumn::make('name')->label('Name'), TextColumn::make('secret')->label('Secret')->searchable()])
            ->records([['_key' => '1', 'name' => 'Ada', 'secret' => 'x']])
            ->toNode()['props'])->toHaveKey('search');
});

it('takes it out of the SORT whitelist, which the columns-layout sort control is drawn from', function () {
    // The sort whitelist has one reader a static table can observe: the
    // columns-layout sort control, which v5 gates on count($sortableColumns)
    // and Oriel gates on the same set. A table whose only sortable column the
    // author hid draws no control and emits none of its strings.
    $hidden = Table::make('projects')
        ->columns([LayoutStack::make([
            TextColumn::make('name')->label('Name'),
            TextColumn::make('budget')->label('Budget')->sortable()->hidden(),
        ])])
        ->records([['_key' => '1', 'name' => 'Ada', 'budget' => 5]]);

    expect($hidden->toNode()['props']['translations'])->not->toHaveKey('sortBy');

    // POSITIVE CONTROL: unhidden, the same declaration draws it.
    $shown = Table::make('projects')
        ->columns([LayoutStack::make([
            TextColumn::make('name')->label('Name'),
            TextColumn::make('budget')->label('Budget')->sortable(),
        ])])
        ->records([['_key' => '1', 'name' => 'Ada', 'budget' => 5]]);

    expect($shown->toNode()['props']['translations'])->toHaveKey('sortBy');
});

it('resolves the condition per request rather than freezing it at construction', function () {
    $table = fn (): Table => visibilityTable(
        TextColumn::make('secret')
            ->label('Secret')
            ->hidden(fn (): bool => request()->boolean('lock')),
    );

    // The SAME declaration, two requests, two answers. That is the whole reason
    // the condition is a Closure and the reason the filter runs at read time.
    app()->instance('request', Request::create('/projects'));
    expect(array_column($table()->toNode()['props']['columns'], 'key'))->toBe(['name', 'secret']);

    app()->instance('request', Request::create('/projects?lock=1'));
    expect(array_column($table()->toNode()['props']['columns'], 'key'))->toBe(['name']);
});

it('still refuses a duplicate key that a condition happens to hide today', function () {
    // The construction guards read the DECLARED set: a duplicate key is a
    // construction error whatever today's condition says, and the guard runs
    // where there is no request for a Closure to resolve against.
    Table::make('projects')->columns([
        TextColumn::make('name')->label('One'),
        TextColumn::make('name')->label('Two')->hidden(),
    ]);
})->throws(InvalidArgumentException::class, 'declared twice');

it('is a different question from the reader\'s column manager', function () {
    // toggleable() leaves the column on the wire with a flag; hidden() takes it
    // off. A reader can reveal the first and cannot reach the second.
    $columns = visibilityTable(TextColumn::make('budget')->label('Budget')->toggleable())
        ->toNode()['props']['columns'];

    expect(array_column($columns, 'key'))->toBe(['name', 'budget'])
        ->and($columns[1]['toggleable'])->toBeTrue();
});

it('narrows a summary to the columns this request has', function () {
    $table = Table::make('projects')
        ->columns([
            TextColumn::make('name')->label('Name'),
            TextColumn::make('budget')->label('Budget')->summarize([Sum::make()->label('Total')])->hidden(),
        ])
        ->records([['_key' => '1', 'name' => 'Ada', 'budget' => 5]]);

    // A summary cell under a column nobody is shown would be a value with no
    // header, so the footer goes with the column.
    expect($table->toNode()['props'])->not->toHaveKey('summaries');
});
