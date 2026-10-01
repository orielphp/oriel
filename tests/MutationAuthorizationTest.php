<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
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

/** Answers every ability the mutation handlers can ask, from two static lists the test sets. */
class PaPolicy
{
    /** @var list<string> */
    public static array $denied = [];

    /** @var array<string, string> ability => name of the one record it refuses */
    public static array $deniedRecords = [];

    private function decide(string $ability, Model|string $record): bool
    {
        if (in_array($ability, self::$denied, true)) {
            return false;
        }

        return ! ($record instanceof Model && ($record->getAttribute('name') === (self::$deniedRecords[$ability] ?? null)));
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
        return [Illuminate\Database\Eloquent\SoftDeletingScope::class];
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

/**
 * @param  'allows'|'denies'|'none'|'prefill-only'  $variant
 */
function paPolicy(string $variant): void
{
    PaPolicy::$denied = [];
    PaPolicy::$deniedRecords = [];

    $policy = match ($variant) {
        'none' => null,
        'prefill-only' => PaPrefillOnlyPolicy::class,
        default => PaPolicy::class,
    };

    if ($variant === 'denies') {
        PaPolicy::$denied = ['create', 'update', 'delete', 'deleteAny', 'restore', 'forceDelete', 'attach', 'detach', 'detachAny', 'associate', 'dissociate', 'dissociateAny'];
    }

    if ($policy === null) {
        return;
    }

    foreach ([PaProject::class, PaMember::class, PaTag::class] as $model) {
        Gate::policy($model, $policy);
    }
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
    PaPolicy::$denied = [];
    PaPolicy::$deniedRecords = [];
    Schema::dropIfExists('pa_project_tag');
    Schema::dropIfExists('pa_tags');
    Schema::dropIfExists('pa_members');
    Schema::dropIfExists('pa_projects');
});

it('answers 403 and writes nothing when the policy denies the ability', function (string $name): void {
    [, $request, $landed] = paHandlers()[$name];
    $f = paFixture();
    paPolicy('denies');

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

it('asks the ability v5 maps to the action, and only that one', function (string $name): void {
    [$ability, $request, $landed] = paHandlers()[$name];
    $f = paFixture();
    paPolicy('allows');
    PaPolicy::$denied = [$ability];

    $request($this, $f)->assertForbidden();
    expect($landed($f))->toBeFalse();

    PaPolicy::$denied = array_values(array_diff(['create', 'update', 'delete', 'deleteAny', 'restore', 'forceDelete', 'attach', 'detach', 'detachAny', 'associate', 'dissociate', 'dissociateAny'], [$ability]));

    expect($request($this, $f)->status())->toBeLessThan(400)
        ->and($landed($f))->toBeTrue();
})->with(array_keys(paHandlers()));

it('answers 404 for a row outside the scope even when the policy denies everything', function (string $name): void {
    $request = paScopedOut()[$name];
    $f = paFixture();
    paPolicy('denies');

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
    paPolicy($variant);

    $this->delete("/pa-projects/{$f['p']}/members/{$f['foreign']}/dissociate")->assertRedirect();
    $this->delete("/pa-projects/{$f['p']}/tags/{$f['foreignTag']}/detach")->assertRedirect();

    expect(PaMember::find($f['foreign'])->project_id)->not->toBeNull()
        ->and(DB::table('pa_project_tag')->where('tag_id', $f['foreignTag'])->exists())->toBeTrue();
})->with(['denies', 'allows', 'none']);

it('hands the resolved record to a per record ability', function (string $name, string $ability, string $victim): void {
    [, $request, $landed] = paHandlers()[$name];
    $f = paFixture();
    paPolicy('allows');
    PaPolicy::$deniedRecords = [$ability => $victim];

    $request($this, $f)->assertForbidden();
    expect($landed($f))->toBeFalse();

    PaPolicy::$deniedRecords = [$ability => 'Somebody else'];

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

it('fails closed for a guest when the policy method needs a user, and answers a nullable one', function (): void {
    $f = paFixture();
    Gate::policy(PaProject::class, PaUserOnlyPolicy::class);
    $this->app['auth']->forgetGuards();
    $this->app['auth']->guard()->logout();

    $this->delete("/pa-projects/{$f['p']}")->assertForbidden();
    expect(PaProject::find($f['p']))->not->toBeNull();

    Gate::policy(PaProject::class, PaPolicy::class);
    PaPolicy::$denied = [];
    $this->delete("/pa-projects/{$f['p']}")->assertRedirect();
    expect(PaProject::find($f['p']))->toBeNull();
});

it('refuses a denied create before validating the body, under Precognition too', function (): void {
    paFixture();
    paPolicy('denies');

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
    paPolicy('denies');

    $this->delete("/pa-open-projects/{$f['p']}/members/{$f['m']}")->assertRedirect();
    expect(PaMember::find($f['m']))->toBeNull();

    $this->delete("/pa-projects/{$f['p']}/members/{$f['foreign']}")->assertNotFound();

    $other = PaMember::create(['name' => 'Other', 'project_id' => $f['p']]);
    $this->delete("/pa-projects/{$f['p']}/members/{$other->id}")->assertForbidden();
});

it('leaves the read routes to the application, as the audit states', function (): void {
    $f = paFixture();
    paPolicy('denies');

    $this->getJson("/pa-projects/{$f['p']}/members/{$f['m']}")->assertOk();
});
