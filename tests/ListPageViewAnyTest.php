<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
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
use Oriel\Oriel\Http\SkipUnchangedSessionWrite;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/*
 * ADR-0155: a resource's list page asks the model's viewAny policy on its GET, as v5's does, so
 * the sidebar item and the list answer the same gate.
 */
class LvProject extends Model
{
    use SoftDeletes;

    protected $table = 'lv_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<LvTask, $this> */
    public function lvTasks(): HasMany
    {
        return $this->hasMany(LvTask::class, 'project_id');
    }

    /** @return HasMany<LvNote, $this> */
    public function lvNotes(): HasMany
    {
        return $this->hasMany(LvNote::class, 'project_id');
    }

    /** @return BelongsToMany<LvTag, $this> */
    public function lvTags(): BelongsToMany
    {
        return $this->belongsToMany(LvTag::class, 'lv_project_tag', 'project_id', 'tag_id');
    }
}

class LvTag extends Model
{
    protected $table = 'lv_tags';

    protected $guarded = [];

    public $timestamps = false;
}

class LvNote extends Model
{
    use SoftDeletes;

    protected $table = 'lv_notes';

    protected $guarded = [];

    public $timestamps = false;
}

class LvRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['required', 'string']];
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

/** Allows every ability a resource route asks, and declares no viewAny. */
class LvEveryAbilityButViewAnyPolicy
{
    public function view(?object $user, Model $record): bool
    {
        return true;
    }

    public function create(?object $user): bool
    {
        return true;
    }

    public function update(?object $user, Model $record): bool
    {
        return true;
    }

    public function delete(?object $user, Model $record): bool
    {
        return true;
    }

    public function restore(?object $user, Model $record): bool
    {
        return true;
    }

    public function forceDelete(?object $user, Model $record): bool
    {
        return true;
    }
}

/** Allows every ability a resource route asks, and viewAny as LvPolicy answers it. */
class LvEveryAbilityPolicy extends LvEveryAbilityButViewAnyPolicy
{
    public function viewAny(?object $user): bool
    {
        return LvPolicy::$allows;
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

    protected static ?string $storeRequest = LvRequest::class;

    protected static ?string $updateRequest = LvRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }

    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }
}

class LvNotesRelationManager extends RelationManager
{
    protected static string $relationship = 'lvNotes';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $storeRequest = LvRequest::class;

    protected static ?string $updateRequest = LvRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }
}

/** A pivot manager with only its own family and the reads, the CRUD writes being LvNotes'. */
class LvTagsRelationManager extends RelationManager
{
    protected static string $relationship = 'lvTags';

    protected static ?string $recordTitleAttribute = 'name';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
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
        $table->softDeletes();
    });
    Schema::create('lv_notes', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id')->nullable();
        $table->string('name');
        $table->softDeletes();
    });
    Schema::create('lv_tags', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('lv_project_tag', function (Blueprint $table): void {
        $table->foreignId('project_id');
        $table->foreignId('tag_id');
    });
    Schema::create('lv_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('name');
    });

    LvProject::query()->create(['name' => 'Apollo']);
    LvProject::query()->create(['name' => 'Binned', 'deleted_at' => now()]);
    LvTask::query()->create(['project_id' => 1, 'name' => 'Write docs']);
    LvNote::query()->create(['project_id' => 1, 'name' => 'Kept']);
    LvNote::query()->create(['project_id' => 1, 'name' => 'Trashed', 'deleted_at' => now()]);
    LvNote::query()->create(['name' => 'Unowned']);
    LvTag::query()->create(['name' => 'Attached']);
    LvTag::query()->create(['name' => 'Free']);
    LvProject::query()->find(1)?->lvTags()->attach(1);
    LvPolicy::$allows = true;
    LvProjectResource::routes();
    LvTaskResource::routes();
    LvNotesRelationManager::routes(LvProjectResource::class);
    LvTagsRelationManager::routes(LvProjectResource::class, except: ['store', 'update', 'destroy', 'bulkDestroy']);
});

afterEach(function (): void {
    Schema::dropIfExists('lv_tasks');
    Schema::dropIfExists('lv_project_tag');
    Schema::dropIfExists('lv_tags');
    Schema::dropIfExists('lv_notes');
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
    'the call route' => ['POST', '/lv-projects/_oriel/call/nope', 404],
    'the tab badges GET' => ['GET', '/lv-projects/_oriel/tab-badges/nope', 404],
    'the options GET' => ['GET', '/lv-projects/options/nope', 404],
    'the create-option POST' => ['POST', '/lv-projects/options/nope', 404],
    'the export submit' => ['POST', '/lv-projects/export/nope', 404],
    'the import submit' => ['POST', '/lv-projects/import/nope', 404],
    'the import upload' => ['POST', '/lv-projects/import/nope/upload', 404],
    'the import example' => ['GET', '/lv-projects/import/nope/example', 404],
]);

it('places every route a resource and its relation managers register', function (): void {
    $registered = fn (string $resource): array => collect(Route::getRoutes()->getRoutes())
        ->filter(fn (Illuminate\Routing\Route $route): bool => ($route->defaults['resource'] ?? null) === $resource)
        ->map(fn (Illuminate\Routing\Route $route): string => implode('|', $route->methods()).' '.$route->uri())
        ->sort()->values()->all();

    // Each is placed in a dataset below, or is the twin of one placed there: the nested child's, or
    // the pivot manager's read routes, which LvNotes' registration also binds. A route added
    // later fails here until it is placed, and so asked.
    expect($registered(LvProjectResource::class))->toBe([
        'DELETE lv-projects/{record}',
        'DELETE lv-projects/{record}/force',
        'DELETE lv-projects/{record}/lv-notes/bulk-force-delete',
        'DELETE lv-projects/{record}/lv-notes/{child}',
        'DELETE lv-projects/{record}/lv-notes/{child}/dissociate',
        'DELETE lv-projects/{record}/lv-notes/{child}/force',
        'DELETE lv-projects/{record}/lv-tags/{child}/detach',
        'GET|HEAD lv-projects',
        'GET|HEAD lv-projects/_oriel/tab-badges/{orielTable}/{orielRegion?}',
        'GET|HEAD lv-projects/create',
        'GET|HEAD lv-projects/import/{action}/example',
        'GET|HEAD lv-projects/options/{field}/{record?}',
        'GET|HEAD lv-projects/{record}',
        'GET|HEAD lv-projects/{record}/edit',
        'GET|HEAD lv-projects/{record}/lv-notes/associatable',
        'GET|HEAD lv-projects/{record}/lv-notes/import/{importAction}/example',
        'GET|HEAD lv-projects/{record}/lv-notes/options/{field}',
        'GET|HEAD lv-projects/{record}/lv-notes/tab-badges',
        'GET|HEAD lv-projects/{record}/lv-notes/{child}',
        'GET|HEAD lv-projects/{record}/lv-tags/attachable',
        'GET|HEAD lv-projects/{record}/lv-tags/import/{importAction}/example',
        'GET|HEAD lv-projects/{record}/lv-tags/options/{field}',
        'GET|HEAD lv-projects/{record}/lv-tags/tab-badges',
        'GET|HEAD lv-projects/{record}/lv-tags/{child}',
        'POST lv-projects',
        'POST lv-projects/_oriel/call/{orielAction}/{orielRecord?}',
        'POST lv-projects/_oriel/columns/{orielTable}/{orielRegion?}',
        'POST lv-projects/_oriel/reactive',
        'POST lv-projects/create/_oriel/call/{orielAction}/{orielRecord?}',
        'POST lv-projects/create/_oriel/reactive',
        'POST lv-projects/export/{action}',
        'POST lv-projects/import/{action}',
        'POST lv-projects/import/{action}/upload',
        'POST lv-projects/options/{field}/{record?}',
        'POST lv-projects/{record}/_oriel/call/{orielAction}/{orielRecord?}',
        'POST lv-projects/{record}/_oriel/reactive',
        'POST lv-projects/{record}/edit/_oriel/call/{orielAction}/{orielRecord?}',
        'POST lv-projects/{record}/edit/_oriel/reactive',
        'POST lv-projects/{record}/lv-notes',
        'POST lv-projects/{record}/lv-notes/associate',
        'POST lv-projects/{record}/lv-notes/bulk-destroy',
        'POST lv-projects/{record}/lv-notes/bulk-dissociate',
        'POST lv-projects/{record}/lv-notes/export/{exportAction}',
        'POST lv-projects/{record}/lv-notes/import/{importAction}',
        'POST lv-projects/{record}/lv-notes/import/{importAction}/upload',
        'POST lv-projects/{record}/lv-tags/attach',
        'POST lv-projects/{record}/lv-tags/bulk-detach',
        'POST lv-projects/{record}/lv-tags/export/{exportAction}',
        'POST lv-projects/{record}/lv-tags/import/{importAction}',
        'POST lv-projects/{record}/lv-tags/import/{importAction}/upload',
        'PUT lv-projects/{record}',
        'PUT lv-projects/{record}/lv-notes/bulk-restore',
        'PUT lv-projects/{record}/lv-notes/{child}',
        'PUT lv-projects/{record}/lv-notes/{child}/restore',
        'PUT lv-projects/{record}/restore',
    ])->and($registered(LvTaskResource::class))->toBe([
        'DELETE lv-projects/{lv_project}/lv-tasks/{record}',
        'DELETE lv-projects/{lv_project}/lv-tasks/{record}/force',
        'GET|HEAD lv-projects/{lv_project}/lv-tasks',
        'GET|HEAD lv-projects/{lv_project}/lv-tasks/_oriel/tab-badges/{orielTable}/{orielRegion?}',
        'GET|HEAD lv-projects/{lv_project}/lv-tasks/create',
        'GET|HEAD lv-projects/{lv_project}/lv-tasks/options/{field}/{record?}',
        'GET|HEAD lv-projects/{lv_project}/lv-tasks/{record}',
        'GET|HEAD lv-projects/{lv_project}/lv-tasks/{record}/edit',
        'POST lv-projects/{lv_project}/lv-tasks',
        'POST lv-projects/{lv_project}/lv-tasks/_oriel/call/{orielAction}/{orielRecord?}',
        'POST lv-projects/{lv_project}/lv-tasks/_oriel/columns/{orielTable}/{orielRegion?}',
        'POST lv-projects/{lv_project}/lv-tasks/_oriel/reactive',
        'POST lv-projects/{lv_project}/lv-tasks/create/_oriel/call/{orielAction}/{orielRecord?}',
        'POST lv-projects/{lv_project}/lv-tasks/create/_oriel/reactive',
        'POST lv-projects/{lv_project}/lv-tasks/export/{action}',
        'POST lv-projects/{lv_project}/lv-tasks/options/{field}/{record?}',
        'POST lv-projects/{lv_project}/lv-tasks/{record}/_oriel/call/{orielAction}/{orielRecord?}',
        'POST lv-projects/{lv_project}/lv-tasks/{record}/_oriel/reactive',
        'POST lv-projects/{lv_project}/lv-tasks/{record}/edit/_oriel/call/{orielAction}/{orielRecord?}',
        'POST lv-projects/{lv_project}/lv-tasks/{record}/edit/_oriel/reactive',
        'PUT lv-projects/{lv_project}/lv-tasks/{record}',
        'PUT lv-projects/{lv_project}/lv-tasks/{record}/restore',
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

/*
 * ADR-0155 second amendment: the whole resource asks viewAny, as v5 asks it in mount and hydrate on
 * all four resource pages. Every route a resource and its relation managers register is placed
 * here or in the list routes above, under a policy that allows every other ability.
 */
dataset('record routes', [
    'the create GET' => ['GET', '/lv-projects/create', [], 200],
    'the create re-evaluation' => ['POST', '/lv-projects/create/_oriel/reactive', [], 200],
    'the store' => ['POST', '/lv-projects', ['name' => 'New'], 302],
    'the edit GET' => ['GET', '/lv-projects/1/edit', [], 200],
    'the edit re-evaluation' => ['POST', '/lv-projects/1/edit/_oriel/reactive', [], 200],
    'the update' => ['PUT', '/lv-projects/1', ['name' => 'Renamed'], 302],
    'the destroy' => ['DELETE', '/lv-projects/1', [], 302],
    'the restore' => ['PUT', '/lv-projects/2/restore', [], 302],
    'the force delete' => ['DELETE', '/lv-projects/2/force', [], 302],
    'the view GET' => ['GET', '/lv-projects/1', [], 200],
    'the view re-evaluation' => ['POST', '/lv-projects/1/_oriel/reactive', [], 200],
    'a manager store' => ['POST', '/lv-projects/1/lv-notes', ['name' => 'New'], 302],
    'a manager prefill read' => ['GET', '/lv-projects/1/lv-notes/1', [], 200],
    'a manager update' => ['PUT', '/lv-projects/1/lv-notes/1', ['name' => 'Renamed'], 302],
    'a manager destroy' => ['DELETE', '/lv-projects/1/lv-notes/1', [], 302],
    'a manager restore' => ['PUT', '/lv-projects/1/lv-notes/2/restore', [], 302],
    'a manager force delete' => ['DELETE', '/lv-projects/1/lv-notes/2/force', [], 302],
    'a manager bulk destroy' => ['POST', '/lv-projects/1/lv-notes/bulk-destroy', ['mode' => 'explicit', 'records' => ['1']], 302],
    'a manager bulk restore' => ['PUT', '/lv-projects/1/lv-notes/bulk-restore', ['mode' => 'explicit', 'records' => ['2']], 302],
    'a manager bulk force delete' => ['DELETE', '/lv-projects/1/lv-notes/bulk-force-delete', ['mode' => 'explicit', 'records' => ['2']], 302],
    'a manager associate' => ['POST', '/lv-projects/1/lv-notes/associate', ['recordId' => 3], 302],
    'a manager bulk dissociate' => ['POST', '/lv-projects/1/lv-notes/bulk-dissociate', ['mode' => 'explicit', 'records' => ['1']], 302],
    'a manager associate picker' => ['GET', '/lv-projects/1/lv-notes/associatable', [], 200],
    'a manager dissociate' => ['DELETE', '/lv-projects/1/lv-notes/1/dissociate', [], 302],
    'a manager export submit' => ['POST', '/lv-projects/1/lv-notes/export/nope', [], 404],
    'a manager import submit' => ['POST', '/lv-projects/1/lv-notes/import/nope', [], 404],
    'a manager import upload' => ['POST', '/lv-projects/1/lv-notes/import/nope/upload', [], 404],
    'a manager import example' => ['GET', '/lv-projects/1/lv-notes/import/nope/example', [], 404],
    'a manager options GET' => ['GET', '/lv-projects/1/lv-notes/options/nope', [], 404],
    'a pivot manager attach' => ['POST', '/lv-projects/1/lv-tags/attach', ['recordId' => 2], 302],
    'a pivot manager bulk detach' => ['POST', '/lv-projects/1/lv-tags/bulk-detach', ['mode' => 'explicit', 'records' => ['1']], 302],
    'a pivot manager attach picker' => ['GET', '/lv-projects/1/lv-tags/attachable', [], 200],
    'a pivot manager detach' => ['DELETE', '/lv-projects/1/lv-tags/1/detach', [], 302],
]);

$lvCall = fn (string $method, string $uri, array $data = []) => test()->call($method, $uri, $data, [], [], ['HTTP_X-Inertia' => 'true']);

it('answers 403 on every record and relation manager route when the policy refuses viewAny and allows the rest', function (string $method, string $uri, array $data) use ($lvCall): void {
    Gate::policy(LvProject::class, LvEveryAbilityPolicy::class);
    LvPolicy::$allows = false;

    $lvCall($method, $uri, $data)->assertForbidden();
})->with('record routes');

it('lets every record and relation manager route answer for itself when viewAny allows, is absent, or has no policy', function (?string $policy, string $method, string $uri, array $data, int $status) use ($lvCall): void {
    if ($policy !== null) {
        Gate::policy(LvProject::class, $policy);
    }

    $lvCall($method, $uri, $data)->assertStatus($status);
})->with(['allowing policy' => [LvEveryAbilityPolicy::class], 'no policy' => [null], 'no viewAny method' => [LvEveryAbilityButViewAnyPolicy::class]])->with('record routes');

it('deletes nothing for a reader viewAny refuses, and deletes for one it allows', function () use ($lvCall): void {
    Gate::policy(LvProject::class, LvEveryAbilityPolicy::class);
    LvPolicy::$allows = false;

    $lvCall('DELETE', '/lv-projects/1')->assertForbidden();
    $lvCall('DELETE', '/lv-projects/1/lv-notes/1')->assertForbidden();
    $lvCall('DELETE', '/lv-projects/2/force')->assertForbidden();

    expect(LvProject::query()->find(1))->not->toBeNull()
        ->and(LvNote::query()->find(1))->not->toBeNull()
        ->and(LvProject::withTrashed()->find(2))->not->toBeNull();

    LvPolicy::$allows = true;

    $lvCall('DELETE', '/lv-projects/1')->assertRedirect();
    $lvCall('DELETE', '/lv-projects/1/lv-notes/1')->assertRedirect();
    $lvCall('DELETE', '/lv-projects/2/force')->assertRedirect();

    expect(LvProject::query()->find(1))->toBeNull()
        ->and(LvNote::query()->find(1))->toBeNull()
        ->and(LvProject::withTrashed()->find(2))->toBeNull();
});

it('asks a nested record route\'s own viewAny after its parent boundary', function (string $method, string $suffix, array $data, int $status) use ($lvCall): void {
    Gate::policy(LvTask::class, LvEveryAbilityPolicy::class);
    LvPolicy::$allows = false;

    $lvCall($method, '/lv-projects/9/lv-tasks'.$suffix, $data)->assertNotFound();
    $lvCall($method, '/lv-projects/1/lv-tasks'.$suffix, $data)->assertForbidden();

    LvPolicy::$allows = true;

    $lvCall($method, '/lv-projects/1/lv-tasks'.$suffix, $data)->assertStatus($status);
})->with([
    'the create GET' => ['GET', '/create', [], 200],
    'the create re-evaluation' => ['POST', '/create/_oriel/reactive', [], 200],
    'the store' => ['POST', '', ['name' => 'New'], 302],
    'the edit GET' => ['GET', '/1/edit', [], 200],
    'the edit re-evaluation' => ['POST', '/1/edit/_oriel/reactive', [], 200],
    'the update' => ['PUT', '/1', ['name' => 'Renamed'], 302],
    'the destroy' => ['DELETE', '/1', [], 302],
    'the view GET' => ['GET', '/1', [], 200],
    'the view re-evaluation' => ['POST', '/1/_oriel/reactive', [], 200],
]);

it('puts every resource and manager route behind the unchanged session write guard', function (): void {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route): bool => str_starts_with($route->uri(), 'lv-projects'));

    expect($routes->filter(fn ($route): bool => str_contains($route->uri(), '/lv-notes')))->not->toBeEmpty()
        ->and($routes->filter(fn ($route): bool => str_contains($route->uri(), '/lv-tags')))->not->toBeEmpty()
        ->and($routes->reject(fn ($route): bool => in_array(SkipUnchangedSessionWrite::class, $route->gatherMiddleware(), true))->map->uri()->values()->all())->toBe([]);
});
