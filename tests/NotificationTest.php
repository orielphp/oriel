<?php

declare(strict_types=1);

use Oriel\Oriel\Notifications\Notification;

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
