<?php

declare(strict_types=1);

use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\TrashedFilter;

class ArsProject extends Model
{
    protected $table = 'ars_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<ArsTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(ArsTask::class, 'project_id');
    }

    /** @return HasMany<ArsNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(ArsNote::class, 'project_id');
    }

    /** @return BelongsToMany<ArsTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(ArsTag::class, 'ars_project_tag', 'project_id', 'tag_id');
    }
}

class ArsNote extends Model
{
    use SoftDeletes;

    protected $table = 'ars_notes';

    protected $guarded = [];

    public $timestamps = false;
}

class ArsTag extends Model
{
    protected $table = 'ars_tags';

    protected $guarded = [];

    public $timestamps = false;
}

class ArsTask extends Model
{
    protected $table = 'ars_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

class ArsFlag
{
    /** ok, hidden (visible(false)), deny (authorize() closure) or policy (authorize() naming an ability the Gate refuses). */
    public static string $mode = 'ok';

    /** @var list<string> */
    public static array $ran = [];
}

class ArsRequest extends FormRequest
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

function arsGate(Action $action): Action
{
    return match (ArsFlag::$mode) {
        'hidden' => $action->visible(false),
        'deny' => $action->authorize(fn (): bool => false),
        'policy' => $action->authorize('ars-refused'),
        default => $action,
    };
}

class ArsProjectResource extends Resource
{
    protected static ?string $model = ArsProject::class;

    protected static ?string $slug = 'ars-projects';

    protected static ?string $updateRequest = ArsRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(ArsProject::query())->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => ArsList::class, 'edit' => ArsEdit::class, 'view' => ArsView::class];
    }
}

class ArsList extends ListRecords
{
    protected function getHeaderActions(): array
    {
        return [arsGate(Action::make('Poke')->key('poke')->action(function (): void {
            ArsFlag::$ran[] = 'list poke';
        }))];
    }
}

class ArsEdit extends EditRecord
{
    protected function getHeaderActions(): array
    {
        return [arsGate(Action::make('Poke')->key('poke')->action(function (): void {
            ArsFlag::$ran[] = 'poke';
        }))];
    }

    protected function content(): array
    {
        return [...parent::content(), Region::make('tasks')];
    }

    protected function regions(): array
    {
        return ['tasks' => fn (): array => [ArsTasksManager::getTable($this->getRecord())]];
    }
}

class ArsView extends ViewRecord
{
    protected function getHeaderActions(): array
    {
        return [arsGate(Action::make('Poke')->key('poke')->action(function (): void {
            ArsFlag::$ran[] = 'poke';
        }))];
    }
}

class ArsTasksManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $storeRequest = ArsRequest::class;

    protected static ?string $updateRequest = ArsRequest::class;

    public function table(Table $table): Table
    {
        $owned = static::for($this->getOwnerRecord());

        return $table->columns([TextColumn::make('title')])
            ->headerActions([arsGate($owned->createAction())])
            ->recordActions([arsGate($owned->editAction()), arsGate($owned->deleteAction())])
            ->toolbarActions([arsGate($owned->deleteBulkAction())]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')]);
    }
}

/** A soft deleting has many manager: the link and soft delete families' bulk routes. */
class ArsNotesManager extends RelationManager
{
    protected static string $relationship = 'notes';

    protected static ?string $recordTitleAttribute = 'title';

    public function table(Table $table): Table
    {
        $owned = static::for($this->getOwnerRecord());

        return $table->columns([TextColumn::make('title')])
            ->filters([TrashedFilter::make()])
            ->headerActions([arsGate($owned->associateAction())])
            ->toolbarActions([arsGate($owned->dissociateBulkAction()), arsGate($owned->restoreBulkAction()), arsGate($owned->forceDeleteBulkAction())]);
    }

    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }
}

/** A pivot manager: the attach family. */
class ArsTagsManager extends RelationManager
{
    protected static string $relationship = 'tags';

    protected static ?string $recordTitleAttribute = 'title';

    public function table(Table $table): Table
    {
        $owned = static::for($this->getOwnerRecord());

        return $table->columns([TextColumn::make('title')])
            ->headerActions([arsGate($owned->attachAction())])
            ->toolbarActions([arsGate($owned->detachBulkAction())]);
    }
}

beforeEach(function (): void {
    Schema::create('ars_notes', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id')->nullable();
        $table->string('title');
        $table->softDeletes();
    });
    Schema::create('ars_tags', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
    });
    Schema::create('ars_project_tag', function (Blueprint $table): void {
        $table->foreignId('project_id');
        $table->foreignId('tag_id');
    });
    ArsNote::insert([['id' => 1, 'project_id' => 1, 'title' => 'Kept', 'deleted_at' => null], ['id' => 2, 'project_id' => 1, 'title' => 'Trashed', 'deleted_at' => now()], ['id' => 3, 'project_id' => null, 'title' => 'Unowned', 'deleted_at' => null]]);
    ArsTag::insert([['id' => 1, 'title' => 'Attached'], ['id' => 2, 'title' => 'Free']]);
    DB::table('ars_project_tag')->insert(['project_id' => 1, 'tag_id' => 1]);
    ArsNotesManager::routes(ArsProjectResource::class, except: ['store', 'update', 'destroy', 'bulkDestroy']);
    ArsTagsManager::routes(ArsProjectResource::class, except: ['store', 'update', 'destroy', 'bulkDestroy']);

    Schema::create('ars_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('ars_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('title');
    });
    ArsProject::insert([['id' => 1, 'name' => 'Apollo']]);
    ArsTask::insert([['id' => 10, 'project_id' => 1, 'title' => 'Ship'], ['id' => 11, 'project_id' => 1, 'title' => 'Other']]);
    ArsProjectResource::routes();
    ArsTasksManager::routes(ArsProjectResource::class);
    ArsFlag::$mode = 'ok';
    ArsFlag::$ran = [];
    Gate::define('ars-refused', fn (): bool => false);
});

/** What each endpoint kind answers for one action whose authorize() refuses (D10): 403, never the 404 of an undrawn one. */
it('answers 403 for a header action authorize() refuses, whatever asks it, and runs nothing', function (string $mode, string $url): void {
    ArsFlag::$mode = $mode;

    $this->post($url)->assertForbidden();

    expect(ArsFlag::$ran)->toBe([]);
})->with(['closure' => 'deny', 'policy' => 'policy'])->with([
    'a record edit page' => '/ars-projects/1/edit/_oriel/call/poke',
    'a record view page' => '/ars-projects/1/_oriel/call/poke',
    'a list page' => '/ars-projects/_oriel/call/poke',
]);

it('answers 403 for a header action whose policy asked for its own status, as authorize() is a boolean there (D14)', function (string $url): void {
    ArsFlag::$mode = 'policy';
    Gate::define('ars-refused', fn (): Response => Response::denyAsNotFound('Hidden.'));

    $this->post($url)->assertForbidden();

    expect(ArsFlag::$ran)->toBe([]);
})->with([
    'a record edit page' => '/ars-projects/1/edit/_oriel/call/poke',
    'a list page' => '/ars-projects/_oriel/call/poke',
]);

it('keeps 404 for a header action hidden(), and runs one it allows', function (string $url, string $ran): void {
    ArsFlag::$mode = 'hidden';
    $this->post($url)->assertNotFound();

    ArsFlag::$mode = 'ok';
    $this->post($url)->assertRedirect();

    expect(ArsFlag::$ran)->toBe([$ran]);
})->with([
    'a record edit page' => ['/ars-projects/1/edit/_oriel/call/poke', 'poke'],
    'a record view page' => ['/ars-projects/1/_oriel/call/poke', 'poke'],
    'a list page' => ['/ars-projects/_oriel/call/poke', 'list poke'],
]);

it('answers 403 and writes nothing for a relation manager header or bulk write its action\'s authorize() refuses', function (string $mode, string $method, string $url, array $body): void {
    ArsFlag::$mode = $mode;

    $this->json($method, $url, $body)->assertForbidden();

    expect(ArsTask::query()->pluck('title')->all())->toBe(['Ship', 'Other']);
})->with(['closure' => 'deny', 'policy' => 'policy'])->with([
    'create' => ['post', '/ars-projects/1/tasks', ['title' => 'Forged']],
    'bulk delete' => ['post', '/ars-projects/1/tasks/bulk-destroy', ['mode' => 'explicit', 'records' => ['10']]],
]);

it('writes the relation manager header and bulk writes its actions allow, and a row write refused for its row stays 403', function (): void {
    $this->post('/ars-projects/1/tasks', ['title' => 'Made'])->assertRedirect();
    $this->post('/ars-projects/1/tasks/bulk-destroy', ['mode' => 'explicit', 'records' => ['10']])->assertRedirect();

    expect(ArsTask::query()->pluck('title')->all())->toBe(['Other', 'Made']);

    ArsFlag::$mode = 'deny';
    $this->put('/ars-projects/1/tasks/11', ['title' => 'Forged'])->assertForbidden();
    $this->delete('/ars-projects/1/tasks/11')->assertForbidden();

    expect(ArsTask::query()->pluck('title')->all())->toBe(['Other', 'Made']);
});

/** The link and soft delete families: attach, bulk detach, associate, bulk dissociate, bulk restore, bulk force delete (D10). */
dataset('arsLinkWrites', [
    'attach' => ['post', '/ars-projects/1/tags/attach', ['recordId' => 2]],
    'bulk detach' => ['post', '/ars-projects/1/tags/bulk-detach', ['mode' => 'explicit', 'records' => ['1']]],
    'associate' => ['post', '/ars-projects/1/notes/associate', ['recordId' => 3]],
    'bulk dissociate' => ['post', '/ars-projects/1/notes/bulk-dissociate', ['mode' => 'explicit', 'records' => ['1']]],
    'bulk restore' => ['put', '/ars-projects/1/notes/bulk-restore?notes[filter][trashed][value]=0', ['mode' => 'explicit', 'records' => ['2']]],
    'bulk force delete' => ['delete', '/ars-projects/1/notes/bulk-force-delete?notes[filter][trashed][value]=0', ['mode' => 'explicit', 'records' => ['2']]],
]);

function arsLinkState(): array
{
    return [
        'tags' => DB::table('ars_project_tag')->pluck('tag_id')->all(),
        'notes' => ArsNote::withTrashed()->orderBy('id')->get()->map(fn (ArsNote $n): array => [$n->id, $n->project_id, $n->deleted_at !== null])->all(),
    ];
}

it('answers 403 and changes nothing for a link or soft delete write its action\'s authorize() refuses', function (string $mode, string $method, string $url, array $body): void {
    $before = arsLinkState();
    ArsFlag::$mode = $mode;

    $this->json($method, $url, $body)->assertForbidden();

    expect(arsLinkState())->toBe($before);
})->with(['closure' => 'deny', 'policy' => 'policy'])->with('arsLinkWrites');

it('lets the link and soft delete writes its actions allow change the rows', function (string $method, string $url, array $body): void {
    $before = arsLinkState();

    $this->json($method, $url, $body)->assertRedirect();

    expect(arsLinkState())->not->toBe($before);
})->with('arsLinkWrites');
