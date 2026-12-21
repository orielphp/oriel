<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Tabs;
use Oriel\Oriel\Schema\Components\Tabs\Tab;
use Oriel\Oriel\Schema\Configurations\SavedView;
use Oriel\Oriel\Schema\Enums\IconPosition;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/*
 * ADR-0157: list tabs. The table owns the active tab, read from `tab` like a filter, so every
 * endpoint that rebuilds the table narrows by it. The failure this exists to prevent: "select all
 * matching, then delete" on the Cancelled tab deleting every order.
 */
class TbOrder extends Model
{
    protected $table = 'tb_orders';

    protected $guarded = [];

    public $timestamps = false;
}

class TbRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['number' => ['required']];
    }
}

class TbPolicy
{
    public static bool $allows = true;

    public function viewAny(?object $user): bool
    {
        return static::$allows;
    }

    public function view(?object $user, Model $record): bool
    {
        return true;
    }

    public function update(?object $user, Model $record): bool
    {
        return true;
    }
}

/** @return array<string|int, Tab> */
function tbTabs(): array
{
    return [
        null => Tab::make('All')->badge(static fn (): int => TbOrder::query()->count()),
        'new' => Tab::make()
            ->badge(static fn (Builder $query): int => $query->count())
            ->badgeColor('info')
            ->lazyLoadedBadge()
            ->query(fn (Builder $query) => $query->where('status', 'new')),
        'cancelled' => Tab::make()
            ->badge(static fn (Builder $query): int => $query->count())
            ->badgeColor(static fn (): string => 'danger')
            ->deferBadge()
            ->query(fn (Builder $query) => $query->where('status', 'cancelled')),
    ];
}

class TbListOrders extends ListRecords
{
    public function getTabs(): array
    {
        return tbTabs();
    }
}

class TbOrderResource extends Resource
{
    protected static ?string $model = TbOrder::class;

    protected static ?string $storeRequest = TbRequest::class;

    protected static ?string $updateRequest = TbRequest::class;

    public static function getPages(): array
    {
        return [...parent::getPages(), 'index' => TbListOrders::class];
    }

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('number')]);
    }

    public static function table(Table $table): Table
    {
        return $table
            // The resource's own scope: archived orders are on no tab and in no count.
            ->modifyQueryUsing(fn (Builder $query) => $query->where('archived', false))
            ->columns([
                TextColumn::make('number')->searchable()->sortable(),
                TextColumn::make('status'),
                TextColumn::make('total')->summarize(Sum::make()),
            ])
            ->filters([SelectFilter::make('channel')->options(['web' => 'Web', 'shop' => 'Shop'])])
            ->toolbarActions([BulkAction::make('Delete selected')->action('/tb-orders-bulk-delete')])
            ->defaultPaginationPageOption(5);
    }
}

/** A list whose default tab narrows, so a record outside it is never on the first screen. */
class TbListNewFirst extends ListRecords
{
    public function getTabs(): array
    {
        return ['new' => tbTabs()['new'], 'cancelled' => tbTabs()['cancelled']];
    }
}

class TbNewFirstResource extends TbOrderResource
{
    protected static ?string $slug = 'tb-new-first';

    public static function getPages(): array
    {
        return [...parent::getPages(), 'index' => TbListNewFirst::class];
    }
}

class TbPage extends Page
{
    public static ?Closure $table = null;

    /** @return list<Component> */
    protected function content(): array
    {
        return [(self::$table)()];
    }
}

function tbTable(): Table
{
    return Table::make('orders')
        ->query(TbOrder::query())
        ->columns([TextColumn::make('number')->searchable()->sortable(), TextColumn::make('status')])
        ->tabs([null => Tab::make('All'), 'new' => Tab::make()->query(fn (Builder $query) => $query->where('status', 'new'))]);
}

/** @return array<string, mixed> the first table node's props */
function tbTableProps(array $tree): array
{
    if (($tree['type'] ?? null) === 'table') {
        return $tree['props'];
    }

    foreach ($tree as $value) {
        if (is_array($value) && ($found = tbTableProps($value)) !== []) {
            return $found;
        }
    }

    return [];
}

/** @return list<string> */
function tbNumbers(array $props): array
{
    return array_map(static fn (array $row): string => (string) $row['number'], $props['rows'] ?? []);
}

beforeEach(function (): void {
    Schema::create('tb_orders', function (Blueprint $table): void {
        $table->id();
        $table->string('number');
        $table->string('status');
        $table->string('channel');
        $table->integer('total');
        $table->boolean('archived')->default(false);
        $table->integer('position')->nullable();
    });

    $rows = [
        ['N1', 'new', 'web', 10], ['N2', 'new', 'shop', 20], ['N3', 'new', 'web', 30], ['N4', 'new', 'web', 40],
        ['N5', 'new', 'web', 50], ['N6', 'new', 'web', 60], ['N7', 'new', 'web', 70],
        ['C1', 'cancelled', 'web', 1], ['C2', 'cancelled', 'shop', 2],
        ['S1', 'shipped', 'web', 100],
    ];

    foreach ($rows as $i => [$number, $status, $channel, $total]) {
        TbOrder::query()->create(['number' => $number, 'status' => $status, 'channel' => $channel, 'total' => $total, 'position' => $i]);
    }

    TbOrder::query()->create(['number' => 'X1', 'status' => 'cancelled', 'channel' => 'web', 'total' => 999, 'archived' => true]);

    TbPolicy::$allows = true;
    TbOrderResource::routes();
    TbNewFirstResource::routes();
    Page::route('tb', TbPage::class);
    TbPage::$table = tbTable(...);

    // The application's own bulk route, as the docs teach it: the resource's table resolves the
    // selection from the request the list page sent.
    Route::post('/tb-orders-bulk-delete', function (Request $request) {
        TbOrderResource::getTable()->selectedQuery($request)?->delete();

        return response()->noContent();
    });
});

afterEach(function (): void {
    Schema::dropIfExists('tb_orders');
});

function tbList(string $query = ''): array
{
    return tbTableProps(test()->get('/tb-orders'.($query === '' ? '' : '?'.$query), ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope'));
}

function tbPage(string $query = ''): array
{
    return tbTableProps(test()->get('/tb'.($query === '' ? '' : '?'.$query), ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope'));
}

it('scopes the rows to the tab the URL names', function (): void {
    expect(tbNumbers(tbList('tab=cancelled')))->toBe(['C1', 'C2'])
        ->and(tbList('tab=cancelled')['pagination']['total'])->toBe(2);
});

it('applies the default tab with no parameter, the first key, and the empty value reaches the empty-key tab', function (): void {
    // The resource's list: the first key is null, the unscoped tab, so every unarchived order.
    expect(tbList()['pagination']['total'])->toBe(10)
        ->and(tbList('tab=')['pagination']['total'])->toBe(10);

    // A first key that narrows narrows with no parameter.
    $newFirst = tbTableProps($this->get('/tb-new-first', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->json('props.envelope'));
    expect($newFirst['pagination']['total'])->toBe(7)
        ->and(array_column($newFirst['tabs'], 'active', 'key'))->toBe(['new' => true]);

    TbPage::$table = fn (): Table => tbTable()->defaultTab('new');
    expect(tbPage()['pagination']['total'])->toBe(7)
        ->and(tbPage('tab=')['pagination']['total'])->toBe(11);
});

it('marks the active tab on the wire, in declaration order, labels derived from the key', function (): void {
    expect(array_map(static fn (array $tab): array => [$tab['key'], $tab['label'], $tab['active'] ?? false], tbList('tab=new')['tabs']))->toBe([
        ['', 'All', false],
        ['new', 'New', true],
        ['cancelled', 'Cancelled', false],
    ]);
});

it('narrows nothing and marks nothing for a key no tab declares, as v5', function (): void {
    $props = tbList('tab=bogus');

    expect($props['pagination']['total'])->toBe(10)
        ->and(array_filter(array_column($props['tabs'], 'active')))->toBe([]);
});

it('composes the tab with search, a filter, a sort and pagination, all at once', function (): void {
    $props = tbList('tab=new&filter[channel][value]=web&search=N&sort=-number&page=2');

    // New, web: N1 N3 N4 N5 N6 N7; descending, five a page: page two holds N1.
    expect(tbNumbers($props))->toBe(['N1'])
        ->and($props['pagination']['total'])->toBe(6)
        ->and($props['pagination']['page'])->toBe(2);
});

it('narrows the summaries to the tab', function (): void {
    expect(tbList('tab=cancelled')['summaries'][0]['values']['total'])->toBe('3');
});

it('reads the tab under the query string identifier', function (): void {
    TbPage::$table = fn (): Table => tbTable()->queryStringIdentifier('orders');

    expect(tbPage('orders[tab]=new')['pagination']['total'])->toBe(7)
        ->and(tbPage('tab=new')['pagination']['total'])->toBe(11);
});

it('deletes only the cancelled orders on "select all matching, then delete" from the Cancelled tab', function (): void {
    $this->post('/tb-orders-bulk-delete?tab=cancelled', ['mode' => 'all'])->assertNoContent();

    expect(TbOrder::query()->orderBy('id')->pluck('number')->all())->toBe(['N1', 'N2', 'N3', 'N4', 'N5', 'N6', 'N7', 'S1', 'X1']);
});

it('holds an explicit selection to the tab, a claimed key outside it dropped', function (): void {
    $this->post('/tb-orders-bulk-delete?tab=cancelled', ['mode' => 'explicit', 'records' => ['1', '8']])->assertNoContent();

    expect(TbOrder::query()->where('number', 'N1')->exists())->toBeTrue()
        ->and(TbOrder::query()->where('number', 'C1')->exists())->toBeFalse();
});

it('holds the selection to the tab when the table keeps it across filters', function (): void {
    Route::post('/tb-keep', function (Request $request) {
        return response()->json(tbTable()->deselectAllRecordsWhenFiltered(false)->selectable()->selectedKeys($request));
    });

    expect($this->post('/tb-keep?tab=new', ['mode' => 'all', 'filter' => []])->json())->toHaveCount(7)
        ->and($this->post('/tb-keep?tab=new', ['mode' => 'explicit', 'records' => ['1', '8']])->json())->toBe(['1']);
});

it('answers matchingKeys() and filteredQuery() inside the tab', function (): void {
    $request = Request::create('/x?tab=cancelled', 'POST');

    expect(TbOrderResource::getTable()->matchingKeys($request))->toBe(['8', '9'])
        ->and(TbOrderResource::getTable()->filteredQuery($request)?->pluck('number')->all())->toBe(['C1', 'C2']);
});

it('resolves a row\'s record inside the tab, unless the tab excludes itself from record resolution', function (): void {
    $request = Request::create('/x?tab=new', 'POST');

    expect(tbTable()->findRecord('8', $request))->toBeNull()
        ->and(tbTable()->findRecord('1', $request)?->number)->toBe('N1');

    $excluded = tbTable()->tabs([null => Tab::make('All'), 'new' => Tab::make()->query(fn (Builder $query) => $query->where('status', 'new'))->excludeQueryWhenResolvingRecord()]);

    expect($excluded->findRecord('8', $request)?->number)->toBe('C1');
});

it('leaves the record route binding alone, so an edit link opens a record outside the default tab', function (): void {
    Gate::policy(TbOrder::class, TbPolicy::class);

    // Positive control: C1 is not on the default tab's list.
    $newFirst = tbTableProps($this->get('/tb-new-first', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->json('props.envelope'));
    expect($newFirst['pagination']['total'])->toBe(7);

    $this->get('/tb-new-first/8/edit', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->assertSee('C1');
});

it('validates a reorder against the tab, refusing a key outside it', function (): void {
    $table = fn (): Table => tbTable()->reorderable('position')->reorderUsing('/reorder');

    expect($table()->validateReorder(Request::create('/x?tab=new', 'POST', ['keys' => ['2', '1']])))->toBe(['2', '1'])
        ->and(fn () => $table()->validateReorder(Request::create('/x?tab=new', 'POST', ['keys' => ['8', '1']])))->toThrow(ValidationException::class);
});

it('hands a records() closure the active tab', function (): void {
    TbPage::$table = fn (): Table => Table::make('orders')
        ->columns([TextColumn::make('number')])
        ->tabs([null => Tab::make('All'), 'new' => Tab::make()])
        ->records(fn (?string $activeTab): array => [['_key' => '1', 'number' => 'tab:'.$activeTab]]);

    expect(tbNumbers(tbPage('tab=new')))->toBe(['tab:new'])
        ->and(tbNumbers(tbPage()))->toBe(['tab:']);
});

it('sends an eager badge with its colour, and marks a lazy one without evaluating it', function (): void {
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    $props = tbList();
    $badgeCounts = array_filter($queries, static fn (string $sql): bool => preg_match('/^select count\(\*\) as "?aggregate"? from "tb_orders"/', $sql) === 1 && ! str_contains($sql, '"archived"'));

    expect($props['tabs'][0]['badge'])->toEqual(['label' => '11'])
        ->and($props['tabs'][1])->toBe(['key' => 'new', 'badgeLazy' => true, 'label' => 'New'])
        ->and($props['tabs'][2])->toBe(['key' => 'cancelled', 'badgeLazy' => true, 'label' => 'Cancelled'])
        ->and($props['tabBadgesUrl'])->toBe('/tb-orders/_oriel/tab-badges/tb-orders')
        // One count for the one eager badge, written against the model; none for the lazy two.
        ->and(array_values($badgeCounts))->toHaveCount(1);
});

it('answers the lazy badges at the endpoint, one count each, inside the resource\'s scope', function (): void {
    $queries = 0;
    DB::listen(function ($query) use (&$queries): void {
        $queries += str_starts_with($query->sql, 'select count(*)') ? 1 : 0;
    });

    $response = $this->getJson('/tb-orders/_oriel/tab-badges/tb-orders')->assertOk();

    // The archived cancelled order is outside the resource's scope, so it is not counted.
    expect($response->json())->toBe([
        'new' => ['label' => '7', 'color' => 'info'],
        'cancelled' => ['label' => '2', 'color' => 'danger'],
    ])->and($queries)->toBe(2);
});

it('refuses the badge endpoint to a reader viewAny refuses, as the list itself', function (): void {
    Gate::policy(TbOrder::class, TbPolicy::class);
    TbPolicy::$allows = false;

    $this->get('/tb-orders', ['X-Inertia' => 'true'])->assertForbidden();
    $this->getJson('/tb-orders/_oriel/tab-badges/tb-orders')->assertForbidden();

    TbPolicy::$allows = true;

    $this->getJson('/tb-orders/_oriel/tab-badges/tb-orders')->assertOk();
});

it('answers 404 for an unknown table, region, or a table with no lazy badge', function (): void {
    $this->getJson('/tb-orders/_oriel/tab-badges/nope')->assertNotFound();
    $this->getJson('/tb-orders/_oriel/tab-badges/tb-orders/nope')->assertNotFound();
    $this->getJson('/tb/_oriel/tab-badges/orders')->assertNotFound();
});

it('serves a plain page\'s lazy badges through its own endpoint', function (): void {
    TbPage::$table = fn (): Table => tbTable()->tabs(['new' => Tab::make()->badge(fn (Builder $query): int => $query->count())->lazyLoadedBadge()->query(fn (Builder $query) => $query->where('status', 'new'))]);

    expect(tbPage()['tabBadgesUrl'])->toBe('/tb/_oriel/tab-badges/orders');
    $this->getJson('/tb/_oriel/tab-badges/orders')->assertOk()->assertExactJson(['new' => ['label' => '7']]);
});

it('refuses a lazy badge no page endpoint serves', function (): void {
    $table = tbTable()->tabs(['new' => Tab::make()->badge(1)->lazyLoadedBadge()]);

    expect(fn () => $table->toNode())->toThrow(LogicException::class, 'no page endpoint serves it');
});

it('stores the tab in a saved view and restores it', function (): void {
    $table = fn (): Table => tbTable()
        ->savedViews([SavedView::make('fresh', 'Fresh orders')->parameters(['tab' => 'new'])])
        ->saveViewUsing('/views')
        ->savedViewsWithoutAuthorization();

    expect($table()->validateSavedView(Request::create('/views?tab=new', 'POST'))['parameters'])->toBe(['per_page' => '10', 'tab' => 'new']);

    TbPage::$table = $table;
    $props = tbPage('view=fresh');

    expect($props['pagination']['total'])->toBe(7)
        ->and($props['savedViews']['active'])->toBe('fresh')
        ->and($props['savedViews'])->not->toHaveKey('unresolved')
        ->and($props['translations']['savedViewFamilyTab'])->toBe('tab');
});

it('reports a saved view whose tab is no longer declared as drifted', function (): void {
    TbPage::$table = fn (): Table => tbTable()
        ->savedViews([SavedView::make('gone', 'Gone')->parameters(['tab' => 'shipped'])])
        ->saveViewUsing('/views')
        ->savedViewsWithoutAuthorization();

    expect(tbPage('view=gone')['savedViews']['unresolved'])->toBe(['tab']);
});

it('refuses a bare tab key shared with a Tabs layout persisting its tab under "tab"', function (): void {
    $layout = Tabs::make('Sections')->persistTabInQueryString()->tabs([Tab::make('One')->schema([TextInput::make('a')])]);
    TbPage::$table = fn (): Component => Stack::make()->schema([$layout, tbTable()]);

    $this->withoutExceptionHandling();
    expect(fn () => $this->get('/tb', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1']))->toThrow(LogicException::class, 'bare "tab" query parameter');

    // Positive controls: a namespaced table, or a layout under another key, draws.
    TbPage::$table = fn (): Component => Stack::make()->schema([$layout, tbTable()->queryStringIdentifier('orders')]);
    $this->get('/tb', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk();

    $other = Tabs::make('Sections')->persistTabInQueryString('section')->tabs([Tab::make('One')->schema([TextInput::make('a')])]);
    TbPage::$table = fn (): Component => Stack::make()->schema([$other, tbTable()]);
    $this->get('/tb', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk();
});

it('sends nothing new for a table without tabs', function (): void {
    TbPage::$table = fn (): Table => tbTable()->tabs([]);
    $props = tbPage('tab=new');

    expect($props)->not->toHaveKeys(['tabs', 'tabBadgesUrl'])
        ->and($props['translations'])->not->toHaveKey('tabsLabel')
        ->and($props['pagination']['total'])->toBe(11);

    // Positive control.
    expect(tbList())->toHaveKey('tabs')->and(tbList()['translations']['tabsLabel'])->toBe('Filter records');
});

it('refuses a table tab with a schema, a records() array with tabs, a query() on the empty key, and an undeclared default', function (): void {
    $base = fn (): Table => Table::make('t')->query(TbOrder::query())->columns([TextColumn::make('number')]);

    expect(fn () => $base()->tabs(['a' => Tab::make('A')->schema([TextInput::make('x')])])->toNode())->toThrow(LogicException::class, 'has a schema()')
        ->and(fn () => Table::make('t')->columns([TextColumn::make('number')])->records([['number' => '1']])->tabs(['a' => Tab::make('A')])->toNode())->toThrow(LogicException::class, 'records() array')
        ->and(fn () => $base()->tabs([null => Tab::make('All')->query(fn (Builder $query) => $query)])->toNode())->toThrow(LogicException::class, 'empty-key tab')
        ->and(fn () => $base()->tabs(['a' => Tab::make('A')])->defaultTab('b')->toNode())->toThrow(InvalidArgumentException::class, 'is not one of its tabs()');
});

it('refuses a table tab\'s query() and lazy badge inside a Tabs layout', function (string $method): void {
    $tab = Tab::make('One')->schema([TextInput::make('a')]);
    $tab = $method === 'query' ? $tab->query(fn (Builder $query) => $query) : $tab->lazyLoadedBadge();

    expect(fn () => Tabs::make('Sections')->tabs([$tab])->toNode())->toThrow(LogicException::class, 'inside a Tabs layout');
})->with(['query', 'lazy']);

it('withholds a hidden tab\'s lazy badge from the endpoint, as v5 asks only the visible tabs', function (): void {
    TbPage::$table = fn (): Table => tbTable()->tabs([
        'new' => Tab::make()->badge(fn (Builder $query): int => $query->count())->lazyLoadedBadge()->query(fn (Builder $query) => $query->where('status', 'new')),
        'secret' => Tab::make()->hidden()->badge(fn (Builder $query): int => $query->count())->lazyLoadedBadge()->query(fn (Builder $query) => $query->where('status', 'cancelled')),
    ]);

    $this->getJson('/tb/_oriel/tab-badges/orders')->assertOk()->assertExactJson(['new' => ['label' => '7']]);
});

it('hands a badge colour closure the badge, as v5\'s getBadgeColor($badge)', function (): void {
    $tab = fn (): Tab => Tab::make()->badge(fn (Builder $query): int => $query->count())->badgeColor(fn (string $badge): string => $badge === '7' ? 'warning' : 'gray')->query(fn (Builder $query) => $query->where('status', 'new'));

    TbPage::$table = fn (): Table => tbTable()->tabs(['new' => $tab()]);
    expect((array) tbPage()['tabs'][0]['badge'])->toBe(['label' => '7', 'color' => 'warning']);

    TbPage::$table = fn (): Table => tbTable()->tabs(['new' => $tab()->lazyLoadedBadge()]);
    $this->getJson('/tb/_oriel/tab-badges/orders')->assertOk()->assertExactJson(['new' => ['label' => '7', 'color' => 'warning']]);
});

it('reads a tampered tab as a key no tab declares, and a table without tabs ignores the parameter', function (): void {
    $props = tbList('tab[]=cancelled');

    expect($props['pagination']['total'])->toBe(10)
        ->and(array_filter(array_column($props['tabs'], 'active')))->toBe([])
        ->and(tbList('tab[a]=new')['pagination']['total'])->toBe(10);

    // A hidden tab still narrows when named, as v5's modifyQueryWithActiveTab() reads every declared tab.
    TbPage::$table = fn (): Table => tbTable()->tabs([null => Tab::make('All'), 'new' => Tab::make()->hidden()->query(fn (Builder $query) => $query->where('status', 'new'))]);
    expect(tbPage('tab=new')['pagination']['total'])->toBe(7)
        ->and(array_column(tbPage('tab=new')['tabs'], 'key'))->toBe(['']);

    // Positive control beside the array: a string key narrows.
    expect(tbList('tab=cancelled')['pagination']['total'])->toBe(2);
});

it('holds selectedQuery() in all mode to the tab when the table keeps the selection across filters', function (): void {
    $request = Request::create('/x?tab=new', 'POST', ['mode' => 'all', 'deselected' => ['2']]);

    expect(tbTable()->deselectAllRecordsWhenFiltered(false)->selectedQuery($request)?->pluck('number')->all())->toBe(['N1', 'N3', 'N4', 'N5', 'N6', 'N7']);
});

class TbGuardedPage extends TbPage
{
    public static bool $access = true;

    public static bool $authorized = true;

    public static function canAccess(): bool
    {
        return static::$access;
    }

    protected function authorizeAccess(): void
    {
        abort_unless(static::$authorized, 403);
    }
}

it('refuses a plain page\'s badge endpoint to a reader the page refuses, by canAccess() and by authorizeAccess()', function (): void {
    Page::route('tb-guarded', TbGuardedPage::class);
    TbPage::$table = fn (): Table => tbTable()->tabs(['new' => Tab::make()->badge(fn (Builder $query): int => $query->count())->lazyLoadedBadge()->query(fn (Builder $query) => $query->where('status', 'new'))]);

    $this->getJson('/tb-guarded/_oriel/tab-badges/orders')->assertOk();

    TbGuardedPage::$access = false;
    $this->getJson('/tb-guarded/_oriel/tab-badges/orders')->assertForbidden();

    TbGuardedPage::$access = true;
    TbGuardedPage::$authorized = false;
    $this->getJson('/tb-guarded/_oriel/tab-badges/orders')->assertForbidden();
    TbGuardedPage::$authorized = true;
});

it('carries a badge tooltip beside the badge, a closure receiving the badge, and nothing without a badge', function (): void {
    $tab = fn (): Tab => Tab::make()->badge(fn (Builder $query): int => $query->count())->badgeTooltip(fn (string $badge): string => "{$badge} new orders")->query(fn (Builder $query) => $query->where('status', 'new'));

    TbPage::$table = fn (): Table => tbTable()->tabs(['new' => $tab()]);
    expect((array) tbPage()['tabs'][0]['badge'])->toBe(['label' => '7', 'tooltip' => '7 new orders']);

    TbPage::$table = fn (): Table => tbTable()->tabs(['new' => $tab()->lazyLoadedBadge()]);
    $this->getJson('/tb/_oriel/tab-badges/orders')->assertOk()->assertExactJson(['new' => ['label' => '7', 'tooltip' => '7 new orders']]);

    expect(Tab::make('Bare')->badgeTooltip('x')->tableTabProps('t', null))->not->toHaveKey('badge');
});

it('draws a layout tab\'s badge tooltip on the tab node', function (): void {
    $props = Tab::make('Mail')->badge(3)->badgeTooltip('Unread')->toNode()['props'];

    expect((array) $props['badge'])->toBe(['label' => '3', 'tooltip' => 'Unread']);
});

it('sends a badge icon position only when it is after, takes the enum, a closure and refuses an unknown side', function (): void {
    $badge = fn (Tab $tab): array => (array) $tab->tableTabProps('t', null)['badge'];

    expect($badge(Tab::make('A')->badge(1)->badgeIcon('star')->badgeIconPosition('after')))->toBe(['label' => '1', 'icon' => 'star', 'iconPosition' => 'after'])
        ->and($badge(Tab::make('A')->badge(1)->badgeIcon('star')->badgeIconPosition(IconPosition::After)))->toHaveKey('iconPosition', 'after')
        ->and($badge(Tab::make('A')->badge(1)->badgeIcon('star')->badgeIconPosition(fn (string $badge): string => $badge === '1' ? 'after' : 'before')))->toHaveKey('iconPosition', 'after')
        ->and($badge(Tab::make('A')->badge(1)->badgeIcon('star')->badgeIconPosition('before')))->not->toHaveKey('iconPosition');

    Tab::make('A')->badge(1)->badgeIconPosition('middle')->tableTabProps('t', null);
})->throws(InvalidArgumentException::class, 'badge icon position');
