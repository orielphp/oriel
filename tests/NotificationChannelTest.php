<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Oriel\Oriel\Notifications\Notification;

/**
 * The ADR-0035 N2 flash-channel pins. ADR-0007 defined the channel as
 * flash -> provider share -> renderer and never tested the middle link against a
 * partial reload; ADR-0021 D5 then reasoned about that link without testing it
 * and got it wrong. These tests hold the channel's real properties: the bag
 * survives a scoped visit, delivery is one-shot, and the channel needs a session
 * driver that persists across requests.
 *
 * Every read goes through an Inertia XHR rather than the HTML response, because
 * Testbench has no root Blade view to render; the props are identical either way.
 */
beforeEach(function () {
    Route::middleware('web')->get('/channel-probe', fn () => Inertia::render('Probe', ['envelope' => ['protocol' => 1]]));
    Route::middleware('web')->post('/channel-raise', function () {
        Notification::make()->title('Saved')->success()->send();

        return redirect('/channel-probe');
    });
});

/**
 * @param  list<string>  $only  The partial-reload scope; empty means a full visit.
 * @return array<string, mixed>
 */
function channelProps(array $only = []): array
{
    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => Inertia::getVersion()];

    if ($only !== []) {
        $headers['X-Inertia-Partial-Data'] = implode(',', $only);
        $headers['X-Inertia-Partial-Component'] = 'Probe';
    }

    /** @var array{props: array<string, mixed>} $body */
    $body = test()->get('/channel-probe', $headers)->json();

    return $body['props'];
}

it('shares the flashed notifications on a full visit', function () {
    $this->post('/channel-raise')->assertRedirect('/channel-probe');

    $props = channelProps();

    expect($props['oriel']['notifications'])->toHaveCount(1)
        ->and($props['oriel']['notifications'][0]['title'])->toBe('Saved');
});

it('keeps the bag on a partial reload scoped to the envelope', function () {
    // N2a, and the correction to ADR-0021 D5. Before Inertia::always() the bag
    // was filtered out of a scoped visit AND the flash aged out on that same
    // request, so a notification raised just before a sort was destroyed rather
    // than delayed. The assertion is deliberately on the SCOPED response: the
    // notification has to arrive here, not merely survive to somewhere later.
    $this->post('/channel-raise')->assertRedirect('/channel-probe');

    $props = channelProps(['envelope']);

    expect($props)->toHaveKey('oriel')
        ->and($props['oriel']['notifications'])->toHaveCount(1)
        ->and($props)->toHaveKey('envelope');
});

it('delivers a notification exactly once, on the response after send', function () {
    $this->post('/channel-raise');

    expect(channelProps()['oriel']['notifications'])->toHaveCount(1)
        ->and(channelProps()['oriel']['notifications'])->toHaveCount(0);
});

it('shares an empty bag on a request that raised nothing', function () {
    $props = channelProps();

    expect($props['oriel']['notifications'])->toBe([])
        ->and($props['oriel']['effects'])->toBe([]);
});

it('delivers across a session driver that persists across requests', function (string $driver) {
    // N2b. The channel's one driver-dependent requirement is a store that
    // survives between requests, and the suite's array driver only appears to
    // satisfy it because a single process serves every request here. The file
    // driver is what a real host runs, so it gets its own pass rather than a
    // sentence in the guide.
    config()->set('session.driver', $driver);

    $this->post('/channel-raise')->assertRedirect('/channel-probe');

    expect(channelProps()['oriel']['notifications'])->toHaveCount(1);
})->with(['array', 'file']);

it('shares the toast container name and the non-visit failure strings', function () {
    $oriel = channelProps()['oriel'];

    expect($oriel['toasts']['container'])->toBe('Notifications')
        ->and($oriel['errors'])->toHaveKeys(['expired', 'throttled'])
        ->and($oriel['errors']['expired'])->toContain('expired');
});
