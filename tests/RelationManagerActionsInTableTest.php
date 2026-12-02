<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Table;

/*
 * Decision D5 (ADR-0123 amendment 2026-12-02): a relation manager declares its write actions in
 * table(), as v5's does, and every server check reads that one table. A manager written so, with
 * nothing else, has its prefill cut to the modal's fields (security audit L8) and refuses a write
 * its table draws hidden; its view page draws none of them, through the read only mode.
 */
class AitProject extends Model
{
    protected $table = 'ait_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<AitTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(AitTask::class, 'project_id');
    }
}

class AitTask extends Model
{
    protected $table = 'ait_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

/** Refuses the owner's update while $refuseUpdate is set. */
class AitProjectPolicy
{
    public static bool $refuseUpdate = false;

    public function update(mixed $user = null): bool
    {
        return ! self::$refuseUpdate;
    }
}

class AitRequest extends FormRequest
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

class AitProjectResource extends Resource
{
    protected static ?string $model = AitProject::class;

    protected static ?string $slug = 'ait-projects';

    protected static ?string $updateRequest = AitRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(AitProject::query())->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => AitListProjects::class, 'edit' => AitEditProject::class, 'view' => AitViewProject::class];
    }
}

class AitListProjects extends ListRecords {}

class AitEditProject extends EditRecord
{
    protected function content(): array
    {
        return [...parent::content(), Region::make('tasks')];
    }

    protected function regions(): array
    {
        return ['tasks' => fn (): array => [AitTasksManager::getTable($this->getRecord())]];
    }
}

class AitViewProject extends ViewRecord
{
    protected function content(): array
    {
        return [...parent::content(), Region::make('tasks')];
    }

    protected function regions(): array
    {
        return ['tasks' => fn (): array => [$this->relationTable(AitTasksManager::class)]];
    }
}

/** Written the new way: the write actions in table(), and nothing else. */
class AitTasksManager extends RelationManager
{
    /** What isReadOnly() answered while table() ran. */
    public static ?bool $readOnlyInTable = null;

    /** An author's own hidden(false) and visible(true) on every factory action. */
    public static bool $forceVisible = false;

    /** @var list<string> the abilities the manager's own authorizeMutation() refuses */
    public static array $refuseMutation = [];

    protected static string $relationship = 'tasks';

    protected static ?string $storeRequest = AitRequest::class;

    protected static ?string $updateRequest = AitRequest::class;

    public function table(Table $table): Table
    {
        static::$readOnlyInTable = static::isReadOnly();
        $owned = static::for($this->getOwnerRecord());
        $force = static fn (Component $action): Component => static::$forceVisible ? $action->hidden(false)->visible(true) : $action;

        return $table->columns([TextColumn::make('title')])
            ->headerActions([$force($owned->createAction())])
            ->recordActions([
                $force($owned->editAction()->disabled(fn (?Model $record): bool => $record?->getAttribute('title') === 'Locked')),
                $force($owned->deleteAction()),
            ])
            ->toolbarActions([$force($owned->deleteBulkAction())]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')]);
    }

    public static function authorizeMutation(Model $parent, string $ability, ?Model $record = null): void
    {
        if (in_array($ability, static::$refuseMutation, true)) {
            throw new AuthorizationException;
        }
    }
}

beforeEach(function (): void {
    Schema::create('ait_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('ait_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('title');
        $table->string('secret')->nullable();
    });

    AitProject::insert([['id' => 1, 'name' => 'Apollo']]);
    AitTask::insert([
        ['id' => 10, 'project_id' => 1, 'title' => 'Ship', 'secret' => 's3cret'],
        ['id' => 11, 'project_id' => 1, 'title' => 'Locked', 'secret' => null],
    ]);

    AitProjectResource::routes();
    AitTasksManager::routes(AitProjectResource::class);
    AitTasksManager::$readOnlyInTable = null;
    AitTasksManager::$forceVisible = false;
    AitTasksManager::$refuseMutation = [];
    AitProjectPolicy::$refuseUpdate = false;
    Gate::policy(AitProject::class, AitProjectPolicy::class);
});

/** @return list<string> the key of every action node in a wire tree */
function aitActionKeys(mixed $node): array
{
    if (! is_array($node)) {
        return [];
    }

    $keys = in_array($node['type'] ?? null, ['action', 'bulk-action'], true) && is_string($node['key'] ?? null) ? [$node['key']] : [];

    foreach ($node as $child) {
        $keys = [...$keys, ...aitActionKeys($child)];
    }

    return $keys;
}

/** @return array<string, mixed> */
function aitRegion(string $url): array
{
    return test()->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.regions.tasks');
}

it('has no getDeclaredTable(), so no override can leave the server checking a table with no actions', function (): void {
    expect(method_exists(RelationManager::class, 'getDeclaredTable'))->toBeFalse();
});

it('cuts the prefill read to the modal\'s fields for a manager declaring its actions in table() alone', function (): void {
    expect($this->getJson('/ait-projects/1/tasks/10')->assertOk()->json())->toBe(['title' => 'Ship']);
});

it('refuses a write table() draws disabled for the row, and writes one it draws', function (): void {
    $this->put('/ait-projects/1/tasks/11', ['title' => 'Forged'])->assertForbidden();
    expect(AitTask::query()->find(11)?->title)->toBe('Locked');

    $this->put('/ait-projects/1/tasks/10', ['title' => 'Renamed'])->assertRedirect();
    expect(AitTask::query()->find(10)?->title)->toBe('Renamed');
});

it('draws the writes table() declares on the edit page and none on the view page', function (): void {
    expect(aitActionKeys(aitRegion('/ait-projects/1/edit')))->toContain('create', 'edit', 'delete', 'deleteBulk')
        ->and(AitTasksManager::$readOnlyInTable)->toBeFalse();

    expect(array_intersect(aitActionKeys(aitRegion('/ait-projects/1')), ['create', 'edit', 'delete', 'deleteBulk']))->toBe([])
        ->and(AitTasksManager::$readOnlyInTable)->toBeTrue();
});

it('keeps the view page read only whatever hidden() or visible() the author puts on a factory action', function (): void {
    AitTasksManager::$forceVisible = true;

    expect(aitActionKeys(aitRegion('/ait-projects/1/edit')))->toContain('create', 'edit', 'delete', 'deleteBulk')
        // A row action's node stays on the wire under an author's hidden(false); the refusal is asked of each row.
        ->and(array_intersect(aitActionKeys(aitRegion('/ait-projects/1')), ['create', 'deleteBulk']))->toBe([]);

    $project = AitProject::query()->findOrFail(1);
    $task = AitTask::query()->findOrFail(10);
    $update = AitTasksManager::getUrl(AitProjectResource::class, 'update', $project);

    expect(AitTasksManager::getTable($project)->drawnActionFor($update, 'put', $task))->not->toBeNull()
        ->and(AitTasksManager::getTable($project, readOnly: true)->drawnActionFor($update, 'put', $task))->toBeNull();
});

it('keeps a refused owner update and a refused manager check in the authorization channel, whatever hidden() or visible() the author puts on a factory action', function (): void {
    AitTasksManager::$forceVisible = true;
    $project = AitProject::query()->findOrFail(1);
    $task = AitTask::query()->findOrFail(10);
    $update = AitTasksManager::getUrl(AitProjectResource::class, 'update', $project);

    // The manager's own check refuses create and deleteAny (an ability naming no row): the header and the bulk action are not drawn.
    AitTasksManager::$refuseMutation = ['create', 'deleteAny'];
    expect(array_intersect(aitActionKeys(aitRegion('/ait-projects/1/edit')), ['create', 'deleteBulk']))->toBe([])
        ->and(aitActionKeys(aitRegion('/ait-projects/1/edit')))->toContain('edit', 'delete');

    // A row ability the manager's check refuses: the row action is refused for the row, whatever the author puts on it.
    AitTasksManager::$refuseMutation = ['update'];
    expect(AitTasksManager::getTable($project)->drawnActionFor($update, 'put', $task))->toBeNull();

    // The owner's update refused: no header or bulk node, and a row action's node is refused for every row.
    AitTasksManager::$refuseMutation = [];
    AitProjectPolicy::$refuseUpdate = true;
    app()->instance('request', Request::create('/'));

    $owned = AitTasksManager::for($project);

    expect($owned->createAction()->hidden(false)->visible(true)->isVisible())->toBeFalse()
        ->and($owned->deleteBulkAction()->hidden(false)->visible(true)->isVisible())->toBeFalse()
        ->and(AitTasksManager::getTable($project)->drawnActionFor($update, 'put', $task))->toBeNull()
        ->and(AitTasksManager::getTable($project)->drawnActionFor(AitTasksManager::getUrl(AitProjectResource::class, 'destroy', $project), 'delete', $task))->toBeNull();

    $this->put('/ait-projects/1/tasks/10', ['title' => 'Forged'])->assertForbidden();
    expect(AitTask::query()->find(10)?->title)->toBe('Ship');
});
