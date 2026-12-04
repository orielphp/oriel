<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\CreateRecord;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ManageRelatedRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/*
 * Decision D34: every write route a resource page owns asks that page's canAccess() first, and a
 * relation manager's write asks the canAccess() of the pages that host it. Every assertion reads
 * the answer of the request and the row afterwards, never an internal call.
 */
class PwOwner extends Model
{
    use SoftDeletes;

    protected $table = 'pw_owners';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<PwItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PwItem::class, 'owner_id');
    }

    /** @return BelongsToMany<PwTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(PwTag::class, 'pw_owner_tag', 'owner_id', 'tag_id');
    }
}

class PwItem extends Model
{
    use SoftDeletes;

    protected $table = 'pw_items';

    protected $guarded = [];

    public $timestamps = false;
}

class PwTag extends Model
{
    protected $table = 'pw_tags';

    protected $guarded = [];

    public $timestamps = false;
}

class PwRequest extends FormRequest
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

/** What each page class answers from canAccess(), by page kind. */
final class PwAccess
{
    /** @var array<string, bool> */
    public static array $open = ['index' => true, 'create' => true, 'view' => true, 'edit' => true, 'related' => true];

    public static function reset(): void
    {
        self::$open = ['index' => true, 'create' => true, 'view' => true, 'edit' => true, 'related' => true];
    }

    public static function close(string ...$kinds): void
    {
        foreach ($kinds as $kind) {
            self::$open[$kind] = false;
        }
    }
}

class PwListOwners extends ListRecords
{
    public static function canAccess(): bool
    {
        return PwAccess::$open['index'];
    }
}

class PwCreateOwner extends CreateRecord
{
    public static function canAccess(): bool
    {
        return PwAccess::$open['create'];
    }
}

class PwViewOwner extends ViewRecord
{
    public static function canAccess(): bool
    {
        return PwAccess::$open['view'];
    }
}

class PwEditOwner extends EditRecord
{
    public static function canAccess(): bool
    {
        return PwAccess::$open['edit'];
    }
}

class PwManageItems extends ManageRelatedRecords
{
    protected static string $relationManager = PwItemsRelationManager::class;

    protected static string $relationship = 'items';

    public static function canAccess(): bool
    {
        return PwAccess::$open['related'];
    }
}

class PwOwnerResource extends Resource
{
    protected static ?string $model = PwOwner::class;

    protected static ?string $slug = 'pw-owners';

    protected static ?string $storeRequest = PwRequest::class;

    protected static ?string $updateRequest = PwRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(PwOwner::query())->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => PwListOwners::class, 'create' => PwCreateOwner::class, 'view' => PwViewOwner::class, 'edit' => PwEditOwner::class];
    }

    /** @return list<class-string<Scope>> */
    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }
}

/** The same owners, with a related records page naming the items manager in place of a create and a view page. */
class PwHostedOwnerResource extends PwOwnerResource
{
    protected static ?string $slug = 'pw-hosted';

    public static function getPages(): array
    {
        return ['index' => PwListOwners::class, 'edit' => PwEditOwner::class, 'items' => PwManageItems::class];
    }
}

class PwItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $storeRequest = PwRequest::class;

    protected static ?string $updateRequest = PwRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    /** @return list<class-string<Scope>> */
    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }
}

class PwTagsRelationManager extends RelationManager
{
    protected static string $relationship = 'tags';

    protected static ?string $recordTitleAttribute = 'name';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

beforeEach(function (): void {
    Schema::create('pw_owners', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->softDeletes();
    });
    Schema::create('pw_items', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('owner_id')->nullable();
        $table->string('name');
        $table->softDeletes();
    });
    Schema::create('pw_tags', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('pw_owner_tag', function (Blueprint $table): void {
        $table->foreignId('owner_id');
        $table->foreignId('tag_id');
    });

    PwOwner::insert([
        ['id' => 1, 'name' => 'live', 'deleted_at' => null],
        ['id' => 2, 'name' => 'trashed', 'deleted_at' => '2026-09-01 00:00:00'],
        ['id' => 3, 'name' => 'trashed-two', 'deleted_at' => '2026-09-01 00:00:00'],
    ]);
    PwItem::insert([
        ['id' => 1, 'owner_id' => 1, 'name' => 'item', 'deleted_at' => null],
        ['id' => 2, 'owner_id' => 1, 'name' => 'item-trashed', 'deleted_at' => '2026-09-01 00:00:00'],
        ['id' => 3, 'owner_id' => 1, 'name' => 'item-trashed-two', 'deleted_at' => '2026-09-01 00:00:00'],
        ['id' => 4, 'owner_id' => null, 'name' => 'free', 'deleted_at' => null],
    ]);
    PwTag::insert([['id' => 1, 'name' => 'attached'], ['id' => 2, 'name' => 'free']]);
    PwOwner::query()->find(1)?->tags()->attach(1);

    PwAccess::reset();
    PwOwnerResource::routes();
    PwHostedOwnerResource::routes();
    PwItemsRelationManager::routes(PwOwnerResource::class);
    PwItemsRelationManager::routes(PwHostedOwnerResource::class);
    PwTagsRelationManager::routes(PwOwnerResource::class, except: ['store', 'update', 'destroy', 'bulkDestroy']);
});

afterEach(function (): void {
    PwAccess::reset();
    PwOwner::clearBootedModels();
    PwItem::clearBootedModels();
    Schema::dropIfExists('pw_owner_tag');
    Schema::dropIfExists('pw_tags');
    Schema::dropIfExists('pw_items');
    Schema::dropIfExists('pw_owners');
});

/** Every row of the three tables, to prove a refused write changed nothing. */
function pwRows(): array
{
    return [
        'owners' => DB::table('pw_owners')->orderBy('id')->get()->all(),
        'items' => DB::table('pw_items')->orderBy('id')->get()->all(),
        'pivot' => DB::table('pw_owner_tag')->get()->all(),
    ];
}

dataset('page writes', [
    'store' => ['POST', '/pw-owners', ['name' => 'New'], 'create'],
    'update' => ['PUT', '/pw-owners/1', ['name' => 'Changed'], 'edit'],
    'destroy' => ['DELETE', '/pw-owners/1', [], 'edit'],
    'restore' => ['PUT', '/pw-owners/2/restore', [], 'edit'],
    'force delete' => ['DELETE', '/pw-owners/3/force', [], 'edit'],
]);

it('answers 403 and changes no row when the page refuses canAccess()', function (string $method, string $url, array $payload, string $page): void {
    PwAccess::close($page);
    $before = pwRows();

    test()->call($method, $url, $payload)->assertForbidden();

    expect(pwRows())->toEqual($before);
})->with('page writes');

it('answers a refused write 403 to an Inertia visit and to a JSON caller alike, as the page\'s own routes do', function (string $method, string $url, array $payload, string $page): void {
    PwAccess::close($page);

    foreach ([['X-Inertia' => 'true'], ['Accept' => 'application/json']] as $headers) {
        $read = test()->get($page === 'create' ? '/pw-owners/create' : '/pw-owners/1/edit', $headers)->assertForbidden();
        $write = test()->call($method, $url, $payload, server: test()->transformHeadersToServerVars($headers))->assertForbidden();

        expect($write->headers->get('Content-Type'))->toBe($read->headers->get('Content-Type'));
    }
})->with('page writes');

it('refuses before it looks the record up, so a refused reader learns nothing about it', function (string $method, string $url, array $payload, string $page): void {
    PwAccess::close($page);

    $missing = preg_replace('#/(\d)(/|$)#', '/999$2', $url);

    test()->call($method, $missing, $payload)->assertForbidden();
})->with('page writes');

it('still writes when the page allows canAccess(), the positive control', function (string $method, string $url, array $payload): void {
    $before = pwRows();

    test()->call($method, $url, $payload)->assertRedirect();

    expect(pwRows())->not->toEqual($before);
})->with('page writes');

it('asks the edit page for an edit write and the create page for a store, not each other', function (): void {
    PwAccess::close('create');

    test()->put('/pw-owners/1', ['name' => 'Changed'])->assertRedirect();
    test()->post('/pw-owners', ['name' => 'New'])->assertForbidden();

    PwAccess::reset();
    PwAccess::close('edit', 'view', 'index');

    test()->post('/pw-owners', ['name' => 'New'])->assertRedirect();
    expect(PwOwner::query()->where('name', 'New')->exists())->toBeTrue();
});

/*
 * The walk: every route Resource::routes() binds to a page class must answer 403 when that page
 * refuses canAccess(), whatever it does and whoever added it later.
 */
it('refuses every route a resource binds to a page class when that page refuses canAccess()', function (): void {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (LaravelRoute $route): bool => ($route->defaults['resource'] ?? null) === PwOwnerResource::class
            && ! array_key_exists('relationManager', $route->defaults)
            && is_string($class = $route->getControllerClass())
            && is_subclass_of($class, Page::class));

    expect($routes->count())->toBeGreaterThan(20);

    PwAccess::$open = ['index' => false, 'create' => false, 'view' => false, 'edit' => false, 'related' => false];
    $before = pwRows();
    $answered = [];

    foreach ($routes as $route) {
        $url = '/'.preg_replace(['#\{record\??\}#', '#\{[A-Za-z_]+\??\}#'], ['1', 'nope'], $route->uri());

        foreach ($route->methods() as $method) {
            if ($method === 'HEAD') {
                continue;
            }

            $answered["{$method} {$route->uri()}"] = test()->call($method, $url)->getStatusCode();
        }
    }

    expect(array_filter($answered, fn (int $status): bool => $status !== 403))->toBe([])
        ->and(pwRows())->toEqual($before);
});

/*
 * The relation manager's writes: the page the manager is drawn on is not in the route, so a write
 * asks every page of the resource that hosts it and is refused when none allows.
 */
dataset('manager writes', [
    'store' => ['POST', '/pw-owners/1/items', ['name' => 'New']],
    'update' => ['PUT', '/pw-owners/1/items/1', ['name' => 'Changed']],
    'destroy' => ['DELETE', '/pw-owners/1/items/1', []],
    'restore' => ['PUT', '/pw-owners/1/items/2/restore', []],
    'force delete' => ['DELETE', '/pw-owners/1/items/3/force', []],
    'associate' => ['POST', '/pw-owners/1/items/associate', ['recordId' => 4]],
    'dissociate' => ['DELETE', '/pw-owners/1/items/1/dissociate', []],
    'bulk destroy' => ['POST', '/pw-owners/1/items/bulk-destroy', ['mode' => 'explicit', 'records' => ['1']]],
    'bulk dissociate' => ['POST', '/pw-owners/1/items/bulk-dissociate', ['mode' => 'explicit', 'records' => ['1']]],
    'bulk restore' => ['PUT', '/pw-owners/1/items/bulk-restore', ['mode' => 'explicit', 'records' => ['2']]],
    'bulk force delete' => ['DELETE', '/pw-owners/1/items/bulk-force-delete', ['mode' => 'explicit', 'records' => ['3']]],
    'associate picker' => ['GET', '/pw-owners/1/items/associatable', []],
    'import' => ['POST', '/pw-owners/1/items/import/nope', []],
    'import upload' => ['POST', '/pw-owners/1/items/import/nope/upload', []],
    'attach' => ['POST', '/pw-owners/1/tags/attach', ['recordId' => 2]],
    'detach' => ['DELETE', '/pw-owners/1/tags/1/detach', []],
    'bulk detach' => ['POST', '/pw-owners/1/tags/bulk-detach', ['mode' => 'explicit', 'records' => ['1']]],
    'attach picker' => ['GET', '/pw-owners/1/tags/attachable', []],
]);

it('answers 403 and changes no row when the only page that hosts the manager refuses canAccess()', function (string $method, string $url, array $payload): void {
    PwAccess::close('edit');
    $before = pwRows();

    test()->call($method, $url, $payload)->assertForbidden();

    expect(pwRows())->toEqual($before);
})->with('manager writes');

it('refuses a manager write before it looks the owner up', function (string $method, string $url, array $payload): void {
    PwAccess::close('edit');

    test()->call($method, str_replace('/pw-owners/1/', '/pw-owners/999/', $url), $payload)->assertForbidden();
})->with('manager writes');

it('keeps a manager write answering as before while a hosting page allows it, the positive control', function (string $method, string $url, array $payload): void {
    PwAccess::close('view', 'create', 'index');

    expect(test()->call($method, $url, $payload)->getStatusCode())->not->toBe(403);
})->with('manager writes');

it('does not let a view page that allows canAccess() host a write the edit page refuses', function (): void {
    PwAccess::close('edit');

    test()->post('/pw-owners/1/items', ['name' => 'New'])->assertForbidden();
    expect(PwItem::query()->where('name', 'New')->exists())->toBeFalse();
});

it('lets a related records page that names the manager host the write when the edit page refuses', function (): void {
    PwAccess::close('edit');

    test()->post('/pw-hosted/1/items', ['name' => 'New'])->assertRedirect();
    expect(PwItem::query()->where('name', 'New')->exists())->toBeTrue();

    PwAccess::close('related');

    test()->post('/pw-hosted/1/items', ['name' => 'Again'])->assertForbidden();
    expect(PwItem::query()->where('name', 'Again')->exists())->toBeFalse();
});

it('still reads through a manager whose edit page refuses canAccess(), the reads being the owner\'s', function (): void {
    PwAccess::close('edit');

    test()->get('/pw-owners/1/items/1', ['X-Inertia' => 'true'])->assertOk();
});
