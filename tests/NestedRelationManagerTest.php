<?php

declare(strict_types=1);

use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/*
 * A relation manager on a nested child: the owner is the child record, resolved under its parent
 * chain, so a manager route under the wrong parent or grandparent is the 404 a missing owner is,
 * and every ancestor answers the boundary's policy before anything of the owner is read.
 */
class NmProject extends Model
{
    protected $table = 'nm_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<NmTask, $this> */
    public function nmTasks(): HasMany
    {
        return $this->hasMany(NmTask::class, 'project_id');
    }

    /** @return HasMany<NmTask, $this> */
    public function nmWork(): HasMany
    {
        return $this->hasMany(NmTask::class, 'project_id');
    }
}

class NmTask extends Model
{
    protected $table = 'nm_tasks';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<NmProject, $this> */
    public function nmProject(): BelongsTo
    {
        return $this->belongsTo(NmProject::class, 'project_id');
    }

    /** @return HasMany<NmSubtask, $this> */
    public function nmSubtasks(): HasMany
    {
        return $this->hasMany(NmSubtask::class, 'task_id');
    }

    /** @return HasMany<NmComment, $this> */
    public function nmComments(): HasMany
    {
        return $this->hasMany(NmComment::class, 'task_id');
    }

    /** @return BelongsToMany<NmLabel, $this> */
    public function nmLabels(): BelongsToMany
    {
        return $this->belongsToMany(NmLabel::class, 'nm_label_task', 'task_id', 'label_id');
    }
}

class NmSubtask extends Model
{
    protected $table = 'nm_subtasks';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<NmTask, $this> */
    public function nmTask(): BelongsTo
    {
        return $this->belongsTo(NmTask::class, 'task_id');
    }

    /** @return HasMany<NmComment, $this> */
    public function nmComments(): HasMany
    {
        return $this->hasMany(NmComment::class, 'subtask_id');
    }
}

class NmComment extends Model
{
    use SoftDeletes;

    protected $table = 'nm_comments';

    protected $guarded = [];

    public $timestamps = false;
}

class NmLabel extends Model
{
    protected $table = 'nm_labels';

    protected $guarded = [];

    public $timestamps = false;
}

class NmRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['title' => ['sometimes', 'string'], 'name' => ['sometimes', 'string']];
    }
}

class NmProjectResource extends Resource
{
    protected static ?string $model = NmProject::class;

    protected static ?string $slug = 'nm-projects';

    protected static ?string $storeRequest = NmRequest::class;

    protected static ?string $updateRequest = NmRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(NmProject::query())->columns([TextColumn::make('name')]);
    }
}

class NmTaskResource extends Resource
{
    protected static ?string $model = NmTask::class;

    protected static ?string $slug = 'nm-tasks';

    protected static ?string $parentResource = NmProjectResource::class;

    protected static ?string $storeRequest = NmRequest::class;

    protected static ?string $updateRequest = NmRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(NmTask::query())->columns([TextColumn::make('title')]);
    }
}

class NmSubtaskResource extends Resource
{
    protected static ?string $model = NmSubtask::class;

    protected static ?string $slug = 'nm-subtasks';

    protected static ?string $parentResource = NmTaskResource::class;

    protected static ?string $storeRequest = NmRequest::class;

    protected static ?string $updateRequest = NmRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(NmSubtask::query())->columns([TextColumn::make('title')]);
    }
}

/**
 * Every manager below notes the owner its table was built for, so a test can tell a handler reached
 * it.
 */
abstract class NmManager extends RelationManager
{
    /** @var list<int|string> */
    public static array $built = [];

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $storeRequest = NmRequest::class;

    protected static ?string $updateRequest = NmRequest::class;

    public function table(Table $table): Table
    {
        self::$built[] = $this->getOwnerRecord()->getKey();

        return $table->columns([TextColumn::make('title')]);
    }

    public function form(Form $form): Form
    {
        $owner = $this->getOwnerRecord();

        return $form->schema([
            TextInput::make('title'),
            Select::make('sibling')->searchable()->getSearchResultsUsing(fn (string $search): array => [(string) $owner->getKey() => (string) $owner->getAttribute('title')]),
        ]);
    }
}

class NmTaskCommentsManager extends NmManager
{
    protected static string $relationship = 'nmComments';

    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }
}

class NmTaskLabelsManager extends NmManager
{
    protected static string $relationship = 'nmLabels';

    protected static ?string $recordTitleAttribute = 'name';
}

class NmSubtaskCommentsManager extends NmManager
{
    protected static string $relationship = 'nmComments';

    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }
}

class NmProjectWorkManager extends NmManager
{
    protected static string $relationship = 'nmWork';
}

abstract class NmPolicy
{
    /** @var array<class-string, list<string>> */
    public static array $denied = [];

    private function allows(string $ability): bool
    {
        return ! in_array($ability, self::$denied[static::class] ?? [], true);
    }

    public function view(?object $user, Model $record): bool
    {
        return $this->allows('view');
    }

    public function update(?object $user, Model $record): bool
    {
        return $this->allows('update');
    }

    public function create(?object $user): bool
    {
        return $this->allows('create');
    }

    public function delete(?object $user, Model $record): bool
    {
        return $this->allows('delete');
    }
}

class NmProjectPolicy extends NmPolicy {}

class NmTaskPolicy extends NmPolicy {}

class NmCommentPolicy extends NmPolicy {}

class NmTaskCommentsTwin extends NmTaskCommentsManager {}

function nmRegister(): void
{
    NmProjectResource::routes();
    NmTaskResource::routes();
    NmSubtaskResource::routes();
    NmTaskCommentsManager::routes(NmTaskResource::class);
    NmTaskLabelsManager::routes(NmTaskResource::class);
    NmSubtaskCommentsManager::routes(NmSubtaskResource::class);
    NmProjectWorkManager::routes(NmProjectResource::class);
}

beforeEach(function (): void {
    Schema::create('nm_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('nm_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('title');
    });
    Schema::create('nm_subtasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('task_id');
        $table->string('title');
    });
    Schema::create('nm_comments', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('task_id')->nullable();
        $table->foreignId('subtask_id')->nullable();
        $table->string('title');
        $table->softDeletes();
    });
    Schema::create('nm_labels', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('nm_label_task', function (Blueprint $table): void {
        $table->foreignId('task_id');
        $table->foreignId('label_id');
    });

    NmProject::insert([['id' => 1, 'name' => 'Apollo'], ['id' => 2, 'name' => 'Zephyr']]);
    NmTask::insert([['id' => 10, 'project_id' => 1, 'title' => 'Alpha task'], ['id' => 20, 'project_id' => 2, 'title' => 'Beta task']]);
    NmSubtask::insert([['id' => 100, 'task_id' => 10, 'title' => 'Alpha sub'], ['id' => 200, 'task_id' => 20, 'title' => 'Beta sub']]);
    NmComment::insert([
        ['id' => 1000, 'task_id' => 10, 'subtask_id' => null, 'title' => 'Alpha comment', 'deleted_at' => null],
        ['id' => 2000, 'task_id' => 20, 'subtask_id' => null, 'title' => 'Beta comment', 'deleted_at' => null],
        ['id' => 3000, 'task_id' => 10, 'subtask_id' => null, 'title' => 'Trashed comment', 'deleted_at' => now()],
        ['id' => 4000, 'task_id' => null, 'subtask_id' => 100, 'title' => 'Sub comment', 'deleted_at' => null],
        ['id' => 4001, 'task_id' => null, 'subtask_id' => 100, 'title' => 'Trashed sub comment', 'deleted_at' => now()],
        ['id' => 5000, 'task_id' => null, 'subtask_id' => null, 'title' => 'Loose comment', 'deleted_at' => null],
    ]);
    NmLabel::insert([['id' => 1, 'name' => 'Red'], ['id' => 2, 'name' => 'Blue'], ['id' => 3, 'name' => 'Green']]);
    DB::table('nm_label_task')->insert([['task_id' => 10, 'label_id' => 1], ['task_id' => 20, 'label_id' => 2]]);

    nmRegister();

    NmManager::$built = [];
    NmPolicy::$denied = [];
});

function nmEnforceCsrf(): void
{
    if (class_exists(PreventRequestForgery::class)) {
        app()->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });

        return;
    }

    app()->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });
}

/** @param  array<string, mixed>  $payload */
function nmCall(string $method, string $url, array $payload = []): TestResponse
{
    return test()->json($method, $url, $payload);
}

/** @return array<string, mixed> every row a manager route could write, so a refused call can be shown to have written nothing */
function nmSnapshot(): array
{
    return [
        'comments' => NmComment::withTrashed()->orderBy('id')->get()->toArray(),
        'labels' => NmLabel::orderBy('id')->get()->toArray(),
        'pivot' => DB::table('nm_label_task')->orderBy('task_id')->orderBy('label_id')->get()->map(fn (object $row): array => (array) $row)->all(),
    ];
}

/** @return array<string, array{string, string, array<string, mixed>, int|string}> a HasMany manager's routes over soft-deleting rows: `{c}` a live child, `{t}` a trashed one */
function nmCommentRoutes(): array
{
    $one = static fn (string $key): array => ['mode' => 'explicit', 'records' => [$key]];

    return [
        'store' => ['POST', '', ['title' => 'New'], 302],
        'show' => ['GET', '/{c}', [], 200],
        'update' => ['PUT', '/{c}', ['title' => 'Renamed'], 302],
        'destroy' => ['DELETE', '/{c}', [], 302],
        'bulkDestroy' => ['POST', '/bulk-destroy', $one('{c}'), 302],
        'restore' => ['PUT', '/{t}/restore', [], 302],
        'forceDelete' => ['DELETE', '/{t}/force', [], 302],
        'bulkRestore' => ['PUT', '/bulk-restore', $one('{t}'), 302],
        'bulkForceDelete' => ['DELETE', '/bulk-force-delete', $one('{t}'), 302],
        'export' => ['POST', '/export/export', [], 'reached'],
        'options' => ['GET', '/options/sibling', [], 200],
        // No lazy badge on this table, so the route answers 404 even under the right owner.
        'tabBadges' => ['GET', '/tab-badges', [], 404],
        'associate' => ['POST', '/associate', ['recordId' => 5000], 302],
        'bulkDissociate' => ['POST', '/bulk-dissociate', $one('{c}'), 302],
        'associatable' => ['GET', '/associatable', [], 200],
        'dissociate' => ['DELETE', '/{c}/dissociate', [], 302],
    ];
}

/** @return array<string, array{string, string, array<string, mixed>, int|string}> a pivot manager's routes: `{c}` an attached label */
function nmLabelRoutes(): array
{
    $one = static fn (string $key): array => ['mode' => 'explicit', 'records' => [$key]];

    return [
        'store' => ['POST', '', ['name' => 'New'], 302],
        'show' => ['GET', '/{c}', [], 200],
        'update' => ['PUT', '/{c}', ['name' => 'Renamed'], 302],
        'destroy' => ['DELETE', '/{c}', [], 302],
        'bulkDestroy' => ['POST', '/bulk-destroy', $one('{c}'), 302],
        'export' => ['POST', '/export/export', [], 'reached'],
        'options' => ['GET', '/options/sibling', [], 200],
        // No lazy badge on this table, so the route answers 404 even under the right owner.
        'tabBadges' => ['GET', '/tab-badges', [], 404],
        'attach' => ['POST', '/attach', ['recordId' => 3], 302],
        'bulkDetach' => ['POST', '/bulk-detach', $one('{c}'), 302],
        'attachable' => ['GET', '/attachable', [], 200],
        'detach' => ['DELETE', '/{c}/detach', [], 302],
    ];
}

/**
 * The right-owner call answers past the boundary: the status the handler gives, or, for a route
 * whose action is undeclared here, the owner's table built.
 */
function nmAssertReached(TestResponse $response, int|string $control, int $owner): void
{
    if ($control === 'reached') {
        expect(NmManager::$built)->toContain($owner);

        return;
    }

    $response->assertStatus($control);
}

it('registers the manager under the owner\'s own prefix, one parameter per ancestor, names keyed on the owner\'s slug', function (): void {
    Route::getRoutes()->refreshNameLookups();

    $table = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route): bool => str_starts_with((string) $route->getName(), 'nm-subtasks.nm-comments.'))
        ->mapWithKeys(fn ($route): array => [$route->getName() => implode('|', array_diff($route->methods(), ['HEAD'])).' '.$route->uri()])
        ->sortKeys()
        ->all();

    expect($table)->toBe([
        'nm-subtasks.nm-comments.associatable' => 'GET nm-projects/{nm_project}/nm-tasks/{nm_task}/nm-subtasks/{record}/nm-comments/associatable',
        'nm-subtasks.nm-comments.associate' => 'POST nm-projects/{nm_project}/nm-tasks/{nm_task}/nm-subtasks/{record}/nm-comments/associate',
        'nm-subtasks.nm-comments.bulkDestroy' => 'POST nm-projects/{nm_project}/nm-tasks/{nm_task}/nm-subtasks/{record}/nm-comments/bulk-destroy',
        'nm-subtasks.nm-comments.bulkDissociate' => 'POST nm-projects/{nm_project}/nm-tasks/{nm_task}/nm-subtasks/{record}/nm-comments/bulk-dissociate',
        'nm-subtasks.nm-comments.bulkForceDelete' => 'DELETE nm-projects/{nm_project}/nm-tasks/{nm_task}/nm-subtasks/{record}/nm-comments/bulk-force-delete',
        'nm-subtasks.nm-comments.bulkRestore' => 'PUT nm-projects/{nm_project}/nm-tasks/{nm_task}/nm-subtasks/{record}/nm-comments/bulk-restore',
        'nm-subtasks.nm-comments.destroy' => 'DELETE nm-projects/{nm_project}/nm-tasks/{nm_task}/nm-subtasks/{record}/nm-comments/{child}',
        'nm-subtasks.nm-comments.dissociate' => 'DELETE nm-projects/{nm_project}/nm-tasks/{nm_task}/nm-subtasks/{record}/nm-comments/{child}/dissociate',
        'nm-subtasks.nm-comments.export' => 'POST nm-projects/{nm_project}/nm-tasks/{nm_task}/nm-subtasks/{record}/nm-comments/export/{exportAction}',
        'nm-subtasks.nm-comments.forceDelete' => 'DELETE nm-projects/{nm_project}/nm-tasks/{nm_task}/nm-subtasks/{record}/nm-comments/{child}/force',
        'nm-subtasks.nm-comments.options' => 'GET nm-projects/{nm_project}/nm-tasks/{nm_task}/nm-subtasks/{record}/nm-comments/options/{field}',
        'nm-subtasks.nm-comments.restore' => 'PUT nm-projects/{nm_project}/nm-tasks/{nm_task}/nm-subtasks/{record}/nm-comments/{child}/restore',
        'nm-subtasks.nm-comments.show' => 'GET nm-projects/{nm_project}/nm-tasks/{nm_task}/nm-subtasks/{record}/nm-comments/{child}',
        'nm-subtasks.nm-comments.store' => 'POST nm-projects/{nm_project}/nm-tasks/{nm_task}/nm-subtasks/{record}/nm-comments',
        'nm-subtasks.nm-comments.tabBadges' => 'GET nm-projects/{nm_project}/nm-tasks/{nm_task}/nm-subtasks/{record}/nm-comments/tab-badges',
        'nm-subtasks.nm-comments.update' => 'PUT nm-projects/{nm_project}/nm-tasks/{nm_task}/nm-subtasks/{record}/nm-comments/{child}',
    ]);
});

it('registers no import routes on a manager whose owner is nested, since an importer writes in a queued job without the owner chain', function (): void {
    Route::getRoutes()->refreshNameLookups();

    foreach (['nm-tasks.nm-comments', 'nm-tasks.nm-labels', 'nm-subtasks.nm-comments'] as $prefix) {
        expect(Route::getRoutes()->getByName("{$prefix}.import"))->toBeNull()
            ->and(Route::getRoutes()->getByName("{$prefix}.import-upload"))->toBeNull()
            ->and(Route::getRoutes()->getByName("{$prefix}.import-example"))->toBeNull();
    }

    expect(Route::getRoutes()->getByName('nm-tasks.nm-comments.export'))->not->toBeNull()
        ->and(Route::getRoutes()->getByName('nm-projects.nm-work.import'))->not->toBeNull();

    nmCall('POST', '/nm-projects/1/nm-tasks/10/nm-comments/import/import')->assertNotFound();
    nmCall('POST', '/nm-projects/1/nm-tasks/10/nm-comments/import/import/upload')->assertNotFound();
    nmCall('GET', '/nm-projects/1/nm-tasks/10/nm-comments/import/import/example')->assertNotFound();

    expect(fn () => NmTaskCommentsManager::getUrl(NmTaskResource::class, 'import', NmTask::find(10)))->toThrow(Exception::class);
});

it('covers every route each nested manager registers in the matrices below', function (): void {
    Route::getRoutes()->refreshNameLookups();

    $registered = fn (string $prefix): array => collect(Route::getRoutes()->getRoutes())
        ->map(fn ($route): string => (string) $route->getName())
        ->filter(fn (string $name): bool => str_starts_with($name, $prefix))
        ->map(fn (string $name): string => substr($name, strlen($prefix)))
        ->sort()->values()->all();

    expect($registered('nm-tasks.nm-comments.'))->toBe(collect(array_keys(nmCommentRoutes()))->sort()->values()->all())
        ->and($registered('nm-tasks.nm-labels.'))->toBe(collect(array_keys(nmLabelRoutes()))->sort()->values()->all());
});

it('honours an explicit prefix, which then carries the parent parameters itself', function (): void {
    NmTaskCommentsManager::routes(NmTaskResource::class, 'custom/{nm_project}/tasks');
    expect(Route::getRoutes()->match(Request::create('/custom/1/tasks/10/nm-comments', 'POST'))->uri())->toBe('custom/{nm_project}/tasks/{record}/nm-comments');

    nmCall('PUT', '/custom/2/tasks/10/nm-comments/1000', ['title' => 'Hijacked'])->assertNotFound();
    nmCall('PUT', '/custom/1/tasks/10/nm-comments/1000', ['title' => 'Renamed'])->assertRedirect('/nm-projects/1/nm-tasks/10/edit');

    expect(NmComment::find(1000)->title)->toBe('Renamed');
});

it('builds every manager url with the ancestor parameters, from the owner record outside any request', function (): void {
    $task = NmTask::find(10);
    $subtask = NmSubtask::find(100);

    expect(NmTaskCommentsManager::getUrl(NmTaskResource::class, 'store', $task))->toBe('/nm-projects/1/nm-tasks/10/nm-comments')
        ->and(NmTaskCommentsManager::getUrl(NmTaskResource::class, 'update', $task))->toBe('/nm-projects/1/nm-tasks/10/nm-comments/{key}')
        ->and(NmTaskCommentsManager::getUrl(NmTaskResource::class, 'export', $task))->toBe('/nm-projects/1/nm-tasks/10/nm-comments/export/export')
        ->and(NmTaskLabelsManager::getUrl(NmTaskResource::class, 'attachable', $task))->toBe('/nm-projects/1/nm-tasks/10/nm-labels/attachable')
        ->and(NmSubtaskCommentsManager::getUrl(NmSubtaskResource::class, 'dissociate', $subtask))->toBe('/nm-projects/1/nm-tasks/10/nm-subtasks/100/nm-comments/{key}/dissociate')
        ->and(NmSubtaskCommentsManager::getRedirectUrl(NmSubtaskResource::class, $subtask))->toBe('/nm-projects/1/nm-tasks/10/nm-subtasks/100/edit')
        ->and(NmProjectWorkManager::getUrl(NmProjectResource::class, 'store', NmProject::find(1)))->toBe('/nm-projects/1/nm-work');
});

it('draws the manager table\'s own urls under the owner\'s chain', function (): void {
    $node = json_encode(NmTaskLabelsManager::getTable(NmTask::find(10))->recordActions([NmTaskLabelsManager::detachAction(NmTaskResource::class, NmTask::find(10))])->toNode(), JSON_THROW_ON_ERROR);

    expect($node)->toContain('\/nm-projects\/1\/nm-tasks\/10\/nm-labels\/{key}\/detach');
});

it('answers a manager route 404 when its owner sits under another parent, writing nothing, and its own parent as the control', function (string $method, string $path, array $payload, int|string $control): void {
    $path = strtr($path, ['{c}' => '1000', '{t}' => '3000']);
    $before = nmSnapshot();

    nmCall($method, '/nm-projects/2/nm-tasks/10/nm-comments'.$path, $payload)->assertNotFound();
    nmCall($method, '/nm-projects/999/nm-tasks/10/nm-comments'.$path, $payload)->assertNotFound();

    expect(nmSnapshot())->toBe($before)->and(NmManager::$built)->toBe([]);

    nmAssertReached(nmCall($method, '/nm-projects/1/nm-tasks/10/nm-comments'.$path, $payload), $control, 10);
})->with(nmCommentRoutes());

it('answers a pivot manager route 404 when its owner sits under another parent, and its own parent as the control', function (string $method, string $path, array $payload, int|string $control): void {
    $path = strtr($path, ['{c}' => '1']);
    $before = nmSnapshot();

    nmCall($method, '/nm-projects/2/nm-tasks/10/nm-labels'.$path, $payload)->assertNotFound();

    expect(nmSnapshot())->toBe($before)->and(NmManager::$built)->toBe([]);

    nmAssertReached(nmCall($method, '/nm-projects/1/nm-tasks/10/nm-labels'.$path, $payload), $control, 10);
})->with(nmLabelRoutes());

it('answers a two-level manager route 404 under the wrong grandparent or the wrong parent, and its own chain as the control', function (string $method, string $path, array $payload, int|string $control): void {
    $path = strtr($path, ['{c}' => '4000', '{t}' => '4001']);
    $before = nmSnapshot();

    nmCall($method, '/nm-projects/2/nm-tasks/10/nm-subtasks/100/nm-comments'.$path, $payload)->assertNotFound();
    nmCall($method, '/nm-projects/1/nm-tasks/20/nm-subtasks/100/nm-comments'.$path, $payload)->assertNotFound();
    nmCall($method, '/nm-projects/2/nm-tasks/20/nm-subtasks/100/nm-comments'.$path, $payload)->assertNotFound();

    expect(nmSnapshot())->toBe($before)->and(NmManager::$built)->toBe([]);

    nmAssertReached(nmCall($method, '/nm-projects/1/nm-tasks/10/nm-subtasks/100/nm-comments'.$path, $payload), $control, 100);
})->with(nmCommentRoutes());

/** @return array<string, array{string, string, array<string, mixed>}> */
function nmReads(): array
{
    return [
        'show' => ['GET', '/1000', []],
        'options' => ['GET', '/options/sibling', []],
        'associatable' => ['GET', '/associatable', []],
    ];
}

/** @return array<string, array{string, string, array<string, mixed>}> */
function nmWrites(): array
{
    return [
        'store' => ['POST', '', ['title' => 'New']],
        'update' => ['PUT', '/1000', ['title' => 'Renamed']],
        'destroy' => ['DELETE', '/1000', []],
        'associate' => ['POST', '/associate', ['recordId' => 5000]],
        'dissociate' => ['DELETE', '/1000/dissociate', []],
        'restore' => ['PUT', '/3000/restore', []],
    ];
}

it('refuses every read 403 when the parent allows neither view nor update, and answers it when the parent allows view alone', function (string $method, string $path, array $payload): void {
    Gate::policy(NmProject::class, NmProjectPolicy::class);
    NmPolicy::$denied[NmProjectPolicy::class] = ['view', 'update'];

    nmCall($method, '/nm-projects/1/nm-tasks/10/nm-comments'.$path, $payload)->assertForbidden();

    NmPolicy::$denied[NmProjectPolicy::class] = ['update'];

    nmCall($method, '/nm-projects/1/nm-tasks/10/nm-comments'.$path, $payload)->assertOk();
})->with(nmReads());

it('refuses every write 403 when the parent allows view alone or nothing, and when the owner refuses update, writing nothing', function (string $method, string $path, array $payload): void {
    Gate::policy(NmProject::class, NmProjectPolicy::class);
    Gate::policy(NmTask::class, NmTaskPolicy::class);
    $before = nmSnapshot();
    $url = '/nm-projects/1/nm-tasks/10/nm-comments'.$path;

    NmPolicy::$denied[NmProjectPolicy::class] = ['view', 'update'];
    nmCall($method, $url, $payload)->assertForbidden();

    NmPolicy::$denied[NmProjectPolicy::class] = ['update'];
    nmCall($method, $url, $payload)->assertForbidden();

    NmPolicy::$denied = [NmTaskPolicy::class => ['update']];
    nmCall($method, $url, $payload)->assertForbidden();

    expect(nmSnapshot())->toBe($before);

    NmPolicy::$denied = [NmProjectPolicy::class => ['view'], NmTaskPolicy::class => ['view']];
    nmCall($method, $url, $payload)->assertRedirect('/nm-projects/1/nm-tasks/10/edit');
})->with(nmWrites());

it('refuses a write the related model\'s policy refuses once the chain allows it, and lets the abilities it allows through', function (): void {
    Gate::policy(NmComment::class, NmCommentPolicy::class);
    NmPolicy::$denied[NmCommentPolicy::class] = ['create', 'delete'];

    nmCall('POST', '/nm-projects/1/nm-tasks/10/nm-comments', ['title' => 'New'])->assertForbidden();
    nmCall('DELETE', '/nm-projects/1/nm-tasks/10/nm-comments/1000')->assertForbidden();
    nmCall('PUT', '/nm-projects/1/nm-tasks/10/nm-comments/1000', ['title' => 'Renamed'])->assertRedirect();

    expect(NmComment::where('title', 'New')->exists())->toBeFalse()
        ->and(NmComment::find(1000)->title)->toBe('Renamed');
});

it('refuses a two-level manager 403 when the grandparent allows neither view nor update, and a write when the direct parent refuses update', function (): void {
    Gate::policy(NmProject::class, NmProjectPolicy::class);
    Gate::policy(NmTask::class, NmTaskPolicy::class);
    NmPolicy::$denied[NmProjectPolicy::class] = ['view', 'update'];

    nmCall('GET', '/nm-projects/1/nm-tasks/10/nm-subtasks/100/nm-comments/4000')->assertForbidden();
    nmCall('PUT', '/nm-projects/1/nm-tasks/10/nm-subtasks/100/nm-comments/4000', ['title' => 'x'])->assertForbidden();

    NmPolicy::$denied = [NmTaskPolicy::class => ['view', 'update']];

    nmCall('GET', '/nm-projects/1/nm-tasks/10/nm-subtasks/100/nm-comments/4000')->assertForbidden();

    NmPolicy::$denied = [NmTaskPolicy::class => ['update']];

    nmCall('GET', '/nm-projects/1/nm-tasks/10/nm-subtasks/100/nm-comments/4000')->assertOk();
    nmCall('PUT', '/nm-projects/1/nm-tasks/10/nm-subtasks/100/nm-comments/4000', ['title' => 'x'])->assertForbidden();

    expect(NmComment::find(4000)->title)->toBe('Sub comment');

    // A write asks the direct parent's update, as a nested resource's own write does; the
    // grandparent answers the boundary alone.
    NmPolicy::$denied = [NmProjectPolicy::class => ['update']];

    nmCall('PUT', '/nm-projects/1/nm-tasks/10/nm-subtasks/100/nm-comments/4000', ['title' => 'Renamed'])->assertRedirect('/nm-projects/1/nm-tasks/10/nm-subtasks/100/edit');

    expect(NmComment::find(4000)->title)->toBe('Renamed');
});

it('refuses a nested manager write 419 without a csrf token and takes it with one', function (): void {
    Route::middleware('web')->group(fn () => NmTaskCommentsManager::routes(NmTaskResource::class));
    nmEnforceCsrf();

    $this->put('/nm-projects/1/nm-tasks/10/nm-comments/1000', ['title' => 'Forged'])->assertStatus(419);

    expect(NmComment::find(1000)->title)->toBe('Alpha comment');

    $this->startSession();
    $encrypter = app('encrypter');
    $this->withHeader('X-XSRF-TOKEN', $encrypter->encrypt(CookieValuePrefix::create('XSRF-TOKEN', $encrypter->getKey()).session()->token(), false));

    $this->put('/nm-projects/1/nm-tasks/10/nm-comments/1000', ['title' => 'Renamed'])->assertRedirect('/nm-projects/1/nm-tasks/10/edit');

    expect(NmComment::find(1000)->title)->toBe('Renamed');
});

it('answers the options route and the pickers for the owner alone', function (): void {
    expect(nmCall('GET', '/nm-projects/1/nm-tasks/10/nm-comments/options/sibling')->json())->toBe([['value' => 10, 'label' => 'Alpha task']])
        ->and(nmCall('GET', '/nm-projects/2/nm-tasks/20/nm-comments/options/sibling')->json())->toBe([['value' => 20, 'label' => 'Beta task']]);

    $attachable = array_column(nmCall('GET', '/nm-projects/1/nm-tasks/10/nm-labels/attachable')->json(), 'label');

    expect($attachable)->toBe(['Blue', 'Green'])->not->toContain('Red')
        ->and(array_column(nmCall('GET', '/nm-projects/2/nm-tasks/20/nm-labels/attachable')->json(), 'label'))->toBe(['Green', 'Red']);

    $associatable = array_column(nmCall('GET', '/nm-projects/1/nm-tasks/10/nm-comments/associatable')->json(), 'label');

    expect($associatable)->toContain('Beta comment', 'Loose comment')->not->toContain('Alpha comment');
});

it('keeps a manager under a non-nested owner as it was', function (): void {
    nmCall('POST', '/nm-projects/1/nm-work', ['title' => 'Planned'])->assertRedirect('/nm-projects/1/edit');
    nmCall('PUT', '/nm-projects/2/nm-work/10', ['title' => 'Hijacked'])->assertNotFound();
    nmCall('GET', '/nm-projects/1/nm-work/10')->assertOk()->assertJsonPath('title', 'Alpha task');

    expect(NmTask::where('title', 'Planned')->value('project_id'))->toBe(1)
        ->and(NmTask::find(10)->title)->toBe('Alpha task');
});

it('refuses at registration an explicit prefix that omits an ancestor parameter, and takes one that carries them all', function (): void {
    expect(fn () => NmSubtaskCommentsManager::routes(NmSubtaskResource::class, 'flat/{nm_task}/subs'))->toThrow(LogicException::class, 'nm_project');

    NmSubtaskCommentsManager::routes(NmSubtaskResource::class, 'ok/{nm_project}/{nm_task}/subs');

    expect(Route::getRoutes()->match(Request::create('/ok/1/10/subs/100/nm-comments', 'POST'))->uri())->toBe('ok/{nm_project}/{nm_task}/subs/{record}/nm-comments');
});

it('refuses at registration a manager whose store route an existing route would shadow, and takes a distinct one', function (): void {
    expect(fn () => NmTaskCommentsTwin::routes(NmTaskResource::class))->toThrow(LogicException::class, 'shadow');
    NmTaskCommentsManager::routes(NmTaskResource::class);

    NmTaskCommentsManager::routes(NmTaskResource::class, 'elsewhere/{nm_project}/tasks');

    expect(Route::getRoutes()->match(Request::create('/elsewhere/1/tasks/10/nm-comments', 'POST'))->uri())->toContain('elsewhere');
});
