<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;

/*
 * The prefill read (security audit L8, ADR-0123 D3) returns what the edit modal draws, as v5's form
 * state does, rather than every attribute the model does not hide. The modal is found on the
 * manager's declared table: the row action whose prefill fetches this read.
 */
class PcProject extends Model
{
    protected $table = 'pc_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<PcTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(PcTask::class, 'project_id');
    }

    /** @return HasMany<PcTag, $this> */
    public function tags(): HasMany
    {
        return $this->hasMany(PcTag::class, 'project_id');
    }
}

class PcTag extends Model
{
    protected $table = 'pc_tags';

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    public $timestamps = false;
}

class PcTask extends Model
{
    protected $table = 'pc_tasks';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['meta' => 'array'];

    /** @return HasOne<PcProfile, $this> */
    public function profile(): HasOne
    {
        return $this->hasOne(PcProfile::class, 'task_id');
    }
}

class PcProfile extends Model
{
    protected $table = 'pc_profiles';

    protected $guarded = [];

    public $timestamps = false;
}

class PcRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['title' => ['required', 'string']];
    }
}

class PcProjectResource extends Resource
{
    protected static ?string $model = PcProject::class;

    protected static ?string $slug = 'pc-projects';

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table->query(PcProject::query())->columns([TextColumn::make('name')]);
    }
}

class PcTasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $storeRequest = PcRequest::class;

    protected static ?string $updateRequest = PcRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')]);
    }
}

class PcEditableTasksRelationManager extends PcTasksRelationManager
{
    /** @var (Closure(Model): Action)|null */
    public static ?Closure $edit = null;

    #[Override]
    public static function getDeclaredTable(Model $parent): Table
    {
        return static::getTable($parent)->recordActions([
            ActionGroup::make([(static::$edit ?? static::pcEdit(...))($parent)]),
        ]);
    }

    public static function pcEdit(Model $parent): Action
    {
        return Action::make('Edit')
            ->key('edit')
            ->action(static::getUrl(PcProjectResource::class, 'update', $parent))
            ->method('put')
            ->prefill()
            ->schema([
                TextInput::make('title'),
                Section::make('Details')->schema([TextInput::make('meta.note'), TextInput::make('kind')->hidden()]),
            ])
            ->modalContent([
                // Posts elsewhere, so its field is not one the edit modal draws.
                Action::make('Rename')->key('rename')->action('/elsewhere')->schema([TextInput::make('secret')]),
            ]);
    }
}

class PcProfiledTasksRelationManager extends PcTasksRelationManager
{
    #[Override]
    public function form(Form $form): Form
    {
        return $form->schema(static::pcProfiledSchema());
    }

    #[Override]
    public static function getDeclaredTable(Model $parent): Table
    {
        return static::getTable($parent)->recordActions([
            Action::make('Edit')
                ->key('edit')
                ->action(static::getUrl(PcProjectResource::class, 'update', $parent))
                ->method('put')
                ->prefill()
                ->schema(static::pcProfiledSchema()),
        ]);
    }

    /** @return list<Component> */
    private static function pcProfiledSchema(): array
    {
        return [
            TextInput::make('title'),
            Section::make('P')->relationship('profile')->schema([TextInput::make('bio')]),
        ];
    }
}

class PcNestedProfileTasksRelationManager extends PcTasksRelationManager
{
    #[Override]
    public function form(Form $form): Form
    {
        return $form->schema(static::pcNestedSchema());
    }

    #[Override]
    public static function getDeclaredTable(Model $parent): Table
    {
        return static::getTable($parent)->recordActions([
            Action::make('Edit')
                ->key('edit')
                ->action(static::getUrl(PcProjectResource::class, 'update', $parent))
                ->method('put')
                ->prefill()
                ->schema(static::pcNestedSchema()),
        ]);
    }

    /** @return list<Component> */
    private static function pcNestedSchema(): array
    {
        return [
            TextInput::make('title'),
            Section::make('Outer')->schema([
                Section::make('P')->relationship('profile')->schema([TextInput::make('bio')]),
            ]),
        ];
    }
}

class PcTagsRelationManager extends RelationManager
{
    protected static string $relationship = 'tags';

    protected static ?string $storeRequest = PcRequest::class;

    protected static ?string $updateRequest = PcRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')]);
    }

    #[Override]
    public static function getDeclaredTable(Model $parent): Table
    {
        return static::getTable($parent)->recordActions([
            Action::make('Edit')
                ->key('edit')
                ->action(static::getUrl(PcProjectResource::class, 'update', $parent))
                ->method('put')
                ->prefill()
                ->schema([TextInput::make('title')]),
        ]);
    }
}

beforeEach(function (): void {
    Schema::create('pc_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('pc_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id')->nullable();
        $table->string('title');
        $table->string('kind')->nullable();
        $table->string('secret')->nullable();
        $table->json('meta')->nullable();
    });
    Schema::create('pc_tags', function (Blueprint $table): void {
        $table->string('code')->primary();
        $table->foreignId('project_id');
        $table->string('title');
        $table->string('secret')->nullable();
    });
    Schema::create('pc_profiles', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('task_id');
        $table->string('bio')->nullable();
    });

    PcProject::insert([['id' => 1, 'name' => 'Apollo']]);
    PcTask::insert([['id' => 10, 'project_id' => 1, 'title' => 'Ship', 'kind' => 'bug', 'secret' => 's3cret', 'meta' => '{"note":"n","internal":"i"}']]);
    PcTag::insert([['code' => 'a?b', 'project_id' => 1, 'title' => 'Odd', 'secret' => 's3cret']]);
    PcProfile::insert([['id' => 20, 'task_id' => 10, 'bio' => 'hello']]);

    Route::get('/pc-projects/{record}/edit', fn (): string => '')->name('pc-projects.edit');
    PcEditableTasksRelationManager::$edit = null;
});

it('returns only the fields the edit modal draws, by their top-level key', function (): void {
    PcEditableTasksRelationManager::routes(PcProjectResource::class);

    $data = $this->getJson('/pc-projects/1/tasks/10')->assertOk()->json();

    // A dotted name keeps its whole top-level value, and a hidden field is kept, since whether it
    // shows can turn on state the read does not have. The nested action's field is not drawn here.
    expect(array_keys($data))->toEqualCanonicalizing(['title', 'meta', 'kind'])
        ->and($data['meta'])->toBe(['note' => 'n', 'internal' => 'i'])
        ->and($data['title'])->toBe('Ship');
});

it('answers with today\'s every non hidden attribute when no row action prefills from the read', function (): void {
    PcTasksRelationManager::routes(PcProjectResource::class);

    $data = $this->getJson('/pc-projects/1/tasks/10')->assertOk()->json();

    expect(array_keys($data))->toEqualCanonicalizing(['id', 'project_id', 'title', 'kind', 'secret', 'meta']);
});

it('falls back when the edit action fetches no prefill', function (): void {
    PcEditableTasksRelationManager::$edit = fn (Model $parent): Action => PcEditableTasksRelationManager::pcEdit($parent)->prefill(['title' => 'given']);
    PcEditableTasksRelationManager::routes(PcProjectResource::class);

    expect(array_keys($this->getJson('/pc-projects/1/tasks/10')->assertOk()->json()))
        ->toEqualCanonicalizing(['id', 'project_id', 'title', 'kind', 'secret', 'meta']);
});

it('keeps a relation container\'s fields under their full names', function (): void {
    PcProfiledTasksRelationManager::routes(PcProjectResource::class);

    expect($this->getJson('/pc-projects/1/tasks/10')->assertOk()->json())
        ->toBe(['title' => 'Ship', 'profile.bio' => 'hello']);
});

it('keeps a relation container\'s fields when it sits inside a plain container', function (): void {
    PcNestedProfileTasksRelationManager::routes(PcProjectResource::class);

    expect($this->getJson('/pc-projects/1/tasks/10')->assertOk()->json())
        ->toBe(['title' => 'Ship', 'profile.bio' => 'hello']);
});

it('cuts the read for a key the url must encode', function (): void {
    PcTagsRelationManager::routes(PcProjectResource::class);

    expect($this->getJson('/pc-projects/1/tags/'.rawurlencode('a?b'))->assertOk()->json())
        ->toBe(['title' => 'Odd']);
});
