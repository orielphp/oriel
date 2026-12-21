<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\CreateRecord;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Stat;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Entries\TextEntry;

/**
 * The page header and widget hooks on the four generic resource pages, under v5's names, composed
 * from shipped nodes inside content().
 */
class HeaderTestItem extends Model
{
    protected $table = 'header_test_items';

    protected $guarded = [];

    public $timestamps = false;
}

class HeaderTestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['required']];
    }
}

class HeaderTestItemResource extends Resource
{
    protected static ?string $model = HeaderTestItem::class;

    protected static ?string $storeRequest = HeaderTestRequest::class;

    protected static ?string $updateRequest = HeaderTestRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(HeaderTestItem::query())->columns([TextColumn::make('name')]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([TextEntry::make('name')]);
    }
}

/** Declares its own toolbar, which must not suppress Create. */
class HeaderTestToolbarResource extends Resource
{
    protected static ?string $model = HeaderTestItem::class;

    protected static ?string $slug = 'toolbar-items';

    protected static ?string $storeRequest = HeaderTestRequest::class;

    protected static ?string $updateRequest = HeaderTestRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->query(HeaderTestItem::query())
            ->columns([TextColumn::make('name')])
            ->toolbarActions([Action::make('Export')->url('/export')]);
    }
}

class HeaderTestNoActionsList extends ListRecords
{
    protected function getHeaderActions(): array
    {
        return [];
    }
}

class HeaderTestDressedList extends ListRecords
{
    protected ?string $heading = 'All the items';

    protected ?string $subheading = 'Everything on record.';

    /** @return array<Component> */
    protected function getHeaderWidgets(): array
    {
        return [Stat::make('Items', 3)->lazyLoaded(false)];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 3;
    }

    /** @return array<Component> */
    protected function getFooterWidgets(): array
    {
        return [Stat::make('Archived', 1)->lazyLoaded(false), Stat::make('Drafts', 2)->lazyLoaded(false)];
    }
}

class HeaderTestRecordView extends ViewRecord
{
    /** @return array<Component> */
    protected function getHeaderWidgets(): array
    {
        return [Stat::make('Name', (string) $this->getRecord()->getAttribute('name'))->lazyLoaded(false)];
    }
}

/** Everything hidden: v5 hides a band whose widgets are all hidden. */
class HeaderTestHiddenList extends ListRecords
{
    protected function getHeaderActions(): array
    {
        return [Action::make('Secret')->url('/secret')->hidden()];
    }

    /** @return array<Component> */
    protected function getHeaderWidgets(): array
    {
        return [Stat::make('Hidden', 1)->visible(false)];
    }

    /** @return array<Component> */
    protected function getFooterWidgets(): array
    {
        return [Stat::make('Shown', 2)->lazyLoaded(false), Stat::make('Hidden too', 3)->hidden()->lazyLoaded(false)];
    }
}

class HeaderTestHiddenResource extends Resource
{
    protected static ?string $model = HeaderTestItem::class;

    protected static ?string $slug = 'hidden-items';

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table->query(HeaderTestItem::query())->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => HeaderTestHiddenList::class];
    }
}

class HeaderTestEditWithActions extends EditRecord
{
    protected function getHeaderActions(): array
    {
        return [Action::make('Preview')->url('/preview')];
    }
}

class HeaderTestDressedResource extends Resource
{
    protected static ?string $model = HeaderTestItem::class;

    protected static ?string $slug = 'dressed-items';

    protected static ?string $storeRequest = HeaderTestRequest::class;

    protected static ?string $updateRequest = HeaderTestRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(HeaderTestItem::query())->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => HeaderTestDressedList::class,
            'create' => CreateRecord::class,
            'view' => HeaderTestRecordView::class,
            'edit' => HeaderTestEditWithActions::class,
        ];
    }
}

class HeaderTestBareResource extends Resource
{
    protected static ?string $model = HeaderTestItem::class;

    protected static ?string $slug = 'bare-items';

    protected static ?string $storeRequest = HeaderTestRequest::class;

    protected static ?string $updateRequest = HeaderTestRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(HeaderTestItem::query())->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => HeaderTestNoActionsList::class, 'create' => CreateRecord::class];
    }
}

class HeaderTestIndexOnlyResource extends Resource
{
    protected static ?string $model = HeaderTestItem::class;

    protected static ?string $slug = 'index-only-items';

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table->query(HeaderTestItem::query())->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRecords::class];
    }
}

beforeEach(function () {
    Schema::create('header_test_items', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    HeaderTestItemResource::routes();
    HeaderTestToolbarResource::routes();
    HeaderTestDressedResource::routes();
    HeaderTestBareResource::routes();
    HeaderTestIndexOnlyResource::routes();
    HeaderTestHiddenResource::routes();
});

afterEach(function () {
    Schema::dropIfExists('header_test_items');
});

/** @return list<array<string, mixed>> The page's top-level children. */
function headerPageChildren(string $url): array
{
    $response = test()->get($url, ['X-Inertia' => 'true']);
    $response->assertOk();

    return json_decode($response->getContent(), associative: true, flags: JSON_THROW_ON_ERROR)['props']['envelope']['schema']['children'];
}

/**
 * v5's header row: the title group and the actions beside it, stacked below `sm` and a row from
 * it.
 *
 * @param  array<string, mixed>  $header
 * @return array<string, mixed> The actions group.
 */
function headerActionsGroup(array $header): array
{
    expect($header['type'])->toBe('flex')
        ->and($header['props'])->toBe(['from' => 'sm'])
        ->and($header['children'])->toHaveCount(2);

    $actions = $header['children'][1];

    // v5's header actions are its `.fi-ac` row, which wraps.
    expect($actions['type'])->toBe('flex')
        ->and($actions['props'])->toBe(['grow' => false, 'wrap' => true])
        ->and(array_column(array_column($actions['children'], 'props'), 'grow'))->toBe(array_fill(0, count($actions['children']), false));

    return $actions;
}

it('draws the list page Create action beside the heading, not on the table toolbar', function () {
    [$header, $table] = headerPageChildren('/header-test-items');

    $actions = headerActionsGroup($header);

    expect($header['children'][0])->toBe(['type' => 'heading', 'props' => ['content' => 'Header Test Items', 'level' => 1]])
        ->and($actions['children'])->toHaveCount(1)
        ->and($actions['children'][0]['props'])->toBe(['label' => 'New header test item', 'url' => '/header-test-items/create', 'grow' => false])
        ->and($table['type'])->toBe('table')
        ->and($table['props'])->not->toHaveKey('toolbarActions');
});

it('keeps the header Create when the table declares its own toolbar actions', function () {
    [$header, $table] = headerPageChildren('/toolbar-items');

    expect(headerActionsGroup($header)['children'][0]['props']['url'])->toBe('/toolbar-items/create')
        ->and(array_column(array_column($table['props']['toolbarActions'], 'props'), 'label'))->toBe(['Export']);
});

it('draws a bare heading when getHeaderActions() returns nothing', function () {
    [$header, $table] = headerPageChildren('/bare-items');

    expect($header)->toBe(['type' => 'heading', 'props' => ['content' => 'Header Test Items', 'level' => 1]])
        ->and($table['type'])->toBe('table')
        ->and($table['props'])->not->toHaveKey('toolbarActions');
});

it('offers no Create on a resource without a create page', function () {
    [$header] = headerPageChildren('/index-only-items');

    expect($header)->toBe(['type' => 'heading', 'props' => ['content' => 'Header Test Items', 'level' => 1]]);
});

it('draws the view page Edit action beside the heading', function () {
    $item = HeaderTestItem::create(['name' => 'Ada']);

    $children = headerPageChildren("/header-test-items/{$item->id}");

    expect($children)->toHaveCount(2)
        ->and(headerActionsGroup($children[0])['children'][0]['props'])->toBe(['label' => 'Edit', 'url' => "/header-test-items/{$item->id}/edit", 'grow' => false])
        ->and($children[1]['type'])->toBe('infolist');
});

it('keeps the create and edit headers a bare heading, the form second', function () {
    $item = HeaderTestItem::create(['name' => 'Ada']);

    foreach (['/header-test-items/create' => 'Create Header Test Item', "/header-test-items/{$item->id}/edit" => 'Edit Header Test Item'] as $url => $title) {
        $children = headerPageChildren($url);

        expect($children)->toHaveCount(2)
            ->and($children[0])->toBe(['type' => 'heading', 'props' => ['content' => $title, 'level' => 1]])
            ->and($children[1]['type'])->toBe('form');
    }
});

it('draws an edit page header action the author declares', function () {
    $item = HeaderTestItem::create(['name' => 'Ada']);

    [$header, $form] = headerPageChildren("/dressed-items/{$item->id}/edit");

    expect(headerActionsGroup($header)['children'][0]['props'])->toBe(['label' => 'Preview', 'url' => '/preview', 'grow' => false])
        ->and($form['type'])->toBe('form');
});

it('groups the subheading under the heading and places the widget bands around the body', function () {
    $children = headerPageChildren('/dressed-items');

    expect(array_column($children, 'type'))->toBe(['flex', 'grid', 'table', 'grid']);

    $title = $children[0]['children'][0];

    expect($title)->toBe([
        'type' => 'stack',
        'props' => ['gap' => 2],
        'children' => [
            ['type' => 'heading', 'props' => ['content' => 'All the items', 'level' => 1]],
            ['type' => 'text', 'props' => ['content' => 'Everything on record.', 'color' => 'gray', 'size' => 'lg']],
        ],
    ])
        ->and(headerActionsGroup($children[0])['children'][0]['props']['url'])->toBe('/dressed-items/create')
        ->and($children[1]['props']['columns'])->toBe(3)
        ->and(array_column(array_column($children[1]['children'], 'props'), 'label'))->toBe(['Items'])
        ->and($children[3]['props'] ?? [])->not->toHaveKey('columns')
        ->and(array_column(array_column($children[3]['children'], 'props'), 'label'))->toBe(['Archived', 'Drafts']);
});

it('keeps the browser title apart from a heading the page overrides', function () {
    $response = test()->get('/dressed-items', ['X-Inertia' => 'true']);

    expect($response->json('props.title'))->toBe('Header Test Items');
});

it('hands a view page widget the page record', function () {
    $item = HeaderTestItem::create(['name' => 'Grace']);

    $children = headerPageChildren("/dressed-items/{$item->id}");

    // No infolist() declared, so the resource's form() is drawn disabled below the header.
    expect(array_column($children, 'type'))->toBe(['flex', 'grid', 'form'])
        ->and($children[1]['children'][0]['props']['value'])->toBe('Grace');
});

// Values aside, the page emits the fixture's header, so the fixture cannot drift from the page's
// real output.
it('emits the header row the view-record fixture pins', function () {
    $item = HeaderTestItem::create(['name' => 'Ada']);

    $real = headerPageChildren("/header-test-items/{$item->id}")[0];

    $fixture = json_decode((string) file_get_contents(__DIR__.'/../fixtures/pages/view-record.json'), associative: true, flags: JSON_THROW_ON_ERROR)['schema']['children'][0];
    $fixture['children'][0]['props']['content'] = 'View Header Test Item';
    $fixture['children'][1]['children'][0]['props']['url'] = "/header-test-items/{$item->id}/edit";

    expect($real)->toBe($fixture);
});

// Laravel keeps one controller instance per route (Route::getController()), so a page that caches
// its record on itself would serve the first request's record to every later request on that route
// in the same app: feature tests, and Pest's in-process browser server.
it('resolves the record per request when the route reuses the page instance', function () {
    $first = HeaderTestItem::create(['name' => 'Ada']);
    $second = HeaderTestItem::create(['name' => 'Grace']);

    foreach (['', '/edit'] as $suffix) {
        test()->get("/dressed-items/{$first->id}{$suffix}", ['X-Inertia' => 'true'])->assertOk();

        $again = json_encode(test()->get("/dressed-items/{$second->id}{$suffix}", ['X-Inertia' => 'true'])->json('props.envelope'), JSON_THROW_ON_ERROR);

        expect($again)->toContain('Grace')->not->toContain('Ada');
    }
});

// Bare grids and an empty action group would each add a gap to the page. A band decides from what
// it will draw.
it('draws no band or action group for widgets and actions that are all hidden', function () {
    $children = headerPageChildren('/hidden-items');

    expect(array_column($children, 'type'))->toBe(['heading', 'table', 'grid'])
        ->and(array_column(array_column($children[2]['children'], 'props'), 'label'))->toBe(['Shown']);
});
