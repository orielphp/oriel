<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\RelationManagers\OwnedRelationManager;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Table;

class R2Project extends Model
{
    protected $table = 'r2_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<R2Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(R2Task::class, 'project_id');
    }

    /** @return HasMany<R2Task, $this> */
    public function workItems(): HasMany
    {
        return $this->hasMany(R2Task::class, 'project_id');
    }

    /** @return BelongsToMany<R2Tag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(R2Tag::class, 'r2_project_tag', 'project_id', 'tag_id');
    }
}

class R2Task extends Model
{
    use SoftDeletes;

    protected $table = 'r2_tasks';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<R2Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(R2Project::class, 'project_id');
    }

    /** @return HasMany<R2Subtask, $this> */
    public function subtasks(): HasMany
    {
        return $this->hasMany(R2Subtask::class, 'task_id');
    }
}

class R2Subtask extends Model
{
    protected $table = 'r2_subtasks';

    protected $guarded = [];

    public $timestamps = false;
}

class R2Tag extends Model
{
    protected $table = 'r2_tags';

    protected $guarded = [];

    public $timestamps = false;
}

class R2Request extends FormRequest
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

class R2ProjectPolicy
{
    public static bool $viewAny = true;

    public function viewAny(?object $user): bool
    {
        return self::$viewAny;
    }
}

class R2EditProject extends EditRecord
{
    protected function content(): array
    {
        return [];
    }
}

class R2ProjectResource extends Resource
{
    protected static ?string $model = R2Project::class;

    protected static ?string $slug = 'r2-projects';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $updateRequest = R2Request::class;

    public static function getPages(): array
    {
        return ['index' => ListRecords::class, 'edit' => R2EditProject::class];
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

class R2TaskResource extends Resource
{
    protected static ?string $model = R2Task::class;

    protected static ?string $slug = 'r2-tasks';

    protected static ?string $parentResource = R2ProjectResource::class;

    protected static ?string $parentRelationship = 'tasks';

    protected static ?string $inverseRelationship = 'project';

    public static function getPages(): array
    {
        return ['index' => ListRecords::class];
    }

    public static function table(Table $table): Table
    {
        return $table->query(R2Task::query())->columns([TextColumn::make('name')]);
    }
}

class R2WorkItemsManager extends RelationManager
{
    protected static string $relationship = 'workItems';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $storeRequest = R2Request::class;

    protected static ?string $updateRequest = R2Request::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }

    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }
}

class R2TasksManager extends R2WorkItemsManager
{
    protected static string $relationship = 'tasks';
}

class R2SubtaskingTasksManager extends R2TasksManager
{
    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name'), r2SubtasksRepeater()]);
    }
}

function r2SubtasksRepeater(): Repeater
{
    return Repeater::make('subtasks')->relationship('subtasks')->schema([TextInput::make('name')]);
}

class R2TagsManager extends RelationManager
{
    protected static string $relationship = 'tags';

    protected static ?string $recordTitleAttribute = 'name';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

function r2Uri(string $name): string
{
    Route::getRoutes()->refreshNameLookups();

    return (string) Route::getRoutes()->getByName($name)?->uri();
}

beforeEach(function (): void {
    Schema::create('r2_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('r2_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id')->nullable();
        $table->string('name');
        $table->softDeletes();
    });
    Schema::create('r2_subtasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('task_id')->nullable();
        $table->string('name');
    });
    Schema::create('r2_tags', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('r2_project_tag', function (Blueprint $table): void {
        $table->foreignId('project_id');
        $table->foreignId('tag_id');
    });

    R2ProjectPolicy::$viewAny = true;
});

afterEach(function (): void {
    foreach (['r2_project_tag', 'r2_tags', 'r2_subtasks', 'r2_tasks', 'r2_projects'] as $table) {
        Schema::dropIfExists($table);
    }
});

it('leaves a resource out of global search when its viewAny policy refuses, and keeps it in when the policy allows or is absent', function (): void {
    expect(R2ProjectResource::canGloballySearch())->toBeTrue();

    Gate::policy(R2Project::class, R2ProjectPolicy::class);

    expect(R2ProjectResource::canGloballySearch())->toBeTrue();

    R2ProjectPolicy::$viewAny = false;

    expect(R2ProjectResource::canGloballySearch())->toBeFalse();
});

it('refuses global search through a Gate::before() refusal when the model has no policy', function (): void {
    Gate::before(fn (?object $user, string $ability): ?bool => $ability === 'viewAny' ? false : null);

    expect(R2ProjectResource::canGloballySearch())->toBeFalse();
});

it('identifies a multi word manager by its kebab slug, a valid region name', function (): void {
    expect(R2WorkItemsManager::getQueryStringIdentifier())->toBe('work-items')
        ->and(R2TasksManager::getQueryStringIdentifier())->toBe('tasks')
        ->and(Region::make(R2WorkItemsManager::getQueryStringIdentifier())->toNode()['props']['name'])->toBe('work-items');

    $project = R2Project::create(['name' => 'Apollo']);

    expect(R2WorkItemsManager::getTable($project)->toNode()['props']['queryStringIdentifier'])->toBe('work-items');
});

it('registers a nested child under the prefix its parent registered with', function (): void {
    R2ProjectResource::routes('admin/projects');
    R2TaskResource::routes();

    expect(r2Uri('r2-tasks.index'))->toBe('admin/projects/{project}/r2-tasks')
        ->and(R2TaskResource::getRoutePrefix())->toBe('admin/projects/{project}/r2-tasks');
});

it('keeps the derived prefix for a child registered before its parent', function (): void {
    R2TaskResource::routes();
    R2ProjectResource::routes('admin/projects');

    expect(r2Uri('r2-tasks.index'))->toBe('r2-projects/{project}/r2-tasks');
});

it('does not repeat the group prefix for a child registered inside its parent\'s group', function (): void {
    Route::prefix('panel')->group(function (): void {
        R2ProjectResource::routes();
        R2TaskResource::routes();
    });

    expect(r2Uri('r2-projects.index'))->toBe('panel/r2-projects')
        ->and(r2Uri('r2-tasks.index'))->toBe('panel/r2-projects/{project}/r2-tasks');
});

it('registers a relation manager under the prefix its resource registered with, and an explicit prefix still wins', function (): void {
    R2ProjectResource::routes('admin/projects');
    R2WorkItemsManager::routes(R2ProjectResource::class);
    R2TagsManager::routes(R2ProjectResource::class, 'elsewhere', except: ['store', 'update']);

    expect(r2Uri('r2-projects.work-items.store'))->toBe('admin/projects/{record}/work-items')
        ->and(r2Uri('r2-projects.tags.attach'))->toBe('elsewhere/{record}/tags/attach');
});

/**
 * @return array<string, array{0: class-string<RelationManager>, 1: Closure(OwnedRelationManager): mixed, 2: Closure(class-string<resource>, Model): mixed}>
 */
function r2Delegations(): array
{
    $wi = R2WorkItemsManager::class;
    $tags = R2TagsManager::class;

    return [
        'getTable' => [$wi, fn (OwnedRelationManager $o) => $o->getTable(readOnly: true), fn (string $r, Model $p) => $wi::getTable($p, readOnly: true)],
        'getUrl' => [$wi, fn (OwnedRelationManager $o) => $o->getUrl('export', 'csv'), fn (string $r, Model $p) => $wi::getUrl($r, 'export', $p, 'csv')],
        'getRedirectUrl' => [$wi, fn (OwnedRelationManager $o) => $o->getRedirectUrl(), fn (string $r, Model $p) => $wi::getRedirectUrl($r, $p)],
        'redirectAfterMutation' => [$wi, fn (OwnedRelationManager $o) => $o->redirectAfterMutation()->getTargetUrl(), fn (string $r, Model $p) => $wi::redirectAfterMutation($r, $p)->getTargetUrl()],
        'recordSelect' => [$wi, fn (OwnedRelationManager $o) => $o->recordSelect(multiple: true), fn (string $r, Model $p) => $wi::recordSelect($r, $p, multiple: true)],
        'associateAction' => [$wi, fn (OwnedRelationManager $o) => $o->associateAction(multiple: true, another: false), fn (string $r, Model $p) => $wi::associateAction($r, $p, multiple: true, another: false)],
        'dissociateAction' => [$wi, fn (OwnedRelationManager $o) => $o->dissociateAction(), fn (string $r, Model $p) => $wi::dissociateAction($r, $p)],
        'dissociateBulkAction' => [$wi, fn (OwnedRelationManager $o) => $o->dissociateBulkAction(), fn (string $r, Model $p) => $wi::dissociateBulkAction($r, $p)],
        'deleteAction' => [$wi, fn (OwnedRelationManager $o) => $o->deleteAction(), fn (string $r, Model $p) => $wi::deleteAction($r, $p)],
        'restoreAction' => [$wi, fn (OwnedRelationManager $o) => $o->restoreAction(), fn (string $r, Model $p) => $wi::restoreAction($r, $p)],
        'forceDeleteAction' => [$wi, fn (OwnedRelationManager $o) => $o->forceDeleteAction(), fn (string $r, Model $p) => $wi::forceDeleteAction($r, $p)],
        'restoreBulkAction' => [$wi, fn (OwnedRelationManager $o) => $o->restoreBulkAction(), fn (string $r, Model $p) => $wi::restoreBulkAction($r, $p)],
        'forceDeleteBulkAction' => [$wi, fn (OwnedRelationManager $o) => $o->forceDeleteBulkAction(), fn (string $r, Model $p) => $wi::forceDeleteBulkAction($r, $p)],
        'attachAction' => [$tags, fn (OwnedRelationManager $o) => $o->attachAction(multiple: true, another: false), fn (string $r, Model $p) => $tags::attachAction($r, $p, multiple: true, another: false)],
        'detachAction' => [$tags, fn (OwnedRelationManager $o) => $o->detachAction(), fn (string $r, Model $p) => $tags::detachAction($r, $p)],
        'detachBulkAction' => [$tags, fn (OwnedRelationManager $o) => $o->detachBulkAction(), fn (string $r, Model $p) => $tags::detachBulkAction($r, $p)],
    ];
}

it('returns from each owner bound method what the static returns', function (string $manager, Closure $owned, Closure $static): void {
    R2ProjectResource::routes('admin/projects');
    $manager::routes(R2ProjectResource::class, except: $manager === R2TagsManager::class ? ['store', 'update'] : []);
    $project = R2Project::create(['name' => 'Apollo']);
    $serialize = fn (mixed $value): mixed => $value instanceof Component ? $value->toNode() : $value;

    $bound = $manager::for($project);

    expect($bound->getOwnerRecord())->toBe($project)
        ->and($bound->resource)->toBe(R2ProjectResource::class)
        ->and($serialize($owned($bound)))->toEqual($serialize($static(R2ProjectResource::class, $project)));
})->with(r2Delegations());

it('binds the resource passed to for() over the registered one, and refuses a manager with no routes', function (): void {
    $project = R2Project::create(['name' => 'Apollo']);

    expect(R2WorkItemsManager::for($project, R2ProjectResource::class)->resource)->toBe(R2ProjectResource::class)
        ->and(fn () => R2WorkItemsManager::for($project))
        ->toThrow(LogicException::class, 'R2WorkItemsManager has no routes to bind an owner to. Register R2WorkItemsManager::routes($resource) first, or pass the resource to for().');
});

it('refuses a manager modal drawing a relationship repeater its form() does not declare, and draws one it declares', function (string $manager, bool $refused): void {
    R2ProjectResource::routes();
    $manager::routes(R2ProjectResource::class);
    $project = R2Project::create(['name' => 'Apollo']);
    $modal = Action::make('New task')
        ->action($manager::getUrl(R2ProjectResource::class, 'store', $project))
        ->schema([TextInput::make('name'), r2SubtasksRepeater()]);

    if ($refused) {
        expect(fn () => $modal->toNode())->toThrow(LogicException::class, "This modal posts subtasks to R2TasksManager's store route, which does not save it, so it would be written nowhere.");

        return;
    }

    expect($modal->toNode()['children'][1]['props']['name'])->toBe('subtasks');
})->with([
    'undeclared' => [R2TasksManager::class, true],
    'declared in form()' => [R2SubtaskingTasksManager::class, false],
]);

it('does not hold a modal to the relationship repeater of a nested action\'s own modal, which posts elsewhere', function (): void {
    R2ProjectResource::routes();
    R2TasksManager::routes(R2ProjectResource::class);
    $project = R2Project::create(['name' => 'Apollo']);
    $modal = Action::make('New task')
        ->action(R2TasksManager::getUrl(R2ProjectResource::class, 'store', $project))
        ->schema([
            TextInput::make('name'),
            Action::make('Subtasks')->action('/subtasks')->schema([r2SubtasksRepeater()]),
        ]);

    expect($modal->toNode()['children'][0]['props']['name'])->toBe('name');
});

class R2SubtasksRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['required'], 'subtasks' => ['array'], 'subtasks.*.name' => ['required'], 'subtasks.*.__key' => ['nullable']];
    }
}

class R2SavingSubtasksManager extends R2SubtaskingTasksManager
{
    protected static ?string $storeRequest = R2SubtasksRequest::class;

    protected static ?string $updateRequest = R2SubtasksRequest::class;
}

it('rolls a manager store and update back when the relationship repeater refuses a forged claim', function (): void {
    R2ProjectResource::routes();
    R2SavingSubtasksManager::routes(R2ProjectResource::class);
    $project = R2Project::create(['name' => 'Apollo']);
    $task = R2Task::create(['project_id' => $project->id, 'name' => 'Ours']);
    $foreign = R2Subtask::create(['task_id' => R2Task::create(['name' => 'Theirs'])->id, 'name' => 'Not ours']);
    $forged = [['name' => 'Stolen', '__key' => $foreign->id]];

    $this->post(R2SavingSubtasksManager::getUrl(R2ProjectResource::class, 'store', $project), ['name' => 'Fresh', 'subtasks' => $forged])
        ->assertSessionHasErrors(['subtasks' => __('oriel::forms.relationship_out_of_scope')]);
    $this->put(str_replace('{key}', (string) $task->id, R2SavingSubtasksManager::getUrl(R2ProjectResource::class, 'update', $project)), ['name' => 'Renamed', 'subtasks' => $forged])
        ->assertSessionHasErrors(['subtasks' => __('oriel::forms.relationship_out_of_scope')]);

    expect(R2Task::query()->where('name', 'Fresh')->exists())->toBeFalse()
        ->and($task->fresh()?->name)->toBe('Ours')
        ->and($foreign->fresh()?->name)->toBe('Not ours');

    // The positive control: an honest row through the same routes is written.
    $this->flushSession()->put(str_replace('{key}', (string) $task->id, R2SavingSubtasksManager::getUrl(R2ProjectResource::class, 'update', $project)), ['name' => 'Renamed', 'subtasks' => [['name' => 'Honest']]])
        ->assertSessionHasNoErrors();

    expect($task->fresh()?->name)->toBe('Renamed')
        ->and(R2Subtask::query()->where('task_id', $task->id)->pluck('name')->all())->toBe(['Honest']);
});

class R2HookedSubtasksManager extends R2SavingSubtasksManager
{
    /** @var list<string> */
    public static array $hooked = [];

    public static function mutateFormDataBeforeCreate(array $data): array
    {
        self::$hooked[] = 'create';

        return $data;
    }

    public static function mutateFormDataBeforeSave(array $data): array
    {
        self::$hooked[] = 'save';

        return $data;
    }
}

class R2DrawnSubtasksManager extends R2SavingSubtasksManager
{
    public static ?Closure $tune = null;

    public function form(Form $form): Form
    {
        $subtasks = r2SubtasksRepeater();

        return $form->schema([TextInput::make('name'), self::$tune === null ? $subtasks : (self::$tune)($subtasks)]);
    }
}

it('judges a manager store\'s relationship repeater as the modal drew it, with no record, and an update with its record', function (string $flag): void {
    R2ProjectResource::routes();
    R2DrawnSubtasksManager::routes(R2ProjectResource::class);
    R2DrawnSubtasksManager::$tune = fn (Repeater $subtasks): Repeater => $subtasks->{$flag}(fn (?Model $record): bool => $record === null);
    $project = R2Project::create(['name' => 'Apollo']);
    $task = R2Task::create(['project_id' => $project->id, 'name' => 'Ours']);
    $kept = R2Subtask::create(['task_id' => $task->id, 'name' => 'Kept']);

    $this->post(R2DrawnSubtasksManager::getUrl(R2ProjectResource::class, 'store', $project), ['name' => 'Fresh', 'subtasks' => [['name' => 'Honest']]])
        ->assertSessionHasNoErrors();

    expect(R2Subtask::query()->where('task_id', R2Task::query()->where('name', 'Fresh')->sole()->id)->pluck('name')->all())->toBe(['Honest']);

    // The update sees its child: the closure answers false, so a new row is refused or the hidden
    // repeater left alone.
    $response = $this->flushSession()->put(str_replace('{key}', (string) $task->id, R2DrawnSubtasksManager::getUrl(R2ProjectResource::class, 'update', $project)), ['name' => 'Renamed', 'subtasks' => [['name' => 'Kept', '__key' => $kept->id], ['name' => 'New']]]);

    $flag === 'addable'
        ? $response->assertSessionHasErrors(['subtasks' => __('oriel::forms.relationship_not_addable')])
        : $response->assertSessionHasNoErrors();

    expect(R2Subtask::query()->where('task_id', $task->id)->pluck('name')->all())->toBe(['Kept']);
})->with(['addable', 'visible']);

it('refuses a forged claim on a manager store and update before the mutate hooks run', function (): void {
    R2ProjectResource::routes();
    R2HookedSubtasksManager::routes(R2ProjectResource::class);
    R2HookedSubtasksManager::$hooked = [];
    $project = R2Project::create(['name' => 'Apollo']);
    $task = R2Task::create(['project_id' => $project->id, 'name' => 'Ours']);
    $foreign = R2Subtask::create(['task_id' => R2Task::create(['name' => 'Theirs'])->id, 'name' => 'Not ours']);
    $forged = [['name' => 'Stolen', '__key' => $foreign->id]];
    $store = R2HookedSubtasksManager::getUrl(R2ProjectResource::class, 'store', $project);
    $update = str_replace('{key}', (string) $task->id, R2HookedSubtasksManager::getUrl(R2ProjectResource::class, 'update', $project));
    $tasks = R2Task::query()->count();

    $this->post($store, ['name' => 'Fresh', 'subtasks' => $forged])
        ->assertSessionHasErrors(['subtasks' => __('oriel::forms.relationship_out_of_scope')]);
    $this->flushSession()->put($update, ['name' => 'Renamed', 'subtasks' => $forged])
        ->assertSessionHasErrors(['subtasks' => __('oriel::forms.relationship_out_of_scope')]);

    expect(R2HookedSubtasksManager::$hooked)->toBe([])
        ->and(R2Task::query()->count())->toBe($tasks)
        ->and($task->fresh()?->name)->toBe('Ours');

    // The positive control: honest rows through the same routes run each hook and write.
    $this->flushSession()->post($store, ['name' => 'Fresh', 'subtasks' => [['name' => 'Honest new']]])
        ->assertSessionHasNoErrors();
    $this->flushSession()->put($update, ['name' => 'Renamed', 'subtasks' => [['name' => 'Honest']]])
        ->assertSessionHasNoErrors();

    expect(R2HookedSubtasksManager::$hooked)->toBe(['create', 'save'])
        ->and(R2Task::query()->count())->toBe($tasks + 1)
        ->and($task->fresh()?->name)->toBe('Renamed')
        ->and(R2Subtask::query()->where('task_id', $task->id)->pluck('name')->all())->toBe(['Honest'])
        ->and(R2Subtask::query()->where('task_id', R2Task::query()->where('name', 'Fresh')->sole()->id)->pluck('name')->all())->toBe(['Honest new']);
});
