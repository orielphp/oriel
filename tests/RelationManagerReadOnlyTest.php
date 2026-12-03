<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Entries\TextEntry;

/*
 * The shared read only switch, v5's RelationManager::isReadOnly(): a read only manager refuses
 * every write route (403, after the parent resolves) and draws none of its write actions nor a
 * reorder. The matrix runs every write route of both relationship families and the soft delete
 * family with the switch on, and again with it off as the positive control.
 */
class RoProject extends Model
{
    protected $table = 'ro_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<RoTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(RoTask::class, 'project_id');
    }

    /** @return BelongsToMany<RoTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(RoTag::class, 'ro_project_tag', 'project_id', 'tag_id')->withPivot('sort');
    }
}

class RoTask extends Model
{
    use SoftDeletes;

    protected $table = 'ro_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

class RoTag extends Model
{
    protected $table = 'ro_tags';

    protected $guarded = [];

    public $timestamps = false;
}

class RoRequest extends FormRequest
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

class RoProjectResource extends Resource
{
    protected static ?string $model = RoProject::class;

    protected static ?string $slug = 'ro-projects';

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table->query(RoProject::query())->columns([TextColumn::make('name')]);
    }
}

class RoTasksManager extends RelationManager
{
    public static bool $locked = true;

    protected static string $relationship = 'tasks';

    protected static ?string $storeRequest = RoRequest::class;

    protected static ?string $updateRequest = RoRequest::class;

    protected static ?string $recordTitleAttribute = 'title';

    public static function isReadOnly(): bool
    {
        return static::$locked;
    }

    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')])->reorderable('sort')->reorderUsing('/ro-reorder');
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')]);
    }
}

/** A manager declaring its write factories and a view in table(), as an edit page and a view page share it. */
class RoNotesManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    public static function getSlug(): string
    {
        return 'notes';
    }

    protected static ?string $storeRequest = RoRequest::class;

    protected static ?string $updateRequest = RoRequest::class;

    public function table(Table $table): Table
    {
        $owner = $this->getOwnerRecord();

        return $table->columns([TextColumn::make('title')])
            ->headerActions([static::createAction(RoProjectResource::class, $owner)])
            ->recordActions([
                static::viewAction(RoProjectResource::class, $owner),
                static::editAction(RoProjectResource::class, $owner),
                static::deleteAction(RoProjectResource::class, $owner),
            ]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')]);
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([TextEntry::make('title')]);
    }
}

class RoNotePolicy
{
    public function view(?object $user, RoTask $task): bool
    {
        return $task->title !== 'Live';
    }
}

class RoTagsManager extends RelationManager
{
    protected static string $relationship = 'tags';

    protected static ?string $storeRequest = RoRequest::class;

    protected static ?string $updateRequest = RoRequest::class;

    protected static ?string $recordTitleAttribute = 'title';

    public static function isReadOnly(): bool
    {
        return RoTasksManager::$locked;
    }

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')]);
    }
}

beforeEach(function (): void {
    Schema::create('ro_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('ro_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id')->nullable();
        $table->string('title');
        $table->integer('sort')->default(0);
        $table->softDeletes();
    });
    Schema::create('ro_tags', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
    });
    Schema::create('ro_project_tag', function (Blueprint $table): void {
        $table->foreignId('project_id');
        $table->foreignId('tag_id');
        $table->integer('sort')->default(0);
    });

    RoProject::insert([['id' => 1, 'name' => 'Apollo']]);
    RoTask::insert([
        ['id' => 10, 'project_id' => 1, 'title' => 'Live', 'deleted_at' => null],
        ['id' => 11, 'project_id' => 1, 'title' => 'Trashed', 'deleted_at' => '2026-01-01 00:00:00'],
        ['id' => 12, 'project_id' => null, 'title' => 'Free', 'deleted_at' => null],
    ]);
    RoTag::insert([['id' => 1, 'title' => 'One'], ['id' => 2, 'title' => 'Two']]);
    DB::table('ro_project_tag')->insert(['project_id' => 1, 'tag_id' => 1, 'sort' => 0]);

    Route::get('/ro-projects/{record}/edit', fn (): string => '')->name('ro-projects.edit');
    RoTasksManager::routes(RoProjectResource::class);
    RoTagsManager::routes(RoProjectResource::class);
    RoNotesManager::routes(RoProjectResource::class);
    RoTasksManager::$locked = true;
});

/** @return array<string, array{string, string, array<string, mixed>}> every write route of the three families */
function roWrites(): array
{
    $bulk = ['mode' => 'explicit', 'records' => ['10']];

    return [
        'store' => ['post', '/ro-projects/1/tasks', ['title' => 'New']],
        'update' => ['put', '/ro-projects/1/tasks/10', ['title' => 'Renamed']],
        'destroy' => ['delete', '/ro-projects/1/tasks/10', []],
        'bulk destroy' => ['post', '/ro-projects/1/tasks/bulk-destroy', $bulk],
        'restore' => ['put', '/ro-projects/1/tasks/11/restore', []],
        'force delete' => ['delete', '/ro-projects/1/tasks/11/force', []],
        'bulk restore' => ['put', '/ro-projects/1/tasks/bulk-restore', ['mode' => 'explicit', 'records' => ['11']]],
        'bulk force delete' => ['delete', '/ro-projects/1/tasks/bulk-force-delete', ['mode' => 'explicit', 'records' => ['11']]],
        'associate' => ['post', '/ro-projects/1/tasks/associate', ['recordId' => '12']],
        'dissociate' => ['delete', '/ro-projects/1/tasks/10/dissociate', []],
        'bulk dissociate' => ['post', '/ro-projects/1/tasks/bulk-dissociate', $bulk],
        'attach' => ['post', '/ro-projects/1/tags/attach', ['recordId' => '2']],
        'detach' => ['delete', '/ro-projects/1/tags/1/detach', []],
        'bulk detach' => ['post', '/ro-projects/1/tags/bulk-detach', ['mode' => 'explicit', 'records' => ['1']]],
    ];
}

/** @return array<string, list<string>> */
function roSnapshot(): array
{
    return [
        'tasks' => DB::table('ro_tasks')->orderBy('id')->get()->map(fn ($r): string => json_encode($r))->all(),
        'pivot' => DB::table('ro_project_tag')->get()->map(fn ($r): string => json_encode($r))->all(),
    ];
}

it('refuses every write route 403 with the switch on and writes nothing', function (string $method, string $url, array $payload): void {
    $before = roSnapshot();

    $this->json($method, $url, $payload)->assertForbidden();

    expect(roSnapshot())->toBe($before);
})->with(roWrites());

it('answers every write route as before with the switch off, the positive control', function (string $method, string $url, array $payload): void {
    RoTasksManager::$locked = false;

    $this->json($method, $url, $payload)->assertRedirect();
})->with(roWrites());

it('answers a missing parent 404 before the switch refuses', function (): void {
    $this->post('/ro-projects/99/tasks', ['title' => 'New'])->assertNotFound();
});

it('still answers every read but the pickers with the switch on, and the pickers 403 until it is off', function (): void {
    $this->getJson('/ro-projects/1/tasks/10')->assertOk();
    $this->getJson('/ro-projects/1/tasks/associatable')->assertForbidden();
    $this->getJson('/ro-projects/1/tags/attachable')->assertForbidden();

    RoTasksManager::$locked = false;

    $this->getJson('/ro-projects/1/tasks/associatable')->assertOk();
    $this->getJson('/ro-projects/1/tags/attachable')->assertOk();
});

it('hides every write action factory and keeps them with the switch off', function (): void {
    $project = RoProject::find(1);
    $resource = RoProjectResource::class;
    $built = fn () => [
        RoTasksManager::associateAction($resource, $project),
        RoTasksManager::dissociateAction($resource, $project),
        RoTasksManager::dissociateBulkAction($resource, $project),
        RoTasksManager::restoreAction($resource, $project),
        RoTasksManager::forceDeleteAction($resource, $project),
        RoTasksManager::restoreBulkAction($resource, $project),
        RoTasksManager::forceDeleteBulkAction($resource, $project),
        RoTagsManager::attachAction($resource, $project),
        RoTagsManager::detachAction($resource, $project),
        RoTagsManager::detachBulkAction($resource, $project),
    ];

    // Asked as a table asks a row action, before any row: the soft delete presets read the record.
    foreach ($built() as $action) {
        expect($action->askedPerRow()->isVisible())->toBeFalse();
    }

    RoTasksManager::$locked = false;

    foreach ($built() as $action) {
        expect($action->askedPerRow()->isVisible())->toBeTrue();
    }
});

it('draws no reorder with the switch on and draws it with the switch off', function (): void {
    expect(RoTasksManager::getTable(RoProject::find(1))->isReorderable())->toBeFalse();

    RoTasksManager::$locked = false;

    expect(RoTasksManager::getTable(RoProject::find(1))->isReorderable())->toBeTrue();
});

it('draws no reorder for a render asked read only, though the routes stay writable', function (): void {
    RoTasksManager::$locked = false;

    expect(RoTasksManager::getTable(RoProject::find(1), readOnly: true)->isReorderable())->toBeFalse();

    $this->post('/ro-projects/1/tasks', ['title' => 'New'])->assertRedirect();
});

it('refuses a reorder claim on a read only table, whatever controller carries it', function (): void {
    $request = Request::create('/ro-reorder', 'POST', ['keys' => ['10']]);

    expect(fn () => RoTasksManager::getTable(RoProject::find(1))->validateReorder($request))
        ->toThrow(ValidationException::class);
});

it('draws a manager read only on a view page through ViewRecord::relationTable()', function (): void {
    RoTasksManager::$locked = false;

    $page = new class extends ViewRecord
    {
        public function getRecord(): Model
        {
            return RoProject::find(1);
        }

        public function drawn(): Table
        {
            return $this->relationTable(RoTasksManager::class);
        }
    };

    expect($page->drawn()->isReorderable())->toBeFalse();
});

it('hides the write factories table() declares when drawn read only, as v5\'s view page does, keeping the view (ADR-0160)', function (): void {
    $drawn = static function (bool $readOnly): array {
        $table = RoNotesManager::getTable(RoProject::find(1), readOnly: $readOnly);

        return array_map(static fn (string $key): bool => $table->findRecordAction($key) !== null, ['view' => 'view', 'edit' => 'edit', 'delete' => 'delete']);
    };

    expect($drawn(true))->toBe(['view' => true, 'edit' => false, 'delete' => false])
        ->and($drawn(false))->toBe(['view' => true, 'edit' => true, 'delete' => true]);
});

it('hides viewAction() from a row the view policy denies, the positive control with no policy (ADR-0160)', function (): void {
    $drawn = static fn (string $title): bool => RoNotesManager::getTable(RoProject::find(1))->findRecordAction('view')?->isVisibleForRecord(RoTask::query()->where('title', $title)->sole()) ?? false;

    expect($drawn('Live'))->toBeTrue();

    Gate::policy(RoTask::class, RoNotePolicy::class);

    expect($drawn('Live'))->toBeFalse()
        ->and($drawn('Free'))->toBeTrue();
});
