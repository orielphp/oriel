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

// ADR-0065 D2: the window event.

it('builds an event effect carrying its name and payload', function () {
    $payload = Effect::event('shop:cart-updated', ['count' => 3])->toArray();

    expect($payload['type'])->toBe('event')
        ->and($payload['name'])->toBe('shop:cart-updated')
        ->and($payload['payload'])->toBe(['count' => 3]);
});

it('omits the payload key entirely when an event carries no data', function () {
    // Canonical minimisation (ADR-0002): a name-only event is the common case and
    // it does not carry an empty object to say so.
    $payload = Effect::event('printed')->toArray();

    expect(array_keys($payload))->toBe(['id', 'type', 'name'])
        ->and($payload['name'])->toBe('printed');
});

it('refuses an event name that could shadow a native DOM event or is not a name at all', function (string $name) {
    expect(fn (): Effect => Effect::event($name))
        ->toThrow(InvalidArgumentException::class, 'dispatched on window');
})->with([
    'empty' => [''],
    'leading digit' => ['4chan'],
    'whitespace' => ['cart updated'],
    'a quote' => ["cart'updated"],
    'a dot, which reads as a path elsewhere on the wire' => ['cart.updated'],
]);

it('accepts the namespaced and hyphenated spellings a real listener uses', function (string $name) {
    expect(Effect::event($name)->toArray()['name'])->toBe($name);
})->with([
    'bare' => ['printed'],
    'hyphenated' => ['cart-updated'],
    'namespaced' => ['shop:cart-updated'],
    'underscored' => ['cart_updated'],
    'with digits' => ['step2-done'],
]);

// ADR-0065 D3: closing a notification by id.

it('builds a close-notification effect targeting one id', function () {
    $payload = Effect::closeNotification('greeting')->toArray();

    expect(array_keys($payload))->toBe(['id', 'type', 'target'])
        ->and($payload['type'])->toBe('close-notification')
        ->and($payload['target'])->toBe('greeting');
});

it('keeps the effect id distinct from the notification it targets', function () {
    // The two ids mean different things: one dedupes the EFFECT, one names the
    // toast. Conflating them would make a second close of the same notification
    // in a later request a no-op, because the effect would look already seen.
    $first = Effect::closeNotification('greeting')->toArray();
    $second = Effect::closeNotification('greeting')->toArray();

    expect($first['target'])->toBe($second['target'])
        ->and($first['id'])->not->toBe($second['id']);
});
