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
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;

/**
 * The owner record: every instance Oriel builds of a manager carries the record it hangs from, so
 * table() and form() read it through getOwnerRecord() as v5's do. The manager below touches the
 * owner in both, so a path that builds an instance without one fails loudly where it is built.
 */
class OwProject extends Model
{
    protected $table = 'ow_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<OwTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(OwTask::class, 'project_id');
    }
}

class OwTask extends Model
{
    protected $table = 'ow_tasks';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasOne<OwProfile, $this> */
    public function profile(): HasOne
    {
        return $this->hasOne(OwProfile::class, 'task_id');
    }
}

class OwProfile extends Model
{
    protected $table = 'ow_profiles';

    protected $guarded = [];

    public $timestamps = false;
}

class OwRequest extends FormRequest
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

class OwProjectResource extends Resource
{
    protected static ?string $model = OwProject::class;

    protected static ?string $slug = 'ow-projects';

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table->query(OwProject::query())->columns([TextColumn::make('name')]);
    }
}

class OwTasksRelationManager extends RelationManager
{
    /** @var list<array{string, int|string}> */
    public static array $seen = [];

    protected static string $relationship = 'tasks';

    protected static ?string $storeRequest = OwRequest::class;

    protected static ?string $updateRequest = OwRequest::class;

    public function table(Table $table): Table
    {
        static::$seen[] = ['table', $this->getOwnerRecord()->getKey()];

        return $table->columns([TextColumn::make('title')]);
    }

    public function form(Form $form): Form
    {
        static::$seen[] = ['form', $this->getOwnerRecord()->getKey()];

        return $form->schema([TextInput::make('title'), Section::make('Profile')->relationship('profile')->schema([TextInput::make('bio')])]);
    }
}

beforeEach(function (): void {
    Schema::create('ow_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('ow_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id')->nullable();
        $table->string('title');
    });

    Schema::create('ow_profiles', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('task_id');
        $table->string('bio')->nullable();
    });

    OwProject::insert([['id' => 1, 'name' => 'Apollo'], ['id' => 2, 'name' => 'Zephyr']]);
    OwTask::insert([['id' => 10, 'project_id' => 1, 'title' => 'Ours'], ['id' => 20, 'project_id' => 2, 'title' => 'Theirs']]);

    Route::get('/ow-projects/{record}/edit', fn (): string => '')->name('ow-projects.edit');
    OwTasksRelationManager::routes(OwProjectResource::class);
    OwTasksRelationManager::$seen = [];
});

/** @return list<Component> */
function owModalFields(): array
{
    return [TextInput::make('title'), Section::make('Profile')->relationship('profile')->schema([TextInput::make('bio')])];
}

/** @return array<string, array{Closure, list<string>}> every path that builds a manager instance, and the instance methods it must reach */
function owPaths(): array
{
    return [
        'getTable' => [fn () => OwTasksRelationManager::getTable(OwProject::find(2)), ['table']],
        'relationshipForm' => [fn () => OwTasksRelationManager::relationshipForm(owner: OwProject::find(2)), ['form']],
        'store' => [fn ($t) => $t->post('/ow-projects/2/tasks', ['title' => 'New'])->assertRedirect(), ['form']],
        'update' => [fn ($t) => $t->put('/ow-projects/2/tasks/20', ['title' => 'Renamed'])->assertRedirect(), ['form']],
        'show (the prefill read)' => [fn ($t) => $t->getJson('/ow-projects/2/tasks/20')->assertOk(), ['form']],
        'the options route' => [fn ($t) => $t->getJson('/ow-projects/2/tasks/options/title')->assertNotFound(), ['table', 'form']],
        'bulk destroy' => [fn ($t) => $t->post('/ow-projects/2/tasks/bulk-destroy', ['mode' => 'explicit', 'records' => ['20']])->assertRedirect(), ['table']],
        'export' => [fn ($t) => $t->post('/ow-projects/2/tasks/export/export')->status(), ['table']],
        'import example' => [fn ($t) => $t->get('/ow-projects/2/tasks/import/import/example')->status(), ['table']],
        'a modal built against the store route' => [fn () => Action::make('New')->action('/ow-projects/2/tasks')->schema(owModalFields())->toNode(), ['form']],
        'a modal built against the update route' => [fn () => Action::make('Edit')->action('/ow-projects/2/tasks/20')->method('put')->schema(owModalFields())->toNode(), ['form']],
    ];
}

it('hands the owner to table() and form() on every path that builds a manager', function (Closure $path, array $reaches): void {
    $path($this);

    $methods = array_column(OwTasksRelationManager::$seen, 0);
    $owners = array_unique(array_column(OwTasksRelationManager::$seen, 1));

    foreach ($reaches as $method) {
        expect($methods)->toContain($method);
    }

    expect(array_values($owners))->toBe([2]);
})->with(owPaths());

it('hands the owner a modal built against a manager route resolves lazily, and only when asked', function (): void {
    Action::make('New')->action('/ow-projects/2/tasks')->schema(owModalFields())->toNode();

    expect(OwTasksRelationManager::$seen)->not->toBe([])
        ->and(array_unique(array_column(OwTasksRelationManager::$seen, 1)))->toBe([2]);
});

it('answers each owner its own record, so the owner is the route parent and not a default', function (): void {
    OwTasksRelationManager::getTable(OwProject::find(1));
    OwTasksRelationManager::getTable(OwProject::find(2));

    expect(array_column(OwTasksRelationManager::$seen, 1))->toBe([1, 2]);
});

it('throws a clear LogicException when an instance was built with no owner', function (): void {
    expect(fn () => (new OwTasksRelationManager)->getOwnerRecord())
        ->toThrow(LogicException::class, 'built with no owner record');
});

it('refuses to hand out an owner that was never resolved, rather than a null', function (): void {
    expect(fn () => OwTasksRelationManager::relationshipForm())->toThrow(LogicException::class);
});
