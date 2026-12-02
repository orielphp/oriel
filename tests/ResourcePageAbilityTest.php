<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\GenericUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Results\OptionResult;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Search\OrielSearch;
use Oriel\Oriel\Search\SearchRegistry;

/*
 * ADR-0155 third amendment: the create, edit and view pages ask create, update and view, on the
 * GET and on the re-evaluation, as v5 asks them in mount and hydrate; a nested page asks every
 * ancestor's viewAny; and nothing core links or redirects to a page the reader may not open.
 */
class PgProject extends Model
{
    protected $table = 'pg_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<PgTask, $this> */
    public function pgTasks(): HasMany
    {
        return $this->hasMany(PgTask::class, 'project_id');
    }
}

class PgTask extends Model
{
    protected $table = 'pg_tasks';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<PgProject, $this> */
    public function pgProject(): BelongsTo
    {
        return $this->belongsTo(PgProject::class, 'project_id');
    }
}

class PgRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['required', 'string']];
    }
}

/** Answers each ability it is asked, logging it, and refuses the ones named. */
class PgPolicy
{
    /** @var list<string> */
    public static array $refused = [];

    /** @var list<string> */
    public static array $asked = [];

    /** When set, the record abilities allow this key only. */
    public static ?int $onlyRecord = null;

    public function viewAny(?object $user): bool
    {
        return $this->answer('viewAny');
    }

    public function create(?object $user): bool
    {
        return $this->answer('create');
    }

    public function view(?object $user, Model $record): bool
    {
        return $this->answer('view', $record);
    }

    /** Refuses a record named Locked, so a save can take away the reader's update. */
    public function update(?object $user, Model $record): bool
    {
        return $this->answer('update', $record) && $record->getAttribute('name') !== 'Locked';
    }

    private function answer(string $ability, ?Model $record = null): bool
    {
        static::$asked[] = $record === null ? $ability : $ability.':'.$record->getKey();

        return ! in_array($ability, static::$refused, true)
            && ($record === null || static::$onlyRecord === null || $record->getKey() === static::$onlyRecord);
    }
}

/** Declares viewAny only, so create, update and view fall to the ADR-0124 defaults. */
class PgViewAnyOnlyPolicy
{
    public function viewAny(?object $user): bool
    {
        return true;
    }
}

class PgProjectResource extends Resource
{
    protected static ?string $model = PgProject::class;

    protected static ?string $storeRequest = PgRequest::class;

    protected static ?string $updateRequest = PgRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

/** Titled and searchable, with a write hook that refuses update when told to. */
class PgTitledProjectResource extends PgProjectResource
{
    protected static ?string $slug = 'pg-titled';

    protected static ?string $recordTitleAttribute = 'name';

    public static bool $refusesUpdate = false;

    public static function authorizeMutation(string $ability, ?Model $record = null): void
    {
        if ($ability === 'update' && static::$refusesUpdate) {
            throw new AuthorizationException;
        }

        parent::authorizeMutation($ability, $record);
    }
}

class PgTaskResource extends PgProjectResource
{
    protected static ?string $model = PgTask::class;

    protected static ?string $parentResource = PgTitledProjectResource::class;
}

/** Declares no view page. */
class PgNoViewResource extends PgProjectResource
{
    protected static ?string $slug = 'pg-noview';

    public static function getPages(): array
    {
        return array_diff_key(parent::getPages(), ['view' => true]);
    }
}

/** A form select with a search and a create option, served by the resource's options routes. */
class PgOptionsResource extends PgProjectResource
{
    protected static ?string $slug = 'pg-options';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Select::make('owner')
                ->getSearchResultsUsing(fn (string $search): array => ['1' => 'Ada'])
                ->createOptionForm([TextInput::make('name')])
                ->createOptionUsing(fn (array $data): int => 1),
        ]);
    }
}

/** The options form nested under a project, whose writes ask the project's update first. */
class PgTaskOptionsResource extends PgTaskResource
{
    protected static ?string $slug = 'pg-task-options';

    public static function form(Form $form): Form
    {
        return PgOptionsResource::form($form);
    }
}

beforeEach(function (): void {
    Schema::create('pg_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('pg_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('name');
    });

    PgProject::query()->create(['name' => 'Apollo']);
    PgProject::query()->create(['name' => 'Gemini']);
    PgTask::query()->create(['project_id' => 1, 'name' => 'Write docs']);
    PgPolicy::$refused = [];
    PgPolicy::$asked = [];
    PgPolicy::$onlyRecord = null;
    PgTitledProjectResource::$refusesUpdate = false;
    PgProjectResource::routes();
    PgTitledProjectResource::routes();
    PgTaskResource::routes();
    PgNoViewResource::routes();
    OrielSearch::routes();
    Route::getRoutes()->refreshNameLookups();
    config()->set('oriel.search.resources', [PgTitledProjectResource::class]);
    SearchRegistry::flush();
});

afterEach(function (): void {
    SearchRegistry::flush();
    Schema::dropIfExists('pg_tasks');
    Schema::dropIfExists('pg_projects');
});

$pgCall = fn (string $method, string $uri, array $data = []) => test()->call($method, $uri, $data, [], [], ['HTTP_X-Inertia' => 'true']);

dataset('page routes', [
    'the create GET' => ['GET', '/pg-projects/create', 'create'],
    'the create HEAD' => ['HEAD', '/pg-projects/create', 'create'],
    'the create re-evaluation' => ['POST', '/pg-projects/create/_oriel/reactive', 'create'],
    'the edit GET' => ['GET', '/pg-projects/1/edit', 'update'],
    'the edit HEAD' => ['HEAD', '/pg-projects/1/edit', 'update'],
    'the edit re-evaluation' => ['POST', '/pg-projects/1/edit/_oriel/reactive', 'update'],
    'the view GET' => ['GET', '/pg-projects/1', 'view'],
    'the view HEAD' => ['HEAD', '/pg-projects/1', 'view'],
    'the view re-evaluation' => ['POST', '/pg-projects/1/_oriel/reactive', 'view'],
]);

it('classifies every page route by the ability it asks after viewAny', function (): void {
    $pages = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (Illuminate\Routing\Route $route): bool => ($route->defaults['resource'] ?? null) === PgProjectResource::class
            && is_subclass_of(Str::before($route->getActionName(), '@'), Page::class)
            && in_array(Str::after($route->getActionName(), '@'), ['__invoke', $route->getActionName()], true))
        ->map(fn (Illuminate\Routing\Route $route): string => implode('|', $route->methods()).' '.$route->uri())
        ->sort()->values()->all();

    // The list page and its re-evaluation ask viewAny only (tests/ListPageViewAnyTest.php); the
    // rest are each placed in the page routes dataset, GET and HEAD apart. A page route added later
    // fails here until it is placed, and so asked.
    expect($pages)->toBe([
        'GET|HEAD pg-projects',
        'GET|HEAD pg-projects/create',
        'GET|HEAD pg-projects/{record}',
        'GET|HEAD pg-projects/{record}/edit',
        'POST pg-projects/_oriel/reactive',
        'POST pg-projects/create/_oriel/reactive',
        'POST pg-projects/{record}/_oriel/reactive',
        'POST pg-projects/{record}/edit/_oriel/reactive',
    ]);
});

it('answers 403 when viewAny allows and the page\'s own ability refuses', function (string $method, string $uri, string $ability) use ($pgCall): void {
    Gate::policy(PgProject::class, PgPolicy::class);
    PgPolicy::$refused = [$ability];

    $pgCall($method, $uri)->assertForbidden();
})->with('page routes');

it('answers 403 when a Gate::before() refuses the page\'s ability and no policy answers', function (string $method, string $uri, string $ability) use ($pgCall): void {
    $this->actingAs(new GenericUser(['id' => 1]));
    Gate::before(fn (mixed $user, string $asked): ?bool => $asked === $ability ? false : null);

    $pgCall($method, $uri)->assertForbidden();
})->with('page routes');

it('opens the page when its ability allows, has no policy, or has a policy without the method', function (?string $policy, string $method, string $uri) use ($pgCall): void {
    if ($policy !== null) {
        Gate::policy(PgProject::class, $policy);
    }

    $pgCall($method, $uri)->assertOk();
})->with(['allowing policy' => [PgPolicy::class], 'no policy' => [null], 'no method' => [PgViewAnyOnlyPolicy::class]])->with('page routes');

it('asks viewAny and the page\'s ability once, the record abilities with the page\'s record', function (string $method, string $uri, string $ability) use ($pgCall): void {
    Gate::policy(PgProject::class, PgPolicy::class);

    $pgCall($method, $uri)->assertOk();

    $asked = $ability === 'create' ? 'create' : $ability.':1';

    expect(array_count_values(PgPolicy::$asked))->toMatchArray(['viewAny' => 1, $asked => 1]);
})->with('page routes');

it('asks the record ability of the record the route names', function (string $suffix) use ($pgCall): void {
    Gate::policy(PgProject::class, PgPolicy::class);
    PgPolicy::$onlyRecord = 1;

    $pgCall('GET', '/pg-projects/1'.$suffix)->assertOk();
    $pgCall('GET', '/pg-projects/2'.$suffix)->assertForbidden();
    $pgCall('POST', '/pg-projects/2'.$suffix.'/_oriel/reactive')->assertForbidden();
})->with(['the edit page' => ['/edit'], 'the view page' => ['']]);

it('keeps the abilities the write routes ask', function () use ($pgCall): void {
    Gate::policy(PgProject::class, PgPolicy::class);
    PgPolicy::$refused = ['view'];

    $pgCall('PUT', '/pg-projects/1', ['name' => 'Renamed'])->assertRedirect();
    $pgCall('POST', '/pg-projects', ['name' => 'New'])->assertRedirect();

    PgPolicy::$refused = ['create', 'update'];

    $pgCall('PUT', '/pg-projects/1', ['name' => 'Again'])->assertForbidden();
    $pgCall('POST', '/pg-projects', ['name' => 'Another'])->assertForbidden();
});

/*
 * A nested page asks each ancestor resource's viewAny, after that ancestor resolves.
 */
it('asks the parent resource\'s viewAny on a nested route, after a missing parent\'s 404', function (string $method, string $suffix, array $data, int $status) use ($pgCall): void {
    Gate::policy(PgProject::class, PgPolicy::class);
    PgPolicy::$refused = ['viewAny'];

    $pgCall($method, '/pg-titled/9/pg-tasks'.$suffix, $data)->assertNotFound();
    $pgCall($method, '/pg-titled/1/pg-tasks'.$suffix, $data)->assertForbidden();

    PgPolicy::$refused = [];

    $pgCall($method, '/pg-titled/1/pg-tasks'.$suffix, $data)->assertStatus($status);
})->with([
    'the list GET' => ['GET', '', [], 200],
    'the list re-evaluation' => ['POST', '/_oriel/reactive', [], 200],
    'the create GET' => ['GET', '/create', [], 200],
    'the edit GET' => ['GET', '/1/edit', [], 200],
    'the view GET' => ['GET', '/1', [], 200],
    'the store' => ['POST', '', ['name' => 'New'], 302],
]);

/*
 * Links and redirects core builds go only to a page the reader may open, by v5's rule: the view
 * page when they may view, else the edit page when they may update, else none.
 */
function pgRowUrls(array $page): array
{
    return array_values(collect(Arr::dot($page))->filter(fn (mixed $value, string $key): bool => str_ends_with($key, '._url'))->all());
}

it('links a list row by the reader\'s abilities on it', function (array $refused, array $urls) use ($pgCall): void {
    Gate::policy(PgProject::class, PgPolicy::class);
    PgPolicy::$refused = $refused;

    expect(pgRowUrls($pgCall('GET', '/pg-projects')->assertOk()->json('props')))->toBe($urls);
})->with([
    'may view' => [[], ['/pg-projects/1', '/pg-projects/2']],
    'may update only' => [['view'], ['/pg-projects/1/edit', '/pg-projects/2/edit']],
    'may neither' => [['view', 'update'], []],
]);

it('links a list row to view on one record and edit on another', function () use ($pgCall): void {
    Gate::policy(PgProject::class, PgPolicy::class);
    PgPolicy::$refused = ['view'];
    PgPolicy::$onlyRecord = 2;

    expect(pgRowUrls($pgCall('GET', '/pg-projects')->assertOk()->json('props')))->toBe(['/pg-projects/2/edit']);
});

it('links a global search result by the reader\'s abilities on it', function (array $refused, ?string $url): void {
    Gate::policy(PgProject::class, PgPolicy::class);
    PgPolicy::$refused = $refused;

    $results = collect($this->getJson(route(OrielSearch::ROUTE_NAME, ['search' => 'Apollo']))->assertOk()->json('groups'))->pluck('results')->flatten(1);

    expect($results->pluck('url')->all())->toBe($url === null ? [] : [$url]);
})->with([
    'may view' => [[], '/pg-titled/1'],
    'may update only' => [['view'], '/pg-titled/1/edit'],
    'may neither' => [['view', 'update'], null],
]);

/*
 * v5's redirects (CreateRecord::getRedirectUrl() and EditRecord::getRedirectUrl()): after create,
 * the view page, else the edit page, else the list; after a save, the edit page while the reader
 * may still update the record, else the view page, else the list.
 */
it('redirects after create to the view page, else the edit page, else the list', function (string $uri, array $refused, string $url) use ($pgCall): void {
    Gate::policy(PgProject::class, PgPolicy::class);
    Gate::policy(PgTask::class, PgPolicy::class);
    PgPolicy::$refused = $refused;

    $pgCall('POST', $uri, ['name' => 'New'])->assertRedirect($url);
})->with([
    'may view' => ['/pg-projects', [], '/pg-projects/3'],
    'may update only' => ['/pg-projects', ['view'], '/pg-projects/3/edit'],
    'may neither' => ['/pg-projects', ['view', 'update'], '/pg-projects'],
    'no view page, may update' => ['/pg-noview', [], '/pg-noview/3/edit'],
    'no view page, may not update' => ['/pg-noview', ['update'], '/pg-noview'],
    'nested, may view' => ['/pg-titled/1/pg-tasks', [], '/pg-titled/1/pg-tasks/2'],
    'nested, may update only' => ['/pg-titled/1/pg-tasks', ['view'], '/pg-titled/1/pg-tasks/2/edit'],
]);

it('stays on the edit page after a save while the reader may still update, else the view page, else the list', function (string $uri, string $name, array $refused, string $url) use ($pgCall): void {
    Gate::policy(PgProject::class, PgPolicy::class);
    Gate::policy(PgTask::class, PgPolicy::class);
    PgPolicy::$refused = $refused;

    $pgCall('PUT', $uri, ['name' => $name])->assertRedirect($url)->assertSessionHas('oriel::notifications');
})->with([
    'may still update' => ['/pg-projects/1', 'Renamed', [], '/pg-projects/1/edit'],
    'may view only after the save' => ['/pg-projects/1', 'Locked', [], '/pg-projects/1'],
    'may neither after the save' => ['/pg-projects/1', 'Locked', ['view'], '/pg-projects'],
    'no view page, may still update' => ['/pg-noview/1', 'Renamed', [], '/pg-noview/1/edit'],
    'no view page, may not update' => ['/pg-noview/1', 'Locked', [], '/pg-noview'],
    'nested, may still update' => ['/pg-titled/1/pg-tasks/1', 'Renamed', [], '/pg-titled/1/pg-tasks/1/edit'],
    'nested, may view only after the save' => ['/pg-titled/1/pg-tasks/1', 'Locked', [], '/pg-titled/1/pg-tasks/1'],
]);

it('links an ancestor\'s record crumb only to a page its own write check opens', function () use ($pgCall): void {
    Gate::policy(PgProject::class, PgPolicy::class);
    PgPolicy::$refused = ['view'];

    $crumb = fn (): array => $pgCall('GET', '/pg-titled/1/pg-tasks')->assertOk()->json('props.orielBreadcrumbs.1');

    expect($crumb())->toBe(['label' => 'Apollo', 'url' => '/pg-titled/1/edit']);
    $pgCall('GET', '/pg-titled/1/edit')->assertOk();

    PgTitledProjectResource::$refusesUpdate = true;

    expect($crumb())->toBe(['label' => 'Apollo']);
    $pgCall('GET', '/pg-titled/1/edit')->assertForbidden();
});

it('opens a nested create or edit page on the child\'s own ability, as v5 does, while the write still asks the parent\'s update', function (string $page, string $method, string $write, array $data) use ($pgCall): void {
    Gate::policy(PgProject::class, PgPolicy::class);
    PgPolicy::$refused = ['update'];

    $pgCall('GET', '/pg-titled/1/pg-tasks'.$page)->assertOk();
    $pgCall($method, '/pg-titled/1/pg-tasks'.$write, $data)->assertForbidden();

    PgPolicy::$refused = [];

    $pgCall($method, '/pg-titled/1/pg-tasks'.$write, $data)->assertRedirect();
})->with([
    'the create page' => ['/create', 'POST', '', ['name' => 'New']],
    'the edit page' => ['/1/edit', 'PUT', '/1', ['name' => 'Renamed']],
]);

/*
 * A form select's options and create-option routes stand in for the page the form is drawn on,
 * as v5's select calls are later requests to that page and ask its ability on hydrate.
 */
it('asks the create or edit page\'s ability on its form\'s options and create-option routes', function (string $suffix, string $ability) use ($pgCall): void {
    PgOptionsResource::routes();
    Route::getRoutes()->refreshNameLookups();
    Gate::policy(PgProject::class, PgPolicy::class);

    $search = fn () => $pgCall('GET', '/pg-options/options/owner'.$suffix.'?search=A');
    $create = fn () => $pgCall('POST', '/pg-options/options/owner'.$suffix, ['name' => 'New', OptionResult::TOKEN_KEY => 'tok-abcdef12']);

    $search()->assertOk()->assertJsonFragment(['label' => 'Ada']);
    $create()->assertRedirect();

    PgPolicy::$refused = [$ability];

    $search()->assertForbidden();
    $create()->assertForbidden();
})->with(['the create form' => ['', 'create'], 'the edit form' => ['/1', 'update']]);

it('asks a nested resource\'s parent update on its create-option route, as its other writes ask it, and not on its search', function (string $suffix) use ($pgCall): void {
    PgTaskOptionsResource::routes();
    Route::getRoutes()->refreshNameLookups();
    Gate::policy(PgProject::class, PgPolicy::class);

    $search = fn () => $pgCall('GET', '/pg-titled/1/pg-task-options/options/owner'.$suffix.'?search=A');
    $create = fn () => $pgCall('POST', '/pg-titled/1/pg-task-options/options/owner'.$suffix, ['name' => 'New', OptionResult::TOKEN_KEY => 'tok-abcdef12']);

    // The positive control: a reader who may update the parent creates the option.
    $create()->assertRedirect();

    PgPolicy::$refused = ['update'];

    $search()->assertOk()->assertJsonFragment(['label' => 'Ada']);
    $create()->assertForbidden();
})->with(['the create form' => [''], 'the edit form' => ['/1']]);
