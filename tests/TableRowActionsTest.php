<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Table;

it('emits record actions as serialized action nodes carrying the key placeholder', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->recordActions([
            Action::make('View')->url('/members/{key}'),
            Action::make('Deactivate')->action('/members/{key}/deactivate')->color('danger')->requiresConfirmation(),
        ])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode();

    $actions = $node['props']['recordActions'];

    expect($actions)->toHaveCount(2)
        ->and($actions[0])->toBe(['type' => 'action', 'props' => ['label' => 'View', 'url' => '/members/{key}']])
        ->and($actions[1]['props']['action'])->toBe('/members/{key}/deactivate')
        ->and($actions[1]['props']['color'])->toBe('danger')
        ->and($actions[1]['props'])->toHaveKey('confirm');
});

it('rejects a row action placeholder other than key at registration', function () {
    Table::make('members')
        ->columns([TextColumn::make('name')])
        ->recordActions([Action::make('View')->url('/members/{id}')]);
})->throws(InvalidArgumentException::class);

it('accepts a {key} placeholder in a record action modal prefill url', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->recordActions([
            Action::make('Edit')
                ->action('/members/{key}/edit')
                ->schema([TextInput::make('name')])
                ->prefill('/members/{key}/edit'),
        ])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode();

    expect($node['props']['recordActions'][0]['props']['modal']->prefill)->toBe('/members/{key}/edit');
});

it('rejects a non-key placeholder in a record action modal prefill url', function () {
    Table::make('members')
        ->columns([TextColumn::make('name')])
        ->recordActions([
            Action::make('Edit')
                ->action('/members/{key}/edit')
                ->schema([TextInput::make('name')])
                ->prefill('/members/{id}/edit'),
        ]);
})->throws(InvalidArgumentException::class);

it('rejects a non-key placeholder a record action closure resolves to, at serialization', function () {
    Table::make('members')
        ->columns([TextColumn::make('name')])
        ->recordActions([Action::make('View')->url(fn (): string => '/members/{id}')])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode();
})->throws(InvalidArgumentException::class, 'may only use the {key} placeholder');

it('accepts a {key} placeholder a record action closure resolves to', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->recordActions([Action::make('View')->url(fn (): string => '/members/{key}')])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode();

    expect($node['props']['recordActions'][0]['props']['url'])->toBe('/members/{key}');
});

it('rejects a non-key placeholder a record action prefill closure resolves to', function () {
    Table::make('members')
        ->columns([TextColumn::make('name')])
        ->recordActions([
            Action::make('Edit')
                ->action('/members/{key}/edit')
                ->schema([TextInput::make('name')])
                ->prefill(fn (): string => '/members/{id}/edit'),
        ])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode();
})->throws(InvalidArgumentException::class, 'may only use the {key} placeholder');

it('accepts a row action url with no placeholder', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->recordActions([Action::make('Docs')->url('/docs')])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode();

    expect($node['props']['recordActions'][0]['props']['url'])->toBe('/docs');
});

it('omits the record actions prop when none are declared', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->records([])
        ->toNode();

    expect($node['props'])->not->toHaveKey('recordActions');
});
