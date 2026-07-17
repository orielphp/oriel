<?php

declare(strict_types=1);

use Oriel\Oriel\Effects\Effect;
use Oriel\Oriel\Schema\Components\Action;

it('flashes an open-modal effect carrying the action node', function () {
    Effect::openModal(Action::make('Edit')->action('/users/5'))->send();

    $flashed = Effect::flashed();

    expect($flashed)->toHaveCount(1)
        ->and($flashed[0])->toMatchArray(['type' => 'open-modal'])
        ->and($flashed[0]['id'])->toBeString()->not->toBeEmpty()
        ->and($flashed[0]['node'])->toMatchArray(['type' => 'action'])
        ->and($flashed[0]['node']['props']['action'])->toBe('/users/5');
});

it('builds a bare close-modal effect and a targeted one', function () {
    $top = Effect::closeModal()->toArray();
    $targeted = Effect::closeModal('m1')->toArray();

    expect($top)->toHaveKeys(['id', 'type'])
        ->and($top['type'])->toBe('close-modal')
        ->and($top)->not->toHaveKey('target')
        ->and($targeted['target'])->toBe('m1');
});

it('builds a close-all-modals effect with only id and type', function () {
    $payload = Effect::closeAllModals()->toArray();

    expect(array_keys($payload))->toBe(['id', 'type'])
        ->and($payload['type'])->toBe('close-all-modals');
});

it('stacks multiple effects in send order', function () {
    Effect::closeModal()->send();
    Effect::openModal(Action::make('Next')->action('/next'))->send();

    $flashed = Effect::flashed();

    expect(array_column($flashed, 'type'))->toBe(['close-modal', 'open-modal']);
});

it('keeps a caller-supplied id and assigns a stable one otherwise', function () {
    expect(Effect::closeAllModals()->id('done')->toArray()['id'])->toBe('done');

    $effect = Effect::closeModal();

    expect($effect->toArray()['id'])->toBe($effect->toArray()['id']);
});
