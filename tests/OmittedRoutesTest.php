<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/*
 * routes() takes an except list for the mutation routes an application draws no action for, so no
 * URL answers for an action that was never offered (audit M6). The default binds every route, as it
 * always did, and each omission sits beside the routes that stay bound.
 */
class OrProject extends Model
{
    protected $table = 'or_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<OrMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(OrMember::class, 'project_id');
    }

    /** @return BelongsToMany<OrTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(OrTag::class, 'or_project_tag', 'project_id', 'tag_id');
    }
}

class OrMember extends Model
{
    protected $table = 'or_members';

    protected $guarded = [];

    public $timestamps = false;
}

class OrTag extends Model
{
    protected $table = 'or_tags';

    protected $guarded = [];

    public $timestamps = false;
}

class OrRequest extends FormRequest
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

class OrProjectResource extends Resource
{
    protected static ?string $model = OrProject::class;

    protected static ?string $slug = 'or-projects';

    protected static ?string $storeRequest = OrRequest::class;

    protected static ?string $updateRequest = OrRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(OrProject::query())->columns([TextColumn::make('name')]);
    }
}

class OrMembersRelationManager extends RelationManager
{
    protected static string $relationship = 'members';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $storeRequest = OrRequest::class;

    protected static ?string $updateRequest = OrRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

class OrTagsRelationManager extends RelationManager
{
    protected static string $relationship = 'tags';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $storeRequest = OrRequest::class;

    protected static ?string $updateRequest = OrRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

/** @return list<string> the route names under a prefix, bound now */
function orRoutes(string $prefix): array
{
    Route::getRoutes()->refreshNameLookups();

    return collect(Route::getRoutes()->getRoutes())
        ->map(fn ($route): string => (string) $route->getName())
        ->filter(fn (string $name): bool => str_starts_with($name, $prefix))
        ->values()
        ->all();
}

beforeEach(function (): void {
    Schema::create('or_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('or_members', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id')->nullable();
        $table->string('name');
    });
    Schema::create('or_tags', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('or_project_tag', function (Blueprint $table): void {
        $table->foreignId('project_id');
        $table->foreignId('tag_id');
    });
    Route::get('/or-projects/{record}/edit', fn (): string => '')->name('or-projects.edit');
});

afterEach(function (): void {
    Schema::dropIfExists('or_project_tag');
    Schema::dropIfExists('or_tags');
    Schema::dropIfExists('or_members');
    Schema::dropIfExists('or_projects');
});

it('binds every mutation route by default and leaves out exactly the ones named', function (array $except): void {
    OrProjectResource::routes(except: $except);

    $names = orRoutes('or-projects.');
    $optional = array_map(fn (string $name): string => "or-projects.{$name}", OrProjectResource::OPTIONAL_ROUTES);

    expect(array_values(array_intersect($optional, $names)))
        ->toBe(array_values(array_diff($optional, array_map(fn (string $name): string => "or-projects.{$name}", $except))))
        ->and($names)->toContain('or-projects.update', 'or-projects.store', 'or-projects.index');
})->with([
    'nothing' => [[]],
    'destroy' => [['destroy']],
    'restore' => [['restore']],
    'forceDelete' => [['forceDelete']],
    'all three' => [['destroy', 'restore', 'forceDelete']],
]);

it('answers no delete for a resource that left destroy out, and still deletes for one that did not', function (): void {
    OrProjectResource::routes(except: ['destroy']);
    $kept = OrProject::create(['name' => 'Kept']);

    expect($this->delete("/or-projects/{$kept->id}")->status())->toBeGreaterThanOrEqual(400)
        ->and(OrProject::find($kept->id))->not->toBeNull();
});

it('deletes through the destroy route the default binds', function (): void {
    OrProjectResource::routes();
    $gone = OrProject::create(['name' => 'Gone']);

    $this->delete("/or-projects/{$gone->id}")->assertRedirect();

    expect(OrProject::find($gone->id))->toBeNull();
});

it('refuses a name that is not an optional route, listing the ones that are', function (): void {
    expect(fn () => OrProjectResource::routes(except: ['destory']))
        ->toThrow(InvalidArgumentException::class, 'cannot leave out "destory"');

    expect(fn () => OrProjectResource::routes(except: ['store']))
        ->toThrow(InvalidArgumentException::class, 'destroy", "restore", "forceDelete');
});

it('leaves out the manager routes named, for each relationship family, beside the ones that stay', function (string $manager, array $except): void {
    $manager::routes(OrProjectResource::class, except: $except);

    $names = collect(orRoutes('or-projects.'.$manager::getSlug().'.'))->map(fn (string $name): string => substr($name, strlen('or-projects.'.$manager::getSlug().'.')))->all();

    expect(array_values(array_intersect($manager::OPTIONAL_ROUTES, $names)))
        ->toBe(array_values(array_diff(array_intersect($manager::OPTIONAL_ROUTES, $names), $except)))
        ->and($names)->toContain('store', 'update');

    foreach ($except as $name) {
        expect($names)->not->toContain($name);
    }
})->with([
    'a has-many manager, destroy' => [OrMembersRelationManager::class, ['destroy']],
    'a has-many manager, bulkDestroy' => [OrMembersRelationManager::class, ['bulkDestroy']],
    'a has-many manager, associate' => [OrMembersRelationManager::class, ['associate']],
    'a has-many manager, dissociate' => [OrMembersRelationManager::class, ['dissociate']],
    'a has-many manager, bulkDissociate and associatable' => [OrMembersRelationManager::class, ['bulkDissociate', 'associatable']],
    'a pivot manager, attach' => [OrTagsRelationManager::class, ['attach']],
    'a pivot manager, detach' => [OrTagsRelationManager::class, ['detach']],
    'a pivot manager, bulkDetach and attachable' => [OrTagsRelationManager::class, ['bulkDetach', 'attachable']],
    'a pivot manager, the whole family' => [OrTagsRelationManager::class, ['attach', 'detach', 'bulkDetach', 'attachable', 'destroy', 'bulkDestroy']],
]);

it('binds the whole family for each manager by default', function (string $manager, array $bound): void {
    $manager::routes(OrProjectResource::class);

    $prefix = 'or-projects.'.$manager::getSlug().'.';

    expect(array_map(fn (string $name): string => substr($name, strlen($prefix)), orRoutes($prefix)))->toContain(...$bound);
})->with([
    'has-many' => [OrMembersRelationManager::class, ['destroy', 'bulkDestroy', 'associate', 'dissociate', 'bulkDissociate', 'associatable']],
    'pivot' => [OrTagsRelationManager::class, ['destroy', 'bulkDestroy', 'attach', 'detach', 'bulkDetach', 'attachable']],
]);

it('refuses an entry that is not a string, even one that prints as an optional route', function (): void {
    $stringable = new class implements Stringable
    {
        public function __toString(): string
        {
            return 'destroy';
        }
    };

    expect(fn () => OrProjectResource::routes(except: [$stringable]))->toThrow(InvalidArgumentException::class, 'cannot leave out');
});

it('takes a name of the other family as a no-op and refuses an unknown one', function (): void {
    OrMembersRelationManager::routes(OrProjectResource::class, except: ['attach']);

    expect(orRoutes('or-projects.members.'))->toContain('or-projects.members.associate')
        ->and(fn () => OrMembersRelationManager::routes(OrProjectResource::class, except: ['store']))
        ->toThrow(InvalidArgumentException::class, 'cannot leave out "store"');
});
