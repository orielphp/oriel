<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Http\Concerns\ComposesSchemaValidation;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;

/**
 * The API review's round 2 form decisions: D10's field half, D12, D13, D18 and D25.
 */
class ArfOwner extends Model
{
    protected $table = 'arf_owners';

    protected $guarded = [];

    public $timestamps = false;
}

class ArfProject extends Model
{
    protected $table = 'arf_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<ArfTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(ArfTask::class, 'project_id');
    }

    /** @return BelongsTo<ArfOwner, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(ArfOwner::class, 'owner_id');
    }
}

class ArfTask extends Model
{
    protected $table = 'arf_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function (): void {
    Schema::create('arf_owners', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    Schema::create('arf_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->foreignId('owner_id')->nullable();
    });

    Schema::create('arf_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('title');
        $table->integer('position')->nullable();
    });
});

// ---------------------------------------------------------------------------
// D10: a field may not take a name from Oriel's request keys
// ---------------------------------------------------------------------------

it('refuses a field named with the _oriel_ prefix at make()', function (string $name): void {
    expect(fn () => TextInput::make($name))->toThrow(InvalidArgumentException::class, sprintf('The field name "%s" starts with _oriel_, a prefix Oriel reserves for its own request keys', $name));
})->with(['_oriel_reactive', '_oriel_item.detail', '_oriel_mine']);

it('accepts a name that only resembles the prefix', function (string $name): void {
    expect(TextInput::make($name)->toNode()['props']['name'])->toBe($name);
})->with(['oriel_reactive', '_orielish', 'meta._oriel_x']);

// ---------------------------------------------------------------------------
// D13: a composing request refuses its own attributes() and messages()
// ---------------------------------------------------------------------------

class ArfAttributesRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return Form::make('/x')->schema([TextInput::make('name')->required()]);
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => 'full name'];
    }
}

class ArfMessagesRequest extends FormRequest
{
    use ComposesSchemaValidation;

    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return Form::make('/x')->schema([TextInput::make('name')->required()]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['name.required' => 'Name it.'];
    }
}

class ArfOwnMessagesRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return Form::make('/x')->schema([TextInput::make('name')->required()]);
    }

    /** @return array<string, string> */
    protected function ownAttributes(): array
    {
        return ['name' => 'full name'];
    }

    /** @return array<string, string> */
    protected function ownMessages(): array
    {
        return ['name.required' => 'Name the :attribute.'];
    }
}

it('refuses a composing request that declares its own attributes() or messages()', function (string $request, string $method, string $own): void {
    Route::post('/arf-composed', fn (Request $request): string => 'never');

    expect(fn () => app($request))->toThrow(LogicException::class, sprintf('%s declares its own %s(), which bypasses the composed schema %s silently. Put the request\'s own %s in %s() instead.', $request, $method, $method, $method, $own));
})->with([
    'attributes' => [ArfAttributesRequest::class, 'attributes', 'ownAttributes'],
    'messages' => [ArfMessagesRequest::class, 'messages', 'ownMessages'],
]);

it('composes ownAttributes() and ownMessages() over the derived ones', function (): void {
    Route::post('/arf-own', fn (ArfOwnMessagesRequest $request): array => $request->validated());

    $this->postJson('/arf-own', [])->assertStatus(422)->assertJsonValidationErrors(['name' => 'Name the full name.']);
    $this->postJson('/arf-own', ['name' => 'Ada'])->assertOk()->assertExactJson(['name' => 'Ada']);
});

// ---------------------------------------------------------------------------
// D18: fill() and model() before schema()
// ---------------------------------------------------------------------------

it('replays a fill() made before schema()', function (): void {
    $form = Form::make('/x')
        ->fill(['name' => 'Ada'])
        ->fill(['email' => 'ada@example.com'])
        ->schema([TextInput::make('name')->default('Default'), TextInput::make('email'), TextInput::make('city')->default('Paris')]);

    expect(array_map(fn (array $node): mixed => $node['props']['default'] ?? null, $form->toNode()['children']))->toBe(['Ada', 'ada@example.com', 'Paris']);
});

it('replays a model() set before schema() onto its relationship selects', function (): void {
    ArfOwner::query()->create(['name' => 'Grace']);

    $select = fn (): Select => Select::make('owner_id')->relationship('owner', 'name')->preload();

    expect(Form::make('/x')->model(ArfProject::class)->schema([$select()])->toNode()['children'][0]['props']['options'])->toBe([['value' => 1, 'label' => 'Grace']])
        ->and(fn () => Form::make('/x')->schema([$select()])->toNode())->toThrow(InvalidArgumentException::class, 'needs model context for relationship("owner"): call Form::model() on its form');
});

// ---------------------------------------------------------------------------
// D12: validateSave() hands back what the form request validated
// ---------------------------------------------------------------------------

function arfSettingsForm(): Form
{
    return Form::make('/settings')
        ->saveUsing('/settings/save')
        ->saveWithoutAuthorization()
        ->schema([
            TextInput::make('name')->savesOnChange(),
            TextInput::make('seat_limit')->inputType('number'),
            Repeater::make('rows')->schema([TextInput::make('label'), TextInput::make('secret')->hidden()]),
        ]);
}

class ArfSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['required', 'string'], 'rows' => ['array'], 'rows.*.label' => ['string'], 'rows.*.secret' => ['nullable']];
    }
}

class ArfComposedSettingRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return arfSettingsForm();
    }
}

it('writes no field the form request has no rule for, and no row path it dropped as unwritable', function (): void {
    Route::post('/arf-save', fn (ArfSettingRequest $request): array => arfSettingsForm()->validateSave($request));

    $this->postJson('/arf-save', ['name' => 'Acme', 'seat_limit' => '5', 'rows' => [['label' => 'a', 'secret' => 'x']]])
        ->assertOk()
        ->assertExactJson(['name' => 'Acme', 'rows' => [['label' => 'a']]]);
});

it('keeps the raw body from a plain request, which validated nothing', function (): void {
    Route::post('/arf-save-plain', fn (Request $request): array => arfSettingsForm()->validateSave($request));

    $this->postJson('/arf-save-plain', ['name' => 'Acme', 'seat_limit' => '5'])
        ->assertOk()
        ->assertExactJson(['name' => 'Acme', 'seat_limit' => '5']);
});

it('returns a composing request\'s validated values, cast as validated() casts them', function (): void {
    Route::post('/arf-save-composed', fn (ArfComposedSettingRequest $request): array => ['state' => arfSettingsForm()->validateSave($request)]);

    $state = $this->postJson('/arf-save-composed', ['name' => 'Acme', 'seat_limit' => '5'])->assertOk()->json('state');

    expect($state)->toBe(['name' => 'Acme', 'seat_limit' => 5]);
});

// ---------------------------------------------------------------------------
// D25: a relationship repeater fills and saves through the form
// ---------------------------------------------------------------------------

function arfTasks(): Repeater
{
    return Repeater::make('tasks')->schema([TextInput::make('title')->required()])->relationship('tasks')->orderColumn('position');
}

/** @return array{0: ArfProject, 1: ArfTask, 2: ArfTask, 3: ArfTask, 4: ArfTask} */
function arfSeed(): array
{
    $ours = ArfProject::query()->create(['name' => 'Ours']);
    $theirs = ArfProject::query()->create(['name' => 'Theirs']);

    // Inserted out of order, so the fill's order is the order column's.
    $gamma = ArfTask::query()->create(['project_id' => $ours->id, 'title' => 'Gamma', 'position' => 30]);
    $alpha = ArfTask::query()->create(['project_id' => $ours->id, 'title' => 'Alpha', 'position' => 10]);
    $beta = ArfTask::query()->create(['project_id' => $ours->id, 'title' => 'Beta', 'position' => 20]);
    $foreign = ArfTask::query()->create(['project_id' => $theirs->id, 'title' => 'Not ours', 'position' => 10]);

    return [$ours, $alpha, $beta, $gamma, $foreign];
}

/** @return list<array{id: int, title: string}> */
function arfStoredTasks(ArfProject $project): array
{
    return $project->tasks()->orderBy('position')->get(['id', 'title'])->map(fn (ArfTask $task): array => ['id' => (int) $task->id, 'title' => $task->title])->all();
}

it('fills a relationship repeater from the relation by its order column, each item carrying its record', function (): void {
    [$ours, $alpha, $beta, $gamma] = arfSeed();

    $items = Form::make('/x')->schema([arfTasks()])->fillRelationships($ours)->toNode()['children'][0]['children'];

    expect(array_map(fn (array $item): mixed => $item['props']['recordKey'], $items))->toBe([$alpha->id, $beta->id, $gamma->id])
        ->and(array_map(fn (array $item): mixed => $item['children'][0]['props']['default'], $items))->toBe(['Alpha', 'Beta', 'Gamma']);
});

it('answers a prefill read with the rows, their item fields and keys only', function (): void {
    [$ours, $alpha, $beta, $gamma] = arfSeed();

    expect(Form::make('/x')->schema([TextInput::make('name'), arfTasks()])->relationshipState($ours))->toBe(['tasks' => [
        ['title' => 'Alpha', '__key' => $alpha->id],
        ['title' => 'Beta', '__key' => $beta->id],
        ['title' => 'Gamma', '__key' => $gamma->id],
    ]]);
});

it('keeps the rows off the state the parent is saved with', function (): void {
    expect(Form::make('/x')->schema([TextInput::make('name'), arfTasks()])->withoutRelationships(['name' => 'N', 'tasks' => []]))->toBe(['name' => 'N']);
});

it('saves the validated rows: updates the claimed, creates the keyless, deletes the absent', function (): void {
    [$ours, $alpha, $beta, $gamma, $foreign] = arfSeed();

    Form::make('/x')->schema([arfTasks()])->saveRelationships($ours, ['tasks' => [
        ['title' => 'Gamma first', '__key' => $gamma->id],
        ['title' => 'New'],
        ['title' => 'Alpha', '__key' => $alpha->id],
    ]]);

    $stored = arfStoredTasks($ours);

    expect(array_column($stored, 'title'))->toBe(['Gamma first', 'New', 'Alpha'])
        ->and($stored[0]['id'])->toBe($gamma->id)
        ->and($stored[2]['id'])->toBe($alpha->id)
        ->and(ArfTask::query()->find($beta->id))->toBeNull()
        ->and($foreign->fresh()?->title)->toBe('Not ours');
});

it('refuses a forged claim before anything is written through a relation', function (): void {
    [$ours, $alpha, , , $foreign] = arfSeed();
    $owner = ArfOwner::query()->create(['name' => 'Ada']);
    $ours->update(['owner_id' => $owner->id]);

    $form = Form::make('/x')->schema([
        Section::make('Owner')->relationship('owner')->schema([TextInput::make('name')]),
        arfTasks(),
    ]);

    try {
        $form->saveRelationships($ours, ['owner' => ['name' => 'Changed'], 'tasks' => [['title' => 'Stolen', '__key' => $foreign->id]]]);
        $this->fail('The forged claim was accepted.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['tasks' => [__('oriel::forms.relationship_out_of_scope')]]);
    }

    expect($owner->fresh()?->name)->toBe('Ada')
        ->and($foreign->fresh()?->title)->toBe('Not ours')
        ->and(array_column(arfStoredTasks($ours), 'title'))->toBe(['Alpha', 'Beta', 'Gamma']);

    // The positive control: an honest claim through the same form writes both.
    Form::make('/x')->schema([
        Section::make('Owner')->relationship('owner')->schema([TextInput::make('name')]),
        arfTasks(),
    ])->saveRelationships($ours, ['owner' => ['name' => 'Changed'], 'tasks' => [['title' => 'Kept', '__key' => $alpha->id]]]);

    expect($owner->fresh()?->name)->toBe('Changed')
        ->and(arfStoredTasks($ours))->toBe([['id' => $alpha->id, 'title' => 'Kept']]);
});

it('leaves the rows of a hidden or disabled repeater, and of one validation left out, untouched', function (): void {
    [$ours] = arfSeed();

    Form::make('/x')->schema([arfTasks()->hidden()])->saveRelationships($ours, ['tasks' => []]);
    Form::make('/x')->schema([arfTasks()->disabled()])->saveRelationships($ours, ['tasks' => []]);
    Form::make('/x')->schema([arfTasks()])->saveRelationships($ours, []);

    expect(array_column(arfStoredTasks($ours), 'title'))->toBe(['Alpha', 'Beta', 'Gamma']);

    // The positive control: shown and posted empty, the relation is emptied.
    Form::make('/x')->schema([arfTasks()])->saveRelationships($ours, ['tasks' => []]);

    expect(arfStoredTasks($ours))->toBe([]);
});

class ArfProjectRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return ArfProjectResource::requestForm();
    }
}

class ArfProjectResource extends Resource
{
    protected static ?string $model = ArfProject::class;

    protected static ?string $storeRequest = ArfProjectRequest::class;

    protected static ?string $updateRequest = ArfProjectRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')->required(), arfTasks()]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(ArfProject::query())->columns([TextColumn::make('name')]);
    }
}

it('fills a resource edit page\'s relationship repeater from the record', function (): void {
    [$ours, $alpha, $beta, $gamma] = arfSeed();
    ArfProjectResource::routes('arf-projects');

    $form = $this->get("/arf-projects/{$ours->id}/edit", ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])
        ->assertOk()
        ->json('props.envelope.schema.children.1');

    expect(array_map(fn (array $item): mixed => $item['props']['recordKey'], $form['children'][1]['children']))->toBe([$alpha->id, $beta->id, $gamma->id]);
});

it('saves a resource\'s relationship repeater after the record, keeping its rows off the record', function (): void {
    [$ours, $alpha, $beta, , $foreign] = arfSeed();
    ArfProjectResource::routes('arf-projects');

    $this->put("/arf-projects/{$ours->id}", ['name' => 'Renamed', 'tasks' => [
        ['title' => 'Beta edited', '__key' => $beta->id],
        ['title' => 'New'],
    ]])->assertRedirect('/arf-projects')->assertSessionHasNoErrors();

    $stored = arfStoredTasks($ours);

    // Beta keeps its id, which it could only do if the derived key rule kept __key in validated().
    expect($ours->fresh()?->name)->toBe('Renamed')
        ->and(array_column($stored, 'title'))->toBe(['Beta edited', 'New'])
        ->and($stored[0]['id'])->toBe($beta->id)
        ->and(ArfTask::query()->find($alpha->id))->toBeNull()
        ->and($foreign->fresh()?->title)->toBe('Not ours');
});

it('creates a resource record and then its relationship repeater\'s rows', function (): void {
    ArfProjectResource::routes('arf-projects');

    $this->post('/arf-projects', ['name' => 'Fresh', 'tasks' => [['title' => 'One'], ['title' => 'Two']]])->assertRedirect()->assertSessionHasNoErrors();

    expect(array_column(arfStoredTasks(ArfProject::query()->where('name', 'Fresh')->sole()), 'title'))->toBe(['One', 'Two']);
});

it('rolls a resource edit back when the relationship repeater refuses a forged claim', function (): void {
    [$ours, , , , $foreign] = arfSeed();
    ArfProjectResource::routes('arf-projects');

    $this->put("/arf-projects/{$ours->id}", ['name' => 'Renamed', 'tasks' => [['title' => 'Stolen', '__key' => $foreign->id]]])
        ->assertSessionHasErrors(['tasks' => __('oriel::forms.relationship_out_of_scope')]);

    expect($ours->fresh()?->name)->toBe('Ours')
        ->and($foreign->fresh()?->title)->toBe('Not ours')
        ->and(array_column(arfStoredTasks($ours), 'title'))->toBe(['Alpha', 'Beta', 'Gamma']);

    // The positive control: an honest row through the same route is written.
    $this->flushSession()->put("/arf-projects/{$ours->id}", ['name' => 'Renamed', 'tasks' => [['title' => 'Honest']]])
        ->assertSessionHasNoErrors();

    expect($ours->fresh()?->name)->toBe('Renamed')
        ->and(array_column(arfStoredTasks($ours), 'title'))->toBe(['Honest']);
});

it('rolls a resource create back when the relationship repeater refuses a forged claim', function (): void {
    [, , , , $foreign] = arfSeed();
    ArfProjectResource::routes('arf-projects');

    $this->post('/arf-projects', ['name' => 'Fresh', 'tasks' => [['title' => 'Stolen', '__key' => $foreign->id]]])
        ->assertSessionHasErrors(['tasks' => __('oriel::forms.relationship_out_of_scope')]);

    expect(ArfProject::query()->where('name', 'Fresh')->exists())->toBeFalse()
        ->and($foreign->fresh()?->title)->toBe('Not ours');

    // The positive control: an honest row through the same route is written.
    $this->flushSession()->post('/arf-projects', ['name' => 'Fresh', 'tasks' => [['title' => 'Honest']]])
        ->assertSessionHasNoErrors();

    expect(array_column(arfStoredTasks(ArfProject::query()->where('name', 'Fresh')->sole()), 'title'))->toBe(['Honest']);
});

class ArfHookedProjectResource extends ArfProjectResource
{
    /** @var list<string> */
    public static array $hooked = [];

    public static function mutateFormDataBeforeCreate(array $data): array
    {
        self::$hooked[] = 'create';

        return $data;
    }

    public static function mutateFormDataBeforeSave(array $data): array
    {
        self::$hooked[] = 'save';

        return $data;
    }
}

it('refuses a forged claim on a resource edit before mutateFormDataBeforeSave() runs', function (): void {
    [$ours, , , , $foreign] = arfSeed();
    ArfHookedProjectResource::$hooked = [];
    ArfHookedProjectResource::routes('arf-hooked');

    $this->put("/arf-hooked/{$ours->id}", ['name' => 'Renamed', 'tasks' => [['title' => 'Stolen', '__key' => $foreign->id]]])
        ->assertSessionHasErrors(['tasks' => __('oriel::forms.relationship_out_of_scope')]);

    expect(ArfHookedProjectResource::$hooked)->toBe([])
        ->and($ours->fresh()?->name)->toBe('Ours');

    // The positive control: an honest row through the same route runs the hook and writes.
    $this->flushSession()->put("/arf-hooked/{$ours->id}", ['name' => 'Renamed', 'tasks' => [['title' => 'Honest']]])
        ->assertSessionHasNoErrors();

    expect(ArfHookedProjectResource::$hooked)->toBe(['save'])
        ->and($ours->fresh()?->name)->toBe('Renamed')
        ->and(array_column(arfStoredTasks($ours), 'title'))->toBe(['Honest']);
});

it('refuses a forged claim on a resource create before mutateFormDataBeforeCreate() runs', function (): void {
    [, , , , $foreign] = arfSeed();
    ArfHookedProjectResource::$hooked = [];
    ArfHookedProjectResource::routes('arf-hooked');
    $projects = ArfProject::query()->count();

    $this->post('/arf-hooked', ['name' => 'Fresh', 'tasks' => [['title' => 'Stolen', '__key' => $foreign->id]]])
        ->assertSessionHasErrors(['tasks' => __('oriel::forms.relationship_out_of_scope')]);

    expect(ArfHookedProjectResource::$hooked)->toBe([])
        ->and(ArfProject::query()->count())->toBe($projects);

    // The positive control: an honest row through the same route runs the hook and writes.
    $this->flushSession()->post('/arf-hooked', ['name' => 'Fresh', 'tasks' => [['title' => 'Honest']]])
        ->assertSessionHasNoErrors();

    expect(ArfHookedProjectResource::$hooked)->toBe(['create'])
        ->and(ArfProject::query()->count())->toBe($projects + 1)
        ->and(array_column(arfStoredTasks(ArfProject::query()->where('name', 'Fresh')->sole()), 'title'))->toBe(['Honest']);
});

class ArfDrawnProjectRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return ArfDrawnProjectResource::requestForm();
    }
}

class ArfDrawnProjectResource extends ArfProjectResource
{
    protected static ?string $storeRequest = ArfDrawnProjectRequest::class;

    protected static ?string $updateRequest = ArfDrawnProjectRequest::class;

    public static ?Closure $tune = null;

    public static ?Closure $mutate = null;

    public static function form(Form $form): Form
    {
        $tasks = arfTasks();

        return $form->schema([TextInput::make('name')->required(), self::$tune === null ? $tasks : (self::$tune)($tasks)]);
    }

    public static function mutateFormDataBeforeSave(array $data): array
    {
        if (self::$mutate !== null) {
            (self::$mutate)();
        }

        return $data;
    }
}

it('judges a resource create\'s relationship repeater as the page drew it, with no record, and an edit with its record', function (string $flag): void {
    [$ours] = arfSeed();
    ArfDrawnProjectResource::$mutate = null;
    ArfDrawnProjectResource::$tune = fn (Repeater $tasks): Repeater => $tasks->{$flag}(fn (?Model $record): bool => $record === null);
    ArfDrawnProjectResource::routes('arf-drawn');

    $this->post('/arf-drawn', ['name' => 'Fresh', 'tasks' => [['title' => 'Honest']]])->assertSessionHasNoErrors();

    expect(array_column(arfStoredTasks(ArfProject::query()->where('name', 'Fresh')->sole()), 'title'))->toBe(['Honest']);

    // The edit sees its record: the closure answers false, so a new row is refused or the hidden repeater left alone.
    $response = $this->flushSession()->put("/arf-drawn/{$ours->id}", ['name' => 'Renamed', 'tasks' => [['title' => 'New']]]);

    $flag === 'addable'
        ? $response->assertSessionHasErrors(['tasks' => __('oriel::forms.relationship_not_addable')])
        : $response->assertSessionHasNoErrors();

    expect(array_column(arfStoredTasks($ours), 'title'))->toBe(['Alpha', 'Beta', 'Gamma']);
})->with(['addable', 'visible']);

it('refuses on save a claim a hook moved out of the relation, and rolls the hook\'s write back with the record', function (): void {
    [$ours, $alpha, , , $foreign] = arfSeed();
    ArfDrawnProjectResource::$tune = null;
    ArfDrawnProjectResource::$mutate = fn (): int => ArfTask::query()->whereKey($alpha->id)->update(['project_id' => $foreign->project_id]);
    ArfDrawnProjectResource::routes('arf-drawn');
    $rows = [['title' => 'Alpha edited', '__key' => $alpha->id]];

    $this->put("/arf-drawn/{$ours->id}", ['name' => 'Renamed', 'tasks' => $rows])
        ->assertSessionHasErrors(['tasks' => __('oriel::forms.relationship_out_of_scope')]);

    expect($ours->fresh()?->name)->toBe('Ours')
        ->and($alpha->fresh()?->project_id)->toBe($ours->id)
        ->and($alpha->fresh()?->title)->toBe('Alpha');

    // The positive control: without the hook's move the same claim is written.
    ArfDrawnProjectResource::$mutate = null;
    $this->flushSession()->put("/arf-drawn/{$ours->id}", ['name' => 'Renamed', 'tasks' => $rows])->assertSessionHasNoErrors();

    expect($ours->fresh()?->name)->toBe('Renamed')
        ->and(array_column(arfStoredTasks($ours), 'title'))->toBe(['Alpha edited']);
});

it('derives the record key rule, so a composing request refuses a key that is not a scalar', function (): void {
    [$ours, $alpha] = arfSeed();
    ArfProjectResource::routes('arf-projects');

    $this->putJson("/arf-projects/{$ours->id}", ['name' => 'Renamed', 'tasks' => [['title' => 'Alpha', '__key' => [$alpha->id]]]])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['tasks.0.__key' => __('oriel::forms.relationship_item_key')]);

    expect($ours->fresh()?->name)->toBe('Ours');
});
