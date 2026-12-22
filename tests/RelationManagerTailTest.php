<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\CreateAction;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\EditAction;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\ReplicateAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\ViewAction;
use Oriel\Oriel\Schema\Enums\IconPosition;

/*
 * v5's relation manager tail: a hand-built ReplicateAction answers the manager's read only switch
 * and its `replicate` ability, and the manager's tab (`getTabComponent()`) carries its icon, badge
 * and tooltip.
 */
class RmtProject extends Model
{
    protected $table = 'rmt_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<RmtTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(RmtTask::class, 'project_id');
    }
}

class RmtTask extends Model
{
    protected $table = 'rmt_tasks';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<RmtProject, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(RmtProject::class, 'project_id');
    }
}

class RmtTasksManager extends RelationManager
{
    /** @var list<string> */
    public static array $refuse = [];

    public static IconPosition $position = IconPosition::Before;

    protected static string $relationship = 'tasks';

    protected static ?string $icon = 'list-checks';

    protected static ?string $badgeColor = 'success';

    protected static ?string $badgeTooltip = 'Open tasks';

    public static bool $isBadgeLazyLoaded = false;

    public static function authorizeMutation(Model $parent, string $ability, ?Model $record = null): void
    {
        if (in_array($ability, self::$refuse, true)) {
            throw new AuthorizationException;
        }
    }

    public static function getIconPosition(Model $ownerRecord, string $pageClass): IconPosition|string
    {
        return self::$position;
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) $ownerRecord->tasks()->count();
    }

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')])->recordActions([ReplicateAction::make(), ReplicateAction::make()->key('own')->authorize(true), CreateAction::make()->key('mk'), Action::make('plain')]);
    }
}

beforeEach(function (): void {
    Schema::create('rmt_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('rmt_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('title');
    });
    RmtProject::insert([['id' => 1, 'name' => 'Apollo']]);
    RmtTask::insert([['id' => 10, 'project_id' => 1, 'title' => 'Ship']]);
    RmtTasksManager::$refuse = [];
    RmtTasksManager::$position = IconPosition::Before;
});

function rmtReplicateVisible(bool $readOnly, int $index = 0): bool
{
    $project = RmtProject::query()->findOrFail(1);
    $task = RmtTask::query()->findOrFail(10);
    $action = array_values(array_filter(RmtTasksManager::getTable($project, readOnly: $readOnly)->actionSearchChildren(), static fn (mixed $child): bool => $child instanceof ReplicateAction))[$index];

    return $action->record($task)->isVisible();
}

it('draws a hand built ReplicateAction for a row the replicate ability allows, and not read only or refused', function (): void {
    expect(rmtReplicateVisible(readOnly: false))->toBeTrue()
        ->and(rmtReplicateVisible(readOnly: true))->toBeFalse();

    RmtTasksManager::$refuse = ['replicate'];

    expect(rmtReplicateVisible(readOnly: false))->toBeFalse()
        // An author's own authorize() replaces the manager's answer.
        ->and(rmtReplicateVisible(readOnly: true, index: 1))->toBeTrue();
});

it('builds the manager tab from its icon, badge, colour and tooltip, with the icon before the label unless the manager says after', function (): void {
    $project = RmtProject::query()->findOrFail(1);
    $tab = RmtTasksManager::getTabComponent($project, 'App\\EditProject')->toNode();

    expect($tab['props']['label'])->toBe('Tasks')
        ->and($tab['props']['icon'])->toBe('list-checks')
        ->and((array) $tab['props']['badge'])->toMatchArray(['label' => '1', 'color' => 'success', 'tooltip' => 'Open tasks'])
        ->and($tab['props'])->not->toHaveKey('iconPosition');

    RmtTasksManager::$position = IconPosition::After;

    expect(RmtTasksManager::getTabComponent($project, 'App\\EditProject')->toNode()['props']['iconPosition'])->toBe('after');
});

class RmtTaskResource extends Oriel\Oriel\Resources\Resource
{
    protected static ?string $model = RmtTask::class;

    protected static ?string $slug = 'rmt-tasks';

    protected static ?string $modelLabel = 'chore';

    protected static ?string $parentResource = RmtProjectResource::class;

    protected static ?string $parentRelationship = 'tasks';

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')]);
    }

    public static function table(Table $table): Table
    {
        // A resource's table names its own query, which the manager's relation scope must outlive.
        return $table->query(RmtTask::query())->columns([TextColumn::make('title')]);
    }

    public static function getPages(): array
    {
        return [];
    }
}

class RmtRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}

class RmtProjectResource extends Oriel\Oriel\Resources\Resource
{
    protected static ?string $storeRequest = RmtRequest::class;

    protected static ?string $updateRequest = RmtRequest::class;

    protected static ?string $model = RmtProject::class;

    protected static ?string $slug = 'rmt-projects';

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

class RmtRelatedManager extends RelationManager
{
    protected static ?string $relatedResource = RmtTaskResource::class;
}

it('takes the relationship, labels, form and table from a related resource and keeps the relation scope', function (): void {
    $project = RmtProject::query()->findOrFail(1);
    RmtTask::insert([['id' => 11, 'project_id' => 2, 'title' => 'Other']]);

    $table = RmtRelatedManager::getTable($project);

    expect(RmtRelatedManager::getRelationshipName())->toBe('tasks')
        ->and(RmtRelatedManager::getModelLabel())->toBe('chore')
        ->and(RmtRelatedManager::getPluralModelLabel())->toBe('chores')
        ->and(json_encode(RmtRelatedManager::relationshipForm(owner: $project)->toNode()))->toContain('"title"')
        ->and(json_encode($table->toNode()))->toContain('"title"')
        ->and($table->getQuery()?->pluck('title')->all())->toBe(['Ship']);
});

it('hides a hand built preset in a read only manager and leaves a plain action alone, as v5 does', function (): void {
    $project = RmtProject::query()->findOrFail(1);
    $task = RmtTask::query()->findOrFail(10);
    $visible = static fn (bool $readOnly, string $class): bool => array_values(array_filter(
        RmtTasksManager::getTable($project, readOnly: $readOnly)->actionSearchChildren(),
        static fn (mixed $child): bool => $child instanceof $class && ($class !== Action::class || $child::class === Action::class),
    ))[0]->record($task)->isVisible();

    expect($visible(false, CreateAction::class))->toBeTrue()
        ->and($visible(true, CreateAction::class))->toBeFalse()
        ->and($visible(true, Action::class))->toBeTrue();

    // The replicate ability gates replicate alone.
    RmtTasksManager::$refuse = ['replicate'];

    expect($visible(false, CreateAction::class))->toBeTrue();
});

class RmtNestedTaskResource extends Oriel\Oriel\Resources\Resource
{
    protected static ?string $storeRequest = RmtRequest::class;

    protected static ?string $updateRequest = RmtRequest::class;

    protected static ?string $model = RmtTask::class;

    protected static ?string $slug = 'rmt-nested-tasks';

    protected static ?string $parentResource = RmtProjectResource::class;

    protected static ?string $parentRelationship = 'tasks';

    protected static ?string $inverseRelationship = 'project';

    public static function table(Table $table): Table
    {
        return $table->query(RmtTask::query())->columns([TextColumn::make('title')]);
    }
}

class RmtLinkedManager extends RelationManager
{
    protected static ?string $relatedResource = RmtNestedTaskResource::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')])
            ->headerActions([CreateAction::make()->model(RmtTask::class)])
            ->recordActions([EditAction::make(), ViewAction::make(), DeleteAction::make(), EditAction::make()->key('own')->url('/own'), EditAction::make()->key('other')->model(RmtProject::class)]);
    }
}

it('links a hand built create, edit and view action to the related resource\'s pages under the owner, and leaves a modal, a url and other actions alone', function (): void {
    RmtProjectResource::routes();
    RmtNestedTaskResource::routes();
    $project = RmtProject::query()->findOrFail(1);
    $task = RmtTask::query()->findOrFail(10);
    $table = RmtLinkedManager::getTable($project);
    $actions = $table->actionSearchChildren();
    $url = static fn (int $i): ?string => $actions[$i]->record($task)->toNode()['props']['url'] ?? null;

    // Record actions come first in the search order, then the header's.
    expect($url(0))->toBe('/rmt-projects/1/rmt-nested-tasks/10/edit')
        ->and($url(1))->toBe('/rmt-projects/1/rmt-nested-tasks/10')
        ->and($url(2))->toBeNull()
        ->and($url(3))->toBe('/own')
        // An action of another model is not the related resource's.
        ->and($url(4))->toBeNull()
        ->and($url(5))->toBe('/rmt-projects/1/rmt-nested-tasks/create');
});

class RmtNoEditResource extends RmtNestedTaskResource
{
    protected static ?string $slug = 'rmt-no-edit';

    public static function getPages(): array
    {
        return ['index' => ListRecords::class];
    }
}

class RmtNoEditManager extends RelationManager
{
    protected static ?string $relatedResource = RmtNoEditResource::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')])->recordActions([EditAction::make()]);
    }
}

it('links nothing for a page the related resource does not declare', function (): void {
    $action = RmtNoEditManager::getTable(RmtProject::query()->findOrFail(1))->actionSearchChildren()[0];

    expect($action->hasUrl())->toBeFalse();
});

it('loads the manager tab badge after the page under $isBadgeLazyLoaded, as v5 does', function (): void {
    $project = RmtProject::query()->findOrFail(1);

    RmtTasksManager::$isBadgeLazyLoaded = true;
    $lazy = RmtTasksManager::getTabComponent($project, 'App\\EditProject');
    RmtTasksManager::$isBadgeLazyLoaded = false;

    expect($lazy->isBadgeLazyLoaded())->toBeTrue()
        ->and(RmtTasksManager::getTabComponent($project, 'App\\EditProject')->isBadgeLazyLoaded())->toBeFalse();
});
