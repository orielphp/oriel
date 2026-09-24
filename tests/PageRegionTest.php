<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Effects\Effect;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Envelope;

/** The query-backed model behind the namespaced-state assertion below. */
class RegionTask extends Model
{
    protected $table = 'region_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

// ADR-0039: regions and their partial reloads. The load-bearing assertions here
// are the two that cost money if they are wrong: that a page declaring no region
// serializes exactly as it did before this record (the additivity proof), and
// that a region-scoped partial resolves ONLY the requested region (the saving).

/**
 * A records()-backed table carrying its own query string identity, which is what
 * a region requires of the table inside it (R2).
 */
function regionTable(string $identifier, string $id = 'tasks-table'): Table
{
    return Table::make($id)
        ->queryStringIdentifier($identifier)
        ->columns([TextColumn::make('title')])
        ->records([['title' => 'Write the ADR']]);
}

/** A page whose region content is counted, so "did the closure run" is observable. */
function countingRegionPage(object $counters): Page
{
    return new class($counters) extends Page
    {
        public function __construct(private object $counters) {}

        protected function content(): array
        {
            $this->counters->content++;

            return [
                Text::make('The parent content'),
                Section::make('Tasks')->schema([Region::make('tasks')]),
                Section::make('Comments')->schema([Region::make('comments')]),
            ];
        }

        protected function regions(): array
        {
            return [
                'tasks' => function (): array {
                    $this->counters->tasks++;

                    return [regionTable('tasks')];
                },
                'comments' => function (): array {
                    $this->counters->comments++;

                    return [regionTable('comments', 'comments-table')];
                },
            ];
        }
    };
}

function regionCounters(): object
{
    return new class
    {
        public int $content = 0;

        public int $tasks = 0;

        public int $comments = 0;
    };
}

// ---------------------------------------------------------------------------
// The additivity proof: opt-in means a page without regions is untouched.
// ---------------------------------------------------------------------------

it('emits no regions prop at all when a page declares none', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [Text::make('hello')];
        }
    };

    $body = invokePage($page, inertiaRequest());

    expect($body['props'])->toHaveKeys(['envelope', 'title'])
        ->and($body['props'])->not->toHaveKey('regions');
});

it('serializes a region-less page identically whether or not the regions machinery exists', function (): void {
    // The positive control for the assertion above: `regions` being absent must
    // mean "no region declared", not "regions quietly broken". This page's
    // envelope is compared against the frozen fixture through the same
    // Page -> envelope() -> toArray() path a real visit takes.
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [Text::make('hello')];
        }
    };

    expect($page->envelope()->toArray())->toBe([
        'protocol' => 1,
        'schema' => [
            'type' => 'stack',
            'props' => ['gap' => 6],
            'children' => [
                ['type' => 'text', 'props' => ['content' => 'hello']],
            ],
        ],
    ]);
});

// ---------------------------------------------------------------------------
// The saving: a region partial resolves only the region it asked for.
// ---------------------------------------------------------------------------

it('emits every declared region on a full visit', function (): void {
    $counters = regionCounters();

    $body = invokePage(countingRegionPage($counters), inertiaRequest());

    expect($body['props']['regions'])->toHaveKeys(['tasks', 'comments'])
        ->and($body['props']['regions']['tasks'][0]['type'])->toBe('table')
        ->and($counters->content)->toBe(1)
        ->and($counters->tasks)->toBe(1)
        ->and($counters->comments)->toBe(1);
});

it('resolves ONLY the requested region on a scoped partial, running no other closure', function (): void {
    $counters = regionCounters();
    $page = countingRegionPage($counters);

    $body = invokePage($page, regionPartialRequest(['regions.tasks']));

    // The response carries the region and nothing else. `title` is a plain
    // value and is filtered out the same as `envelope`.
    expect($body['props'])->toHaveKey('regions')
        ->and($body['props']['regions'])->toHaveKey('tasks')
        ->and($body['props']['regions'])->not->toHaveKey('comments')
        ->and($body['props'])->not->toHaveKey('envelope')
        ->and($body['props'])->not->toHaveKey('title');

    // THIS is the cost saving, and it is the assertion that proves it rather
    // than assuming it: content() never ran, so the parent's components were
    // never built, and the sibling region's closure never ran either.
    expect($counters->content)->toBe(0)
        ->and($counters->comments)->toBe(0)
        ->and($counters->tasks)->toBe(1);
});

it('resolves one region without dropping a sibling region from the page', function (): void {
    // The wire half of the client's sibling protection: the server legitimately
    // returns only `regions.tasks`, and it is the client that merges it back
    // over the retained `regions.comments`. What the server must NOT do is
    // return an empty `comments` key that would clobber it.
    $body = invokePage(countingRegionPage(regionCounters()), regionPartialRequest(['regions.tasks']));

    expect(array_keys($body['props']['regions']))->toBe(['tasks']);
});

it('still resolves the envelope on a visit scoped to the envelope', function (): void {
    // The pre-ADR-0039 scoping keeps working unchanged: a table that is not in
    // a region still reloads the whole envelope.
    $counters = regionCounters();

    $body = invokePage(countingRegionPage($counters), regionPartialRequest(['envelope']));

    expect($body['props'])->toHaveKey('envelope')
        ->and($body['props'])->not->toHaveKey('regions')
        ->and($counters->content)->toBe(1)
        ->and($counters->tasks)->toBe(0);
});

it('keeps the shared oriel bag on a region-scoped partial', function (): void {
    // ADR-0035 N2a wrapped the bag in Inertia::always(), and a region visit is a
    // partial like any other: a notification raised just before one must still
    // arrive, or it is destroyed rather than delayed.
    Notification::make()->title('Saved')->success()->send();

    $body = invokePage(countingRegionPage(regionCounters()), regionPartialRequest(['regions.tasks']));

    expect($body['props'])->toHaveKey('oriel')
        ->and($body['props']['oriel']['notifications'][0]['title'])->toBe('Saved');
});

it('resolves a region against its own namespaced query string state', function (): void {
    // A real model on in-memory sqlite, for the reason TableIdentityTest gives:
    // a records() array source never consults the request at all (ADR-0011 D2),
    // so it could not show that the namespaced state still reaches the table
    // when the visit is scoped to the region rather than to the envelope.
    Schema::create('region_tasks', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
    });

    RegionTask::insert([
        ['title' => 'Write the ADR'],
        ['title' => 'Ship the renderer'],
    ]);

    $page = new class extends Page
    {
        protected function content(): array
        {
            return [Section::make('Tasks')->schema([Region::make('tasks')])];
        }

        protected function regions(): array
        {
            return ['tasks' => fn (): array => [
                Table::make('tasks-table')
                    ->queryStringIdentifier('tasks')
                    ->columns([TextColumn::make('title')->searchable()])
                    ->query(RegionTask::query()),
            ]];
        }
    };

    $request = regionPartialRequest(['regions.tasks'], ['tasks' => ['search' => 'ADR']]);

    // The table reads the CONTAINER request (Table::serializeQuery(request())),
    // not the one the page was handed, so both have to point at the same object.
    app()->instance('request', $request);

    $props = invokePage($page, $request)['props']['regions']['tasks'][0]['props'];

    expect($props['search']['value'])->toBe('ADR')
        ->and($props['rows'])->toHaveCount(1)
        ->and($props['rows'][0]['title'])->toBe('Write the ADR');
});

// ---------------------------------------------------------------------------
// Guards. Every one of these is silent without the check.
// ---------------------------------------------------------------------------

it('refuses a region placeholder the page does not declare', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [Region::make('tasks')];
        }
    };

    expect(fn () => $page->envelope()->toArray())
        ->toThrow(LogicException::class, 'places the "tasks" region but declares none');
});

it('names the declared regions when a placeholder misses them', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [Region::make('taskz'), Region::make('tasks')];
        }

        protected function regions(): array
        {
            return ['tasks' => fn (): array => [regionTable('tasks')]];
        }
    };

    expect(fn () => $page->envelope()->toArray())
        ->toThrow(LogicException::class, 'Declared regions: tasks.');
});

it('refuses a declared region that is never placed', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [Text::make('no placeholder here')];
        }

        protected function regions(): array
        {
            return ['tasks' => fn (): array => [regionTable('tasks')]];
        }
    };

    expect(fn () => $page->envelope()->toArray())
        ->toThrow(LogicException::class, 'declares the "tasks" region but never places it');
});

it('refuses the same region placed twice', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [Region::make('tasks'), Region::make('tasks')];
        }

        protected function regions(): array
        {
            return ['tasks' => fn (): array => [regionTable('tasks')]];
        }
    };

    expect(fn () => $page->envelope()->toArray())
        ->toThrow(LogicException::class, 'places the "tasks" region twice');
});

// ADR-0099 "Found and filed" item 1, shown by probe and fixed red-first: a
// content() table and a region's table sharing one identity share every state
// key under it, exactly as two content() tables would.
it('refuses a content() table whose query string identity is a declared region name', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [regionTable('tasks', 'page-tasks'), Region::make('tasks')];
        }

        protected function regions(): array
        {
            return ['tasks' => fn (): array => [regionTable('tasks')]];
        }
    };

    expect(fn () => $page->envelope()->toArray())
        ->toThrow(LogicException::class, 'query string identity "tasks", which is also the name of a region on this page');
});

it('accepts a content() table whose identity differs from every region name', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [regionTable('projects', 'page-projects'), Region::make('tasks')];
        }

        protected function regions(): array
        {
            return ['tasks' => fn (): array => [regionTable('tasks')]];
        }
    };

    expect($page->envelope()->toArray()['schema']['children'][0]['props']['queryStringIdentifier'])->toBe('projects');
});

it('refuses a region in a hand-wired envelope, which has no regions prop to resolve against', function (): void {
    // Hand wiring stays supported (ADR-0021); placing a region in a hand wired
    // envelope does not, because nothing would ever fill it.
    $envelope = Envelope::make(Section::make('Tasks')->schema([Region::make('tasks')]));

    expect(fn () => $envelope->toArray())
        ->toThrow(LogicException::class, 'a hand wired envelope has no such prop');
});

it('refuses a region whose table declares no query string identity', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [Region::make('tasks')];
        }

        protected function regions(): array
        {
            return ['tasks' => fn (): array => [
                Table::make('tasks-table')
                    ->columns([TextColumn::make('title')])
                    ->records([]),
            ]];
        }
    };

    expect(fn () => invokePage($page, regionPartialRequest(['regions.tasks'])))
        ->toThrow(RuntimeException::class, 'declares no queryStringIdentifier()');
});

it('refuses a region whose table identity differs from the region name', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [Region::make('tasks')];
        }

        protected function regions(): array
        {
            return ['tasks' => fn (): array => [regionTable('todos')]];
        }
    };

    expect(fn () => invokePage($page, regionPartialRequest(['regions.tasks'])))
        ->toThrow(RuntimeException::class, 'would nest under one name while its reloads addressed another');
});

it('refuses a region that returns something other than components', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [Region::make('tasks')];
        }

        protected function regions(): array
        {
            /** @phpstan-ignore-next-line deliberately wrong, which is the point */
            return ['tasks' => fn (): array => ['not a component']];
        }
    };

    expect(fn () => invokePage($page, regionPartialRequest(['regions.tasks'])))
        ->toThrow(RuntimeException::class, 'must return a list of components');
});

it('refuses a region name that is not kebab-case', function (): void {
    expect(fn () => Region::make('Tasks Region'))
        ->toThrow(InvalidArgumentException::class, 'must be kebab-case');
});

it('refuses an unnamed region', function (): void {
    expect(fn () => Region::make())
        ->toThrow(InvalidArgumentException::class, 'A region must be named');
});

it('refuses a declared region name that is not kebab-case', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [];
        }

        protected function regions(): array
        {
            return ['Tasks' => fn (): array => []];
        }
    };

    expect(fn () => invokePage($page, inertiaRequest()))
        ->toThrow(InvalidArgumentException::class, 'must be kebab-case');
});

it('refuses extraProps() that claims the reserved regions prop', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [];
        }

        protected function extraProps(): array
        {
            return ['regions' => ['mine']];
        }
    };

    expect(fn () => invokePage($page, inertiaRequest()))
        ->toThrow(RuntimeException::class, 'declares the reserved "regions" prop');
});

it('refuses two tables sharing one query string identity', function (): void {
    // The other half of the ADR-0037 collision, found while making the region
    // identity unique: sharing an identifier collides exactly as omitting one
    // does, and the original guard counted only the omission.
    $envelope = Envelope::make(
        Section::make('Both')->schema([
            regionTable('tasks', 'first'),
            regionTable('tasks', 'second'),
        ]),
    );

    expect(fn () => $envelope->toArray())
        ->toThrow(LogicException::class, 'tables with the query string identity "tasks"');
});

it('still allows two tables with distinct identities', function (): void {
    // The positive control: the guard above must catch a collision, not any
    // page that happens to carry two tables.
    $envelope = Envelope::make(
        Section::make('Both')->schema([
            regionTable('tasks', 'first'),
            regionTable('comments', 'second'),
        ]),
    );

    expect($envelope->toArray()['protocol'])->toBe(1);
});

// ---------------------------------------------------------------------------
// The refresh effect (R5).
// ---------------------------------------------------------------------------

it('builds a refresh effect naming its region', function (): void {
    $effect = Effect::refresh('tasks')->toArray();

    expect($effect['type'])->toBe('refresh')
        ->and($effect['region'])->toBe('tasks')
        ->and($effect['id'])->toBeString();
});

it('refuses a refresh effect naming a malformed region', function (): void {
    expect(fn () => Effect::refresh('Tasks Region'))
        ->toThrow(InvalidArgumentException::class, 'must be kebab-case');
});

// ---------------------------------------------------------------------------
// Reactive forms inside a region (defect found by ADR-0070 D5, pre-existing)
// ---------------------------------------------------------------------------

/**
 * A page whose ONLY form lives in a region, and whose form is reactive.
 *
 * Routed through `Page::route()` and driven over real HTTP rather than through
 * `invokePage()`, for the reason ADR-0048's own route-twin guard gives: the
 * re-evaluation endpoint has to EXIST, and a hand-built Request has no routes to
 * resolve against. The region here is EAGER on purpose, because the defect this
 * covers was never about deferral.
 */
class ReactiveRegionPage extends Page
{
    protected function content(): array
    {
        return [Region::make('billing')];
    }

    protected function regions(): array
    {
        return [
            'billing' => fn (): array => [
                Form::make('/checkout')->schema([
                    Select::make('plan')
                        ->options(['monthly' => 'Monthly', 'annual' => 'Annual'])
                        ->default('monthly')
                        ->live(),
                    TextInput::make('purchase_order')
                        ->visible(fn (Get $get): bool => $get('plan') === 'annual'),
                ]),
            ],
        ];
    }
}

it('wires a region\'s forms for reactivity, exactly as it wires the page\'s own', function (): void {
    // THE OBSERVED PROPERTY (rule 11): the region did not render AT ALL, because
    // resolving its form's first `$get()` threw. So this asserts that the region
    // resolves and that the condition actually decided something, never merely
    // that some reactive-looking prop is present.
    //
    // PRE-EXISTING and unrelated to deferral: `prepareReactiveForms()` was only
    // ever called from `envelope()` over `content()`, so region content bypassed
    // it whether the region was deferred or not. Confirmed against an eager
    // region before it was attributed to ADR-0070, and this test is that eager
    // region. It survived since ADR-0048 because no demo had ever put a reactive
    // form inside a region.
    Page::route('reactive-region', ReactiveRegionPage::class);

    $nodes = $this
        ->get('/reactive-region', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])
        ->assertOk()
        ->json('props.regions.billing');

    // The conditional field is hidden at the default, and the form advertises
    // the endpoint its re-evaluation posts to.
    expect(array_column(array_column($nodes[0]['children'], 'props'), 'name'))->toBe(['plan'])
        ->and($nodes[0]['props']['reactive'])->toContain(Page::REACTIVE_SEGMENT);
});

it('reveals a region form\'s conditional field once its state says so', function (): void {
    // The positive control the suppression above needs, and the half that proves
    // the wiring is LIVE rather than merely present: the same schema, the same
    // region, and the only thing that changed is the posted state. Without it,
    // "purchase_order is absent" passes just as happily on a field that is
    // broken rather than conditional.
    Page::route('reactive-region', ReactiveRegionPage::class);

    $nodes = $this
        ->post('/reactive-region/'.Page::REACTIVE_SEGMENT, [
            Page::REACTIVE_KEY => ['state' => ['plan' => 'annual'], 'updated' => 'plan', Page::REACTIVE_FORM_KEY => '/checkout'],
        ], ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])
        ->assertOk()
        ->json('props.regions.billing');

    expect(array_column(array_column($nodes[0]['children'], 'props'), 'name'))
        ->toBe(['plan', 'purchase_order']);
});
