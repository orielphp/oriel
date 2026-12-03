<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/*
 * A manager's attach and associate pickers ask what the write they feed asks (D17): the parent is
 * the writable one, the policy allows the attach or associate, and the table draws the action. In
 * v5 the options exist only inside the mounted action, which is drawn only for such a reader.
 */
class PkrProject extends Model
{
    protected $table = 'pk_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<PkrNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(PkrNote::class, 'project_id');
    }

    /** @return BelongsToMany<PkrTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(PkrTag::class, 'pk_project_tag', 'project_id', 'tag_id');
    }
}

class PkrNote extends Model
{
    protected $table = 'pk_notes';

    protected $guarded = [];

    public $timestamps = false;
}

class PkrTag extends Model
{
    protected $table = 'pk_tags';

    protected $guarded = [];

    public $timestamps = false;
}

class PkrPolicy
{
    public static bool $allowLink = true;

    public function attach(?object $user): bool
    {
        return static::$allowLink;
    }

    public function associate(?object $user): bool
    {
        return static::$allowLink;
    }
}

class PkrProjectResource extends Resource
{
    protected static ?string $model = PkrProject::class;

    protected static ?string $slug = 'pk-projects';

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table->query(PkrProject::query())->columns([TextColumn::make('name')]);
    }
}

class PkrNotesManager extends RelationManager
{
    protected static string $relationship = 'notes';

    protected static ?string $recordTitleAttribute = 'title';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')])->headerActions([static::associateAction(PkrProjectResource::class, $this->getOwnerRecord())]);
    }
}

class PkrTagsManager extends RelationManager
{
    protected static string $relationship = 'tags';

    protected static ?string $recordTitleAttribute = 'title';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')])->headerActions([static::attachAction(PkrProjectResource::class, $this->getOwnerRecord())]);
    }
}

class PkrHiddenNotesManager extends PkrNotesManager
{
    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')])->headerActions([static::associateAction(PkrProjectResource::class, $this->getOwnerRecord())->hidden(fn (): bool => PkrNote::count() < 100)]);
    }
}

class PkrHiddenTagsManager extends PkrTagsManager
{
    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')])->headerActions([static::attachAction(PkrProjectResource::class, $this->getOwnerRecord())->hidden(fn (): bool => PkrTag::count() < 100)]);
    }
}

beforeEach(function (): void {
    Schema::create('pk_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('pk_notes', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id')->nullable();
        $table->string('title');
    });
    Schema::create('pk_tags', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
    });
    Schema::create('pk_project_tag', function (Blueprint $table): void {
        $table->foreignId('project_id');
        $table->foreignId('tag_id');
    });

    PkrProject::insert([['id' => 1, 'name' => 'Apollo']]);
    PkrNote::insert([['id' => 1, 'project_id' => 1, 'title' => 'Attached'], ['id' => 2, 'project_id' => null, 'title' => 'Free note']]);
    PkrTag::insert([['id' => 1, 'title' => 'Attached tag'], ['id' => 2, 'title' => 'Free tag']]);
    DB::table('pk_project_tag')->insert(['project_id' => 1, 'tag_id' => 1]);

    Route::get('/pk-projects/{record}/edit', fn (): string => '')->name('pk-projects.edit');

    PkrPolicy::$allowLink = true;
    Gate::policy(PkrNote::class, PkrPolicy::class);
    Gate::policy(PkrTag::class, PkrPolicy::class);
});

/** @return array<string, array{string, string, string}> */
function pkPickers(): array
{
    return [
        'associatable' => [PkrNotesManager::class, '/pk-projects/1/notes/associatable', 'Free note'],
        'attachable' => [PkrTagsManager::class, '/pk-projects/1/tags/attachable', 'Free tag'],
    ];
}

it('answers the picker its titles to a reader who may link, the positive control', function (string $manager, string $url, string $title): void {
    $manager::routes(PkrProjectResource::class, except: ['store', 'update', 'destroy', 'bulkDestroy']);

    $this->getJson($url)->assertOk()->assertJsonFragment(['label' => $title]);
})->with(pkPickers());

it('answers 403 and no titles to a reader the policy refuses the attach or associate', function (string $manager, string $url, string $title): void {
    $manager::routes(PkrProjectResource::class, except: ['store', 'update', 'destroy', 'bulkDestroy']);
    PkrPolicy::$allowLink = false;

    $this->getJson($url)->assertForbidden()->assertJsonMissing(['label' => $title]);
})->with(pkPickers());

it('answers 403 and no titles when the table draws the attach or associate action hidden', function (string $manager, string $url, string $title): void {
    $manager::routes(PkrProjectResource::class, except: ['store', 'update', 'destroy', 'bulkDestroy']);

    $this->getJson($url)->assertForbidden()->assertJsonMissing(['label' => $title]);
})->with([
    'associatable' => [PkrHiddenNotesManager::class, '/pk-projects/1/notes/associatable', 'Free note'],
    'attachable' => [PkrHiddenTagsManager::class, '/pk-projects/1/tags/attachable', 'Free tag'],
]);

it('answers 403 on a read only manager, whose parent is not writable', function (): void {
    PkrReadOnlyTagsManager::routes(PkrProjectResource::class, except: ['store', 'update', 'destroy', 'bulkDestroy']);

    $this->getJson('/pk-projects/1/tags/attachable')->assertForbidden();
});

class PkrReadOnlyTagsManager extends PkrTagsManager
{
    protected static bool $readOnly = true;
}

class PkrBareTagsManager extends PkrTagsManager
{
    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')]);
    }
}

class PkrProjectPolicy
{
    public function update(?object $user): bool
    {
        return false;
    }
}

it('asks the policy itself when the table draws no attach action to ask', function (): void {
    PkrBareTagsManager::routes(PkrProjectResource::class, except: ['store', 'update', 'destroy', 'bulkDestroy']);

    $this->getJson('/pk-projects/1/tags/attachable')->assertOk()->assertJsonFragment(['label' => 'Free tag']);

    PkrPolicy::$allowLink = false;

    $this->getJson('/pk-projects/1/tags/attachable')->assertForbidden()->assertJsonMissing(['label' => 'Free tag']);
});

it('answers 403 when the parent resource refuses the owner its update, with no action drawn to ask', function (): void {
    PkrBareTagsManager::routes(PkrProjectResource::class, except: ['store', 'update', 'destroy', 'bulkDestroy']);
    Gate::policy(PkrProject::class, PkrProjectPolicy::class);

    $this->getJson('/pk-projects/1/tags/attachable')->assertForbidden()->assertJsonMissing(['label' => 'Free tag']);
});
