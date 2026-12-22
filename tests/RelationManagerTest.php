<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\ModalTableSelect;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Schema\Enums\Operation;

/**
 * Relation managers. Real models on in-memory sqlite, because the load-bearing claim is that a
 * child is unreachable from the wrong parent, and only a real relation can prove that.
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
        return $this->belongsToMany(RmTag::class, 'rm_project_tag', 'project_id', 'tag_id')
            ->withPivot('role');
    }

    /** @return MorphToMany<RmLabel, $this> */
    public function labels(): MorphToMany
    {
        return $this->morphToMany(RmLabel::class, 'labelable', 'rm_labelables', 'labelable_id', 'label_id')
            ->withPivot('role');
    }

    /** @return HasManyThrough<RmComment, RmTask, $this> */
    public function comments(): HasManyThrough
    {
        return $this->hasManyThrough(RmComment::class, RmTask::class, 'project_id', 'task_id');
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

class RmLabel extends Model
{
    protected $table = 'rm_labels';

    protected $guarded = [];

    public $timestamps = false;
}

class RmComment extends Model
{
    protected $table = 'rm_comments';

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

    protected static ?string $recordTitleAttribute = 'title';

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

/** A manager whose own table() titles its rows, over the title attribute the manager declares. */
class TitledTasksRelationManager extends TasksRelationManager
{
    public function table(Table $table): Table
    {
        return parent::table($table)->recordTitle(fn (Model $record): string => "Task {$record->getAttribute('title')}");
    }
}

/**
 * A picker narrowed by modifyPickerQuery(). The scope excludes Gamma, so the read path and the
 * write path can be asked the same question separately.
 */
class ScopedTagsRelationManager extends RelationManager
{
    protected static string $relationship = 'tags';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $attachRequest = RmTagRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }

    public static function modifyPickerQuery(Builder $query, string $search): Builder
    {
        return $query->where('name', '!=', 'Gamma');
    }
}

class ScopedTasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $recordTitleAttribute = 'title';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')]);
    }

    public static function modifyPickerQuery(Builder $query, string $search): Builder
    {
        return $query->where('title', '!=', 'Unassignable');
    }
}

class TagsRelationManager extends RelationManager
{
    protected static string $relationship = 'tags';

    protected static ?string $storeRequest = RmTagRequest::class;

    protected static ?string $updateRequest = RmTagRequest::class;

    protected static ?string $attachRequest = RmTagRequest::class;

    protected static ?string $recordTitleAttribute = 'name';

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name'),
            TextColumn::make('pivot.role'),
        ]);
    }
}

/** A grouped manager whose group checkbox spans pages. */
class GroupedTagsRelationManager extends RelationManager
{
    protected static string $relationship = 'tags';

    protected static ?string $recordTitleAttribute = 'name';

    public function table(Table $table): Table
    {
        return $table
            ->columns([TextColumn::make('name'), TextColumn::make('pivot.role')])
            ->groups([Group::make('name')])
            ->defaultGroup('name')
            ->toolbarActions([BulkAction::make('Detach selected')->action('/tags/detach')]);
    }
}

/** The same, keyed by pivot rows. */
class GroupedDuplicateTagsRelationManager extends GroupedTagsRelationManager
{
    protected static bool $allowsDuplicates = true;
}

/**
 * A picker whose search reads one declared column that is not the title attribute. "alpha" is
 * Beta's code, so this manager must answer Beta where a fallback to the title answers Alpha.
 */
class CodeSearchTagsRelationManager extends RelationManager
{
    protected static string $relationship = 'tags';

    protected static ?string $recordTitleAttribute = 'name';

    /** @var list<string>|null */
    protected static ?array $recordSelectSearchColumns = ['code'];

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

/** The same, ORing the title attribute and the code. */
class BothColumnsTagsRelationManager extends RelationManager
{
    protected static string $relationship = 'tags';

    protected static ?string $recordTitleAttribute = 'name';

    /** @var list<string>|null */
    protected static ?array $recordSelectSearchColumns = ['name', 'code'];

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

/** The picker whose options ride the modal. */
class PreloadedTagsRelationManager extends RelationManager
{
    protected static string $relationship = 'tags';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $storeRequest = RmTagRequest::class;

    protected static ?string $updateRequest = RmTagRequest::class;

    protected static bool $preloadRecordSelect = true;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

class ScopedTableSelectTagsRelationManager extends ScopedTagsRelationManager
{
    protected static ?string $recordSelectTable = RmTagPickerTable::class;
}

class TableSelectTagsRelationManager extends PreloadedTagsRelationManager
{
    protected static ?string $recordSelectTable = RmTagPickerTable::class;
}

final class RmTagPickerTable
{
    public static function configure(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

/** The same relationship, managed under the duplicates regime. */
class DuplicateTagsRelationManager extends RelationManager
{
    protected static string $relationship = 'tags';

    protected static ?string $storeRequest = RmTagRequest::class;

    protected static ?string $updateRequest = RmTagRequest::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static bool $allowsDuplicates = true;

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name'),
            TextColumn::make('pivot.role'),
        ]);
    }
}

class LabelsRelationManager extends RelationManager
{
    protected static string $relationship = 'labels';

    protected static ?string $storeRequest = RmTagRequest::class;

    protected static ?string $updateRequest = RmTagRequest::class;

    protected static ?string $recordTitleAttribute = 'name';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name'), TextColumn::make('pivot.role')]);
    }
}

class CommentsRelationManager extends RelationManager
{
    protected static string $relationship = 'comments';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('body')]);
    }
}

/** No $attachRequest, so pivot fields on its attach action are refused. */
class UnguardedTagsRelationManager extends RelationManager
{
    protected static string $relationship = 'tags';

    protected static ?string $storeRequest = RmTagRequest::class;

    protected static ?string $updateRequest = RmTagRequest::class;

    protected static ?string $recordTitleAttribute = 'name';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

/** A table that scopes its rows, so a bulk claim can name a row the reader was never shown. */
class ReadScopedTasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $storeRequest = RmTaskRequest::class;

    protected static ?string $updateRequest = RmTaskRequest::class;

    protected static ?string $recordTitleAttribute = 'title';

    public function table(Table $table): Table
    {
        return $table
            ->columns([TextColumn::make('title')])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('title', '!=', 'Locked'));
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

class RmTagRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['sometimes', 'string'], 'role' => ['sometimes', 'string']];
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
        // Nullable, because dissociate nulls it.
        $table->foreignId('project_id')->nullable();
        $table->string('title');
    });

    Schema::create('rm_comments', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('task_id');
        $table->string('body');
    });

    Schema::create('rm_tags', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        // The picker search staging column. Each code names a different tag than its own row's
        // name would match, so a search that reads the title attribute instead of the declared
        // columns returns the wrong record rather than none, which keeps the mutation check
        // non-degenerate.
        $table->string('code')->nullable();
    });

    // An id on the pivot, because the duplicates regime keys rows by it.
    Schema::create('rm_project_tag', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->foreignId('tag_id');
        $table->string('role')->nullable();
    });

    Schema::create('rm_labels', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    Schema::create('rm_labelables', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('label_id');
        $table->morphs('labelable');
        $table->string('role')->nullable();
    });

    RmProject::insert([['id' => 1, 'name' => 'Apollo'], ['id' => 2, 'name' => 'Zephyr']]);
    RmTask::insert([
        ['id' => 10, 'project_id' => 1, 'title' => 'Ours'],
        ['id' => 20, 'project_id' => 2, 'title' => 'Theirs'],
    ]);
    RmTag::insert([
        // "alpha" is Beta's code and Alpha's name. A picker searching its declared column must
        // therefore answer Beta, and one that fell back to the title attribute answers Alpha: both
        // non-empty, and different records, so a mutant here cannot pass by returning nothing.
        ['id' => 100, 'name' => 'Alpha', 'code' => 'zeta'],
        ['id' => 200, 'name' => 'Beta', 'code' => 'alpha'],
        ['id' => 300, 'name' => 'Gamma', 'code' => 'omega'],
    ]);
    RmLabel::insert([['id' => 1, 'name' => 'Urgent'], ['id' => 2, 'name' => 'Later']]);
});

// The security pin. Everything else in this file is convenience; this is why the class
// exists rather than a documented pattern.

it('refuses a child belonging to a different parent', function () {
    $apollo = RmProject::find(1);

    expect(TasksRelationManager::resolveRecord($apollo, 10)->title)->toBe('Ours');

    // Task 20 is Zephyr's and is a 404 from Apollo, indistinguishable from a key that does not
    // exist at all. Telling those apart would confirm another parent's record exists.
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

it('names each row by its title attribute, so a row link over a blank cell still has a name', function () {
    app()->instance('request', new Request);

    $rows = TasksRelationManager::getTable(RmProject::find(1))->toNode()['props']['rows'];

    expect(array_column($rows, '_label'))->toBe(['Ours']);
});

it('lets a manager\'s own table() name its rows, over its title attribute', function () {
    app()->instance('request', new Request);

    $rows = TitledTasksRelationManager::getTable(RmProject::find(1))->toNode()['props']['rows'];

    expect(array_column($rows, '_label'))->toBe(['Task Ours']);
});

it('creates through the relation so a payload cannot reparent the child', function () {
    $apollo = RmProject::find(1);

    // project_id in the payload is ignored: the relation sets the key.
    $task = TasksRelationManager::handleRecordCreation($apollo, ['title' => 'New', 'project_id' => 2]);

    expect($task->project_id)->toBe(1);
});

it('accepts a HasMany relationship', function () {
    expect(TasksRelationManager::getRelationship(RmProject::find(1)))->toBeInstanceOf(HasMany::class);
});

// Pivot relationships are accepted. What the refusal pins for what is still refused is that it
// names what it got and what is supported.

it('accepts the two pivot relationship types', function () {
    expect(TagsRelationManager::getRelationship(RmProject::find(1)))->toBeInstanceOf(BelongsToMany::class)
        ->and(LabelsRelationManager::getRelationship(RmProject::find(1)))->toBeInstanceOf(MorphToMany::class);
});

// Amended 2026-11-26 (ADR-0162): HasManyThrough was refused here on the ground that nothing can be
// created through one; v5's CreateAction saves through one, so it is accepted and only BelongsTo
// stays refused. The through manager's own tests are in ThroughRelationManagerTest.

it('refuses the relationship types a relation manager still does not manage, and accepts a through one', function () {
    $project = RmProject::find(1);

    expect(fn () => LeadRelationManager::getRelationship($project))
        ->toThrow(InvalidArgumentException::class, 'A relation manager manages HasMany, MorphMany, BelongsToMany, MorphToMany, HasManyThrough and HasOneThrough.')
        ->and(CommentsRelationManager::getRelationship($project))->toBeInstanceOf(HasManyThrough::class);
});

it('names the relationship type it refused, so the message is actionable', function () {
    expect(fn () => LeadRelationManager::getRelationship(RmProject::find(1)))
        ->toThrow(InvalidArgumentException::class, 'which is a BelongsTo');
});

it('refuses a relationship the parent does not define', function () {
    expect(fn () => MissingRelationManager::getRelationship(RmProject::find(1)))
        ->toThrow(InvalidArgumentException::class, 'which RmProject does not define');
});

// A relation manager namespaces its table automatically, the way v5 auto-assigns a
// queryStringIdentifier to every relation manager.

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

it('registers parent-scoped routes with derived names', function () {
    TasksRelationManager::routes(RmProjectResource::class);

    $names = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route): bool => str_starts_with((string) $route->getName(), 'rm-projects.tasks.'))
        ->mapWithKeys(fn ($route): array => [$route->getName() => $route->methods()[0].' '.$route->uri()])
        ->all();

    // The associate family first (tasks is a HasMany, and routes register per relationship
    // family), then the CRUD set. The order is asserted rather than incidental: the literal
    // segments have to precede the bare {child} or the wildcard swallows them, which the
    // resolution test above pins.
    expect($names)->toBe([
        'rm-projects.tasks.associate' => 'POST rm-projects/{record}/tasks/associate',
        'rm-projects.tasks.bulkDissociate' => 'POST rm-projects/{record}/tasks/bulk-dissociate',
        'rm-projects.tasks.associatable' => 'GET rm-projects/{record}/tasks/associatable',
        'rm-projects.tasks.dissociate' => 'DELETE rm-projects/{record}/tasks/{child}/dissociate',
        'rm-projects.tasks.store' => 'POST rm-projects/{record}/tasks',
        'rm-projects.tasks.bulkDestroy' => 'POST rm-projects/{record}/tasks/bulk-destroy',
        'rm-projects.tasks.export' => 'POST rm-projects/{record}/tasks/export/{exportAction}',
        'rm-projects.tasks.import' => 'POST rm-projects/{record}/tasks/import/{importAction}',
        'rm-projects.tasks.import-upload' => 'POST rm-projects/{record}/tasks/import/{importAction}/upload',
        'rm-projects.tasks.import-example' => 'GET rm-projects/{record}/tasks/import/{importAction}/example',
        'rm-projects.tasks.options' => 'GET rm-projects/{record}/tasks/options/{field}',
        'rm-projects.tasks.tabBadges' => 'GET rm-projects/{record}/tasks/tab-badges',
        'rm-projects.tasks.show' => 'GET rm-projects/{record}/tasks/{child}',
        'rm-projects.tasks.update' => 'PUT rm-projects/{record}/tasks/{child}',
        'rm-projects.tasks.destroy' => 'DELETE rm-projects/{record}/tasks/{child}',
    ]);
});

it('registers the attach family, and only it, for a pivot relationship', function () {
    TagsRelationManager::routes(RmProjectResource::class);

    $names = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route): bool => str_starts_with((string) $route->getName(), 'rm-projects.tags.'))
        ->mapWithKeys(fn ($route): array => [$route->getName() => $route->methods()[0].' '.$route->uri()])
        ->all();

    expect($names)->toBe([
        'rm-projects.tags.attach' => 'POST rm-projects/{record}/tags/attach',
        'rm-projects.tags.bulkDetach' => 'POST rm-projects/{record}/tags/bulk-detach',
        'rm-projects.tags.attachable' => 'GET rm-projects/{record}/tags/attachable',
        'rm-projects.tags.detach' => 'DELETE rm-projects/{record}/tags/{child}/detach',
        'rm-projects.tags.store' => 'POST rm-projects/{record}/tags',
        'rm-projects.tags.bulkDestroy' => 'POST rm-projects/{record}/tags/bulk-destroy',
        'rm-projects.tags.export' => 'POST rm-projects/{record}/tags/export/{exportAction}',
        'rm-projects.tags.import' => 'POST rm-projects/{record}/tags/import/{importAction}',
        'rm-projects.tags.import-upload' => 'POST rm-projects/{record}/tags/import/{importAction}/upload',
        'rm-projects.tags.import-example' => 'GET rm-projects/{record}/tags/import/{importAction}/example',
        'rm-projects.tags.options' => 'GET rm-projects/{record}/tags/options/{field}',
        'rm-projects.tags.tabBadges' => 'GET rm-projects/{record}/tags/tab-badges',
        'rm-projects.tags.show' => 'GET rm-projects/{record}/tags/{child}',
        'rm-projects.tags.update' => 'PUT rm-projects/{record}/tags/{child}',
        'rm-projects.tags.destroy' => 'DELETE rm-projects/{record}/tags/{child}',
    ]);

    // The suppression needs its positive control, and it has one above: the
    // pivot family is present here and absent from the HasMany registration,
    // rather than merely absent from both.
    expect(array_keys($names))->not->toContain('rm-projects.tags.associate');
});

it('holds a bulk claim to the rows the manager table reaches, in either mode', function (string $route, array $envelope): void {
    Route::get('/rm-projects/{record}/edit', fn (): string => '')->name('rm-projects.edit');
    ReadScopedTasksRelationManager::routes(RmProjectResource::class);

    $project = RmProject::create(['name' => 'Apollo']);
    $locked = $project->tasks()->create(['title' => 'Locked']);
    $open = $project->tasks()->create(['title' => 'Open']);
    $envelope = $envelope['mode'] === 'explicit'
        ? $envelope + ['records' => [(string) $locked->getKey(), (string) $open->getKey()]]
        : $envelope;

    $this->post("/rm-projects/{$project->id}/tasks/{$route}", $envelope)->assertRedirect();

    expect(RmTask::find($open->getKey()))->toBeNull()
        ->and(RmTask::find($locked->getKey()))->not->toBeNull();
})->with([
    'an explicit claim naming a scoped out row' => ['bulk-destroy', ['mode' => 'explicit']],
    'a select all claim over the same table' => ['bulk-destroy', ['mode' => 'all']],
]);

it('refuses an oversized bulk claim with a 413 before it validates the claim entry by entry', function (): void {
    Route::get('/rm-projects/{record}/edit', fn (): string => '')->name('rm-projects.edit');
    ReadScopedTasksRelationManager::routes(RmProjectResource::class);
    $project = RmProject::create(['name' => 'Apollo']);

    // Arrays fail the per entry `string` rule with a 422, so a 413 proves the count was read first.
    $this->postJson("/rm-projects/{$project->id}/tasks/bulk-destroy", ['mode' => 'explicit', 'records' => array_fill(0, Table::MAX_CLAIMED_KEYS + 1, [])])->assertStatus(413);
    $this->postJson("/rm-projects/{$project->id}/tasks/bulk-destroy", ['mode' => 'explicit', 'records' => [[]]])->assertUnprocessable();
});

it('answers 413 to a select all claim whose deselected list passes the bound, and 422 to a malformed entry', function (): void {
    Route::get('/rm-projects/{record}/edit', fn (): string => '')->name('rm-projects.edit');
    ReadScopedTasksRelationManager::routes(RmProjectResource::class);
    $project = RmProject::create(['name' => 'Apollo']);

    $this->postJson("/rm-projects/{$project->id}/tasks/bulk-destroy", ['mode' => 'all', 'deselected' => array_fill(0, Table::MAX_CLAIMED_KEYS + 1, [])])->assertStatus(413);
    $this->postJson("/rm-projects/{$project->id}/tasks/bulk-destroy", ['mode' => 'all', 'deselected' => [[]]])->assertUnprocessable();
});

it('answers a live field\'s Precognition validation on a relation manager write without writing', function (bool $middleware): void {
    Route::get('/rm-projects/{record}/edit', fn (): string => '')->name('rm-projects.edit');
    $middleware
        ? Route::middleware(HandlePrecognitiveRequests::class)->group(fn () => TasksRelationManager::routes(RmProjectResource::class))
        : TasksRelationManager::routes(RmProjectResource::class);

    $project = RmProject::create(['name' => 'Apollo']);
    $task = $project->tasks()->create(['title' => 'Draft']);
    $headers = ['Precognition' => 'true', 'Precognition-Validate-Only' => 'title'];

    $this->putJson("/rm-projects/{$project->id}/tasks/{$task->id}", ['title' => 'Renamed on blur'], $headers)
        ->assertNoContent()
        ->assertHeader('Precognition-Success', 'true');
    $this->putJson("/rm-projects/{$project->id}/tasks/{$task->id}", ['title' => ''], $headers)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title']);
    $this->postJson("/rm-projects/{$project->id}/tasks", ['title' => 'Second'], $headers)->assertNoContent()->assertHeader('Precognition', 'true');
    $this->putJson("/rm-projects/{$project->id}/tasks/{$task->id}", ['title' => 'Renamed on blur'], $headers)->assertHeader('Precognition', 'true');

    expect($task->fresh()?->getAttribute('title'))->toBe('Draft')
        ->and($project->tasks()->count())->toBe(1);

    // The positive control: without the header the same write saves.
    $this->put("/rm-projects/{$project->id}/tasks/{$task->id}", ['title' => 'Renamed'])->assertRedirect();

    expect($task->fresh()?->getAttribute('title'))->toBe('Renamed');
})->with(['without the middleware' => false, 'with the middleware' => true]);

it('answers a live pivot field\'s Precognition validation on attach without attaching', function (): void {
    Route::get('/rm-projects/{record}/edit', fn (): string => '')->name('rm-projects.edit');
    TagsRelationManager::routes(RmProjectResource::class);

    $project = RmProject::create(['name' => 'Apollo']);
    $tag = RmTag::create(['name' => 'Urgent', 'code' => 'u']);
    $headers = ['Precognition' => 'true', 'Precognition-Validate-Only' => 'role'];

    $this->postJson("/rm-projects/{$project->id}/tags/attach", ['recordId' => $tag->id, 'role' => 5], $headers)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['role']);
    $this->postJson("/rm-projects/{$project->id}/tags/attach", ['role' => 'lead'], $headers)->assertNoContent();

    expect($project->tags()->count())->toBe(0);

    // The positive control: without the header the same write attaches.
    $this->post("/rm-projects/{$project->id}/tags/attach", ['recordId' => $tag->id, 'role' => 'lead'])->assertRedirect();

    expect($project->tags()->count())->toBe(1);
});

it('refuses an attach naming more record ids than a request may claim, and attaches one at the limit', function (): void {
    Route::get('/rm-projects/{record}/edit', fn (): string => '')->name('rm-projects.edit');
    TagsRelationManager::routes(RmProjectResource::class);

    $project = RmProject::create(['name' => 'Apollo']);
    $tag = RmTag::create(['name' => 'Urgent', 'code' => 'u']);

    $this->post("/rm-projects/{$project->id}/tags/attach", ['recordId' => array_map(strval(...), range(1, Table::MAX_CLAIMED_KEYS + 1)), 'role' => 'lead'])->assertStatus(413);

    expect($project->tags()->count())->toBe(0);

    $this->post("/rm-projects/{$project->id}/tags/attach", ['recordId' => $tag->id, 'role' => 'lead'])->assertRedirect();

    expect($project->tags()->count())->toBe(1);
});

it('draws a manager modal under the operation its route validates with, and any other under none', function (): void {
    Route::get('/rm-projects/{record}/edit', fn (): string => '')->name('rm-projects.edit');
    TasksRelationManager::routes(RmProjectResource::class);

    $fields = static fn (): array => [
        TextInput::make('title'),
        TextInput::make('code')->visibleOn(Operation::Create),
        TextInput::make('note')->visibleOn(Operation::Edit),
    ];
    $names = static fn (Action $action): array => array_column(array_column($action->toNode()['children'], 'props'), 'name');

    expect($names(Action::make('New task')->action('/rm-projects/1/tasks')->schema($fields())))->toBe(['title', 'code'])
        ->and($names(Action::make('Edit task')->action('/rm-projects/1/tasks/5')->method('put')->schema($fields())))->toBe(['title', 'note'])
        ->and($names(Action::make('Other')->action('/elsewhere')->schema($fields())))->toBe(['title']);
});

it('excludes Laravel\'s Precognition middleware from every manager write that answers Precognition itself', function (): void {
    TagsRelationManager::routes(RmProjectResource::class);
    Route::getRoutes()->refreshNameLookups();

    $excluded = static fn (string $name): bool => in_array(HandlePrecognitiveRequests::class, Route::getRoutes()->getByName($name)?->excludedMiddleware() ?? [], true);

    expect(array_map($excluded, ['rm-projects.tags.store', 'rm-projects.tags.update', 'rm-projects.tags.export', 'rm-projects.tags.import', 'rm-projects.tags.attach']))->toBe([true, true, true, true, true])
        // The positive control: a route that answers no Precognition keeps the group's middleware.
        ->and($excluded('rm-projects.tags.destroy'))->toBeFalse();
});

it('resolves the picker route rather than letting the child wildcard swallow it', function () {
    TagsRelationManager::routes(RmProjectResource::class);
    TasksRelationManager::routes(RmProjectResource::class);

    // The route being registered and named is not the route being reachable. The CRUD set ends in
    // a bare GET /{child} and Laravel resolves an ambiguous match in registration order, so the
    // literal picker segment has to come first. A name/uri map alone passes while every picker
    // request 404s into `show`.
    $resolve = static fn (string $path): ?string => Route::getRoutes()
        ->match(Request::create($path, 'GET'))
        ->getName();

    expect($resolve('/rm-projects/1/tags/attachable'))->toBe('rm-projects.tags.attachable')
        ->and($resolve('/rm-projects/1/tasks/associatable'))->toBe('rm-projects.tasks.associatable')
        // The positive control: a real child key still reaches show, so the picker wins by
        // registration order rather than by a broken wildcard.
        ->and($resolve('/rm-projects/1/tags/100'))->toBe('rm-projects.tags.show');
});

it('stamps the manager and resource on every relation route', function () {
    TasksRelationManager::routes(RmProjectResource::class);

    // The name lookup table is built lazily, so a route registered inside the test is invisible to
    // getByName() until it is refreshed.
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
    expect(fn () => TasksRelationManager::getUrl(RmProjectResource::class, 'sync', RmProject::find(1)))
        ->toThrow(InvalidArgumentException::class, 'Unknown relation manager action "sync"');
});

it('builds the attach family urls, with the child placeholder only where a row is named', function () {
    TagsRelationManager::routes(RmProjectResource::class);

    $parent = RmProject::find(1);

    expect(TagsRelationManager::getUrl(RmProjectResource::class, 'attach', $parent))
        ->toBe('/rm-projects/1/tags/attach')
        ->and(TagsRelationManager::getUrl(RmProjectResource::class, 'attachable', $parent))
        ->toBe('/rm-projects/1/tags/attachable')
        ->and(TagsRelationManager::getUrl(RmProjectResource::class, 'bulkDetach', $parent))
        ->toBe('/rm-projects/1/tags/bulk-detach')
        ->and(TagsRelationManager::getUrl(RmProjectResource::class, 'detach', $parent))
        ->toBe('/rm-projects/1/tags/{key}/detach');
});

it('fails registration when a mutation route would ship without its FormRequest', function () {
    expect(fn () => LeadRelationManager::routes(RmProjectResource::class))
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

// Attach/detach, the pivot surface, duplicates, and the associate family. Real models on
// real sqlite for the same reason the security pin uses them: a pivot row either exists or
// it does not.

/** @param  array<int, array<string, mixed>>  $rows */
function rmPivotRows(): array
{
    return DB::table('rm_project_tag')->orderBy('id')->get()->map(fn ($row): array => (array) $row)->all();
}

it('attaches a record with its pivot data', function () {
    $relation = TagsRelationManager::getRelationship(RmProject::find(1));

    expect(TagsRelationManager::handleAttach($relation, [100], ['role' => 'reviewer']))->toBe([100]);

    $rows = rmPivotRows();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['project_id'])->toBe(1)
        ->and($rows[0]['tag_id'])->toBe(100)
        ->and($rows[0]['role'])->toBe('reviewer');
});

it('attaches several records in one write, applying the same pivot row data to each', function () {
    $relation = TagsRelationManager::getRelationship(RmProject::find(1));

    TagsRelationManager::handleAttach($relation, [100, 200], ['role' => 'owner']);

    expect(array_column(rmPivotRows(), 'tag_id'))->toBe([100, 200])
        ->and(array_column(rmPivotRows(), 'role'))->toBe(['owner', 'owner']);
});

it('drops a key that names no record rather than writing a dangling pivot row', function () {
    $relation = TagsRelationManager::getRelationship(RmProject::find(1));

    expect(TagsRelationManager::handleAttach($relation, [9999], []))->toBe([])
        ->and(rmPivotRows())->toBe([]);
});

it('skips an already-attached key, so a crafted request cannot duplicate a pivot row', function () {
    $project = RmProject::find(1);
    $relation = TagsRelationManager::getRelationship($project);

    TagsRelationManager::handleAttach($relation, [100], ['role' => 'first']);

    // The picker excludes it; this is the same rule enforced on the write, which
    // is what stops two rows sharing a _key.
    expect(TagsRelationManager::handleAttach(TagsRelationManager::getRelationship($project), [100], ['role' => 'second']))
        ->toBe([])
        ->and(rmPivotRows())->toHaveCount(1)
        ->and(rmPivotRows()[0]['role'])->toBe('first');
});

it('detaches the pivot row and leaves the related record alone', function () {
    $project = RmProject::find(1);

    TagsRelationManager::handleAttach(TagsRelationManager::getRelationship($project), [100, 200], []);

    expect(TagsRelationManager::handleDetach(TagsRelationManager::getRelationship($project), [100]))->toBe(1)
        ->and(array_column(rmPivotRows(), 'tag_id'))->toBe([200])
        ->and(RmTag::find(100))->not->toBeNull();
});

it('cannot detach across the parent boundary', function () {
    $apollo = RmProject::find(1);
    $zephyr = RmProject::find(2);

    TagsRelationManager::handleAttach(TagsRelationManager::getRelationship($zephyr), [100], []);

    // Apollo detaching tag 100 removes nothing: detach is scoped to the
    // relation, so the pivot row it does not own is unreachable.
    expect(TagsRelationManager::handleDetach(TagsRelationManager::getRelationship($apollo), [100]))->toBe(0)
        ->and(rmPivotRows())->toHaveCount(1);
});

it('displays a pivot attribute through the pivot dot path', function () {
    app()->instance('request', new Request);

    $project = RmProject::find(1);
    TagsRelationManager::handleAttach(TagsRelationManager::getRelationship($project), [100], ['role' => 'reviewer']);

    $rows = TagsRelationManager::getTable(RmProject::find(1))->toNode()['props']['rows'];

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['name'])->toBe('Alpha')
        ->and($rows[0]['pivot.role'])->toBe('reviewer');
});

it('keeps the related model attributes intact beside the hydrated pivot', function () {
    app()->instance('request', new Request);

    $project = RmProject::find(1);
    TagsRelationManager::handleAttach(TagsRelationManager::getRelationship($project), [200], ['role' => 'owner']);

    $record = TagsRelationManager::resolveRecord(RmProject::find(1), 200);

    // The aliased pivot_* attributes are moved onto the pivot rather than left
    // on the record, which is what makes `name` still mean the tag's name.
    expect($record->name)->toBe('Beta')
        ->and($record->getAttributes())->not->toHaveKey('pivot_role')
        ->and($record->pivot->role)->toBe('owner');
});

it('merges the pivot attributes flat into the prefill and splits them back out on save', function () {
    $project = RmProject::find(1);
    $relation = TagsRelationManager::getRelationship($project);

    TagsRelationManager::handleAttach($relation, [100], ['role' => 'reviewer']);

    $record = TagsRelationManager::resolveRecord(RmProject::find(1), 100);

    // Fill: flat, as v5's EditAction merges it.
    expect(TagsRelationManager::getEditablePivotColumns($relation))->toBe(['role']);

    // SAVE: the pivot half lands on the pivot row, not on the tag.
    TagsRelationManager::handlePivotUpdate(
        TagsRelationManager::getRelationship(RmProject::find(1)),
        $record,
        ['role' => 'owner'],
    );

    expect(rmPivotRows()[0]['role'])->toBe('owner')
        ->and(RmTag::find(100)->name)->toBe('Alpha');
});

it('excludes already-attached records from the picker', function () {
    $project = RmProject::find(1);
    TagsRelationManager::handleAttach(TagsRelationManager::getRelationship($project), [100], []);

    $options = TagsRelationManager::attachableOptions(RmProject::find(1), '');

    expect(array_column($options, 'label'))->toBe(['Beta', 'Gamma']);
});

it('lists an attached record for a DIFFERENT parent, which is the exclusion positive control', function () {
    TagsRelationManager::handleAttach(TagsRelationManager::getRelationship(RmProject::find(2)), [100], []);

    // Attached to Zephyr, so still attachable to Apollo. Without this control,
    // the exclusion test above would pass just as happily on a picker that
    // returned nothing at all.
    expect(array_column(TagsRelationManager::attachableOptions(RmProject::find(1), ''), 'label'))
        ->toBe(['Alpha', 'Beta', 'Gamma']);
});

it('searches the picker by the declared record title attribute', function () {
    expect(array_column(TagsRelationManager::attachableOptions(RmProject::find(1), 'et'), 'label'))
        ->toBe(['Beta']);
});

it('answers the picker in the ADR-0031 pairs encoding', function () {
    expect(TagsRelationManager::attachableOptions(RmProject::find(1), 'Alpha'))
        ->toBe([['value' => 100, 'label' => 'Alpha']]);
});

describe('the picker levers (ADR-0061 V4)', function () {
    it('searches the DECLARED columns rather than the record title attribute', function () {
        // "alpha" is Beta's code and Alpha's name. Reading the declared column
        // answers Beta; falling back to the title answers Alpha. Both are
        // non-empty, which is what makes this a real reading.
        expect(array_column(CodeSearchTagsRelationManager::attachableOptions(RmProject::find(1), 'alpha'), 'label'))
            ->toBe(['Beta'])
            // The control, on the manager that declares nothing: the same term
            // answers Alpha, through v5's own title-attribute fallback.
            ->and(array_column(TagsRelationManager::attachableOptions(RmProject::find(1), 'alpha'), 'label'))
            ->toBe(['Alpha']);
    });

    it('ORs across every declared column', function () {
        expect(array_column(BothColumnsTagsRelationManager::attachableOptions(RmProject::find(1), 'alpha'), 'label'))
            ->toBe(['Alpha', 'Beta']);
    });

    /**
     * A LIKE metacharacter matches literally. An `addcslashes` escape with no `ESCAPE` clause
     * matches nothing on SQLite, which only a seeded metacharacter tells apart from a correct
     * picker.
     */
    it('matches a LIKE metacharacter literally, in the picker as in the form select', function () {
        RmTag::insert([
            ['id' => 400, 'name' => 'Delta 50% off', 'code' => 'pct'],
            ['id' => 500, 'name' => 'Delta 50 percent off', 'code' => 'decoy'],
            ['id' => 600, 'name' => 'Epsilon_1', 'code' => 'score'],
        ]);

        expect(array_column(TagsRelationManager::attachableOptions(RmProject::find(1), '%'), 'label'))
            ->toBe(['Delta 50% off'])
            ->and(array_column(TagsRelationManager::attachableOptions(RmProject::find(1), '_'), 'label'))
            ->toBe(['Epsilon_1'])
            // The decoy separates the literal from the wildcard expansion.
            ->and(array_column(TagsRelationManager::attachableOptions(RmProject::find(1), '50% off'), 'label'))
            ->toBe(['Delta 50% off'])
            // The positive control. The picker orders by its title attribute, and
            // a space sorts before a percent sign, so the decoy leads.
            ->and(array_column(TagsRelationManager::attachableOptions(RmProject::find(1), 'Delta'), 'label'))
            ->toBe(['Delta 50 percent off', 'Delta 50% off']);
    });

    it('refuses an empty declared column list rather than matching everything', function () {
        $manager = new class extends RelationManager
        {
            protected static string $relationship = 'tags';

            protected static ?string $recordTitleAttribute = 'name';

            /** @var list<string>|null */
            protected static ?array $recordSelectSearchColumns = [];

            public function table(Table $table): Table
            {
                return $table->columns([TextColumn::make('name')]);
            }
        };

        $manager::attachableOptions(RmProject::find(1), 'x');
    })->throws(RuntimeException::class, 'match every record');

    it('embeds the picker options in the modal under preloadRecordSelect, keeping the url for search', function () {
        PreloadedTagsRelationManager::routes(RmProjectResource::class);

        $node = PreloadedTagsRelationManager::attachAction(RmProjectResource::class, RmProject::find(1))->toNode();
        $picker = $node['children'][0];

        // options and optionsUrl coexist, which needs no protocol change.
        expect($picker['props']['name'])->toBe('recordId')
            ->and(array_column($picker['props']['options'], 'label'))->toBe(['Alpha', 'Beta', 'Gamma'])
            ->and($picker['props']['optionsUrl'])->toContain('attachable')
            // The field's own lazy gate never fires here: the picker declares no
            // relationship(), so there is no lazyOptions flag to reconcile.
            ->and($picker['props'])->not->toHaveKey('lazyOptions');
    });

    it('leaves the default picker empty on the wire, the positive control', function () {
        TagsRelationManager::routes(RmProjectResource::class);

        $picker = TagsRelationManager::attachAction(RmProjectResource::class, RmProject::find(1))->toNode()['children'][0];

        expect($picker['props'])->not->toHaveKey('options')
            ->and($picker['props']['optionsUrl'])->toContain('attachable');
    });

    it('excludes already-attached records from a PRELOADED picker too', function () {
        // The preload runs the same attachableOptions() the route does, so the
        // exclusion subquery and the scope travel with it rather than being
        // reimplemented for the eager path.
        RmProject::find(1)->tags()->attach(100, ['role' => 'primary']);

        PreloadedTagsRelationManager::routes(RmProjectResource::class);

        $picker = PreloadedTagsRelationManager::attachAction(RmProjectResource::class, RmProject::find(1))->toNode()['children'][0];

        expect(array_column($picker['props']['options'], 'label'))->toBe(['Beta', 'Gamma']);
    });
});

// The picker scope, on both of its paths. modifyPickerQuery() must shape the write as well as
// the options route, or a manager that narrowed its picker still accepts anything the client
// posts. v5 re-applies its own scope in the action handler before resolving the record. Each
// refusal below ships beside the positive control that proves the path can still write at all.

it('narrows the picker options by modifyPickerQuery', function () {
    expect(array_column(ScopedTagsRelationManager::attachableOptions(RmProject::find(1), ''), 'label'))
        ->toBe(['Alpha', 'Beta']);
});

it('refuses an attach of a key the picker scope excludes', function () {
    $relation = ScopedTagsRelationManager::getRelationship(RmProject::find(1));

    expect(ScopedTagsRelationManager::handleAttach($relation, [300], ['role' => 'sneak']))->toBe([])
        ->and(DB::table('rm_project_tag')->where('tag_id', 300)->count())->toBe(0);
});

it('still attaches a key the picker scope allows', function () {
    $relation = ScopedTagsRelationManager::getRelationship(RmProject::find(1));

    expect(ScopedTagsRelationManager::handleAttach($relation, [100], ['role' => 'reviewer']))->toBe([100])
        ->and(DB::table('rm_project_tag')->where('tag_id', 100)->count())->toBe(1);
});

it('refuses an attach that mixes an allowed key with an excluded one', function () {
    $relation = ScopedTagsRelationManager::getRelationship(RmProject::find(1));

    expect(ScopedTagsRelationManager::handleAttach($relation, [100, 300], ['role' => 'mixed']))->toBe([100])
        ->and(DB::table('rm_project_tag')->where('tag_id', 300)->count())->toBe(0);
});

it('refuses an associate of a key the picker scope excludes', function () {
    RmTask::insert([
        ['id' => 40, 'project_id' => null, 'title' => 'Unassignable'],
        ['id' => 50, 'project_id' => null, 'title' => 'Assignable'],
    ]);

    $relation = ScopedTasksRelationManager::getRelationship(RmProject::find(1));

    expect(ScopedTasksRelationManager::handleAssociate($relation, [40]))->toBe([])
        ->and(RmTask::find(40)->project_id)->toBeNull();
});

it('still associates a key the picker scope allows', function () {
    RmTask::insert([['id' => 50, 'project_id' => null, 'title' => 'Assignable']]);

    $relation = ScopedTasksRelationManager::getRelationship(RmProject::find(1));

    expect(ScopedTasksRelationManager::handleAssociate($relation, [50]))->toBe([50])
        ->and(RmTask::find(50)->project_id)->toBe(1);
});

it('leaves detach unscoped, so an already-related record the scope now excludes can still be removed', function () {
    // The scope narrows what may ENTER the relation, never what may leave it.
    // A record attached before the scope existed, or before it changed, must
    // stay removable or it would be stuck in the relation permanently.
    DB::table('rm_project_tag')->insert(['project_id' => 1, 'tag_id' => 300, 'role' => 'legacy']);

    $relation = ScopedTagsRelationManager::getRelationship(RmProject::find(1));

    expect(ScopedTagsRelationManager::handleDetach($relation, [300]))->toBe(1)
        ->and(DB::table('rm_project_tag')->where('tag_id', 300)->count())->toBe(0);
});

it('refuses a picker with no record title attribute declared', function () {
    expect(fn () => UnguardedTagsRelationManager::attachableOptions(RmProject::find(1), ''))
        ->not->toThrow(RuntimeException::class);

    // ...and one that truly declares none does refuse.
    expect(fn () => CommentsRelationManager::getRecordTitleAttribute())
        ->toThrow(RuntimeException::class, 'must declare $recordTitleAttribute');
});

it('keys rows by the pivot row under the duplicates regime', function () {
    app()->instance('request', new Request);

    $project = RmProject::find(1);
    $relation = DuplicateTagsRelationManager::getRelationship($project);

    DuplicateTagsRelationManager::handleAttach($relation, [100], ['role' => 'first']);
    DuplicateTagsRelationManager::handleAttach(
        DuplicateTagsRelationManager::getRelationship(RmProject::find(1)),
        [100],
        ['role' => 'second'],
    );

    $rows = DuplicateTagsRelationManager::getTable(RmProject::find(1))->toNode()['props']['rows'];

    // The same tag, twice, as two rows with DISTINCT keys. The renderer uses
    // _key as both its Vue key and its selection identity, so equal keys here
    // would make one checkbox tick two rows.
    expect($rows)->toHaveCount(2)
        ->and(array_column($rows, 'name'))->toBe(['Alpha', 'Alpha'])
        ->and(array_column($rows, 'pivot.role'))->toBe(['first', 'second'])
        ->and(array_column($rows, '_key'))->toBe(['1', '2']);
});

it('detaches one duplicate pivot row by its own key, leaving the other', function () {
    $project = RmProject::find(1);

    DuplicateTagsRelationManager::handleAttach(DuplicateTagsRelationManager::getRelationship($project), [100], ['role' => 'first']);
    DuplicateTagsRelationManager::handleAttach(DuplicateTagsRelationManager::getRelationship(RmProject::find(1)), [100], ['role' => 'second']);

    expect(DuplicateTagsRelationManager::handleDetach(DuplicateTagsRelationManager::getRelationship(RmProject::find(1)), ['1']))
        ->toBe(1)
        ->and(array_column(rmPivotRows(), 'role'))->toBe(['second']);
});

it('cannot detach another parent pivot row by its key under the duplicates regime', function () {
    DuplicateTagsRelationManager::handleAttach(DuplicateTagsRelationManager::getRelationship(RmProject::find(2)), [100], ['role' => 'theirs']);

    // Pivot row 1 belongs to Zephyr. Apollo resolves it through its own
    // relation first, finds nothing, and deletes nothing: newPivotStatement()
    // is not parent-scoped, so the resolution has to be.
    expect(DuplicateTagsRelationManager::handleDetach(DuplicateTagsRelationManager::getRelationship(RmProject::find(1)), ['1']))
        ->toBe(0)
        ->and(rmPivotRows())->toHaveCount(1);
});

it('resolves matching keys as pivot keys under the duplicates regime', function () {
    $project = RmProject::find(1);

    DuplicateTagsRelationManager::handleAttach(DuplicateTagsRelationManager::getRelationship($project), [100], []);
    DuplicateTagsRelationManager::handleAttach(DuplicateTagsRelationManager::getRelationship(RmProject::find(1)), [200], []);

    $table = DuplicateTagsRelationManager::getTable(RmProject::find(1));

    // Pivot keys 1 and 2, not tag keys 100 and 200: select-all-matching has to
    // speak the same identity the rows do.
    expect($table->matchingKeys(new Request))->toBe(['1', '2']);
});

it('keys rows by the related model when duplicates are not allowed', function () {
    app()->instance('request', new Request);

    TagsRelationManager::handleAttach(TagsRelationManager::getRelationship(RmProject::find(1)), [200], []);

    $rows = TagsRelationManager::getTable(RmProject::find(1))->toNode()['props']['rows'];

    expect(array_column($rows, '_key'))->toBe(['200']);
});

it('allows re-attaching the same record when duplicates are allowed', function () {
    $project = RmProject::find(1);

    DuplicateTagsRelationManager::handleAttach(DuplicateTagsRelationManager::getRelationship($project), [100], []);
    DuplicateTagsRelationManager::handleAttach(DuplicateTagsRelationManager::getRelationship(RmProject::find(1)), [100], []);

    expect(rmPivotRows())->toHaveCount(2);
});

it('keeps an attached record in the picker when duplicates are allowed', function () {
    DuplicateTagsRelationManager::handleAttach(DuplicateTagsRelationManager::getRelationship(RmProject::find(1)), [100], []);

    expect(array_column(DuplicateTagsRelationManager::attachableOptions(RmProject::find(1), ''), 'label'))
        ->toBe(['Alpha', 'Beta', 'Gamma']);
});

it('attaches a morph pivot row carrying its morph type', function () {
    $relation = LabelsRelationManager::getRelationship(RmProject::find(1));

    LabelsRelationManager::handleAttach($relation, [1], ['role' => 'flag']);

    $row = (array) DB::table('rm_labelables')->first();

    expect($row['label_id'])->toBe(1)
        ->and($row['labelable_id'])->toBe(1)
        ->and($row['labelable_type'])->toBe(RmProject::class)
        ->and($row['role'])->toBe('flag');
});

it('excludes an attached morph record without excluding another morph type row', function () {
    LabelsRelationManager::handleAttach(LabelsRelationManager::getRelationship(RmProject::find(1)), [1], []);

    // A row for a DIFFERENT morph parent type on the same pivot table must not
    // exclude the label from this parent's picker.
    DB::table('rm_labelables')->insert([
        'label_id' => 2,
        'labelable_id' => 1,
        'labelable_type' => RmTask::class,
    ]);

    expect(array_column(LabelsRelationManager::attachableOptions(RmProject::find(1), ''), 'label'))
        ->toBe(['Later']);
});

it('displays a morph pivot attribute through the same dot path', function () {
    app()->instance('request', new Request);

    LabelsRelationManager::handleAttach(LabelsRelationManager::getRelationship(RmProject::find(1)), [1], ['role' => 'flag']);

    $rows = LabelsRelationManager::getTable(RmProject::find(1))->toNode()['props']['rows'];

    expect($rows[0]['pivot.role'])->toBe('flag');
});

it('associates a record by setting its foreign key', function () {
    RmTask::insert([['id' => 30, 'project_id' => null, 'title' => 'Orphan']]);

    $relation = TasksRelationManager::getRelationship(RmProject::find(1));

    expect(TasksRelationManager::handleAssociate($relation, [30]))->toBe([30])
        ->and(RmTask::find(30)->project_id)->toBe(1);
});

it('dissociates a record by nulling its foreign key, and only through the parent', function () {
    $apollo = RmProject::find(1);

    expect(TasksRelationManager::handleDissociate(TasksRelationManager::getRelationship($apollo), [10]))->toBe(1)
        ->and(RmTask::find(10)->project_id)->toBeNull()
        // Task 20 belongs to Zephyr, so Apollo cannot reach it.
        ->and(TasksRelationManager::handleDissociate(TasksRelationManager::getRelationship(RmProject::find(1)), [20]))->toBe(0)
        ->and(RmTask::find(20)->project_id)->toBe(2);
});

it('dissociates in bulk through one scoped update', function () {
    RmTask::insert([['id' => 31, 'project_id' => 1, 'title' => 'Second']]);

    expect(TasksRelationManager::handleDissociate(TasksRelationManager::getRelationship(RmProject::find(1)), [10, 31], bulk: true))
        ->toBe(2)
        ->and(RmTask::whereNull('project_id')->pluck('id')->all())->toBe([10, 31]);
});

it('excludes records already associated to this parent from the associate picker', function () {
    RmTask::insert([['id' => 30, 'project_id' => null, 'title' => 'Orphan']]);

    // Task 10 is Apollo's already; task 20 is Zephyr's and task 30 is loose.
    // v5 excludes only what is already related to THIS parent, so both of the
    // others are offered.
    expect(array_column(TasksRelationManager::attachableOptions(RmProject::find(1), ''), 'label'))
        ->toBe(['Orphan', 'Theirs']);
});

// Construction-time refusals: the same capability as v5's click-time TypeError,
// with a failure an author can act on.

it('refuses an attach action on a relationship with no pivot row', function () {
    expect(fn () => TasksRelationManager::attachAction(RmProjectResource::class, RmProject::find(1)))
        ->toThrow(InvalidArgumentException::class, 'attachAction() is available on BelongsToMany and MorphToMany only');
});

it('refuses a detach action on a relationship with no pivot row', function () {
    expect(fn () => TasksRelationManager::detachBulkAction(RmProjectResource::class, RmProject::find(1)))
        ->toThrow(InvalidArgumentException::class, 'detachBulkAction() is available on BelongsToMany and MorphToMany only');
});

it('refuses an associate action on a pivot relationship', function () {
    expect(fn () => TagsRelationManager::associateAction(RmProjectResource::class, RmProject::find(1)))
        ->toThrow(InvalidArgumentException::class, 'associateAction() is available on HasMany and MorphMany only');
});

it('refuses pivot fields on an attach action with no FormRequest to validate them', function () {
    UnguardedTagsRelationManager::routes(RmProjectResource::class);

    expect(fn () => UnguardedTagsRelationManager::attachAction(
        RmProjectResource::class,
        RmProject::find(1),
        [TextInput::make('role')],
    ))->toThrow(InvalidArgumentException::class, 'must declare $attachRequest');
});

// The action nodes themselves: no new node type, which is the additivity claim.

it('builds the attach action as an ordinary modal-form action over the record select', function () {
    TagsRelationManager::routes(RmProjectResource::class);

    $node = TagsRelationManager::attachAction(
        RmProjectResource::class,
        RmProject::find(1),
        [TextInput::make('role')],
    )->toNode();

    expect($node['type'])->toBe('action')
        ->and($node['props']['action'])->toBe('/rm-projects/1/tags/attach')
        ->and($node['props']['label'])->toBe('Attach')
        ->and($node['props'])->not->toHaveKey('confirm')
        ->and(array_column($node['children'], 'type'))->toBe(['select', 'text-input'])
        ->and($node['children'][0]['props']['name'])->toBe('recordId')
        ->and($node['children'][0]['props']['optionsUrl'])->toBe('/rm-projects/1/tags/attachable')
        ->and($node['children'][0]['props']['searchable'])->toBeTrue();
});

it('builds the detach action as a confirm, keyed by the row', function () {
    TagsRelationManager::routes(RmProjectResource::class);

    $node = TagsRelationManager::detachAction(RmProjectResource::class, RmProject::find(1))->toNode();

    expect($node['type'])->toBe('action')
        ->and($node['props']['action'])->toBe('/rm-projects/1/tags/{key}/detach')
        ->and($node['props']['method'])->toBe('delete')
        ->and($node['props']['confirm'])->toBeTrue()
        ->and($node['props']['color'])->toBe('danger')
        ->and($node)->not->toHaveKey('children');
});

it('builds the bulk detach action as a bulk-action node', function () {
    TagsRelationManager::routes(RmProjectResource::class);

    $node = TagsRelationManager::detachBulkAction(RmProjectResource::class, RmProject::find(1))->toNode();

    expect($node['type'])->toBe('bulk-action')
        ->and($node['props']['action'])->toBe('/rm-projects/1/tags/bulk-detach')
        ->and($node['props']['confirm'])->toBeTrue();
});

it('offers a multiple picker on one field name, as v5 does', function () {
    TagsRelationManager::routes(RmProjectResource::class);

    $select = TagsRelationManager::recordSelect(RmProjectResource::class, RmProject::find(1), multiple: true)->toNode();

    expect($select['props']['name'])->toBe('recordId')
        ->and($select['props']['multiple'])->toBeTrue();
});

/**
 * The relation manager's static-context package-translation calls, every one in a `public
 * static` method. `chrome()` is static and the class uses the trait, so these assert the
 * cluster routes through the loud-miss guard. Without this a later edit could return a site
 * to `trans()` and nothing would notice, because a resolved key and a bypassed one render
 * identically.
 */
it('routes the relation manager chrome cluster through the loud-miss guard', function () {
    TagsRelationManager::routes(RmProjectResource::class);

    $parent = RmProject::find(1);
    $build = fn (): array => TagsRelationManager::recordSelect(RmProjectResource::class, $parent)->toNode();

    // Positive control FIRST: with translations loaded this resolves to real
    // English copy rather than to its own key name.
    expect($build()['props']['label'])->toBe('Record');

    // Remove only the key recordSelect() reads, leaving every other resources key loaded. Blanking
    // the namespace would prove nothing, because the other chrome() calls in the same node would
    // throw first and the assertion would pass with this site never routed.
    $group = require __DIR__.'/../resources/lang/en/resources.php';
    unset($group['record']);
    app('translator')->setLoaded(['oriel' => ['resources' => ['en' => $group]]]);

    expect($build)->toThrow(InvalidArgumentException::class, 'resources.record');
});

/*
 * The group checkbox's keys are read through the table's row-key iteration, which a pivot query
 * breaks twice over: the related table and the pivot both carry an `id`, and the pivot alias the
 * duplicates regime pages by is stripped off each hydrated model.
 */
it('carries a grouped pivot manager\'s keys where the related table and the pivot both have an id', function () {
    DB::table('rm_project_tag')->insert([
        ['project_id' => 1, 'tag_id' => 100, 'role' => 'lead'],
        ['project_id' => 1, 'tag_id' => 200, 'role' => 'member'],
        ['project_id' => 1, 'tag_id' => 300, 'role' => 'member'],
    ]);

    app()->instance('request', Request::create('/projects/1'));

    $groups = GroupedTagsRelationManager::getTable(RmProject::find(1))->toNode()['props']['groups'];

    expect(array_column($groups, 'keys', 'key'))->toBe(['Alpha' => ['100'], 'Beta' => ['200'], 'Gamma' => ['300']]);
});

it('pages a duplicates manager\'s group keys past the first thousand pivot rows', function () {
    $rows = [];

    for ($i = 0; $i < 1006; $i++) {
        $rows[] = ['project_id' => 1, 'tag_id' => 100, 'role' => 'r'.$i];
    }

    DB::table('rm_project_tag')->insert($rows);

    app()->instance('request', Request::create('/projects/1'));

    $groups = GroupedDuplicateTagsRelationManager::getTable(RmProject::find(1))->toNode()['props']['groups'];

    expect($groups[0]['key'])->toBe('Alpha')
        ->and($groups[0]['keys'])->toHaveCount(1006)
        ->and($groups[0]['keys'])->toBe(DB::table('rm_project_tag')->orderBy('id')->pluck('id')->map(fn (int $id): string => (string) $id)->all());
});

it('draws the attach picker as a modal table select over the configured table, without what is attached', function () {
    RmProject::find(1)->tags()->attach(100, ['role' => 'primary']);
    TableSelectTagsRelationManager::routes(RmProjectResource::class);

    $picker = TableSelectTagsRelationManager::recordSelect(RmProjectResource::class, RmProject::find(1));

    expect($picker)->toBeInstanceOf(ModalTableSelect::class)
        ->and($picker->getTable()->getQuery()?->pluck('name')->all())->toBe(['Beta', 'Gamma'])
        ->and(TagsRelationManager::recordSelect(RmProjectResource::class, RmProject::find(1)))->not->toBeInstanceOf(ModalTableSelect::class);
});

it('keeps the picker scope on a table select picker', function () {
    $picker = ScopedTableSelectTagsRelationManager::recordSelect(RmProjectResource::class, RmProject::find(1));

    expect($picker->getTable()->getQuery()?->pluck('name')->all())->toBe(['Alpha', 'Beta']);
});
