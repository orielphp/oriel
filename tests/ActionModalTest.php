<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Enums\Width;

it('opens a form modal from an inline schema submitting through action', function () {
    $node = Action::make('Edit')
        ->action('/users/{key}')
        ->method('put')
        ->modalHeading('Edit user')
        ->schema([TextInput::make('name')->label('Name')])
        ->toNode();

    expect($node['props'])->toMatchArray([
        'label' => 'Edit',
        'action' => '/users/{key}',
        'method' => 'put',
    ])
        ->and((array) $node['props']['modal'])->toBe(['heading' => 'Edit user'])
        ->and($node['props'])->not->toHaveKey('confirm')
        ->and($node['children'])->toHaveCount(1)
        ->and($node['children'][0]['type'])->toBe('text-input');
});

it('serializes modal width from the Filament width enum', function () {
    $node = Action::make('Edit')
        ->action('/x')
        ->modalWidth(Width::TwoExtraLarge)
        ->schema([TextInput::make('name')])
        ->toNode();

    expect($node['props']['modal']->width)->toBe('2xl');
});

it('leaves a bare form modal without chrome, defaulting the heading to the label in the renderer', function () {
    $node = Action::make('Edit')->action('/x')->schema([TextInput::make('name')])->toNode();

    expect($node['props'])->not->toHaveKey('modal')
        ->and($node['props'])->not->toHaveKey('confirm')
        ->and($node['children'])->toHaveCount(1);
});

it('rejects a form modal that also navigates with url, schema first', function () {
    Action::make('Edit')->schema([TextInput::make('name')])->url('/x');
})->throws(InvalidArgumentException::class, 'cannot also navigate');

it('rejects a form modal that also navigates with url, url first', function () {
    Action::make('Edit')->url('/x')->schema([TextInput::make('name')]);
})->throws(InvalidArgumentException::class, 'cannot also navigate');

it('rejects combining a confirmation and a form modal, confirm first', function () {
    Action::make('Edit')->action('/x')->requiresConfirmation()->schema([TextInput::make('name')]);
})->throws(InvalidArgumentException::class, 'either a confirmation or a form modal');

it('rejects combining a confirmation and a form modal, schema first', function () {
    Action::make('Edit')->action('/x')->schema([TextInput::make('name')])->requiresConfirmation();
})->throws(InvalidArgumentException::class, 'either a confirmation or a form modal');

it('requires an action for a form modal to submit to', function () {
    Action::make('Edit')->schema([TextInput::make('name')])->toNode();
})->throws(InvalidArgumentException::class, 'declares the action() it submits to');

it('emits the bare prefill marker in the modal object, declared before schema', function () {
    $node = Action::make('Edit')
        ->prefill()
        ->action('/users/{key}')
        ->schema([TextInput::make('name')])
        ->toNode();

    expect($node['props']['modal']->prefill)->toBeTrue();
});

it('emits a custom prefill url string', function () {
    $node = Action::make('Edit')
        ->action('/users/{key}')
        ->prefill('/users/{key}/edit-data')
        ->schema([TextInput::make('name')])
        ->toNode();

    expect($node['props']['modal']->prefill)->toBe('/users/{key}/edit-data');
});

it('resolves a prefill closure to a url string at serialization', function () {
    $node = Action::make('Edit')
        ->action('/users/{key}')
        ->prefill(fn (): string => '/users/{key}/data')
        ->schema([TextInput::make('name')])
        ->toNode();

    expect($node['props']['modal']->prefill)->toBe('/users/{key}/data');
});

it('omits prefill by default on a form modal', function () {
    $node = Action::make('Edit')
        ->action('/x')
        ->modalHeading('Edit user')
        ->schema([TextInput::make('name')])
        ->toNode();

    expect((array) $node['props']['modal'])->toBe(['heading' => 'Edit user']);
});

it('omits prefill when explicitly false', function () {
    $node = Action::make('Edit')
        ->action('/x')
        ->prefill(false)
        ->modalHeading('Edit user')
        ->schema([TextInput::make('name')])
        ->toNode();

    expect((array) $node['props']['modal'])->not->toHaveKey('prefill');
});

// ADR-0065 D1: the literal mode, on the same key.

it('carries literal prefill data on the same wire key the url modes use', function () {
    $node = Action::make('Edit')
        ->action('/users/{key}')
        ->prefill(['name' => 'Ada', 'role' => 'admin'])
        ->schema([TextInput::make('name')])
        ->toNode();

    // ONE key, three readings, discriminated by type. The client is what decides
    // whether to fetch, and an object tells it not to.
    expect($node['props']['modal']->prefill)->toBe(['name' => 'Ada', 'role' => 'admin']);
});

it('keeps nested literal prefill data whole, so a repeater row can ride it', function () {
    $node = Action::make('Edit')
        ->action('/orders/{key}')
        ->prefill(['lines' => [['kind' => 'hours'], ['kind' => 'fixed']]])
        ->schema([TextInput::make('name')])
        ->toNode();

    expect($node['props']['modal']->prefill)->toBe(['lines' => [['kind' => 'hours'], ['kind' => 'fixed']]]);
});

it('resolves a prefill closure that returns literal data', function () {
    $node = Action::make('Edit')
        ->action('/users/{key}')
        ->prefill(fn (): array => ['name' => 'Grace'])
        ->schema([TextInput::make('name')])
        ->toNode();

    expect($node['props']['modal']->prefill)->toBe(['name' => 'Grace']);
});

it('omits an empty literal, since prefilling with no values is declaring no prefill', function () {
    $node = Action::make('Edit')
        ->action('/x')
        ->prefill([])
        ->modalHeading('Edit user')
        ->schema([TextInput::make('name')])
        ->toNode();

    expect((array) $node['props']['modal'])->not->toHaveKey('prefill');
});

it('lets a later prefill call replace an earlier one in either direction', function () {
    // The legality line (ADR-0065 D1). A literal and a url cannot BOTH be set,
    // because one setter holds one value, so there is no illegal pairing to
    // refuse: the last call wins the way every fluent setter's does. v5 behaves
    // identically for the same structural reason, fillForm() being a mountUsing()
    // call on one slot.
    $literalWins = Action::make('Edit')
        ->action('/users/{key}')
        ->prefill('/users/{key}/data')
        ->prefill(['name' => 'Ada'])
        ->schema([TextInput::make('name')])
        ->toNode();

    $urlWins = Action::make('Edit')
        ->action('/users/{key}')
        ->prefill(['name' => 'Ada'])
        ->prefill('/users/{key}/data')
        ->schema([TextInput::make('name')])
        ->toNode();

    expect($literalWins['props']['modal']->prefill)->toBe(['name' => 'Ada'])
        ->and($urlWins['props']['modal']->prefill)->toBe('/users/{key}/data');
});

it('rejects literal prefill on an action with no form modal, as the url modes are rejected', function () {
    Action::make('Edit')->action('/x')->prefill(['name' => 'Ada'])->toNode();
})->throws(InvalidArgumentException::class, 'apply only to a form modal');

it('does not scan a literal prefill for placeholders, which only a url can carry', function () {
    // The ADR-0012 D4 guard reads urls. A literal is data, and a value inside it
    // that happens to look like a token is a value, not a route to substitute.
    $node = Action::make('Edit')
        ->action('/users/{key}')
        ->prefill(['label' => 'Row {key}'])
        ->schema([TextInput::make('name')])
        ->toNode();

    expect($node['props']['modal']->prefill)->toBe(['label' => 'Row {key}']);
});

it('emits the keepOpen marker in the modal object', function () {
    $node = Action::make('New user')
        ->keepOpen()
        ->action('/users')
        ->schema([TextInput::make('name')])
        ->toNode();

    expect($node['props']['modal']->keepOpen)->toBeTrue();
});

it('omits keepOpen by default and when false', function () {
    $node = Action::make('New user')
        ->action('/users')
        ->keepOpen(false)
        ->modalHeading('New user')
        ->schema([TextInput::make('name')])
        ->toNode();

    expect((array) $node['props']['modal'])->not->toHaveKey('keepOpen');
});

it('carries prefill and keepOpen alongside chrome', function () {
    $node = Action::make('New user')
        ->action('/users')
        ->prefill()
        ->keepOpen()
        ->modalHeading('New user')
        ->schema([TextInput::make('name')])
        ->toNode();

    expect((array) $node['props']['modal'])->toBe([
        'heading' => 'New user',
        'prefill' => true,
        'keepOpen' => true,
    ]);
});

it('rejects prefill on an action with no form modal', function () {
    Action::make('Edit')->action('/x')->prefill()->toNode();
})->throws(InvalidArgumentException::class, 'apply only to a form modal');

it('rejects keepOpen on an action with no form modal', function () {
    Action::make('Edit')->action('/x')->keepOpen()->toNode();
})->throws(InvalidArgumentException::class, 'apply only to a form modal');

it('rejects prefill on a confirmation action', function () {
    Action::make('Reset')->action('/x')->requiresConfirmation()->prefill()->toNode();
})->throws(InvalidArgumentException::class, 'apply only to a form modal');
