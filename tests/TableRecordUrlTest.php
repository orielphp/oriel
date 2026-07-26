<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

it('omits _url from every row when recordUrl is never called', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode();

    expect($node['props']['rows'][0])->not->toHaveKey('_url');
});

it('adds a reserved _url key beside _key for a literal recordUrl', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->recordUrl('/members/all')
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode();

    expect($node['props']['rows'][0])->toBe(['_key' => '1', 'name' => 'Ada', '_url' => '/members/all']);
});

it('resolves a per-row recordUrl closure with the record injected by name', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->recordUrl(fn (array $record) => '/members/'.$record['_key'])
        ->records([
            ['_key' => '1', 'name' => 'Ada'],
            ['_key' => '2', 'name' => 'Grace'],
        ])
        ->toNode();

    expect(array_column($node['props']['rows'], '_url'))->toBe(['/members/1', '/members/2']);
});

it('omits _url for a specific row when the closure resolves null for it', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->recordUrl(fn (array $record) => $record['name'] === 'Ada' ? '/members/1' : null)
        ->records([
            ['_key' => '1', 'name' => 'Ada'],
            ['_key' => '2', 'name' => 'Grace'],
        ])
        ->toNode();

    expect($node['props']['rows'][0])->toHaveKey('_url')
        ->and($node['props']['rows'][1])->not->toHaveKey('_url');
});

it('exposes only the reserved _key/_url pair beside declared columns, never an undeclared key', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->recordUrl('/members/all')
        ->records([
            ['_key' => '7', 'name' => 'Ada', 'secret' => 'do-not-leak'],
        ])
        ->toNode();

    expect($node['props']['rows'][0])->toBe(['_key' => '7', 'name' => 'Ada', '_url' => '/members/all'])
        ->and($node['props']['rows'][0])->not->toHaveKey('secret');
});

it('evaluates openRecordUrlInNewTab once at table level, with no record injected, as an additive table prop', function () {
    $seenRecord = 'not called';

    $node = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->recordUrl('/members/all')
        ->openRecordUrlInNewTab(function () use (&$seenRecord): bool {
            $seenRecord = func_num_args();

            return true;
        })
        ->records([
            ['_key' => '1', 'name' => 'Ada'],
            ['_key' => '2', 'name' => 'Grace'],
        ])
        ->toNode();

    expect($node['props']['recordUrlOpensInNewTab'])->toBeTrue()
        ->and($seenRecord)->toBe(0);
});

it('omits recordUrlOpensInNewTab from the wire when false', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->recordUrl('/members/all')
        ->openRecordUrlInNewTab(false)
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode();

    expect($node['props'])->not->toHaveKey('recordUrlOpensInNewTab');
});

it('evaluates a formatStateUsing closure exactly once per row, not once per prop access', function () {
    $calls = 0;

    $node = Table::make('members')
        ->columns([
            TextColumn::make('name')->formatStateUsing(function (string $state) use (&$calls): string {
                $calls++;

                return $state;
            }),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Ada'],
            ['_key' => '2', 'name' => 'Grace'],
            ['_key' => '3', 'name' => 'Katherine'],
        ])
        ->toNode();

    // Reading the built node's rows repeatedly must not re-trigger evaluation:
    // the array is already a plain PHP value by this point, not a live closure.
    $ignored = $node['props']['rows'][0]['name'].$node['props']['rows'][1]['name'];

    expect($calls)->toBe(3);
});

// Part 0c (2026-07-26, ADR-0017 D5 amendment): the string form of recordUrl()
// substitutes {key} per row exactly as Column::url() does. Before this the row
// url was resolved server side and emitted verbatim, so the literal {key}
// reached the href and the link 404d, while the identically spelled
// Column::url('/x/{key}') worked. Two sibling APIs spelled the same way have to
// behave the same way.
it('substitutes {key} per row in a literal recordUrl', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->recordUrl('/members/{key}/edit')
        ->records([
            ['_key' => '1', 'name' => 'Ada'],
            ['_key' => '2', 'name' => 'Grace'],
        ])
        ->toNode();

    expect(array_column($node['props']['rows'], '_url'))
        ->toBe(['/members/1/edit', '/members/2/edit']);
});

it('substitutes {key} in the string a recordUrl closure resolves to', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->recordUrl(fn (array $record) => $record['name'] === 'Ada' ? '/members/{key}' : null)
        ->records([
            ['_key' => '1', 'name' => 'Ada'],
            ['_key' => '2', 'name' => 'Grace'],
        ])
        ->toNode();

    expect($node['props']['rows'][0]['_url'])->toBe('/members/1')
        ->and($node['props']['rows'][1])->not->toHaveKey('_url');
});

it('refuses a placeholder other than {key} in a literal recordUrl', function () {
    expect(fn () => Table::make('members')->recordUrl('/members/{id}'))
        ->toThrow(InvalidArgumentException::class, 'may only use the {key} placeholder');
});

it('refuses a placeholder other than {key} in the string a recordUrl closure resolves to', function () {
    expect(fn () => Table::make('members')
        ->columns([TextColumn::make('name')])
        ->recordUrl(fn () => '/members/{slug}')
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode())
        ->toThrow(InvalidArgumentException::class, 'may only use the {key} placeholder');
});
