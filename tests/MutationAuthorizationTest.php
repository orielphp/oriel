<?php

declare(strict_types=1);

use Illuminate\Auth\Access\Response;
use Illuminate\Auth\GenericUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/*
 * The mutation handlers ask the model's policy before they write, as v5's resource actions do (audit
 * M6, ADR-0124). A policy that answers the ability decides; no policy, or a policy without the
 * method, allows, as v5 does by default. Authorization runs after the record is resolved, so a row
 * outside the scope is a 404 whatever the policy says.
 */
class PaProject extends Model
{
    use SoftDeletes;

    protected $table = 'pa_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<PaMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(PaMember::class, 'project_id');
    }

    /** @return BelongsToMany<PaTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(PaTag::class, 'pa_project_tag', 'project_id', 'tag_id');
    }
}

class PaMember extends Model
{
    protected $table = 'pa_members';

    protected $guarded = [];

    public $timestamps = false;
}

class PaTag extends Model
{
    protected $table = 'pa_tags';

    protected $guarded = [];

    public $timestamps = false;
}

class PaRequest extends FormRequest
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

/**
 * Answers every ability the mutation handlers can ask, from two static lists each model's subclass
 * keeps for itself, so a test can refuse the child's ability and allow the parent's.
 */
class PaPolicy
{
    /** @var list<string> */
    public static array $denied = [];

    /** @var array<string, string> ability => name of the one record it refuses */
    public static array $deniedRecords = [];

    private function decide(string $ability, Model|string $record): bool
    {
        if (in_array($ability, static::$denied, true)) {
            return false;
        }

        return ! ($record instanceof Model && ($record->getAttribute('name') === (static::$deniedRecords[$ability] ?? null)));
    }

    public function create(?object $user): bool
    {
        return $this->decide('create', '');
    }

    public function update(?object $user, Model $record): bool
    {
        return $this->decide('update', $record);
    }

    public function delete(?object $user, Model $record): bool
    {
        return $this->decide('delete', $record);
    }

    public function deleteAny(?object $user): bool
    {
        return $this->decide('deleteAny', '');
    }

    public function restore(?object $user, Model $record): bool
    {
        return $this->decide('restore', $record);
    }

    public function forceDelete(?object $user, Model $record): bool
    {
        return $this->decide('forceDelete', $record);
    }

    public function attach(?object $user): bool
    {
        return $this->decide('attach', '');
    }

    public function detach(?object $user, Model $record): bool
    {
        return $this->decide('detach', $record);
    }

    public function detachAny(?object $user): bool
    {
        return $this->decide('detachAny', '');
    }

    public function associate(?object $user): bool
    {
        return $this->decide('associate', '');
    }

    public function dissociate(?object $user, Model $record): bool
    {
        return $this->decide('dissociate', $record);
    }

    public function dissociateAny(?object $user): bool
    {
        return $this->decide('dissociateAny', '');
    }
}

class PaProjectPolicy extends PaPolicy
{
    public static array $denied = [];

    public static array $deniedRecords = [];
}

class PaMemberPolicy extends PaPolicy
{
    public static array $denied = [];

    public static array $deniedRecords = [];
}

class PaTagPolicy extends PaPolicy
{
    public static array $denied = [];

    public static array $deniedRecords = [];
}

/** A policy that exists but answers none of the mutation abilities. */
class PaPrefillOnlyPolicy
{
    public function prefill(?object $user, Model $record): bool
    {
        return false;
    }
}

/** A policy whose methods need a signed in user, so a guest fails closed. */
class PaUserOnlyPolicy
{
    public function delete(object $user, Model $record): bool
    {
        return true;
    }
}

class PaProjectResource extends Resource
{
    protected static ?string $model = PaProject::class;

    protected static ?string $slug = 'pa-projects';

    protected static ?string $storeRequest = PaRequest::class;

    protected static ?string $updateRequest = PaRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(PaProject::query())->columns([TextColumn::make('name')]);
    }

    /** @return list<class-string> */
    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }
}

class PaOptOutResource extends PaProjectResource
{
    protected static ?string $slug = 'pa-open-projects';

    public static function authorizeMutation(string $ability, ?Model $record = null): void {}
}

class PaMembersRelationManager extends RelationManager
{
    protected static string $relationship = 'members';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $storeRequest = PaRequest::class;

    protected static ?string $updateRequest = PaRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

class PaTagsRelationManager extends RelationManager
{
    protected static string $relationship = 'tags';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $storeRequest = PaRequest::class;

    protected static ?string $updateRequest = PaRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

class PaOptOutMembersRelationManager extends PaMembersRelationManager
{
    public static function authorizeMutation(Model $parent, string $ability, ?Model $record = null): void {}
}

const PA_ABILITIES = ['create', 'update', 'delete', 'deleteAny', 'restore', 'forceDelete', 'attach', 'detach', 'detachAny', 'associate', 'dissociate', 'dissociateAny'];

/** @return array<class-string<Model>, class-string<PaPolicy>> */
function paPolicies(): array
{
    return [PaProject::class => PaProjectPolicy::class, PaMember::class => PaMemberPolicy::class, PaTag::class => PaTagPolicy::class];
}

/**
 * Registers a policy for each model: `allows` answers yes to everything, `denies` no to everything,
 * `prefill-only` declares none of the mutation methods, `none` registers nothing.
 *
 * @param  'allows'|'denies'|'none'|'prefill-only'  $variant
 */
function paPolicy(string $variant): void
{
    foreach (paPolicies() as $model => $policy) {
        $policy::$denied = $variant === 'denies' ? PA_ABILITIES : [];
        $policy::$deniedRecords = [];

        match ($variant) {
            'none' => null,
            'prefill-only' => Gate::policy($model, PaPrefillOnlyPolicy::class),
            default => Gate::policy($model, $policy),
        };
    }
}

/** Refuses every ability on the children and none on the parent, so only a child's answer can matter. */
function paChildrenDeny(): void
{
    paPolicy('allows');
    paDeny(PaMember::class, PA_ABILITIES);
    paDeny(PaTag::class, PA_ABILITIES);
}

/** @param  class-string<Model>  $model */
function paDeny(string $model, array $abilities): void
{
    paPolicies()[$model]::$denied = $abilities;
}

/** @param  class-string<Model>  $model */
function paDenyRecord(string $model, string $ability, string $name): void
{
    paPolicies()[$model]::$deniedRecords = [$ability => $name];
}

/**
 * @return array{p: int, t: int, m: int, loose: int, tag: int, spare: int, foreign: int, foreignTag: int}
 */
function paFixture(): array
{
    $project = PaProject::create(['name' => 'Apollo']);
    $trashed = PaProject::create(['name' => 'Gone']);
    $trashed->delete();
    $member = $project->members()->create(['name' => 'Ada']);
    $foreignProject = PaProject::create(['name' => 'Borealis']);
    $foreign = $foreignProject->members()->create(['name' => 'Grace']);
    $loose = PaMember::create(['name' => 'Loose', 'project_id' => null]);
    $tag = PaTag::create(['name' => 'red']);
    $project->tags()->attach($tag->id);
    $spare = PaTag::create(['name' => 'blue']);
    $foreignTag = PaTag::create(['name' => 'green']);
    $foreignProject->tags()->attach($foreignTag->id);

    return ['p' => $project->id, 't' => $trashed->id, 'm' => $member->id, 'loose' => $loose->id, 'tag' => $tag->id, 'spare' => $spare->id, 'foreign' => $foreign->id, 'foreignTag' => $foreignTag->id];
}

/**
 * Every Oriel written mutation handler: the ability it asks, the request that reaches it, and
 * whether its write landed.
 *
 * @return array<string, array{0: string, 1: Closure, 2: Closure}>
 */
function paHandlers(): array
{
    return [
        'resource store' => ['create',
            fn ($t, $f) => $t->post('/pa-projects', ['name' => 'New']),
            fn ($f): bool => PaProject::where('name', 'New')->exists()],
        'resource update' => ['update',
            fn ($t, $f) => $t->put("/pa-projects/{$f['p']}", ['name' => 'Renamed']),
            fn ($f): bool => PaProject::find($f['p'])?->name === 'Renamed'],
        'resource destroy' => ['delete',
            fn ($t, $f) => $t->delete("/pa-projects/{$f['p']}"),
            fn ($f): bool => PaProject::find($f['p']) === null],
        'resource restore' => ['restore',
            fn ($t, $f) => $t->put("/pa-projects/{$f['t']}/restore"),
            fn ($f): bool => PaProject::find($f['t']) !== null],
        'resource forceDelete' => ['forceDelete',
            fn ($t, $f) => $t->delete("/pa-projects/{$f['t']}/force"),
            fn ($f): bool => PaProject::withTrashed()->find($f['t']) === null],
        'members store' => ['create',
            fn ($t, $f) => $t->post("/pa-projects/{$f['p']}/members", ['name' => 'New']),
            fn ($f): bool => PaMember::where('name', 'New')->exists()],
        'members update' => ['update',
            fn ($t, $f) => $t->put("/pa-projects/{$f['p']}/members/{$f['m']}", ['name' => 'Renamed']),
            fn ($f): bool => PaMember::find($f['m'])?->name === 'Renamed'],
        'members destroy' => ['delete',
            fn ($t, $f) => $t->delete("/pa-projects/{$f['p']}/members/{$f['m']}"),
            fn ($f): bool => PaMember::find($f['m']) === null],
        'members bulkDestroy' => ['deleteAny',
            fn ($t, $f) => $t->post("/pa-projects/{$f['p']}/members/bulk-destroy", ['mode' => 'explicit', 'records' => [(string) $f['m']]]),
            fn ($f): bool => PaMember::find($f['m']) === null],
        'members associate' => ['associate',
            fn ($t, $f) => $t->post("/pa-projects/{$f['p']}/members/associate", ['recordId' => $f['loose']]),
            fn ($f): bool => PaMember::find($f['loose'])?->project_id === $f['p']],
        'members dissociate' => ['dissociate',
            fn ($t, $f) => $t->delete("/pa-projects/{$f['p']}/members/{$f['m']}/dissociate"),
            fn ($f): bool => PaMember::find($f['m'])?->project_id === null],
        'members bulkDissociate' => ['dissociateAny',
            fn ($t, $f) => $t->post("/pa-projects/{$f['p']}/members/bulk-dissociate", ['mode' => 'explicit', 'records' => [(string) $f['m']]]),
            fn ($f): bool => PaMember::find($f['m'])?->project_id === null],
        'tags attach' => ['attach',
            fn ($t, $f) => $t->post("/pa-projects/{$f['p']}/tags/attach", ['recordId' => $f['spare']]),
            fn ($f): bool => DB::table('pa_project_tag')->where(['project_id' => $f['p'], 'tag_id' => $f['spare']])->exists()],
        'tags detach' => ['detach',
            fn ($t, $f) => $t->delete("/pa-projects/{$f['p']}/tags/{$f['tag']}/detach"),
            fn ($f): bool => ! DB::table('pa_project_tag')->where(['project_id' => $f['p'], 'tag_id' => $f['tag']])->exists()],
        'tags bulkDetach' => ['detachAny',
            fn ($t, $f) => $t->post("/pa-projects/{$f['p']}/tags/bulk-detach", ['mode' => 'explicit', 'records' => [(string) $f['tag']]]),
            fn ($f): bool => ! DB::table('pa_project_tag')->where(['project_id' => $f['p'], 'tag_id' => $f['tag']])->exists()],
    ];
}

/** Rows whose scope puts them out of reach: a request naming one is a 404 before any policy. */
function paScopedOut(): array
{
    return [
        'resource update of a missing row' => fn ($t, $f) => $t->put('/pa-projects/9999', ['name' => 'X']),
        'resource destroy of a missing row' => fn ($t, $f) => $t->delete('/pa-projects/9999'),
        'resource restore of a missing row' => fn ($t, $f) => $t->put('/pa-projects/9999/restore'),
        'resource forceDelete of a missing row' => fn ($t, $f) => $t->delete('/pa-projects/9999/force'),
        'members update of another parent\'s row' => fn ($t, $f) => $t->put("/pa-projects/{$f['p']}/members/{$f['foreign']}", ['name' => 'X']),
        'members destroy of another parent\'s row' => fn ($t, $f) => $t->delete("/pa-projects/{$f['p']}/members/{$f['foreign']}"),
        'members store under a missing parent' => fn ($t, $f) => $t->post('/pa-projects/9999/members', ['name' => 'X']),
    ];
}

beforeEach(function (): void {
    Schema::create('pa_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->softDeletes();
    });
    Schema::create('pa_members', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id')->nullable();
        $table->string('name');
    });
    Schema::create('pa_tags', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('pa_project_tag', function (Blueprint $table): void {
        $table->foreignId('project_id');
        $table->foreignId('tag_id');
    });

    Route::get('/pa-projects/{record}/edit', fn (): string => '')->name('pa-projects.edit');
    PaProjectResource::routes();
    PaMembersRelationManager::routes(PaProjectResource::class);
    PaTagsRelationManager::routes(PaProjectResource::class);

    $this->actingAs(new GenericUser(['id' => 1]));
});

afterEach(function (): void {
    foreach (paPolicies() as $policy) {
        $policy::$denied = [];
        $policy::$deniedRecords = [];
    }

    PaTag::clearBootedModels();
    Schema::dropIfExists('pa_project_tag');
    Schema::dropIfExists('pa_tags');
    Schema::dropIfExists('pa_members');
    Schema::dropIfExists('pa_projects');
});

/** @return class-string<Model> the model whose policy answers a handler's own ability */
function paModelOf(string $handler): string
{
    return match (explode(' ', $handler)[0]) {
        'resource' => PaProject::class,
        'members' => PaMember::class,
        'tags' => PaTag::class,
    };
}

it('answers 403 and writes nothing when the policy denies the ability', function (string $name): void {
    [$ability, $request, $landed] = paHandlers()[$name];
    $f = paFixture();
    paPolicy('allows');
    paDeny(paModelOf($name), [$ability]);

    $request($this, $f)->assertForbidden();

    expect($landed($f))->toBeFalse();
})->with(array_keys(paHandlers()));

it('lets the request through and writes when the policy allows it', function (string $name): void {
    [, $request, $landed] = paHandlers()[$name];
    $f = paFixture();
    paPolicy('allows');

    expect($request($this, $f)->status())->toBeLessThan(400)
        ->and($landed($f))->toBeTrue();
})->with(array_keys(paHandlers()));

it('keeps answering 200 where no policy is registered, as v5 does', function (string $name): void {
    [, $request, $landed] = paHandlers()[$name];
    $f = paFixture();
    paPolicy('none');

    expect($request($this, $f)->status())->toBeLessThan(400)
        ->and($landed($f))->toBeTrue();
})->with(array_keys(paHandlers()));

it('keeps answering 200 where the policy has no method for the ability, as v5 does', function (string $name): void {
    [, $request, $landed] = paHandlers()[$name];
    $f = paFixture();
    paPolicy('prefill-only');

    expect($request($this, $f)->status())->toBeLessThan(400)
        ->and($landed($f))->toBeTrue();
})->with(array_keys(paHandlers()));

it('asks the ability named for the action, and only that one', function (string $name): void {
    [$ability, $request, $landed] = paHandlers()[$name];
    $f = paFixture();
    paPolicy('allows');
    paDeny(paModelOf($name), array_values(array_diff(PA_ABILITIES, [$ability])));

    expect($request($this, $f)->status())->toBeLessThan(400)
        ->and($landed($f))->toBeTrue();
})->with(array_keys(paHandlers()));

it('answers 404 for a row outside the scope even when the policy denies everything', function (string $name): void {
    $request = paScopedOut()[$name];
    $f = paFixture();
    paPolicy('denies');
    paDeny(PaProject::class, str_starts_with($name, 'resource') ? PA_ABILITIES : array_values(array_diff(PA_ABILITIES, ['update'])));

    $request($this, $f)->assertNotFound();
})->with(array_keys(paScopedOut()));

it('answers 404 for a row outside the scope when no policy is registered, so the order is not what makes it so', function (string $name): void {
    $request = paScopedOut()[$name];
    $f = paFixture();
    paPolicy('none');

    $request($this, $f)->assertNotFound();
})->with(array_keys(paScopedOut()));

it('leaves a detach or dissociate of a row outside the relation the silent no-op it was, whatever the policy says', function (string $variant): void {
    $f = paFixture();
    $variant === 'child-denies' ? paChildrenDeny() : paPolicy($variant);

    $this->delete("/pa-projects/{$f['p']}/members/{$f['foreign']}/dissociate")->assertRedirect();
    $this->delete("/pa-projects/{$f['p']}/tags/{$f['foreignTag']}/detach")->assertRedirect();

    expect(PaMember::find($f['foreign'])->project_id)->not->toBeNull()
        ->and(DB::table('pa_project_tag')->where('tag_id', $f['foreignTag'])->exists())->toBeTrue();
})->with(['child-denies', 'allows', 'none']);

it('writes nothing for a detach or dissociate of a row the relation holds only behind a global scope', function (string $variant): void {
    PaTag::addGlobalScope('visible', fn ($query) => $query->where('name', '!=', 'hidden'));
    $f = paFixture();
    $hidden = PaTag::withoutGlobalScopes()->create(['name' => 'hidden']);
    PaProject::find($f['p'])->tags()->withoutGlobalScopes()->attach($hidden->id);
    $variant === 'child-denies' ? paChildrenDeny() : paPolicy($variant);

    $this->delete("/pa-projects/{$f['p']}/tags/{$hidden->id}/detach")->assertRedirect();

    expect(DB::table('pa_project_tag')->where(['project_id' => $f['p'], 'tag_id' => $hidden->id])->exists())->toBeTrue();
})->with(['child-denies', 'allows', 'none']);

it('hands the resolved record to a per record ability', function (string $name, string $ability, string $victim): void {
    [, $request, $landed] = paHandlers()[$name];
    $f = paFixture();
    paPolicy('allows');
    paDenyRecord(paModelOf($name), $ability, $victim);

    $request($this, $f)->assertForbidden();
    expect($landed($f))->toBeFalse();

    paDenyRecord(paModelOf($name), $ability, 'Somebody else');

    expect($request($this, $f)->status())->toBeLessThan(400)
        ->and($landed($f))->toBeTrue();
})->with([
    'resource update' => ['resource update', 'update', 'Apollo'],
    'resource destroy' => ['resource destroy', 'delete', 'Apollo'],
    'resource restore' => ['resource restore', 'restore', 'Gone'],
    'resource forceDelete' => ['resource forceDelete', 'forceDelete', 'Gone'],
    'members update' => ['members update', 'update', 'Ada'],
    'members destroy' => ['members destroy', 'delete', 'Ada'],
    'members dissociate' => ['members dissociate', 'dissociate', 'Ada'],
    'tags detach' => ['tags detach', 'detach', 'red'],
]);

it('asks the parent\'s update before a manager writes, as v5 reaches a manager only from the owner\'s edit page', function (string $name): void {
    [, $request, $landed] = paHandlers()[$name];
    $f = paFixture();
    paPolicy('allows');
    paDeny(PaProject::class, ['update']);

    $request($this, $f)->assertForbidden();

    expect($landed($f))->toBeFalse();
})->with(array_values(array_filter(array_keys(paHandlers()), fn (string $name): bool => ! str_starts_with($name, 'resource'))));

it('does not ask the parent\'s update for the resource\'s own other writes', function (string $name): void {
    [, $request, $landed] = paHandlers()[$name];
    $f = paFixture();
    paPolicy('allows');
    paDeny(PaProject::class, ['update']);

    expect($request($this, $f)->status())->toBeLessThan(400)
        ->and($landed($f))->toBeTrue();
})->with(['resource store', 'resource destroy', 'resource restore', 'resource forceDelete']);

it('lets a Gate::before() refusal stand where no policy answers, as v5 does', function (string $name): void {
    [, $request, $landed] = paHandlers()[$name];
    $f = paFixture();
    paPolicy('none');
    Gate::before(fn (): bool => false);

    $request($this, $f)->assertForbidden();

    expect($landed($f))->toBeFalse();
})->with(['resource destroy', 'members destroy', 'tags attach', 'resource store']);

it('lets a Gate::before() that says nothing, or yes, leave an unanswered ability allowed', function (?bool $verdict): void {
    [, $request, $landed] = paHandlers()['resource destroy'];
    $f = paFixture();
    paPolicy('none');
    Gate::before(fn (): ?bool => $verdict);

    expect($request($this, $f)->status())->toBeLessThan(400)
        ->and($landed($f))->toBeTrue();
})->with([null, true]);

it('honours a Gate::before() that answers with a Response where no policy answers', function (): void {
    $f = paFixture();
    paPolicy('none');
    Gate::before(fn (): Response => Response::deny('Frozen.'));

    $this->delete("/pa-projects/{$f['p']}")->assertForbidden();
    expect(PaProject::find($f['p']))->not->toBeNull();
});

it('asks the parent\'s update before a manager import or its upload, ahead of finding the action', function (string $path): void {
    $f = paFixture();
    paPolicy('allows');
    paDeny(PaProject::class, ['update']);

    $this->postJson("/pa-projects/{$f['p']}/members/{$path}")->assertForbidden();

    paDeny(PaProject::class, []);

    $this->postJson("/pa-projects/{$f['p']}/members/{$path}")->assertNotFound();
})->with(['import/nothing', 'import/nothing/upload']);

it('reads Laravel\'s before callbacks through a method that still exists', function (): void {
    expect(method_exists(Illuminate\Auth\Access\Gate::class, 'callBeforeCallbacks'))->toBeTrue();
});

it('fails closed for a guest when the policy method needs a user, and answers a nullable one', function (): void {
    $f = paFixture();
    Gate::policy(PaProject::class, PaUserOnlyPolicy::class);
    $this->app['auth']->forgetGuards();
    $this->app['auth']->guard()->logout();

    $this->delete("/pa-projects/{$f['p']}")->assertForbidden();
    expect(PaProject::find($f['p']))->not->toBeNull();

    paPolicy('allows');
    $this->delete("/pa-projects/{$f['p']}")->assertRedirect();
    expect(PaProject::find($f['p']))->toBeNull();
});

it('refuses a denied create before validating the body, under Precognition too', function (): void {
    paFixture();
    paPolicy('allows');
    paDeny(PaProject::class, ['create']);

    $this->withHeaders(['Precognition' => 'true'])->post('/pa-projects', [])->assertForbidden();
    $this->post('/pa-projects', [])->assertForbidden();
});

it('lets a resource opt out by overriding authorizeMutation()', function (): void {
    Route::get('/pa-open-projects/{record}/edit', fn (): string => '')->name('pa-open-projects.edit');
    PaOptOutResource::routes();
    $f = paFixture();
    paPolicy('denies');

    $this->delete("/pa-open-projects/{$f['p']}")->assertRedirect();
    expect(PaProject::find($f['p']))->toBeNull();

    $this->delete("/pa-projects/{$f['p']}")->assertForbidden();
});

it('lets a relation manager opt out by overriding authorizeMutation()', function (): void {
    Route::get('/pa-open-projects/{record}/edit', fn (): string => '')->name('pa-open-projects.edit');
    PaOptOutResource::routes();
    PaOptOutMembersRelationManager::routes(PaOptOutResource::class);
    $f = paFixture();
    paPolicy('allows');
    paDeny(PaMember::class, PA_ABILITIES);

    $this->delete("/pa-open-projects/{$f['p']}/members/{$f['m']}")->assertRedirect();
    expect(PaMember::find($f['m']))->toBeNull();

    $this->delete("/pa-open-projects/{$f['p']}/members/{$f['foreign']}")->assertNotFound();

    $other = PaMember::create(['name' => 'Other', 'project_id' => $f['p']]);
    $this->delete("/pa-projects/{$f['p']}/members/{$other->id}")->assertForbidden();
});

it('leaves the read routes to the application, as the audit states', function (): void {
    $f = paFixture();
    paPolicy('denies');

    $this->getJson("/pa-projects/{$f['p']}/members/{$f['m']}")->assertOk();
});
