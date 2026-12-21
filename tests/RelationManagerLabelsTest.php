<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Support\PersistedTableState;

/*
 * The manager's title and model labels are one seam read by every consumer: the table's heading,
 * its empty state, the attach and associate action wording and the bulk notifications' noun.
 * Undeclared, none of them changes (the generic "records" stays).
 */
class LbProject extends Model
{
    protected $table = 'lb_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<LbTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(LbTask::class, 'project_id');
    }
}

class LbTask extends Model
{
    protected $table = 'lb_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

class LbRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['title' => ['required', 'string']];
    }
}

class LbProjectResource extends Resource
{
    protected static ?string $model = LbProject::class;

    protected static ?string $slug = 'lb-projects';

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table->query(LbProject::query())->columns([TextColumn::make('name')]);
    }
}

class LbLabelledResource extends LbProjectResource
{
    protected static ?string $modelLabel = 'venture';

    protected static ?string $slug = 'lb-ventures';
}

class LbPlainManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $storeRequest = LbRequest::class;

    protected static ?string $updateRequest = LbRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')]);
    }
}

class LbLabelledManager extends LbPlainManager
{
    protected static ?string $title = 'Work items';

    protected static ?string $modelLabel = 'work item';

    protected static ?string $pluralModelLabel = 'work items';
}

class LbHeadingManager extends LbPlainManager
{
    protected static ?string $title = 'Work items';

    public function table(Table $table): Table
    {
        return $table->heading('Mine')->columns([TextColumn::make('title')]);
    }
}

beforeEach(function (): void {
    Schema::create('lb_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('lb_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id')->nullable();
        $table->string('title');
    });

    LbProject::insert([['id' => 1, 'name' => 'Apollo']]);
    LbTask::insert([['id' => 10, 'project_id' => 1, 'title' => 'A'], ['id' => 11, 'project_id' => 1, 'title' => 'B']]);

    Route::get('/lb-projects/{record}/edit', fn (): string => '')->name('lb-projects.edit');
    LbPlainManager::routes(LbProjectResource::class);
    LbLabelledManager::routes(LbProjectResource::class, 'lb-labelled');
    Notification::flashed();
});

it('defaults the title to the relationship headline and the labels to the record label', function (): void {
    expect(LbPlainManager::getTitle())->toBe('Tasks')
        ->and(LbPlainManager::getModelLabel())->toBe('task')
        ->and(LbPlainManager::getPluralModelLabel())->toBe('tasks')
        ->and(LbLabelledManager::getTitle())->toBe('Work items')
        ->and(LbLabelledManager::getModelLabel())->toBe('work item')
        ->and(LbLabelledManager::getPluralModelLabel())->toBe('work items');
});

it('draws the declared title as the heading and the plural label in the empty state', function (): void {
    LbTask::query()->delete();
    $props = LbLabelledManager::getTable(LbProject::find(1))->toNode()['props'];

    expect($props['heading'])->toBe('Work items')
        ->and($props['emptyStateHeading'])->toBe('No work items');
});

// v5 names an empty table by its plural model label, "No :model" (HasEmptyState.php:114-119), and a manager's table carries the manager's labels (RelationManager.php:310-311), declared or derived.
it('draws the relationship headline as the heading where no title is declared, and the derived noun in the empty state', function (): void {
    LbTask::query()->delete();
    $props = LbPlainManager::getTable(LbProject::find(1))->toNode()['props'];

    expect($props['heading'])->toBe('Tasks')
        ->and($props['emptyStateHeading'])->toBe('No tasks');
});

// v5's Resource::configureTable() gives the list table the resource's labels (Resource.php:76-77), and a bare table derives them from its query's model, else "record" (HasRecords.php:154-183).
it('names an empty resource table and a bare query table by their model, and a table without one by records', function (): void {
    LbProject::query()->delete();

    expect(LbProjectResource::getTable()->toNode()['props']['emptyStateHeading'])->toBe('No lb projects')
        ->and(LbLabelledResource::getTable()->toNode()['props']['emptyStateHeading'])->toBe('No ventures')
        ->and(Table::make('t')->query(LbTask::query()->whereRaw('1 = 0'))->columns([TextColumn::make('title')])->toNode()['props']['emptyStateHeading'])->toBe('No lb tasks')
        ->and(Table::make('t')->records([])->columns([TextColumn::make('title')])->toNode()['props']['emptyStateHeading'])->toBe('No records')
        ->and(Table::make('t')->records([])->columns([TextColumn::make('title')])->pluralModelLabel('people')->toNode()['props']['emptyStateHeading'])->toBe('No people');
});

// v5's Table::setUp() describes the empty state "Create a :model to get started." only when the table has a `create` action.
it('describes an empty table with a create action as v5 does, and leaves one without it undescribed', function (): void {
    $table = fn (array $header): array => Table::make('t')->query(LbTask::query()->whereRaw('1 = 0'))->columns([TextColumn::make('title')])->headerActions($header)->toNode()['props'];

    expect($table([Action::make('New task')->key('create')->action('/t')])['emptyStateDescription'] ?? null)->toBe('Create a lb task to get started.')
        ->and($table([Action::make('Import')->action('/t')]))->not->toHaveKey('emptyStateDescription');
});

it('lets the author table() override the declared heading, as v5 lets table() override', function (): void {
    expect(LbHeadingManager::getTable(LbProject::find(1))->toNode()['props']['heading'])->toBe('Mine');
});

it('words the attach and associate actions by the model label', function (): void {
    $node = LbLabelledManager::associateAction(LbProjectResource::class, LbProject::find(1))->toNode();

    expect(json_encode($node))->toContain('Associate Work Item')
        ->and(json_encode(LbPlainManager::associateAction(LbProjectResource::class, LbProject::find(1))->toNode()))->toContain('Associate Task');
});

it('heads the associate modal with the title case model label, as v5 does', function (): void {
    expect(LbLabelledManager::associateAction(LbProjectResource::class, LbProject::find(1))->toNode()['props']['modal']->heading)->toBe('Associate Work Item');
});

it('counts a bulk delete in the declared noun, singular for one and plural for many', function (): void {
    $this->post('/lb-labelled/1/tasks/bulk-destroy', ['mode' => 'explicit', 'records' => ['10', '11']])->assertRedirect();
    expect(array_column(Notification::flashed(), 'title'))->toContain('Deleted 2 work items');

    LbTask::insert([['id' => 12, 'project_id' => 1, 'title' => 'C']]);
    $this->post('/lb-labelled/1/tasks/bulk-destroy', ['mode' => 'explicit', 'records' => ['12']])->assertRedirect();
    expect(array_column(Notification::flashed(), 'title'))->toContain('Deleted 1 work item');
});

it('keeps the generic records wording where no label is declared', function (): void {
    $this->post('/lb-projects/1/tasks/bulk-destroy', ['mode' => 'explicit', 'records' => ['10', '11']])->assertRedirect();

    expect(array_column(Notification::flashed(), 'title'))->toBe(['Deleted 2 records']);
});

class LbRememberingManager extends LbPlainManager
{
    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')->sortable()])->persistSortInSession();
    }
}

// A manager's table is built in a region fetch, so it restores silently, keyed by the owner's page path, under the manager's own namespace.
it('remembers a manager table per owner and restores it silently inside the region fetch', function (): void {
    LbProject::insert([['id' => 2, 'name' => 'Zephyr']]);

    $visit = function (int $owner, string $query) {
        $request = Request::create("/lb-projects/{$owner}/edit?{$query}", 'GET', server: ['HTTP_X_INERTIA_PARTIAL_COMPONENT' => 'OrielPage']);
        $request->setLaravelSession(app('session.store'));
        $table = LbRememberingManager::getTable(LbProject::find($owner));
        PersistedTableState::apply($request, [$table], static fn (): bool => true);

        return $table->toNode()['props']['restoredQuery'] ?? null;
    };

    $identifier = LbRememberingManager::getQueryStringIdentifier();

    expect($visit(1, http_build_query([$identifier => ['sort' => '-title']])))->toBeNull()
        ->and($visit(2, ''))->toBeNull()
        ->and($visit(1, ''))->toBe(["{$identifier}[sort]" => '-title']);
});
