<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Unique;
use Oriel\Oriel\Http\Concerns\ComposesSchemaValidation;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/*
 * v5's Field::unique() (forms/src/Components/Concerns/CanBeValidated.php): Rule::unique() on the
 * form's model and the field's name, the record ignored on edit, on a resource's create and edit
 * pages, in an action's modal form and in a relation manager (ADR-0073 amendment 2026-11-29).
 */

class FuProject extends Model
{
    protected $table = 'fu_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<FuTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(FuTask::class, 'project_id');
    }
}

class FuTask extends Model
{
    protected $table = 'fu_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

final class FuProjectRequest extends FormRequest
{
    use ComposesSchemaValidation;

    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return FuProjectResource::form(Form::make());
    }
}

final class FuTaskRequest extends FormRequest
{
    use ComposesSchemaValidation;

    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return Form::make()->schema([TextInput::make('title')->required()->unique()]);
    }
}

class FuProjectResource extends Resource
{
    protected static ?string $model = FuProject::class;

    protected static ?string $slug = 'fu-projects';

    protected static ?string $storeRequest = FuProjectRequest::class;

    protected static ?string $updateRequest = FuProjectRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')->required()->unique()]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(FuProject::query())->columns([TextColumn::make('name')]);
    }
}

class FuTasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $storeRequest = FuTaskRequest::class;

    protected static ?string $updateRequest = FuTaskRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')->required()->unique()]);
    }
}

class FuPage extends Page
{
    protected function content(): array
    {
        return [
            Action::make('Add')->key('add')
                ->schema([TextInput::make('name')->required()->unique(FuProject::class)])
                ->action(static function (array $data): void {
                    FuProject::create($data);
                }),
            Table::make('projects')->query(FuProject::query())->columns([TextColumn::make('name')])->recordActions([
                Action::make('Rename')->key('rename')
                    ->schema([TextInput::make('name')->required()->unique()])
                    ->action(static function (FuProject $record, array $data): void {
                        $record->update($data);
                    }),
            ]),
        ];
    }
}

beforeEach(function (): void {
    Schema::create('fu_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('code')->nullable();
        $table->string('team')->default('a');
    });
    Schema::create('fu_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('title');
    });

    $this->apollo = FuProject::create(['name' => 'Apollo', 'code' => 'AP', 'team' => 'a']);
    $this->gemini = FuProject::create(['name' => 'Gemini', 'code' => 'GE', 'team' => 'b']);
});

afterEach(function (): void {
    Schema::dropIfExists('fu_tasks');
    Schema::dropIfExists('fu_projects');
});

/** Whether the field's composed rules pass for the value. */
function fuPasses(Form $form, array $data): bool
{
    return Validator::make($data, $form->getValidationRules(Request::create('/', 'POST', $data)))->passes();
}

it('refuses a taken name on the create page and lets the edited record keep its own on the edit page', function (): void {
    FuProjectResource::routes();

    $this->flushSession()->from('/back')->post(route('fu-projects.store'), ['name' => 'Apollo'])->assertSessionHasErrors(['name']);
    $this->flushSession()->from('/back')->post(route('fu-projects.store'), ['name' => 'Mercury'])->assertSessionHasNoErrors();

    $this->flushSession()->from('/back')->put(route('fu-projects.update', ['record' => $this->apollo]), ['name' => 'Apollo'])->assertSessionHasNoErrors();
    $this->flushSession()->from('/back')->put(route('fu-projects.update', ['record' => $this->apollo]), ['name' => 'Gemini'])->assertSessionHasErrors(['name']);
});

it('ignores the row\'s record in a row action\'s modal form, and judges a page modal against the table it names', function (): void {
    Page::route('fu', FuPage::class);

    $this->flushSession()->from('/fu')->post('/fu/'.Page::CALL_SEGMENT.'/rename/'.$this->apollo->getKey(), ['name' => 'Gemini'])->assertSessionHasErrors(['name']);
    $this->flushSession()->from('/fu')->post('/fu/'.Page::CALL_SEGMENT.'/rename/'.$this->apollo->getKey(), ['name' => 'Apollo'])->assertSessionHasNoErrors();
    $this->flushSession()->from('/fu')->post('/fu/'.Page::CALL_SEGMENT.'/add', ['name' => 'Apollo'])->assertSessionHasErrors(['name']);
    $this->flushSession()->from('/fu')->post('/fu/'.Page::CALL_SEGMENT.'/add', ['name' => 'Mercury'])->assertSessionHasNoErrors();

    expect(FuProject::query()->pluck('name')->all())->toBe(['Apollo', 'Gemini', 'Mercury']);
});

it('judges a relation manager\'s create against the related model and ignores the child on edit', function (): void {
    FuTasksRelationManager::routes(FuProjectResource::class);
    $task = $this->apollo->tasks()->create(['title' => 'Launch']);
    $this->gemini->tasks()->create(['title' => 'Dock']);

    $this->flushSession()->from('/back')->post("/fu-projects/{$this->apollo->id}/tasks", ['title' => 'Dock'])->assertSessionHasErrors(['title']);
    $this->flushSession()->from('/back')->put("/fu-projects/{$this->apollo->id}/tasks/{$task->id}", ['title' => 'Launch'])->assertSessionHasNoErrors();
    $this->flushSession()->from('/back')->put("/fu-projects/{$this->apollo->id}/tasks/{$task->id}", ['title' => 'Dock'])->assertSessionHasErrors(['title']);
    $this->flushSession()->from('/back')->post("/fu-projects/{$this->apollo->id}/tasks", ['title' => 'Orbit'])->assertSessionHasNoErrors();

    expect(FuTask::query()->pluck('title')->all())->toBe(['Launch', 'Dock', 'Orbit']);
});

it('takes v5\'s table, column, ignorable, ignoreRecord and modifyRuleUsing', function (): void {
    $edit = fn (TextInput $field): Form => Form::make()->record($this->apollo)->schema([$field]);

    expect(fuPasses($edit(TextInput::make('label')->unique('fu_projects', 'name')), ['label' => 'Apollo']))->toBeTrue()
        ->and(fuPasses($edit(TextInput::make('label')->unique('fu_projects', 'name')), ['label' => 'Gemini']))->toBeFalse()
        ->and(fuPasses($edit(TextInput::make('name')->unique(ignoreRecord: false)), ['name' => 'Apollo']))->toBeFalse()
        ->and(fuPasses($edit(TextInput::make('name')->uniqueValidationIgnoresRecordByDefault(false)->unique()), ['name' => 'Apollo']))->toBeFalse()
        ->and(fuPasses($edit(TextInput::make('name')->unique(ignorable: fn (): Model => $this->gemini)), ['name' => 'Gemini']))->toBeTrue()
        ->and(fuPasses($edit(TextInput::make('name')->unique(ignorable: fn (): Model => $this->gemini)), ['name' => 'Apollo']))->toBeFalse()
        ->and(fuPasses($edit(TextInput::make('name')->unique(modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('team', 'a'))), ['name' => 'Gemini']))->toBeTrue()
        ->and(fuPasses($edit(TextInput::make('name')->unique(modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('team', 'b'))), ['name' => 'Gemini']))->toBeFalse()
        ->and(fuPasses(Form::make()->schema([TextInput::make('name')->unique()]), ['name' => 'Apollo']))->toBeTrue()
        ->and(fuPasses(Form::make()->model(FuProject::class)->schema([TextInput::make('name')->unique()]), ['name' => 'Apollo']))->toBeFalse();
});
