<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Oriel\Oriel\Actions\ActionLifecycle;
use Oriel\Oriel\Effects\Effect;
use Oriel\Oriel\Results\CreatedOption;
use Oriel\Oriel\Results\UpdatedOption;
use Oriel\Oriel\Support\Exceptions\Halt;

/*
 * Each side channel rides one answer. Sent while an answer is built it is drawn there, and the
 * request after it must not draw it again. Sent before a redirect it arrives on the visit that
 * follows, once. Two requests in a row through the web group, read from the answers (rule 11).
 */
beforeEach(function (): void {
    Route::middleware('web')->group(function (): void {
        Route::get('/fc-build', function () {
            Effect::closeModal('m1')->id('once')->send();
            CreatedOption::make(7, 'Seven')->send();
            UpdatedOption::make(8, 'Eight')->send();

            return Inertia::render('Probe');
        });
        Route::get('/fc-redirect', function () {
            Effect::closeModal('m1')->id('once')->send();
            CreatedOption::make(7, 'Seven')->send();
            UpdatedOption::make(8, 'Eight')->send();

            return redirect('/fc-plain');
        });
        Route::get('/fc-halt', function () {
            ActionLifecycle::run(null, DB::connection(), static fn () => throw new Halt);

            return Inertia::render('Probe');
        });
        Route::get('/fc-plain', fn () => Inertia::render('Probe'));
    });
});

/** @return array<string, mixed> */
function fcBag(string $url): array
{
    return test()->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.oriel');
}

dataset('channels', [
    'effects' => ['effects', [['id' => 'once', 'type' => 'close-modal', 'target' => 'm1']]],
    'createdOptions' => ['createdOptions', [['token' => 'tok-abcdef12', 'value' => 7, 'label' => 'Seven']]],
    'updatedOptions' => ['updatedOptions', [['token' => 'tok-abcdef12', 'value' => 8, 'label' => 'Eight']]],
]);

it('draws a channel sent while an answer is built on that answer only', function (string $channel, array $sent): void {
    $url = '/fc-build?_oriel_option_token=tok-abcdef12';

    expect(fcBag($url)[$channel])->toBe($sent)
        ->and(fcBag('/fc-plain')[$channel])->toBe([]);
})->with('channels');

it('draws a channel sent before a redirect on the visit that follows, once', function (string $channel, array $sent): void {
    $this->get('/fc-redirect?_oriel_option_token=tok-abcdef12')->assertRedirect('/fc-plain');

    expect(fcBag('/fc-plain')[$channel])->toBe($sent)
        ->and(fcBag('/fc-plain')[$channel])->toBe([]);
})->with('channels');

it('draws the halt of an answer on that answer only', function (): void {
    expect(fcBag('/fc-halt')['halted'] ?? false)->toBeTrue()
        ->and(fcBag('/fc-plain')['halted'] ?? false)->toBeFalse();
});
