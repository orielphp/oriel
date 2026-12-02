<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

it('marks a column searchable on the wire', function () {
    expect(TextColumn::make('name')->searchable()->toArray())
        ->toBe(['key' => 'name', 'label' => 'Name', 'searchable' => true]);
});

it('omits searchable from the wire when false', function () {
    expect(TextColumn::make('name')->searchable(false)->toArray())
        ->toBe(['key' => 'name', 'label' => 'Name']);
});

it('keeps sortable and searchable independent on the wire', function () {
    expect(TextColumn::make('name')->sortable()->searchable()->toArray())
        ->toBe(['key' => 'name', 'label' => 'Name', 'sortable' => true, 'searchable' => true]);
});

it('emits the search prop as enabled when a column is searchable', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name')->searchable(), TextColumn::make('email')])
        ->records(fn (): array => [['_key' => '1', 'name' => 'Ada', 'email' => 'ada@example.com']])
        ->toNode();

    expect($node['props']['search'])->toBe(['enabled' => true]);
});

it('omits the search prop when no column is searchable', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode();

    expect($node['props'])->not->toHaveKey('search');
});

it('sends no search control on a records based table, and the request changes no row (ADR-0011 amendment 2026-12-02)', function () {
    $request = Request::create('/members', 'GET', ['search' => 'ada']);
    app()->instance('request', $request);

    $node = Table::make('members')
        ->columns([TextColumn::make('name')->searchable()])
        ->records([['_key' => '1', 'name' => 'Ada'], ['_key' => '2', 'name' => 'Grace']])
        ->toNode();

    expect($node['props'])->not->toHaveKey('search')
        ->and(array_column($node['props']['rows'], 'name'))->toBe(['Ada', 'Grace']);
});
