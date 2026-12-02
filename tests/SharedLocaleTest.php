<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
 * The application's locale rides the shared oriel bag once per page, so the client's relative time
 * speaks the language the server drew its first paint in (R4-08).
 */

/** @return array<string, mixed> */
function sharedLocaleBag(string $uri): array
{
    return test()->get($uri, ['X-Inertia' => 'true', 'X-Inertia-Version' => Inertia::getVersion()])->json('props.oriel');
}

it('shares the application locale as a BCP 47 tag, and follows a runtime change', function (): void {
    Route::middleware('web')->get('/sl-probe', fn () => Inertia::render('Probe', []));

    expect(sharedLocaleBag('/sl-probe')['locale'])->toBe('en');

    app()->setLocale('pt_BR');

    expect(sharedLocaleBag('/sl-probe')['locale'])->toBe('pt-BR');
});
