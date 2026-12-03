<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;

/*
 * A nested resource: pages under its parent's URL, every read and write scoped to the parent record
 * the route names. The parent boundary is the trust line: a child under the wrong parent, a parent
 * that does not exist and a parent the reader may not touch each answer before anything of the
 * child is read.
 */
class NrProject extends Model
{
    protected $table = 'nr_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<NrTask, $this> */
    public function nrTasks(): HasMany
    {
        return $this->hasMany(NrTask::class, 'project_id');
    }

    /** @return HasMany<NrTask, $this> */
    public function nrOtherTasks(): HasMany
    {
        return $this->hasMany(NrTask::class, 'other_id');
    }

    /** @return MorphMany<NrComment, $this> */
    public function nrComments(): MorphMany
    {
        return $this->morphMany(NrComment::class, 'commentable');
    }
}

class NrTask extends Model
{
    protected $table = 'nr_tasks';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<NrProject, $this> */
    public function nrProject(): BelongsTo
    {
        return $this->belongsTo(NrProject::class, 'project_id');
    }

    /** @return BelongsTo<NrProject, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(NrProject::class, 'project_id');
    }

    /** @return HasMany<NrSubtask, $this> */
    public function nrSubtasks(): HasMany
    {
        return $this->hasMany(NrSubtask::class, 'task_id');
    }

    /** @return HasMany<NrProject, $this> */
    public function notAnInverse(): HasMany
    {
        return $this->hasMany(NrProject::class, 'id');
    }
}

class NrSubtask extends Model
{
    protected $table = 'nr_subtasks';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<NrNote, $this> */
    public function nrNotes(): HasMany
    {
        return $this->hasMany(NrNote::class, 'subtask_id');
    }

    /** @return BelongsTo<NrProject, $this> */
    public function nrProject(): BelongsTo
    {
        return $this->belongsTo(NrProject::class, 'task_id');
    }

    /** @return BelongsTo<NrTask, $this> */
    public function nrTask(): BelongsTo
    {
        return $this->belongsTo(NrTask::class, 'task_id');
    }
}

class NrNote extends Model
{
    protected $table = 'nr_notes';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<NrSubtask, $this> */
    public function nrSubtask(): BelongsTo
    {
        return $this->belongsTo(NrSubtask::class, 'subtask_id');
    }
}

class NrComment extends Model
{
    protected $table = 'nr_comments';

    protected $guarded = [];

    public $timestamps = false;

    /** @return MorphTo<Model, $this> */
    public function commentable(): MorphTo
    {
        return $this->morphTo();
    }
}

class NrRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['title' => ['required', 'string'], 'project_id' => ['sometimes']];
    }
}

class NrProjectResource extends Resource
{
    protected static ?string $model = NrProject::class;

    protected static ?string $slug = 'nr-projects';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $storeRequest = NrRequest::class;

    protected static ?string $updateRequest = NrRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(NrProject::query())->columns([TextColumn::make('name')]);
    }
}

class NrTaskResource extends Resource
{
    protected static ?string $model = NrTask::class;

    protected static ?string $slug = 'nr-tasks';

    protected static ?string $parentResource = NrProjectResource::class;

    protected static ?string $parentRelationship = 'nrTasks';

    protected static ?string $inverseRelationship = 'nrProject';

    protected static ?string $storeRequest = NrRequest::class;

    protected static ?string $updateRequest = NrRequest::class;

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(NrTask::query())->columns([TextColumn::make('title')]);
    }
}

class NrSubtaskResource extends Resource
{
    protected static ?string $model = NrSubtask::class;

    protected static ?string $slug = 'nr-subtasks';

    protected static ?string $parentResource = NrTaskResource::class;

    protected static ?string $parentRelationship = 'nrSubtasks';

    protected static ?string $inverseRelationship = 'nrTask';

    protected static ?string $storeRequest = NrRequest::class;

    protected static ?string $updateRequest = NrRequest::class;

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(NrSubtask::query())->columns([TextColumn::make('title')]);
    }
}

class NrUnscopedTaskResource extends NrTaskResource
{
    protected static ?string $slug = 'nr-unscoped-tasks';

    public static function resolveRecord(int|string $key): Model
    {
        return NrTask::query()->findOrFail($key);
    }
}

class NrUnscopedSubtaskResource extends NrSubtaskResource
{
    protected static ?string $slug = 'nr-unscoped-subtasks';

    protected static ?string $parentResource = NrUnscopedTaskResource::class;
}

class NrSelfResource extends NrTaskResource
{
    protected static ?string $slug = 'nr-self';

    protected static ?string $parentResource = NrSelfResource::class;
}

class NrCollidingSubtaskResource extends NrSubtaskResource
{
    protected static ?string $slug = 'nr-colliding-subtasks';

    protected static ?string $inverseRelationship = 'nrProject';
}

class NrNoteResource extends NrSubtaskResource
{
    protected static ?string $model = NrNote::class;

    protected static ?string $slug = 'nr-notes';

    protected static ?string $parentResource = NrSubtaskResource::class;

    protected static ?string $parentRelationship = 'nrNotes';

    protected static ?string $inverseRelationship = 'nrSubtask';

    public static function table(Table $table): Table
    {
        return $table->query(NrNote::query())->columns([TextColumn::make('title')]);
    }
}

class NrCommentResource extends NrTaskResource
{
    protected static ?string $model = NrComment::class;

    protected static ?string $slug = 'nr-comments';

    protected static ?string $parentRelationship = 'nrComments';

    protected static ?string $inverseRelationship = 'commentable';

    public static function table(Table $table): Table
    {
        return $table->query(NrComment::query())->columns([TextColumn::make('title')]);
    }
}

class NrBadInverseResource extends NrTaskResource
{
    protected static ?string $inverseRelationship = 'notAnInverse';
}

class NrMismatchedKeyResource extends NrTaskResource
{
    protected static ?string $parentRelationship = 'nrOtherTasks';
}

class NrSlugTaskResource extends NrTaskResource
{
    protected static ?string $slug = 'nr-slug-tasks';

    public static function resolveRecord(int|string $key): Model
    {
        return NrTask::query()->findOrFail($key);
    }
}

class NrOverridingTaskResource extends NrTaskResource
{
    protected static ?string $slug = 'nr-overriding-tasks';

    public static function authorizeMutation(string $ability, ?Model $record = null): void {}
}

class NrReservedParameterResource extends NrTaskResource
{
    protected static ?string $inverseRelationship = 'record';
}

class NrInverseFieldResource extends NrTaskResource
{
    protected static ?string $slug = 'nr-inverse-field';

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title'), Select::make('nrProject')->relationship('nrProject', 'name')]);
    }
}

class NrInverseCasedResource extends NrTaskResource
{
    protected static ?string $slug = 'nr-inverse-cased';

    public static function form(Form $form): Form
    {
        return $form->schema([Select::make('NrProject')->relationship('NrProject', 'name')]);
    }
}

class NrInverseAliasResource extends NrTaskResource
{
    protected static ?string $slug = 'nr-inverse-alias';

    public static function form(Form $form): Form
    {
        return $form->schema([Select::make('owner')->relationship('owner', 'name')]);
    }
}

class NrInverseContainerResource extends NrTaskResource
{
    protected static ?string $slug = 'nr-inverse-container';

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title'), Grid::make()->schema([Section::make()->relationship('nrProject')->schema([TextInput::make('name')])])]);
    }
}

class NrOtherRelationFieldResource extends NrTaskResource
{
    protected static ?string $slug = 'nr-other-relation';

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title'), Select::make('projects')->relationship('notAnInverse', 'name')]);
    }
}

class NrRecordsResource extends NrTaskResource
{
    public static function table(Table $table): Table
    {
        return $table->records([['title' => 'Row']])->columns([TextColumn::make('title')]);
    }
}

class NrTrashableTask extends NrTask
{
    use SoftDeletes;
}

class NrActionedTaskResource extends NrTaskResource
{
    protected static ?string $model = NrTrashableTask::class;

    protected static ?string $slug = 'nr-actioned-tasks';

    public static function table(Table $table): Table
    {
        return $table->query(NrTrashableTask::query())->columns([TextColumn::make('title')])->defaultPaginationPageOption(25)
            ->recordActions([static::deleteAction(), static::restoreAction(), static::forceDeleteAction()]);
    }
}

class NrOptedOutProjectResource extends NrProjectResource
{
    public static function authorizeMutation(string $ability, ?Model $record = null): void {}
}

class NrOptedOutTaskResource extends NrTaskResource
{
    protected static ?string $parentResource = NrOptedOutProjectResource::class;

    protected static ?string $slug = 'nr-opted-tasks';
}

class NrPolicy
{
    /** @var list<string> */
    public static array $denied = [];

    /** How often the parent's `update` was asked. */
    public static int $updateAsked = 0;

    public function view(?object $user, Model $record): bool
    {
        return ! in_array('view', self::$denied, true);
    }

    public function update(?object $user, Model $record): bool
    {
        self::$updateAsked++;

        return ! in_array('update', self::$denied, true);
    }
}

class NrTaskPolicy
{
    /** @var list<string> */
    public static array $denied = [];

    public function delete(?object $user, Model $record): bool
    {
        return ! in_array('delete', self::$denied, true);
    }
}

beforeEach(function (): void {
    Schema::create('nr_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('nr_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('title');
        $table->softDeletes();
    });
    Schema::create('nr_comments', function (Blueprint $table): void {
        $table->id();
        $table->string('commentable_type');
        $table->unsignedBigInteger('commentable_id');
        $table->string('title');
    });

    Schema::create('nr_subtasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('task_id');
        $table->string('title');
    });

    Schema::create('nr_notes', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('subtask_id');
        $table->string('title');
    });

    NrNote::insert([['id' => 1000, 'subtask_id' => 100, 'title' => 'Alpha note'], ['id' => 2000, 'subtask_id' => 200, 'title' => 'Beta note']]);
    NrSubtask::insert([['id' => 100, 'task_id' => 10, 'title' => 'Alpha sub'], ['id' => 200, 'task_id' => 20, 'title' => 'Beta sub']]);
    NrProject::insert([['id' => 1, 'name' => 'Apollo'], ['id' => 2, 'name' => 'Zephyr']]);
    NrTask::insert([['id' => 10, 'project_id' => 1, 'title' => 'Alpha task'], ['id' => 20, 'project_id' => 2, 'title' => 'Beta task']]);

    NrProjectResource::routes();
    NrTaskResource::routes();
    NrSubtaskResource::routes();
    NrNoteResource::routes();
    NrUnscopedTaskResource::routes();
    NrUnscopedSubtaskResource::routes();

    NrPolicy::$denied = [];
    NrPolicy::$updateAsked = 0;
    NrTaskPolicy::$denied = [];
});

/** @return string the props of an Inertia GET, as one string a test can look for text in */
function nrProps(mixed $response): string
{
    return json_encode($response->json('props'), JSON_THROW_ON_ERROR);
}

it('registers under the parent with its record parameter, v5\'s shape', function (): void {
    Route::getRoutes()->refreshNameLookups();

    expect(NrTaskResource::getParentRouteParameterName())->toBe('nr_project')
        ->and(NrTaskResource::getRoutePrefix())->toBe('nr-projects/{nr_project}/nr-tasks')
        ->and(Route::getRoutes()->getByName('nr-tasks.index'))->not->toBeNull()
        ->and(Route::getRoutes()->getByName('nr-tasks.edit')->uri())->toBe('nr-projects/{nr_project}/nr-tasks/{record}/edit');
});

it('builds its urls with the parent parameter, from the argument or the request, and refuses without either', function (): void {
    expect(NrTaskResource::getUrl('index', ['nr_project' => 1]))->toBe('/nr-projects/1/nr-tasks')
        ->and(NrTaskResource::getUrl('edit', ['nr_project' => NrProject::find(2), 'record' => 20]))->toBe('/nr-projects/2/nr-tasks/20/edit')
        ->and(fn () => NrTaskResource::getUrl('index'))->toThrow(LogicException::class, 'parent parameter');
});

it('draws only the parent\'s records on the list, and the view and edit pages for its own', function (): void {
    $list = $this->get('/nr-projects/1/nr-tasks', ['X-Inertia' => 'true']);

    expect(nrProps($list))->toContain('Alpha task')->not->toContain('Beta task');

    $this->get('/nr-projects/1/nr-tasks/10/edit', ['X-Inertia' => 'true'])->assertOk();
});

it('answers a child under the wrong parent 404 on every page and write, and its own parent as the control', function (string $method, string $path, array $payload): void {
    $this->json($method, '/nr-projects/2/nr-tasks'.$path, $payload)->assertNotFound();

    expect(NrTask::find(10)->title)->toBe('Alpha task');
})->with([
    'edit page' => ['GET', '/10/edit', []],
    'update' => ['PUT', '/10', ['title' => 'Hijacked']],
    'destroy' => ['DELETE', '/10', []],
]);

it('answers a parent that does not exist 404 before any child is read', function (string $method, string $path, array $payload): void {
    $this->json($method, '/nr-projects/999/nr-tasks'.$path, $payload)->assertNotFound();
})->with([
    'list' => ['GET', '', []],
    'create page' => ['GET', '/create', []],
    'store' => ['POST', '', ['title' => 'New']],
    'edit page' => ['GET', '/10/edit', []],
    'update' => ['PUT', '/10', ['title' => 'x']],
    'destroy' => ['DELETE', '/10', []],
    'options' => ['GET', '/options/title', []],
]);

it('answers its own parent every route, the positive control', function (): void {
    $this->get('/nr-projects/1/nr-tasks/create', ['X-Inertia' => 'true'])->assertOk();
    $this->put('/nr-projects/1/nr-tasks/10', ['title' => 'Renamed'])->assertRedirect();
    $this->post('/nr-projects/1/nr-tasks', ['title' => 'New'])->assertRedirect();

    expect(NrTask::find(10)->title)->toBe('Renamed')
        ->and(NrTask::where('title', 'New')->value('project_id'))->toBe(1);

    $this->delete('/nr-projects/1/nr-tasks/10')->assertRedirect();

    expect(NrTask::find(10))->toBeNull();
});

it('creates under the parent the route names whatever parent a client claims', function (): void {
    $this->post('/nr-projects/1/nr-tasks', ['title' => 'Forged', 'project_id' => 2])->assertRedirect();

    expect(NrTask::where('title', 'Forged')->value('project_id'))->toBe(1);
});

it('keeps a record under its parent when an update claims another', function (): void {
    $this->put('/nr-projects/1/nr-tasks/10', ['title' => 'Moved', 'project_id' => 2])->assertRedirect();

    expect(NrTask::find(10)->project_id)->toBe(1)
        ->and(NrTask::find(10)->title)->toBe('Moved');
});

it('asks the parent\'s view or update on every read, 403 when it holds neither', function (): void {
    Gate::policy(NrProject::class, NrPolicy::class);

    $this->get('/nr-projects/1/nr-tasks', ['X-Inertia' => 'true'])->assertOk();

    NrPolicy::$denied = ['view'];
    $this->get('/nr-projects/1/nr-tasks', ['X-Inertia' => 'true'])->assertOk();

    NrPolicy::$denied = ['update'];
    $this->get('/nr-projects/1/nr-tasks', ['X-Inertia' => 'true'])->assertOk();

    NrPolicy::$denied = ['view', 'update'];
    $this->get('/nr-projects/1/nr-tasks', ['X-Inertia' => 'true'])->assertForbidden();
    $this->get('/nr-projects/1/nr-tasks/10/edit', ['X-Inertia' => 'true'])->assertForbidden();
});

it('asks the parent\'s update before a write, then the child\'s own ability', function (): void {
    Gate::policy(NrProject::class, NrPolicy::class);
    Gate::policy(NrTask::class, NrTaskPolicy::class);

    NrPolicy::$denied = ['update'];
    $this->put('/nr-projects/1/nr-tasks/10', ['title' => 'x'])->assertForbidden();
    $this->post('/nr-projects/1/nr-tasks', ['title' => 'x'])->assertForbidden();
    $this->delete('/nr-projects/1/nr-tasks/10')->assertForbidden();

    NrPolicy::$denied = [];
    NrTaskPolicy::$denied = ['delete'];
    $this->delete('/nr-projects/1/nr-tasks/10')->assertForbidden();

    NrTaskPolicy::$denied = [];
    $this->delete('/nr-projects/1/nr-tasks/10')->assertRedirect();

    expect(NrTask::find(10))->toBeNull();
});

it('answers the parent boundary before the child boundary, so a refused parent confirms nothing about a child', function (): void {
    Gate::policy(NrProject::class, NrPolicy::class);
    NrPolicy::$denied = ['view', 'update'];

    $this->get('/nr-projects/1/nr-tasks/999/edit', ['X-Inertia' => 'true'])->assertForbidden();
});

it('lets the parent resource opt its children\'s writes out of the update ask', function (): void {
    NrOptedOutTaskResource::routes();
    Gate::policy(NrProject::class, NrPolicy::class);
    NrPolicy::$denied = ['update'];

    $this->put('/nr-projects/1/nr-opted-tasks/10', ['title' => 'Renamed'])->assertRedirect();
});

it('names the parent in the page header', function (): void {
    $response = $this->get('/nr-projects/1/nr-tasks', ['X-Inertia' => 'true']);

    expect(nrProps($response))->toContain('Apollo');
});

it('is not in global search, as v5 emits no result url for a nested child', function (): void {
    expect(NrTaskResource::canGloballySearch())->toBeFalse();
});

it('scopes a morph parent through whereMorphedTo', function (): void {
    NrComment::insert([
        ['id' => 1, 'commentable_type' => NrProject::class, 'commentable_id' => 1, 'title' => 'On one'],
        ['id' => 2, 'commentable_type' => NrProject::class, 'commentable_id' => 2, 'title' => 'On two'],
    ]);
    NrCommentResource::routes();

    $this->get('/nr-projects/1/nr-comments', ['X-Inertia' => 'true']);
    expect(nrProps($this->get('/nr-projects/1/nr-comments', ['X-Inertia' => 'true'])))->toContain('On one')->not->toContain('On two');
    $this->get('/nr-projects/1/nr-comments/2/edit', ['X-Inertia' => 'true'])->assertNotFound();
    $this->get('/nr-projects/1/nr-comments/1/edit', ['X-Inertia' => 'true'])->assertOk();
    $this->post('/nr-projects/1/nr-comments', ['title' => 'New'])->assertRedirect();

    expect(NrComment::where('title', 'New')->first()->only(['commentable_type', 'commentable_id']))->toBe(['commentable_type' => NrProject::class, 'commentable_id' => 1]);
});

it('refuses at registration what it could not scope through', function (string $resource, string $message): void {
    expect(fn () => $resource::routes())->toThrow(LogicException::class, $message);
})->with([
    'an inverse that is not a BelongsTo' => [NrBadInverseResource::class, 'BelongsTo or a MorphTo'],
    'a parameter the routes reserve' => [NrReservedParameterResource::class, 'reserve'],
]);

it('refuses a table with no query to scope', function (): void {
    NrRecordsResource::routes();
    $this->withoutExceptionHandling();

    $this->get('/nr-projects/1/nr-tasks', ['X-Inertia' => 'true']);
})->throws(LogicException::class, 'query()');

it('reads its table for an explicit parent, and refuses to outside a parent route', function (): void {
    expect(fn () => NrTaskResource::getTable())->toThrow(LogicException::class, 'parent');

    $rows = NrTaskResource::getTable(NrProject::find(2))->toNode()['props']['rows'];

    expect(json_encode($rows))->toContain('Beta task')->not->toContain('Alpha task');
});

it('has no import routes, since an importer writes with no parent to scope it', function (): void {
    Route::getRoutes()->refreshNameLookups();

    expect(Route::getRoutes()->getByName('nr-tasks.import'))->toBeNull()
        ->and(Route::getRoutes()->getByName('nr-tasks.import-upload'))->toBeNull()
        ->and(Route::getRoutes()->getByName('nr-projects.import'))->not->toBeNull();

    $this->post('/nr-projects/1/nr-tasks/import/import')->assertNotFound();
});

it('asks the parent\'s update even where the child overrides its own ability hook', function (): void {
    NrOverridingTaskResource::routes();
    Gate::policy(NrProject::class, NrPolicy::class);
    NrPolicy::$denied = ['update'];

    $this->put('/nr-projects/1/nr-overriding-tasks/10', ['title' => 'x'])->assertForbidden();
    $this->post('/nr-projects/1/nr-overriding-tasks', ['title' => 'x'])->assertForbidden();
    $this->delete('/nr-projects/1/nr-overriding-tasks/10')->assertForbidden();

    NrPolicy::$denied = [];
    $this->put('/nr-projects/1/nr-overriding-tasks/10', ['title' => 'x'])->assertRedirect();
});

it('authorizes the parent wherever a route reaches the child through the table, not only on the resource pages', function (): void {
    Route::get('/nr-projects/{nr_project}/custom', fn () => (string) NrTaskResource::getTable()->getQuery()->count())->name('nr-custom');
    Gate::policy(NrProject::class, NrPolicy::class);

    $this->get('/nr-projects/1/custom')->assertOk();

    NrPolicy::$denied = ['view', 'update'];
    $this->get('/nr-projects/1/custom')->assertForbidden();
});

it('answers a child under the wrong parent 404 even where resolveRecord is overridden without the scope', function (): void {
    NrSlugTaskResource::routes();

    $this->get('/nr-projects/2/nr-slug-tasks/10/edit', ['X-Inertia' => 'true'])->assertNotFound();
    $this->put('/nr-projects/2/nr-slug-tasks/10', ['title' => 'Hijacked'])->assertNotFound();
    $this->get('/nr-projects/1/nr-slug-tasks/10/edit', ['X-Inertia' => 'true'])->assertOk();

    expect(NrTask::find(10)->title)->toBe('Alpha task');
});

it('refuses a parent relationship whose foreign key is not the inverse\'s', function (): void {
    expect(fn () => NrMismatchedKeyResource::routes())->toThrow(LogicException::class, 'foreign key');
});

it('registers three levels deep, each level\'s record parameter in its own prefix', function (): void {
    Route::getRoutes()->refreshNameLookups();

    expect(NrSubtaskResource::getParentRouteParameterName())->toBe('nr_task')
        ->and(NrSubtaskResource::getRoutePrefix())->toBe('nr-projects/{nr_project}/nr-tasks/{nr_task}/nr-subtasks')
        ->and(Route::getRoutes()->getByName('nr-subtasks.edit')->uri())->toBe('nr-projects/{nr_project}/nr-tasks/{nr_task}/nr-subtasks/{record}/edit')
        ->and(NrSubtaskResource::getUrl('index', ['nr_project' => 1, 'nr_task' => 10]))->toBe('/nr-projects/1/nr-tasks/10/nr-subtasks')
        ->and(NrSubtaskResource::getUrl('edit', ['nr_task' => NrTask::find(20), 'record' => 200]))->toBe('/nr-projects/2/nr-tasks/20/nr-subtasks/200/edit');
});

it('fills every ancestor parameter from the direct parent four levels deep, and lets an explicit one win', function (): void {
    $subtask = NrSubtask::find(200);

    expect(NrNoteResource::getRoutePrefix())->toBe('nr-projects/{nr_project}/nr-tasks/{nr_task}/nr-subtasks/{nr_subtask}/nr-notes')
        ->and(NrNoteResource::getUrl('index', ['nr_subtask' => $subtask]))->toBe('/nr-projects/2/nr-tasks/20/nr-subtasks/200/nr-notes')
        ->and(NrNoteResource::getUrl('index', ['nr_subtask' => $subtask, 'nr_project' => 1]))->toBe('/nr-projects/1/nr-tasks/20/nr-subtasks/200/nr-notes');

    $list = $this->get('/nr-projects/1/nr-tasks/10/nr-subtasks/100/nr-notes', ['X-Inertia' => 'true']);

    expect(nrProps($list))->toContain('Alpha note')->not->toContain('Beta note');

    $this->get('/nr-projects/2/nr-tasks/10/nr-subtasks/100/nr-notes', ['X-Inertia' => 'true'])->assertNotFound();
    $this->get('/nr-projects/1/nr-tasks/20/nr-subtasks/100/nr-notes', ['X-Inertia' => 'true'])->assertNotFound();
});

it('resolves and asks every ancestor even when the middle resource drops its scope, so a wrong grandparent is 404 and a refused one 403', function (): void {
    $base = '/nr-projects/2/nr-unscoped-tasks/10/nr-unscoped-subtasks';

    $this->get($base, ['X-Inertia' => 'true'])->assertNotFound();
    $this->put($base.'/100', ['title' => 'Hijacked'])->assertNotFound();
    $this->post($base, ['title' => 'New'])->assertNotFound();
    $this->get('/nr-projects/999/nr-unscoped-tasks/10/nr-unscoped-subtasks', ['X-Inertia' => 'true'])->assertNotFound();

    expect(NrSubtask::find(100)->title)->toBe('Alpha sub')
        ->and(NrSubtask::where('title', 'New')->exists())->toBeFalse();

    $own = '/nr-projects/1/nr-unscoped-tasks/10/nr-unscoped-subtasks';

    $this->get($own, ['X-Inertia' => 'true'])->assertOk();

    Gate::policy(NrProject::class, NrPolicy::class);
    NrPolicy::$denied = ['view', 'update'];

    $this->get($own, ['X-Inertia' => 'true'])->assertForbidden();
    $this->put($own.'/100', ['title' => 'Hijacked'])->assertForbidden();
    $this->get('/nr-projects/1/nr-unscoped-tasks/999/nr-unscoped-subtasks', ['X-Inertia' => 'true'])->assertForbidden();

    expect(NrSubtask::find(100)->title)->toBe('Alpha sub');
});

it('refuses a resource that is its own ancestor when it registers, instead of recursing', function (): void {
    expect(fn () => NrSelfResource::routes())->toThrow(LogicException::class, 'its own ancestor');
});

it('refuses two levels that derive the same route parameter name', function (): void {
    expect(fn () => NrCollidingSubtaskResource::routes())->toThrow(LogicException::class, 'nr_project');
});

it('draws only the parent task\'s records three levels deep, with its own subtask as the control', function (): void {
    $list = $this->get('/nr-projects/1/nr-tasks/10/nr-subtasks', ['X-Inertia' => 'true']);

    expect(nrProps($list))->toContain('Alpha sub')->not->toContain('Beta sub');

    $this->get('/nr-projects/1/nr-tasks/10/nr-subtasks/100/edit', ['X-Inertia' => 'true'])->assertOk();
});

it('answers 404 for a wrong grandparent, a wrong parent or a wrong child on every three level route', function (string $method, string $prefix, string $path, array $payload): void {
    $this->json($method, $prefix.$path, $payload)->assertNotFound();

    expect(NrSubtask::find(100)->title)->toBe('Alpha sub');
})->with([
    'wrong grandparent list' => ['GET', '/nr-projects/2/nr-tasks/10/nr-subtasks', '', []],
    'wrong grandparent edit' => ['GET', '/nr-projects/2/nr-tasks/10/nr-subtasks', '/100/edit', []],
    'wrong grandparent update' => ['PUT', '/nr-projects/2/nr-tasks/10/nr-subtasks', '/100', ['title' => 'Hijacked']],
    'wrong grandparent store' => ['POST', '/nr-projects/2/nr-tasks/10/nr-subtasks', '', ['title' => 'New']],
    'wrong parent list' => ['GET', '/nr-projects/1/nr-tasks/20/nr-subtasks', '', []],
    'wrong parent edit' => ['GET', '/nr-projects/1/nr-tasks/20/nr-subtasks', '/100/edit', []],
    'wrong parent update' => ['PUT', '/nr-projects/1/nr-tasks/20/nr-subtasks', '/100', ['title' => 'Hijacked']],
    'wrong parent destroy' => ['DELETE', '/nr-projects/1/nr-tasks/20/nr-subtasks', '/100', []],
    'wrong child edit' => ['GET', '/nr-projects/1/nr-tasks/10/nr-subtasks', '/200/edit', []],
    'wrong child update' => ['PUT', '/nr-projects/1/nr-tasks/10/nr-subtasks', '/200', ['title' => 'Hijacked']],
    'missing grandparent' => ['GET', '/nr-projects/999/nr-tasks/10/nr-subtasks', '', []],
    'missing parent' => ['GET', '/nr-projects/1/nr-tasks/999/nr-subtasks', '', []],
]);

it('writes under the route\'s parent three levels deep whatever parent a client claims', function (): void {
    $this->post('/nr-projects/1/nr-tasks/10/nr-subtasks', ['title' => 'New', 'task_id' => 20])->assertRedirect();
    $this->put('/nr-projects/1/nr-tasks/10/nr-subtasks/100', ['title' => 'Moved', 'task_id' => 20])->assertRedirect();

    expect(NrSubtask::where('title', 'New')->value('task_id'))->toBe(10)
        ->and(NrSubtask::find(100)->task_id)->toBe(10)
        ->and(NrSubtask::find(100)->title)->toBe('Moved');

    $this->delete('/nr-projects/1/nr-tasks/10/nr-subtasks/100')->assertRedirect();

    expect(NrSubtask::find(100))->toBeNull();
});

it('asks the grandparent\'s view or update on every three level route, 403 when it holds neither', function (): void {
    Gate::policy(NrProject::class, NrPolicy::class);

    NrPolicy::$denied = ['view'];
    $this->get('/nr-projects/1/nr-tasks/10/nr-subtasks', ['X-Inertia' => 'true'])->assertOk();

    NrPolicy::$denied = ['view', 'update'];
    $this->get('/nr-projects/1/nr-tasks/10/nr-subtasks', ['X-Inertia' => 'true'])->assertForbidden();
    $this->get('/nr-projects/1/nr-tasks/10/nr-subtasks/100/edit', ['X-Inertia' => 'true'])->assertForbidden();
    $this->put('/nr-projects/1/nr-tasks/10/nr-subtasks/100', ['title' => 'x'])->assertForbidden();
    $this->post('/nr-projects/1/nr-tasks/10/nr-subtasks', ['title' => 'x'])->assertForbidden();
    $this->delete('/nr-projects/1/nr-tasks/10/nr-subtasks/100')->assertForbidden();

    expect(NrSubtask::find(100)->title)->toBe('Alpha sub');
});

it('asks the parent task\'s update before a subtask write, and its view or update before a read', function (): void {
    Gate::policy(NrTask::class, NrPolicy::class);

    NrPolicy::$denied = ['update'];
    $this->get('/nr-projects/1/nr-tasks/10/nr-subtasks', ['X-Inertia' => 'true'])->assertOk();
    $this->put('/nr-projects/1/nr-tasks/10/nr-subtasks/100', ['title' => 'x'])->assertForbidden();
    $this->post('/nr-projects/1/nr-tasks/10/nr-subtasks', ['title' => 'x'])->assertForbidden();
    $this->delete('/nr-projects/1/nr-tasks/10/nr-subtasks/100')->assertForbidden();

    NrPolicy::$denied = ['view', 'update'];
    $this->get('/nr-projects/1/nr-tasks/10/nr-subtasks', ['X-Inertia' => 'true'])->assertForbidden();

    expect(NrSubtask::find(100)->title)->toBe('Alpha sub');
});

it('answers the grandparent boundary before the parent and the child, so a refused grandparent confirms nothing below it', function (): void {
    Gate::policy(NrProject::class, NrPolicy::class);
    NrPolicy::$denied = ['view', 'update'];

    $this->get('/nr-projects/1/nr-tasks/999/nr-subtasks/999/edit', ['X-Inertia' => 'true'])->assertForbidden();
});

it('refuses a nested form whose relationship field names the inverse, which would move a record across parents', function (string $resource, string $needle): void {
    expect(fn () => $resource::authorForm(Form::make()))
        ->toThrow(LogicException::class, $needle);
})->with([
    'a relationship select' => [NrInverseFieldResource::class, 'The field "nrProject"'],
    'a relation container' => [NrInverseContainerResource::class, 'The container'],
    'the inverse in another case' => [NrInverseCasedResource::class, 'The field "NrProject"'],
    'a second relation on the same foreign key' => [NrInverseAliasResource::class, 'The field "owner"'],
]);

it('names the inverse and the parent in the refusal', function (): void {
    expect(fn () => NrInverseFieldResource::authorForm(Form::make()))
        ->toThrow(LogicException::class, 'inverse relationship "nrProject"');
});

it('reaches the refusal from the create page, the store route and the edit page', function (string $method, string $path): void {
    NrInverseFieldResource::routes();
    $this->withoutExceptionHandling();

    expect(fn () => $this->json($method, '/nr-projects/1/nr-inverse-field'.$path, ['title' => 'x']))
        ->toThrow(LogicException::class, 'inverse relationship');
})->with([
    'create page' => ['GET', '/create'],
    'store' => ['POST', ''],
    'edit page' => ['GET', '/10/edit'],
    'update' => ['PUT', '/10'],
]);

it('lets a relationship field on another relation through, and a plain nested form', function (): void {
    expect(NrOtherRelationFieldResource::authorForm(Form::make()))->toBeInstanceOf(Form::class)
        ->and(NrTaskResource::authorForm(Form::make()))->toBeInstanceOf(Form::class);
});

it('leaves a resource that is not nested free to relate to anything', function (): void {
    expect(NrProjectResource::authorForm(Form::make()))->toBeInstanceOf(Form::class);
});

it('asks the parent\'s update once for a request, not once per row and preset (C4-07)', function (): void {
    NrActionedTaskResource::routes();
    Gate::policy(NrProject::class, NrPolicy::class);
    NrTask::insert(array_map(static fn (int $id): array => ['id' => $id, 'project_id' => 1, 'title' => 'Task '.$id], range(100, 123)));
    NrPolicy::$updateAsked = 0;

    $response = $this->get('/nr-projects/1/nr-actioned-tasks', ['X-Inertia' => 'true'])->assertOk();
    $rows = $response->json('props.envelope.schema.children.1.props.rows');

    // Delete is drawn on every row and the two soft delete presets stay hidden (no row is
    // trashed): the memo changed no answer.
    expect(count($rows))->toBe(25)->and($rows[0]['_hiddenActions'])->toBe(['restore', 'forceDelete'])
        ->and(NrPolicy::$updateAsked)->toBe(1);
});
