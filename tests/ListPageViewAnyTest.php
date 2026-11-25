<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

/*
 * ADR-0155: a resource's list page asks the model's viewAny policy on its GET, as v5's does, so
 * the sidebar item and the list answer the same gate.
 */
class LvProject extends Model
{
    protected $table = 'lv_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<LvTask, $this> */
    public function lvTasks(): HasMany
    {
        return $this->hasMany(LvTask::class, 'project_id');
    }
}

class LvTask extends Model
{
    protected $table = 'lv_tasks';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<LvProject, $this> */
    public function lvProject(): BelongsTo
    {
        return $this->belongsTo(LvProject::class, 'project_id');
    }
}

class LvPolicy
{
    public static bool $allows = true;

    public function viewAny(?object $user): bool
    {
        return static::$allows;
    }
}

/** A policy that answers other abilities but declares no viewAny. */
class LvViewOnlyPolicy
{
    public function view(?object $user, Model $record): bool
    {
        return false;
    }
}

class LvProjectResource extends Resource
{
    protected static ?string $model = LvProject::class;

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRecords::class];
    }
}

class LvTaskResource extends LvProjectResource
{
    protected static ?string $model = LvTask::class;

    protected static ?string $parentResource = LvProjectResource::class;
}

beforeEach(function (): void {
    Schema::create('lv_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('lv_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('name');
    });

    LvProject::query()->create(['name' => 'Apollo']);
    LvTask::query()->create(['project_id' => 1, 'name' => 'Write docs']);
    LvPolicy::$allows = true;
    LvProjectResource::routes();
    LvTaskResource::routes();
});

afterEach(function (): void {
    Schema::dropIfExists('lv_tasks');
    Schema::dropIfExists('lv_projects');
});

it('answers 403 on the list GET when the policy refuses viewAny', function (): void {
    Gate::policy(LvProject::class, LvPolicy::class);
    LvPolicy::$allows = false;

    $this->get('/lv-projects', ['X-Inertia' => 'true'])->assertForbidden();
});

it('draws the list when the policy allows viewAny', function (): void {
    Gate::policy(LvProject::class, LvPolicy::class);

    $this->get('/lv-projects', ['X-Inertia' => 'true'])->assertOk()->assertSee('Apollo');
});

it('draws the list for a model with no policy, or a policy without viewAny', function (?string $policy): void {
    if ($policy !== null) {
        Gate::policy(LvProject::class, $policy);
    }

    $this->get('/lv-projects', ['X-Inertia' => 'true'])->assertOk()->assertSee('Apollo');
})->with(['no policy' => [null], 'no viewAny method' => [LvViewOnlyPolicy::class]]);

it('lets a refusing Gate::before() stand where no policy answers, as v5 does', function (): void {
    $this->actingAs(new GenericUser(['id' => 1]));
    Gate::before(fn (): bool => false);

    $this->get('/lv-projects', ['X-Inertia' => 'true'])->assertForbidden();
});

it('asks a nested list\'s viewAny after its parent boundary', function (): void {
    Gate::policy(LvTask::class, LvPolicy::class);

    $this->get('/lv-projects/1/lv-tasks', ['X-Inertia' => 'true'])->assertOk()->assertSee('Write docs');

    LvPolicy::$allows = false;

    // A missing parent answers 404 before the refused viewAny is asked.
    $this->get('/lv-projects/9/lv-tasks', ['X-Inertia' => 'true'])->assertNotFound();
    $this->get('/lv-projects/1/lv-tasks', ['X-Inertia' => 'true'])->assertForbidden();
});

/*
 * ADR-0155 amendment (S2): a reader viewAny refuses reads and writes no rows through any route the
 * list page owns, asked at one seam on the routes Resource::routes() registers for it.
 */
dataset('list routes', [
    'the page GET' => ['GET', '/lv-projects', 200],
    'the page HEAD' => ['HEAD', '/lv-projects', 200],
    'the re-evaluation POST' => ['POST', '/lv-projects/_oriel/reactive', 200],
    'the columns route' => ['POST', '/lv-projects/_oriel/columns/nope', 404],
    'the options GET' => ['GET', '/lv-projects/options/nope', 404],
    'the create-option POST' => ['POST', '/lv-projects/options/nope', 404],
    'the export submit' => ['POST', '/lv-projects/export/nope', 404],
    'the import submit' => ['POST', '/lv-projects/import/nope', 404],
    'the import upload' => ['POST', '/lv-projects/import/nope/upload', 404],
    'the import example' => ['GET', '/lv-projects/import/nope/example', 404],
]);

it('covers every route the list page registers', function (): void {
    $registered = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (Illuminate\Routing\Route $route): bool => ($route->defaults['resource'] ?? null) === LvProjectResource::class)
        ->map(fn (Illuminate\Routing\Route $route): string => implode('|', $route->methods()).' '.$route->uri())
        ->sort()->values()->all();

    expect($registered)->toBe([
        'GET|HEAD lv-projects',
        'GET|HEAD lv-projects/import/{action}/example',
        'GET|HEAD lv-projects/options/{field}/{record?}',
        'POST lv-projects/_oriel/columns/{orielTable}/{orielRegion?}',
        'POST lv-projects/_oriel/reactive',
        'POST lv-projects/export/{action}',
        'POST lv-projects/import/{action}',
        'POST lv-projects/import/{action}/upload',
        'POST lv-projects/options/{field}/{record?}',
    ]);
});

it('answers 403 on every list route when the policy refuses viewAny', function (string $method, string $uri): void {
    Gate::policy(LvProject::class, LvPolicy::class);
    LvPolicy::$allows = false;

    $this->call($method, $uri, [], [], [], ['HTTP_X-Inertia' => 'true'])->assertForbidden();
})->with('list routes');

it('answers 403 on every list route when a Gate::before() refuses and no policy answers', function (string $method, string $uri): void {
    $this->actingAs(new GenericUser(['id' => 1]));
    Gate::before(fn (): bool => false);

    $this->call($method, $uri, [], [], [], ['HTTP_X-Inertia' => 'true'])->assertForbidden();
})->with('list routes');

it('lets every list route answer for itself when viewAny allows, is absent, or has no policy', function (?string $policy, string $method, string $uri, int $status): void {
    if ($policy !== null) {
        Gate::policy(LvProject::class, $policy);
    }

    $this->call($method, $uri, [], [], [], ['HTTP_X-Inertia' => 'true'])->assertStatus($status);
})->with(['allowing policy' => [LvPolicy::class], 'no policy' => [null], 'no viewAny method' => [LvViewOnlyPolicy::class]])->with('list routes');

it('serves the rows to an allowed re-evaluation and none to a refused one', function (): void {
    Gate::policy(LvProject::class, LvPolicy::class);
    $post = fn () => $this->post('/lv-projects/_oriel/reactive', [], ['X-Inertia' => 'true']);

    $post()->assertOk()->assertSee('Apollo');

    LvPolicy::$allows = false;

    $post()->assertForbidden()->assertDontSee('Apollo');
});

it('asks a nested list route\'s viewAny after its parent boundary', function (string $method, string $suffix): void {
    Gate::policy(LvTask::class, LvPolicy::class);
    LvPolicy::$allows = false;

    $this->call($method, '/lv-projects/9/lv-tasks'.$suffix)->assertNotFound();
    $this->call($method, '/lv-projects/1/lv-tasks'.$suffix)->assertForbidden();
})->with([
    'the re-evaluation POST' => ['POST', '/_oriel/reactive'],
    'the columns route' => ['POST', '/_oriel/columns/nope'],
    'the options GET' => ['GET', '/options/nope'],
    'the export submit' => ['POST', '/export/nope'],
]);
