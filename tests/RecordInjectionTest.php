<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Http\Concerns\ComposesSchemaValidation;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Enums\Operation;

// $record in schema closures, as v5 injects it into every one: the form's own record on a page, a
// relation container's related record inside it, an action's record in its modal, and a table
// row's record in the modal its row action opens.

class RijProject extends Model
{
    protected $table = 'rij_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasOne<RijBrief, $this> */
    public function brief(): HasOne
    {
        return $this->hasOne(RijBrief::class, 'project_id');
    }

    /** @return HasMany<RijBrief, $this> */
    public function briefs(): HasMany
    {
        return $this->hasMany(RijBrief::class, 'project_id');
    }
}

class RijBrief extends Model
{
    protected $table = 'rij_briefs';

    protected $guarded = [];

    public $timestamps = false;
}

final class RijProjectRequest extends FormRequest
{
    use ComposesSchemaValidation;

    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return RijProjectResource::form(Form::make());
    }
}

class RijProjectResource extends Resource
{
    protected static ?string $model = RijProject::class;

    protected static ?string $storeRequest = RijProjectRequest::class;

    protected static ?string $updateRequest = RijProjectRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name')
                ->required()
                ->rules(fn (?RijProject $record): array => [Rule::unique('rij_projects', 'name')->ignore($record)])
                ->helperText(fn (?Model $record): string => $record === null ? 'new' : 'editing '.$record->getAttribute('name')),
            TextInput::make('code')->required()->visibleOn(Operation::Create),
            TextInput::make('slug')->visibleOn(Operation::Edit),
            Section::make('Brief')->relationship('brief', condition: fn (Get $get, ?RijProject $record, ?array $state): bool => $get('name') !== 'no brief' && $record !== null)->schema([
                TextInput::make('summary')->helperText(fn (?Model $record): string => $record instanceof RijBrief ? 'brief '.$record->getKey() : 'no brief yet'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(RijProject::query())->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return [...parent::getPages(), 'edit' => RijProjectEdit::class];
    }
}

class RijProjectEdit extends EditRecord
{
    protected function getHeaderActions(): array
    {
        return [
            Action::make('Archive')->url('/archive')->label(fn (?RijProject $record): string => 'Archive '.$record?->getAttribute('name')),
            ActionGroup::make([Action::make('Copy')->url('/copy')->label(fn (Model $record): string => 'Copy '.$record->getAttribute('name'))]),
        ];
    }
}

/** @return array<string, mixed>|null the first node carrying this prop value, depth first */
function rijFind(array $tree, string $prop, mixed $value): ?array
{
    if (($tree['props'][$prop] ?? null) === $value) {
        return $tree;
    }

    foreach ($tree as $child) {
        if (is_array($child) && ($found = rijFind($child, $prop, $value)) !== null) {
            return $found;
        }
    }

    return null;
}

/** @return array<string, mixed> */
function rijEnvelope(mixed $test, string $url): array
{
    return $test->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope');
}

beforeEach(function (): void {
    Schema::create('rij_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('code')->nullable();
        $table->string('slug')->nullable();
        $table->string('team')->default('a');
    });
    Schema::create('rij_briefs', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('summary')->nullable();
    });

    RijProjectResource::routes();
});

afterEach(function (): void {
    Schema::dropIfExists('rij_briefs');
    Schema::dropIfExists('rij_projects');
});

it('hands a resource edit form its record and the edit operation, and a create form neither record nor edit', function (): void {
    $project = RijProject::create(['name' => 'Apollo']);

    $edit = rijEnvelope($this, RijProjectResource::getUrl('edit', ['record' => $project]));
    $create = rijEnvelope($this, RijProjectResource::getUrl('create'));

    expect(rijFind($edit, 'name', 'name')['props']['helperText'])->toBe('editing Apollo')
        ->and(rijFind($edit, 'name', 'slug'))->not->toBeNull()
        ->and(rijFind($edit, 'name', 'code'))->toBeNull()
        ->and(rijFind($create, 'name', 'name')['props']['helperText'])->toBe('new')
        ->and(rijFind($create, 'name', 'code'))->not->toBeNull()
        ->and(rijFind($create, 'name', 'slug'))->toBeNull();
});

it('validates a resource save against the record and operation the page rendered with', function (): void {
    $apollo = RijProject::create(['name' => 'Apollo']);
    RijProject::create(['name' => 'Gemini']);

    // unique()->ignore($record) lets the record keep its own name, and the create-only code is
    // excluded on edit, where the page never drew it.
    $this->from('/back')->put(route('rij-projects.update', ['record' => $apollo]), ['name' => 'Apollo'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->from('/back')->put(route('rij-projects.update', ['record' => $apollo]), ['name' => 'Gemini'])
        ->assertSessionHasErrors(['name']);

    $this->from('/back')->post(route('rij-projects.store'), ['name' => 'Mercury'])
        ->assertSessionHasErrors(['code']);

    $this->from('/back')->post(route('rij-projects.store'), ['name' => 'Apollo', 'code' => 'x'])
        ->assertSessionHasErrors(['name']);
});

it('answers a live field\'s Precognition validation on a resource write without writing, as Laravel\'s middleware would', function (bool $middleware): void {
    if ($middleware) {
        Route::middleware(HandlePrecognitiveRequests::class)->group(fn () => RijProjectResource::routes());
    }

    $apollo = RijProject::create(['name' => 'Apollo']);
    RijProject::create(['name' => 'Gemini']);
    $headers = ['Precognition' => 'true', 'Precognition-Validate-Only' => 'name'];

    $this->putJson(route('rij-projects.update', ['record' => $apollo]), ['name' => 'Renamed on blur'], $headers)
        ->assertNoContent()
        ->assertHeader('Precognition-Success', 'true');

    // Only the asked-for key is judged, against the record the page renders with.
    $this->putJson(route('rij-projects.update', ['record' => $apollo]), ['name' => 'Gemini'], $headers)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name'])
        ->assertJsonMissingValidationErrors(['code']);

    // A passing answer is a Precognition response, or the client reports the field unchecked: the
    // FormRequest's own 204 abort carries only Precognition-Success.
    $this->postJson(route('rij-projects.store'), ['name' => 'Mercury'], $headers)
        ->assertNoContent()
        ->assertHeader('Precognition', 'true')
        ->assertHeader('Precognition-Success', 'true');
    $this->putJson(route('rij-projects.update', ['record' => $apollo]), ['name' => 'Renamed on blur'], $headers)
        ->assertHeader('Precognition', 'true');

    expect($apollo->fresh()?->getAttribute('name'))->toBe('Apollo')
        ->and(RijProject::query()->count())->toBe(2);

    // The positive control: without the header the same write saves.
    $this->put(route('rij-projects.update', ['record' => $apollo]), ['name' => 'Renamed'])->assertRedirect();

    expect($apollo->fresh()?->getAttribute('name'))->toBe('Renamed');
})->with(['without the middleware' => false, 'with the middleware' => true]);

it('excludes Laravel\'s Precognition middleware from every write route that answers Precognition itself', function (): void {
    Route::getRoutes()->refreshNameLookups();

    $excluded = static fn (string $name): bool => in_array(HandlePrecognitiveRequests::class, Route::getRoutes()->getByName($name)?->excludedMiddleware() ?? [], true);

    expect(array_map($excluded, ['rij-projects.store', 'rij-projects.update', 'rij-projects.export']))->toBe([true, true, true])
        // The positive control: a route that answers no Precognition keeps the group's middleware.
        ->and($excluded('rij-projects.destroy'))->toBeFalse();
});

it('lets a request that sets its own record or operation keep them', function (): void {
    $request = new class extends FormRequest
    {
        use ComposesSchemaValidation;

        public function authorize(): bool
        {
            return true;
        }

        protected function schema(): Form
        {
            return Form::make()->operation(Operation::Create)->schema([
                TextInput::make('code')->required()->visibleOn(Operation::Create),
            ]);
        }
    };

    Route::post('/rij-own', fn () => app($request::class)->validated());

    $this->postJson('/rij-own', [])->assertStatus(422)->assertJsonValidationErrors(['code']);
});

it('hands a resource record page\'s header actions the page record, through a group too', function (): void {
    $project = RijProject::create(['name' => 'Apollo']);

    $edit = rijEnvelope($this, RijProjectResource::getUrl('edit', ['record' => $project]));

    expect(rijFind($edit, 'label', 'Archive Apollo'))->not->toBeNull()
        ->and(rijFind($edit, 'label', 'Copy Apollo'))->not->toBeNull();
});

it('hands a relation container\'s fields the related record and its condition the parent and $get', function (): void {
    $project = RijProject::create(['name' => 'Apollo']);
    $brief = RijBrief::create(['project_id' => $project->getKey(), 'summary' => 'Moon']);
    $bare = RijProject::create(['name' => 'Gemini']);

    expect(rijFind(rijEnvelope($this, RijProjectResource::getUrl('edit', ['record' => $project])), 'name', 'brief.summary')['props']['helperText'])->toBe('brief '.$brief->getKey())
        ->and(rijFind(rijEnvelope($this, RijProjectResource::getUrl('edit', ['record' => $bare])), 'name', 'brief.summary')['props']['helperText'])->toBe('no brief yet');

    // The condition reads $get and the parent record at save time: a false one deletes the brief.
    $this->put(route('rij-projects.update', ['record' => $project]), ['name' => 'no brief', 'brief' => ['summary' => 'Moon']])->assertRedirect();

    expect(RijBrief::query()->count())->toBe(0);

    $this->put(route('rij-projects.update', ['record' => $bare]), ['name' => 'Gemini', 'brief' => ['summary' => 'Orbit']])->assertRedirect();

    expect(RijBrief::query()->where('project_id', $bare->getKey())->value('summary'))->toBe('Orbit');
});

it('keeps a form\'s own operation and record over the ones a save handler shares', function (): void {
    $saved = RijProject::create(['name' => 'Saved']);
    $own = RijProject::create(['name' => 'Own']);
    $request = Request::create('/x', 'PUT');
    Form::shareRequestContext($request, Operation::Edit, $saved);

    $kept = Form::make()->operation(Operation::Create)->record($own)->adoptRequestContext($request);
    $taken = Form::make()->adoptRequestContext($request);

    expect($kept->getOperation())->toBe(Operation::Create)
        ->and($kept->getRecord()?->is($own))->toBeTrue()
        ->and($taken->getOperation())->toBe(Operation::Edit)
        ->and($taken->getRecord()?->is($saved))->toBeTrue();
});

it('judges a relation container\'s visibility at save time against the saved record', function (): void {
    $form = fn (): Form => Form::make()->schema([
        TextInput::make('name'),
        Section::make('Brief')->relationship('brief')
            ->visible(fn (?RijProject $record): bool => $record?->getAttribute('name') !== 'Sealed')
            ->schema([TextInput::make('summary')]),
    ]);

    $sealed = RijProject::create(['name' => 'Sealed']);
    $open = RijProject::create(['name' => 'Open']);

    $form()->saveRelationships($sealed, ['name' => 'Sealed', 'brief' => ['summary' => 'x']]);
    $form()->saveRelationships($open, ['name' => 'Open', 'brief' => ['summary' => 'y']]);

    expect(RijBrief::query()->where('project_id', $sealed->getKey())->exists())->toBeFalse()
        ->and(RijBrief::query()->where('project_id', $open->getKey())->value('summary'))->toBe('y');
});

it('still refuses a live field in a modal no page wires when the modal holds a record', function (): void {
    $action = Action::make('Rename')->record(RijProject::make(['name' => 'x']))->action('/x')->schema([
        TextInput::make('name')->live()->helperText(fn (?Model $record): ?string => $record?->getAttribute('name')),
    ]);

    expect(fn () => $action->toNode())->toThrow(LogicException::class, 'cannot be live()');
});

it('finds a row through the reader\'s search, as v5 resolves a table record', function (): void {
    $apollo = RijProject::create(['name' => 'Apollo']);
    $gemini = RijProject::create(['name' => 'Gemini']);
    $table = Table::make('projects')->query(RijProject::query())->columns([TextColumn::make('name')->searchable()]);
    $request = Request::create('/x', 'GET', ['search' => 'Gem']);

    expect($table->findRecord((string) $gemini->getKey(), $request)?->is($gemini))->toBeTrue()
        ->and($table->findRecord((string) $apollo->getKey(), $request))->toBeNull()
        ->and($table->findRecord((string) $apollo->getKey(), Request::create('/x'))?->is($apollo))->toBeTrue();
});

it('resolves $record to null outside any record, never to an empty model the container made', function (): void {
    $field = TextInput::make('a')->helperText(fn (?RijProject $record): string => $record === null ? 'none' : 'made');

    expect(Form::make()->schema([$field])->toNode()['children'][0]['props']['helperText'])->toBe('none')
        ->and(Form::make()->record(RijProject::make(['name' => 'x']))->schema([TextInput::make('b')->helperText(fn (RijProject $project): string => $project->getAttribute('name'))])->toNode()['children'][0]['props']['helperText'])->toBe('x');
});

function rijRowTable(): Table
{
    return Table::make('projects')
        ->query(RijProject::query()->where('team', 'a'))
        ->columns([TextColumn::make('name')])
        ->recordActions([
            Action::make('Rename')
                ->key('rename')
                ->action('/rij/rename/{key}')
                ->hiddenForRecord(fn (RijProject $record): bool => $record->getAttribute('code') === 'secret')
                ->schema([
                    TextInput::make('name')->default(fn (?RijProject $record): ?string => $record?->getAttribute('name')),
                    TextInput::make('reason')->visible(fn (RijProject $record): bool => $record->getAttribute('code') === 'locked'),
                ]),
            Action::make('Note')->action('/rij/note/{key}')->schema([TextInput::make('note')]),
        ]);
}

class RijRowPage extends Page
{
    protected function content(): array
    {
        return [rijRowTable()];
    }
}

class RijUnkeyedRowPage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->query(RijProject::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make()->label(fn (): string => 'Rename')->action('/rij/rename/{key}')->schema([TextInput::make('name')->default(fn (?RijProject $record): ?string => $record?->getAttribute('name'))]),
        ])];
    }
}

class RijArrayRowPage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->records([['_key' => 'p1', 'name' => 'Apollo']])->columns([TextColumn::make('name')])->recordActions([
            Action::make('Rename')->key('rename')->action('/rij/rename/{key}')->schema([TextInput::make('name')->default(fn (?array $record): ?string => $record['name'] ?? null)]),
        ])];
    }
}

/** @return array<string, mixed>|null */
function rijRowScope(mixed $test, array $payload): ?array
{
    return $test->post('/rij-rows/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => $payload], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);
}

it('withholds a row modal whose fields read the record, and draws one that does not', function (): void {
    Page::route('rij-rows', RijRowPage::class);
    RijProject::create(['name' => 'Apollo']);

    $envelope = rijEnvelope($this, '/rij-rows');
    $rename = rijFind($envelope, 'label', 'Rename');
    $note = rijFind($envelope, 'label', 'Note');

    expect($rename['props']['record'])->toBe('{key}')
        ->and($rename['props']['reactive'])->toEndWith('/rij-rows/'.Page::REACTIVE_SEGMENT)
        ->and($rename)->not->toHaveKey('children')
        ->and($note['props'])->not->toHaveKey('record')
        ->and($note['children'][0]['props']['name'])->toBe('note');
});

it('draws a row modal against the record its row names, resolved through the table', function (): void {
    Page::route('rij-rows', RijRowPage::class);
    $apollo = RijProject::create(['name' => 'Apollo', 'code' => 'locked']);
    $gemini = RijProject::create(['name' => 'Gemini']);
    $other = RijProject::create(['name' => 'Voyager', 'team' => 'b']);

    $locked = rijRowScope($this, ['state' => [], 'action' => 'rename', Page::REACTIVE_RECORD_KEY => (string) $apollo->getKey()]);
    $open = rijRowScope($this, ['state' => [], 'action' => 'rename', Page::REACTIVE_RECORD_KEY => (string) $gemini->getKey()]);

    expect(array_column(array_column($locked['children'], 'props'), 'name'))->toBe(['name', 'reason'])
        ->and($locked['children'][0]['props']['default'])->toBe('Apollo')
        ->and($locked['props'])->not->toHaveKey('record')
        ->and(array_column(array_column($open['children'], 'props'), 'name'))->toBe(['name'])
        ->and($open['children'][0]['props']['default'])->toBe('Gemini')
        // A key the table's own query cannot reach, and a request naming no record, answer
        // nothing: the modal is never drawn record-blind, and never for a row the reader was
        // not shown.
        ->and(rijRowScope($this, ['state' => [], 'action' => 'rename', Page::REACTIVE_RECORD_KEY => (string) $other->getKey()]))->toBeNull()
        ->and(rijRowScope($this, ['state' => [], 'action' => 'rename']))->toBeNull();
});

it('refuses a record-reading row modal it could not address or resolve', function (): void {
    Page::route('rij-unkeyed', RijUnkeyedRowPage::class);
    Page::route('rij-array', RijArrayRowPage::class);
    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/rij-unkeyed', ['X-Inertia' => 'true']))->toThrow(LogicException::class, 'key()');
});

it('draws a records() row modal reading the record against the array row, as v5 resolves it by key', function (): void {
    Page::route('rij-array', RijArrayRowPage::class);

    $scope = $this->post('/rij-array/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'action' => 'rename', Page::REACTIVE_RECORD_KEY => 'p1']], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    expect($scope['children'][0]['props']['default'] ?? null)->toBe('Apollo');
});

it('refuses a row modal for a row its action is hidden on, as v5 refuses to mount it', function (): void {
    Page::route('rij-rows', RijRowPage::class);
    $secret = RijProject::create(['name' => 'Classified', 'code' => 'secret']);
    $open = RijProject::create(['name' => 'Gemini']);

    expect(rijRowScope($this, ['state' => [], 'action' => 'rename', Page::REACTIVE_RECORD_KEY => (string) $secret->getKey()]))->toBeNull()
        ->and(rijRowScope($this, ['state' => [], 'action' => 'rename', Page::REACTIVE_RECORD_KEY => (string) $open->getKey()])['children'][0]['props']['default'])->toBe('Gemini');
});

class RijSlottedRowPage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->query(RijProject::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make('Rename')->key('rename')->action('/rij/rename/{key}')
                ->modalContent([Text::make()->content(fn (RijProject $record): string => 'Renaming '.$record->getAttribute('name'))])
                ->extraModalFooterActions([Action::make('Peek')->url('/peek')->label(fn (RijProject $record): string => 'Peek at '.$record->getAttribute('name'))])
                ->schema([TextInput::make('name')]),
        ])];
    }
}

it('withholds a row modal whose content or footer reads the record, and draws them against it', function (): void {
    Page::route('rij-slotted', RijSlottedRowPage::class);
    $apollo = RijProject::create(['name' => 'Apollo']);

    $rename = rijFind(rijEnvelope($this, '/rij-slotted'), 'label', 'Rename');

    expect($rename['props']['record'])->toBe('{key}')
        ->and($rename)->not->toHaveKey('slots')
        ->and($rename)->not->toHaveKey('children');

    $answer = $this->post('/rij-slotted/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'action' => 'rename', Page::REACTIVE_RECORD_KEY => (string) $apollo->getKey()]], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    expect($answer['slots']['modal-content'][0]['props']['content'])->toBe('Renaming Apollo')
        ->and($answer['slots']['modal-footer-actions'][0]['props']['label'])->toBe('Peek at Apollo')
        ->and($answer['children'][0]['props']['name'])->toBe('name');
});

it('refuses a record-reading row modal on a table no page serves, since nothing could fetch it', function (): void {
    expect(fn (): array => rijRowTable()->toNode())->toThrow(LogicException::class, 'Page');
});

class RijFormlessRowPage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->query(RijProject::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make('View')->key('view')->modalContent([Text::make()->content(fn (?RijProject $record): string => 'Viewing '.$record?->getAttribute('name'))]),
            Action::make('Help')->key('help')->modalContent([Text::make('Row help')]),
        ])];
    }
}

it('withholds a row modal with no form whose content reads the record, and draws it on its mount pass', function (): void {
    Page::route('rij-formless', RijFormlessRowPage::class);
    $apollo = RijProject::create(['name' => 'Apollo']);

    $tree = rijEnvelope($this, '/rij-formless');
    $envelope = json_encode($tree, JSON_THROW_ON_ERROR);
    // The client opens it once the mount pass answers, as it opens a mounter's.
    expect(rijFind($tree, 'label', 'View')['props'] ?? [])->toMatchArray(['record' => '{key}', 'formless' => true, 'opensAfterMount' => true])
        ->and(rijFind($tree, 'label', 'Help')['props'] ?? [])->not->toHaveKey('opensAfterMount');
    $scope = $this->post('/rij-formless/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => 'view', Page::REACTIVE_RECORD_KEY => (string) $apollo->getKey()]], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    // Drawn once for every row with nothing of a row's; a modal reading no record rides the node.
    expect($envelope)->not->toContain('Viewing')->toContain('Row help')
        ->and(json_encode($scope, JSON_THROW_ON_ERROR))->toContain('Viewing Apollo');
});

it('hands $record to every closure a component evaluates, its affixes included', function (): void {
    $form = Form::make()->record(RijProject::make(['name' => 'Apollo']))->schema([
        TextInput::make('a')
            ->prefix(fn (?RijProject $record): string => $record?->getAttribute('name') ?? 'none')
            ->suffix(fn (?Model $record): string => $record?->getAttribute('name') ?? 'none'),
    ]);

    expect($form->toNode()['children'][0]['props'])->toMatchArray(['prefix' => 'Apollo', 'suffix' => 'Apollo']);
});

class RijAffixRowPage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->query(RijProject::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make('Rename')->key('rename')->action('/rij/rename/{key}')->schema([
                TextInput::make('name')->suffix(fn (?Model $record): string => 'of '.$record?->getAttribute('name')),
            ]),
        ])];
    }
}

it('withholds a row modal whose only record read is an affix', function (): void {
    Page::route('rij-affix', RijAffixRowPage::class);
    RijProject::create(['name' => 'Apollo']);

    expect(rijFind(rijEnvelope($this, '/rij-affix'), 'label', 'Rename')['props']['record'])->toBe('{key}');
});

it('hands each item of a relationship repeater its own record', function (): void {
    $apollo = RijProject::create(['name' => 'Apollo']);
    $first = $apollo->briefs()->create(['summary' => 'one']);
    $second = $apollo->briefs()->create(['summary' => 'two']);

    $node = Form::make()->record($apollo)->schema([
        Repeater::make('briefs')->relationship('briefs')->schema([
            TextInput::make('summary')->helperText(fn (?Model $record): string => $record === null ? 'none' : class_basename($record).':'.$record->getKey()),
        ])->fillFromRelationship($apollo->briefs),
    ])->toNode();

    $helpers = array_map(static fn (array $item): string => $item['children'][0]['props']['helperText'], $node['children'][0]['children']);

    expect($helpers)->toBe(['RijBrief:'.$first->getKey(), 'RijBrief:'.$second->getKey()]);
});

final class RijOptionsRequest extends FormRequest
{
    use ComposesSchemaValidation;

    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return RijOptionsResource::form(Form::make());
    }
}

class RijOptionsResource extends Resource
{
    protected static ?string $model = RijProject::class;

    protected static ?string $slug = 'rij-options';

    protected static ?string $storeRequest = RijOptionsRequest::class;

    protected static ?string $updateRequest = RijOptionsRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Select::make('owner')->searchable()->getSearchResultsUsing(fn (string $search, ?RijProject $record): array => ['rec' => $record === null ? 'none' : ($record->exists ? 'record' : 'empty model')]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(RijProject::query())->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => parent::getPages()['index'],
            'create' => parent::getPages()['create'],
            'edit' => parent::getPages()['edit'],
        ];
    }
}

it('hands the options route\'s search closure no record on a create page, never an empty model the container made', function (): void {
    RijOptionsResource::routes();

    $this->getJson(route('rij-options.options', ['field' => 'owner', 'search' => 'a']))
        ->assertOk()
        ->assertExactJson([['value' => 'rec', 'label' => 'none']]);
});

it('hands the options route\'s search closure the edit page\'s real record, resolved through the resource', function (): void {
    RijOptionsResource::routes();
    $project = RijProject::create(['name' => 'Apollo']);

    $this->getJson(route('rij-options.options', ['field' => 'owner', 'record' => $project->getKey(), 'search' => 'a']))
        ->assertOk()
        ->assertExactJson([['value' => 'rec', 'label' => 'record']]);
});

it('404s the options route on a forged edit-page record, beside a real one that answers', function (): void {
    RijOptionsResource::routes();
    $project = RijProject::create(['name' => 'Apollo']);

    $this->getJson(route('rij-options.options', ['field' => 'owner', 'record' => 999999, 'search' => 'a']))->assertNotFound();

    $this->getJson(route('rij-options.options', ['field' => 'owner', 'record' => $project->getKey(), 'search' => 'a']))->assertOk();
});

it('builds the edit page\'s options url with the record, and the create page\'s without', function (): void {
    RijOptionsResource::routes();
    $project = RijProject::create(['name' => 'Apollo']);

    $edit = rijEnvelope($this, RijOptionsResource::getUrl('edit', ['record' => $project]));
    $create = rijEnvelope($this, RijOptionsResource::getUrl('create'));

    expect(rijFind($edit, 'name', 'owner')['props']['optionsUrl'])->toBe('/rij-options/options/owner/'.$project->getKey())
        ->and(rijFind($create, 'name', 'owner')['props']['optionsUrl'])->toBe('/rij-options/options/owner');
});

class RijSoftProject extends Model
{
    use SoftDeletes;

    protected $table = 'rij_soft_projects';

    protected $guarded = [];

    public $timestamps = false;
}

class RijSoftResource extends Resource
{
    protected static ?string $model = RijSoftProject::class;

    protected static ?string $slug = 'rij-soft';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Select::make('owner')->searchable()->getSearchResultsUsing(fn (string $search, ?RijSoftProject $record): array => ['rec' => $record === null ? 'none' : 'record']),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(RijSoftProject::query())->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => parent::getPages()['index']];
    }
}

it('404s the options route on a soft-deleted record the resource has not opted into resolving, beside a live one that answers', function (): void {
    Schema::create('rij_soft_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->softDeletes();
    });

    RijSoftResource::routes();
    $live = RijSoftProject::create(['name' => 'Live']);
    $trashed = RijSoftProject::create(['name' => 'Gone']);
    $trashed->delete();

    $this->getJson(route('rij-soft.options', ['field' => 'owner', 'record' => $live->getKey(), 'search' => 'a']))
        ->assertOk()
        ->assertExactJson([['value' => 'rec', 'label' => 'record']]);

    $this->getJson(route('rij-soft.options', ['field' => 'owner', 'record' => $trashed->getKey(), 'search' => 'a']))
        ->assertNotFound();

    Schema::dropIfExists('rij_soft_projects');
});

class RijRowOptionsResource extends Resource
{
    protected static ?string $model = RijProject::class;

    protected static ?string $slug = 'rij-row-options';

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(RijProject::query()->where('team', 'a'))->columns([TextColumn::make('name')])->recordActions([
            Action::make('Rename')
                ->key('rename')
                ->action('/rij-row-options/rename/{key}')
                ->hiddenForRecord(fn (RijProject $record): bool => $record->getAttribute('code') === 'secret')
                ->schema([
                    Select::make('owner')->searchable()->getSearchResultsUsing(fn (string $search, ?RijProject $record): array => ['rec' => $record?->getAttribute('name') ?? 'none']),
                ]),
            Action::make('Audit')
                ->key('audit')
                ->action('/rij-row-options/audit/{key}')
                ->hidden()
                ->schema([
                    Select::make('auditor')->searchable()->getSearchResultsUsing(fn (string $search, ?RijProject $record): array => ['rec' => 'secret of '.$record?->getAttribute('name')]),
                ]),
            ActionGroup::make([
                Action::make('Transfer')
                    ->key('transfer')
                    ->action('/rij-row-options/transfer/{key}')
                    ->schema([
                        Select::make('recipient')->searchable()->getSearchResultsUsing(fn (string $search, ?RijProject $record): array => ['rec' => 'secret of '.$record?->getAttribute('name')]),
                    ]),
            ])->hidden(),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => parent::getPages()['index']];
    }
}

it('withholds a row action\'s own async select until its record resolves, as any other record-reading row modal', function (): void {
    RijRowOptionsResource::routes();
    RijProject::create(['name' => 'Apollo']);

    $rename = rijFind(rijEnvelope($this, RijRowOptionsResource::getUrl('index')), 'label', 'Rename');

    expect($rename['props']['record'])->toBe('{key}')
        ->and($rename)->not->toHaveKey('children');
});

it('builds a row modal\'s options url naming the row and its action, once the page resolves the record', function (): void {
    RijRowOptionsResource::routes();
    $apollo = RijProject::create(['name' => 'Apollo']);

    $answer = $this->post('/rij-row-options/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'action' => 'rename', Page::REACTIVE_RECORD_KEY => (string) $apollo->getKey()]], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    expect($answer['children'][0]['props']['optionsUrl'])->toBe('/rij-row-options/options/owner?action=rename&row='.$apollo->getKey());
});

class RijRowKeyOptionsResource extends Resource
{
    protected static ?string $model = RijProject::class;

    protected static ?string $slug = 'rij-row-key-options';

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    /** A table whose rows are identified by `code`, as a duplicates allowed manager's are by the pivot key. */
    public static function table(Table $table): Table
    {
        return $table->query(RijProject::query())->recordKey('code', 'code')->columns([TextColumn::make('name')])->recordActions([
            Action::make('Rename')
                ->key('rename')
                ->action('/rij-row-key-options/rename/{key}')
                ->schema([
                    Select::make('owner')->searchable()->getSearchResultsUsing(fn (string $search, ?RijProject $record): array => ['rec' => $record?->getAttribute('name') ?? 'none']),
                ]),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => parent::getPages()['index']];
    }
}

it('names the row by the table\'s own row key in a row action\'s options url, so the search finds the same row', function (): void {
    RijRowKeyOptionsResource::routes();
    // Each row's id is the other row's code: the model key and the row key point at different rows.
    $apollo = RijProject::create(['id' => 1, 'name' => 'Apollo', 'code' => '2']);
    RijProject::create(['id' => 2, 'name' => 'Voyager', 'code' => '1']);

    $url = $this->post('/rij-row-key-options/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'action' => 'rename', Page::REACTIVE_RECORD_KEY => '2']], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP.'.children.0.props.optionsUrl');

    expect($url)->toBe('/rij-row-key-options/options/owner?action=rename&row=2');

    $this->getJson($url.'&search=a')->assertOk()->assertExactJson([['value' => 'rec', 'label' => $apollo->getAttribute('name')]]);
});

it('answers a row action\'s search against the row the request names, resolved through the table\'s own query', function (): void {
    RijRowOptionsResource::routes();
    $apollo = RijProject::create(['name' => 'Apollo', 'team' => 'a']);
    $other = RijProject::create(['name' => 'Voyager', 'team' => 'b']);

    // The positive control: the row the table's query can reach answers with its own record.
    $this->getJson(route('rij-row-options.options', ['field' => 'owner', 'action' => 'rename', 'row' => $apollo->getKey(), 'search' => 'a']))
        ->assertOk()
        ->assertExactJson([['value' => 'rec', 'label' => 'Apollo']]);

    // A forged key the table's query cannot reach 404s, never answering record-blind.
    $this->getJson(route('rij-row-options.options', ['field' => 'owner', 'action' => 'rename', 'row' => 999999, 'search' => 'a']))
        ->assertNotFound();

    // An unknown row action 404s too.
    $this->getJson(route('rij-row-options.options', ['field' => 'owner', 'action' => 'bogus', 'row' => $apollo->getKey(), 'search' => 'a']))
        ->assertNotFound();

    // A row outside the table's own query (a different team) 404s, never answered through a
    // bare model find.
    $this->getJson(route('rij-row-options.options', ['field' => 'owner', 'action' => 'rename', 'row' => $other->getKey(), 'search' => 'a']))
        ->assertNotFound();
});

it('refuses a row action\'s search on a row the action is hidden for, beside one it is visible for', function (): void {
    RijRowOptionsResource::routes();
    $secret = RijProject::create(['name' => 'Classified', 'code' => 'secret']);
    $open = RijProject::create(['name' => 'Gemini']);

    $this->getJson(route('rij-row-options.options', ['field' => 'owner', 'action' => 'rename', 'row' => $secret->getKey(), 'search' => 'a']))
        ->assertNotFound();

    $this->getJson(route('rij-row-options.options', ['field' => 'owner', 'action' => 'rename', 'row' => $open->getKey(), 'search' => 'a']))
        ->assertOk()
        ->assertExactJson([['value' => 'rec', 'label' => 'Gemini']]);
});

it('404s a hidden action\'s select on the plain options route too, beside a visible one that answers', function (): void {
    RijRowOptionsResource::routes();

    $this->getJson(route('rij-row-options.options', ['field' => 'auditor', 'search' => 'a']))->assertNotFound();
    $this->getJson(route('rij-row-options.options', ['field' => 'recipient', 'search' => 'a']))->assertNotFound();
    // A row action with a per row visibility is reached through its row: the plain route, which
    // holds no row to ask it about, refuses its select, and the row path below answers it.
    $this->getJson(route('rij-row-options.options', ['field' => 'owner', 'search' => 'a']))->assertNotFound();
    $this->getJson(route('rij-row-options.options', ['field' => 'owner', 'search' => 'a', 'action' => 'rename', 'row' => RijProject::create(['name' => 'Kept', 'team' => 'a'])->getKey()]))->assertOk();
});

it('refuses a row search for an action that is hidden, or sits in a hidden group, as its modal would refuse to open', function (): void {
    RijRowOptionsResource::routes();
    $apollo = RijProject::create(['name' => 'Apollo', 'team' => 'a']);

    foreach (['audit' => 'auditor', 'transfer' => 'recipient'] as $action => $field) {
        $this->getJson(route('rij-row-options.options', ['field' => $field, 'action' => $action, 'row' => $apollo->getKey(), 'search' => 'a']))
            ->assertNotFound();
    }

    // The positive control: the visible action beside them answers the same row.
    $this->getJson(route('rij-row-options.options', ['field' => 'owner', 'action' => 'rename', 'row' => $apollo->getKey(), 'search' => 'a']))
        ->assertOk();
});
