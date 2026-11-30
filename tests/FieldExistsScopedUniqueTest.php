<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Exists;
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
 * v5's Field::exists() and Field::scopedUnique() (forms/src/Components/Concerns/CanBeValidated.php
 * :160-200 and :595-627), beside unique(): on a resource's create and edit pages, in an action's
 * modal form and in a relation manager (ADR-0073 amendment 2026-11-30). scopedUnique() asks the
 * model's own query, so its global scopes apply.
 */

class FesProject extends Model
{
    protected $table = 'fes_projects';

    protected $guarded = [];

    public $timestamps = false;

    public static ?string $team = null;

    protected static function booted(): void
    {
        static::addGlobalScope('team', static function (Builder $query): void {
            if (self::$team !== null) {
                $query->where('team', self::$team);
            }
        });
    }

    /** @return HasMany<FesTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(FesTask::class, 'project_id');
    }
}

class FesTask extends Model
{
    protected $table = 'fes_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

final class FesProjectRequest extends FormRequest
{
    use ComposesSchemaValidation;

    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return FesProjectResource::form(Form::make());
    }
}

final class FesTaskRequest extends FormRequest
{
    use ComposesSchemaValidation;

    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return Form::make()->schema(FesTasksRelationManager::taskFields());
    }
}

class FesProjectResource extends Resource
{
    protected static ?string $model = FesProject::class;

    protected static ?string $slug = 'fes-projects';

    protected static ?string $storeRequest = FesProjectRequest::class;

    protected static ?string $updateRequest = FesProjectRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name')->required()->scopedUnique(),
            TextInput::make('code')->exists('fes_codes', 'code'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(FesProject::query())->columns([TextColumn::make('name')]);
    }
}

class FesTasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $storeRequest = FesTaskRequest::class;

    protected static ?string $updateRequest = FesTaskRequest::class;

    /** @return list<TextInput> */
    public static function taskFields(): array
    {
        return [TextInput::make('title')->required()->scopedUnique(FesTask::class), TextInput::make('code')->exists('fes_codes')];
    }

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')]);
    }

    public function form(Form $form): Form
    {
        return $form->schema(self::taskFields());
    }
}

class FesPage extends Page
{
    protected function content(): array
    {
        return [
            Table::make('projects')->query(FesProject::query())->columns([TextColumn::make('name')])->recordActions([
                Action::make('Rename')->key('rename')
                    ->schema([TextInput::make('name')->required()->scopedUnique(), TextInput::make('code')->exists('fes_codes')])
                    ->action(static function (FesProject $record, array $data): void {
                        $record->update($data);
                    }),
            ]),
        ];
    }
}

beforeEach(function (): void {
    FesProject::$team = null;

    Schema::create('fes_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('code')->nullable();
        $table->string('team')->default('a');
    });
    Schema::create('fes_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('title');
        $table->string('code')->nullable();
    });
    Schema::create('fes_codes', function (Blueprint $table): void {
        $table->id();
        $table->string('code');
    });

    DB::table('fes_codes')->insert([['code' => 'AP'], ['code' => 'GE']]);
    $this->apollo = FesProject::create(['name' => 'Apollo', 'team' => 'a']);
    $this->gemini = FesProject::create(['name' => 'Gemini', 'team' => 'b']);
});

afterEach(function (): void {
    Schema::dropIfExists('fes_codes');
    Schema::dropIfExists('fes_tasks');
    Schema::dropIfExists('fes_projects');
});

function fesPasses(Form $form, array $data): bool
{
    return Validator::make($data, $form->getValidationRules(Request::create('/', 'POST', $data)))->passes();
}

it('refuses a taken name and an unknown code on the create page, and lets the edited record keep its own name', function (): void {
    FesProjectResource::routes();

    $this->flushSession()->from('/back')->post(route('fes-projects.store'), ['name' => 'Apollo'])->assertSessionHasErrors(['name']);
    $this->flushSession()->from('/back')->post(route('fes-projects.store'), ['name' => 'Mercury', 'code' => 'XX'])->assertSessionHasErrors(['code']);
    $this->flushSession()->from('/back')->post(route('fes-projects.store'), ['name' => 'Mercury', 'code' => 'AP'])->assertSessionHasNoErrors();

    $this->flushSession()->from('/back')->put(route('fes-projects.update', ['record' => $this->apollo]), ['name' => 'Apollo'])->assertSessionHasNoErrors();
    $this->flushSession()->from('/back')->put(route('fes-projects.update', ['record' => $this->apollo]), ['name' => 'Gemini'])->assertSessionHasErrors(['name']);
});

it('asks the model\'s own query, so a row its global scope hides does not count as taken', function (): void {
    FesProjectResource::routes();
    FesProject::$team = 'a';

    $this->flushSession()->from('/back')->post(route('fes-projects.store'), ['name' => 'Gemini'])->assertSessionHasNoErrors();

    FesProject::$team = null;

    expect(fesPasses(Form::make()->model(FesProject::class)->schema([TextInput::make('name')->scopedUnique()]), ['name' => 'Gemini']))->toBeFalse();
});

it('ignores the row\'s record in a row action\'s modal form and refuses an unknown code there', function (): void {
    Page::route('fes', FesPage::class);

    $this->flushSession()->from('/fes')->post('/fes/'.Page::CALL_SEGMENT.'/rename/'.$this->apollo->getKey(), ['name' => 'Gemini'])->assertSessionHasErrors(['name']);
    $this->flushSession()->from('/fes')->post('/fes/'.Page::CALL_SEGMENT.'/rename/'.$this->apollo->getKey(), ['name' => 'Apollo', 'code' => 'XX'])->assertSessionHasErrors(['code']);
    $this->flushSession()->from('/fes')->post('/fes/'.Page::CALL_SEGMENT.'/rename/'.$this->apollo->getKey(), ['name' => 'Apollo', 'code' => 'GE'])->assertSessionHasNoErrors();

    expect($this->apollo->fresh()?->code)->toBe('GE');
});

it('judges a relation manager\'s create and edit against the related model', function (): void {
    FesTasksRelationManager::routes(FesProjectResource::class);
    $task = $this->apollo->tasks()->create(['title' => 'Launch']);
    $this->gemini->tasks()->create(['title' => 'Dock']);

    $this->flushSession()->from('/back')->post("/fes-projects/{$this->apollo->id}/tasks", ['title' => 'Dock'])->assertSessionHasErrors(['title']);
    $this->flushSession()->from('/back')->post("/fes-projects/{$this->apollo->id}/tasks", ['title' => 'Orbit', 'code' => 'XX'])->assertSessionHasErrors(['code']);
    $this->flushSession()->from('/back')->put("/fes-projects/{$this->apollo->id}/tasks/{$task->id}", ['title' => 'Launch'])->assertSessionHasNoErrors();
    $this->flushSession()->from('/back')->put("/fes-projects/{$this->apollo->id}/tasks/{$task->id}", ['title' => 'Dock'])->assertSessionHasErrors(['title']);
    $this->flushSession()->from('/back')->post("/fes-projects/{$this->apollo->id}/tasks", ['title' => 'Orbit', 'code' => 'AP'])->assertSessionHasNoErrors();

    expect(FesTask::query()->pluck('title')->all())->toBe(['Launch', 'Dock', 'Orbit']);
});

it('takes v5\'s arguments: model, column, ignorable, ignoreRecord and modifyQueryUsing; table, column and modifyRuleUsing', function (): void {
    $edit = fn (TextInput $field): Form => Form::make()->record($this->apollo)->schema([$field]);

    expect(fesPasses($edit(TextInput::make('label')->scopedUnique(FesProject::class, 'name')), ['label' => 'Apollo']))->toBeTrue()
        ->and(fesPasses($edit(TextInput::make('label')->scopedUnique(FesProject::class, 'name')), ['label' => 'Gemini']))->toBeFalse()
        ->and(fesPasses($edit(TextInput::make('name')->scopedUnique(ignoreRecord: false)), ['name' => 'Apollo']))->toBeFalse()
        ->and(fesPasses($edit(TextInput::make('name')->scopedUnique(ignorable: fn (): Model => $this->gemini)), ['name' => 'Gemini']))->toBeTrue()
        ->and(fesPasses($edit(TextInput::make('name')->scopedUnique(modifyQueryUsing: fn (Builder $query): Builder => $query->where('team', 'a'))), ['name' => 'Gemini']))->toBeTrue()
        ->and(fesPasses($edit(TextInput::make('name')->scopedUnique(modifyQueryUsing: fn (Builder $query): Builder => $query->where('team', 'b'))), ['name' => 'Gemini']))->toBeFalse()
        ->and(fesPasses(Form::make()->schema([TextInput::make('name')->scopedUnique()]), ['name' => 'Apollo']))->toBeTrue()
        ->and(fesPasses(Form::make()->schema([TextInput::make('code')->exists('fes_codes')]), ['code' => 'AP']))->toBeTrue()
        ->and(fesPasses(Form::make()->schema([TextInput::make('label')->exists('fes_codes', 'code')]), ['label' => 'XX']))->toBeFalse()
        ->and(fesPasses(Form::make()->schema([TextInput::make('code')->exists('fes_codes', modifyRuleUsing: fn (Exists $rule): Exists => $rule->where('code', 'GE'))]), ['code' => 'AP']))->toBeFalse()
        ->and(fesPasses(Form::make()->schema([TextInput::make('name')->exists()]), ['name' => 'Nowhere']))->toBeTrue()
        ->and(fesPasses(Form::make()->model(FesProject::class)->schema([TextInput::make('name')->exists()]), ['name' => 'Nowhere']))->toBeFalse();
});

// v5's scopedExists() (forms/src/Components/Concerns/CanBeValidated.php:203-227): the model's own query, soft deleted rows counted, modifyQueryUsing applied.
it('asks scopedExists() through the model\'s own query, its global scope applied, the form\'s model by default', function (): void {
    $form = fn (TextInput $field): Form => Form::make()->model(FesProject::class)->schema([$field]);

    expect(fesPasses($form(TextInput::make('name')->scopedExists()), ['name' => 'Gemini']))->toBeTrue()
        ->and(fesPasses($form(TextInput::make('name')->scopedExists()), ['name' => 'Nowhere']))->toBeFalse()
        ->and(fesPasses($form(TextInput::make('label')->scopedExists(FesProject::class, 'name')), ['label' => 'Apollo']))->toBeTrue()
        ->and(fesPasses($form(TextInput::make('name')->scopedExists(modifyQueryUsing: fn (Builder $query): Builder => $query->where('team', 'a'))), ['name' => 'Gemini']))->toBeFalse()
        ->and(fesPasses(Form::make()->schema([TextInput::make('name')->scopedExists()]), ['name' => 'Nowhere']))->toBeTrue();

    FesProject::$team = 'a';

    expect(fesPasses($form(TextInput::make('name')->scopedExists()), ['name' => 'Gemini']))->toBeFalse();
});

it('counts a soft deleted row for scopedExists(), as v5 lifts the soft deleting scope', function (): void {
    Schema::create('fes_trashables', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->softDeletes();
    });
    FesTrashable::query()->create(['name' => 'Binned'])->delete();

    $passes = fesPasses(Form::make()->model(FesTrashable::class)->schema([TextInput::make('name')->scopedExists()]), ['name' => 'Binned']);
    $positive = fesPasses(Form::make()->model(FesTrashable::class)->schema([TextInput::make('name')->scopedExists()]), ['name' => 'Nowhere']);
    Schema::drop('fes_trashables');

    expect($passes)->toBeTrue()->and($positive)->toBeFalse();
});

class FesTrashable extends Model
{
    use SoftDeletes;

    protected $table = 'fes_trashables';

    protected $guarded = [];

    public $timestamps = false;
}
