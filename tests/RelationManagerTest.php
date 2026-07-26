<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Fields\TextInput;

/**
 * Relation managers (ADR-0037 R1/R2). Real models on in-memory sqlite, because
 * the load-bearing claim is that a child is unreachable from the wrong parent,
 * and only a real relation can prove that.
 */
class RmProject extends Model
{
    protected $table = 'rm_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<RmTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(RmTask::class, 'project_id');
    }

    /** @return BelongsToMany<RmTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(RmTag::class, 'rm_project_tag', 'project_id', 'tag_id');
    }

    /** @return BelongsTo<RmTask, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(RmTask::class, 'lead_id');
    }
}

class RmTask extends Model
{
    protected $table = 'rm_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

class RmTag extends Model
{
    protected $table = 'rm_tags';

    protected $guarded = [];

    public $timestamps = false;
}

class RmProjectResource extends Resource
{
    protected static ?string $model = RmProject::class;

    protected static ?string $slug = 'rm-projects';

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table->query(RmProject::query())->columns([TextColumn::make('name')]);
    }
}

class TasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $storeRequest = RmTaskRequest::class;

    protected static ?string $updateRequest = RmTaskRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')->sortable()]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')]);
    }
}

class TagsRelationManager extends RelationManager
{
    protected static string $relationship = 'tags';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

class LeadRelationManager extends RelationManager
{
    protected static string $relationship = 'lead';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')]);
    }
}

class MissingRelationManager extends RelationManager
{
    protected static string $relationship = 'nope';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')]);
    }
}

class RmTaskRequest extends FormRequest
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

beforeEach(function () {
    Schema::create('rm_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->unsignedBigInteger('lead_id')->nullable();
    });

    Schema::create('rm_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('title');
    });

    Schema::create('rm_tags', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    Schema::create('rm_project_tag', function (Blueprint $table): void {
        $table->foreignId('project_id');
        $table->foreignId('tag_id');
    });

    RmProject::insert([['id' => 1, 'name' => 'Apollo'], ['id' => 2, 'name' => 'Zephyr']]);
    RmTask::insert([
        ['id' => 10, 'project_id' => 1, 'title' => 'Ours'],
        ['id' => 20, 'project_id' => 2, 'title' => 'Theirs'],
    ]);
});

// THE SECURITY PIN. Everything else in this file is convenience; this is the
// reason the class exists rather than a documented pattern.

it('refuses a child belonging to a different parent', function () {
    $apollo = RmProject::find(1);

    // Task 10 is Apollo's and resolves...
    expect(TasksRelationManager::resolveRecord($apollo, 10)->title)->toBe('Ours');

    // ...task 20 is Zephyr's and is a 404 from Apollo, indistinguishable from a
    // key that does not exist at all. Telling those apart would confirm another
    // parent's record exists.
    expect(fn () => TasksRelationManager::resolveRecord($apollo, 20))
        ->toThrow(ModelNotFoundException::class)
        ->and(fn () => TasksRelationManager::resolveRecord($apollo, 9999))
        ->toThrow(ModelNotFoundException::class);
});

it('scopes the table query to the parent relation', function () {
    app()->instance('request', new Request);

    $rows = TasksRelationManager::getTable(RmProject::find(1))->toNode()['props']['rows'];

    expect(array_column($rows, 'title'))->toBe(['Ours']);
});

it('creates through the relation so a payload cannot reparent the child', function () {
    $apollo = RmProject::find(1);

    // project_id in the payload is ignored: the relation sets the key.
    $task = TasksRelationManager::handleRecordCreation($apollo, ['title' => 'New', 'project_id' => 2]);

    expect($task->project_id)->toBe(1);
});

// Relationship type support (R2).

it('accepts a HasMany relationship', function () {
    expect(TasksRelationManager::getRelationship(RmProject::find(1)))->toBeInstanceOf(HasMany::class);
});

it('refuses the relationship types v1 does not manage', function () {
    $project = RmProject::find(1);

    expect(fn () => TagsRelationManager::getRelationship($project))
        ->toThrow(InvalidArgumentException::class, 'v1 manages HasMany and MorphMany only')
        ->and(fn () => LeadRelationManager::getRelationship($project))
        ->toThrow(InvalidArgumentException::class, 'v1 manages HasMany and MorphMany only');
});

it('names the BelongsToMany it refused, so the message is actionable', function () {
    expect(fn () => TagsRelationManager::getRelationship(RmProject::find(1)))
        ->toThrow(InvalidArgumentException::class, 'which is a BelongsToMany');
});

it('refuses a relationship the parent does not define', function () {
    expect(fn () => MissingRelationManager::getRelationship(RmProject::find(1)))
        ->toThrow(InvalidArgumentException::class, 'which RmProject does not define');
});

// The T1 tie-in: a relation manager namespaces its table automatically, the way
// v5 auto-assigns a queryStringIdentifier to every relation manager.

it('gives its table a query string identity derived from the relationship', function () {
    app()->instance('request', new Request);

    expect(TasksRelationManager::getQueryStringIdentifier())->toBe('tasks')
        ->and(TasksRelationManager::getTable(RmProject::find(1))->toNode()['props']['queryStringIdentifier'])
        ->toBe('tasks');
});

it('reads its own namespace, not the parent table bare keys', function () {
    RmTask::insert([
        ['id' => 11, 'project_id' => 1, 'title' => 'Beta'],
        ['id' => 12, 'project_id' => 1, 'title' => 'Alpha'],
    ]);

    app()->instance('request', Request::create('/p?sort=-title&tasks[sort]=title'));

    $rows = TasksRelationManager::getTable(RmProject::find(1))->toNode()['props']['rows'];

    // Ascending by the nested namespace, NOT descending by the parent's bare sort.
    expect(array_column($rows, 'title'))->toBe(['Alpha', 'Beta', 'Ours']);
});

// Route registration and naming.

it('registers parent-scoped routes with derived names', function () {
    TasksRelationManager::routes(RmProjectResource::class);

    $names = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route): bool => str_starts_with((string) $route->getName(), 'rm-projects.tasks.'))
        ->mapWithKeys(fn ($route): array => [$route->getName() => $route->methods()[0].' '.$route->uri()])
        ->all();

    expect($names)->toBe([
        'rm-projects.tasks.store' => 'POST rm-projects/{record}/tasks',
        'rm-projects.tasks.bulkDestroy' => 'POST rm-projects/{record}/tasks/bulk-destroy',
        'rm-projects.tasks.show' => 'GET rm-projects/{record}/tasks/{child}',
        'rm-projects.tasks.update' => 'PUT rm-projects/{record}/tasks/{child}',
        'rm-projects.tasks.destroy' => 'DELETE rm-projects/{record}/tasks/{child}',
    ]);
});

it('stamps the manager and resource on every relation route', function () {
    TasksRelationManager::routes(RmProjectResource::class);

    // The name lookup table is built lazily, so a route registered inside the
    // test is invisible to getByName() until it is refreshed (the ADR-0029
    // gotcha).
    Route::getRoutes()->refreshNameLookups();

    $route = Route::getRoutes()->getByName('rm-projects.tasks.store');

    expect($route->defaults['relationManager'])->toBe(TasksRelationManager::class)
        ->and($route->defaults['resource'])->toBe(RmProjectResource::class);
});

it('builds mutation urls with the parent bound and the child left as a placeholder', function () {
    TasksRelationManager::routes(RmProjectResource::class);

    $parent = RmProject::find(1);

    expect(TasksRelationManager::getUrl(RmProjectResource::class, 'store', $parent))
        ->toBe('/rm-projects/1/tasks')
        ->and(TasksRelationManager::getUrl(RmProjectResource::class, 'destroy', $parent))
        ->toBe('/rm-projects/1/tasks/{key}')
        ->and(TasksRelationManager::getUrl(RmProjectResource::class, 'bulkDestroy', $parent))
        ->toBe('/rm-projects/1/tasks/bulk-destroy');
});

it('refuses an unknown action name', function () {
    expect(fn () => TasksRelationManager::getUrl(RmProjectResource::class, 'attach', RmProject::find(1)))
        ->toThrow(InvalidArgumentException::class, 'Unknown relation manager action "attach"');
});

it('fails registration when a mutation route would ship without its FormRequest', function () {
    expect(fn () => TagsRelationManager::routes(RmProjectResource::class))
        ->toThrow(RuntimeException::class, 'must declare $storeRequest naming a FormRequest');
});

it('refuses a manager that declares no relationship', function () {
    $manager = new class extends RelationManager
    {
        public function table(Table $table): Table
        {
            return $table->columns([TextColumn::make('x')]);
        }
    };

    expect(fn () => $manager::getRelationshipName())
        ->toThrow(RuntimeException::class, 'must declare a $relationship');
});

it('paths child routes under an overridden prefix while naming them by the slug', function () {
    // The resource is registered at /oriel-projects but its slug is
    // rm-projects, so the child routes must follow the PATH and the names must
    // follow the SLUG, exactly as Resource::routes() splits them.
    TasksRelationManager::routes(RmProjectResource::class, 'oriel-projects');

    // Routes accumulate across tests in one process and names are not unique
    // across registrations, so match on the URI rather than the name lookup.
    $uris = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route): bool => $route->getName() === 'rm-projects.tasks.store')
        ->map(fn ($route): string => $route->uri())
        ->all();

    expect($uris)->toContain('oriel-projects/{record}/tasks');
});
