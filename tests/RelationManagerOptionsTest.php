<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\RelationManagers\RelationManagerController;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/**
 * A relation manager's own form searches through the manager's parent-scoped options route, with
 * the resource options route's refusals: the parent resolves through the resource, a child through
 * the parent, and a row action declared in table() keeps its visibility gate.
 */
class RmoProject extends Model
{
    protected $table = 'rmo_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<RmoTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(RmoTask::class, 'project_id');
    }

    /**
     * The same rows under a manager whose routes exist without its routes() having run, as a
     * cached route file presents them.
     *
     * @return HasMany<RmoTask, $this>
     */
    public function errands(): HasMany
    {
        return $this->hasMany(RmoTask::class, 'project_id');
    }

    /**
     * The same rows under a second manager, whose row modal reads its record.
     *
     * @return HasMany<RmoTask, $this>
     */
    public function chores(): HasMany
    {
        return $this->hasMany(RmoTask::class, 'project_id');
    }
}

class RmoTask extends Model
{
    protected $table = 'rmo_tasks';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<RmoPerson, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(RmoPerson::class, 'assignee_id');
    }
}

class RmoPerson extends Model
{
    protected $table = 'rmo_people';

    protected $guarded = [];

    public $timestamps = false;
}

class RmoProjectResource extends Resource
{
    protected static ?string $model = RmoProject::class;

    protected static ?string $slug = 'rmo-projects';

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table->query(RmoProject::query())->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => parent::getPages()['index']];
    }
}

class RmoTasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $storeRequest = RmoTaskRequest::class;

    protected static ?string $updateRequest = RmoTaskRequest::class;

    public function table(Table $table): Table
    {
        $blind = fn (): Select => Select::make('owner')->searchable()->getSearchResultsUsing(fn (string $search): array => ['rec' => 'row action']);

        return $table->columns([TextColumn::make('title')])->recordActions([
            Action::make('Rename')
                ->key('rename')
                ->action('/rmo/rename/{key}')
                ->hiddenForRecord(fn (RmoTask $record): bool => $record->getAttribute('title') === 'Secret')
                ->schema([$blind()]),
            Action::make('Audit')
                ->key('audit')
                ->action('/rmo/audit/{key}')
                ->hidden()
                ->schema([$blind()]),
            Action::make('Vault')
                ->key('vault')
                ->action('/rmo/vault/{key}')
                ->hidden()
                ->schema([Select::make('secret')->searchable()->getSearchResultsUsing(fn (string $search): array => ['s' => 'SECRET'])]),
        ])->toolbarActions([
            Action::make('Hidden tool')
                ->action('/rmo/tool')
                ->hidden()
                ->schema([Select::make('tool_secret')->searchable()->getSearchResultsUsing(fn (string $search): array => ['s' => 'TOOL SECRET'])]),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form->schema(static::fields());
    }

    /** @return list<mixed> */
    public static function fields(): array
    {
        return [
            TextInput::make('title'),
            self::owner(),
            Select::make('assignee_id')->relationship('assignee', 'name')->searchable(),
        ];
    }

    public static function owner(): Select
    {
        return Select::make('owner')->searchable()->getSearchResultsUsing(
            fn (string $search, ?RmoTask $record): array => ['rec' => $record === null ? 'none' : (string) $record->getAttribute('title')],
        );
    }

    /** The editable variant, its create and edit modals declared outside table() as an app does. */
    public static function editableTable(RmoProject $parent): Table
    {
        return static::getTable($parent)->recordActions([])->toolbarActions([
            Action::make('New task')->action(static::getUrl(RmoProjectResource::class, 'store', $parent))->schema(static::fields()),
        ]);
    }
}

class RmoChoresRelationManager extends RelationManager
{
    protected static string $relationship = 'chores';

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $storeRequest = RmoTaskRequest::class;

    protected static ?string $updateRequest = RmoTaskRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')])->recordActions([
            Action::make('Rename')->key('rename')->action('/rmo/chores/{key}')->schema([RmoTasksRelationManager::owner()]),
        ]);
    }
}

/** A header action's modal of its own, as v5's headerActions() draw one (ADR-0160). */
class RmoDutiesRelationManager extends RelationManager
{
    protected static string $relationship = 'chores';

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $storeRequest = RmoTaskRequest::class;

    protected static ?string $updateRequest = RmoTaskRequest::class;

    public static function getSlug(): string
    {
        return 'duties';
    }

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')])->headerActions([
            Action::make('Plan')->action('/rmo/plan')->schema([
                Select::make('stage')->searchable()->getSearchResultsUsing(fn (string $search): array => ['s' => 'Stage '.$search]),
            ]),
            Action::make('Hidden plan')->action('/rmo/hidden-plan')->hidden()->schema([
                Select::make('hidden_stage')->searchable()->getSearchResultsUsing(fn (string $search): array => ['s' => 'SECRET']),
            ]),
        ]);
    }
}

class RmoErrandsRelationManager extends RelationManager
{
    protected static string $relationship = 'errands';

    protected static ?string $recordTitleAttribute = 'title';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')])->toolbarActions([
            Action::make('New errand')->action('/rmo/errands')->schema([RmoTasksRelationManager::owner()]),
        ]);
    }
}

class RmoTaskRequest extends FormRequest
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

beforeEach(function (): void {
    Schema::create('rmo_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    Schema::create('rmo_people', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    Schema::create('rmo_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id')->nullable();
        $table->foreignId('assignee_id')->nullable();
        $table->string('title');
    });

    RmoProject::insert([['id' => 1, 'name' => 'Apollo'], ['id' => 2, 'name' => 'Zephyr']]);
    RmoPerson::insert([['id' => 7, 'name' => 'Grace'], ['id' => 8, 'name' => 'Linus']]);
    RmoTask::insert([
        ['id' => 10, 'project_id' => 1, 'title' => 'Ours'],
        ['id' => 11, 'project_id' => 1, 'title' => 'Secret'],
        ['id' => 20, 'project_id' => 2, 'title' => 'Theirs'],
    ]);

    RmoProjectResource::routes();
    RmoTasksRelationManager::routes(RmoProjectResource::class);
    RmoChoresRelationManager::routes(RmoProjectResource::class);
    RmoDutiesRelationManager::routes(RmoProjectResource::class);
});

it('points a manager form\'s async selects at the manager\'s own options route on the parent, including modals declared outside table()', function (): void {
    $fields = array_column(RmoTasksRelationManager::editableTable(RmoProject::findOrFail(1))->toNode()['props']['toolbarActions'][0]['children'], 'props');

    expect(array_column($fields, 'optionsUrl', 'name'))->toBe([
        'owner' => '/rmo-projects/1/tasks/options/owner',
        'assignee_id' => '/rmo-projects/1/tasks/options/assignee_id',
    ]);
});

it('refuses to draw a manager row action that hides per row and reads its record when no Page serves the table', function (): void {
    $table = RmoTasksRelationManager::getTable(RmoProject::findOrFail(1));

    expect(fn () => $table->toNode())->toThrow(LogicException::class, 'fetched from the Page that serves its table');
});

it('answers the create form\'s search with no record, and the edit form\'s with its child resolved through the parent', function (): void {
    $this->getJson('/rmo-projects/1/tasks/options/owner?search=a')
        ->assertOk()
        ->assertExactJson([['value' => 'rec', 'label' => 'none']]);

    $this->getJson('/rmo-projects/1/tasks/options/owner?search=a&row=10')
        ->assertOk()
        ->assertExactJson([['value' => 'rec', 'label' => 'Ours']]);
});

it('404s a child of another parent and a forged child, beside the parent\'s own child that answers', function (): void {
    $this->getJson('/rmo-projects/1/tasks/options/owner?search=a&row=20')->assertNotFound();
    $this->getJson('/rmo-projects/1/tasks/options/owner?search=a&row=999')->assertNotFound();

    $this->getJson('/rmo-projects/2/tasks/options/owner?search=a&row=20')
        ->assertOk()
        ->assertExactJson([['value' => 'rec', 'label' => 'Theirs']]);
});

it('404s a forged parent, beside a real one that answers', function (): void {
    $this->getJson('/rmo-projects/999/tasks/options/owner?search=a')->assertNotFound();
    $this->getJson('/rmo-projects/2/tasks/options/owner?search=a')->assertOk();
});

it('404s an unknown field and a field with no async surface', function (): void {
    $this->getJson('/rmo-projects/1/tasks/options/nope?search=a')->assertNotFound();
    $this->getJson('/rmo-projects/1/tasks/options/title?search=a')->assertNotFound();
});

it('answers a searchable relationship select in the manager\'s form from the related model', function (): void {
    $this->getJson('/rmo-projects/1/tasks/options/assignee_id?search=gra')
        ->assertOk()
        ->assertExactJson([['value' => 7, 'label' => 'Grace']]);
});

it('keeps a table()-declared row action\'s gates: visible for the row answers, hidden for the row or hidden outright 404s', function (): void {
    $this->getJson('/rmo-projects/1/tasks/options/owner?search=a&action=rename&row=10')
        ->assertOk()
        ->assertExactJson([['value' => 'rec', 'label' => 'row action']]);

    // The form declares the same field name, so answering either of these would mean the form
    // path had stood in for a row action the table refuses.
    $this->getJson('/rmo-projects/1/tasks/options/owner?search=a&action=rename&row=11')->assertNotFound();
    $this->getJson('/rmo-projects/1/tasks/options/owner?search=a&action=audit&row=10')->assertNotFound();
    $this->getJson('/rmo-projects/1/tasks/options/owner?search=a&action=rename&row=20')->assertNotFound();
});

it('hands a table()-declared row action\'s search its row, resolved through the parent', function (): void {
    $this->getJson('/rmo-projects/1/chores/options/owner?search=a&action=rename&row=10')
        ->assertOk()
        ->assertExactJson([['value' => 'rec', 'label' => 'Ours']]);

    $this->getJson('/rmo-projects/1/chores/options/owner?search=a&action=rename&row=20')->assertNotFound();
});

it('searches a row modal declared outside table() through the manager\'s form, against the row the parent owns', function (): void {
    $this->getJson('/rmo-projects/1/tasks/options/owner?search=a&action=edit-task&row=10')
        ->assertOk()
        ->assertExactJson([['value' => 'rec', 'label' => 'Ours']]);

    $this->getJson('/rmo-projects/1/tasks/options/owner?search=a&action=edit-task&row=20')->assertNotFound();
});

it('404s a select inside a hidden row or toolbar action, with or without an action named', function (): void {
    $this->getJson('/rmo-projects/1/tasks/options/secret?search=a')->assertNotFound();
    $this->getJson('/rmo-projects/1/tasks/options/secret?search=a&action=nope&row=10')->assertNotFound();
    $this->getJson('/rmo-projects/1/tasks/options/tool_secret?search=a')->assertNotFound();

    // The positive control: the form's own field still answers.
    $this->getJson('/rmo-projects/1/tasks/options/owner?search=a')->assertOk();
});

it('points the table at its options route when its routes exist without routes() having run, as a route cache presents them', function (): void {
    Route::get('rmo-projects/{record}/errands/options/{field}', [RelationManagerController::class, 'options'])
        ->name('rmo-projects.errands.options')
        ->defaults('relationManager', RmoErrandsRelationManager::class)
        ->defaults('resource', RmoProjectResource::class);
    Route::getRoutes()->refreshNameLookups();

    $fields = array_column(RmoErrandsRelationManager::getTable(RmoProject::findOrFail(1))->toNode()['props']['toolbarActions'][0]['children'], 'props');

    expect(array_column($fields, 'optionsUrl', 'name'))->toBe(['owner' => '/rmo-projects/1/errands/options/owner']);
});

it('points a header action modal\'s own async select at the manager\'s options route and answers it, a hidden one 404ing (ADR-0160)', function (): void {
    $header = RmoDutiesRelationManager::getTable(RmoProject::findOrFail(1))->toNode()['props']['headerActions'][0];

    expect($header['children'][0]['props']['optionsUrl'])->toBe('/rmo-projects/1/duties/options/stage');

    $this->getJson('/rmo-projects/1/duties/options/stage?search=a')
        ->assertOk()
        ->assertExactJson([['value' => 's', 'label' => 'Stage a']]);

    $this->getJson('/rmo-projects/1/duties/options/hidden_stage?search=a')->assertNotFound();
});
