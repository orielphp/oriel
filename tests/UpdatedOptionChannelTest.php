<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Oriel\Oriel\Results\CreatedOption;
use Oriel\Oriel\Results\UpdatedOption;

/**
 * ADR-0053 D2: the edited-option half of the field-scoped channel. Like its
 * created sibling it is not a schema node, so the wire contract is pinned by
 * explicit payload tests (the ADR-0035 N6 precedent) rather than by a fixture.
 *
 * The pins that matter here are the ones about the two message types being
 * SEPARATE: same token routing, same shape, different key, and neither visible
 * under the other's key. A single key with a mode was the alternative D2 weighed,
 * and these are the assertions that would have had to change.
 */
it('flashes the pair against the token the client sent', function () {
    request()->merge([UpdatedOption::TOKEN_KEY => 'tok-abcdef12']);

    UpdatedOption::make(12, 'Platform renamed')->send();

    expect(UpdatedOption::flashed())->toBe([['token' => 'tok-abcdef12', 'value' => 12, 'label' => 'Platform renamed']]);
});

it('shares the token key with the created half, because one select minted it', function () {
    // Whether the select opened a create modal or an edit modal is the select's
    // business, not the route's, so there is one plumbing field rather than two.
    expect(UpdatedOption::TOKEN_KEY)->toBe(CreatedOption::TOKEN_KEY);
});

it('keeps the value type the option list uses, so an integer key still matches', function () {
    request()->merge([UpdatedOption::TOKEN_KEY => 'tok-abcdef12']);

    UpdatedOption::make(12, 'Platform')->send();

    expect(UpdatedOption::flashed()[0]['value'])->toBeInt();
});

it('appends, so two edits in one request both arrive in send order', function () {
    request()->merge([UpdatedOption::TOKEN_KEY => 'tok-abcdef12']);
    UpdatedOption::make(1, 'One')->send();

    request()->merge([UpdatedOption::TOKEN_KEY => 'tok-99887766']);
    UpdatedOption::make(2, 'Two')->send();

    expect(UpdatedOption::flashed())->toHaveCount(2)
        ->and(UpdatedOption::flashed()[0]['token'])->toBe('tok-abcdef12')
        ->and(UpdatedOption::flashed()[1]['token'])->toBe('tok-99887766');
});

it('refuses a request carrying no correlation token, rather than flashing a pair nothing can consume', function () {
    expect(fn (): UpdatedOption => UpdatedOption::make(1, 'One'))
        ->toThrow(InvalidArgumentException::class, '_oriel_option_token');
});

it('refuses a token that is not a plain correlation token', function (string $token) {
    request()->merge([UpdatedOption::TOKEN_KEY => $token]);

    expect(fn (): UpdatedOption => UpdatedOption::make(1, 'One'))
        ->toThrow(InvalidArgumentException::class, 'not a plain correlation token');
})->with([
    'too short' => ['tok'],
    'script-shaped' => ['<script>alert(1)</script>'],
    'path-shaped' => ['../../etc/passwd'],
    'empty' => [''],
]);

it('is empty when nothing was edited, so the share carries no key weight', function () {
    expect(UpdatedOption::flashed())->toBe([]);
});

it('rides its OWN key in the shared bag, never the created one', function () {
    // The whole of D2's two-keys-not-a-mode decision, asserted in both
    // directions: an edited pair appears under updatedOptions and NOT under
    // createdOptions, so a field consuming the create key cannot mistake an edit
    // for an append.
    request()->merge([UpdatedOption::TOKEN_KEY => 'tok-abcdef12']);
    UpdatedOption::make(12, 'Renamed')->send();

    Route::get('/updated-option-share', fn () => Inertia::render('Probe'));

    $bag = $this->get('/updated-option-share', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->json('props.oriel');

    expect($bag['updatedOptions'])->toBe([['token' => 'tok-abcdef12', 'value' => 12, 'label' => 'Renamed']])
        ->and($bag['createdOptions'])->toBe([]);
});

it('carries a created pair and an edited pair in one response without either shadowing the other', function () {
    request()->merge([UpdatedOption::TOKEN_KEY => 'tok-abcdef12']);
    CreatedOption::make(7, 'Reliability')->send();
    UpdatedOption::make(12, 'Renamed')->send();

    Route::get('/both-option-share', fn () => Inertia::render('Probe'));

    $bag = $this->get('/both-option-share', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->json('props.oriel');

    expect($bag['createdOptions'])->toBe([['token' => 'tok-abcdef12', 'value' => 7, 'label' => 'Reliability']])
        ->and($bag['updatedOptions'])->toBe([['token' => 'tok-abcdef12', 'value' => 12, 'label' => 'Renamed']]);
});

it('keeps the pair on a partial reload scoped away from the bag', function () {
    // Inherited rather than built, exactly as the created half inherits it: the
    // bag is Inertia::always(), so a region partial cannot eat the pair.
    request()->merge([UpdatedOption::TOKEN_KEY => 'tok-abcdef12']);
    UpdatedOption::make(12, 'Renamed')->send();

    Route::get('/updated-option-partial', fn () => Inertia::render('Probe', ['envelope' => ['x' => 1]]));

    $response = $this->get('/updated-option-partial', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Component' => 'Probe',
        'X-Inertia-Partial-Data' => 'envelope',
    ]);

    expect($response->json('props.oriel.updatedOptions'))
        ->toBe([['token' => 'tok-abcdef12', 'value' => 12, 'label' => 'Renamed']]);
});
