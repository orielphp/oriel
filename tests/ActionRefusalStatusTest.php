<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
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

beforeEach(function (): void {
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
