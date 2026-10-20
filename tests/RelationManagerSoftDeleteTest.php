<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\RelationManagers\RelationManagerController;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\TrashedFilter;

/*
 * The soft-delete family on a relation manager: restore, forceDelete, bulkRestore, bulkForceDelete.
 * A trashed child resolves ONLY through the owner's relation (recordRouteBindingWithoutScopes), the
 * owner's `update` is asked first, then the child's own ability (restore and forceDelete with the
 * record, restoreAny and forceDeleteAny with the related class).
 */
class RsdProject extends Model
{
    protected $table = 'rsd_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<RsdItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(RsdItem::class, 'project_id');
    }

    /** @return HasMany<RsdItem, $this> */
    public function plainItems(): HasMany
    {
        return $this->hasMany(RsdItem::class, 'project_id');
    }

    /** @return HasMany<RsdItem, $this> */
    public function wideItems(): HasMany
    {
        return $this->hasMany(RsdItem::class, 'project_id');
    }

    /** @return BelongsToMany<RsdTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(RsdTag::class, 'rsd_project_tag', 'project_id', 'tag_id');
    }

    /** @return HasMany<RsdImposter, $this> */
    public function imposters(): HasMany
    {
        return $this->hasMany(RsdImposter::class, 'project_id');
    }

    /** @return HasMany<RsdLive, $this> */
    public function lives(): HasMany
    {
        return $this->hasMany(RsdLive::class, 'project_id');
    }
}

class RsdItem extends Model
{
    use SoftDeletes;

    protected $table = 'rsd_items';

    protected $guarded = [];

    public $timestamps = false;
}

class RsdTag extends Model
{
    use SoftDeletes;

    protected $table = 'rsd_tags';

    protected $guarded = [];

    public $timestamps = false;
}

class RsdLive extends Model
{
    protected $table = 'rsd_lives';

    protected $guarded = [];

    public $timestamps = false;
}

/** Borrows the two method names the SoftDeletes trait owns, without the trait. */
class RsdImposter extends RsdLive
{
    public static int $restored = 0;

    public function restore(): bool
    {
        self::$restored++;

        return true;
    }

    public function trashed(): bool
    {
        return true;
    }
}

class RsdRequest extends FormRequest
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

/** Logs every ability asked and refuses the ones a test lists, so ability and subject are both observable. */
class RsdPolicy
{
    /** @var list<string> */
    public static array $denied = [];

    /** @var list<array{string, string}> */
    public static array $asked = [];

    private function ask(string $ability, Model|string $subject): bool
    {
        self::$asked[] = [$ability, $subject instanceof Model ? $subject::class.'#'.$subject->getKey() : $subject];

        return ! in_array($ability, self::$denied, true);
    }

    public function update(?object $user, Model $record): bool
    {
        return $this->ask('update', $record);
    }

    public function restore(?object $user, Model $record): bool
    {
        return $this->ask('restore', $record);
    }

    public function forceDelete(?object $user, Model $record): bool
    {
        return $this->ask('forceDelete', $record);
    }

    public function restoreAny(?object $user): bool
    {
        return $this->ask('restoreAny', 'class');
    }

    public function forceDeleteAny(?object $user): bool
    {
        return $this->ask('forceDeleteAny', 'class');
    }
}

class RsdProjectPolicy extends RsdPolicy {}

class RsdItemPolicy extends RsdPolicy {}

class RsdProjectResource extends Resource
{
    protected static ?string $model = RsdProject::class;

    protected static ?string $slug = 'rsd-projects';

    protected static ?string $storeRequest = RsdRequest::class;

    protected static ?string $updateRequest = RsdRequest::class;

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table->query(RsdProject::query())->columns([TextColumn::make('name')]);
    }
}

class RsdItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $storeRequest = RsdRequest::class;

    protected static ?string $updateRequest = RsdRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')])->filters([TrashedFilter::make()]);
    }

    /** @return list<class-string<Scope>> */
    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }
}

/** No opt-in: a trashed child is not reachable, as a resource's is not. */
class RsdPlainItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'plainItems';

    protected static ?string $storeRequest = RsdRequest::class;

    protected static ?string $updateRequest = RsdRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')])->filters([TrashedFilter::make()]);
    }
}

/** A table that replaced its own scoped query with the model's, so the keys it selects reach other owners' rows. */
class RsdWideItemsRelationManager extends RsdItemsRelationManager
{
    protected static string $relationship = 'wideItems';

    public function table(Table $table): Table
    {
        return parent::table($table)->query(RsdItem::query());
    }
}

class RsdTagsRelationManager extends RelationManager
{
    protected static string $relationship = 'tags';

    protected static ?string $storeRequest = RsdRequest::class;

    protected static ?string $updateRequest = RsdRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')])->filters([TrashedFilter::make()]);
    }

    /** @return list<class-string<Scope>> */
    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }
}

class RsdLivesRelationManager extends RelationManager
{
    protected static string $relationship = 'lives';

    protected static ?string $storeRequest = RsdRequest::class;

    protected static ?string $updateRequest = RsdRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

class RsdImpostersRelationManager extends RsdLivesRelationManager
{
    protected static string $relationship = 'imposters';
}

beforeEach(function (): void {
    Schema::create('rsd_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('rsd_items', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id')->nullable();
        $table->string('name');
        $table->softDeletes();
    });
    Schema::create('rsd_tags', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->softDeletes();
    });
    Schema::create('rsd_project_tag', function (Blueprint $table): void {
        $table->foreignId('project_id');
        $table->foreignId('tag_id');
    });
    Schema::create('rsd_lives', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id')->nullable();
        $table->string('name');
    });

    RsdProject::insert([['id' => 1, 'name' => 'Apollo'], ['id' => 2, 'name' => 'Zephyr']]);
    $gone = '2026-09-01 00:00:00';
    RsdItem::insert([
        ['id' => 10, 'project_id' => 1, 'name' => 'a-live', 'deleted_at' => null],
        ['id' => 11, 'project_id' => 1, 'name' => 'a-trashed', 'deleted_at' => $gone],
        ['id' => 12, 'project_id' => 1, 'name' => 'a-trashed-two', 'deleted_at' => $gone],
        ['id' => 20, 'project_id' => 2, 'name' => 'b-live', 'deleted_at' => null],
        ['id' => 21, 'project_id' => 2, 'name' => 'b-trashed', 'deleted_at' => $gone],
    ]);
    RsdTag::insert([
        ['id' => 1, 'name' => 'a-tag', 'deleted_at' => $gone],
        ['id' => 2, 'name' => 'b-tag', 'deleted_at' => $gone],
    ]);
    DB::table('rsd_project_tag')->insert([['project_id' => 1, 'tag_id' => 1], ['project_id' => 2, 'tag_id' => 2]]);
    RsdLive::insert([['id' => 1, 'project_id' => 1, 'name' => 'plain']]);

    Route::get('/rsd-projects/{record}/edit', fn (): string => '')->name('rsd-projects.edit');
    RsdProjectResource::routes();
    RsdItemsRelationManager::routes(RsdProjectResource::class);
    RsdPlainItemsRelationManager::routes(RsdProjectResource::class);
    RsdWideItemsRelationManager::routes(RsdProjectResource::class);
    RsdTagsRelationManager::routes(RsdProjectResource::class);
    RsdLivesRelationManager::routes(RsdProjectResource::class);

    RsdPolicy::$denied = [];
    RsdPolicy::$asked = [];
    $this->actingAs(new GenericUser(['id' => 1]));
});

afterEach(function (): void {
    RsdPolicy::$denied = [];
    RsdTag::clearBootedModels();
    RsdItem::clearBootedModels();
});

function rsdTrashed(string $model, int $id): bool
{
    return $model::withTrashed()->find($id)?->trashed() === true;
}

function rsdExists(string $model, int $id): bool
{
    return $model::withTrashed()->whereKey($id)->exists();
}

function rsdPolicies(): void
{
    Gate::policy(RsdProject::class, RsdProjectPolicy::class);
    Gate::policy(RsdItem::class, RsdItemPolicy::class);
    Gate::policy(RsdTag::class, RsdItemPolicy::class);
}

const RSD_TRASHED_STATE = '?items[filter][trashed][value]=0';

/**
 * One row per single-record route: the verb, its path suffix, the ability it asks, and whether its
 * write has landed for an item.
 *
 * @return array<string, array{string, string, string, Closure}>
 */
function rsdSingles(): array
{
    return [
        'restore' => ['put', 'restore', 'restore', fn (int $id): bool => ! rsdTrashed(RsdItem::class, $id) && rsdExists(RsdItem::class, $id)],
        'forceDelete' => ['delete', 'force', 'forceDelete', fn (int $id): bool => ! rsdExists(RsdItem::class, $id)],
    ];
}

/**
 * One row per bulk route.
 *
 * @return array<string, array{string, string, string, Closure}>
 */
function rsdBulks(): array
{
    return [
        'bulkRestore' => ['put', 'bulk-restore', 'restoreAny', fn (int $id): bool => ! rsdTrashed(RsdItem::class, $id) && rsdExists(RsdItem::class, $id)],
        'bulkForceDelete' => ['delete', 'bulk-force-delete', 'forceDeleteAny', fn (int $id): bool => ! rsdExists(RsdItem::class, $id)],
    ];
}

// Registration.

it('registers the four soft-delete routes with their verbs and names, ahead of the child wildcard', function (): void {
    Route::getRoutes()->refreshNameLookups();
    $route = fn (string $name): ?Illuminate\Routing\Route => Route::getRoutes()->getByName("rsd-projects.items.{$name}");

    expect($route('restore')?->uri())->toBe('rsd-projects/{record}/items/{child}/restore')
        ->and($route('restore')?->methods())->toContain('PUT')
        ->and($route('forceDelete')?->uri())->toBe('rsd-projects/{record}/items/{child}/force')
        ->and($route('forceDelete')?->methods())->toContain('DELETE')
        ->and($route('bulkRestore')?->uri())->toBe('rsd-projects/{record}/items/bulk-restore')
        ->and($route('bulkRestore')?->methods())->toContain('PUT')
        ->and($route('bulkForceDelete')?->uri())->toBe('rsd-projects/{record}/items/bulk-force-delete')
        ->and($route('bulkForceDelete')?->methods())->toContain('DELETE');
});

it('leaves a soft-delete route unbound when except names it, and refuses a name it does not know', function (): void {
    RsdTagsRelationManager::routes(RsdProjectResource::class, 'rsd-elsewhere', except: ['restore', 'bulkForceDelete']);
    Route::getRoutes()->refreshNameLookups();

    expect(RelationManager::OPTIONAL_ROUTES)->toContain('restore', 'forceDelete', 'bulkRestore', 'bulkForceDelete')
        ->and(Route::getRoutes()->getByName('rsd-projects.tags.forceDelete'))->not->toBeNull()
        ->and(fn () => RsdItemsRelationManager::routes(RsdProjectResource::class, 'x', except: ['restorez']))->toThrow(InvalidArgumentException::class);

    $routes = array_filter(Route::getRoutes()->getRoutes(), fn ($route): bool => str_starts_with($route->uri(), 'rsd-elsewhere/'));
    $uris = array_map(fn ($route): string => $route->uri(), $routes);

    expect($uris)->toContain('rsd-elsewhere/{record}/tags/{child}/force', 'rsd-elsewhere/{record}/tags/bulk-restore')
        ->and($uris)->not->toContain('rsd-elsewhere/{record}/tags/{child}/restore', 'rsd-elsewhere/{record}/tags/bulk-force-delete');
});

it('builds the four urls with the parent bound and the child left as the key placeholder', function (): void {
    $project = RsdProject::find(1);
    $url = fn (string $action): string => RsdItemsRelationManager::getUrl(RsdProjectResource::class, $action, $project);

    expect($url('restore'))->toBe('/rsd-projects/1/items/{key}/restore')
        ->and($url('forceDelete'))->toBe('/rsd-projects/1/items/{key}/force')
        ->and($url('bulkRestore'))->toBe('/rsd-projects/1/items/bulk-restore')
        ->and($url('bulkForceDelete'))->toBe('/rsd-projects/1/items/bulk-force-delete');
});

it('builds the four factory actions over the presets, pointed at this parent', function (): void {
    $project = RsdProject::find(1);
    $resource = RsdProjectResource::class;

    $restore = RsdItemsRelationManager::restoreAction($resource, $project)->toNode();
    $force = RsdItemsRelationManager::forceDeleteAction($resource, $project)->toNode();
    $bulkRestore = RsdItemsRelationManager::restoreBulkAction($resource, $project)->toNode();
    $bulkForce = RsdItemsRelationManager::forceDeleteBulkAction($resource, $project)->toNode();

    expect($restore['props']['action'])->toBe('/rsd-projects/1/items/{key}/restore')
        ->and($restore['props']['method'])->toBe('put')
        ->and($force['props']['action'])->toBe('/rsd-projects/1/items/{key}/force')
        ->and($force['props']['method'])->toBe('delete')
        ->and($bulkRestore['props']['action'])->toBe('/rsd-projects/1/items/bulk-restore')
        ->and($bulkForce['props']['action'])->toBe('/rsd-projects/1/items/bulk-force-delete')
        ->and($bulkForce['props']['method'])->toBe('delete');
});

// The single routes. Each negative has its positive control beside it.

it('acts on the owner\'s own trashed child, and only that one', function (string $route): void {
    [$verb, $suffix, , $landed] = rsdSingles()[$route];

    $this->{$verb}("/rsd-projects/1/items/11/{$suffix}")->assertRedirect();

    expect($landed(11))->toBeTrue()
        ->and(rsdTrashed(RsdItem::class, 12))->toBeTrue()
        ->and(rsdTrashed(RsdItem::class, 21))->toBeTrue();
})->with(['restore', 'forceDelete']);

it('answers 404 for another owner\'s trashed child and for a key that does not exist, and writes nothing', function (string $route): void {
    [$verb, $suffix, , $landed] = rsdSingles()[$route];

    $foreign = $this->{$verb}("/rsd-projects/1/items/21/{$suffix}");
    $missing = $this->{$verb}("/rsd-projects/1/items/9999/{$suffix}");

    expect($foreign->status())->toBe(404)
        ->and($missing->status())->toBe(404)
        ->and($foreign->getContent())->toBe($missing->getContent())
        ->and(rsdTrashed(RsdItem::class, 21))->toBeTrue();

    // The positive control: the same request for a row the owner does hold lands.
    $this->{$verb}("/rsd-projects/1/items/11/{$suffix}")->assertRedirect();
    expect($landed(11))->toBeTrue();
})->with(['restore', 'forceDelete']);

it('answers 404 under an owner that does not exist', function (string $route): void {
    [$verb, $suffix, , $landed] = rsdSingles()[$route];

    $this->{$verb}("/rsd-projects/9999/items/11/{$suffix}")->assertNotFound();
    expect(rsdTrashed(RsdItem::class, 11))->toBeTrue();

    $this->{$verb}("/rsd-projects/1/items/11/{$suffix}")->assertRedirect();
    expect($landed(11))->toBeTrue();
})->with(['restore', 'forceDelete']);

it('keeps a trashed child unreachable on a manager that did not opt into resolving them', function (string $route): void {
    [$verb, $suffix] = rsdSingles()[$route];

    $this->{$verb}("/rsd-projects/1/plain-items/11/{$suffix}")->assertNotFound();
    expect(rsdTrashed(RsdItem::class, 11))->toBeTrue();

    // The positive control: the opted-in manager reaches the same row.
    $this->{$verb}("/rsd-projects/1/items/11/{$suffix}")->assertRedirect();
})->with(['restore', 'forceDelete']);

it('asks the child\'s own ability with the record, and 403s with nothing written when it is refused', function (string $route): void {
    [$verb, $suffix, $ability, $landed] = rsdSingles()[$route];
    rsdPolicies();
    RsdPolicy::$denied = [$ability];

    $this->{$verb}("/rsd-projects/1/items/11/{$suffix}")->assertForbidden();

    expect(rsdTrashed(RsdItem::class, 11))->toBeTrue()
        ->and(RsdPolicy::$asked)->toContain([$ability, RsdItem::class.'#11']);

    // The positive control: the same policy allowing the ability lets the write land.
    RsdPolicy::$denied = [];
    $this->{$verb}("/rsd-projects/1/items/11/{$suffix}")->assertRedirect();
    expect($landed(11))->toBeTrue();
})->with(['restore', 'forceDelete']);

it('does not let one soft-delete ability stand in for the other', function (string $route, string $otherAbility): void {
    [$verb, $suffix, , $landed] = rsdSingles()[$route];
    rsdPolicies();
    RsdPolicy::$denied = [$otherAbility, 'delete'];

    $this->{$verb}("/rsd-projects/1/items/11/{$suffix}")->assertRedirect();

    expect($landed(11))->toBeTrue();
})->with([['restore', 'forceDelete'], ['forceDelete', 'restore']]);

it('asks the owner\'s update first, so a refused owner is a 403 whatever the child\'s policy says', function (string $route): void {
    [$verb, $suffix, , $landed] = rsdSingles()[$route];
    rsdPolicies();
    RsdPolicy::$denied = ['update'];

    $this->{$verb}("/rsd-projects/1/items/11/{$suffix}")->assertForbidden();

    expect(rsdTrashed(RsdItem::class, 11))->toBeTrue()
        ->and(RsdPolicy::$asked[0])->toBe(['update', RsdProject::class.'#1'])
        ->and(array_column(RsdPolicy::$asked, 0))->not->toContain('restore', 'forceDelete');

    RsdPolicy::$denied = [];
    $this->{$verb}("/rsd-projects/1/items/11/{$suffix}")->assertRedirect();
    expect($landed(11))->toBeTrue();
})->with(['restore', 'forceDelete']);

it('asks nothing of a policy that does not exist, as the other manager writes do', function (string $route): void {
    [$verb, $suffix, , $landed] = rsdSingles()[$route];

    $this->{$verb}("/rsd-projects/1/items/11/{$suffix}")->assertRedirect();

    expect($landed(11))->toBeTrue();
})->with(['restore', 'forceDelete']);

it('restores and force deletes through a BelongsToMany relation, and not another owner\'s tag', function (): void {
    $this->put('/rsd-projects/1/tags/2/restore')->assertNotFound();
    expect(rsdTrashed(RsdTag::class, 2))->toBeTrue();

    $this->put('/rsd-projects/1/tags/1/restore')->assertRedirect();
    expect(rsdTrashed(RsdTag::class, 1))->toBeFalse();

    $this->delete('/rsd-projects/2/tags/1/force')->assertNotFound();
    expect(RsdTag::withTrashed()->find(1))->not->toBeNull();

    $this->delete('/rsd-projects/2/tags/2/force')->assertRedirect();
    expect(RsdTag::withTrashed()->find(2))->toBeNull();
});

it('refuses loudly, rather than flashing success, on a model that only borrows the method names', function (string $route): void {
    [$verb, $suffix] = rsdSingles()[$route];
    rsdForceRoute($verb, "/rsd-forced/{record}/imposters/{child}/{$suffix}", $verb === 'put' ? 'restore' : 'forceDelete');
    $this->withoutExceptionHandling();
    RsdImposter::$restored = 0;

    expect(fn () => $this->{$verb}("/rsd-forced/1/imposters/1/{$suffix}"))->toThrow(RuntimeException::class, 'does not use the SoftDeletes trait');
    expect(RsdImposter::$restored)->toBe(0)
        ->and(RsdLive::find(1))->not->toBeNull();
})->with(['restore', 'forceDelete']);

it('sends the same notification the resource sends', function (): void {
    $this->put('/rsd-projects/1/items/11/restore');
    $this->delete('/rsd-projects/1/items/12/force');

    expect(array_column(Notification::flashed(), 'title'))->toBe(['Restored', 'Deleted permanently']);
});

// The bulk routes.

it('acts on the owner\'s own trashed children in the selection, and never on a claimed foreign key', function (string $route): void {
    [$verb, $suffix, , $landed] = rsdBulks()[$route];

    $this->{$verb}("/rsd-projects/1/items/{$suffix}".RSD_TRASHED_STATE, ['mode' => 'explicit', 'records' => ['11', '21']])->assertRedirect();

    expect($landed(11))->toBeTrue()
        ->and(rsdTrashed(RsdItem::class, 12))->toBeTrue()
        ->and(rsdTrashed(RsdItem::class, 21))->toBeTrue();
})->with(['bulkRestore', 'bulkForceDelete']);

it('writes only through the owner\'s relation even when the table it resolved keys with reaches further', function (string $route): void {
    [$verb, $suffix, , $landed] = rsdBulks()[$route];
    $url = "/rsd-projects/1/wide-items/{$suffix}?wide-items[filter][trashed][value]=0";

    $this->{$verb}($url, ['mode' => 'explicit', 'records' => ['11', '21']])->assertRedirect();

    expect($landed(11))->toBeTrue()
        ->and(rsdTrashed(RsdItem::class, 21))->toBeTrue();
})->with(['bulkRestore', 'bulkForceDelete']);

it('resolves a select all claim over the owner\'s own trashed rows only', function (string $route): void {
    [$verb, $suffix, , $landed] = rsdBulks()[$route];

    $this->{$verb}("/rsd-projects/1/items/{$suffix}".RSD_TRASHED_STATE, ['mode' => 'all'])->assertRedirect();

    expect($landed(11))->toBeTrue()
        ->and($landed(12))->toBeTrue()
        ->and(rsdTrashed(RsdItem::class, 21))->toBeTrue()
        ->and(rsdExists(RsdItem::class, 10))->toBeTrue()
        ->and(rsdExists(RsdItem::class, 20))->toBeTrue();
})->with(['bulkRestore', 'bulkForceDelete']);

it('acts on nothing when the trashed state does not ride the request, because the table cannot reach a trashed row', function (string $route): void {
    [$verb, $suffix, , $landed] = rsdBulks()[$route];

    $this->{$verb}("/rsd-projects/1/items/{$suffix}", ['mode' => 'explicit', 'records' => ['11']])->assertRedirect();
    expect(rsdTrashed(RsdItem::class, 11))->toBeTrue();

    $this->{$verb}("/rsd-projects/1/items/{$suffix}".RSD_TRASHED_STATE, ['mode' => 'explicit', 'records' => ['11']])->assertRedirect();
    expect($landed(11))->toBeTrue();
})->with(['bulkRestore', 'bulkForceDelete']);

it('answers 422 to a malformed or forged selection and 413 to an oversized one, beside a valid one', function (string $route): void {
    [$verb, $suffix, , $landed] = rsdBulks()[$route];
    $url = "/rsd-projects/1/items/{$suffix}".RSD_TRASHED_STATE;

    $this->{$verb.'Json'}($url, ['mode' => 'explicit', 'records' => [['11']]])->assertUnprocessable();
    $this->{$verb.'Json'}($url, ['mode' => 'explicit'])->assertUnprocessable();
    $this->{$verb.'Json'}($url, ['mode' => 'sideways', 'records' => ['11']])->assertUnprocessable();
    $this->{$verb.'Json'}($url, ['mode' => 'all', 'records' => ['11']])->assertUnprocessable();
    $this->{$verb.'Json'}($url, ['mode' => 'explicit', 'records' => array_fill(0, Table::MAX_CLAIMED_KEYS + 1, [])])->assertStatus(413);
    expect(rsdTrashed(RsdItem::class, 11))->toBeTrue();

    $this->{$verb.'Json'}($url, ['mode' => 'explicit', 'records' => ['11']])->assertRedirect();
    expect($landed(11))->toBeTrue();
})->with(['bulkRestore', 'bulkForceDelete']);

it('asks the Any ability once with the related class, and 403s with nothing written when it is refused', function (string $route): void {
    [$verb, $suffix, $ability, $landed] = rsdBulks()[$route];
    rsdPolicies();
    RsdPolicy::$denied = [$ability];
    $url = "/rsd-projects/1/items/{$suffix}".RSD_TRASHED_STATE;

    $this->{$verb}($url, ['mode' => 'explicit', 'records' => ['11']])->assertForbidden();

    expect(rsdTrashed(RsdItem::class, 11))->toBeTrue()
        ->and(RsdPolicy::$asked)->toContain([$ability, 'class']);

    RsdPolicy::$denied = [];
    $this->{$verb}($url, ['mode' => 'explicit', 'records' => ['11']])->assertRedirect();
    expect($landed(11))->toBeTrue();
})->with(['bulkRestore', 'bulkForceDelete']);

it('does not let the per row ability or the other Any ability stand in for the one the route asks', function (string $route, string $otherAbility): void {
    [$verb, $suffix, , $landed] = rsdBulks()[$route];
    rsdPolicies();
    RsdPolicy::$denied = [$otherAbility, 'restore', 'forceDelete', 'deleteAny'];

    $this->{$verb}("/rsd-projects/1/items/{$suffix}".RSD_TRASHED_STATE, ['mode' => 'explicit', 'records' => ['11']])->assertRedirect();

    expect($landed(11))->toBeTrue();
})->with([['bulkRestore', 'forceDeleteAny'], ['bulkForceDelete', 'restoreAny']]);

it('asks the owner\'s update before a bulk soft-delete write', function (string $route): void {
    [$verb, $suffix, , $landed] = rsdBulks()[$route];
    rsdPolicies();
    RsdPolicy::$denied = ['update'];
    $url = "/rsd-projects/1/items/{$suffix}".RSD_TRASHED_STATE;

    $this->{$verb}($url, ['mode' => 'explicit', 'records' => ['11']])->assertForbidden();
    expect(rsdTrashed(RsdItem::class, 11))->toBeTrue()
        ->and(array_column(RsdPolicy::$asked, 0))->not->toContain('restoreAny', 'forceDeleteAny');

    RsdPolicy::$denied = [];
    $this->{$verb}($url, ['mode' => 'explicit', 'records' => ['11']])->assertRedirect();
    expect($landed(11))->toBeTrue();
})->with(['bulkRestore', 'bulkForceDelete']);

it('reports a selection it could only partly process', function (): void {
    $url = '/rsd-projects/1/items/bulk-restore?items[filter][trashed][value]=1';

    $this->put($url, ['mode' => 'explicit', 'records' => ['10', '11']])->assertRedirect();

    $flashed = Notification::flashed();

    expect(rsdTrashed(RsdItem::class, 11))->toBeFalse()
        ->and($flashed[0]['status'])->toBe('warning')
        ->and($flashed[0]['title'])->toBe('Processed 1 of 2 records');
});

it('resolves a trashed BelongsToMany row by its pivot, so another owner\'s tag is never in the claim', function (): void {
    $this->put('/rsd-projects/1/tags/bulk-restore?tags[filter][trashed][value]=0', ['mode' => 'explicit', 'records' => ['1', '2']])->assertRedirect();

    expect(rsdTrashed(RsdTag::class, 1))->toBeFalse()
        ->and(rsdTrashed(RsdTag::class, 2))->toBeTrue();
});

it('refuses a bulk soft-delete write on a model that does not soft delete', function (string $route): void {
    [$verb, $suffix] = rsdBulks()[$route];
    rsdForceRoute($verb, "/rsd-forced/{record}/lives/{$suffix}", $route);
    $this->withoutExceptionHandling();

    expect(fn () => $this->{$verb}("/rsd-forced/1/lives/{$suffix}", ['mode' => 'explicit', 'records' => ['1']]))
        ->toThrow(RuntimeException::class, 'does not use the SoftDeletes trait');
})->with(['bulkRestore', 'bulkForceDelete']);

// A live row is not a candidate: the trashed row is the only thing these routes may remove or restore.

it('answers a live child exactly as it answers a missing key, writes nothing, and fires no event', function (string $route): void {
    [$verb, $suffix, , $landed] = rsdSingles()[$route];
    $fired = 0;
    RsdItem::restored(function () use (&$fired): void {
        $fired++;
    });

    $live = $this->{$verb}("/rsd-projects/1/items/10/{$suffix}");
    $missing = $this->{$verb}("/rsd-projects/1/items/9999/{$suffix}");

    expect($live->status())->toBe(404)
        ->and($live->getContent())->toBe($missing->getContent())
        ->and(rsdExists(RsdItem::class, 10))->toBeTrue()
        ->and(rsdTrashed(RsdItem::class, 10))->toBeFalse()
        ->and($fired)->toBe(0)
        ->and(Notification::flashed())->toBe([]);

    $this->{$verb}("/rsd-projects/1/items/11/{$suffix}")->assertRedirect();
    expect($landed(11))->toBeTrue();
})->with(['restore', 'forceDelete']);

it('does not let a live child through a policy that asks nothing of the live row', function (): void {
    rsdPolicies();
    RsdPolicy::$denied = ['forceDelete'];

    $this->delete('/rsd-projects/1/items/10/force')->assertNotFound();

    expect(rsdExists(RsdItem::class, 10))->toBeTrue();
});

it('force deletes only the trashed rows of a selection, counting a live one as a failure', function (array $envelope, string $query): void {
    $this->delete('/rsd-projects/1/items/bulk-force-delete'.$query, $envelope)->assertRedirect();

    $flashed = Notification::flashed();

    expect(rsdExists(RsdItem::class, 10))->toBeTrue()
        ->and(rsdExists(RsdItem::class, 11))->toBeFalse()
        ->and(rsdExists(RsdItem::class, 21))->toBeTrue()
        ->and($flashed[0]['status'])->toBe('warning');
})->with([
    'an explicit claim' => [['mode' => 'explicit', 'records' => ['10', '11']], '?items[filter][trashed][value]=1'],
    'select all over live and trashed' => [['mode' => 'all'], '?items[filter][trashed][value]=1'],
]);

// Routes bind only where the related model soft deletes.

it('binds the four soft-delete routes only for a manager whose related model soft deletes', function (): void {
    Route::getRoutes()->refreshNameLookups();
    $has = fn (string $manager, string $action): bool => Route::getRoutes()->getByName("rsd-projects.{$manager}.{$action}") !== null;

    foreach (['restore', 'forceDelete', 'bulkRestore', 'bulkForceDelete'] as $action) {
        expect($has('items', $action))->toBeTrue()
            ->and($has('tags', $action))->toBeTrue()
            ->and($has('lives', $action))->toBeFalse();
    }

    expect($has('lives', 'destroy'))->toBeTrue();
});

it('answers 404 to a permanent delete on a manager that never drew those actions, whatever its policy omits', function (string $verb, string $uri): void {
    Gate::policy(RsdLive::class, RsdLivePolicy::class);

    $this->{$verb}($uri, ['mode' => 'explicit', 'records' => ['1']])->assertNotFound();

    expect(RsdLive::find(1))->not->toBeNull();
})->with([
    'force' => ['delete', '/rsd-projects/1/lives/1/force'],
    'bulk force' => ['delete', '/rsd-projects/1/lives/bulk-force-delete'],
    'restore' => ['put', '/rsd-projects/1/lives/1/restore'],
    'bulk restore' => ['put', '/rsd-projects/1/lives/bulk-restore'],
]);

it('refuses to build a soft-delete url for a manager that does not soft delete, naming the manager', function (string $action): void {
    expect(fn () => RsdLivesRelationManager::getUrl(RsdProjectResource::class, $action, RsdProject::find(1)))
        ->toThrow(LogicException::class, RsdLivesRelationManager::class);
})->with(['restore', 'forceDelete', 'bulkRestore', 'bulkForceDelete']);

it('still honours except on a soft deleting manager, beside the conditional binding', function (): void {
    RsdItemsRelationManager::routes(RsdProjectResource::class, 'rsd-elsewhere', except: ['forceDelete']);

    $uris = array_map(fn ($route): string => $route->uri(), array_filter(Route::getRoutes()->getRoutes(), fn ($route): bool => str_starts_with($route->uri(), 'rsd-elsewhere/')));

    expect($uris)->toContain('rsd-elsewhere/{record}/items/{child}/restore')
        ->and($uris)->not->toContain('rsd-elsewhere/{record}/items/{child}/force');
});

/** A policy that denies delete and deleteAny and declares no forceDelete or forceDeleteAny, as v5 reads it. */
class RsdLivePolicy
{
    public function delete(?object $user, Model $record): bool
    {
        return false;
    }

    public function deleteAny(?object $user): bool
    {
        return false;
    }
}

/** Binds a handler to a path the conditional registration would not, to prove the handler's own guard. */
function rsdForceRoute(string $verb, string $uri, string $handler): void
{
    $manager = str_contains($uri, 'imposters') ? RsdImpostersRelationManager::class : RsdLivesRelationManager::class;

    Route::{$verb}($uri, [RelationManagerController::class, $handler])
        ->defaults('relationManager', $manager)
        ->defaults('resource', RsdProjectResource::class);
}
