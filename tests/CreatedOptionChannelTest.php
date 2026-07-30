<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Results\CreatedOption;

/**
 * ADR-0046: the created-option channel, the third member of the scoped result
 * prop family. There is no fixture for it, because it is not a schema node (no
 * type, no props, never inside an Envelope), so the wire contract is pinned by
 * explicit payload tests exactly as ADR-0035 N6 pinned the notification's.
 */
it('flashes the pair against the token the client sent', function () {
    request()->merge([CreatedOption::TOKEN_KEY => 'tok-abcdef12']);

    CreatedOption::make(12, 'Platform')->send();

    $flashed = CreatedOption::flashed();

    expect($flashed)->toHaveCount(1)
        ->and($flashed[0])->toBe(['token' => 'tok-abcdef12', 'value' => 12, 'label' => 'Platform']);
});

it('keeps the value type the option list uses, rather than stringifying a key', function () {
    request()->merge([CreatedOption::TOKEN_KEY => 'tok-abcdef12']);

    CreatedOption::make(12, 'Platform')->send();
    CreatedOption::make('platform', 'Platform')->send();

    $flashed = CreatedOption::flashed();

    expect($flashed[0]['value'])->toBeInt()
        ->and($flashed[1]['value'])->toBeString();
});

it('carries exactly three keys, so a descriptor cannot ride unnoticed', function () {
    request()->merge([CreatedOption::TOKEN_KEY => 'tok-abcdef12']);

    expect(array_keys(CreatedOption::make(1, 'One')->toArray()))->toBe(['token', 'value', 'label']);
});

it('appends in send order, so two creations in one request both arrive', function () {
    request()->merge([CreatedOption::TOKEN_KEY => 'tok-abcdef12']);
    CreatedOption::make(1, 'One')->send();

    request()->merge([CreatedOption::TOKEN_KEY => 'tok-99887766']);
    CreatedOption::make(2, 'Two')->send();

    expect(CreatedOption::flashed())->toHaveCount(2)
        ->and(CreatedOption::flashed()[0]['token'])->toBe('tok-abcdef12')
        ->and(CreatedOption::flashed()[1]['token'])->toBe('tok-99887766');
});

it('refuses a request that carries no token, because the pair would have nowhere to go', function () {
    expect(fn (): CreatedOption => CreatedOption::make(1, 'One'))
        ->toThrow(InvalidArgumentException::class, '_oriel_option_token');
});

it('refuses a token that is not a plain correlation token', function (string $token) {
    request()->merge([CreatedOption::TOKEN_KEY => $token]);

    expect(fn (): CreatedOption => CreatedOption::make(1, 'One'))
        ->toThrow(InvalidArgumentException::class, 'correlation token');
})->with([
    'too short' => ['short'],
    'punctuated' => ['tok abcdef12'],
    'path-shaped' => ['../../etc/passwd'],
    'empty' => [''],
]);

it('is empty when nothing was created, so the share carries no key weight', function () {
    expect(CreatedOption::flashed())->toBe([]);
});

it('rides the shared oriel bag beside the notifications and the effects', function () {
    request()->merge([CreatedOption::TOKEN_KEY => 'tok-abcdef12']);
    CreatedOption::make(12, 'Platform')->send();
    Notification::make()->title('Team created')->success()->send();

    Route::get('/created-option-share', fn () => Inertia::render('Probe'));

    $response = $this->get('/created-option-share', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1']);

    $bag = $response->json('props.oriel');

    expect($bag['createdOptions'])->toBe([['token' => 'tok-abcdef12', 'value' => 12, 'label' => 'Platform']])
        ->and($bag['notifications'])->toHaveCount(1);
});

it('keeps the pair on a partial reload scoped away from the bag', function () {
    request()->merge([CreatedOption::TOKEN_KEY => 'tok-abcdef12']);
    CreatedOption::make(12, 'Platform')->send();

    Route::get('/created-option-partial', fn () => Inertia::render('Probe', ['envelope' => ['x' => 1]]));

    $response = $this->get('/created-option-partial', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Component' => 'Probe',
        'X-Inertia-Partial-Data' => 'envelope',
    ]);

    expect($response->json('props.oriel.createdOptions'))
        ->toBe([['token' => 'tok-abcdef12', 'value' => 12, 'label' => 'Platform']]);
});
