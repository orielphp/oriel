<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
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

class SoProject extends Model
{
    protected $table = 'so_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<SoTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(SoTask::class, 'project_id');
    }
}

class SoTask extends Model
{
    protected $table = 'so_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

class SoRequest extends FormRequest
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

class SoProjectResource extends Resource
{
    protected static ?string $model = SoProject::class;

    protected static ?string $slug = 'so-projects';

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table->query(SoProject::query())->columns([TextColumn::make('name')]);
    }
}

class SoTasksRelationManager extends RelationManager
{
    public static bool $explode = false;

    protected static string $relationship = 'tasks';

    protected static ?string $storeRequest = SoRequest::class;

    protected static ?string $updateRequest = SoRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')]);
    }

    public static function mutateFormDataBeforeCreate(array $data): array
    {
        $data['title'] .= ' @create-owner-'.static::writeOwner()->getKey();

        return $data;
    }

    public static function mutateFormDataBeforeSave(array $data): array
    {
        if (static::$explode) {
            throw new RuntimeException('boom');
        }

        $data['title'] .= ' @save-owner-'.static::writeOwner()->getKey();

        return $data;
    }

    public static function handleRecordUpdate(Model $record, array $data): Model
    {
        $data['title'] .= ' @update-owner-'.static::writeOwner()->getKey();

        return parent::handleRecordUpdate($record, $data);
    }
}

beforeEach(function (): void {
    Schema::create('so_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('so_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id')->nullable();
        $table->string('title');
    });

    SoProject::insert([['id' => 1, 'name' => 'Apollo'], ['id' => 2, 'name' => 'Zephyr']]);
    SoTask::insert([['id' => 10, 'project_id' => 1, 'title' => 'Ours'], ['id' => 20, 'project_id' => 2, 'title' => 'Theirs']]);

    Route::get('/so-projects/{record}/edit', fn (): string => '')->name('so-projects.edit');
    SoTasksRelationManager::routes(SoProjectResource::class);
    SoTasksRelationManager::$explode = false;
});

it('reads the owner inside the static create hook, the owner the route named', function (): void {
    $this->post('/so-projects/2/tasks', ['title' => 'New'])->assertRedirect();

    expect(SoTask::where('project_id', 2)->pluck('title')->all())->toContain('New @create-owner-2');
});

it('reads the owner inside the static save and update hooks', function (): void {
    $this->put('/so-projects/2/tasks/20', ['title' => 'Renamed'])->assertRedirect();

    expect(SoTask::find(20)->title)->toBe('Renamed @save-owner-2 @update-owner-2');
});

it('answers each request its own owner', function (): void {
    $this->post('/so-projects/1/tasks', ['title' => 'A'])->assertRedirect();
    $this->post('/so-projects/2/tasks', ['title' => 'B'])->assertRedirect();

    expect(SoTask::pluck('title')->all())->toContain('A @create-owner-1', 'B @create-owner-2');
});

it('throws with its grounds when read outside a request', function (): void {
    expect(fn () => SoTasksRelationManager::writeOwner())
        ->toThrow(LogicException::class, 'only readable while a request is writing');
});

it('clears the owner when the write finishes', function (): void {
    $this->post('/so-projects/2/tasks', ['title' => 'New'])->assertRedirect();

    expect(fn () => SoTasksRelationManager::writeOwner())->toThrow(LogicException::class);
});

it('clears the owner when a hook throws, so the next request cannot read the last one', function (): void {
    SoTasksRelationManager::$explode = true;

    $this->withoutExceptionHandling();

    expect(fn () => $this->put('/so-projects/2/tasks/20', ['title' => 'Renamed']))->toThrow(RuntimeException::class, 'boom');
    expect(fn () => SoTasksRelationManager::writeOwner())->toThrow(LogicException::class);
});
