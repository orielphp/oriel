<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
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

it('refuses a key binding on a row action, however it was set', function (Closure $rowActions) {
    expect(fn () => Table::make('members')
        ->columns([TextColumn::make('name')])
        ->recordActions($rowActions())
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode())
        ->toThrow(InvalidArgumentException::class, 'keyBindings()');
})->with([
    'bare' => [fn () => [Action::make('View')->url('/members/{key}')->keyBindings('mod+e')]],
    'in a group' => [fn () => [ActionGroup::make([Action::make('View')->url('/members/{key}')->keyBindings('mod+e')])]],
    'in a nested group' => [fn () => [ActionGroup::make([ActionGroup::make([Action::make('View')->url('/members/{key}')->keyBindings('mod+e')])->label('More')])]],
]);

it('refuses a key binding a modifier set on a row action', function () {
    expect(fn () => Table::make('members')
        ->columns([TextColumn::make('name')])
        ->modifyUngroupedRecordActionsUsing(fn (Action $action) => $action->keyBindings('mod+e'))
        ->recordActions([Action::make('View')->url('/members/{key}')])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode())
        ->toThrow(InvalidArgumentException::class, 'keyBindings()');
});

it('refuses a key binding chained on a row action after recordActions() and before toNode()', function (Closure $chain) {
    $action = Action::make('View')->url('/members/{key}');
    $table = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->recordActions([$chain($action)])
        ->records([['_key' => '1', 'name' => 'Ada']]);

    $action->keyBindings('mod+e');

    expect(fn () => $table->toNode())->toThrow(InvalidArgumentException::class, 'keyBindings()');
})->with([
    'bare' => [fn (Action $action) => $action],
    'in a group' => [fn (Action $action) => ActionGroup::make([$action])],
    'in a nested group' => [fn (Action $action) => ActionGroup::make([ActionGroup::make([$action])->label('More')])],
]);

it('still draws a key binding on a header action and on a row action without one', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->headerActions([Action::make('New')->url('/members/create')->keyBindings('mod+shift+n')])
        ->recordActions([Action::make('View')->url('/members/{key}')])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode();

    expect($node['props']['headerActions'][0]['props']['keyBindings'])->toBe(['mod+shift+n'])
        ->and($node['props']['recordActions'][0]['props'])->not->toHaveKey('keyBindings');
});

// A row action's own visible() and hidden() are asked per row, as v5 asks them at draw time.
function openRowsTable(array $recordActions): array
{
    return Table::make('tickets')
        ->columns([TextColumn::make('title')])
        ->recordActions($recordActions)
        ->records([
            ['_key' => '1', 'title' => 'Open one', 'status' => 'open'],
            ['_key' => '2', 'title' => 'Closed one', 'status' => 'closed'],
        ])
        ->toNode()['props'];
}

it('draws a row action whose visible() reads the record, and hides it on the rows it says no to', function () {
    $props = openRowsTable([Action::make('Close')->key('close')->url('/tickets/{key}/close')->visible(fn ($record): bool => $record['status'] === 'open')]);

    expect($props['recordActions'])->toHaveCount(1)
        ->and($props['rows'][0])->not->toHaveKey('_hiddenActions')
        ->and($props['rows'][1]['_hiddenActions'])->toBe(['close']);
});

it('hides a row action whose hidden() reads the record on the rows it says yes to', function () {
    $props = openRowsTable([Action::make('Reopen')->key('reopen')->url('/tickets/{key}/reopen')->hidden(fn (array $record): bool => $record['status'] === 'open')]);

    expect($props['recordActions'])->toHaveCount(1)
        ->and($props['rows'][0]['_hiddenActions'])->toBe(['reopen'])
        ->and($props['rows'][1])->not->toHaveKey('_hiddenActions');
});

it('asks the conditions that do not read the record where the table draws, and the ones that do per row', function () {
    $props = openRowsTable([
        Action::make('Close')->key('close')->url('/tickets/{key}/close')->visible(false)->hidden(fn ($record): bool => false),
        Action::make('Peek')->key('peek')->url('/tickets/{key}')->visible(true)->hidden(fn ($record): bool => $record['status'] === 'closed'),
    ]);

    expect(array_column(array_column($props['recordActions'], 'props'), 'label'))->toBe(['Peek'])
        ->and($props['rows'][0])->not->toHaveKey('_hiddenActions')
        ->and($props['rows'][1]['_hiddenActions'])->toBe(['peek']);
});

it('hides a row group whose own visible() reads the record, and one whose members all read it', function () {
    $props = openRowsTable([
        ActionGroup::make([Action::make('A')->url('/a/{key}')])->key('own')->visible(fn ($record): bool => $record['status'] === 'open'),
        ActionGroup::make([Action::make('B')->key('b')->url('/b/{key}')->visible(fn ($record): bool => $record['status'] === 'closed')])->key('members'),
    ]);

    expect($props['recordActions'])->toHaveCount(2)
        ->and($props['rows'][0]['_hiddenActions'])->toBe(['members'])
        ->and($props['rows'][1]['_hiddenActions'])->toBe(['own']);
});

it('hides a group member on the rows it says no to and keeps the group while another member stays', function () {
    $props = openRowsTable([
        ActionGroup::make([
            Action::make('Close')->key('close')->url('/tickets/{key}/close')->visible(fn ($record): bool => $record['status'] === 'open'),
            Action::make('Reopen')->key('reopen')->url('/tickets/{key}/reopen')->hidden(fn ($record): bool => $record['status'] === 'open'),
            Action::make('View')->url('/tickets/{key}'),
        ])->key('more'),
    ]);

    expect($props['rows'][0]['_hiddenActions'])->toBe(['reopen'])
        ->and($props['rows'][1]['_hiddenActions'])->toBe(['close']);
});

it('hides a member of a nested group, and names the outer group alone once nothing is left in it', function () {
    $props = openRowsTable([
        ActionGroup::make([
            ActionGroup::make([
                Action::make('Close')->key('close')->url('/tickets/{key}/close')->visible(fn ($record): bool => $record['status'] === 'open'),
                Action::make('Peek')->url('/tickets/{key}'),
            ])->label('Inner')->key('inner'),
        ])->key('outer'),
        ActionGroup::make([
            ActionGroup::make([
                Action::make('Mute')->key('mute')->url('/tickets/{key}/mute')->visible(fn ($record): bool => $record['status'] === 'open'),
            ])->label('Only')->key('only-inner'),
        ])->key('only-outer'),
    ]);

    expect($props['rows'][0])->not->toHaveKey('_hiddenActions')
        ->and($props['rows'][1]['_hiddenActions'])->toBe(['close', 'only-outer']);
});

it('names no member a static condition already leaves undrawn', function () {
    $props = openRowsTable([
        ActionGroup::make([
            Action::make('Gone')->key('gone')->url('/tickets/{key}/gone')->visible(false)->hidden(fn ($record): bool => true),
            Action::make('Close')->key('close')->url('/tickets/{key}/close')->visible(fn ($record): bool => $record['status'] === 'open'),
            Action::make('View')->url('/tickets/{key}'),
        ])->key('more'),
    ]);

    expect($props['rows'][0])->not->toHaveKey('_hiddenActions')
        ->and($props['rows'][1]['_hiddenActions'])->toBe(['close']);
});

it('refuses a member made to vary by record after the table was handed it, at serialization', function () {
    $member = Action::make()->label(fn (): string => 'Close')->url('/tickets/{key}/close');
    $table = Table::make('tickets')
        ->columns([TextColumn::make('title')])
        ->recordActions([ActionGroup::make([$member, Action::make('View')->url('/tickets/{key}')])->key('more')])
        ->records([['_key' => '1', 'title' => 'One', 'status' => 'open']]);

    expect($table->toNode()['props']['rows'][0])->not->toHaveKey('_hiddenActions');

    $member->visible(fn ($record): bool => true);

    expect(fn () => $table->toNode())->toThrow(InvalidArgumentException::class, 'must carry key()');
});

it('refuses a group member that reads the record and carries no key', function () {
    expect(fn () => openRowsTable([ActionGroup::make([Action::make()->label(fn (): string => 'Close')->url('/tickets/{key}/close')->visible(fn ($record): bool => true)])->key('more')]))
        ->toThrow(InvalidArgumentException::class, 'must carry key()');
});

it('refuses an unkeyed or shared key where the actions are declared, before any row is drawn', function () {
    $table = Table::make('tickets')->columns([TextColumn::make('title')]);

    expect(fn () => $table->recordActions([ActionGroup::make([Action::make()->label(fn (): string => 'Close')->url('/c/{key}')->visible(fn ($record): bool => true)])->key('more')]))
        ->toThrow(InvalidArgumentException::class, 'must carry key()')
        ->and(fn () => Table::make('tickets')->columns([TextColumn::make('title')])->recordActions([
            Action::make('A')->key('x')->url('/a/{key}'),
            ActionGroup::make([Action::make('B')->key('x')->url('/b/{key}')->visible(fn ($record): bool => true)])->key('g'),
        ]))->toThrow(InvalidArgumentException::class, 'share the key "x"');
});

it('refuses a key a member shares with another row action at any depth, whichever came first', function (Closure $recordActions) {
    expect(fn () => openRowsTable($recordActions()))
        ->toThrow(InvalidArgumentException::class, 'share the key "close"');
})->with([
    'member then top-level' => [fn () => [
        ActionGroup::make([Action::make('A')->key('close')->url('/a/{key}')->visible(fn ($record): bool => true)])->key('g'),
        Action::make('B')->key('close')->url('/b/{key}'),
    ]],
    'top-level then member' => [fn () => [
        Action::make('B')->key('close')->url('/b/{key}'),
        ActionGroup::make([Action::make('A')->key('close')->url('/a/{key}')->visible(fn ($record): bool => true)])->key('g'),
    ]],
    'two members' => [fn () => [ActionGroup::make([
        Action::make('A')->key('close')->url('/a/{key}')->visible(fn ($record): bool => true),
        Action::make('B')->key('close')->url('/b/{key}')->visible(fn ($record): bool => true),
    ])->key('g')]],
    'member and its group' => [fn () => [ActionGroup::make([Action::make('A')->key('close')->url('/a/{key}')->visible(fn ($record): bool => true)])->key('close')]],
]);

it('refuses a row action that reads the record in its visibility and carries no key', function () {
    expect(fn () => openRowsTable([Action::make()->label(fn (): string => 'Close')->url('/tickets/{key}/close')->visible(fn ($record): bool => true)]))
        ->toThrow(InvalidArgumentException::class, 'must carry key()');
});

it('leaves a row action whose visibility reads no record undrawn on every row, as before', function () {
    $props = openRowsTable([Action::make('Close')->url('/tickets/{key}/close')->visible(fn (): bool => false)]);

    expect($props)->not->toHaveKey('recordActions')
        ->and($props['rows'][0])->not->toHaveKey('_hiddenActions');
});
