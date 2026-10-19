<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\ForceDeleteAction;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\RecordNavigation;
use Oriel\Oriel\Schema\Components\RestoreAction;
use Oriel\Oriel\Schema\Components\Table;

/*
 * The resources slice of the 2026-10-19 API review: free wins 6 to 14.
 */
class ArrProject extends Model
{
    protected $table = 'arr_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<ArrTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(ArrTask::class, 'project_id');
    }

    /** @return BelongsToMany<ArrTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(ArrTag::class, 'arr_project_tag', 'project_id', 'tag_id');
    }
}

class ArrTask extends Model
{
    protected $table = 'arr_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

class ArrTag extends Model
{
    protected $table = 'arr_tags';

    protected $guarded = [];

    public $timestamps = false;
}

class ArrRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['required']];
    }
}

/** Declares no form() and no table source. */
class ArrProjectResource extends Resource
{
    protected static ?string $model = ArrProject::class;

    protected static ?string $storeRequest = ArrRequest::class;

    protected static ?string $updateRequest = ArrRequest::class;

    public static function getPages(): array
    {
        return ['index' => ListRecords::class, 'view' => ArrViewProject::class, 'edit' => ArrEditProject::class];
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')])->defaultSort('name');
    }
}

class ArrRecordsResource extends Resource
{
    protected static ?string $model = ArrProject::class;

    protected static ?string $slug = 'arr-records';

    public static function getPages(): array
    {
        return ['index' => ListRecords::class];
    }

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->records([['_key' => '1', 'name' => 'Static']])->columns([TextColumn::make('name')]);
    }
}

class ArrAuthoredRecordsResource extends ArrRecordsResource
{
    public static function authorForm(Form $form): Form
    {
        throw new LogicException('authorForm() ran');
    }
}

class ArrViewProject extends ViewRecord
{
    protected function content(): array
    {
        return [$this->recordNavigation()];
    }
}

class ArrEditProject extends EditRecord
{
    protected function content(): array
    {
        return [$this->recordNavigation()];
    }
}

/** Attach only: names neither form request. */
class ArrTagsManager extends RelationManager
{
    protected static string $relationship = 'tags';

    protected static ?string $recordTitleAttribute = 'name';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

class ArrTasksManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $recordLabel = 'chore';

    protected static ?string $storeRequest = ArrRequest::class;

    protected static ?string $updateRequest = ArrRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }

    public static function modifyRecordSelectOptionsQuery(Builder $query, string $search): Builder
    {
        return $query->where('name', '!=', 'Hidden');
    }
}

/** Overrides only the old name, which still scopes the picker. */
class ArrLegacyTasksManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $recordLabel = 'chore';

    protected static ?string $modelLabel = 'job';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }

    public static function modifyPickerQuery(Builder $query, string $search): Builder
    {
        return $query->where('name', '!=', 'Legacy');
    }
}

class ArrForcedSearchResource extends ArrProjectResource
{
    protected static ?string $slug = 'arr-forced';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?bool $isGlobalSearchForcedCaseInsensitive = true;
}

class ArrDefaultSearchResource extends ArrForcedSearchResource
{
    protected static ?string $slug = 'arr-default';

    protected static ?bool $isGlobalSearchForcedCaseInsensitive = null;
}

/** @return list<string> */
function arrRouteNames(string $prefix): array
{
    Route::getRoutes()->refreshNameLookups();

    return collect(Route::getRoutes()->getRoutes())
        ->map(fn ($route): string => (string) $route->getName())
        ->filter(fn (string $name): bool => str_starts_with($name, $prefix))
        ->values()
        ->all();
}

beforeEach(function (): void {
    Schema::create('arr_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('arr_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id')->nullable();
        $table->string('name');
    });
    Schema::create('arr_tags', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('arr_project_tag', function (Blueprint $table): void {
        $table->foreignId('project_id');
        $table->foreignId('tag_id');
    });

    ArrProjectResource::routes();
});

afterEach(function (): void {
    foreach (['arr_project_tag', 'arr_tags', 'arr_tasks', 'arr_projects'] as $table) {
        Schema::dropIfExists($table);
    }
});

it('leaves store and update out of a manager\'s routes and asks for neither request then', function (): void {
    ArrTagsManager::routes(ArrProjectResource::class, except: ['store', 'update']);

    $names = arrRouteNames('arr-projects.tags.');

    expect($names)->toContain('arr-projects.tags.attach', 'arr-projects.tags.destroy')
        ->and($names)->not->toContain('arr-projects.tags.store')
        ->and($names)->not->toContain('arr-projects.tags.update')
        ->and(fn () => ArrTagsManager::routes(ArrProjectResource::class, except: ['update']))
        ->toThrow(RuntimeException::class, 'must declare $storeRequest');
});

it('builds a row route with the {key} placeholder and the presets pointed at it', function (): void {
    expect(ArrProjectResource::rowRouteUrl('destroy'))->toBe('/arr-projects/{key}')
        ->and(ArrProjectResource::rowRouteUrl('edit'))->toBe('/arr-projects/{key}/edit')
        ->and(ArrProjectResource::deleteAction())->toBeInstanceOf(DeleteAction::class)
        ->and(ArrProjectResource::deleteAction()->toNode()['props']['action'])->toBe('/arr-projects/{key}')
        ->and(ArrProjectResource::restoreAction())->toBeInstanceOf(RestoreAction::class)
        ->and(ArrProjectResource::restoreAction()->toNode()['props']['action'])->toBe('/arr-projects/{key}/restore')
        ->and(ArrProjectResource::forceDeleteAction())->toBeInstanceOf(ForceDeleteAction::class)
        ->and(ArrProjectResource::forceDeleteAction()->toNode()['props']['action'])->toBe('/arr-projects/{key}/force');
});

it('gives a relation manager the delete action it lacked', function (): void {
    ArrTasksManager::routes(ArrProjectResource::class);
    $project = ArrProject::create(['name' => 'Apollo']);

    $props = ArrTasksManager::deleteAction(ArrProjectResource::class, $project)->toNode()['props'];

    expect($props['action'])->toBe("/arr-projects/{$project->id}/tasks/{key}")
        ->and($props['method'])->toBe('delete');
});

it('feeds a resource table that names no source from the model\'s query, and leaves a records() table alone', function (): void {
    ArrProject::create(['name' => 'Apollo']);

    expect(ArrProjectResource::getTable()->getQuery()?->pluck('name')->all())->toBe(['Apollo'])
        ->and(ArrRecordsResource::getTable()->getQuery())->toBeNull();
});

it('takes a resource with no form(), as v5 does', function (): void {
    $form = Form::make();

    expect(ArrProjectResource::form($form))->toBe($form);
});

it('builds the request form through authorForm() and prepareForm()', function (): void {
    expect(ArrRecordsResource::requestForm()->toNode())->toBe(ArrRecordsResource::prepareForm(ArrRecordsResource::authorForm(Form::make()))->toNode())
        ->and(ArrRecordsResource::requestForm()->toNode()['children'][0]['props']['name'])->toBe('name')
        ->and(fn () => ArrAuthoredRecordsResource::requestForm())->toThrow(LogicException::class, 'authorForm() ran');
});

it('scopes the picker through modifyRecordSelectOptionsQuery(), and still through an override of modifyPickerQuery()', function (): void {
    $project = ArrProject::create(['name' => 'Apollo']);

    foreach (['Shown', 'Hidden', 'Legacy'] as $name) {
        ArrTask::create(['name' => $name]);
    }

    expect(array_column(ArrTasksManager::attachableOptions($project, ''), 'label'))->toEqualCanonicalizing(['Shown', 'Legacy'])
        ->and(array_column(ArrLegacyTasksManager::attachableOptions($project, ''), 'label'))->toEqualCanonicalizing(['Shown', 'Hidden']);
});

it('falls back to $recordLabel and lets $modelLabel win', function (): void {
    expect(ArrTasksManager::getModelLabel())->toBe('chore')
        ->and(ArrLegacyTasksManager::getModelLabel())->toBe('job')
        ->and(ArrTagsManager::getModelLabel())->toBe('tag');
});

it('folds case in global search when forced, and follows the driver otherwise', function (): void {
    $sql = static function (string $resource): string {
        DB::enableQueryLog();
        $resource::getGlobalSearchResults('Apo');
        $log = DB::getQueryLog();
        DB::disableQueryLog();
        DB::flushQueryLog();

        return (string) end($log)['query'];
    };

    ArrForcedSearchResource::routes();
    ArrDefaultSearchResource::routes();
    ArrProject::create(['name' => 'APOLLO']);

    expect($sql(ArrForcedSearchResource::class))->toContain('lower(')
        ->and($sql(ArrDefaultSearchResource::class))->not->toContain('lower(')
        ->and(array_map(fn ($result): string => $result->title, ArrForcedSearchResource::getGlobalSearchResults('apo')))->toBe(['APOLLO']);
});

it('takes a model, an int or a string key for record navigation', function (): void {
    ArrProject::create(['name' => 'Alpha']);
    $beta = ArrProject::create(['name' => 'Beta']);
    $position = static fn (Model|int|string $record): mixed => RecordNavigation::make()
        ->table(Table::make('p')->query(ArrProject::query())->columns([TextColumn::make('name')])->defaultSort('name'))
        ->record($record)
        ->url('/p/{key}')
        ->toNode()['props']['position'];

    expect($position($beta))->toBe(2)
        ->and($position($beta->id))->toBe(2)
        ->and($position((string) $beta->id))->toBe(2)
        ->and(fn () => RecordNavigation::make()->record(''))->toThrow(InvalidArgumentException::class, 'needs the current record\'s row key');
});

it('draws recordNavigation() on a record page, each neighbour opening the same page', function (string $page): void {
    $alpha = ArrProject::create(['name' => 'Alpha']);
    $beta = ArrProject::create(['name' => 'Beta']);
    $gamma = ArrProject::create(['name' => 'Gamma']);
    $suffix = $page === 'edit' ? '/edit' : '';

    $node = $this->get("/arr-projects/{$beta->id}{$suffix}", ['X-Inertia' => 'true'])->assertOk()->json('props.envelope.schema.children.0');

    expect($node['type'])->toBe('record-navigation')
        ->and($node['props'])->toMatchArray([
            'position' => 2,
            'total' => 3,
            // The list's default sort rides along, so the next step walks the same order.
            'previousUrl' => "/arr-projects/{$alpha->id}{$suffix}?sort=name",
            'nextUrl' => "/arr-projects/{$gamma->id}{$suffix}?sort=name",
        ]);
})->with(['view', 'edit']);
