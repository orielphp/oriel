<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/*
 * A manager's reads ask the related model's viewAny, and the prefill read asks view for its row, as
 * v5 asks both before it shows a manager or a row (RelationManager::canViewForRecord and the
 * ViewAction authorization). A refusal answers 404, as a row outside the scope does.
 */
class RgProject extends Model
{
    protected $table = 'rg_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<RgTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(RgTask::class, 'project_id');
    }
}

class RgTask extends Model
{
    protected $table = 'rg_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

class RgPolicy
{
    /** @var list<string> */
    public static array $asked = [];

    public static bool $denyViewAny = false;

    public static ?string $denyViewOf = null;

    public function viewAny(?object $user): bool
    {
        static::$asked[] = 'viewAny';

        return ! static::$denyViewAny;
    }

    public function view(?object $user, Model $record): bool
    {
        static::$asked[] = 'view:'.$record->getAttribute('title');

        return $record->getAttribute('title') !== static::$denyViewOf;
    }
}

class RgRequest extends FormRequest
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

class RgProjectResource extends Resource
{
    protected static ?string $model = RgProject::class;

    protected static ?string $slug = 'rg-projects';

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table->query(RgProject::query())->columns([TextColumn::make('name')]);
    }
}

class RgTasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $storeRequest = RgRequest::class;

    protected static ?string $updateRequest = RgRequest::class;

    protected static ?string $recordTitleAttribute = 'title';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title'), Select::make('kind')->searchable()->getSearchResultsUsing(fn (string $search): array => ['a' => 'A'])]);
    }
}

class RgOptedOutTasksRelationManager extends RgTasksRelationManager
{
    public static function authorizeView(Model $parent, string $ability, ?Model $record = null): void {}
}

beforeEach(function (): void {
    Schema::create('rg_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('rg_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id')->nullable();
        $table->string('title');
    });

    RgProject::insert([['id' => 1, 'name' => 'Apollo']]);
    RgTask::insert([
        ['id' => 10, 'project_id' => 1, 'title' => 'Visible'],
        ['id' => 11, 'project_id' => 1, 'title' => 'Hidden'],
        ['id' => 12, 'project_id' => null, 'title' => 'Free'],
    ]);

    Route::get('/rg-projects/{record}/edit', fn (): string => '')->name('rg-projects.edit');
    RgTasksRelationManager::routes(RgProjectResource::class);

    RgPolicy::$asked = [];
    RgPolicy::$denyViewAny = false;
    RgPolicy::$denyViewOf = null;
});

/** @return array<string, array{Closure}> */
function rgReads(): array
{
    return [
        'the prefill read' => [fn ($t) => $t->getJson('/rg-projects/1/tasks/10')],
        'the associate picker' => [fn ($t) => $t->getJson('/rg-projects/1/tasks/associatable')],
        'the options route' => [fn ($t) => $t->getJson('/rg-projects/1/tasks/options/kind')],
    ];
}

it('answers 404 on every read when viewAny is refused, and the policy was asked viewAny', function (Closure $read): void {
    Gate::policy(RgTask::class, RgPolicy::class);
    RgPolicy::$denyViewAny = true;

    $read($this)->assertNotFound();

    expect(RgPolicy::$asked)->toContain('viewAny');
})->with(rgReads());

it('answers the prefill read and the picker when viewAny is allowed, the positive control', function (): void {
    Gate::policy(RgTask::class, RgPolicy::class);

    $this->getJson('/rg-projects/1/tasks/10')->assertOk()->assertJsonPath('title', 'Visible');
    $this->getJson('/rg-projects/1/tasks/associatable')->assertOk();
    $this->getJson('/rg-projects/1/tasks/options/kind')->assertOk();
});

it('answers the prefill read 404 for a row view refuses and 200 for its sibling', function (): void {
    Gate::policy(RgTask::class, RgPolicy::class);
    RgPolicy::$denyViewOf = 'Hidden';

    $this->getJson('/rg-projects/1/tasks/11')->assertNotFound();
    $this->getJson('/rg-projects/1/tasks/10')->assertOk();

    expect(RgPolicy::$asked)->toContain('view:Hidden');
});

it('asks nothing when no policy declares the method, as v5 does', function (): void {
    $this->getJson('/rg-projects/1/tasks/11')->assertOk();
    $this->getJson('/rg-projects/1/tasks/associatable')->assertOk();
});

it('answers a row of another parent 404 before the policy is asked about it', function (): void {
    Gate::policy(RgTask::class, RgPolicy::class);

    $this->getJson('/rg-projects/1/tasks/12')->assertNotFound();

    expect(RgPolicy::$asked)->not->toContain('view:Free');
});

it('does not ask viewAny of a write, which asks its own ability', function (): void {
    Gate::policy(RgTask::class, RgPolicy::class);
    RgPolicy::$denyViewAny = true;

    $this->post('/rg-projects/1/tasks', ['title' => 'New'])->assertRedirect();

    expect(RgPolicy::$asked)->not->toContain('viewAny');
});

it('lets a manager opt out by overriding authorizeView, as authorizeMutation is overridden', function (): void {
    Gate::policy(RgTask::class, RgPolicy::class);
    RgPolicy::$denyViewAny = true;
    RgOptedOutTasksRelationManager::routes(RgProjectResource::class, 'rg-opt');

    $this->getJson('/rg-opt/1/tasks/10')->assertOk();
});

it('exposes the same answers to an author hiding a row action', function (): void {
    Gate::policy(RgTask::class, RgPolicy::class);
    RgPolicy::$denyViewOf = 'Hidden';
    $project = RgProject::find(1);

    expect(RgTasksRelationManager::canViewAny($project))->toBeTrue()
        ->and(RgTasksRelationManager::canView($project, RgTask::find(10)))->toBeTrue()
        ->and(RgTasksRelationManager::canView($project, RgTask::find(11)))->toBeFalse();

    RgPolicy::$denyViewAny = true;

    expect(RgTasksRelationManager::canViewAny($project))->toBeFalse();
});

it('asks viewAny of an export submit and an import example, the policy consulted before any action is looked up', function (string $method, string $url): void {
    Gate::policy(RgTask::class, RgPolicy::class);
    RgPolicy::$denyViewAny = true;

    $this->call($method, $url)->assertNotFound();

    expect(RgPolicy::$asked)->toContain('viewAny');
})->with([
    'export' => ['POST', '/rg-projects/1/tasks/export/export'],
    'import example' => ['GET', '/rg-projects/1/tasks/import/import/example'],
]);
