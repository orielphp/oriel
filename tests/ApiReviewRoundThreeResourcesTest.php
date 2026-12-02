<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Actions\SealedArguments;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Schema\Enums\Operation;
use Oriel\Oriel\Schema\Filters\QueryBuilder;
use Oriel\Oriel\Schema\Filters\SelectFilter;
use Oriel\Oriel\Schema\QueryBuilder\RelationshipConstraint;

/*
 * The relation manager create, edit and bulk delete factories reuse form(), and every action
 * Oriel builds hides where its route's policy check would refuse it.
 */
class R3aProject extends Model
{
    use SoftDeletes;

    protected $table = 'r3a_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<R3aTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(R3aTask::class, 'project_id');
    }

    /** @return HasMany<R3aTask, $this> */
    public function chores(): HasMany
    {
        return $this->hasMany(R3aTask::class, 'project_id');
    }

    /** @return BelongsToMany<R3aTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(R3aTag::class, 'r3a_project_tag', 'project_id', 'tag_id');
    }
}

class R3aTask extends Model
{
    use SoftDeletes;

    protected $table = 'r3a_tasks';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<R3aProject, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(R3aProject::class, 'project_id');
    }
}

class R3aTag extends Model
{
    protected $table = 'r3a_tags';

    protected $guarded = [];

    public $timestamps = false;
}

class R3aRequest extends FormRequest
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

/** Answers every write ability; a test refuses an ability outright or for one record by name. */
class R3aPolicy
{
    /** @var list<string> */
    public static array $denied = [];

    /** @var array<string, string> ability => name of the one record it refuses */
    public static array $deniedRecords = [];

    private function decide(string $ability, ?Model $record = null): bool
    {
        return ! in_array($ability, static::$denied, true)
            && ! ($record !== null && $record->getAttribute('name') === (static::$deniedRecords[$ability] ?? null));
    }

    public function create(?object $user): bool
    {
        return $this->decide('create');
    }

    public function update(?object $user, Model $record): bool
    {
        return $this->decide('update', $record);
    }

    public function delete(?object $user, Model $record): bool
    {
        return $this->decide('delete', $record);
    }

    public function deleteAny(?object $user): bool
    {
        return $this->decide('deleteAny');
    }

    public function restore(?object $user, Model $record): bool
    {
        return $this->decide('restore', $record);
    }

    public function restoreAny(?object $user): bool
    {
        return $this->decide('restoreAny');
    }

    public function forceDelete(?object $user, Model $record): bool
    {
        return $this->decide('forceDelete', $record);
    }

    public function forceDeleteAny(?object $user): bool
    {
        return $this->decide('forceDeleteAny');
    }

    public function attach(?object $user): bool
    {
        return $this->decide('attach');
    }

    public function detach(?object $user, Model $record): bool
    {
        return $this->decide('detach', $record);
    }

    public function detachAny(?object $user): bool
    {
        return $this->decide('detachAny');
    }

    public function associate(?object $user): bool
    {
        return $this->decide('associate');
    }

    public function dissociate(?object $user, Model $record): bool
    {
        return $this->decide('dissociate', $record);
    }

    public function dissociateAny(?object $user): bool
    {
        return $this->decide('dissociateAny');
    }
}

class R3aProjectPolicy extends R3aPolicy
{
    public static array $denied = [];

    public static array $deniedRecords = [];
}

class R3aTaskPolicy extends R3aPolicy
{
    public static array $denied = [];

    public static array $deniedRecords = [];
}

class R3aTagPolicy extends R3aPolicy
{
    public static array $denied = [];

    public static array $deniedRecords = [];
}

class R3aProjectResource extends Resource
{
    protected static ?string $model = R3aProject::class;

    protected static ?string $slug = 'r3a-projects';

    protected static ?string $storeRequest = R3aRequest::class;

    protected static ?string $updateRequest = R3aRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->query(R3aProject::query()->withTrashed())
            ->columns([TextColumn::make('name')])
            ->recordActions([static::deleteAction(), static::restoreAction(), static::forceDeleteAction()]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([TextEntry::make('name')]);
    }

    /** @return list<class-string> */
    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }
}

/** Nested under the project, for the owner first rule outside a route. */
class R3aTaskResource extends Resource
{
    protected static ?string $model = R3aTask::class;

    protected static ?string $parentResource = R3aProjectResource::class;

    protected static ?string $inverseRelationship = 'project';

    public static function table(Table $table): Table
    {
        return $table->query(R3aTask::query())->columns([TextColumn::make('name')]);
    }
}

class R3aTasksManager extends RelationManager
{
    // Drawn with the page, so the first response's rows can be read.
    protected static ?bool $isLazyLoaded = false;

    protected static string $relationship = 'tasks';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $storeRequest = R3aRequest::class;

    protected static ?string $updateRequest = R3aRequest::class;

    public function table(Table $table): Table
    {
        return $table
            ->columns([TextColumn::make('name')])
            ->modifyQueryUsing(fn (Builder $query) => $query->withTrashed());
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name')->placeholder($this->getOwnerRecord()->getAttribute('name')),
            TextInput::make('code')->visibleOn(Operation::Create),
        ]);
    }

    /** @return list<class-string> */
    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }
}

class R3aOptOutTasksManager extends R3aTasksManager
{
    public static function authorizeMutation(Model $parent, string $ability, ?Model $record = null): void {}
}

class R3aChoresManager extends RelationManager
{
    // Drawn with the page, so the first response's rows can be read.
    protected static ?bool $isLazyLoaded = false;

    protected static string $relationship = 'chores';

    protected static ?string $storeRequest = R3aRequest::class;

    protected static ?string $updateRequest = R3aRequest::class;

    public function table(Table $table): Table
    {
        return $table
            ->columns([TextColumn::make('name')])
            ->filters([
                SelectFilter::make('project')->relationship('project', 'name')->searchable(),
                QueryBuilder::make()->constraints([RelationshipConstraint::make('project')->selectable('name')->searchable()]),
            ]);
    }
}

class R3aTagsManager extends RelationManager
{
    // Drawn with the page, so the first response's rows can be read.
    protected static ?bool $isLazyLoaded = false;

    protected static string $relationship = 'tags';

    protected static ?string $recordTitleAttribute = 'name';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

/** Serves a manager's table, as a form modal row action asked per row needs a page to answer it. */
class R3aBoardPage extends Page
{
    /** @var Closure(): list<Component> built per request, as a page builds its content */
    public static Closure $actions;

    /** @var class-string<RelationManager> */
    public static string $manager = R3aTasksManager::class;

    /** @return list<Component> */
    protected function content(): array
    {
        return [static::$manager::getTable(r3aProject())->recordActions((static::$actions)())];
    }
}

beforeEach(function (): void {
    Schema::create('r3a_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->softDeletes();
    });
    Schema::create('r3a_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id')->nullable();
        $table->string('name');
        $table->softDeletes();
    });
    Schema::create('r3a_tags', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('r3a_project_tag', function (Blueprint $table): void {
        $table->foreignId('project_id');
        $table->foreignId('tag_id');
    });

    Gate::policy(R3aProject::class, R3aProjectPolicy::class);
    Gate::policy(R3aTask::class, R3aTaskPolicy::class);
    Gate::policy(R3aTag::class, R3aTagPolicy::class);

    R3aProjectResource::routes();
    R3aTasksManager::routes(R3aProjectResource::class);
    R3aChoresManager::routes(R3aProjectResource::class);
    R3aTagsManager::routes(R3aProjectResource::class, except: ['store', 'update']);
    Page::route('r3a-board', R3aBoardPage::class);
    R3aBoardPage::$manager = R3aTasksManager::class;

    $project = R3aProject::create(['id' => 1, 'name' => 'Apollo']);
    R3aProject::create(['id' => 2, 'name' => 'Gone'])->delete();
    $project->tasks()->create(['name' => 'Ada']);
    $project->tasks()->create(['name' => 'Bea']);
    $project->tasks()->create(['name' => 'Cy'])->delete();
    $project->tasks()->create(['name' => 'Dee'])->delete();
    $project->tags()->attach([R3aTag::create(['name' => 'red'])->id, R3aTag::create(['name' => 'blue'])->id]);

    $this->actingAs(new GenericUser(['id' => 1]));
});

afterEach(function (): void {
    foreach ([R3aProjectPolicy::class, R3aTaskPolicy::class, R3aTagPolicy::class] as $policy) {
        $policy::$denied = [];
        $policy::$deniedRecords = [];
    }

    foreach (['r3a_project_tag', 'r3a_tags', 'r3a_tasks', 'r3a_projects'] as $table) {
        Schema::dropIfExists($table);
    }
});

function r3aProject(): R3aProject
{
    return R3aProject::query()->findOrFail(1);
}

/**
 * The rows a manager's table draws with these row actions, keyed by name, each to the action keys
 * it hides.
 *
 * @param  class-string<RelationManager>  $manager
 * @param  list<Component>  $actions
 * @return array<string, list<string>>
 */
function r3aHiddenByRow(string $manager, array $actions): array
{
    R3aBoardPage::$manager = $manager;
    R3aBoardPage::$actions = static fn (): array => $actions;

    return r3aHidden(r3aPage('/r3a-board')['children'][0]['props']['rows']);
}

/**
 * @param  list<array<string, mixed>>  $rows
 * @return array<string, list<string>>
 */
function r3aHidden(array $rows): array
{
    return array_column(array_map(static fn (array $row): array => [$row['name'], $row['_hiddenActions'] ?? []], $rows), 1, 0);
}

/** @return array<string, mixed> */
function r3aNode(Component $component): array
{
    return json_decode(json_encode($component->toNode(), JSON_THROW_ON_ERROR), associative: true, flags: JSON_THROW_ON_ERROR);
}

/** The row a row action is asked against outside a table, as a page header lends its record. */
function r3aLent(string $factory): ?Model
{
    return match ($factory) {
        'restoreAction', 'forceDeleteAction' => R3aTask::withTrashed()->where('name', 'Cy')->firstOrFail(),
        'detachAction' => r3aProject()->tags()->where('name', 'red')->firstOrFail(),
        'editAction', 'deleteAction', 'dissociateAction' => R3aTask::query()->where('name', 'Ada')->firstOrFail(),
        default => null,
    };
}

/** @return list<string> */
function r3aFieldNames(array $node): array
{
    return array_map(static fn (array $child): string => $child['props']['name'], $node['children']);
}

it('builds the create action from form() under the create operation, worded by the model label', function (): void {
    $node = r3aNode(R3aTasksManager::createAction(R3aProjectResource::class, r3aProject()));

    expect($node['props']['label'])->toBe('New task')
        ->and($node['props']['action'])->toBe('/r3a-projects/1/tasks')
        ->and($node['props'])->not->toHaveKey('method')
        // v5's CreateAction heads its modal with getTitleCaseModelLabel().
        ->and($node['props']['modal']['heading'])->toBe('Create Task')
        ->and($node['props']['modal']['submitLabel'])->toBe('Create')
        ->and(r3aFieldNames($node))->toBe(['name', 'code'])
        ->and($node['children'][0]['props']['placeholder'])->toBe('Apollo');
});

it('builds the edit action from form() under the edit operation, prefilled from the row', function (): void {
    $node = r3aNode(R3aTasksManager::editAction(R3aProjectResource::class, r3aProject()));

    expect($node['props']['label'])->toBe('Edit')
        ->and($node['props']['action'])->toBe('/r3a-projects/1/tasks/{key}')
        ->and($node['props']['method'])->toBe('put')
        ->and($node['key'])->toBe('edit')
        ->and($node['props']['modal']['prefill'])->toBeTrue()
        ->and($node['props']['modal']['heading'])->toBe('Edit task')
        ->and($node['props']['modal']['submitLabel'])->toBe('Save changes')
        ->and(r3aFieldNames($node))->toBe(['name']);
});

it('builds the bulk delete action posting the selection to the bulk destroy route', function (): void {
    $node = r3aNode(R3aTasksManager::deleteBulkAction(R3aProjectResource::class, r3aProject()));

    expect($node['props']['label'])->toBe('Delete selected')
        ->and($node['props']['action'])->toBe('/r3a-projects/1/tasks/bulk-destroy')
        ->and($node['props'])->not->toHaveKey('method')
        ->and($node['props']['color'])->toBe('danger')
        ->and($node['props']['confirm'])->toBeTrue();
});

it('gives the owner bound handle the same three factories', function (string $factory): void {
    expect(R3aTasksManager::for(r3aProject())->{$factory}()->toNode())
        ->toEqual(R3aTasksManager::{$factory}(R3aProjectResource::class, r3aProject())->toNode());
})->with(['createAction', 'editAction', 'deleteBulkAction']);

it('refuses a create or edit action on a manager whose form() declares no fields', function (string $factory): void {
    expect(fn () => R3aChoresManager::{$factory}(R3aProjectResource::class, r3aProject()))
        ->toThrow(LogicException::class, "R3aChoresManager::{$factory}() builds its modal from form(), which declares no fields. Declare them in form(), or build the action by hand.");
})->with(['createAction', 'editAction']);

/** @return array<string, array{0: class-string<RelationManager>, 1: string, 2: class-string<R3aPolicy>, 3: string}> */
function r3aHeaderFactories(): array
{
    return [
        'create' => [R3aTasksManager::class, 'createAction', R3aTaskPolicy::class, 'create'],
        'bulk delete' => [R3aTasksManager::class, 'deleteBulkAction', R3aTaskPolicy::class, 'deleteAny'],
        'bulk restore' => [R3aTasksManager::class, 'restoreBulkAction', R3aTaskPolicy::class, 'restoreAny'],
        'bulk force delete' => [R3aTasksManager::class, 'forceDeleteBulkAction', R3aTaskPolicy::class, 'forceDeleteAny'],
        'associate' => [R3aTasksManager::class, 'associateAction', R3aTaskPolicy::class, 'associate'],
        'bulk dissociate' => [R3aTasksManager::class, 'dissociateBulkAction', R3aTaskPolicy::class, 'dissociateAny'],
        'attach' => [R3aTagsManager::class, 'attachAction', R3aTagPolicy::class, 'attach'],
        'bulk detach' => [R3aTagsManager::class, 'detachBulkAction', R3aTagPolicy::class, 'detachAny'],
    ];
}

it('hides a factory action whose route ability the policy refuses, and draws it where the policy allows', function (string $manager, string $factory, string $policy, string $ability): void {
    expect($manager::{$factory}(R3aProjectResource::class, r3aProject())->isVisible())->toBeTrue();

    $policy::$denied = [$ability];

    expect($manager::{$factory}(R3aProjectResource::class, r3aProject())->isVisible())->toBeFalse();
})->with(r3aHeaderFactories());

it('hides every factory action while the owner\'s update is refused, as the write routes refuse it first', function (string $manager, string $factory): void {
    $visible = static fn (): bool => $manager::{$factory}(R3aProjectResource::class, r3aProject())->recordUnlessSet(r3aLent($factory))->isVisible();

    expect($visible())->toBeTrue();

    R3aProjectPolicy::$deniedRecords = ['update' => 'Apollo'];

    expect($visible())->toBeFalse();
})->with([
    ...array_map(static fn (array $row): array => array_slice($row, 0, 2), r3aHeaderFactories()),
    'edit' => [R3aTasksManager::class, 'editAction'],
    'delete' => [R3aTasksManager::class, 'deleteAction'],
    'restore' => [R3aTasksManager::class, 'restoreAction'],
    'force delete' => [R3aTasksManager::class, 'forceDeleteAction'],
    'dissociate' => [R3aTasksManager::class, 'dissociateAction'],
    'detach' => [R3aTagsManager::class, 'detachAction'],
]);

it('hides a row action on the row whose ability the policy refuses and draws it on the others, beside the trashed rule', function (): void {
    R3aTaskPolicy::$deniedRecords = ['update' => 'Bea', 'delete' => 'Bea', 'dissociate' => 'Bea', 'restore' => 'Dee', 'forceDelete' => 'Dee'];
    $owned = R3aTasksManager::for(r3aProject());

    expect(r3aHiddenByRow(R3aTasksManager::class, [$owned->editAction(), $owned->dissociateAction(), $owned->deleteAction(), $owned->restoreAction(), $owned->forceDeleteAction()]))->toBe([
        'Ada' => ['restore', 'forceDelete'],
        'Bea' => ['edit', 'dissociate', 'delete', 'restore', 'forceDelete'],
        'Cy' => ['delete'],
        'Dee' => ['delete', 'restore', 'forceDelete'],
    ]);
});

it('hides the detach row action on the pivot row the policy refuses, and draws it on the other', function (): void {
    R3aTagPolicy::$deniedRecords = ['detach' => 'blue'];

    expect(r3aHiddenByRow(R3aTagsManager::class, [R3aTagsManager::for(r3aProject())->detachAction()]))->toBe([
        'red' => [],
        'blue' => ['detach'],
    ]);
});

it('asks the manager\'s overridable authorizeMutation(), so a manager that opts out draws every action the policy would refuse', function (): void {
    R3aTaskPolicy::$denied = ['create', 'update', 'delete', 'deleteAny'];

    expect(R3aOptOutTasksManager::createAction(R3aProjectResource::class, r3aProject())->isVisible())->toBeTrue()
        ->and(R3aOptOutTasksManager::deleteBulkAction(R3aProjectResource::class, r3aProject())->isVisible())->toBeTrue()
        ->and(r3aHiddenByRow(R3aOptOutTasksManager::class, [
            R3aOptOutTasksManager::editAction(R3aProjectResource::class, r3aProject()),
            R3aOptOutTasksManager::deleteAction(R3aProjectResource::class, r3aProject()),
        ])['Ada'])->toBe([])
        ->and(R3aTasksManager::createAction(R3aProjectResource::class, r3aProject())->isVisible())->toBeFalse()
        ->and(r3aHiddenByRow(R3aTasksManager::class, [
            R3aTasksManager::editAction(R3aProjectResource::class, r3aProject()),
            R3aTasksManager::deleteAction(R3aProjectResource::class, r3aProject()),
        ])['Ada'])->toBe(['edit', 'delete']);
});

/** @return array<string, mixed> the page's schema */
function r3aPage(string $url): array
{
    $response = test()->get($url, ['X-Inertia' => 'true']);
    $response->assertOk();

    return json_decode($response->getContent(), associative: true, flags: JSON_THROW_ON_ERROR)['props']['envelope']['schema'];
}

it('hides the list page New action when the policy refuses create, and draws it when the policy allows', function (): void {
    expect(json_encode(r3aPage('/r3a-projects'), JSON_THROW_ON_ERROR))->toContain('"label":"New r3a project"');

    R3aProjectPolicy::$denied = ['create'];

    expect(json_encode(r3aPage('/r3a-projects'), JSON_THROW_ON_ERROR))->not->toContain('New r3a project');
});

it('hides the view page Edit action when the policy refuses update on that record, and draws it on another', function (): void {
    R3aProject::create(['id' => 3, 'name' => 'Borealis']);
    R3aProjectPolicy::$deniedRecords = ['update' => 'Apollo'];

    expect(json_encode(r3aPage('/r3a-projects/3'), JSON_THROW_ON_ERROR))->toContain('"label":"Edit"')
        ->and(json_encode(r3aPage('/r3a-projects/1'), JSON_THROW_ON_ERROR))->not->toContain('"label":"Edit"');
});

it('hides the resource delete, restore and force delete row actions on the row the policy refuses', function (): void {
    R3aProject::create(['id' => 3, 'name' => 'Borealis']);
    R3aProject::create(['id' => 4, 'name' => 'Cygnus'])->delete();
    R3aProjectPolicy::$deniedRecords = ['delete' => 'Borealis', 'restore' => 'Gone', 'forceDelete' => 'Gone'];

    expect(r3aHidden(R3aProjectResource::getTable()->toNode()['props']['rows']))->toBe([
        'Apollo' => ['restore', 'forceDelete'],
        'Gone' => ['delete', 'restore', 'forceDelete'],
        'Borealis' => ['delete', 'restore', 'forceDelete'],
        'Cygnus' => ['delete'],
    ]);
});

it('asks a nested resource\'s write of the record\'s own parent outside a route naming one', function (): void {
    $task = R3aTask::query()->where('name', 'Ada')->firstOrFail();

    expect(R3aTaskResource::canWrite('update', $task))->toBeTrue();

    R3aProjectPolicy::$deniedRecords = ['update' => 'Apollo'];
    // The parent's update is asked once per request (C4-07), so the policy's change is read by the next one.
    app()->instance('request', Request::create('/'));

    expect(R3aTaskResource::canWrite('update', $task))->toBeFalse();
});

it('fetches the edit modal\'s form() fields on its round trip for a row the policy allows, and refuses a refused row', function (): void {
    R3aTaskPolicy::$deniedRecords = ['update' => 'Bea'];
    R3aBoardPage::$actions = static fn (): array => [R3aTasksManager::for(r3aProject())->editAction()];

    $mount = fn (string $name): ?array => $this->post('/r3a-board/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => 'edit', Page::REACTIVE_RECORD_KEY => (string) R3aTask::query()->where('name', $name)->value('id')]], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    expect(json_encode($mount('Ada'), JSON_THROW_ON_ERROR))->toContain('"name":"name"')
        ->and($mount('Bea'))->toBeNull();
});

it('draws v5\'s second create submit that keeps the modal open, and leaves it out with another false', function (): void {
    $action = R3aTasksManager::createAction(R3aProjectResource::class, r3aProject());
    $footer = r3aNode($action)['slots']['modal-footer-actions'][0];

    expect($footer['key'])->toBe('createAnother')
        ->and($footer['props'])->toMatchArray(['label' => 'Create & create another', 'color' => 'gray', 'submitsModal' => true, 'keepsModalOpen' => true])
        ->and($action->argumentsFromRequest(Request::create('/', 'POST', [SealedArguments::REQUEST_KEY => $footer['props']['arguments']])))->toBe(['another' => true])
        ->and(r3aNode(R3aTasksManager::for(r3aProject())->createAction(another: false))['slots'] ?? [])->not->toHaveKey('modal-footer-actions');
});

it('heads the delete confirmations with the model label, as v5 does', function (Closure $build, string $heading): void {
    $modal = r3aNode($build())['props']['modal'];

    expect($modal['heading'])->toBe($heading)
        ->and($modal['submitLabel'])->toBe('Delete');
})->with([
    'manager delete' => [fn () => R3aTasksManager::for(r3aProject())->deleteAction(), 'Delete task'],
    'manager bulk delete' => [fn () => R3aTasksManager::for(r3aProject())->deleteBulkAction(), 'Delete selected Tasks'],
    'resource delete' => [fn () => R3aProjectResource::deleteAction(), 'Delete r3a project'],
]);

it('heads a delete Oriel did not build with its label while no record is known', function (): void {
    expect(r3aNode(DeleteAction::make()->action('/somewhere/{key}'))['props']['modal']['heading'])->toBe('Delete');
});

it('answers a lazy relationship filter and a searchable record picker on a manager table from the manager\'s options route', function (string $field): void {
    $this->getJson("/r3a-projects/1/chores/options/{$field}?search=Apo")->assertOk()->assertExactJson([['value' => '1', 'label' => 'Apollo']]);
    $this->getJson("/r3a-projects/1/chores/options/{$field}?search=zzz")->assertOk()->assertExactJson([]);
})->with(['lazy filter' => 'project', 'record picker' => 'queryBuilder.rules.project']);

it('still answers 404 for a field nothing on the manager carries, beside the filter it answers', function (): void {
    $this->getJson('/r3a-projects/1/chores/options/nothing?search=Apo')->assertNotFound();
    $this->getJson('/r3a-projects/1/chores/options/project?search=Apo')->assertOk();
});

it('gives the manager presets v5\'s trigger icons: edit in a row or menu, create in a menu', function (): void {
    $grouped = static fn (Action $action): ?string => r3aNode(ActionGroup::make([$action]))['children'][0]['props']['icon'] ?? null;

    expect($grouped(R3aTasksManager::editAction(R3aProjectResource::class, r3aProject())))->toBe('square-pen')
        ->and($grouped(R3aTasksManager::createAction(R3aProjectResource::class, r3aProject())))->toBe('plus')
        // v5's CreateAction has no table icon: a manager's header draws it without one.
        ->and(r3aNode(R3aTasksManager::createAction(R3aProjectResource::class, r3aProject()))['props'])->not->toHaveKey('icon');
});

it('draws the manager\'s edit with its table icon in a row and detach and dissociate with theirs everywhere, as v5 does', function (): void {
    $owned = R3aTasksManager::for(r3aProject());
    $tags = R3aTagsManager::for(r3aProject());
    R3aBoardPage::$manager = R3aTasksManager::class;
    R3aBoardPage::$actions = static fn (): array => [$owned->editAction()];

    expect(r3aPage('/r3a-board')['children'][0]['props']['recordActions'][0]['props']['icon'])->toBe('square-pen')
        ->and(r3aNode($owned->editAction())['props'])->not->toHaveKey('icon')
        ->and(r3aNode($owned->dissociateAction())['props']['icon'])->toBe('x')
        ->and(r3aNode($owned->dissociateBulkAction())['props']['icon'])->toBe('x')
        ->and(r3aNode($tags->detachAction())['props']['icon'])->toBe('x')
        ->and(r3aNode($tags->detachBulkAction())['props']['icon'])->toBe('x');
});
