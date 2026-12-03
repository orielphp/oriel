<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/*
 * A record opens through the same scope its list is drawn from: a row the list leaves out
 * is not reachable by guessing its id on the view, edit, update or delete routes.
 */
class RbProject extends Model
{
    use SoftDeletes;

    protected $table = 'rb_projects';

    protected $guarded = [];

    public $timestamps = false;
}

class RbImposter extends Model
{
    protected $table = 'rb_projects';

    protected $guarded = [];

    public $timestamps = false;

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

class RbRequest extends FormRequest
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

class RbQueryResource extends Resource
{
    protected static ?string $model = RbProject::class;

    protected static ?string $storeRequest = RbRequest::class;

    protected static ?string $updateRequest = RbRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(RbProject::query()->where('owner', 'reader'))->columns([TextColumn::make('name')]);
    }
}

class RbScopedResource extends RbQueryResource
{
    public static function table(Table $table): Table
    {
        return $table
            ->query(RbProject::query())
            ->modifyQueryUsing(fn (Builder $query, bool $isResolvingRecord) => $isResolvingRecord ? $query : $query->where('owner', 'reader'))
            ->columns([TextColumn::make('name')]);
    }
}

class RbOrResource extends RbQueryResource
{
    public static function table(Table $table): Table
    {
        return $table->query(RbProject::query()->where('owner', 'reader')->orWhere('owner', 'public'))->columns([TextColumn::make('name')]);
    }
}

class RbSelectResource extends RbQueryResource
{
    public static function table(Table $table): Table
    {
        return $table->query(RbProject::query()->select('id', 'name'))->columns([TextColumn::make('name')]);
    }
}

class RbTrashedResource extends RbQueryResource
{
    /** @return list<class-string<Scope<covariant Model>>> */
    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }
}

class RbImposterResource extends RbQueryResource
{
    protected static ?string $model = RbImposter::class;

    public static function table(Table $table): Table
    {
        return $table->query(RbImposter::query())->columns([TextColumn::make('name')]);
    }
}

class RbMissingModelResource extends RbQueryResource
{
    protected static ?string $model = 'RbNoSuchModel';
}

class RbLimitedResource extends RbQueryResource
{
    public static function table(Table $table): Table
    {
        return $table->query(RbProject::query()->where('owner', 'reader')->limit(5))->columns([TextColumn::make('name')]);
    }
}

class RbOffsetResource extends RbQueryResource
{
    public static function table(Table $table): Table
    {
        return $table->query(RbProject::query()->offset(1))->columns([TextColumn::make('name')]);
    }
}

class RbSearchResource extends RbQueryResource
{
    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name'];
    }
}

class RbLimitedSearchResource extends RbLimitedResource
{
    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name'];
    }
}

class RbScopedSearchResource extends RbScopedResource
{
    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name'];
    }
}

class RbRecordsResource extends RbQueryResource
{
    public static function table(Table $table): Table
    {
        return $table->records([['name' => 'Row']])->columns([TextColumn::make('name')]);
    }
}

beforeEach(function (): void {
    Schema::create('rb_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('owner');
        $table->softDeletes();
    });

    $this->mine = RbProject::create(['name' => 'Mine', 'owner' => 'reader']);
    $this->theirs = RbProject::create(['name' => 'Theirs', 'owner' => 'other']);
});

it('opens, updates and deletes a record the list draws, and 404s on one the list scopes out', function (): void {
    RbQueryResource::routes();

    $this->get("/rb-queries/{$this->mine->id}/edit", ['X-Inertia' => 'true'])->assertOk();
    $this->put("/rb-queries/{$this->mine->id}", ['name' => 'Renamed'])->assertRedirect();

    expect($this->mine->fresh()->name)->toBe('Renamed');

    $this->get("/rb-queries/{$this->theirs->id}/edit", ['X-Inertia' => 'true'])->assertNotFound();
    $this->put("/rb-queries/{$this->theirs->id}", ['name' => 'Hijacked'])->assertNotFound();
    $this->delete("/rb-queries/{$this->theirs->id}")->assertNotFound();

    expect($this->theirs->fresh()?->name)->toBe('Theirs');

    $this->delete("/rb-queries/{$this->mine->id}")->assertRedirect();

    expect(RbProject::find($this->mine->id))->toBeNull();
});

it('lets the table\'s modifyQueryUsing() widen the scope for a lookup by its key, as isResolvingRecord is there to do', function (): void {
    RbScopedResource::routes();

    $this->get("/rb-scopeds/{$this->theirs->id}/edit", ['X-Inertia' => 'true'])->assertOk();
});

it('resolves an ungated record when the table has no query to scope by', function (): void {
    RbRecordsResource::routes();

    $this->get("/rb-records/{$this->theirs->id}/edit", ['X-Inertia' => 'true'])->assertOk();
});

it('binds the record the address names when the table query holds an orWhere, and 404s on the one it leaves out', function (): void {
    RbOrResource::routes();
    $public = RbProject::create(['name' => 'Pub', 'owner' => 'public']);

    $this->put("/rb-ors/{$public->id}", ['name' => 'Renamed'])->assertRedirect();
    $this->put("/rb-ors/{$this->theirs->id}", ['name' => 'Hijacked'])->assertNotFound();

    expect($public->fresh()->name)->toBe('Renamed')
        ->and($this->mine->fresh()->name)->toBe('Mine')
        ->and($this->theirs->fresh()->name)->toBe('Theirs');
});

it('binds the whole record when the table query selects some columns only', function (): void {
    expect(RbSelectResource::resolveRecord($this->mine->id)->getAttributes())->toMatchArray(['id' => $this->mine->id, 'name' => 'Mine', 'owner' => 'reader']);
});

it('binds a trashed record the list scopes in when the resource drops the soft delete scope, and still 404s on one it scopes out', function (): void {
    $this->mine->delete();
    $this->theirs->delete();

    expect(RbTrashedResource::resolveRecord($this->mine->id)->getKey())->toBe($this->mine->id)
        ->and(fn () => RbTrashedResource::resolveRecord($this->theirs->id))->toThrow(ModelNotFoundException::class)
        ->and(fn () => RbQueryResource::resolveRecord($this->mine->id))->toThrow(ModelNotFoundException::class);
});

it('restores a trashed record the list scopes in through the restore route, and 404s on one it scopes out', function (): void {
    RbTrashedResource::routes();
    $this->mine->delete();
    $this->theirs->delete();

    $this->put("/rb-trasheds/{$this->theirs->id}/restore")->assertNotFound();

    expect(RbProject::withTrashed()->find($this->theirs->id)->trashed())->toBeTrue();

    $this->put("/rb-trasheds/{$this->mine->id}/restore")->assertRedirect();

    expect(RbProject::find($this->mine->id))->not->toBeNull();
});

it('refuses to scope a record lookup by a table query that limits its rows', function (): void {
    expect(fn () => RbLimitedResource::resolveRecord($this->mine->id))->toThrow(LogicException::class, 'limits its query');

    expect(fn () => RbOffsetResource::resolveRecord($this->mine->id))->toThrow(LogicException::class, 'limits its query');
});

it('lists in global search only the records the list scopes in, so a result never 404s on open', function (): void {
    RbSearchResource::routes();
    $other = RbProject::create(['name' => 'Mineral', 'owner' => 'other']);

    $titles = static fn (string $term): array => array_map(static fn ($result): string => $result->title, RbSearchResource::getGlobalSearchResults($term));

    expect($titles('Mine'))->toBe(['Mine'])
        ->and($titles('Theirs'))->toBe([]);

    $this->get("/rb-searches/{$other->id}/edit", ['X-Inertia' => 'true'])->assertNotFound();
});

it('refuses a global search over a table that limits its query, naming the search override', function (): void {
    expect(fn () => RbLimitedSearchResource::getGlobalSearchResults('Mine'))->toThrow(LogicException::class, 'getGlobalSearchEloquentQuery');
});

it('does not let a closure that widens the table for a lookup by key widen global search', function (): void {
    RbScopedSearchResource::routes();

    expect(RbScopedSearchResource::resolveRecord($this->theirs->id)->getKey())->toBe($this->theirs->id)
        ->and(RbScopedSearchResource::getGlobalSearchResults('Theirs'))->toBe([])
        ->and(RbScopedSearchResource::getGlobalSearchResults('Mine'))->toHaveCount(1);
});

it('force deletes only a trashed record, and answers a live one exactly as it answers a missing key', function (): void {
    RbTrashedResource::routes();
    $this->theirs->delete();
    $this->mine->update(['owner' => 'reader']);

    $live = $this->delete("/rb-trasheds/{$this->mine->id}/force");
    $missing = $this->delete('/rb-trasheds/9999/force');

    expect($live->status())->toBe(404)
        ->and($live->getContent())->toBe($missing->getContent())
        ->and(RbProject::find($this->mine->id))->not->toBeNull()
        ->and(Notification::flashed())->toBe([]);

    $this->mine->delete();
    $this->delete("/rb-trasheds/{$this->mine->id}/force")->assertRedirect();

    expect(RbProject::withTrashed()->find($this->mine->id))->toBeNull();
});

it('does not restore a live record, flash success or fire a restore event', function (): void {
    RbTrashedResource::routes();
    $fired = 0;
    RbProject::restored(function () use (&$fired): void {
        $fired++;
    });

    $this->put("/rb-trasheds/{$this->mine->id}/restore")->assertNotFound();

    expect($fired)->toBe(0)
        ->and(Notification::flashed())->toBe([]);

    $this->mine->delete();
    $this->put("/rb-trasheds/{$this->mine->id}/restore")->assertRedirect();

    expect($fired)->toBe(1)
        ->and(Notification::flashed())->not->toBe([]);
});

it('binds no restore or force delete route for a model that does not soft delete, and answers 404 on their urls', function (string $verb, string $suffix): void {
    RbImposterResource::routes();
    Route::getRoutes()->refreshNameLookups();
    RbImposter::$restored = 0;

    expect(Route::has('rb-imposters.restore'))->toBeFalse()
        ->and(Route::has('rb-imposters.forceDelete'))->toBeFalse();

    $this->{$verb}("/rb-imposters/{$this->mine->id}/{$suffix}")->assertNotFound();

    expect(RbImposter::$restored)->toBe(0)
        ->and(RbProject::find($this->mine->id))->not->toBeNull();
})->with([['put', 'restore'], ['delete', 'force']]);

it('binds both routes for a model that soft deletes', function (): void {
    RbQueryResource::routes();
    Route::getRoutes()->refreshNameLookups();

    expect(Route::has('rb-queries.restore'))->toBeTrue()
        ->and(Route::has('rb-queries.forceDelete'))->toBeTrue();
});

it('keeps except working as a no op where the model leaves the two routes unbound', function (): void {
    RbImposterResource::routes(except: ['restore', 'forceDelete']);
    Route::getRoutes()->refreshNameLookups();

    $this->delete("/rb-imposters/{$this->mine->id}")->assertRedirect();
    expect(Route::has('rb-imposters.restore'))->toBeFalse();
});

it('refuses to draw a restore or force delete action for a model that does not soft delete, and draws them for one that does', function (): void {
    RbQueryResource::routes();
    RbImposterResource::routes();
    Route::getRoutes()->refreshNameLookups();

    expect(RbQueryResource::restoreAction()->toNode()['props']['action'])->toBe('/rb-queries/{key}/restore')
        ->and(RbQueryResource::forceDeleteAction()->toNode()['props']['action'])->toBe('/rb-queries/{key}/force')
        ->and(fn () => RbImposterResource::restoreAction())->toThrow(LogicException::class, 'RbImposterResource has no "restore" url')
        ->and(fn () => RbImposterResource::forceDeleteAction())->toThrow(LogicException::class, 'RbImposterResource has no "forceDelete" url');
});

it('still refuses loudly, rather than flashing success, when a route reaches the handler of a model that only borrows the method names', function (string $verb, string $suffix, string $handler): void {
    RbImposterResource::routes();
    Route::{$verb}("/rb-imposters/{record}/forced-{$suffix}", [RbImposterResource::getPages()['edit'], $handler])->defaults('resource', RbImposterResource::class);
    $this->withoutExceptionHandling();
    RbImposter::$restored = 0;

    expect(fn () => $this->{$verb}("/rb-imposters/{$this->mine->id}/forced-{$suffix}"))->toThrow(RuntimeException::class, 'does not use the SoftDeletes trait');
    expect(RbImposter::$restored)->toBe(0)
        ->and(RbProject::find($this->mine->id))->not->toBeNull();
})->with([['put', 'restore', 'restore'], ['delete', 'force', 'forceDestroy']]);

it('fails at registration, as a relation manager does, for a model class that cannot be loaded', function (): void {
    expect(fn () => RbMissingModelResource::routes())->toThrow(ErrorException::class, 'RbNoSuchModel');
});
