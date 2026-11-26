<?php

declare(strict_types=1);

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\CreateRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TagsInput;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

class ResourceTestProject extends Model
{
    protected $table = 'resource_test_projects';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = [
        'tags' => 'array',
        'due_date' => 'date:Y-m-d',
    ];
}

class ResourceTestStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2'],
            'status' => ['required', 'in:active,done'],
            'tags' => ['array'],
        ];
    }
}

class ResourceTestUpdateRequest extends ResourceTestStoreRequest {}

class TestProjectResource extends Resource
{
    protected static ?string $model = ResourceTestProject::class;

    protected static ?string $storeRequest = ResourceTestStoreRequest::class;

    protected static ?string $updateRequest = ResourceTestUpdateRequest::class;

    /** @var list<string> */
    public static array $hookLog = [];

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name'),
            Select::make('status')->options(['active' => 'Active', 'done' => 'Done'])->default(fn (): string => 'active'),
            TagsInput::make('tags'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->query(ResourceTestProject::query())
            ->columns([TextColumn::make('name')]);
    }

    public static function mutateFormDataBeforeCreate(array $data): array
    {
        static::$hookLog[] = 'mutateFormDataBeforeCreate';

        return parent::mutateFormDataBeforeCreate($data);
    }

    public static function handleRecordCreation(array $data): Model
    {
        static::$hookLog[] = 'handleRecordCreation';

        return parent::handleRecordCreation($data);
    }

    public static function mutateFormDataBeforeSave(array $data): array
    {
        static::$hookLog[] = 'mutateFormDataBeforeSave';

        return parent::mutateFormDataBeforeSave($data);
    }

    public static function handleRecordUpdate(Model $record, array $data): Model
    {
        static::$hookLog[] = 'handleRecordUpdate';

        return parent::handleRecordUpdate($record, $data);
    }
}

class ResourceTestSingleCreate extends CreateRecord
{
    protected static bool $canCreateAnother = false;
}

/** v5's `$canCreateAnother = false`: the create page draws no second submit and ignores a forged one. */
class ResourceTestSingleCreateResource extends TestProjectResource
{
    protected static ?string $slug = 'single-projects';

    public static function getPages(): array
    {
        return [...parent::getPages(), 'create' => ResourceTestSingleCreate::class];
    }
}

class ResourceTestNoModelResource extends Resource
{
    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table;
    }
}

class ResourceTestNoRequestsResource extends Resource
{
    protected static ?string $model = ResourceTestProject::class;

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table;
    }
}

/**
 * An index-only "modal editing" resource. getPages() keeps only index, so routes() registers a
 * single route and requires no FormRequest classes; its mutations are the app's own routes. The
 * table declares its own recordUrl and toolbarActions, so the list defaults defer.
 */
class ResourceTestModalResource extends Resource
{
    protected static ?string $model = ResourceTestProject::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->query(ResourceTestProject::query())
            ->columns([TextColumn::make('name')])
            ->recordUrl(fn (ResourceTestProject $record): string => "/audit/{$record->id}")
            ->toolbarActions([
                Action::make('New thing')->action('/things'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRecords::class];
    }
}

beforeEach(function () {
    Schema::create('resource_test_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('status')->default('active');
        $table->json('tags')->nullable();
        $table->date('due_date')->nullable();
    });

    TestProjectResource::$hookLog = [];
    TestProjectResource::routes();
});

afterEach(function () {
    Schema::dropIfExists('resource_test_projects');
});

/** @return array<string, mixed> The decoded Inertia page payload. */
function resourcePage(string $url): array
{
    $response = test()->get($url, ['X-Inertia' => 'true']);
    $response->assertOk();

    return json_decode($response->getContent(), associative: true, flags: JSON_THROW_ON_ERROR);
}

/** @return array<string, mixed>|null The first node of $type, depth-first. */
function resourceFindNode(array $node, string $type): ?array
{
    if (($node['type'] ?? null) === $type) {
        return $node;
    }

    foreach ($node['children'] ?? [] as $child) {
        $found = resourceFindNode($child, $type);

        if ($found !== null) {
            return $found;
        }
    }

    return null;
}

it('derives slug and labels per the v5 rules', function () {
    expect(TestProjectResource::getSlug())->toBe('test-projects')
        ->and(TestProjectResource::getModelLabel())->toBe('resource test project')
        ->and(TestProjectResource::getPluralModelLabel())->toBe('resource test projects');
});

it('registers the six named routes with the resource route default', function () {
    // Routes registered after boot need the name lookup refreshed before
    // Route::has() sees them; a real app's routes file registers before any
    // lookup, so this is test-ceremony only.
    Route::getRoutes()->refreshNameLookups();

    foreach (['index', 'create', 'store', 'edit', 'update', 'destroy'] as $name) {
        expect(Route::has("test-projects.{$name}"))->toBeTrue();
    }

    $index = Route::getRoutes()->getByName('test-projects.index');

    expect($index->uri())->toBe('test-projects')
        ->and($index->defaults)->toBe(['resource' => TestProjectResource::class])
        ->and(Route::getRoutes()->getByName('test-projects.edit')->uri())->toBe('test-projects/{record}/edit')
        ->and(Route::getRoutes()->getByName('test-projects.update')->methods())->toContain('PUT')
        ->and(Route::getRoutes()->getByName('test-projects.destroy')->methods())->toContain('DELETE')
        ->and(Route::getRoutes()->getByName('test-projects.columns')->uri())->toBe('test-projects/_oriel/columns/{orielTable}/{orielRegion?}')
        ->and(Route::getRoutes()->getByName('test-projects.columns')->getActionName())->toBe(ListRecords::class.'@persistColumns');
});

it('builds page urls through getUrl and rejects an unknown page name', function () {
    $project = ResourceTestProject::create(['name' => 'Alpha']);

    expect(TestProjectResource::getUrl())->toBe('/test-projects')
        ->and(TestProjectResource::getUrl('create'))->toBe('/test-projects/create')
        ->and(TestProjectResource::getUrl('edit', ['record' => $project]))->toBe("/test-projects/{$project->id}/edit");

    expect(fn () => TestProjectResource::getUrl('store'))
        ->toThrow(InvalidArgumentException::class, 'Unknown resource page "store"');
});

it('guards a missing $model and missing FormRequest classes', function () {
    expect(fn () => ResourceTestNoModelResource::getModel())
        ->toThrow(RuntimeException::class, 'must define a static $model property')
        ->and(fn () => ResourceTestNoRequestsResource::routes())
        ->toThrow(RuntimeException::class, 'must define a static $storeRequest');
});

// Rows link to the view page when the resource registers one, matching v5's ['view', 'edit']
// chain, and the Create action sits in the page header beside the heading.
it('serves the list page with the derived title, the auto record url, and the default create action', function () {
    $project = ResourceTestProject::create(['name' => 'Alpha']);

    $page = resourcePage('/test-projects');

    expect($page['props']['title'])->toBe('Resource Test Projects');

    $schema = $page['props']['envelope']['schema'];
    $table = resourceFindNode($schema, 'table');
    $create = resourceFindNode($schema['children'][0], 'action');

    expect(resourceFindNode($schema, 'heading')['props']['content'])->toBe('Resource Test Projects')
        ->and($table['props']['rows'][0]['_url'])->toBe("/test-projects/{$project->id}")
        ->and($create['props']['label'])->toBe('New resource test project')
        ->and($create['props']['url'])->toBe('/test-projects/create')
        ->and($table['props'])->not->toHaveKey('toolbarActions');
});

it('serves the create page with a pre-configured form and evaluating closure defaults', function () {
    $page = resourcePage('/test-projects/create');

    expect($page['props']['title'])->toBe('Create resource test project');

    $form = resourceFindNode($page['props']['envelope']['schema'], 'form');

    expect($form['props']['action'])->toBe('/test-projects')
        ->and($form['props'])->not->toHaveKey('method')
        ->and($form['props']['submitLabel'])->toBe('Create');

    $status = resourceFindNode($form, 'select');

    expect($status['props']['default'])->toBe('active');
});

it('serves the edit page filled from the record, compound-aware', function () {
    $project = ResourceTestProject::create([
        'name' => 'Alpha',
        'status' => 'done',
        'tags' => ['sdui', 'laravel'],
        'due_date' => '2026-08-01',
    ]);

    $page = resourcePage("/test-projects/{$project->id}/edit");

    expect($page['props']['title'])->toBe('Edit resource test project');

    $form = resourceFindNode($page['props']['envelope']['schema'], 'form');

    expect($form['props']['action'])->toBe("/test-projects/{$project->id}")
        ->and($form['props']['method'])->toBe('put')
        ->and($form['props']['submitLabel'])->toBe('Save changes')
        ->and(resourceFindNode($form, 'text-input')['props']['default'])->toBe('Alpha')
        ->and(resourceFindNode($form, 'select')['props']['default'])->toBe('done')
        ->and(resourceFindNode($form, 'tags-input')['props']['default'])->toBe(['sdui', 'laravel']);
});

it('404s on a missing record through resolveRecord', function () {
    test()->get('/test-projects/999/edit', ['X-Inertia' => 'true'])->assertNotFound();
});

it('stores through the FormRequest with the v5 hook order and redirects to the view page', function () {
    $response = test()->post('/test-projects', [
        'name' => 'Beta',
        'status' => 'active',
        'tags' => ['one'],
    ]);

    $project = ResourceTestProject::query()->firstOrFail();

    $response->assertRedirect("/test-projects/{$project->id}");
    $response->assertSessionHas('oriel::notifications');

    expect($project->name)->toBe('Beta')
        ->and($project->tags)->toBe(['one'])
        ->and(TestProjectResource::$hookLog)->toBe(['mutateFormDataBeforeCreate', 'handleRecordCreation']);
});

it('rejects an invalid store through the FormRequest and creates nothing', function () {
    $response = test()->from('/test-projects/create')->post('/test-projects', [
        'name' => 'B',
        'status' => 'bogus',
    ]);

    $response->assertRedirect('/test-projects/create');
    $response->assertSessionHasErrors(['name', 'status']);

    expect(ResourceTestProject::query()->count())->toBe(0)
        ->and(TestProjectResource::$hookLog)->toBe([]);
});

it('updates through the FormRequest with the v5 hook order and stays on the edit page', function () {
    $project = ResourceTestProject::create(['name' => 'Alpha', 'status' => 'active']);

    $response = test()->put("/test-projects/{$project->id}", [
        'name' => 'Alpha Prime',
        'status' => 'done',
    ]);

    $response->assertRedirect("/test-projects/{$project->id}/edit");
    $response->assertSessionHas('oriel::notifications');

    expect($project->refresh()->name)->toBe('Alpha Prime')
        ->and(TestProjectResource::$hookLog)->toBe(['mutateFormDataBeforeSave', 'handleRecordUpdate']);
});

it('destroys the record and redirects to index', function () {
    $project = ResourceTestProject::create(['name' => 'Alpha']);

    $response = test()->delete("/test-projects/{$project->id}");

    $response->assertRedirect('/test-projects');
    $response->assertSessionHas('oriel::notifications');

    expect(ResourceTestProject::query()->count())->toBe(0);
});

it('registers only the index route for an index-only resource and skips the FormRequest guard', function () {
    // No $storeRequest/$updateRequest on the class: registration must not demand them when no
    // mutation route is being bound.
    ResourceTestModalResource::routes('modal-things');
    Route::getRoutes()->refreshNameLookups();

    expect(Route::has('resource-test-modals.index'))->toBeTrue();

    foreach (['create', 'store', 'edit', 'update', 'destroy'] as $name) {
        expect(Route::has("resource-test-modals.{$name}"))->toBeFalse();
    }
});

it('rejects getUrl for a page the resource suppressed', function () {
    ResourceTestModalResource::routes('modal-things');
    Route::getRoutes()->refreshNameLookups();

    expect(ResourceTestModalResource::getUrl())->toBe('/modal-things');

    expect(fn () => ResourceTestModalResource::getUrl('edit'))
        ->toThrow(InvalidArgumentException::class, 'known pages are "index"');
});

it('refuses to register a resource whose getPages() dropped index', function () {
    $resource = new class extends Resource
    {
        public static function form(Form $form): Form
        {
            return $form;
        }

        public static function table(Table $table): Table
        {
            return $table;
        }

        public static function getPages(): array
        {
            return [];
        }
    };

    expect(fn () => $resource::routes())
        ->toThrow(RuntimeException::class, 'must keep an "index" page');
});

it('defers the list record url to an explicit recordUrl and serves the declared toolbar as is (M2)', function () {
    ResourceTestModalResource::routes('modal-things');
    $record = ResourceTestProject::create(['name' => 'Alpha']);

    $page = resourcePage('/modal-things');
    $table = resourceFindNode($page['props']['envelope']['schema'], 'table');

    expect($table['props']['rows'][0]['_url'])->toBe("/audit/{$record->id}")
        ->and($table['props']['toolbarActions'])->toHaveCount(1)
        ->and($table['props']['toolbarActions'][0]['props']['label'])->toBe('New thing');
});

it('exposes the configured list table through getTable for the shared-table pattern (M3)', function () {
    $node = ResourceTestModalResource::getTable()->toNode();

    expect($node['props']['id'])->toBe('resource-test-modals')
        ->and($node['props']['columns'][0])->toBe(['key' => 'name', 'label' => 'Name']);
});

it('lets an author suppress the default record url explicitly', function () {
    $table = Table::make('suppressed')
        ->query(ResourceTestProject::query())
        ->columns([TextColumn::make('name')])
        ->recordUrl(null)
        ->toolbarActions([]);

    $table->defaultRecordUrl('/nope/{key}');

    ResourceTestProject::create(['name' => 'Alpha']);

    $props = $table->toNode()['props'];

    expect($props['rows'][0])->not->toHaveKey('_url')
        ->and($props)->not->toHaveKey('toolbarActions');
});

it('draws Create & create another and Cancel on the create page, and Cancel on the edit page, as v5\'s form actions (ADR-0160)', function () {
    $create = resourceFindNode(resourcePage('/test-projects/create')['props']['envelope']['schema'], 'form');
    $project = ResourceTestProject::create(['name' => 'Alpha', 'status' => 'done']);
    $edit = resourceFindNode(resourcePage("/test-projects/{$project->id}/edit")['props']['envelope']['schema'], 'form');

    expect($create['props'])->toMatchArray(['createAnotherLabel' => 'Create & create another', 'cancelUrl' => '/test-projects', 'cancelLabel' => 'Cancel'])
        ->and($edit['props'])->toMatchArray(['cancelUrl' => '/test-projects', 'cancelLabel' => 'Cancel'])
        ->and($edit['props'])->not->toHaveKey('createAnotherLabel');
});

it('stores and returns to a fresh create page for Create & create another', function () {
    test()->post('/test-projects', ['name' => 'Beta', 'status' => 'active', 'tags' => [], Form::ANOTHER_KEY => true])
        ->assertRedirect('/test-projects/create')
        ->assertSessionHas('oriel::notifications');

    expect(ResourceTestProject::query()->sole()->name)->toBe('Beta');
});

it('draws no create another and ignores a forged one when canCreateAnother() is false, as v5 does', function () {
    ResourceTestSingleCreateResource::routes();

    $create = resourceFindNode(resourcePage('/single-projects/create')['props']['envelope']['schema'], 'form');

    expect($create['props'])->not->toHaveKey('createAnotherLabel')
        ->and($create['props']['cancelUrl'])->toBe('/single-projects');

    $project = test()->post('/single-projects', ['name' => 'Gamma', 'status' => 'active', 'tags' => [], Form::ANOTHER_KEY => true]);

    $project->assertRedirect()->assertRedirectContains('/single-projects/'.ResourceTestProject::query()->sole()->id);
});

it('takes v5\'s disableCreateAnother(), which turns the create page\'s second submit off', function () {
    $page = new class extends CreateRecord
    {
        protected static bool $canCreateAnother = true;
    };

    expect($page->canCreateAnother())->toBeTrue();

    $page::disableCreateAnother();

    expect($page->canCreateAnother())->toBeFalse();
});
