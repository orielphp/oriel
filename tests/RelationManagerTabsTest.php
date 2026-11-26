<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Tabs\Tab;

/**
 * v5's RelationManager::getTabs() and getDefaultActiveTab() (ADR-0162 member 4): the manager's
 * tabs narrow its table, and a lazy loaded badge is answered by the manager's own tab badges
 * route, scoped to the owner and asked the read gate.
 */
class TbProject extends Model
{
    protected $table = 'tb_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<TbTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(TbTask::class, 'project_id');
    }
}

class TbTask extends Model
{
    protected $table = 'tb_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

class TbProjectResource extends Resource
{
    protected static ?string $model = TbProject::class;

    protected static ?string $slug = 'tb-projects';

    public static function table(Table $table): Table
    {
        return $table->query(TbProject::query())->columns([TextColumn::make('name')]);
    }
}

class TbTasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    public function getTabs(): array
    {
        return [
            null => Tab::make('All'),
            'open' => Tab::make('Open')->query(fn (Builder $query) => $query->where('done', false))
                ->badge(fn (): int => $this->getOwnerRecord()->tasks()->where('done', false)->count())
                ->lazyLoadedBadge(),
            'done' => Tab::make('Done')->query(fn (Builder $query) => $query->where('done', true)),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'open';
    }

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')]);
    }
}

beforeEach(function (): void {
    Schema::create('tb_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('tb_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('title');
        $table->boolean('done');
    });

    TbProject::insert([['id' => 1, 'name' => 'Ours'], ['id' => 2, 'name' => 'Theirs']]);
    TbTask::insert([
        ['id' => 1, 'project_id' => 1, 'title' => 'Open one', 'done' => false],
        ['id' => 2, 'project_id' => 1, 'title' => 'Done one', 'done' => true],
        ['id' => 3, 'project_id' => 2, 'title' => 'Theirs open', 'done' => false],
    ]);

    Route::get('/tb-projects/{record}/edit', fn (): string => '')->name('tb-projects.edit');
    TbTasksRelationManager::routes(TbProjectResource::class, except: ['store', 'update']);
});

/** @param  array<string, mixed>  $query */
function tbRows(array $query = []): array
{
    app()->instance('request', new Request($query));

    return array_column(TbTasksRelationManager::getTable(TbProject::find(1))->toNode()['props']['rows'], 'title');
}

it('narrows the manager\'s table by its tabs, opening on the default active tab', function (): void {
    expect(tbRows())->toBe(['Open one'])
        ->and(tbRows(['tasks' => ['tab' => 'done']]))->toBe(['Done one'])
        ->and(tbRows(['tasks' => ['tab' => '']]))->toBe(['Open one', 'Done one']);
});

it('answers a lazy badge on the manager\'s own route, counted for the owner the route names', function (): void {
    app()->instance('request', Request::create('/'));

    $url = TbTasksRelationManager::getTable(TbProject::find(1))->toNode()['props']['tabBadgesUrl'];

    expect($url)->toBe('/tb-projects/1/tasks/tab-badges')
        ->and($this->getJson($url)->assertOk()->json())->toBe(['open' => ['label' => '1']])
        ->and($this->getJson('/tb-projects/2/tasks/tab-badges')->assertOk()->json())->toBe(['open' => ['label' => '1']])
        ->and($this->getJson('/tb-projects/9/tasks/tab-badges')->status())->toBe(404);
});
