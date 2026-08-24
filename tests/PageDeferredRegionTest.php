<?php

declare(strict_types=1);

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Enums\DeferTrigger;
use Oriel\Oriel\Schema\Support\DeferredRegion;

// ADR-0070: a region that does not resolve on the page's first paint.
//
// The load-bearing assertion in this file is the one the feature IS: a deferred
// region's closure DOES NOT RUN on the first response. Everything else here
// describes the contract around that fact. It is asserted by counting closure
// invocations rather than by inspecting the payload, because a payload can be
// missing a key for several reasons and only one of them is the feature working.

/**
 * A page with one eager region and two deferred ones, each counting its own
 * resolutions so "did this closure run" is observable per region.
 */
function deferredRegionPage(object $counters): Page
{
    return new class($counters) extends Page
    {
        public function __construct(private object $counters) {}

        protected function content(): array
        {
            $this->counters->content++;

            return [
                Text::make('The parent content'),
                Section::make('Live')->schema([
                    Region::make('live')->skeleton(height: '12rem', lines: 3),
                ]),
                Section::make('Below the fold')->schema([
                    Region::make('cards')->skeleton(lines: 2),
                ]),
                Section::make('Eager')->schema([Region::make('notes')]),
            ];
        }

        protected function regions(): array
        {
            return [
                'live' => DeferredRegion::make(function (): array {
                    $this->counters->live++;

                    return [Text::make('Live content')];
                }),
                'cards' => DeferredRegion::make(function (): array {
                    $this->counters->cards++;

                    return [Text::make('Card content')];
                })->whenVisible(),
                'notes' => function (): array {
                    $this->counters->notes++;

                    return [Text::make('Eager content')];
                },
            ];
        }
    };
}

function deferredCounters(): object
{
    return new class
    {
        public int $content = 0;

        public int $live = 0;

        public int $cards = 0;

        public int $notes = 0;
    };
}

// ---------------------------------------------------------------------------
// THE FEATURE: a deferred region costs the first paint nothing
// ---------------------------------------------------------------------------

it('does not run a deferred region\'s closure on the first paint, and still runs an eager one', function (): void {
    $counters = deferredCounters();

    $body = invokePage(deferredRegionPage($counters), inertiaRequest());

    // The feature, stated as the work that did not happen. Neither deferred
    // region's factory was invoked, so none of its queries ran.
    expect($counters->live)->toBe(0)
        ->and($counters->cards)->toBe(0);

    // The positive control the suppression needs: the EAGER region on the same
    // page resolved normally, so "zero" above is deferral rather than a page
    // that failed to resolve any region at all.
    expect($counters->notes)->toBe(1)
        ->and($body['props']['regions']['notes'][0]['props']['content'])->toBe('Eager content');

    // And the keys are absent rather than null: Inertia excludes the prop before
    // resolution, which is what makes the closure never run.
    expect($body['props']['regions'])->not->toHaveKey('live')
        ->and($body['props']['regions'])->not->toHaveKey('cards');
});

it('advertises a LOAD-triggered region in deferredProps, and never a visible-triggered one', function (): void {
    $body = invokePage(deferredRegionPage(deferredCounters()), inertiaRequest());

    // The load-triggered region rides Inertia::defer(), which publishes the
    // dotted path so Inertia's own client fetches it. The path is exactly what
    // the poll and the refresh effect already send.
    expect($body['deferredProps'])->toBe(['live' => ['regions.live']]);

    // The visible-triggered one rides Inertia::optional(), which advertises
    // NOTHING. That is the point: Inertia must not fetch it, because the
    // renderer's observer decides when. Asserted as an absence beside the
    // presence above, which is the same render, so the suppression cannot pass
    // on a payload that simply carries no metadata at all.
    expect($body['deferredProps'])->not->toHaveKey('cards');
});

it('groups each deferred region under its OWN NAME so N regions are N requests', function (): void {
    // The D1 mapping made observable. One card is one region, and Inertia fires
    // one request per GROUP, so a shared group would serialise the cards behind
    // each other. Inertia's own default group is the literal "default", which is
    // exactly the shape this overrides.
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [Region::make('card-one'), Region::make('card-two')];
        }

        protected function regions(): array
        {
            return [
                'card-one' => DeferredRegion::make(fn (): array => [Text::make('One')]),
                'card-two' => DeferredRegion::make(fn (): array => [Text::make('Two')]),
            ];
        }
    };

    expect(invokePage($page, inertiaRequest())['deferredProps'])->toBe([
        'card-one' => ['regions.card-one'],
        'card-two' => ['regions.card-two'],
    ]);
});

it('co-groups regions into one request when the author asks', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [Region::make('card-one'), Region::make('card-two')];
        }

        protected function regions(): array
        {
            return [
                'card-one' => DeferredRegion::make(fn (): array => [Text::make('One')])->group('cards'),
                'card-two' => DeferredRegion::make(fn (): array => [Text::make('Two')])->group('cards'),
            ];
        }
    };

    expect(invokePage($page, inertiaRequest())['deferredProps'])->toBe([
        'cards' => ['regions.card-one', 'regions.card-two'],
    ]);
});

// ---------------------------------------------------------------------------
// The second request: a deferred region resolves exactly like any other
// ---------------------------------------------------------------------------

it('resolves a deferred region on the partial that requests it, and nothing else', function (): void {
    $counters = deferredCounters();

    $body = invokePage(deferredRegionPage($counters), regionPartialRequest(['regions.live']));

    expect($body['props']['regions'])->toHaveKey('live')
        ->and($body['props']['regions']['live'][0]['props']['content'])->toBe('Live content')
        ->and($counters->live)->toBe(1);

    // Deferral changes WHEN a region resolves, never what a partial costs: the
    // page was not rebuilt and no sibling ran, exactly as ADR-0039 pins for an
    // eager region.
    expect($counters->content)->toBe(0)
        ->and($counters->cards)->toBe(0)
        ->and($counters->notes)->toBe(0);
});

it('resolves a VISIBLE-triggered region on the partial its observer sends', function (): void {
    // Inertia::optional() stays out of the first response and resolves when a
    // partial names it, which is the whole contract the renderer's observer
    // depends on.
    $counters = deferredCounters();

    $body = invokePage(deferredRegionPage($counters), regionPartialRequest(['regions.cards']));

    expect($body['props']['regions']['cards'][0]['props']['content'])->toBe('Card content')
        ->and($counters->cards)->toBe(1)
        ->and($counters->content)->toBe(0);
});

it('re-resolves a deferred region on every later partial, so a poll keeps working after it arrives', function (): void {
    // The ADR-0059 poll sends `only: ['regions.<name>']` on a timer. Inertia's
    // first-load exclusion is gated on `! $isPartial`, so a deferred prop is an
    // ordinary resolvable one on every partial: the D4b lifecycle (defer
    // resolves, then the poll begins) rests on this and nothing else.
    $counters = deferredCounters();
    $page = deferredRegionPage($counters);

    invokePage($page, regionPartialRequest(['regions.live']));
    invokePage($page, regionPartialRequest(['regions.live']));

    expect($counters->live)->toBe(2);
});

// ---------------------------------------------------------------------------
// The wire contract: the derived marker and the authored skeleton
// ---------------------------------------------------------------------------

it('stamps the placeholder with the trigger the page declared', function (): void {
    $body = invokePage(deferredRegionPage(deferredCounters()), inertiaRequest());

    $regions = collect(data_get($body, 'props.envelope.schema.children'))
        ->flatMap(fn (array $node): array => $node['children'] ?? [])
        ->where('type', 'region')
        ->keyBy(fn (array $node): string => $node['props']['name'])
        ->all();

    expect($regions['live']['props'][Region::DEFERRED_PROP])->toBe(DeferTrigger::Load->value)
        ->and($regions['cards']['props'][Region::DEFERRED_PROP])->toBe(DeferTrigger::Visible->value)
        // Canonical minimisation: an eager region is byte-identical to what it
        // was before this record.
        ->and($regions['notes']['props'])->toBe(['name' => 'notes']);
});

it('carries only the skeleton members the author declared', function (): void {
    expect(Region::make('a')->skeleton(height: '12rem', lines: 3)->toNode()['props']['skeleton'])
        ->toBe(['height' => '12rem', 'lines' => 3]);

    expect(Region::make('b')->skeleton(lines: 2)->toNode()['props']['skeleton'])
        ->toBe(['lines' => 2]);

    // Neither member given is the same as no skeleton at all, so the key is
    // omitted rather than serialized empty.
    expect(Region::make('c')->skeleton()->toNode()['props'])->toBe(['name' => 'c']);
});

// ---------------------------------------------------------------------------
// The guards
// ---------------------------------------------------------------------------

it('refuses a skeleton on a region the page does not defer', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [Region::make('notes')->skeleton(height: '8rem')];
        }

        protected function regions(): array
        {
            return ['notes' => fn (): array => [Text::make('Eager')]];
        }
    };

    expect(fn () => invokePage($page, inertiaRequest()))
        ->toThrow(LogicException::class, 'declares skeleton() but the page does not defer it');
});

it('still allows a skeleton on a region the page DOES defer', function (): void {
    // The positive control for the refusal above: the same call on the same node
    // type serializes cleanly once the declaration matches.
    $body = invokePage(deferredRegionPage(deferredCounters()), inertiaRequest());

    $live = collect(data_get($body, 'props.envelope.schema.children'))
        ->flatMap(fn (array $node): array => $node['children'] ?? [])
        ->firstWhere('props.name', 'live');

    expect($live['props']['skeleton'])->toBe(['height' => '12rem', 'lines' => 3]);
});

it('refuses a skeleton height that is blank rather than absent', function (): void {
    expect(fn () => Region::make('a')->skeleton(height: '  '))
        ->toThrow(InvalidArgumentException::class, 'CSS length');
});

it('refuses a skeleton drawing fewer than one line', function (): void {
    expect(fn () => Region::make('a')->skeleton(lines: 0))
        ->toThrow(InvalidArgumentException::class, 'at least one line');
});

it('refuses a group on a visible-triggered region, whichever order the two arrive in', function (): void {
    // Both directions, because the ADR-0017 amendment rule is that a guard on
    // whichever call happens to run second accepts one spelling and refuses its
    // mirror.
    expect(fn () => DeferredRegion::make(fn (): array => [])->whenVisible()->group('cards'))
        ->toThrow(InvalidArgumentException::class, 'load-triggered');

    expect(fn () => DeferredRegion::make(fn (): array => [])->group('cards')->whenVisible())
        ->toThrow(InvalidArgumentException::class, 'load-triggered');
});

it('refuses an empty group name', function (): void {
    expect(fn () => DeferredRegion::make(fn (): array => [])->group(''))
        ->toThrow(InvalidArgumentException::class, 'must not be empty');
});

it('refuses a group name that is not kebab-case, because it becomes a wire key', function (): void {
    expect(fn () => invokePage(new class extends Page
    {
        protected function content(): array
        {
            return [Region::make('live')];
        }

        protected function regions(): array
        {
            return ['live' => DeferredRegion::make(fn (): array => [Text::make('x')])->group('Not Kebab')];
        }
    }, inertiaRequest()))->toThrow(InvalidArgumentException::class, 'kebab-case');
});

// ---------------------------------------------------------------------------
// Additivity
// ---------------------------------------------------------------------------

it('leaves a page whose regions are all eager byte-identical to before this record', function (): void {
    $eager = new class extends Page
    {
        protected function content(): array
        {
            return [Section::make('Tasks')->schema([Region::make('tasks')])];
        }

        protected function regions(): array
        {
            return ['tasks' => fn (): array => [Text::make('Tasks')]];
        }
    };

    $body = invokePage($eager, inertiaRequest());

    expect($body)->not->toHaveKey('deferredProps')
        ->and(data_get($body, 'props.envelope.schema.children.0.children.0'))
        ->toBe(['type' => 'region', 'props' => ['name' => 'tasks']]);
});

it('shares the region chrome on every response, including a partial', function (): void {
    // Shared rather than node-owned, per the departure recorded in the provider.
    // The partial half is the one that matters: a region's FAILURE state is
    // reached on a partial, so chrome that a scoped visit filtered out would
    // leave the error with nothing to say. `Inertia::always()` is what stops
    // that, and this asserts it on the visit shape that would break it.
    $full = invokePage(deferredRegionPage(deferredCounters()), inertiaRequest());
    $partial = invokePage(deferredRegionPage(deferredCounters()), regionPartialRequest(['regions.live']));

    expect($full['props']['oriel']['regions'])->toBe([
        'loading' => 'Loading…',
        'failed' => 'This section could not be loaded.',
        'retry' => 'Try again',
    ])->and($partial['props']['oriel']['regions'])->toBe($full['props']['oriel']['regions']);
});
