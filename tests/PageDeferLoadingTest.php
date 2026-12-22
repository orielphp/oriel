<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fieldset;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Tabs;
use Oriel\Oriel\Schema\Components\Tabs\Tab;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Enums\PaginationMode;
use Oriel\Oriel\Schema\Filters\Filter;
use Oriel\Oriel\Schema\Support\DeferredRegion;

// The load-bearing assertions are request-level: a full response carries no rows and runs none
// of the table's own query, and a partial fills exactly the keys the renderer named.

class DeferLoadingOrder extends Model
{
    protected $table = 'defer_loading_orders';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function (): void {
    Schema::create('defer_loading_orders', function (Blueprint $table): void {
        $table->id();
        $table->string('reference');
    });

    DeferLoadingOrder::insert([
        ['reference' => 'ORD-1'],
        ['reference' => 'ORD-2'],
    ]);
});

function deferLoadingOrdersTable(string $id = 'orders'): Table
{
    return Table::make($id)
        ->columns([TextColumn::make('reference')->sortable()->searchable()])
        ->query(DeferLoadingOrder::query())
        ->deferLoading();
}

/**
 * @param  array<Component>|Closure(): array<Component>  $content
 * @param  array<string, mixed>  $regions
 */
function deferLoadingPage(array|Closure $content, array $regions = []): Page
{
    return new class($content, $regions) extends Page
    {
        /**
         * @param  array<Component>|Closure(): array<Component>  $content
         * @param  array<string, mixed>  $regions
         */
        public function __construct(private array|Closure $content, private array $regions) {}

        protected function content(): array
        {
            return $this->content instanceof Closure ? ($this->content)() : $this->content;
        }

        protected function regions(): array
        {
            return $this->regions;
        }
    };
}

/**
 * Keys are sent the way the renderer sends them, URI-encoded and joined by commas.
 *
 * @param  list<string>  $only
 * @param  list<string>  $loaded
 * @param  array<string, mixed>  $query
 */
function deferLoadingPartial(array $only, array $loaded, array $query = [], string $component = 'OrielPage'): Request
{
    $server = [
        'HTTP_X_INERTIA' => 'true',
        'HTTP_X_INERTIA_PARTIAL_DATA' => implode(',', $only),
        'HTTP_X_INERTIA_PARTIAL_COMPONENT' => $component,
    ];

    if ($loaded !== []) {
        $server['HTTP_X_ORIEL_LOADED'] = implode(',', array_map(rawurlencode(...), $loaded));
    }

    return Request::create('/', 'GET', $query, server: $server);
}

/**
 * Binds the request as the container request too, because a table reads request() rather than
 * the page's own copy.
 *
 * @return array<string, mixed>
 */
function deferLoadingInvoke(Page $page, Request $request): array
{
    app()->instance('request', $request);

    return invokePage($page, $request);
}

/**
 * @return list<string>
 */
function deferLoadingQueries(Closure $run): array
{
    $sql = [];

    DB::listen(function ($query) use (&$sql): void {
        $sql[] = $query->sql;
    });

    $run();

    return $sql;
}

it('draws a withheld table\'s regions on the full response, as its toolbar is', function (): void {
    $page = deferLoadingPage(fn (): array => [deferLoadingOrdersTable()->toolbarEnd([Text::make('Exported nightly')])]);

    $node = deferLoadingInvoke($page, inertiaRequest('/'))['props']['envelope']['schema']['children'][0];

    expect($node['props']['withheld'])->toBe('load')
        ->and($node['slots']['toolbar-end'][0]['props']['content'])->toBe('Exported nightly');
});

it('withholds a deferred table on a full response and runs none of its query', function (): void {
    $page = deferLoadingPage(fn (): array => [deferLoadingOrdersTable()]);
    $body = null;

    $sql = deferLoadingQueries(function () use ($page, &$body): void {
        $body = deferLoadingInvoke($page, inertiaRequest('/', ['sort' => '-reference', 'search' => 'ORD']));
    });

    // The fingerprint first: it is the mutation seam. With the withhold branch removed, this goes
    // red.
    expect(implode("\n", $sql))->not->toContain('defer_loading_orders');

    $props = $body['props']['envelope']['schema']['children'][0]['props'];

    expect($props['withheld'])->toBe('load')
        ->and($props)->not->toHaveKeys(['rows', 'pagination', 'groups', 'summaries'])
        ->and($props['sort'])->toBe(['column' => 'reference', 'direction' => 'desc'])
        ->and($props['search']['value'])->toBe('ORD')
        ->and($props['columns'][0]['key'])->toBe('reference')
        ->and($props['translations']['loading'])->toBe('Loading...')
        ->and($props['emptyStateHeading'])->toBe('No defer loading orders');
});

it('fills a deferred table on a partial whose loaded set names it', function (): void {
    $page = deferLoadingPage(fn (): array => [deferLoadingOrdersTable()]);
    $body = null;

    $sql = deferLoadingQueries(function () use ($page, &$body): void {
        $body = deferLoadingInvoke($page, deferLoadingPartial(['envelope'], ['orders'], ['sort' => '-reference']));
    });

    $props = $body['props']['envelope']['schema']['children'][0]['props'];

    // Positive control: the from-clause the full response never ran is here.
    expect($props)->not->toHaveKeys(['withheld'])
        ->and(array_column($props['rows'], 'reference'))->toBe(['ORD-2', 'ORD-1'])
        ->and($props['pagination']['total'])->toBe(2)
        ->and($props['translations'])->not->toHaveKey('loading')
        ->and(implode("\n", $sql))->toContain('defer_loading_orders');
});

it('keeps a table withheld on a partial whose loaded set does not name it', function (): void {
    $page = deferLoadingPage(fn (): array => [deferLoadingOrdersTable(), deferLoadingOrdersTable('invoices')->queryStringIdentifier('invoices')]);

    $children = deferLoadingInvoke($page, deferLoadingPartial(['envelope'], ['invoices']))['props']['envelope']['schema']['children'];

    expect($children[0]['props']['withheld'])->toBe('load')
        ->and($children[1]['props'])->not->toHaveKey('withheld')
        ->and($children[1]['props']['rows'])->toHaveCount(2);
});

it('treats a partial naming another component as a full response', function (): void {
    // Inertia's own partial test compares the component header to the rendered one; the page
    // copies it rather than reading the header's presence.
    $page = deferLoadingPage(fn (): array => [deferLoadingOrdersTable()]);

    $request = deferLoadingPartial(['envelope'], ['orders'], component: 'SomeOtherPage');

    expect(deferLoadingInvoke($page, $request)['props']['envelope']['schema']['children'][0]['props']['withheld'])->toBe('load');
});

it('decodes each key of the loaded set, so a key may carry a comma', function (): void {
    $page = deferLoadingPage(fn (): array => [deferLoadingOrdersTable('orders,archived')]);

    $props = deferLoadingInvoke($page, deferLoadingPartial(['envelope'], ['other', 'orders,archived']))['props']['envelope']['schema']['children'][0]['props'];

    expect($props)->not->toHaveKey('withheld')
        ->and($props['rows'])->toHaveCount(2);
});

it('withholds nothing when the envelope is built without a request', function (): void {
    // The parity tests and every fixture build the envelope directly. With no request there is
    // nothing to decide, so the table serializes as before.
    $page = deferLoadingPage(fn (): array => [deferLoadingOrdersTable()]);

    $props = $page->envelope()->toArray()['schema']['children'][0]['props'];

    expect($props)->not->toHaveKey('withheld')
        ->and($props['rows'])->toHaveCount(2);
});

it('skips the table\'s own search and filter closures while withheld', function (): void {
    $calls = (object) ['filter' => 0];

    $page = deferLoadingPage(fn (): array => [
        deferLoadingOrdersTable()->filters([
            Filter::make('first')->query(function ($query) use ($calls) {
                $calls->filter++;

                return $query->where('id', 1);
            })->default(),
        ]),
    ]);

    deferLoadingInvoke($page, inertiaRequest());
    $withheld = $calls->filter;

    deferLoadingInvoke($page, deferLoadingPartial(['envelope'], ['orders']));

    expect($withheld)->toBe(0)
        ->and($calls->filter)->toBeGreaterThan(0);
});

it('holds a deferred table\'s poll until its records arrive', function (): void {
    $page = deferLoadingPage(
        [Region::make('live')],
        ['live' => fn (): array => [deferLoadingOrdersTable()->queryStringIdentifier('live')->pollingInterval('5s')]],
    );

    $withheld = deferLoadingInvoke($page, inertiaRequest())['props']['regions']['live'][0]['props'];
    $filled = deferLoadingInvoke($page, deferLoadingPartial(['regions.live'], ['orders']))['props']['regions']['live'][0]['props'];

    expect($withheld['withheld'])->toBe('load')
        ->and($withheld)->not->toHaveKey('pollingInterval')
        ->and($filled)->not->toHaveKey('withheld')
        ->and($filled['pollingInterval'])->toBe(5000);
});

it('defers a table inside an eager region and fills it on that region\'s partial', function (): void {
    $page = deferLoadingPage(
        [Region::make('orders')],
        ['orders' => fn (): array => [deferLoadingOrdersTable()->queryStringIdentifier('orders')]],
    );

    $full = deferLoadingInvoke($page, inertiaRequest())['props']['regions']['orders'][0]['props'];
    $partial = deferLoadingInvoke($page, deferLoadingPartial(['regions.orders'], ['orders']))['props'];

    expect($full['withheld'])->toBe('load')
        ->and($partial['regions']['orders'][0]['props']['rows'])->toHaveCount(2)
        // Scoped: the region partial never built the envelope.
        ->and($partial)->not->toHaveKey('envelope');
});

it('withholds a deferred section\'s children and keeps its header and slots', function (): void {
    $page = deferLoadingPage(fn (): array => [
        Section::make('Activity')
            ->key('activity')
            ->description('The last thirty days')
            ->headerActions([Action::make('Export')->url('/export')])
            ->schema([Text::make('Expensive content')])
            ->deferLoading(),
    ]);

    $withheld = deferLoadingInvoke($page, inertiaRequest())['props']['envelope']['schema']['children'][0];
    $filled = deferLoadingInvoke($page, deferLoadingPartial(['envelope'], ['activity']))['props']['envelope']['schema']['children'][0];

    expect($withheld['key'])->toBe('activity')
        ->and($withheld['props']['withheld'])->toBe('visible')
        ->and($withheld['props']['heading'])->toBe('Activity')
        ->and($withheld['props']['description'])->toBe('The last thirty days')
        ->and($withheld['slots']['after-header'][0]['props']['label'])->toBe('Export')
        ->and($withheld)->not->toHaveKey('children')
        ->and($filled['props'])->not->toHaveKey('withheld')
        ->and($filled['children'][0]['props']['content'])->toBe('Expensive content');
});

it('defers each display container the ADR names', function (Closure $build): void {
    $page = deferLoadingPage(fn (): array => [$build()]);

    $node = deferLoadingInvoke($page, inertiaRequest())['props']['envelope']['schema']['children'][0];

    expect($node['props']['withheld'])->toBe('visible')
        ->and($node)->not->toHaveKey('children');
})->with([
    'fieldset' => [fn () => Fieldset::make('Totals')->key('totals')->schema([Text::make('x')])->deferLoading()],
    'grid' => [fn () => Grid::make(2)->key('cards')->schema([Text::make('x')])->deferLoading()],
    'flex' => [fn () => Flex::make([Text::make('x')])->key('row')->deferLoading()],
]);

it('defers a tab\'s panel content and keeps the tab itself', function (): void {
    $page = deferLoadingPage(fn (): array => [
        Tabs::make('Report')->tabs([
            Tab::make('Summary')->schema([Text::make('Eager')]),
            Tab::make('History')->schema([Text::make('Expensive')])->deferLoading(),
        ]),
    ]);

    $tabs = deferLoadingInvoke($page, inertiaRequest())['props']['envelope']['schema']['children'][0]['children'];

    expect($tabs[0]['children'][0]['props']['content'])->toBe('Eager')
        ->and($tabs[1]['key'])->toBe('history')
        ->and($tabs[1]['props']['label'])->toBe('History')
        ->and($tabs[1]['props']['withheld'])->toBe('visible')
        ->and($tabs[1])->not->toHaveKey('children');
});

it('fills a container nested in a filled container only once the renderer names it too', function (): void {
    $page = deferLoadingPage(fn (): array => [
        Section::make('Outer')->key('outer')->deferLoading()->schema([
            Section::make('Inner')->key('inner')->deferLoading()->schema([Text::make('deep')]),
        ]),
    ]);

    $outer = deferLoadingInvoke($page, deferLoadingPartial(['envelope'], ['outer']))['props']['envelope']['schema']['children'][0];

    expect($outer['props'])->not->toHaveKey('withheld')
        ->and($outer['children'][0]['props']['withheld'])->toBe('visible');
});

// Each refusal guards a deferLoading() that would be accepted and do nothing, or worse.

it('refuses a deferred container with no key, and no heading to key it from', function (): void {
    $page = deferLoadingPage(fn (): array => [Section::make()->schema([Text::make('x')])->deferLoading()]);

    expect(fn () => $page->envelope())->toThrow(LogicException::class, 'A deferred Section has no key.');
});

// A form inside a withheld container first serializes on the follow-up. A layout deferring in
// that form is legal and waits for a follow-up of its own; the refusal for items and steps
// lives in PageDeferredFormTest.
it('withholds a deferred container inside a form that sits inside a withheld container, then fills it on its own follow-up', function (): void {
    $page = fn (): Page => deferLoadingPage(fn (): array => [
        Section::make('Outer')->key('outer')->deferLoading()->schema([
            Form::make('/save')->schema([
                TextInput::make('title'),
                Section::make('Inner')->key('inner')->deferLoading()->schema([TextInput::make('name')]),
            ]),
        ]),
    ]);
    $outer = fn (Request $request): array => deferLoadingInvoke($page(), $request)['props']['envelope']['schema']['children'][0];

    $first = $outer(deferLoadingPartial(['envelope'], ['outer']));
    $second = $outer(deferLoadingPartial(['envelope'], ['outer', 'inner']));

    expect($outer(inertiaRequest())['props']['withheld'])->toBe('visible')
        ->and($first['children'][0]['children'][0]['props']['name'])->toBe('title')
        ->and($first['children'][0]['children'][1]['props']['withheld'])->toBe('visible')
        ->and($second['children'][0]['children'][1]['children'][0]['props']['name'])->toBe('name');
});

// A filter's schema is serialized by the filter, never seen by the page pass, so a deferred
// container there would do nothing.
it('refuses a deferred container inside a filter schema', function (): void {
    $table = deferLoadingOrdersTable()->filters([
        Filter::make('range')->schema([
            Grid::make(2)->key('range-grid')->deferLoading()->schema([TextInput::make('from')]),
        ])->query(fn ($query) => $query),
    ]);

    expect(fn () => deferLoadingInvoke(deferLoadingPage(fn (): array => [$table]), deferLoadingPartial(['envelope'], ['orders'])))
        ->toThrow(LogicException::class, 'A Grid inside a filter schema calls deferLoading()');
});

// A withheld container sends its named slots at once, so a deferred table in a slot waits for
// nothing and is not the double request the nested refusal exists for.
it('accepts a deferred table in a withheld section\'s footer slot, which is sent at once', function (): void {
    $page = deferLoadingPage(fn (): array => [
        Section::make('Orders')->key('orders-section')->deferLoading()
            ->schema([Text::make('Summary')])
            ->footer([deferLoadingOrdersTable()]),
    ]);

    $section = deferLoadingInvoke($page, inertiaRequest())['props']['envelope']['schema']['children'][0];

    expect($section['props']['withheld'])->toBe('visible')
        ->and($section['slots']['footer'][0]['props']['withheld'])->toBe('load');
});

it('refuses two deferred nodes sharing one key', function (): void {
    $page = deferLoadingPage(fn (): array => [
        Section::make('A')->key('stats')->schema([Text::make('a')])->deferLoading(),
        Section::make('B')->key('stats')->schema([Text::make('b')])->deferLoading(),
    ]);

    expect(fn () => $page->envelope())->toThrow(LogicException::class, 'Two deferred nodes in one scope share the key "stats"');
});

it('accepts two containers sharing a key when only one of them defers', function (): void {
    // Positive control: uniqueness is asked of the deferred nodes, because only they are addressed
    // by key.
    $page = deferLoadingPage(fn (): array => [
        Section::make('A')->key('stats')->schema([Text::make('a')])->deferLoading(),
        Section::make('B')->key('stats')->schema([Text::make('b')]),
    ]);

    expect($page->envelope()->toArray()['schema']['children'])->toHaveCount(2);
});

it('refuses a deferred table fed by records()', function (): void {
    $table = Table::make('orders')
        ->columns([TextColumn::make('reference')])
        ->records([['reference' => 'ORD-1']])
        ->deferLoading();

    expect(fn () => $table->toNode())->toThrow(InvalidArgumentException::class, 'is fed by records()');
});

it('refuses a deferred table inside a deferred region', function (): void {
    // A load-deferred region is rescued, so the refusal is reported and the region's own failure
    // state shows rather than a dialog.
    Exceptions::fake();

    $page = deferLoadingPage(
        [Region::make('orders')],
        ['orders' => DeferredRegion::make(fn (): array => [deferLoadingOrdersTable()->queryStringIdentifier('orders')])],
    );

    $body = deferLoadingInvoke($page, deferLoadingPartial(['regions.orders'], []));

    expect($body['rescuedProps'])->toBe(['regions.orders']);
    Exceptions::assertReported(fn (LogicException $e): bool => str_contains($e->getMessage(), 'inside a deferred region'));
});

it('refuses a deferred table inside a deferred container', function (): void {
    $page = deferLoadingPage(fn (): array => [
        Section::make('Orders')->key('orders-section')->deferLoading()->schema([deferLoadingOrdersTable()]),
    ]);

    expect(fn () => $page->envelope())->toThrow(LogicException::class, 'inside the deferred "orders-section" container');
});

// A layout in a page form may defer, and v5's key rule holds there as it does outside one.
it('accepts a deferred container inside a form, keyed as it must be anywhere', function (): void {
    $keyed = deferLoadingPage(fn (): array => [
        Form::make('/profile')->schema([
            Section::make('Address')->key('address')->deferLoading()->schema([TextInput::make('street')]),
        ]),
    ]);
    $keyless = deferLoadingPage(fn (): array => [
        Form::make('/profile')->schema([
            Section::make()->deferLoading()->schema([TextInput::make('street')]),
        ]),
    ]);

    $form = deferLoadingInvoke($keyed, inertiaRequest())['props']['envelope']['schema']['children'][0];

    expect($form['children'][0]['props']['withheld'])->toBe('visible')
        ->and(fn () => $keyless->envelope())->toThrow(LogicException::class, 'A deferred Section has no key.');
});

it('refuses a deferred container inside a modal action schema', function (): void {
    $action = Action::make('Edit')->action('/edit')->schema([
        Fieldset::make('Details')->key('details')->deferLoading()->schema([TextInput::make('name')]),
    ]);

    expect(fn () => $action->toNode())->toThrow(LogicException::class, 'A Fieldset inside a modal action schema calls deferLoading()');
});

it('accepts a deferred table inside a form, which is not form state', function (): void {
    $page = deferLoadingPage(fn (): array => [
        Form::make('/orders')->schema([TextInput::make('note'), deferLoadingOrdersTable()]),
    ]);

    $form = deferLoadingInvoke($page, inertiaRequest())['props']['envelope']['schema']['children'][0];

    expect($form['children'][1]['props']['withheld'])->toBe('load');
});

// A cursor table that defers. The withheld response carries no pagination, so the cursor is never
// on the wire there; the follow-up is sent from the same URL and reads it back off the page key.
it('carries a cursor through a deferred table\'s follow-up', function (): void {
    DeferLoadingOrder::insert([['reference' => 'ORD-3'], ['reference' => 'ORD-4']]);

    $page = fn (): Page => deferLoadingPage(fn (): array => [
        deferLoadingOrdersTable()->paginationPageOptions([2])->paginationMode(PaginationMode::Cursor),
    ]);
    $table = fn (Request $request): array => deferLoadingInvoke($page(), $request)['props']['envelope']['schema']['children'][0]['props'];

    $cursor = $table(deferLoadingPartial(['envelope'], ['orders']))['pagination']['nextCursor'];

    $withheld = $table(inertiaRequest('/', ['page' => $cursor]));
    $filled = $table(deferLoadingPartial(['envelope'], ['orders'], ['page' => $cursor]));

    expect($withheld['withheld'])->toBe('load')
        ->and($withheld)->not->toHaveKey('pagination')
        ->and(array_column($filled['rows'], 'reference'))->toBe(['ORD-3', 'ORD-4'])
        ->and($filled['pagination'])->toHaveKey('previousCursor');
});

// A deferred container withholds what the form holds, never the modal of an action in it: that
// modal is drawn on its own request, so a table in it deferring itself is not waiting on the container.
it('accepts a deferred table in the modal of an action inside a deferred container', function (): void {
    $page = deferLoadingPage(fn (): array => [
        Section::make('Orders')->key('orders-section')->deferLoading()->schema([
            Action::make('Orders')->key('show-orders')->schema([deferLoadingOrdersTable('modal-orders')]),
        ]),
    ]);

    $thrown = null;

    try {
        $page->envelope();
    } catch (LogicException $e) {
        $thrown = $e->getMessage();
    }

    expect($thrown)->toBeNull();
});

// A layout tab's lazyLoadedBadge(), v5's: the badge is neither computed nor sent with the page, and
// the follow-up naming it brings it.

it('withholds a layout tab\'s lazy badge, without computing it, until the follow-up names it', function (): void {
    $counted = 0;
    $page = deferLoadingPage(fn (): array => [Tabs::make()->tabs([
        Tab::make('Open')->badge(function () use (&$counted): int {
            return ++$counted;
        })->lazyLoadedBadge(),
        Tab::make('Shut')->badge(7),
    ])]);

    $tabsNode = fn (array $response): array => $response['props']['envelope']['schema']['children'][0]['children'];
    $tabs = $tabsNode(invokePage($page, inertiaRequest()));

    expect($counted)->toBe(0)
        ->and($tabs[0]['props'])->not->toHaveKey('badge')
        ->and($tabs[0]['props']['badgeWithheld'])->toBeTrue()
        ->and((array) $tabs[1]['props']['badge'])->toBe(['label' => '7']);

    $follow = $tabsNode(invokePage($page, deferLoadingPartial(['envelope'], ['badge:'.$tabs[0]['key']])));

    expect((array) $follow[0]['props']['badge'])->toBe(['label' => '1'])
        ->and($follow[0]['props'])->not->toHaveKey('badgeWithheld');
});
