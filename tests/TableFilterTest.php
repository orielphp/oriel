<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\SelectFilter;

it('builds a select filter with a humanized label default and ordered options', function () {
    expect(SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member'])->toArray())
        ->toBe([
            'name' => 'role',
            'label' => 'Role',
            'options' => [
                ['value' => 'admin', 'label' => 'Admin'],
                ['value' => 'member', 'label' => 'Member'],
            ],
        ]);
});

it('derives the default label from the name as v5 does: first segment, first word capitalised', function () {
    expect(SelectFilter::make('access_level')->options(['a' => 'A'])->toArray()['label'])->toBe('Access level')
        ->and(SelectFilter::make('publishedAt')->options(['a' => 'A'])->toArray()['label'])->toBe('Published at')
        ->and(SelectFilter::make('author.name')->options(['a' => 'A'])->toArray()['label'])->toBe('Author');
});

it('overrides the humanized label', function () {
    expect(SelectFilter::make('role')->label('Access level')->options(['admin' => 'Admin'])->toArray()['label'])
        ->toBe('Access level');
});

it('emits the filters prop from the declared filters', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('role')])
        ->filters([SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member'])])
        ->records(fn (): array => [['_key' => '1', 'role' => 'admin']])
        ->toNode();

    expect($node['props']['filters'])->toBe([
        [
            'name' => 'role',
            'label' => 'Role',
            'options' => [
                ['value' => 'admin', 'label' => 'Admin'],
                ['value' => 'member', 'label' => 'Member'],
            ],
        ],
    ]);
});

it('omits the filters prop when no filter is declared', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->records([])
        ->toNode();

    expect($node['props'])->not->toHaveKey('filters');
});

it('sends no filter control on a records based table, and the request changes no row (ADR-0011 amendment 2026-12-02)', function () {
    $request = Request::create('/members', 'GET', ['filter' => ['role' => ['value' => 'admin']]]);
    app()->instance('request', $request);

    $node = Table::make('members')
        ->columns([TextColumn::make('role')])
        ->filters([SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member'])])
        ->records([['_key' => '1', 'role' => 'admin'], ['_key' => '2', 'role' => 'member']])
        ->toNode();

    expect($node['props'])->not->toHaveKey('filters')
        ->and(array_column($node['props']['rows'], 'role'))->toBe(['admin', 'member']);
});
