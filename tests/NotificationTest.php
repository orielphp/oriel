<?php

declare(strict_types=1);

use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

it('flashes a notification payload to the session', function () {
    Notification::make()->title('Saved')->body('All good')->success()->send();

    $flashed = Notification::flashed();

    expect($flashed)->toHaveCount(1)
        ->and($flashed[0])->toMatchArray([
            'title' => 'Saved',
            'body' => 'All good',
            'status' => 'success',
        ])
        ->and($flashed[0]['id'])->toBeString()->not->toBeEmpty()
        ->and($flashed[0])->not->toHaveKey('duration');
});

it('stacks multiple notifications in send order', function () {
    Notification::make()->title('First')->warning()->send();
    Notification::make()->title('Second')->success()->send();

    $flashed = Notification::flashed();

    expect($flashed)->toHaveCount(2)
        ->and(array_column($flashed, 'title'))->toBe(['First', 'Second'])
        ->and($flashed[0]['status'])->toBe('warning')
        ->and($flashed[1]['status'])->toBe('success');
});

it('omits unset optional props and keeps the Filament danger status', function () {
    $payload = Notification::make()->title('Careful')->danger()->toArray();

    expect($payload)->toHaveKeys(['id', 'title', 'status'])
        ->and($payload)->not->toHaveKey('body')
        ->and($payload)->not->toHaveKey('duration')
        ->and($payload['status'])->toBe('danger');
});

it('keeps a caller-supplied id and duration', function () {
    $payload = Notification::make()->id('welcome')->title('Hi')->duration(8000)->toArray();

    expect($payload['id'])->toBe('welcome')
        ->and($payload['duration'])->toBe(8000);
});

it('assigns a stable id across repeated serialization', function () {
    $notification = Notification::make()->title('Stable');

    expect($notification->toArray()['id'])->toBe($notification->toArray()['id']);
});

// ---- ADR-0035: the field breadth ----

it('rides the persistent sentinel in the duration field', function () {
    // N1a: the verified v5 encoding. persistent() IS duration('persistent'), so
    // one field answers how long a toast lives and the two setters cannot
    // disagree.
    $payload = Notification::make()->title('Read me')->persistent()->toArray();

    expect($payload['duration'])->toBe(Notification::PERSISTENT)
        ->and(Notification::PERSISTENT)->toBe('persistent');
});

it('drops back to the client default when persistence is switched off', function () {
    $payload = Notification::make()->title('Brief')->persistent()->persistent(false)->toArray();

    expect($payload)->not->toHaveKey('duration');
});

it('converts seconds to milliseconds like Filament does', function () {
    expect(Notification::make()->title('Saved')->seconds(2.5)->toArray()['duration'])->toBe(2500);
});

it('emits an icon and its colour only when set', function () {
    $plain = Notification::make()->title('Saved')->success()->toArray();
    $decorated = Notification::make()->title('Saved')->icon('circle-check')->iconColor('success')->toArray();

    expect($plain)->not->toHaveKey('icon')
        ->and($plain)->not->toHaveKey('iconColor')
        ->and($decorated['icon'])->toBe('circle-check')
        ->and($decorated['iconColor'])->toBe('success');
});

it('takes a predictable id as the make() argument, as v5 does', function () {
    expect(Notification::make('greeting')->title('Hi')->toArray()['id'])->toBe('greeting');
});

// ---- ADR-0035: actions on a notification ----

it('embeds a real action node and defaults it to the link treatment', function () {
    // N3a/N3c: the node is the same one a row action serializes, so confirmation
    // and colour arrive for free; the toast supplies the variant default, which
    // is where v5 stamps its own defaultView(LINK_VIEW).
    $payload = Notification::make()
        ->title('Post saved')
        ->actions([
            Action::make('View')->url('/posts/1'),
            Action::make('Undo')->action('/posts/1/undo')->color('gray')->button(),
        ])
        ->toArray();

    expect($payload['actions'])->toHaveCount(2)
        ->and($payload['actions'][0]['type'])->toBe('action')
        ->and($payload['actions'][0]['props'])->toMatchArray(['label' => 'View', 'url' => '/posts/1', 'variant' => 'link'])
        ->and($payload['actions'][1]['props'])->toMatchArray(['label' => 'Undo', 'action' => '/posts/1/undo', 'color' => 'gray', 'variant' => 'button']);
});

it('carries a confirming action with its hoisted modal chrome intact', function () {
    $payload = Notification::make()
        ->title('Archived')
        ->actions([
            Action::make('Undo')
                ->action('/posts/1/restore')
                ->requiresConfirmation()
                ->modalHeading('Restore this post?'),
        ])
        ->toArray();

    $props = $payload['actions'][0]['props'];

    expect($props['confirm'])->toBeTrue()
        ->and($props['modal']->heading)->toBe('Restore this post?')
        ->and($props['modal']->submitLabel)->toBe('Confirm');
});

it('omits the actions key when none are declared', function () {
    expect(Notification::make()->title('Quiet')->toArray())->not->toHaveKey('actions');
});

it('refuses more actions than a toast can render', function () {
    Notification::make()->title('Too much')->actions([
        Action::make('One')->url('/one'),
        Action::make('Two')->url('/two'),
        Action::make('Three')->url('/three'),
    ]);
})->throws(InvalidArgumentException::class, 'at most 2 actions');

it('refuses an action that would open a modal form', function () {
    Notification::make()->title('No forms here')->actions([
        Action::make('Edit')
            ->action('/posts/1')
            ->schema([TextInput::make('title')]),
    ]);
})->throws(InvalidArgumentException::class, 'cannot open a modal form');

it('leaves the variant off an action outside a notification', function () {
    // The wire key exists only where an author was explicit or a toast supplied
    // its default, so every action that has ever shipped is byte-identical.
    $plain = Action::make('Save')->action('/save')->toNode();
    $explicit = Action::make('Save')->action('/save')->button()->toNode();

    expect($plain['props'])->not->toHaveKey('variant')
        ->and($explicit['props']['variant'])->toBe('button');
});
