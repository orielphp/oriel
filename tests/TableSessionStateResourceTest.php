<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Support\PersistedTableState;

/*
 * A relation manager's table remembers its state per owner record, through a resource's own view
 * page: the plain region restores through the arrival redirect, the deferred one silently in its
 * first fetch.
 */
class SsrProject extends Model
{
    protected $table = 'ssr_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<SsrTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(SsrTask::class, 'project_id');
    }
}

class SsrTask extends Model
{
    protected $table = 'ssr_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

class SsrProjectResource extends Resource
{
    protected static ?string $model = SsrProject::class;

    protected static ?string $slug = 'ssr-projects';

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table->query(SsrProject::query())->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => SsrListProjects::class, 'view' => SsrViewProject::class];
    }
}

class SsrListProjects extends ListRecords {}

class SsrViewProject extends ViewRecord
{
    protected function content(): array
    {
        return [...parent::content(), Region::make('tasks')];
    }

    protected function regions(): array
    {
        return ['tasks' => fn (): array => [$this->relationTable(SsrTasksManager::class)]];
    }
}

class SsrTasksManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')->sortable()])->persistSortInSession();
    }
}

const SSR_INERTIA = ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'];

beforeEach(function (): void {
    Schema::create('ssr_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('ssr_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('title');
    });
    SsrProject::insert([['id' => 1, 'name' => 'Apollo'], ['id' => 2, 'name' => 'Zephyr']]);
    SsrTask::insert([['id' => 1, 'project_id' => 1, 'title' => 'B'], ['id' => 2, 'project_id' => 1, 'title' => 'A']]);

    Route::middleware('web')->group(fn () => SsrProjectResource::routes());
});

afterEach(function (): void {
    Schema::dropIfExists('ssr_projects');
    Schema::dropIfExists('ssr_tasks');
});

it('remembers a manager\'s sort per owner record through a resource page and restores it on arrival', function (): void {
    $identifier = SsrTasksManager::getQueryStringIdentifier();

    $this->get('/ssr-projects/1?'.http_build_query([$identifier => ['sort' => '-title']]), SSR_INERTIA)->assertOk();

    $this->get('/ssr-projects/2', SSR_INERTIA)->assertOk();
    $location = urldecode((string) $this->get('/ssr-projects/1', SSR_INERTIA)->assertRedirect()->headers->get('Location'));

    expect($location)->toContain("{$identifier}[sort]=-title")
        ->and(session()->get(PersistedTableState::sessionKey('ssr-projects/1', SsrTasksManager::getSlug())))->toBe(['sort' => '-title']);
});

// A manager's table defers its own loading, so the page names its key when it asks for it.
it('restores a manager\'s table silently in its first fetch only', function (): void {
    $identifier = SsrTasksManager::getQueryStringIdentifier();
    $slug = SsrTasksManager::getSlug();
    $region = [...SSR_INERTIA, 'X-Inertia-Partial-Component' => 'OrielPage', 'X-Inertia-Partial-Data' => 'regions.tasks', 'X-Oriel-Loaded' => $slug];
    $restored = fn (array $headers): mixed => data_get($this->get('/ssr-projects/1', $headers)->assertOk()->json('props.regions.tasks'), '0.props.restoredQuery');

    $this->get('/ssr-projects/1?'.http_build_query([$identifier => ['sort' => '-title']]), SSR_INERTIA)->assertOk();

    expect($restored([...$region, 'X-Oriel-Mount' => $slug]))->toBe(["{$identifier}[sort]" => '-title'])
        ->and($restored($region))->toBeNull();
});
