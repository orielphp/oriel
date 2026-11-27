<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

/**
 * v5's lazy loaded relation manager (`$isLazyLoaded`, `isLazyLoaded()`), ADR-0162 member 3: the
 * manager's table paints without its rows and fetches them on a follow-up, through the table's own
 * deferLoading() (ADR-0099). Opt in, where v5 defaults to lazy.
 */
class LzProject extends Model
{
    protected $table = 'lz_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<LzTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(LzTask::class, 'project_id');
    }
}

class LzTask extends Model
{
    protected $table = 'lz_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

class LzTasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?bool $isLazyLoaded = true;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')]);
    }
}

class LzEagerTasksRelationManager extends LzTasksRelationManager
{
    protected static ?bool $isLazyLoaded = false;
}

class LzDefaultTasksRelationManager extends LzTasksRelationManager
{
    protected static ?bool $isLazyLoaded = null;
}

beforeEach(function (): void {
    Schema::create('lz_projects', function (Blueprint $table): void {
        $table->id();
    });
    Schema::create('lz_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('title');
    });

    LzProject::insert(['id' => 1]);
    LzTask::insert(['id' => 1, 'project_id' => 1, 'title' => 'Ours']);
});

/** @param  class-string<RelationManager>  $manager */
function lzTable(string $manager, Request $request): array
{
    app()->instance('request', $request);

    $page = new class($manager) extends Page
    {
        /** @param  class-string<RelationManager>  $manager */
        public function __construct(private string $manager) {}

        protected function content(): array
        {
            return [$this->manager::getTable(LzProject::find(1))];
        }
    };

    return invokePage($page, $request)['props']['envelope']['schema']['children'][0]['props'];
}

it('paints a lazy loaded manager\'s table without its rows and fills them on the follow-up naming it', function (): void {
    $first = lzTable(LzTasksRelationManager::class, inertiaRequest('/'));

    $followUp = Request::create('/', 'GET', server: ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_PARTIAL_DATA' => 'envelope', 'HTTP_X_INERTIA_PARTIAL_COMPONENT' => 'OrielPage', 'HTTP_X_ORIEL_LOADED' => 'tasks']);

    // Fetched when the table scrolls into view, as v5's lazy manager is (ADR-0163).
    expect($first['withheld'])->toBe('visible')
        ->and($first)->not->toHaveKey('rows')
        ->and(array_column(lzTable(LzTasksRelationManager::class, $followUp)['rows'], 'title'))->toBe(['Ours'])
        ->and(LzTasksRelationManager::isLazyLoaded())->toBeTrue();
});

it('paints a manager that sets $isLazyLoaded = false with its rows at once', function (): void {
    expect(array_column(lzTable(LzEagerTasksRelationManager::class, inertiaRequest('/'))['rows'], 'title'))->toBe(['Ours'])
        ->and(LzEagerTasksRelationManager::isLazyLoaded())->toBeFalse();
});

it('lazy loads a manager that says nothing, v5\'s default (ADR-0163)', function (): void {
    expect(lzTable(LzDefaultTasksRelationManager::class, inertiaRequest('/'))['withheld'])->toBe('visible')
        ->and(LzDefaultTasksRelationManager::isLazyLoaded())->toBeTrue();
});

class LzClosureTasksRelationManager extends LzTasksRelationManager
{
    public function table(Table $table): Table
    {
        return parent::table($table)->deferLoading(fn (): bool => false);
    }
}

it('keeps a deferral the manager\'s table() declared by closure over its lazy loading', function (): void {
    expect(array_column(lzTable(LzClosureTasksRelationManager::class, inertiaRequest('/'))['rows'], 'title'))->toBe(['Ours'])
        ->and(LzClosureTasksRelationManager::isLazyLoaded())->toBeTrue();
});
